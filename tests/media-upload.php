<?php
/**
 * Tests for media upload (media-upload.php): the ticket life cycle, size and type refusals, one-time use,
 * expiry, permissions, file name sanitising, the setting that switches it on, and the result shape.
 * WordPress is stubbed; sideload, attachments and the REST layer are NOT exercised for real (see the PR).
 *
 * Run: php tests/media-upload.php
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['filters'] = array();
$GLOBALS['options'] = array();
$GLOBALS['user']    = 7;
$GLOBALS['caps']    = array( 'upload_files', 'edit_post' );
$GLOBALS['cron']    = array();
$GLOBALS['uploads'] = sys_get_temp_dir() . '/spoko-upload-test-' . getmypid();
mkdir( $GLOBALS['uploads'], 0777, true );

function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ]( $value, ...$args ) : $value; }
function add_action() {}
function add_filter() {}
function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
function is_admin() { return false; }
function __( $s ) { return $s; }
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function current_user_can( $cap ) { return in_array( $cap, $GLOBALS['caps'], true ); }
function get_current_user_id() { return $GLOBALS['user']; }
function wp_upload_dir( $time = null, $create = true ) { return array( 'basedir' => $GLOBALS['uploads'], 'baseurl' => 'http://cms.example.com/images', 'error' => false ); }
function wp_mkdir_p( $dir ) { return is_dir( $dir ) || mkdir( $dir, 0777, true ); }
function wp_basename( $p ) { return basename( $p ); }
// Stub: core also strips special characters and lower-cases nothing; enough to show the base name is kept clean.
function sanitize_file_name( $n ) { return preg_replace( '/[^A-Za-z0-9._-]+/', '-', $n ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_generate_password( $len = 12 ) { return substr( bin2hex( random_bytes( $len ) ), 0, $len ); }
function rest_url( $path ) { return ( ! empty( $GLOBALS['relative_rest_url'] ) ? '/wp-json/' : 'https://cms.example.com/wp-json/' ) . $path; }
function site_url() { return 'https://cms.example.com'; }
function wp_parse_url( $url ) { return parse_url( $url ); }
function wp_next_scheduled( $hook ) { return false; }
function wp_schedule_single_event( $time, $hook ) { $GLOBALS['cron'][] = $hook; }
// Stub of core's check: the extension decides the type, the content (getimagesize) must agree.
function wp_check_filetype_and_ext( $file, $filename, $mimes = null ) {
	$ext  = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
	$type = false;
	foreach ( (array) $mimes as $exts => $mime ) {
		if ( in_array( $ext, explode( '|', $exts ), true ) ) {
			$type = $mime;
		}
	}
	$real = @getimagesize( $file );
	if ( ! $type || ! $real || $real['mime'] !== $type ) {
		return array( 'ext' => false, 'type' => false, 'proper_filename' => false );
	}
	return array( 'ext' => $ext, 'type' => $type, 'proper_filename' => false );
}
class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $c = '', $m = '', $d = '' ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_Post { public $ID; public $post_type = 'attachment'; public $post_mime_type = 'image/png'; public $post_title = ''; }

// Attachment layer for upload-media.
$GLOBALS['attachments'] = array();
$GLOBALS['postmeta']    = array();
// By reference, like core: passing an array literal is a fatal error on a real site.
function wp_handle_sideload( &$file, $overrides ) {
	$GLOBALS['sideload_args'] = $overrides;
	$dir = $GLOBALS['uploads'] . '/2026/12';
	wp_mkdir_p( $dir );
	$name = $file['name'];
	rename( $file['tmp_name'], $dir . '/' . $name );
	return array( 'file' => $dir . '/' . $name, 'url' => 'http://cms.example.com/images/2026/12/' . $name, 'type' => $file['type'] );
}
function wp_insert_attachment( $args, $file, $parent = 0, $wp_error = false ) {
	$id = 900 + count( $GLOBALS['attachments'] );
	$GLOBALS['attachments'][ $id ] = array( 'args' => $args, 'file' => $file, 'parent' => $parent );
	$GLOBALS['postmeta'][ $id ]['_wp_attached_file'] = '2026/12/' . basename( $file );
	return $id;
}
function wp_read_image_metadata( $file ) { return array(); } // Only its existence matters: upload() loads wp-admin/includes/media.php when it is missing.
function update_post_meta( $id, $key, $value ) { $GLOBALS['postmeta'][ $id ][ $key ] = $value; }
function get_post_meta( $id, $key = '', $single = false ) { return $GLOBALS['postmeta'][ $id ][ $key ] ?? ''; }
function wp_generate_attachment_metadata( $id, $file ) { return array( 'file' => '2026/12/' . basename( $file ) ); }
function wp_update_attachment_metadata( $id, $data ) { $GLOBALS['postmeta'][ $id ]['_wp_attachment_metadata'] = $data; }
function get_post( $id ) {
	$p = new WP_Post();
	$p->ID = $id;
	$p->post_title = $GLOBALS['attachments'][ $id ]['args']['post_title'];
	return $p;
}
function get_the_title( $p ) { return $p->post_title; }
function wp_get_attachment_url( $id ) { return 'http://cms.example.com/images/' . $GLOBALS['postmeta'][ $id ]['_wp_attached_file']; }
function wp_attachment_is_image( $id ) { return true; }
function wp_get_attachment_image_src( $id, $size ) { return array( wp_get_attachment_url( $id ), 1, 1 ); }

require __DIR__ . '/post-types-stub.php';
require dirname( __DIR__ ) . '/spoko-content-mcp.php';

$pass = 0;
$fail = 0;
function check( $name, $ok ) {
	global $pass, $fail;
	if ( $ok ) {
		++$pass;
		echo "PASS $name\n";
	} else {
		++$fail;
		echo "FAIL $name\n";
	}
}
function code( $r ) { return is_wp_error( $r ) ? $r->get_error_code() : 'ok'; }
function stream( $bytes ) {
	$s = fopen( 'php://memory', 'w+b' );
	fwrite( $s, $bytes );
	rewind( $s );
	return $s;
}
function tmp_files() {
	return array_map( 'basename', glob( $GLOBALS['uploads'] . '/' . Spoko_Content_MCP_Media_Upload::DIR . '/*' ) );
}

// A real 1x1 PNG and GIF.
$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' );
$gif = base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' );
$svg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="1" height="1"/></svg>';

$M = 'Spoko_Content_MCP_Media_Upload';
$ref = new ReflectionMethod( 'Spoko_Content_MCP', 'abilities' );

// Off by default.
check( 'the tools are not registered while the setting is off', ! isset( $ref->invoke( null )['spoko-content/prepare-media-upload'] ) && ! isset( $ref->invoke( null )['spoko-content/upload-media'] ) );
check( 'prepare is refused while the setting is off', 'upload_off' === code( $M::prepare( array( 'filename' => 'a.png' ) ) ) );
$GLOBALS['options'][ Spoko_Content_MCP::SETTINGS_OPTION ] = array( 'media_upload' => true );
$abilities = $ref->invoke( null );
check( 'both tools are registered once the setting is on', isset( $abilities['spoko-content/prepare-media-upload'], $abilities['spoko-content/upload-media'] ) );

// Permissions.
foreach ( array( 'prepare-media-upload', 'upload-media' ) as $tool ) {
	$cb = $abilities[ 'spoko-content/' . $tool ]['permission_callback'];
	$GLOBALS['caps'] = array( 'upload_files' );
	$allowed = $cb();
	$GLOBALS['caps'] = array( 'edit_posts' );
	$denied = $cb();
	check( "$tool needs upload_files", true === $allowed && false === $denied );
	check( "$tool has an input schema that forbids extra fields", false === $abilities[ 'spoko-content/' . $tool ]['input_schema']['additionalProperties'] );
}
$GLOBALS['caps'] = array( 'upload_files', 'edit_post' );

// Prepare: the ticket.
$t = $M::prepare( array( 'filename' => 'polo 6r hero.png' ) );
check( 'prepare returns a ticket', is_array( $t ) && 40 === strlen( $t['upload_key'] ) && 'PUT' === $t['method'] );
check( 'the upload URL carries the token', false !== strpos( $t['upload_url'], 'spoko-media/v1/upload/' . $t['upload_key'] ) );
$GLOBALS['relative_rest_url'] = true;
$rel = $M::prepare( array( 'filename' => 'rel.png' ) );
check( 'a site that filters rest_url() to a path still gets a full upload URL', 0 === strpos( $rel['upload_url'], 'https://cms.example.com/wp-json/spoko-media/v1/upload/' ) );
unset( $GLOBALS['relative_rest_url'] );
$GLOBALS['cron'] = array( $M::PRUNE_HOOK ); // This extra prepare() scheduled one more event; the check below is about the first.
check( 'the ticket lives ten minutes and has the default byte limit', 600 === $t['expires_in'] && 20971520 === $t['max_bytes'] );
check( 'a cleanup event is scheduled', array( $M::PRUNE_HOOK ) === $GLOBALS['cron'] );
check( 'the file name is sanitised', 'polo-6r-hero.png' === $t['filename'] );
$dir = $GLOBALS['uploads'] . '/' . $M::DIR;
check( 'the folder is protected from listing and direct access', is_file( "$dir/.htaccess" ) && is_file( "$dir/index.php" ) && false !== strpos( file_get_contents( "$dir/.htaccess" ), 'Require all denied' ) );
$leak = false;
foreach ( glob( "$dir/*" ) as $f ) {
	if ( false !== strpos( basename( $f ), $t['upload_key'] ) || ( is_file( $f ) && false !== strpos( file_get_contents( $f ), $t['upload_key'] ) ) ) {
		$leak = true;
	}
}
check( 'the token is stored hashed only', ! $leak && is_file( "$dir/" . hash( 'sha256', $t['upload_key'] ) . '.json' ) );

// Refusals at prepare.
check( 'a path in the file name is cut to the base name', 'evil.png' === $M::prepare( array( 'filename' => '../../etc/evil.png' ) )['filename'] );
check( 'a backslash path is cut too', 'evil.png' === $M::prepare( array( 'filename' => 'C:\\temp\\evil.png' ) )['filename'] );
check( 'a leading dot is dropped', 'hidden.png' === $M::prepare( array( 'filename' => '.hidden.png' ) )['filename'] );
check( 'a double extension that ends in php is refused', 'bad_file_type' === code( $M::prepare( array( 'filename' => 'shell.php.txt' ) ) ) );
check( 'php is refused', 'bad_file_type' === code( $M::prepare( array( 'filename' => 'shell.php' ) ) ) );
check( 'svg is refused', 'bad_file_type' === code( $M::prepare( array( 'filename' => 'logo.svg' ) ) ) );
check( 'a name without extension is refused', 'bad_file_type' === code( $M::prepare( array( 'filename' => 'photo' ) ) ) );
check( 'a size above the limit is refused', 'upload_too_large' === code( $M::prepare( array( 'filename' => 'a.png', 'size' => 20971521 ) ) ) );
$GLOBALS['filters']['spoko_content_mcp_media_upload_max_bytes'] = function () { return 1000; };
check( 'the byte limit has a filter', 'upload_too_large' === code( $M::prepare( array( 'filename' => 'a.png', 'size' => 1001 ) ) ) && 1000 === $M::prepare( array( 'filename' => 'a.png' ) )['max_bytes'] );
unset( $GLOBALS['filters']['spoko_content_mcp_media_upload_max_bytes'] );
check( 'a declared size becomes the cap', 5000 === $M::prepare( array( 'filename' => 'a.png', 'size' => 5000 ) )['max_bytes'] );

// The PUT: token checks.
$req = function ( $token ) { return array( 'token' => $token ); };
check( 'can_put accepts a fresh ticket', true === $M::can_put( $req( $t['upload_key'] ) ) );
$e = $M::can_put( $req( str_repeat( 'a', 40 ) ) );
check( 'an unknown token is refused with 404', 'upload_not_found' === code( $e ) && 404 === $e->get_error_data()['status'] );
check( 'a malformed token is refused', 'upload_not_found' === code( $M::can_put( $req( '../x' ) ) ) );
$GLOBALS['filters']['spoko_content_mcp_media_upload'] = function () { return false; };
check( 'the endpoint is closed while the setting is off', 'upload_off' === code( $M::can_put( $req( $t['upload_key'] ) ) ) );
unset( $GLOBALS['filters']['spoko_content_mcp_media_upload'] );

// upload-media before the PUT.
check( 'upload-media before the PUT says nothing arrived', 'not_uploaded' === code( $M::upload( array( 'upload_key' => $t['upload_key'] ) ) ) );

// The PUT: refusals burn the ticket.
$big = $M::prepare( array( 'filename' => 'a.png', 'size' => 100 ) );
check( 'a body above the cap is refused', 'upload_too_large' === code( $M::store( $big['upload_key'], stream( str_repeat( 'x', 101 ) ) ) ) );
check( 'the refused ticket and its bytes are gone', 'upload_not_found' === code( $M::can_put( $req( $big['upload_key'] ) ) ) && ! glob( "$dir/" . hash( 'sha256', $big['upload_key'] ) . '*' ) );
$big = $M::prepare( array( 'filename' => 'a.png', 'size' => 100 ) );
check( 'a Content-Length above the cap is refused before any byte is read', 'upload_too_large' === code( $M::store( $big['upload_key'], stream( 'x' ), 101 ) ) && ! is_file( "$dir/" . hash( 'sha256', $big['upload_key'] ) . '.part' ) );
$e = $M::prepare( array( 'filename' => 'a.png' ) );
check( 'an empty body is refused', 'upload_empty' === code( $M::store( $e['upload_key'], stream( '' ) ) ) );
$e = $M::prepare( array( 'filename' => 'a.png' ) );
check( 'a PHP file named .png is refused', 'bad_file_type' === code( $M::store( $e['upload_key'], stream( '<?php echo 1;' ) ) ) );
$e = $M::prepare( array( 'filename' => 'a.jpg' ) );
check( 'a PNG named .jpg is refused (name and content disagree)', 'bad_file_type' === code( $M::store( $e['upload_key'], stream( $png ) ) ) );
$e = $M::prepare( array( 'filename' => 'a.png' ) );
check( 'SVG content named .png is refused', 'bad_file_type' === code( $M::store( $e['upload_key'], stream( $svg ) ) ) );
check( 'a refused file leaves nothing in the folder', array() === array_values( array_filter( tmp_files(), function ( $f ) use ( $e ) { return 0 === strpos( $f, hash( 'sha256', $e['upload_key'] ) ); } ) ) );

// The PUT: the good path and one-time use.
$r = $M::store( $t['upload_key'], stream( $png ) );
check( 'a valid image is stored', is_array( $r ) && true === $r['stored'] && strlen( $png ) === $r['bytes'] );
check( 'the stored bytes are in the protected folder', is_file( "$dir/" . hash( 'sha256', $t['upload_key'] ) . '.part' ) );
check( 'a second PUT is refused (state)', 'upload_used' === code( $M::store( $t['upload_key'], stream( $png ) ) ) );
check( 'can_put refuses a used ticket with 409', 409 === $M::can_put( $req( $t['upload_key'] ) )->get_error_data()['status'] );
// Even when the state was reset, the exclusive create keeps the one-time guarantee.
$ticket_file = "$dir/" . hash( 'sha256', $t['upload_key'] ) . '.json';
$data = json_decode( file_get_contents( $ticket_file ), true );
$data['state'] = 'pending';
file_put_contents( $ticket_file, json_encode( $data ) );
check( 'a second PUT cannot overwrite the stored file', 'upload_used' === code( $M::store( $t['upload_key'], stream( $gif ) ) ) && file_get_contents( "$dir/" . hash( 'sha256', $t['upload_key'] ) . '.part' ) === $png );
$data['state'] = 'uploaded';
file_put_contents( $ticket_file, json_encode( $data ) );

// upload-media.
$GLOBALS['user'] = 8;
check( 'another user cannot use the key', 'upload_not_found' === code( $M::upload( array( 'upload_key' => $t['upload_key'] ) ) ) );
$GLOBALS['user'] = 7;
$GLOBALS['caps'] = array( 'upload_files' );
check( 'a parent post needs edit_post', 'cannot_edit' === code( $M::upload( array( 'upload_key' => $t['upload_key'], 'post_id' => 5 ) ) ) );
$GLOBALS['caps'] = array( 'upload_files', 'edit_post' );
$d = $M::upload( array( 'upload_key' => $t['upload_key'], 'dry_run' => true, 'post_id' => 5 ) );
check( 'dry_run reports the file and creates nothing', true === $d['dry_run'] && 'image/png' === $d['mime'] && 1 === $d['width'] && 'polo-6r-hero' === $d['title'] && array() === $GLOBALS['attachments'] );
check( 'dry_run keeps the ticket', is_file( $ticket_file ) );
$res = $M::upload(
	array(
		'upload_key'  => $t['upload_key'],
		'title'       => 'Polo 6R <b>front</b>',
		'alt'         => 'Blue Polo 6R, front three-quarter view',
		'caption'     => 'Front',
		'description' => 'Hero photo',
		'post_id'     => 5,
	)
);
check( 'upload-media returns the find-media shape plus path', is_array( $res ) && 900 === $res['id'] && 'image/png' === $res['mime'] && isset( $res['url'], $res['sizes']['full'] ) && '2026/12/polo-6r-hero.png' === $res['path'] );
check( 'title, caption, description and parent are set', 'Polo 6R front' === $GLOBALS['attachments'][900]['args']['post_title'] && 'Front' === $GLOBALS['attachments'][900]['args']['post_excerpt'] && 'Hero photo' === $GLOBALS['attachments'][900]['args']['post_content'] && 5 === $GLOBALS['attachments'][900]['parent'] );
check( 'alt text is stored', 'Blue Polo 6R, front three-quarter view' === $GLOBALS['postmeta'][900]['_wp_attachment_image_alt'] );
check( 'sideload gets only image MIME types and no form test', false === $GLOBALS['sideload_args']['test_form'] && $GLOBALS['sideload_args']['mimes'] === $M::TYPES && ! isset( $GLOBALS['sideload_args']['mimes']['svg'] ) );
check( 'the ticket and its bytes are deleted after upload-media', ! is_file( $ticket_file ) && array() === glob( "$dir/" . hash( 'sha256', $t['upload_key'] ) . '*' ) );
check( 'the key cannot be used twice', 'upload_not_found' === code( $M::upload( array( 'upload_key' => $t['upload_key'] ) ) ) );

// Expiry.
$x = $M::prepare( array( 'filename' => 'late.png' ) );
$M::store( $x['upload_key'], stream( $png ) );
$xf   = "$dir/" . hash( 'sha256', $x['upload_key'] ) . '.json';
$data = json_decode( file_get_contents( $xf ), true );
$data['expires'] = time() - 1;
file_put_contents( $xf, json_encode( $data ) );
check( 'an expired ticket is refused by upload-media', 'upload_expired' === code( $M::upload( array( 'upload_key' => $x['upload_key'] ) ) ) );
check( 'and its files are deleted', array() === glob( "$dir/" . hash( 'sha256', $x['upload_key'] ) . '*' ) );
$y = $M::prepare( array( 'filename' => 'late2.png' ) );
$yf   = "$dir/" . hash( 'sha256', $y['upload_key'] ) . '.json';
$data = json_decode( file_get_contents( $yf ), true );
$data['expires'] = time() - 1;
file_put_contents( $yf, json_encode( $data ) );
check( 'an expired ticket is refused by the PUT with 410', 410 === $M::can_put( $req( $y['upload_key'] ) )->get_error_data()['status'] );
$z = $M::prepare( array( 'filename' => 'late3.png' ) );
$M::store( $z['upload_key'], stream( $png ) );
$zf   = "$dir/" . hash( 'sha256', $z['upload_key'] ) . '.json';
$data = json_decode( file_get_contents( $zf ), true );
$data['expires'] = time() - 1;
file_put_contents( $zf, json_encode( $data ) );
$M::prune();
check( 'prune deletes expired tickets with their bytes and keeps guard files', array() === glob( "$dir/" . hash( 'sha256', $z['upload_key'] ) . '*' ) && is_file( "$dir/.htaccess" ) );
$live = $M::prepare( array( 'filename' => 'live.png' ) );
$M::prune();
check( 'prune keeps live tickets', is_file( "$dir/" . hash( 'sha256', $live['upload_key'] ) . '.json' ) );

// A damaged ticket is not a crash.
file_put_contents( "$dir/" . hash( 'sha256', $live['upload_key'] ) . '.json', 'not json' );
check( 'a damaged ticket reads as unknown', 'upload_not_found' === code( $M::upload( array( 'upload_key' => $live['upload_key'] ) ) ) );

// Clean up the temp folder.
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $GLOBALS['uploads'], FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
foreach ( $it as $f ) {
	$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
}
rmdir( $GLOBALS['uploads'] );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
