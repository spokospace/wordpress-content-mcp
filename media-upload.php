<?php
/**
 * Media upload: prepare-media-upload hands out a one-time PUT URL, the agent sends the file bytes to it from its
 * own machine (curl -T), and upload-media turns the stored file into a media-library attachment. The image never
 * passes through the model.
 *
 * Both abilities exist only while the setting media_upload is on (Spoko_Content_MCP::media_upload_enabled()).
 * Spec: .ai/specs/2026-12-04-media-upload.md
 *
 * @package Spoko_Content_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * The upload tickets, the PUT endpoint and the two abilities.
 *
 * A ticket is two files in a protected folder inside the uploads directory, named by the SHA-256 of the secret
 * token (the token itself is never stored): <hash>.json (user, file name, byte cap, expiry, state) and, once the
 * bytes arrived, <hash>.part. The .part file is created with mode "x", so a second PUT cannot get past the file
 * system whatever the timing.
 */
class Spoko_Content_MCP_Media_Upload {

	/**
	 * REST namespace and route of the PUT endpoint (a public contract, see BACKWARD_COMPATIBILITY.md). It is not
	 * the MCP route: the endpoint takes a raw body and is authorised by the token in the URL only.
	 */
	const REST_NAMESPACE = 'spoko-media/v1';
	const REST_ROUTE     = '/upload/(?P<token>[A-Za-z0-9]{40})';

	/**
	 * Folder inside the uploads directory that holds tickets and unfinished uploads.
	 */
	const DIR = 'spoko-content-mcp-tmp';

	/**
	 * Seconds a ticket lives.
	 */
	const TTL = 600;

	/**
	 * Default byte limit (20 MB); the filter spoko_content_mcp_media_upload_max_bytes changes it.
	 */
	const MAX_BYTES = 20971520;

	/**
	 * Cron hook that deletes expired tickets.
	 */
	const PRUNE_HOOK = 'spoko_content_mcp_upload_prune';

	/**
	 * MIME types and extensions the upload accepts. No SVG: it is a document that can carry script.
	 */
	const TYPES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
		'avif'         => 'image/avif',
	);

	/**
	 * Hooks the endpoint. The abilities are added by Spoko_Content_MCP::abilities().
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( self::PRUNE_HOOK, array( __CLASS__, 'prune' ) );
	}

	/**
	 * Registers the PUT route (only while the setting is on). Its permission_callback is the token check: the
	 * caller is not a logged-in user, the one-time token in the URL is the credential.
	 */
	public static function register_route(): void {
		if ( ! Spoko_Content_MCP::media_upload_enabled() ) {
			return;
		}
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => 'PUT',
				'callback'            => array( __CLASS__, 'handle_put' ),
				'permission_callback' => array( __CLASS__, 'can_put' ),
				'args'                => array(
					'token' => array(
						'type'    => 'string',
						'pattern' => '^[A-Za-z0-9]{40}$',
					),
				),
			)
		);
	}

	/**
	 * Ability definitions.
	 *
	 * @return array<string, array>
	 */
	public static function abilities(): array {
		$can_upload = static function () {
			return current_user_can( 'upload_files' );
		};
		return array(
			'spoko-content/prepare-media-upload' => array(
				'label'               => 'Prepare a media upload',
				'description'         => 'Step 1 of adding an image to the media library. Returns a one-time upload_url that is valid for ten minutes. Send the file to it yourself with an HTTP PUT and the raw bytes as the body, from your own machine (for example: curl -sS -T photo.jpg "<upload_url>"); never put the image into this conversation. Then call upload-media with the upload_key. Images only (JPEG, PNG, GIF, WebP, AVIF), no SVG. Give the real file name with its extension; size (bytes) is optional and becomes the limit for the PUT. The URL is a secret and works once.',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'filename' => array(
							'type'        => 'string',
							'description' => 'File name with extension, e.g. polo-6r-hero.jpg. Sanitised by WordPress; WordPress may add a number when the name is taken.',
							'minLength'   => 1,
							'maxLength'   => 200,
						),
						'size'     => array(
							'type'        => 'integer',
							'description' => 'File size in bytes, when known. The PUT is refused above it.',
							'minimum'     => 1,
						),
					),
					'required'             => array( 'filename' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'prepare' ),
				'permission_callback' => $can_upload,
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			),
			'spoko-content/upload-media'         => array(
				'label'               => 'Add an uploaded file to the media library',
				'description'         => 'Step 2: turns the file you sent to the upload_url of prepare-media-upload into a media-library attachment, with title, alt text, caption and description. Returns the same fields as find-media (id, url, sizes) plus path, so the id can go straight into link-images, replace-media, set-featured-image or create-draft. post_id attaches it to a post (you need edit access to it). Run with dry_run first: it checks the stored file and changes nothing, and the upload_key stays valid until it expires.',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'upload_key'  => array(
							'type'    => 'string',
							'pattern' => '^[A-Za-z0-9]{40}$',
						),
						'title'       => array(
							'type'      => 'string',
							'maxLength' => 200,
						),
						'alt'         => array(
							'type'        => 'string',
							'description' => 'Alternative text for the image.',
							'maxLength'   => 500,
						),
						'caption'     => array(
							'type'      => 'string',
							'maxLength' => 1000,
						),
						'description' => array(
							'type'      => 'string',
							'maxLength' => 5000,
						),
						'post_id'     => array(
							'type'        => 'integer',
							'description' => 'Optional post to attach the file to.',
							'minimum'     => 1,
						),
						'dry_run'     => array(
							'type'        => 'boolean',
							'description' => 'Check the stored file and return what would be created.',
						),
					),
					'required'             => array( 'upload_key' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'upload' ),
				'permission_callback' => $can_upload,
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			),
		);
	}

	/* ---------------------------------------------------------------------
	 * Tickets
	 * ------------------------------------------------------------------- */

	/**
	 * Largest upload in bytes.
	 */
	public static function max_bytes(): int {
		return max( 1, (int) apply_filters( 'spoko_content_mcp_media_upload_max_bytes', self::MAX_BYTES ) );
	}

	/**
	 * Cleans a file name: base name only, WordPress's own sanitising, no leading dots. '' when nothing is left.
	 *
	 * @param string $name File name as sent.
	 */
	public static function clean_filename( string $name ): string {
		$name = (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $name );
		$name = wp_basename( str_replace( '\\', '/', $name ) );
		$name = sanitize_file_name( $name );
		return ltrim( $name, '.' );
	}

	/**
	 * Extension of an allowed image type, lower case, or '' when the name's extension is not allowed.
	 *
	 * @param string $name File name.
	 */
	private static function allowed_extension( string $name ): string {
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		foreach ( array_keys( self::TYPES ) as $group ) {
			if ( in_array( $ext, explode( '|', $group ), true ) ) {
				return $ext;
			}
		}
		return '';
	}

	/**
	 * Path of the protected folder; created with its guard files on first use. '' when it cannot be made.
	 */
	private static function dir(): string {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}
		$dir = rtrim( str_replace( '\\', '/', $uploads['basedir'] ), '/' ) . '/' . self::DIR;
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$guards = array(
			'.htaccess'  => "# Spoko Content Editor for MCP: upload tickets and unfinished uploads.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $guards as $file => $body ) {
			if ( ! file_exists( $dir . '/' . $file ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a few static guard files in a folder this plugin owns.
				file_put_contents( $dir . '/' . $file, $body );
			}
		}
		return $dir;
	}

	/**
	 * File base name of a token: its SHA-256. The token itself is never stored.
	 *
	 * @param string $token Secret token.
	 */
	private static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}

	/**
	 * Reads a ticket. null when the token is malformed, unknown or the folder is missing.
	 *
	 * @param string $token Secret token.
	 * @return array|null
	 */
	private static function read( string $token ) {
		if ( ! preg_match( '/^[A-Za-z0-9]{40}$/', $token ) ) {
			return null;
		}
		$dir = self::dir();
		if ( '' === $dir ) {
			return null;
		}
		$file = $dir . '/' . self::hash( $token ) . '.json';
		if ( ! is_readable( $file ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file this plugin wrote.
		$data = json_decode( (string) file_get_contents( $file ), true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Writes a ticket.
	 *
	 * @param string $token  Secret token.
	 * @param array  $ticket Ticket data.
	 */
	private static function write( string $token, array $ticket ): bool {
		$dir = self::dir();
		if ( '' === $dir ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a local file in the protected folder.
		return false !== file_put_contents( $dir . '/' . self::hash( $token ) . '.json', wp_json_encode( $ticket ), LOCK_EX );
	}

	/**
	 * Deletes a ticket and its stored bytes.
	 *
	 * @param string $token Secret token.
	 */
	private static function delete( string $token ): void {
		$dir = self::dir();
		if ( '' === $dir ) {
			return;
		}
		self::delete_hash( $dir, self::hash( $token ) );
	}

	/**
	 * Deletes the two files of a ticket by their hash.
	 *
	 * @param string $dir  Protected folder.
	 * @param string $hash File base name.
	 */
	private static function delete_hash( string $dir, string $hash ): void {
		foreach ( array( '.json', '.part' ) as $ext ) {
			if ( file_exists( $dir . '/' . $hash . $ext ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- a file in the protected folder this plugin owns.
				@unlink( $dir . '/' . $hash . $ext );
			}
		}
	}

	/**
	 * Deletes every expired ticket and its bytes (also tickets whose PUT never came).
	 */
	public static function prune(): void {
		$dir = self::dir();
		if ( '' === $dir ) {
			return;
		}
		foreach ( (array) glob( $dir . '/*.json' ) as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file this plugin wrote.
			$data = json_decode( (string) file_get_contents( $file ), true );
			if ( ! is_array( $data ) || (int) ( $data['expires'] ?? 0 ) < time() ) {
				self::delete_hash( $dir, basename( $file, '.json' ) );
			}
		}
		// A .part file whose ticket is gone (a crashed request) goes too, once it is older than a ticket.
		foreach ( (array) glob( $dir . '/*.part' ) as $file ) {
			if ( ! file_exists( substr( $file, 0, -5 ) . '.json' ) && filemtime( $file ) < time() - self::TTL ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- a file in the protected folder this plugin owns.
				@unlink( $file );
			}
		}
	}

	/**
	 * A ticket the current user may still use: it exists, belongs to them and has not expired. Expired tickets are
	 * deleted on the spot.
	 *
	 * @param string   $token   Secret token.
	 * @param int|null $user_id Owner to require; null for the PUT, which has no user.
	 * @return array|WP_Error
	 */
	private static function ticket( string $token, $user_id ) {
		$ticket = self::read( $token );
		// A ticket of another user looks like an unknown one.
		if ( null === $ticket || ( null !== $user_id && (int) $ticket['user'] !== $user_id ) ) {
			return new WP_Error( 'upload_not_found', 'There is no such upload. Call prepare-media-upload again.' );
		}
		if ( (int) $ticket['expires'] < time() ) {
			self::delete( $token );
			return new WP_Error( 'upload_expired', 'The upload URL has expired. Call prepare-media-upload again.' );
		}
		return $ticket;
	}

	/* ---------------------------------------------------------------------
	 * prepare-media-upload
	 * ------------------------------------------------------------------- */

	/**
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function prepare( $input = array() ) {
		if ( ! Spoko_Content_MCP::media_upload_enabled() ) {
			return new WP_Error( 'upload_off', 'Media upload is turned off on this site.' );
		}
		$name = self::clean_filename( (string) ( $input['filename'] ?? '' ) );
		if ( '' === $name || '' === self::allowed_extension( $name ) ) {
			return new WP_Error( 'bad_file_type', 'Only JPEG, PNG, GIF, WebP and AVIF images can be uploaded; the file name needs one of those extensions.' );
		}
		$limit = self::max_bytes();
		$size  = isset( $input['size'] ) ? (int) $input['size'] : 0;
		if ( $size > $limit ) {
			return new WP_Error( 'upload_too_large', sprintf( 'The file is %d bytes; the limit is %d.', $size, $limit ) );
		}
		$dir = self::dir();
		if ( '' === $dir ) {
			return new WP_Error( 'upload_dir', 'The uploads folder is not writable.' );
		}
		self::prune();

		$token  = wp_generate_password( 40, false, false );
		$expiry = time() + self::TTL;
		$ticket = array(
			'user'     => get_current_user_id(),
			'filename' => $name,
			'max'      => $size ? $size : $limit,
			'expires'  => $expiry,
			'state'    => 'pending',
		);
		if ( ! self::write( $token, $ticket ) ) {
			return new WP_Error( 'upload_dir', 'The uploads folder is not writable.' );
		}
		if ( function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::PRUNE_HOOK ) ) {
			wp_schedule_single_event( $expiry + 60, self::PRUNE_HOOK );
		}

		$url = rest_url( trim( self::REST_NAMESPACE, '/' ) . '/upload/' . $token );
		// Some sites filter rest_url() down to a path ("/wp-json/..."); the agent needs a full address for curl.
		if ( 0 !== strpos( $url, 'http' ) ) {
			$site = wp_parse_url( site_url() );
			$url  = $site['scheme'] . '://' . $site['host'] . ( isset( $site['port'] ) ? ':' . $site['port'] : '' ) . '/' . ltrim( $url, '/' );
		}

		return array(
			'upload_url'  => $url,
			'upload_key'  => $token,
			'method'      => 'PUT',
			'filename'    => $name,
			'expires_in'  => self::TTL,
			'expires_gmt' => gmdate( 'Y-m-d H:i:s', $expiry ),
			'max_bytes'   => $ticket['max'],
		);
	}

	/* ---------------------------------------------------------------------
	 * The PUT endpoint
	 * ------------------------------------------------------------------- */

	/**
	 * Permission check of the route: a valid, unused, unexpired ticket. A failure is the same error for unknown
	 * and used tokens, so nobody learns which tokens exist.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_put( $request ) {
		if ( ! Spoko_Content_MCP::media_upload_enabled() ) {
			return new WP_Error( 'upload_off', 'Media upload is turned off on this site.', array( 'status' => 404 ) );
		}
		$ticket = self::ticket( (string) $request['token'], null );
		if ( is_wp_error( $ticket ) ) {
			return self::with_status( $ticket, 'upload_expired' === $ticket->get_error_code() ? 410 : 404 );
		}
		if ( 'pending' !== $ticket['state'] ) {
			return new WP_Error( 'upload_used', 'This upload URL has already been used. Call prepare-media-upload again.', array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Receives the raw body. The one-time guarantee is the exclusive create of the .part file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public static function handle_put( $request ) {
		$length = (int) $request->get_header( 'content_length' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the raw request body is streamed, never loaded whole.
		$in = fopen( 'php://input', 'rb' );
		if ( ! $in ) {
			return new WP_Error( 'upload_failed', 'The request body could not be read.', array( 'status' => 400 ) );
		}
		$result = self::store( (string) $request['token'], $in, $length );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- paired with the fopen above.
		fclose( $in );
		return is_wp_error( $result ) ? self::with_status( $result, self::status_for( $result->get_error_code() ) ) : $result;
	}

	/**
	 * Stores a body for a ticket: checks it, writes it with a hard byte cap, checks the file, marks the ticket
	 * uploaded. Any refusal after the file was created burns the ticket (a new one is needed).
	 *
	 * @param string   $token  Secret token.
	 * @param resource $in     Body stream.
	 * @param int      $length Declared Content-Length, 0 when absent.
	 * @return array|WP_Error
	 */
	public static function store( string $token, $in, int $length = 0 ) {
		$ticket = self::ticket( $token, null );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		if ( 'pending' !== $ticket['state'] ) {
			return new WP_Error( 'upload_used', 'This upload URL has already been used. Call prepare-media-upload again.' );
		}
		$max = (int) $ticket['max'];
		if ( $length > $max ) {
			return new WP_Error( 'upload_too_large', sprintf( 'The body is %d bytes; the limit for this upload is %d.', $length, $max ) );
		}
		$dir  = self::dir();
		$path = $dir . '/' . self::hash( $token ) . '.part';
		// Mode "x" fails when the file exists: a second PUT cannot pass, however close behind the first it is.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- exclusive create in the protected folder.
		$out = '' === $dir ? false : @fopen( $path, 'xb' );
		if ( ! $out ) {
			return new WP_Error( 'upload_used', 'This upload URL has already been used. Call prepare-media-upload again.' );
		}
		$written = 0;
		$too_big = false;
		while ( ! feof( $in ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- streaming copy with a byte cap.
			$chunk = fread( $in, 65536 );
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$written += strlen( $chunk );
			if ( $written > $max ) {
				$too_big = true;
				break;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- streaming copy with a byte cap.
			fwrite( $out, $chunk );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- paired with the fopen above.
		fclose( $out );

		$error = null;
		if ( $too_big ) {
			$error = new WP_Error( 'upload_too_large', sprintf( 'The body is larger than the limit for this upload (%d bytes).', $max ) );
		} elseif ( 0 === $written ) {
			$error = new WP_Error( 'upload_empty', 'The body is empty. Send the file bytes as the raw body of the PUT (curl -T file URL).' );
		} else {
			$checked = self::inspect( $path, (string) $ticket['filename'] );
			if ( is_wp_error( $checked ) ) {
				$error = $checked;
			}
		}
		if ( $error ) {
			self::delete( $token );
			return $error;
		}
		$ticket['state'] = 'uploaded';
		$ticket['bytes'] = $written;
		self::write( $token, $ticket );
		return array(
			'stored' => true,
			'bytes'  => $written,
			'next'   => 'Call upload-media with the upload_key.',
		);
	}

	/**
	 * HTTP status for a WP_Error code of store().
	 *
	 * @param string $code Error code.
	 */
	private static function status_for( string $code ): int {
		$map = array(
			'upload_not_found' => 404,
			'upload_expired'   => 410,
			'upload_used'      => 409,
			'upload_too_large' => 413,
			'bad_file_type'    => 415,
			'upload_empty'     => 400,
		);
		return $map[ $code ] ?? 400;
	}

	/**
	 * Puts an HTTP status into a WP_Error's data.
	 *
	 * @param WP_Error $error  Error.
	 * @param int      $status HTTP status.
	 */
	private static function with_status( $error, int $status ) {
		return new WP_Error( $error->get_error_code(), $error->get_error_message(), array( 'status' => $status ) );
	}

	/* ---------------------------------------------------------------------
	 * File checks
	 * ------------------------------------------------------------------- */

	/**
	 * Checks a stored file: an allowed image type by name and content, and a real image to getimagesize().
	 *
	 * @param string $path Stored file.
	 * @param string $name Clean file name.
	 * @return array|WP_Error type (MIME), name (proper file name), width, height.
	 */
	public static function inspect( string $path, string $name ) {
		$bad = new WP_Error( 'bad_file_type', 'The file is not a JPEG, PNG, GIF, WebP or AVIF image (checked by name and content).' );
		if ( '' === self::allowed_extension( $name ) ) {
			return $bad;
		}
		$check = wp_check_filetype_and_ext( $path, $name, self::TYPES );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) || ! in_array( $check['type'], self::TYPES, true ) ) {
			return $bad;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- getimagesize() warns on damaged files; the false return is handled.
		$info = @getimagesize( $path );
		if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) || ( $info['mime'] ?? '' ) !== $check['type'] ) {
			return $bad;
		}
		return array(
			'type'   => $check['type'],
			'name'   => ! empty( $check['proper_filename'] ) ? self::clean_filename( $check['proper_filename'] ) : $name,
			'width'  => (int) $info[0],
			'height' => (int) $info[1],
		);
	}

	/* ---------------------------------------------------------------------
	 * upload-media
	 * ------------------------------------------------------------------- */

	/**
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function upload( $input = array() ) {
		if ( ! Spoko_Content_MCP::media_upload_enabled() ) {
			return new WP_Error( 'upload_off', 'Media upload is turned off on this site.' );
		}
		$token   = (string) $input['upload_key'];
		$dry_run = ! empty( $input['dry_run'] );
		$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;

		$ticket = self::ticket( $token, get_current_user_id() );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		if ( 'uploaded' !== $ticket['state'] ) {
			return new WP_Error( 'not_uploaded', 'No file has arrived for this upload_key yet. Send it to the upload_url with an HTTP PUT first.' );
		}
		if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'cannot_edit', 'You may not attach files to this post.' );
		}
		$dir  = self::dir();
		$path = $dir . '/' . self::hash( $token ) . '.part';
		if ( '' === $dir || ! is_readable( $path ) ) {
			self::delete( $token );
			return new WP_Error( 'upload_not_found', 'The stored file is gone. Call prepare-media-upload again.' );
		}
		$file = self::inspect( $path, (string) $ticket['filename'] );
		if ( is_wp_error( $file ) ) {
			if ( ! $dry_run ) {
				self::delete( $token );
			}
			return $file;
		}
		$title = isset( $input['title'] ) && '' !== trim( (string) $input['title'] )
			? sanitize_text_field( (string) $input['title'] )
			: sanitize_text_field( preg_replace( '/\.[^.]+$/', '', $file['name'] ) );

		if ( $dry_run ) {
			return array(
				'dry_run'  => true,
				'filename' => $file['name'],
				'mime'     => $file['type'],
				'width'    => $file['width'],
				'height'   => $file['height'],
				'bytes'    => (int) $ticket['bytes'],
				'title'    => $title,
				'post_id'  => $post_id,
			);
		}

		if ( ! function_exists( 'wp_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		if ( ! function_exists( 'wp_read_image_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}

		// wp_handle_sideload() takes the file array by reference, so it needs a variable.
		$sideload = array(
			'name'     => $file['name'],
			'type'     => $file['type'],
			'tmp_name' => $path,
			'error'    => 0,
			'size'     => (int) $ticket['bytes'],
		);
		$moved    = wp_handle_sideload(
			$sideload,
			array(
				'test_form' => false,
				'test_size' => true,
				'mimes'     => self::TYPES,
			)
		);
		if ( ! is_array( $moved ) || ! empty( $moved['error'] ) || empty( $moved['file'] ) ) {
			return new WP_Error( 'upload_failed', 'WordPress could not store the file' . ( is_array( $moved ) && ! empty( $moved['error'] ) ? ': ' . $moved['error'] : '.' ) );
		}
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => $moved['type'],
				'post_title'     => $title,
				'post_excerpt'   => isset( $input['caption'] ) ? sanitize_textarea_field( (string) $input['caption'] ) : '',
				'post_content'   => isset( $input['description'] ) ? sanitize_textarea_field( (string) $input['description'] ) : '',
				'post_status'    => 'inherit',
				'guid'           => $moved['url'],
			),
			$moved['file'],
			$post_id,
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- the file sideload just moved into the uploads directory.
			@unlink( $moved['file'] );
			return new WP_Error( 'upload_failed', 'WordPress could not create the attachment' . ( is_wp_error( $id ) ? ': ' . $id->get_error_message() : '.' ) );
		}
		if ( isset( $input['alt'] ) && '' !== (string) $input['alt'] ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( (string) $input['alt'] ) );
		}
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $moved['file'] ) );
		self::delete( $token );

		$item         = Spoko_Content_MCP::media_item( get_post( $id ) );
		$item['path'] = (string) get_post_meta( $id, '_wp_attached_file', true );
		return $item;
	}
}
