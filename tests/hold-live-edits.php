<?php
/**
 * Tests for held edits (held.php): with "hold edits to live posts" on, writes to published, private and scheduled
 * posts are stored next to the post instead of saved; reads return the held version and its hash; a Contributor may
 * propose; the review page applies (with the live-change tick and the fingerprint), sends back or discards; the
 * agent's discard-held-edit; request-publish's note; find-posts' held_edit; the preview. WordPress's real block parser,
 * stubs for the rest (the publishing test's harness, plus revisions, thumbnails and content updates).
 *
 * Run: php tests/hold-live-edits.php /path/to/wordpress spoko-content-mcp.php
 */

define( 'ABSPATH', rtrim( $argv[1], '/\\' ) . '/' );
define( 'WPINC', 'wp-includes' );

spl_autoload_register(
	function ( $class ) {
		foreach ( array( '/', '/html-api/' ) as $dir ) {
			$file = ABSPATH . WPINC . $dir . 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
			if ( is_readable( $file ) ) {
				require $file;
				return;
			}
		}
	}
);

$GLOBALS['filters'] = array();
$GLOBALS['options'] = array();
function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ]( $value, ...$args ) : $value; }
function add_action() {}
function add_filter() {}
function do_action() {}
function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
function is_admin() { return false; }
function taxonomy_exists( $taxonomy ) { return in_array( $taxonomy, array( 'category', 'post_tag' ), true ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_slash( $v ) { return $v; }
function wp_unslash( $v ) { return $v; }
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function wp_cache_delete() {}
function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
function sanitize_textarea_field( $s ) { return strip_tags( $s ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $s ) ); }
function absint( $n ) { return abs( (int) $n ); }
function add_query_arg( $key, $value, $url ) { return $url . '&' . $key . '=' . $value; }
function admin_url( $path = '' ) { return 'https://cms.example.com/wp-admin/' . $path; }
function home_url( $path = '' ) { return 'https://cms.example.com' . $path; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function get_permalink( $post ) { return 'https://cms.example.com/?p=' . $post->ID; }
function get_preview_post_link( $post ) { return 'https://cms.example.com/?p=' . $post->ID . '&preview=true'; }
function get_edit_post_link( $id ) { return "https://cms.example.com/wp-admin/post.php?post=$id&action=edit"; }
function get_current_user_id() { return $GLOBALS['user']; }
function _doing_it_wrong() {}
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function wp_timezone() { return new DateTimeZone( 'Europe/Warsaw' ); }
function get_date_from_gmt( $gmt, $format = 'Y-m-d H:i:s' ) {
	return ( new DateTimeImmutable( $gmt, new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->format( $format );
}

// Users: 7 is an agent that may edit published posts (an Editor-like account), 9 a Contributor-like agent (edit_posts
// only: edit_post on a live post is refused, as WordPress maps it to edit_published_posts), 3 an editor who approves.
$GLOBALS['user']       = 7;
$GLOBALS['user_caps']  = array(
	7 => array( 'edit_posts', 'edit_published_posts', 'unfiltered_html' ),
	9 => array( 'edit_posts' ),
	3 => array( 'edit_posts', 'edit_published_posts', 'edit_others_posts', 'publish_posts', 'unfiltered_html' ),
);
$GLOBALS['uneditable'] = array();
function current_user_can( $cap, ...$args ) {
	$caps = $GLOBALS['user_caps'][ $GLOBALS['user'] ];
	if ( 'edit_post' === $cap ) {
		$post = $GLOBALS['posts'][ $args[0] ] ?? null;
		$live = $post && in_array( $post->post_status, array( 'publish', 'private', 'future' ), true );
		return in_array( 'edit_posts', $caps, true ) && ( ! $live || in_array( 'edit_published_posts', $caps, true ) ) && ! in_array( $args[0], $GLOBALS['uneditable'], true );
	}
	if ( 'publish_post' === $cap ) {
		return in_array( 'publish_posts', $caps, true );
	}
	if ( 'read_post' === $cap ) {
		return true;
	}
	return in_array( $cap, $caps, true );
}
function get_post_type_object( $type ) { return (object) array( 'cap' => (object) array( 'edit_posts' => 'edit_posts', 'create_posts' => 'edit_posts' ) ); }
function wp_attachment_is_image( $id ) { return true; }
// The markup filter of the block tools lets everything through here; content_save_pre stands in for kses on save.
function wp_kses_post( $html ) { return $html; }
function wp_kses( $html, $allowed ) { return $html; }
function wp_kses_allowed_html( $context ) { return array(); }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }

// The review form's nonce and wp_die(): both stop the request, here with an exception.
function check_admin_referer( $action ) {
	if ( ( $GLOBALS['nonce'] ?? '' ) !== $action ) {
		throw new RuntimeException( 'nonce' );
	}
	return 1;
}
function wp_die( $message ) { throw new RuntimeException( 'die: ' . $message ); }

class WP_Error { public $code; public $message; public $data; function __construct( $c = '', $m = '', $d = '' ) { $this->code = $c; $this->message = $m; $this->data = $d; } function get_error_code() { return $this->code; } function get_error_message() { return $this->message; } function get_error_data() { return $this->data; } }
class WP_Post {
	public $ID = 0; public $post_type = 'post'; public $post_status = 'draft'; public $post_content = ''; public $post_title = 'A title';
	public $post_name = ''; public $post_excerpt = ''; public $post_author = 7; public $post_parent = 0; public $post_mime_type = '';
	public $post_date = '0000-00-00 00:00:00'; public $post_date_gmt = '0000-00-00 00:00:00'; public $meta = array();
	public $post_modified = '2026-12-01 10:00:00'; public $post_modified_gmt = '2026-12-01 09:00:00';
	public function __construct( $post = null ) { foreach ( $post ? get_object_vars( $post ) : array() as $k => $v ) { $this->$k = $v; } }
}

// Posts, their meta and their updates.
$GLOBALS['posts']   = array();
$GLOBALS['updates'] = array();
function add_post( $id, $fields ) {
	$post     = new WP_Post( (object) $fields );
	$post->ID = $id;
	$GLOBALS['posts'][ $id ] = $post;
	return $post;
}
function get_post( $id ) { return isset( $GLOBALS['posts'][ $id ] ) ? clone $GLOBALS['posts'][ $id ] : null; }
function get_post_type( $id ) { return isset( $GLOBALS['posts'][ $id ] ) ? $GLOBALS['posts'][ $id ]->post_type : false; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['posts'][ $id ]->meta[ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['posts'][ $id ]->meta[ $key ] = $value; return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['posts'][ $id ]->meta[ $key ] ); return true; }
function get_post_thumbnail_id( $post ) { return (int) ( ( is_object( $post ) ? $post : get_post( $post ) )->meta['_thumbnail_id'] ?? 0 ); }
function wp_get_object_terms( $id, $taxonomies, $args ) { return $GLOBALS['posts'][ $id ]->meta['terms'] ?? array(); }
function wp_update_post( $postarr, $wp_error = false ) {
	if ( ! empty( $GLOBALS['update_fails'] ) ) {
		return new WP_Error( 'db_update_error', 'Could not update post in the database.' );
	}
	$GLOBALS['updates'][] = $postarr + array( 'by' => $GLOBALS['user'] );
	$post                 = $GLOBALS['posts'][ $postarr['ID'] ];
	foreach ( array( 'post_status', 'post_date', 'post_date_gmt', 'post_content', 'post_title', 'post_excerpt' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = $postarr[ $field ];
		}
	}
	if ( array_intersect_key( $postarr, array_flip( array( 'post_content', 'post_title', 'post_excerpt' ) ) ) ) {
		// WordPress keeps a revision of every content, title or excerpt change: newest first.
		$GLOBALS['revisions'][ $postarr['ID'] ] = array( 1000 + count( $GLOBALS['updates'] ) => true ) + ( $GLOBALS['revisions'][ $postarr['ID'] ] ?? array() );
	}
	return $postarr['ID'];
}
function wp_get_post_revisions( $id, $args = array() ) { return array_slice( $GLOBALS['revisions'][ $id ] ?? array(), 0, 1, true ); }
$GLOBALS['revision_meta'] = array();
function update_metadata( $type, $id, $key, $value ) { $GLOBALS['revision_meta'][ $id ][ $key ] = $value; return true; }
function set_post_thumbnail( $id, $thumb ) { $GLOBALS['posts'][ $id ]->meta['_thumbnail_id'] = $thumb; return true; }
function delete_post_thumbnail( $id ) { unset( $GLOBALS['posts'][ $id ]->meta['_thumbnail_id'] ); return true; }
function nocache_headers() { $GLOBALS['nocache'] = true; }
define( 'OBJECT', 'OBJECT' );
function get_the_title( $post ) { return $post->post_title; }
function get_page_by_path( $path ) { return null; }
function get_posts( $args ) {
	$GLOBALS['get_posts_args'] = $args;
	$found                     = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( in_array( $post->post_type, (array) $args['post_type'], true ) && in_array( $post->post_status, (array) $args['post_status'], true ) && ! in_array( $post->ID, $args['post__not_in'] ?? array(), true ) ) {
			$found[] = clone $post;
		}
	}
	return $found;
}
function url_to_postid( $url ) { return $GLOBALS['url_posts'][ $url ] ?? 0; }
function get_attached_file( $id ) { return $GLOBALS['attached_files'][ $id ] ?? false; }
$GLOBALS['upload_basedir'] = sys_get_temp_dir() . '/spoko-publishing-' . getmypid();
function wp_get_upload_dir() { return array( 'baseurl' => 'https://cms.example.com/wp-content/uploads', 'basedir' => $GLOBALS['upload_basedir'] ); }

// HTTP for the external link check: transients in memory, WordPress's URL safety rule for private addresses, and
// Requests::request_multiple() answering from $GLOBALS['http'] (URL => status, or 'timeout') and logging each round.
$GLOBALS['transients'] = array();
function get_transient( $key ) { return $GLOBALS['transients'][ $key ] ?? false; }
function set_transient( $key, $value, $ttl ) { $GLOBALS['transients'][ $key ] = $value; $GLOBALS['transient_ttl'][ $key ] = $ttl; return true; }
function wp_http_validate_url( $url ) {
	$host = parse_url( $url, PHP_URL_HOST );
	return preg_match( '/^(10\.|127\.|192\.168\.|localhost$)/', (string) $host ) ? false : $url;
}
class WP_Http {
	public static function make_absolute_url( $maybe, $url ) { return 0 === strpos( $maybe, 'http' ) ? $maybe : rtrim( $url, '/' ) . $maybe; }
	public function block_request( $url ) { return in_array( parse_url( $url, PHP_URL_HOST ), $GLOBALS['blocked_hosts'] ?? array(), true ); }
}
class WP_HTTP_Proxy { public function is_enabled() { return false; } }
class Fake_Response { public $status_code; public $headers = array(); }
class Fake_Requests {
	public static function request_multiple( $requests, $options ) {
		$GLOBALS['http_rounds'][] = array_map( function ( $r ) { return $r['type']; }, $requests );
		if ( ! empty( $GLOBALS['http_delay'] ) ) {
			usleep( (int) ( $GLOBALS['http_delay'] * 1000000 ) );
		}
		$out = array();
		foreach ( $requests as $key => $request ) {
			$answer = $GLOBALS['http'][ $request['url'] ] ?? 200;
			if ( 'timeout' === $answer ) {
				$out[ $key ] = new Exception( 'cURL error 28: Operation timed out' );
				continue;
			}
			if ( is_array( $answer ) ) {
				$answer = 'GET' === $request['type'] ? $answer[1] : $answer[0];
			}
			$response              = new Fake_Response();
			$response->status_code = (int) $answer;
			if ( isset( $GLOBALS['http_location'][ $request['url'] ] ) ) {
				$response->headers['location'] = $GLOBALS['http_location'][ $request['url'] ];
			}
			$out[ $key ] = $response;
		}
		return $out;
	}
}
class_alias( 'Fake_Requests', 'WpOrg\Requests\Requests' );

// $wpdb with an in-memory options table, enough for the lock rows.
class Fake_WPDB {
	public $options    = 'wp_options';
	public $rows       = array();
	public $last_error = '';
	public function suppress_errors( $on = true ) { return false; }
	public function prepare( $query, ...$args ) {
		$i = 0;
		return preg_replace_callback( '/%s/', function () use ( &$i, $args ) { return "'" . addslashes( (string) $args[ $i++ ] ) . "'"; }, $query );
	}
	public function query( $sql ) {
		if ( preg_match( "/^INSERT IGNORE INTO wp_options \\(option_name, option_value, autoload\\) VALUES \\('([^']*)', '([^']*)', 'off'\\)$/", $sql, $m ) ) {
			if ( isset( $this->rows[ $m[1] ] ) ) {
				return 0;
			}
			$this->rows[ $m[1] ] = $m[2];
			return 1;
		}
		if ( preg_match( "/^UPDATE wp_options SET option_value = '([^']*)' WHERE option_name = '([^']*)' AND option_value = '([^']*)'$/", $sql, $m ) ) {
			if ( ! isset( $this->rows[ $m[2] ] ) || $this->rows[ $m[2] ] !== $m[3] ) {
				return 0;
			}
			$changed             = $m[1] !== $m[3];
			$this->rows[ $m[2] ] = $m[1];
			return $changed ? 1 : 0;
		}
		if ( preg_match( "/^DELETE FROM wp_options WHERE option_name = '([^']*)' AND option_value = '([^']*)'$/", $sql, $m ) ) {
			if ( isset( $this->rows[ $m[1] ] ) && $this->rows[ $m[1] ] === $m[2] ) {
				unset( $this->rows[ $m[1] ] );
				return 1;
			}
			return 0;
		}
		throw new RuntimeException( "Unexpected query: $sql" );
	}
	public function get_var( $sql ) {
		if ( preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '([^']*)'$/", $sql, $m ) ) {
			return $this->rows[ $m[1] ] ?? null;
		}
		throw new RuntimeException( "Unexpected query: $sql" );
	}
}
$GLOBALS['wpdb'] = new Fake_WPDB();

require ABSPATH . WPINC . '/compat.php';
foreach ( array( 'compat-utf8', 'utf8', 'html-api/html5-named-character-references' ) as $file ) {
	if ( is_readable( ABSPATH . WPINC . "/$file.php" ) ) {
		require_once ABSPATH . WPINC . "/$file.php";
	}
}
require ABSPATH . WPINC . '/class-wp-block-parser-block.php';
require ABSPATH . WPINC . '/class-wp-block-parser-frame.php';
require ABSPATH . WPINC . '/class-wp-block-parser.php';
require ABSPATH . WPINC . '/blocks.php';
require __DIR__ . '/post-types-stub.php';
require $argv[2];
require dirname( $argv[2] ) . '/review.php';

$pass = 0;
$fail = 0;
function check( $name, $ok ) {
	global $pass, $fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$ok ? $pass++ : $fail++;
}
function abilities() {
	$m = new ReflectionMethod( 'Spoko_Content_MCP', 'abilities' );
	return $m->invoke( null );
}
function code( $r ) {
	return is_wp_error( $r ) ? $r->get_error_code() : 'ok';
}
function para( $text ) {
	return "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
}
function live( $id, $status = 'publish', $text = 'Live' ) {
	return add_post( $id, array( 'post_status' => $status, 'post_content' => para( $text ) ) );
}
function hash_of( $id ) {
	return md5( $GLOBALS['posts'][ $id ]->post_content );
}
// The content_hash an agent reads (the held version when there is one).
function read_hash( $id ) {
	return Spoko_Content_MCP::get_outline( array( 'post_id' => $id ) )['content_hash'];
}
function replace( $id, $text, $input = array() ) {
	return Spoko_Content_MCP::replace_block( $input + array( 'post_id' => $id, 'path' => '0', 'markup' => para( $text ), 'expected_hash' => read_hash( $id ) ) );
}
function record( $id ) {
	return Spoko_Content_MCP_Held::get( $id );
}
function as_user( $user, callable $fn ) {
	$before          = $GLOBALS['user'];
	$GLOBALS['user'] = $user;
	try {
		return $fn();
	} finally {
		$GLOBALS['user'] = $before;
	}
}
// What the review page would post for this post's held edit now.
function edit_form( $id, $extra = array() ) {
	$record = record( $id );
	return $extra + array(
		'record_id'    => $record['id'],
		'fingerprint'  => Spoko_Content_MCP_Held::fingerprint( get_post( $id ), $record ),
		'replace_live' => '',
		'comment'      => '',
	);
}
function hold( $on ) {
	$GLOBALS['options']['spoko_content_mcp_settings'] = array( 'hold_live_edits' => $on );
}
function updates_of( $id ) {
	return array_values( array_filter( $GLOBALS['updates'], function ( $u ) use ( $id ) { return $u['ID'] === $id && isset( $u['post_content'] ); } ) );
}
// An image attachment for featured images.
add_post( 500, array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/jpeg' ) );
add_post( 501, array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/jpeg' ) );

// ---------------------------------------------------------------------------------------------------------
// Switch off: nothing changes
// ---------------------------------------------------------------------------------------------------------

$tools = abilities();
check( 'off by default: no discard-held-edit', ! isset( $tools['spoko-content/discard-held-edit'] ) );
check( 'off by default: write descriptions do not mention the hold', false === strpos( $tools['spoko-content/replace-block']['input_schema']['properties']['expected_hash']['description'], 'held' ) );
live( 1 );
$r = replace( 1, 'Changed' );
check( 'off: a published post is saved live', true === $r['saved'] && ! isset( $r['held'] ) && para( 'Changed' ) === $GLOBALS['posts'][1]->post_content && null === record( 1 ) );
check( 'off: reads carry no held field', ! isset( Spoko_Content_MCP::get_outline( array( 'post_id' => 1 ) )['held'] ) );
check( 'off: a Contributor cannot use the tools on a published post', false === as_user( 9, function () { return Spoko_Content_MCP::can_edit_input_post( array( 'post_id' => 1 ) ); } ) );

// ---------------------------------------------------------------------------------------------------------
// Switch on: registration
// ---------------------------------------------------------------------------------------------------------

hold( true );
$tools = abilities();
check( 'on: discard-held-edit is registered, destructive, closed schema', isset( $tools['spoko-content/discard-held-edit'] ) && true === $tools['spoko-content/discard-held-edit']['meta']['annotations']['destructive'] && false === $tools['spoko-content/discard-held-edit']['input_schema']['additionalProperties'] );
check( 'on: write descriptions tell the agent about held and review_url', false !== strpos( $tools['spoko-content/replace-block']['input_schema']['properties']['expected_hash']['description'], 'review_url' ) );
check( 'reads take version held|live', array( 'held', 'live' ) === $tools['spoko-content/get-outline']['input_schema']['properties']['version']['enum'] );
$GLOBALS['filters']['spoko_content_mcp_hold_live_edits'] = function ( $hold, $post ) { return $post && 7 === $post->ID ? false : $hold; };
check( 'the filter decides per post', true === Spoko_Content_MCP_Held::enabled( null ) && false === Spoko_Content_MCP_Held::enabled( live( 7 ) ) );
unset( $GLOBALS['filters']['spoko_content_mcp_hold_live_edits'] );

// ---------------------------------------------------------------------------------------------------------
// Which posts are held
// ---------------------------------------------------------------------------------------------------------

add_post( 2, array( 'post_status' => 'draft', 'post_content' => para( 'Draft' ) ) );
$r = replace( 2, 'Draft 2' );
check( 'a draft is saved as before', true === $r['saved'] && ! isset( $r['held'] ) && para( 'Draft 2' ) === $GLOBALS['posts'][2]->post_content );

$before = count( $GLOBALS['updates'] );
live( 10 );
$r = replace( 10, 'Proposed' );
check( 'publish: held, the live post is untouched', true === $r['saved'] && true === $r['held'] && para( 'Live' ) === $GLOBALS['posts'][10]->post_content && count( $GLOBALS['updates'] ) === $before );
check( 'publish: no revision yet, a review link with kind=edit, a preview link with the record', null === $r['revision_id'] && false !== strpos( $r['review_url'], 'kind=edit' ) && false !== strpos( $r['preview_link'], 'spoko_held=' . record( 10 )['id'] ) );
check( 'publish: the result hash is the held version\'s', md5( para( 'Proposed' ) ) === $r['content_hash'] );
$record = record( 10 );
check( 'record: content, base hash, author, open', para( 'Proposed' ) === $record['content'] && md5( para( 'Live' ) ) === $record['base_hash'] && 7 === $record['author'] && 'open' === $record['review']['state'] && ! array_key_exists( 'thumbnail', $record ) );
live( 11, 'private' );
live( 12, 'future' );
check( 'private and scheduled posts are held too', true === replace( 11, 'P' )['held'] && true === replace( 12, 'F' )['held'] && para( 'Live' ) === $GLOBALS['posts'][12]->post_content );

// ---------------------------------------------------------------------------------------------------------
// Reads and stacking
// ---------------------------------------------------------------------------------------------------------

$outline = Spoko_Content_MCP::get_outline( array( 'post_id' => 10 ) );
check( 'get-outline returns the held version and the held field', md5( para( 'Proposed' ) ) === $outline['content_hash'] && 'open' === $outline['held']['state'] && false === $outline['held']['live_changed'] );
$blocks = Spoko_Content_MCP::get_blocks( array( 'post_id' => 10, 'paths' => array( '0' ) ) );
check( 'get-blocks returns the held markup', false !== strpos( $blocks['blocks'][0]['markup'], 'Proposed' ) && isset( $blocks['held'] ) );
$live_read = Spoko_Content_MCP::get_outline( array( 'post_id' => 10, 'version' => 'live' ) );
check( 'version live reads the published content', hash_of( 10 ) === $live_read['content_hash'] );
check( 'validate-post checks the held version', md5( para( 'Proposed' ) ) === Spoko_Content_MCP::validate_post( array( 'post_id' => 10 ) )['content_hash'] );

$r = Spoko_Content_MCP::replace_block( array( 'post_id' => 10, 'path' => '0', 'markup' => para( 'Nope' ), 'expected_hash' => hash_of( 10 ) ) );
check( 'a write with the live hash is stale, and says why', 'stale_hash' === code( $r ) && false !== strpos( $r->get_error_message(), 'held' ) );
$first = record( 10 )['id'];
$r     = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 10, 'path' => '0', 'position' => 'after', 'markup' => para( 'Second' ), 'expected_hash' => read_hash( 10 ) ) );
check( 'a second edit stacks on the held version', true === $r['held'] && false !== strpos( record( 10 )['content'], 'Proposed' ) && false !== strpos( record( 10 )['content'], 'Second' ) && para( 'Live' ) === $GLOBALS['posts'][10]->post_content );
check( 'each change gets a new record id; the base stays', $first !== record( 10 )['id'] && md5( para( 'Live' ) ) === record( 10 )['base_hash'] );

$r = replace( 10, 'Dry', array( 'dry_run' => true ) );
check( 'dry run: held true, nothing stored', true === $r['dry_run'] && true === $r['held'] && false === strpos( record( 10 )['content'], 'Dry' ) );

live( 13 );
replace( 13, 'Temp' );
$r = replace( 13, 'Live' );
check( 'editing back to the live content drops the hold', true === $r['saved'] && false === $r['held'] && null === record( 13 ) && hash_of( 13 ) === $r['content_hash'] );

$GLOBALS['filters']['spoko_content_mcp_held_max_bytes'] = function () { return 200; };
live( 14 );
$r = replace( 14, str_repeat( 'Long text ', 50 ) );
check( 'over the size cap: held_too_large, nothing stored', 'held_too_large' === code( $r ) && null === record( 14 ) );
unset( $GLOBALS['filters']['spoko_content_mcp_held_max_bytes'] );

// ---------------------------------------------------------------------------------------------------------
// Featured image
// ---------------------------------------------------------------------------------------------------------

live( 15 );
$GLOBALS['posts'][15]->meta['_thumbnail_id'] = 500;
$r = Spoko_Content_MCP::set_featured_image( array( 'post_id' => 15, 'featured_media' => 501 ) );
check( 'featured image is held, the live one stays', true === $r['held'] && 500 === $r['previous'] && 500 === $GLOBALS['posts'][15]->meta['_thumbnail_id'] && 501 === record( 15 )['thumbnail'] && 500 === record( 15 )['base_thumb'] );
$r = Spoko_Content_MCP::set_featured_image( array( 'post_id' => 15, 'featured_media' => 0 ) );
check( 'previous is the held image; 0 holds a removal', 501 === $r['previous'] && 0 === record( 15 )['thumbnail'] );
Spoko_Content_MCP_Held::forget( 15 );
check( 'the held image is stored in its own meta, not in the record', 0 === $GLOBALS['posts'][15]->meta[ Spoko_Content_MCP_Held::THUMB_META ] && ! isset( $GLOBALS['posts'][15]->meta[ Spoko_Content_MCP_Held::META ]['thumbnail'] ) && 0 === record( 15 )['thumbnail'] );
$r = Spoko_Content_MCP::set_featured_image( array( 'post_id' => 15, 'featured_media' => 500 ) );
check( 'back to the live image with unchanged content drops the hold', false === $r['held'] && null === record( 15 ) && ! isset( $GLOBALS['posts'][15]->meta[ Spoko_Content_MCP_Held::THUMB_META ] ) );

// ---------------------------------------------------------------------------------------------------------
// Contributor-level agent (H4) and HTML filtering of a proposal
// ---------------------------------------------------------------------------------------------------------

live( 20 );
check( 'on: a Contributor may propose an edit to a published post', true === as_user( 9, function () { return Spoko_Content_MCP::can_edit_input_post( array( 'post_id' => 20 ) ); } ) );
$GLOBALS['filters']['content_save_pre'] = function ( $content ) {
	// kses for users without unfiltered_html, as WordPress adds it.
	return current_user_can( 'unfiltered_html' ) ? $content : str_replace( '<script>x()</script>', '', $content );
};
$r = as_user( 9, function () { return replace( 20, 'Hi<script>x()</script>' ); } );
check( 'the proposal is held, filtered as the Contributor\'s own save would be', true === $r['held'] && true === $r['content_filtered_on_save'] && false === strpos( record( 20 )['content'], 'script' ) && para( 'Live' ) === $GLOBALS['posts'][20]->post_content );
unset( $GLOBALS['filters']['content_save_pre'] );
add_post( 21, array( 'post_status' => 'draft', 'post_content' => para( 'D' ) ) );
$GLOBALS['uneditable'] = array( 21 );
check( 'a Contributor cannot touch a draft it may not edit', false === as_user( 9, function () { return Spoko_Content_MCP::can_edit_input_post( array( 'post_id' => 21 ) ); } ) );
$GLOBALS['uneditable'] = array();
live( 22 );
$hash                                  = read_hash( 22 );
$GLOBALS['posts'][22]->post_status     = 'draft'; // A person unpublished it after the permission check.
$GLOBALS['uneditable']                 = array( 22 );
$r = as_user( 9, function () use ( $hash ) { return Spoko_Content_MCP::replace_block( array( 'post_id' => 22, 'path' => '0', 'markup' => para( 'X' ), 'expected_hash' => $hash ) ); } );
check( 'a post that stopped being held is not saved live for a proposer', 'cannot_edit' === code( $r ) && para( 'Live' ) === $GLOBALS['posts'][22]->post_content );
$GLOBALS['uneditable'] = array();
check( 'find-posts lists live posts a Contributor may propose edits to, with held_edit', in_array( 20, array_column( as_user( 9, function () { return Spoko_Content_MCP::find_posts( array( 'limit' => 50 ) ); } )['posts'], 'id' ), true ) );
$found = array_column( Spoko_Content_MCP::find_posts( array( 'limit' => 50 ) )['posts'], null, 'id' );
check( 'find-posts: held_edit set on a held post, null elsewhere', 'open' === $found[10]['held_edit']['state'] && null === $found[2]['held_edit'] );

// ---------------------------------------------------------------------------------------------------------
// The review page: apply, send back, discard
// ---------------------------------------------------------------------------------------------------------

check( 'a Contributor cannot decide on a held edit', 'cannot_edit' === code( as_user( 9, function () { return Spoko_Content_MCP_Held::decide( 20, 'apply', edit_form( 20 ) ); } ) ) );
check( 'a wrong record id is refused', 'no_held' === code( as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 10, 'apply', edit_form( 10, array( 'record_id' => 'old' ) ) ); } ) ) );
check( 'a fingerprint from before a change is refused', 'changed' === code( as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 10, 'apply', edit_form( 10, array( 'fingerprint' => 'x' ) ) ); } ) ) );

$r = as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 10, 'send_back', edit_form( 10, array( 'comment' => 'Shorter, please.' ) ) ); } );
check( 'send back keeps the edit with the comment', 'edit_sent_back' === $r && 'sent_back' === record( 10 )['review']['state'] && 'Shorter, please.' === record( 10 )['review']['comment'] );
check( 'the agent reads the comment', 'Shorter, please.' === Spoko_Content_MCP::get_outline( array( 'post_id' => 10 ) )['held']['comment'] );
replace( 10, 'Shorter' );
check( 'a new change reopens it', 'open' === record( 10 )['review']['state'] );

$form = edit_form( 10 );
$r    = as_user( 3, function () use ( $form ) { return Spoko_Content_MCP_Held::decide( 10, 'apply', $form ); } );
$last = end( $GLOBALS['updates'] );
check( 'apply saves the held content as the approver, with a revision', 'applied' === $r && false !== strpos( $GLOBALS['posts'][10]->post_content, 'Shorter' ) && 3 === $last['by'] && null === record( 10 ) );
$rev = array_key_first( $GLOBALS['revisions'][10] );
check( 'the revision says the agent wrote it, who changed it last and who approved', 7 === $GLOBALS['revision_meta'][ $rev ]['_spoko_content_mcp_applied']['agent'] && 7 === $GLOBALS['revision_meta'][ $rev ]['_spoko_content_mcp_applied']['updated_by'] && 3 === $GLOBALS['revision_meta'][ $rev ]['_spoko_content_mcp_applied']['approver'] );

// A person edits the live post while an edit waits.
live( 30 );
replace( 30, 'Agent' );
$form                               = edit_form( 30 );
$GLOBALS['posts'][30]->post_content = para( 'Person' );
check( 'a live change after the page loaded: the fingerprint refuses', 'changed' === code( as_user( 3, function () use ( $form ) { return Spoko_Content_MCP_Held::decide( 30, 'apply', $form ); } ) ) );
check( 'the agent sees live_changed', true === Spoko_Content_MCP::get_outline( array( 'post_id' => 30 ) )['held']['live_changed'] );
check( 'apply without the tick is refused', 'live_changed' === code( as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 30, 'apply', edit_form( 30 ) ); } ) ) && para( 'Person' ) === $GLOBALS['posts'][30]->post_content );
check( 'apply with the tick replaces the person\'s change', 'applied' === as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 30, 'apply', edit_form( 30, array( 'replace_live' => '1' ) ) ); } ) && para( 'Agent' ) === $GLOBALS['posts'][30]->post_content );

// Featured image applied with the content.
$GLOBALS['posts'][15]->meta['_thumbnail_id'] = 500;
Spoko_Content_MCP::set_featured_image( array( 'post_id' => 15, 'featured_media' => 501 ) );
as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 15, 'apply', edit_form( 15 ) ); } );
check( 'apply sets the held featured image, without touching unchanged content', 501 === $GLOBALS['posts'][15]->meta['_thumbnail_id'] && array() === updates_of( 15 ) );

$r = as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 11, 'discard', edit_form( 11 ) ); } );
check( 'discard on the page drops the edit; the live post stays', 'discarded' === $r && null === record( 11 ) && para( 'Live' ) === $GLOBALS['posts'][11]->post_content );

// The form handler: nonce, then kind=edit goes to the held edit's decision.
$GLOBALS['nonce'] = '';
$threw            = false;
try {
	as_user( 3, function () { return Spoko_Content_MCP_Review::handle( array( 'post' => 12, 'kind' => 'edit', 'decision' => 'discard' ) + edit_form( 12 ) ); } );
} catch ( RuntimeException $e ) {
	$threw = 'nonce' === $e->getMessage();
}
check( 'the form needs its nonce', $threw && null !== record( 12 ) );
$GLOBALS['nonce'] = 'spoko_content_review_12';
$url              = as_user( 3, function () { return Spoko_Content_MCP_Review::handle( array( 'post' => 12, 'kind' => 'edit', 'decision' => 'discard' ) + edit_form( 12 ) ); } );
check( 'kind=edit: decided by the held edit, back to its page with the outcome', null === record( 12 ) && false !== strpos( $url, 'kind=edit' ) && false !== strpos( $url, 'spoko_review=discarded' ) );

// ---------------------------------------------------------------------------------------------------------
// discard-held-edit and request-publish
// ---------------------------------------------------------------------------------------------------------

live( 40 );
replace( 40, 'Held' );
check( 'discard-held-edit with the live hash is stale', 'stale_hash' === code( Spoko_Content_MCP_Held::discard( array( 'post_id' => 40, 'expected_hash' => hash_of( 40 ) ) ) ) );
$r = Spoko_Content_MCP_Held::discard( array( 'post_id' => 40, 'expected_hash' => read_hash( 40 ), 'dry_run' => true ) );
check( 'discard-held-edit dry run keeps it', true === $r['dry_run'] && null !== record( 40 ) );
$r = Spoko_Content_MCP_Held::discard( array( 'post_id' => 40, 'expected_hash' => read_hash( 40 ) ) );
check( 'discard-held-edit drops it and returns the live hash', true === $r['saved'] && null === record( 40 ) && hash_of( 40 ) === $r['content_hash'] );
check( 'nothing held: nothing_held', 'nothing_held' === code( Spoko_Content_MCP_Held::discard( array( 'post_id' => 40, 'expected_hash' => hash_of( 40 ) ) ) ) );

replace( 40, 'Held again' );
$r = Spoko_Content_MCP_Publishing::request_publish( array( 'post_id' => 40, 'expected_hash' => read_hash( 40 ), 'note' => 'Fixed the intro.' ) );
check( 'request-publish on a published post with a held edit attaches the note', true === $r['saved'] && true === $r['held'] && 'Fixed the intro.' === record( 40 )['note'] && 'publish' === $GLOBALS['posts'][40]->post_status );
live( 41 );
check( 'request-publish on a published post without one stays not_a_draft', 'not_a_draft' === code( Spoko_Content_MCP_Publishing::request_publish( array( 'post_id' => 41, 'expected_hash' => hash_of( 41 ) ) ) ) );

// ---------------------------------------------------------------------------------------------------------
// Preview and other plugins' meta copies
// ---------------------------------------------------------------------------------------------------------

class Fake_Query { public $main = true; public function is_main_query() { return $this->main; } }
Spoko_Content_MCP::set_featured_image( array( 'post_id' => 40, 'featured_media' => 501 ) );
$_GET['spoko_held'] = record( 40 )['id'];
$original           = get_post( 40 );
$shown              = as_user( 3, function () use ( $original ) { return Spoko_Content_MCP_Held::preview_posts( array( $original ), new Fake_Query() ); } );
check( 'preview: an editor sees a copy with the held content', false !== strpos( $shown[0]->post_content, 'Held again' ) && $shown[0] !== $original && para( 'Live' ) === $original->post_content );
check( 'preview: the held featured image is read for the previewed post only', '501' === Spoko_Content_MCP_Held::preview_thumbnail( null, 40, '_thumbnail_id', true ) && null === Spoko_Content_MCP_Held::preview_thumbnail( null, 41, '_thumbnail_id', true ) );
$GLOBALS['uneditable'] = array( 40 );
$shown                 = Spoko_Content_MCP_Held::preview_posts( array( $original ), new Fake_Query() );
check( 'preview: a viewer who cannot edit the post sees the live one', $shown[0] === $original );
$GLOBALS['uneditable'] = array();
unset( $_GET['spoko_held'] );
check( 'without the query argument nothing changes', array( $original ) === Spoko_Content_MCP_Held::preview_posts( array( $original ), new Fake_Query() ) );
check( 'Polylang and Duplicate Post do not copy a held edit', array( 'a' ) === Spoko_Content_MCP_Held::without_meta( array( 'a', Spoko_Content_MCP_Held::META ) ) && in_array( Spoko_Content_MCP_Held::META, Spoko_Content_MCP_Held::with_meta( array() ), true ) );

// ---------------------------------------------------------------------------------------------------------
// update-live-fields: title, excerpt and SEO fields
// ---------------------------------------------------------------------------------------------------------

function fields( $id, $input ) {
	return Spoko_Content_MCP_Fields::update_live( $input + array( 'post_id' => $id, 'expected_hash' => read_hash( $id ) ) );
}
function outline_of( $id, $version = 'held' ) {
	return Spoko_Content_MCP::get_outline( array( 'post_id' => $id, 'version' => $version ) );
}
$tool = abilities()['spoko-content/update-live-fields'] ?? null;
check( 'update-live-fields is registered while edits are held, not destructive, closed schema', $tool && false === $tool['meta']['annotations']['destructive'] && false === $tool['input_schema']['additionalProperties'] );
hold( false );
check( 'and only then', ! isset( abilities()['spoko-content/update-live-fields'] ) );
hold( true );

live( 60 );
$r = fields( 60, array( 'seo' => array( 'title' => 'T' ) ) );
check( 'no SEO plugin: seo_inactive, nothing held, seo reads null', 'seo_inactive' === code( $r ) && null === record( 60 ) && null === outline_of( 60 )['seo'] );
$GLOBALS['filters']['spoko_content_mcp_seo_meta'] = function () { return Spoko_Content_MCP_Fields::RANK_MATH + array( 'robots' => 'rank_math_robots' ); };
check( 'no field but the three', array( 'title', 'description', 'focus_keyword' ) === array_keys( Spoko_Content_MCP_Fields::seo_map() ) );
$GLOBALS['posts'][60]->meta['rank_math_description'] = 'Old description';
$GLOBALS['posts'][60]->post_excerpt                  = 'Old excerpt';
check( 'nothing sent: nothing_to_update', 'nothing_to_update' === code( fields( 60, array() ) ) );
check( 'an empty title is refused', 'no_title' === code( fields( 60, array( 'title' => ' <b></b> ' ) ) ) );
check( 'a stale hash is refused', 'stale_hash' === code( fields( 60, array( 'title' => 'X', 'expected_hash' => 'old' ) ) ) );
add_post( 61, array( 'post_status' => 'draft', 'post_content' => para( 'Draft' ) ) );
check( 'a draft is not for this tool', 'not_held' === code( fields( 61, array( 'title' => 'X' ) ) ) && 'A title' === $GLOBALS['posts'][61]->post_title );

$change = array( 'title' => 'New <i>title</i>', 'seo' => array( 'title' => '%title% | %category%', 'description' => 'New description' ) );
$r      = fields( 60, $change + array( 'dry_run' => true ) );
check( 'dry run: previous and current, nothing held', true === $r['dry_run'] && 'Old description' === $r['previous']['seo']['description'] && 'New title' === $r['current']['title'] && array( 'title', 'seo.title', 'seo.description' ) === $r['changed'] && null === record( 60 ) );
$r = fields( 60, $change );
check( 'held with a review link, the published post unchanged', true === $r['held'] && ! empty( $r['review_url'] ) && 'A title' === $GLOBALS['posts'][60]->post_title && 'Old description' === $GLOBALS['posts'][60]->meta['rank_math_description'] && ! isset( $GLOBALS['posts'][60]->meta['rank_math_title'] ) );
check( 'a Rank Math variable is kept whole', '%title% | %category%' === $r['current']['seo']['title'] );
$held = outline_of( 60 );
$pub  = outline_of( 60, 'live' );
check( 'reads show the held fields, version live the published ones', 'New title' === $held['title'] && 'New description' === $held['seo']['description'] && 'Old excerpt' === $held['excerpt'] && 'A title' === $pub['title'] && 'Old description' === $pub['seo']['description'] && '' === $pub['seo']['title'] );
replace( 60, 'With content' );
check( 'a content edit joins the same held edit', 'New title' === record( 60 )['fields']['title'] && para( 'With content' ) === record( 60 )['content'] );
fields( 60, array( 'title' => 'A title' ) );
check( 'the published value again withdraws that field only', array( 'seo.title', 'seo.description' ) === array_keys( record( 60 )['fields'] ) && array( 'seo.title', 'seo.description' ) === array_keys( record( 60 )['base_fields'] ) );
fields( 60, array( 'title' => 'New title', 'excerpt' => '' ) );

$form = edit_form( 60 );
$GLOBALS['posts'][60]->meta['rank_math_description'] = 'Changed by a person';
check( 'a field changed live meanwhile: live_changed, and the old page is refused', true === outline_of( 60 )['held']['live_changed'] && 'changed' === code( as_user( 3, function () use ( $form ) { return Spoko_Content_MCP_Held::decide( 60, 'apply', $form ); } ) ) );
check( 'approving then needs the tick', 'live_changed' === code( as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 60, 'apply', edit_form( 60 ) ); } ) ) );
$GLOBALS['posts'][60]->meta['rank_math_description'] = 'Old description';
$GLOBALS['update_fails'] = true;
$r                       = as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 60, 'apply', edit_form( 60 ) ); } );
check( 'a failed save leaves the SEO fields as published and the edit held', 'db_update_error' === code( $r ) && 'Old description' === $GLOBALS['posts'][60]->meta['rank_math_description'] && ! isset( $GLOBALS['posts'][60]->meta['rank_math_title'] ) && null !== record( 60 ) );
unset( $GLOBALS['update_fails'] );
$r    = as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 60, 'apply', edit_form( 60 ) ); } );
$post = $GLOBALS['posts'][60];
check( 'approved: content, title, excerpt and SEO fields saved in one update', 'applied' === $r && 'New title' === $post->post_title && '' === $post->post_excerpt && para( 'With content' ) === $post->post_content && 'New description' === $post->meta['rank_math_description'] && '%title% | %category%' === $post->meta['rank_math_title'] && 1 === count( array_filter( $GLOBALS['updates'], function ( $u ) { return 60 === $u['ID']; } ) ) );
check( 'the hold is gone', null === record( 60 ) );

$before = $GLOBALS['revision_meta'];
fields( 60, array( 'seo' => array( 'title' => '' ) ) );
$r = as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 60, 'apply', edit_form( 60 ) ); } );
check( 'SEO alone: an empty value deletes the meta, the post is saved, no older revision is marked', 'applied' === $r && ! array_key_exists( 'rank_math_title', $GLOBALS['posts'][60]->meta ) && $before === $GLOBALS['revision_meta'] && 2 === count( array_filter( $GLOBALS['updates'], function ( $u ) { return 60 === $u['ID']; } ) ) );
fields( 60, array( 'seo' => array( 'title' => 'Waiting' ) ) );
$map = $GLOBALS['filters']['spoko_content_mcp_seo_meta'];
unset( $GLOBALS['filters']['spoko_content_mcp_seo_meta'] );
$r = as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 60, 'apply', edit_form( 60 ) ); } );
check( 'SEO plugin turned off before the approval: refused, the edit stays held', 'seo_inactive' === code( $r ) && 'Waiting' === record( 60 )['fields']['seo.title'] );
$GLOBALS['filters']['spoko_content_mcp_seo_meta'] = $map;
$r = as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 60, 'apply', edit_form( 60 ) ); } );
check( 'turned on again: the same edit applies', 'applied' === $r && 'Waiting' === $GLOBALS['posts'][60]->meta['rank_math_title'] );
fields( 60, array( 'title' => 'Again' ) );
$r = fields( 60, array( 'title' => 'New title' ) );
check( 'back to the published values: nothing is held', false === $r['held'] && null === record( 60 ) );
unset( $GLOBALS['filters']['spoko_content_mcp_seo_meta'] );

// A record from before this version has no fields.
live( 62 );
$GLOBALS['posts'][62]->meta[ Spoko_Content_MCP_Held::META ] = array( 'id' => 'old', 'content' => para( 'Old hold' ), 'base_hash' => hash_of( 62 ), 'base_thumb' => 0, 'author' => 7, 'updated_by' => 7, 'created' => 1, 'updated' => 1, 'note' => '', 'review' => array( 'state' => 'open', 'comment' => '' ) );
check( 'an edit held by an older version still applies', 'applied' === as_user( 3, function () { return Spoko_Content_MCP_Held::decide( 62, 'apply', edit_form( 62 ) ); } ) && para( 'Old hold' ) === $GLOBALS['posts'][62]->post_content );

// A held edit stays held after the switch goes off, until a person decides.
hold( false );
$r = replace( 20, 'Still held' );
check( 'switch off later: a post with a held edit still routes through it', true === $r['held'] && para( 'Live' ) === $GLOBALS['posts'][20]->post_content );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
