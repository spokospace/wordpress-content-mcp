<?php
/**
 * Settings → Spoko Content Editor: the warnings and the status of the setup (values in effect), the switches a site
 * could only set in wp-config.php before (a constant still wins and locks its field), how to connect an MCP
 * client, the tools an agent gets, and the accounts with an application password that can do more than the tools
 * need.
 *
 * @package spoko-content-mcp
 */

defined( 'ABSPATH' ) || exit;

final class Spoko_Content_MCP_Settings {

	const PAGE = 'spoko-content-mcp';

	const GROUP = 'spoko_content_mcp';

	/**
	 * Capabilities no tool needs, with what they allow. The application password works for the whole REST API with
	 * the user's role, so an account that has them can do this outside the plugin's checks. The owner decides
	 * whether that is acceptable (an Editor publishes and deletes); only manage_options is never right for an agent.
	 */
	const EXTRA_CAPS = array(
		'manage_options'      => 'change site settings and plugins (never use this account for an agent)',
		'unfiltered_html'     => 'save raw HTML',
		'delete_others_posts' => "delete other people's posts",
		'publish_posts'       => 'publish',
		// Only listed when edits to published posts are held: such an account bypasses the hold through the REST API.
		'edit_published_posts' => 'change published posts without approval',
	);

	/**
	 * Main plugin file, for the link on the Plugins screen.
	 *
	 * @var string
	 */
	private static $file = '';

	/**
	 * Hook suffix of the settings screen (what add_options_page() returned), to load the copy script there only.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hooks the screen up.
	 *
	 * @param string $file Main plugin file.
	 */
	public static function init( string $file ): void {
		self::$file = $file;
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'plugin_action_links', array( __CLASS__, 'action_links' ), 10, 2 );
	}

	public static function register(): void {
		register_setting(
			self::GROUP,
			Spoko_Content_MCP::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}

	public static function menu(): void {
		$hook       = add_options_page(
			__( 'Spoko Content Editor for MCP', 'spoko-content-mcp' ),
			__( 'Spoko Content Editor', 'spoko-content-mcp' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
		self::$hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Loads the clipboard script WordPress ships, on this screen only, with the few lines that wire the Copy
	 * button. The button is hidden until the script runs, so without JavaScript the configuration is still there
	 * to select by hand.
	 *
	 * @param string $hook_suffix The admin screen being loaded.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( '' === self::$hook || self::$hook !== $hook_suffix ) {
			return;
		}
		wp_enqueue_script( 'clipboard' );
		wp_add_inline_script( 'clipboard', self::copy_script() );
	}

	/**
	 * The script behind the Copy button: a click copies the button's data-clipboard-text, and the result is written
	 * as text into the status element named by data-status, which is a live region, so it is announced too. It runs
	 * in the footer, after the markup it looks for. ClipboardJS 2 calls a copy a success whenever there was text to
	 * select, even when the browser refused the copy command, so the script also keeps the answer of the browser's
	 * own copy command and reports a failure when that was "no".
	 */
	public static function copy_script(): string {
		return <<<'JS'
( function () {
	var buttons = document.querySelectorAll( '.spoko-content-mcp-copy' );
	if ( ! buttons.length || 'undefined' === typeof ClipboardJS ) {
		return;
	}
	var browserCopied = false;
	var execCommand = document.execCommand;
	document.execCommand = function ( command ) {
		var done = execCommand.apply( document, arguments );
		if ( 'copy' === command ) {
			browserCopied = done;
		}
		return done;
	};
	Array.prototype.forEach.call( buttons, function ( button ) {
		button.style.display = '';
	} );
	function say( button, attribute ) {
		var status = document.getElementById( button.getAttribute( 'data-status' ) );
		if ( status ) {
			status.textContent = button.getAttribute( attribute );
		}
	}
	var clipboard = new ClipboardJS( '.spoko-content-mcp-copy' );
	clipboard.on( 'success', function ( event ) {
		say( event.trigger, browserCopied ? 'data-copied' : 'data-failed' );
		browserCopied = false;
		event.clearSelection();
	} );
	clipboard.on( 'error', function ( event ) {
		say( event.trigger, 'data-failed' );
	} );
}() );
JS;
	}

	/**
	 * Adds "Settings" to the plugin's row on the Plugins screen.
	 *
	 * @param array  $links       Action links.
	 * @param string $plugin_file Plugin file relative to the plugins directory.
	 * @return array
	 */
	public static function action_links( $links, $plugin_file ) {
		if ( plugin_basename( self::$file ) !== $plugin_file ) {
			return $links;
		}
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'spoko-content-mcp' ) . '</a>' );
		return $links;
	}

	/**
	 * Keeps only known keys with valid values. A field locked by its constant is not posted (it is disabled), so
	 * it keeps what was saved before; an invalid media address is refused with a notice and the old one kept.
	 *
	 * @param mixed $input The posted option value.
	 * @return array
	 */
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$previous = get_option( Spoko_Content_MCP::SETTINGS_OPTION, array() );
		$previous = is_array( $previous ) ? $previous : array();
		$output   = array();

		// Each key is handled by name: a new setting gets its own branch here, never a generic one.
		foreach ( array_keys( Spoko_Content_MCP::SETTINGS ) as $key ) {
			if ( Spoko_Content_MCP::setting_locked( $key ) ) {
				if ( array_key_exists( $key, $previous ) ) {
					$output[ $key ] = $previous[ $key ];
				}
			} elseif ( 'create_drafts' === $key ) {
				$output[ $key ] = ! empty( $input[ $key ] );
				if ( Spoko_Content_MCP::setting( $key ) !== $output[ $key ] ) {
					self::notice(
						'restart_client',
						__( 'create-draft was turned on or off. MCP clients read the tool list when they start, so restart them to see the change.', 'spoko-content-mcp' ),
						'info'
					);
				}
			} elseif ( 'create_terms' === $key ) {
				$output[ $key ] = ! empty( $input[ $key ] );
				if ( Spoko_Content_MCP::setting( $key ) !== $output[ $key ] ) {
					self::notice(
						'restart_client_terms',
						__( 'create-term was turned on or off. MCP clients read the tool list when they start, so restart them to see the change.', 'spoko-content-mcp' ),
						'info'
					);
				}
			} elseif ( 'hold_live_edits' === $key ) {
				$output[ $key ] = ! empty( $input[ $key ] );
				if ( Spoko_Content_MCP::setting( $key ) !== $output[ $key ] ) {
					self::notice(
						'restart_client_hold',
						__( 'Holding edits to published posts was turned on or off, which adds or removes discard-held-edit. Restart MCP clients to see the change.', 'spoko-content-mcp' ),
						'info'
					);
				}
			} elseif ( 'media_upload' === $key ) {
				$output[ $key ] = ! empty( $input[ $key ] );
				if ( Spoko_Content_MCP::setting( $key ) !== $output[ $key ] ) {
					self::notice(
						'restart_client_upload',
						__( 'Media upload was turned on or off, which adds or removes prepare-media-upload and upload-media. Restart MCP clients to see the change.', 'spoko-content-mcp' ),
						'info'
					);
				}
			} elseif ( 'media_base' === $key ) {
				$output[ $key ] = self::sanitize_media_base( $input[ $key ] ?? '', (string) ( $previous[ $key ] ?? '' ) );
			} elseif ( 'publish_mode' === $key ) {
				$mode           = isset( $input[ $key ] ) ? (string) $input[ $key ] : '';
				$current        = Spoko_Content_MCP::setting( $key );
				$output[ $key ] = in_array( $mode, Spoko_Content_MCP_Publishing::MODES, true ) ? $mode : $current;
				if ( $current !== $output[ $key ] ) {
					self::notice(
						'restart_client_publish',
						__( 'The publish mode changed, which adds or removes request-publish and publish-post. Restart MCP clients to see the change.', 'spoko-content-mcp' ),
						'info'
					);
				}
			}
		}
		return $output;
	}

	/**
	 * An http(s) URL with a host, without a trailing slash (so the field shows what is used), or '' to clear it.
	 * Anything else is refused with a notice and the previous value kept.
	 *
	 * @param mixed  $value    The posted value.
	 * @param string $previous The saved value.
	 */
	private static function sanitize_media_base( $value, string $previous ): string {
		$base = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $base ) {
			return '';
		}
		$clean = esc_url_raw( $base, array( 'http', 'https' ) );
		if ( '' === $clean || '' === (string) wp_parse_url( $clean, PHP_URL_HOST ) ) {
			self::notice(
				'bad_media_base',
				__( 'The public media address must be an http or https URL. The previous value was kept.', 'spoko-content-mcp' )
			);
			return $previous;
		}
		return rtrim( $clean, '/' );
	}

	/**
	 * Adds a notice once. WordPress runs the sanitizer twice on the first save (update_option() falls through to
	 * add_option(), which sanitizes again), so a plain add_settings_error() would show every notice twice.
	 */
	private static function notice( string $code, string $message, string $type = 'error' ): void {
		foreach ( get_settings_errors( Spoko_Content_MCP::SETTINGS_OPTION ) as $error ) {
			if ( $code === $error['code'] ) {
				return;
			}
		}
		add_settings_error( Spoko_Content_MCP::SETTINGS_OPTION, $code, $message, $type );
	}

	/**
	 * The client configuration for @automattic/mcp-wordpress-remote with this site's endpoint.
	 */
	public static function client_config( string $endpoint ): string {
		$config = array(
			'mcpServers' => array(
				'spoko-content' => array(
					'command' => 'npx',
					'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
					'env'     => array(
						'WP_API_URL'      => $endpoint,
						'WP_API_USERNAME' => 'agent-user',
						'WP_API_PASSWORD' => 'application password',
					),
				),
			),
		);
		return (string) wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * What a user can do beyond the tools' needs (see EXTRA_CAPS).
	 *
	 * @param WP_User $user The user.
	 * @return string[]
	 */
	public static function extra_caps( $user ): array {
		$reasons = array();
		foreach ( self::EXTRA_CAPS as $cap => $reason ) {
			// In direct mode publishing is what the agent's account is for.
			if ( 'publish_posts' === $cap && 'direct' === Spoko_Content_MCP_Publishing::mode() ) {
				continue;
			}
			if ( 'edit_published_posts' === $cap && ! Spoko_Content_MCP_Held::enabled() ) {
				continue;
			}
			if ( user_can( $user, $cap ) ) {
				$reasons[] = $reason;
			}
		}
		return $reasons;
	}

	/**
	 * Users of this site with at least one application password.
	 *
	 * @return WP_User[]
	 */
	private static function agent_accounts(): array {
		$users = get_users(
			array(
				'meta_key'     => WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin screen, one query
				'meta_compare' => 'EXISTS',
				'number'       => 100,
			)
		);
		return array_values(
			array_filter(
				$users,
				function ( $user ) {
					return array() !== WP_Application_Passwords::get_user_application_passwords( $user->ID );
				}
			)
		);
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$endpoint = rest_url( Spoko_Content_MCP::REST_NAMESPACE . '/' . Spoko_Content_MCP::REST_ROUTE );
		$option   = Spoko_Content_MCP::SETTINGS_OPTION;
		$users    = self::agent_accounts();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Spoko Content Editor for MCP', 'spoko-content-mcp' ); ?></h1>
			<?php // Notices from saving are printed by WordPress (options-head.php), as on every Settings page. ?>
			<?php self::render_warnings( $users ); ?>

			<h2><?php esc_html_e( 'Status', 'spoko-content-mcp' ); ?></h2>
			<?php self::render_status( $users, $endpoint ); ?>

			<h2 id="spoko-content-mcp-connect"><?php esc_html_e( 'Connect an MCP client', 'spoko-content-mcp' ); ?></h2>
			<p>
				<?php esc_html_e( 'Endpoint:', 'spoko-content-mcp' ); ?>
				<code><?php echo esc_html( $endpoint ); ?></code>
			</p>
			<p>
				<?php
				printf(
					/* translators: %s: link to the user profile */
					esc_html__( 'Create a separate WordPress user for the agent with the smallest role that works (Contributor to prepare drafts, Author for its own posts, Editor for everyone\'s), never an administrator, and give it an application password in its %s. Then add this to your MCP client:', 'spoko-content-mcp' ),
					'<a href="' . esc_url( admin_url( 'users.php' ) ) . '">' . esc_html__( 'user profile', 'spoko-content-mcp' ) . '</a>'
				);
				?>
			</p>
			<?php $config = self::client_config( $endpoint ); ?>
			<pre style="max-width:48rem;overflow:auto;padding:12px;background:#fff;border:1px solid #c3c4c7"><code style="background:none;padding:0"><?php echo esc_html( $config ); ?></code></pre>
			<p>
				<?php // Hidden until the script runs (display, not the hidden attribute: WordPress's .button rule would show it): without JavaScript the configuration above is selected by hand. ?>
				<button type="button" class="button spoko-content-mcp-copy" style="display:none" data-clipboard-text="<?php echo esc_attr( $config ); ?>" data-status="spoko-content-mcp-copy-status" data-copied="<?php echo esc_attr__( 'Copied.', 'spoko-content-mcp' ); ?>" data-failed="<?php echo esc_attr__( 'Copying failed. Select the configuration and copy it by hand.', 'spoko-content-mcp' ); ?>"><?php esc_html_e( 'Copy the configuration', 'spoko-content-mcp' ); ?></button>
				<span id="spoko-content-mcp-copy-status" role="status"></span>
			</p>
			<p class="description"><?php esc_html_e( 'Most clients read the tool list once, when they start. Restart the client after changing a setting that adds or removes a tool.', 'spoko-content-mcp' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<h2><?php esc_html_e( 'Tools', 'spoko-content-mcp' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Drafts', 'spoko-content-mcp' ); ?></th>
						<td>
							<?php $locked = Spoko_Content_MCP::setting_locked( 'create_drafts' ); ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[create_drafts]" value="1" <?php checked( Spoko_Content_MCP::setting( 'create_drafts' ) ); ?> <?php disabled( $locked ); ?>>
								<?php esc_html_e( 'Let agents create new posts and pages as drafts (create-draft). Drafts are never published by the plugin.', 'spoko-content-mcp' ); ?>
							</label>
							<?php self::render_lock_note( 'create_drafts' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Categories and tags', 'spoko-content-mcp' ); ?></th>
						<td>
							<?php $locked = Spoko_Content_MCP::setting_locked( 'create_terms' ); ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[create_terms]" value="1" <?php checked( Spoko_Content_MCP::setting( 'create_terms' ) ); ?> <?php disabled( $locked ); ?>>
								<?php esc_html_e( 'Let agents create categories and tags (create-term). It changes the structure of the site, so the account needs the right to create terms (an Editor, not an Author or Contributor); a term that already exists is returned, not duplicated.', 'spoko-content-mcp' ); ?>
							</label>
							<?php self::render_lock_note( 'create_terms' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Publishing', 'spoko-content-mcp' ); ?></th>
						<td>
							<?php self::render_publish_modes(); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Published posts', 'spoko-content-mcp' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[hold_live_edits]" value="1" <?php checked( Spoko_Content_MCP::setting( 'hold_live_edits' ) ); ?> <?php disabled( Spoko_Content_MCP::setting_locked( 'hold_live_edits' ) ); ?>>
								<?php esc_html_e( 'Edits to published, private and scheduled posts wait for approval. The agent\'s change is held next to the post; a person applies it on Posts > Agent requests, and only then is the post saved.', 'spoko-content-mcp' ); ?>
							</label>
							<div class="notice notice-info inline"><p><?php esc_html_e( 'This holds the plugin\'s tools. An agent account with edit_published_posts (Author, Editor) can still change published posts through the REST API; a Contributor account can only propose.', 'spoko-content-mcp' ); ?></p></div>
							<?php self::render_lock_note( 'hold_live_edits' ); ?>
						</td>
					</tr>
				</table>
				<?php self::render_tools(); ?>

				<h2><?php esc_html_e( 'Media', 'spoko-content-mcp' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Upload', 'spoko-content-mcp' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[media_upload]" value="1" <?php checked( Spoko_Content_MCP::setting( 'media_upload' ) ); ?> <?php disabled( Spoko_Content_MCP::setting_locked( 'media_upload' ) ); ?>>
								<?php esc_html_e( 'Let agents add images to the media library (prepare-media-upload, upload-media). The agent gets a one-time URL, valid for ten minutes, and sends the file to it; only JPEG, PNG, GIF, WebP and AVIF up to 20 MB are accepted, and the account needs the upload_files capability.', 'spoko-content-mcp' ); ?>
							</label>
							<?php self::render_lock_note( 'media_upload' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="spoko-content-mcp-media-base"><?php esc_html_e( 'Public media address', 'spoko-content-mcp' ); ?></label></th>
						<td>
							<input type="url" class="regular-text code" id="spoko-content-mcp-media-base" name="<?php echo esc_attr( $option ); ?>[media_base]" value="<?php echo esc_attr( Spoko_Content_MCP::setting( 'media_base' ) ); ?>" placeholder="https://example.com/images" <?php disabled( Spoko_Content_MCP::setting_locked( 'media_base' ) ); ?>>
							<p class="description">
								<?php
								$uploads = wp_get_upload_dir();
								printf(
									/* translators: %s: the uploads URL */
									esc_html__( 'For headless sites that serve the uploads under their own address: link-images then links there instead of %s. Leave empty to use the WordPress address.', 'spoko-content-mcp' ),
									'<code>' . esc_html( $uploads['baseurl'] ) . '</code>'
								);
								?>
							</p>
							<?php self::render_lock_note( 'media_base' ); ?>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<h2 id="spoko-content-mcp-accounts"><?php esc_html_e( 'Accounts with an application password', 'spoko-content-mcp' ); ?></h2>
			<?php self::render_accounts( $users ); ?>
		</div>
		<?php
	}

	private static function render_publish_modes(): void {
		$option = Spoko_Content_MCP::SETTINGS_OPTION;
		$locked = Spoko_Content_MCP::setting_locked( 'publish_mode' );
		$modes  = array(
			'off'      => __( 'Off: no publishing tool. A person publishes in WordPress, as before.', 'spoko-content-mcp' ),
			'approval' => __( 'Approval (default): the agent asks with request-publish and gets a review link; a person approves on Posts > Agent requests, which publishes or schedules the post under that person\'s account.', 'spoko-content-mcp' ),
			'direct'   => __( 'Direct: also publish-post, which publishes and schedules without anyone\'s click.', 'spoko-content-mcp' ),
		);
		echo '<fieldset>';
		foreach ( $modes as $mode => $label ) {
			printf(
				'<label style="display:block;margin-bottom:6px"><input type="radio" name="%s[publish_mode]" value="%s" %s %s> %s</label>',
				esc_attr( $option ),
				esc_attr( $mode ),
				checked( Spoko_Content_MCP::setting( 'publish_mode' ), $mode, false ),
				disabled( $locked, true, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Direct mode means an agent can put content live without a person, for example after reading instructions planted in a page it was asked to summarize. It also needs an agent account with publish_posts (Author or Editor). Use it only for automated pipelines you trust.', 'spoko-content-mcp' ) . '</p></div>';
		self::render_lock_note( 'publish_mode' );
	}

	private static function render_lock_note( string $key ): void {
		$filter = Spoko_Content_MCP::SETTINGS[ $key ]['filter'];
		if ( Spoko_Content_MCP::setting_locked( $key ) ) {
			echo '<p class="description">';
			printf(
				/* translators: %s: constant name */
				esc_html__( 'Set in wp-config.php (%s), so it cannot be changed here.', 'spoko-content-mcp' ),
				'<code>' . esc_html( Spoko_Content_MCP::SETTINGS[ $key ]['constant'] ) . '</code>'
			);
			echo '</p>';
		}
		if ( has_filter( $filter ) ) {
			echo '<p class="description">';
			printf(
				/* translators: %s: filter name */
				esc_html__( 'Code on this site uses the filter %s, which can change this value.', 'spoko-content-mcp' ),
				'<code>' . esc_html( $filter ) . '</code>'
			);
			echo '</p>';
		}
	}

	private static function adapter_active(): bool {
		return class_exists( 'WP\MCP\Core\McpAdapter' );
	}

	/**
	 * The warning notices under the title, each only while it is true: the MCP Adapter is not active, publishing is
	 * in Direct mode (the mode in effect, so also when code on the site forces it), an administrator account has an
	 * application password. None of them can be dismissed. With none true nothing is printed.
	 *
	 * @param WP_User[] $users The accounts with an application password (agent_accounts()).
	 */
	public static function render_warnings( array $users ): void {
		if ( ! self::adapter_active() ) {
			echo '<div class="notice notice-warning inline"><p>';
			printf(
				/* translators: %s: link to the MCP Adapter */
				esc_html__( 'The %s plugin is not active, so no MCP client can reach the tools.', 'spoko-content-mcp' ),
				'<a href="https://github.com/WordPress/mcp-adapter" style="text-decoration:underline">MCP Adapter</a>'
			);
			echo '</p></div>';
		}

		if ( 'direct' === Spoko_Content_MCP_Publishing::mode() ) {
			echo '<div class="notice notice-warning inline"><p>';
			echo '<strong>' . esc_html__( 'Publishing is in Direct mode.', 'spoko-content-mcp' ) . '</strong> ';
			echo esc_html__( 'An agent can publish and schedule posts without a person approving them. Use this only for automated pipelines you trust.', 'spoko-content-mcp' );
			echo '</p></div>';
		}

		$links = array();
		foreach ( self::administrators( $users ) as $user ) {
			$links[] = '<a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '" style="text-decoration:underline">' . esc_html( $user->user_login ) . '</a>';
		}
		if ( array() !== $links ) {
			echo '<div class="notice notice-warning inline"><p>';
			printf(
				/* translators: %s: the account names, each a link to the profile */
				esc_html( _n( 'An administrator account has an application password: %s.', 'Administrator accounts have an application password: %s.', count( $links ), 'spoko-content-mcp' ) ),
				implode( ', ', $links ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- links built above from escaped parts.
			);
			echo ' ' . esc_html__( 'A client that signs in with it can change settings, plugins and users, not only content. Give the agent its own account with a smaller role.', 'spoko-content-mcp' );
			echo ' <a href="#spoko-content-mcp-accounts" style="text-decoration:underline">' . esc_html__( 'Review the accounts', 'spoko-content-mcp' ) . '</a>';
			echo '</p></div>';
		}
	}

	/**
	 * The accounts that can manage the whole site (manage_options): an agent signing in with one gets all of it.
	 *
	 * @param WP_User[] $users The accounts with an application password.
	 * @return WP_User[]
	 */
	private static function administrators( array $users ): array {
		return array_values(
			array_filter(
				$users,
				function ( $user ) {
					return user_can( $user, 'manage_options' );
				}
			)
		);
	}

	/**
	 * Where the value in effect of a setting comes from, when it is not the saved one: a constant in wp-config.php
	 * or code on the site (the filter has the last word, so a filter that changed the value wins over a constant).
	 * An empty string when nothing but the saved setting (or the default) decides.
	 *
	 * @param string      $key       A key of SETTINGS.
	 * @param bool|string $effective The value in effect (after the filter).
	 */
	public static function source_note( string $key, $effective ): string {
		$spec     = Spoko_Content_MCP::SETTINGS[ $key ];
		$locked   = Spoko_Content_MCP::setting_locked( $key );
		$filtered = (bool) has_filter( $spec['filter'] );
		$base     = Spoko_Content_MCP::setting( $key );
		if ( 'publish_mode' === $key ) {
			$base = strtolower( trim( $base ) );
			$base = in_array( $base, Spoko_Content_MCP_Publishing::MODES, true ) ? $base : $spec['default'];
		}

		if ( $filtered && $base !== $effective ) {
			if ( $locked ) {
				return sprintf(
					/* translators: 1: filter name, 2: constant name */
					__( 'Set by code on this site (the filter %1$s), which overrides wp-config.php (%2$s).', 'spoko-content-mcp' ),
					$spec['filter'],
					$spec['constant']
				);
			}
			return sprintf(
				/* translators: %s: filter name */
				__( 'Set by code on this site (the filter %s), not by the saved setting.', 'spoko-content-mcp' ),
				$spec['filter']
			);
		}
		$note = '';
		if ( $locked ) {
			$note = sprintf(
				/* translators: %s: constant name */
				__( 'Fixed in wp-config.php (%s).', 'spoko-content-mcp' ),
				$spec['constant']
			);
		}
		if ( $filtered ) {
			$note = trim(
				$note . ' ' . sprintf(
					/* translators: %s: filter name */
					__( 'Code on this site uses the filter %s, which can change this value.', 'spoko-content-mcp' ),
					$spec['filter']
				)
			);
		}
		return $note;
	}

	/**
	 * The status: what is in effect now, after wp-config.php and after code on the site, so what an agent can do
	 * today. (The fields below show the saved value; the line on tools arrives with the tool list.)
	 *
	 * @param WP_User[] $users    The accounts with an application password (agent_accounts()).
	 * @param string    $endpoint This site's MCP endpoint.
	 */
	public static function render_status( array $users, string $endpoint ): void {
		$mode = Spoko_Content_MCP_Publishing::mode();
		$held = Spoko_Content_MCP_Held::enabled();

		$rows = array();

		if ( self::adapter_active() ) {
			$version = defined( 'WP_MCP_VERSION' ) ? ' ' . WP_MCP_VERSION : '';
			$rows[]  = array(
				__( 'MCP Adapter', 'spoko-content-mcp' ),
				'<strong>' . esc_html__( 'Active', 'spoko-content-mcp' ) . '</strong>' . esc_html( $version ) . '. '
				. sprintf(
					/* translators: %s: the endpoint address */
					esc_html__( 'Clients connect to %s.', 'spoko-content-mcp' ),
					'<code>' . esc_html( $endpoint ) . '</code>'
				),
				'',
			);
		} else {
			$rows[] = array(
				__( 'MCP Adapter', 'spoko-content-mcp' ),
				'<strong>' . esc_html__( 'Not active', 'spoko-content-mcp' ) . '</strong>. ' . esc_html__( 'No MCP client can reach the tools until the plugin is active.', 'spoko-content-mcp' ),
				'',
			);
		}

		$modes  = array(
			'off'      => array( __( 'Off', 'spoko-content-mcp' ), __( 'There is no publishing tool. A person publishes in WordPress.', 'spoko-content-mcp' ) ),
			'approval' => array( __( 'Approval', 'spoko-content-mcp' ), __( 'An agent asks, and a person approves on Posts → Agent requests.', 'spoko-content-mcp' ) ),
			'direct'   => array( __( 'Direct', 'spoko-content-mcp' ), __( 'An agent publishes and schedules without anyone\'s approval.', 'spoko-content-mcp' ) ),
		);
		$rows[] = array(
			__( 'Publishing', 'spoko-content-mcp' ),
			'<strong>' . esc_html( $modes[ $mode ][0] ) . '</strong>. ' . esc_html( $modes[ $mode ][1] ),
			self::source_note( 'publish_mode', $mode ),
		);

		$rows[] = array(
			__( 'Published posts', 'spoko-content-mcp' ),
			$held
				? '<strong>' . esc_html__( 'Edits are held', 'spoko-content-mcp' ) . '</strong>. ' . esc_html__( 'Edits to published posts wait for approval on Posts → Agent requests.', 'spoko-content-mcp' )
				: '<strong>' . esc_html__( 'Edits are not held', 'spoko-content-mcp' ) . '</strong>. ' . esc_html__( 'Edits to published posts are saved at once; they do not wait for approval.', 'spoko-content-mcp' ),
			self::source_note( 'hold_live_edits', $held ),
		);

		if ( array() === $users ) {
			$accounts = '<strong>' . esc_html__( 'None yet', 'spoko-content-mcp' ) . '</strong>. '
				. esc_html__( 'No user has an application password yet, so no client can connect.', 'spoko-content-mcp' )
				. ' <a href="#spoko-content-mcp-connect" style="text-decoration:underline">' . esc_html__( 'Connect an MCP client', 'spoko-content-mcp' ) . '</a> '
				. esc_html__( 'shows how to set one up.', 'spoko-content-mcp' );
		} else {
			$more     = count(
				array_filter(
					$users,
					function ( $user ) {
						return array() !== self::extra_caps( $user );
					}
				)
			);
			$accounts = '<strong>' . esc_html(
				sprintf(
					/* translators: %d: number of accounts */
					_n( '%d account has an application password.', '%d accounts have an application password.', count( $users ), 'spoko-content-mcp' ),
					count( $users )
				)
			) . '</strong> '
				. esc_html(
					sprintf(
						/* translators: 1: number of administrator accounts, 2: number of accounts that can do more than the tools need */
						__( 'Administrators: %1$d. Can do more than the tools need: %2$d.', 'spoko-content-mcp' ),
						count( self::administrators( $users ) ),
						$more
					)
				)
				. ' <a href="#spoko-content-mcp-accounts" style="text-decoration:underline">' . esc_html__( 'Review the accounts', 'spoko-content-mcp' ) . '</a>';
		}
		$rows[] = array( __( 'Accounts', 'spoko-content-mcp' ), $accounts, '' );
		?>
		<table class="widefat striped" style="max-width:48rem">
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $row[0] ); ?></th>
						<td>
							<?php echo wp_kses_post( $row[1] ); ?>
							<?php if ( '' !== $row[2] ) : ?>
								<br><span class="description"><?php echo esc_html( $row[2] ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * The plugin's tools as they are registered now (settings and filters applied): the abilities the MCP server is
	 * created with. Not everything in the plugin's category, which other plugins share (SPOKO Enhanced WP REST API
	 * registers its abilities there, and this plugin's server does not offer them).
	 *
	 * @return WP_Ability[]
	 */
	public static function tools(): array {
		$names = Spoko_Content_MCP::tool_names();
		$tools = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( in_array( $ability->get_name(), $names, true ) ) {
				$tools[] = $ability;
			}
		}
		return $tools;
	}

	private static function render_tools(): void {
		$tools = self::tools();
		if ( array() === $tools ) {
			return;
		}
		?>
		<p><?php esc_html_e( 'What an agent gets now. Every tool still runs with the agent account\'s own capabilities.', 'spoko-content-mcp' ); ?></p>
		<table class="widefat striped" style="max-width:48rem">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Tool', 'spoko-content-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Access', 'spoko-content-mcp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $tools as $ability ) :
					$hints = (array) $ability->get_meta_item( 'annotations', array() );
					if ( ! empty( $hints['readonly'] ) ) {
						$access = __( 'reads', 'spoko-content-mcp' );
					} elseif ( ! empty( $hints['destructive'] ) ) {
						$access = __( 'writes, replaces content (clients may ask first)', 'spoko-content-mcp' );
					} else {
						$access = __( 'writes', 'spoko-content-mcp' );
					}
					?>
					<tr>
						<td><code><?php echo esc_html( str_replace( Spoko_Content_MCP::CATEGORY . '/', '', $ability->get_name() ) ); ?></code></td>
						<td><?php echo esc_html( $access ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: comma-separated post type names, e.g. "post, page, case_study". */
					__( 'Post types the tools work on (filter spoko_content_mcp_post_types): %s.', 'spoko-content-mcp' ),
					implode( ', ', Spoko_Content_MCP::post_types() )
				)
			);
			?>
		</p>
		<?php
	}

	/**
	 * @param WP_User[] $users The accounts with an application password (agent_accounts()).
	 */
	private static function render_accounts( array $users ): void {
		if ( array() === $users ) {
			echo '<p>' . esc_html__( 'No user has an application password yet.', 'spoko-content-mcp' ) . '</p>';
			return;
		}
		$roles = wp_roles()->role_names;
		?>
		<p><?php esc_html_e( 'An application password works for the whole REST API with the user\'s role, not only for these tools. If one of these accounts is used by an agent, check that it cannot do more than you want an agent to do.', 'spoko-content-mcp' ); ?></p>
		<table class="widefat striped" style="max-width:48rem">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'User', 'spoko-content-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Role', 'spoko-content-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Can also, through the REST API', 'spoko-content-mcp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $users as $user ) :
					$names   = array();
					foreach ( (array) $user->roles as $role ) {
						$names[] = isset( $roles[ $role ] ) ? translate_user_role( $roles[ $role ] ) : $role;
					}
					$reasons = self::extra_caps( $user );
					?>
					<tr>
						<td><a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>"><?php echo esc_html( $user->user_login ); ?></a></td>
						<td><?php echo esc_html( implode( ', ', $names ) ); ?></td>
						<td><?php echo array() === $reasons ? '&mdash;' : esc_html( implode( '; ', $reasons ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
