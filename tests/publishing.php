<?php
/**
 * Tests for publishing: the publish modes and which tools they register, request-publish, the review page's
 * decisions (approve, schedule, send back, the nonce, the approver's rights, the fingerprint), publish-post, the
 * scheduling input (dates with and without an offset, queue) and the internal link and image check. WordPress's real
 * block parser and HTML API, stubs for the rest.
 *
 * Run: php tests/publishing.php /path/to/wordpress spoko-content-mcp.php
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

// Users: 7 is the agent, 3 an editor who approves. Capabilities per user; edit_post is refused for the post IDs in
// $GLOBALS['uneditable'].
$GLOBALS['user']       = 7;
$GLOBALS['user_caps']  = array(
	7 => array( 'edit_posts' ),
	3 => array( 'edit_posts', 'edit_others_posts', 'publish_posts' ),
);
$GLOBALS['uneditable'] = array();
function current_user_can( $cap, ...$args ) {
	$caps = $GLOBALS['user_caps'][ $GLOBALS['user'] ];
	if ( 'edit_post' === $cap ) {
		return in_array( 'edit_posts', $caps, true ) && ! in_array( $args[0], $GLOBALS['uneditable'], true );
	}
	if ( 'publish_post' === $cap ) {
		return in_array( 'publish_posts', $caps, true );
	}
	return in_array( $cap, $caps, true );
}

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
	$GLOBALS['updates'][] = $postarr + array( 'by' => $GLOBALS['user'] );
	$post                 = $GLOBALS['posts'][ $postarr['ID'] ];
	foreach ( array( 'post_status', 'post_date', 'post_date_gmt' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = $postarr[ $field ];
		}
	}
	return $postarr['ID'];
}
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
	if ( PHP_VERSION_ID < 80100 ) {
		$m->setAccessible( true );
	}
	return $m->invoke( null );
}
function code( $r ) {
	return is_wp_error( $r ) ? $r->get_error_code() : 'ok';
}
function para( $text ) {
	return "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
}
function draft( $id, $fields = array() ) {
	return add_post( $id, $fields + array( 'post_content' => para( 'Body' ) ) );
}
function hash_of( $id ) {
	return md5( $GLOBALS['posts'][ $id ]->post_content );
}
function request( $id, $input = array() ) {
	return Spoko_Content_MCP_Publishing::request_publish( $input + array( 'post_id' => $id, 'expected_hash' => hash_of( $id ) ) );
}
function publish( $id, $input = array() ) {
	return Spoko_Content_MCP_Publishing::publish_post( $input + array( 'post_id' => $id, 'expected_hash' => hash_of( $id ) ) );
}
// What the review page would post for this post now.
function form( $id, $extra = array() ) {
	$post    = get_post( $id );
	$request = Spoko_Content_MCP_Publishing::get_request( $id );
	return $extra + array(
		'request_id'  => $request['id'],
		'fingerprint' => Spoko_Content_MCP_Publishing::fingerprint( $post, $request ),
		'date'        => '',
		'comment'     => '',
	);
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
$next_year = (int) gmdate( 'Y' ) + 1;

// ---------------------------------------------------------------------------------------------------------
// Modes and registration
// ---------------------------------------------------------------------------------------------------------

$tools = abilities();
check( 'approval mode by default: request-publish is registered', isset( $tools['spoko-content/request-publish'] ) );
check( 'publish-post is not registered by default', ! isset( $tools['spoko-content/publish-post'] ) );
check( 'request-publish takes no status field and nothing outside its schema', ! isset( $tools['spoko-content/request-publish']['input_schema']['properties']['status'] ) && false === $tools['spoko-content/request-publish']['input_schema']['additionalProperties'] );
check( 'request-publish is not destructive', false === $tools['spoko-content/request-publish']['meta']['annotations']['destructive'] );
$GLOBALS['options']['spoko_content_mcp_settings'] = array( 'publish_mode' => 'off' );
$tools = abilities();
check( 'off mode: no publishing tool', ! isset( $tools['spoko-content/request-publish'] ) && ! isset( $tools['spoko-content/publish-post'] ) );
$GLOBALS['options']['spoko_content_mcp_settings'] = array( 'publish_mode' => 'direct' );
$tools = abilities();
check( 'direct mode: publish-post is registered too', isset( $tools['spoko-content/publish-post'], $tools['spoko-content/request-publish'] ) );
check( 'publish-post carries destructiveHint', true === $tools['spoko-content/publish-post']['meta']['annotations']['destructive'] );
check( 'find-posts takes a status filter and no longer needs search', isset( $tools['spoko-content/find-posts']['input_schema']['properties']['status'] ) && ! isset( $tools['spoko-content/find-posts']['input_schema']['required'] ) );
$GLOBALS['options'] = array();

// ---------------------------------------------------------------------------------------------------------
// request-publish
// ---------------------------------------------------------------------------------------------------------

draft( 10, array( 'post_title' => 'Hello' ) );
$tools = abilities();
check( 'request-publish needs only edit_post: the agent without publish_posts passes', array( 'Spoko_Content_MCP', 'can_edit_input_post' ) === $tools['spoko-content/request-publish']['permission_callback'] && Spoko_Content_MCP::can_edit_input_post( array( 'post_id' => 10 ) ) && ! current_user_can( 'publish_posts' ) );
$r = request( 10, array( 'dry_run' => true ) );
check( 'dry run: nothing changes', true === $r['dry_run'] && 'draft' === $GLOBALS['posts'][10]->post_status && ! isset( $GLOBALS['posts'][10]->meta[ Spoko_Content_MCP_Publishing::REQUEST_META ] ) );
check( 'dry run tells the status it would get', 'pending' === $r['status'] );

$GLOBALS['updates'] = array();
$r = request( 10, array( 'note' => "From content/hello.md\n<b>bold</b>" ) );
check( 'a draft becomes pending', true === $r['saved'] && 'pending' === $GLOBALS['posts'][10]->post_status );
check( 'the only status written is pending', array( 'pending' ) === array_column( $GLOBALS['updates'], 'post_status' ) );
check( 'the review link points at the review page', 'https://cms.example.com/wp-admin/admin.php?page=spoko-content-review&post=10' === $r['review_url'] );
$request = Spoko_Content_MCP_Publishing::get_request( 10 );
check( 'the request is stored with the requester and a plain-text note', 7 === $request['user'] && 'requested' === $request['state'] && "From content/hello.md\nbold" === $request['note'] );
check( 'no date: publish when approved', null === $r['date_gmt'] && null === $request['date_gmt'] );
check( 'a wrong hash is refused', 'stale_hash' === code( request( 10, array( 'expected_hash' => 'x' ) ) ) );

$old_id = $request['id'];
$r      = request( 10, array( 'date' => "$next_year-06-15 09:00" ) );
check( 'a new request replaces the old one', Spoko_Content_MCP_Publishing::get_request( 10 )['id'] !== $old_id );
check( 'a date without an offset is site time (Warsaw, summer: UTC+2)', "$next_year-06-15 07:00:00" === $r['date_gmt'] );
$r = request( 10, array( 'date' => "$next_year-01-15T09:00:00Z" ) );
check( 'a date with an offset is taken as given', "$next_year-01-15 09:00:00" === $r['date_gmt'] );
$r = request( 10, array( 'date' => "$next_year-01-15T09:00:00+05:00" ) );
check( 'a numeric offset too', "$next_year-01-15 04:00:00" === $r['date_gmt'] );
check( 'a past date is refused', 'bad_date' === code( request( 10, array( 'date' => '2020-01-01 09:00' ) ) ) );
check( 'an impossible date is refused', 'bad_date' === code( request( 10, array( 'date' => "$next_year-02-31 09:00" ) ) ) );
check( 'an unreadable date is refused', 'bad_date' === code( request( 10, array( 'date' => 'next tuesday' ) ) ) );
check( 'date and queue together are refused', 'bad_date' === code( request( 10, array( 'date' => "$next_year-01-15 09:00", 'queue' => true ) ) ) );
check( 'queue without a publishing plan: no_slots', 'no_slots' === code( request( 10, array( 'queue' => true ) ) ) );

add_post( 11, array( 'post_status' => 'publish', 'post_content' => para( 'Live' ) ) );
check( 'a live post is refused (edits to live posts are #9)', 'not_a_draft' === code( request( 11 ) ) );
draft( 12, array( 'post_title' => '  ' ) );
check( 'a post without a title is refused', 'no_title' === code( request( 12 ) ) );
draft( 13, array( 'post_content' => "<!-- wp:group -->\n<div>open" ) );
check( 'broken block structure is refused', 'invalid_result' === code( request( 13 ) ) );
check( 'only a scheduled post can be unscheduled', 'not_a_draft' === code( request( 10, array( 'action' => 'unschedule' ) ) ) );
$GLOBALS['filters']['spoko_content_mcp_publish_mode'] = function ( $mode, $post ) { return $post && 14 === $post->ID ? 'off' : $mode; };
draft( 14 );
check( 'the mode filter can turn requests off per post', 'publishing_off' === code( request( 14 ) ) );
$GLOBALS['filters'] = array();

add_post( 15, array( 'post_status' => 'future', 'post_content' => para( 'Later' ), 'post_date_gmt' => "$next_year-03-01 08:00:00" ) );
$GLOBALS['updates'] = array();
$r = request( 15 );
check( 'a scheduled post keeps its status and its date', 'future' === $GLOBALS['posts'][15]->post_status && array() === $GLOBALS['updates'] && "$next_year-03-01 08:00:00" === $r['date_gmt'] );

// ---------------------------------------------------------------------------------------------------------
// The review page
// ---------------------------------------------------------------------------------------------------------

draft( 20, array( 'post_title' => 'Review me' ) );
request( 20 );
check( 'the agent cannot approve its own request (no publish_post)', 'cannot_publish' === code( Spoko_Content_MCP_Publishing::decide( 20, 'approve', form( 20 ) ) ) && 'pending' === $GLOBALS['posts'][20]->post_status );

$GLOBALS['nonce'] = '';
try {
	as_user( 3, function () { return Spoko_Content_MCP_Review::handle( array( 'post' => 20, 'decision' => 'approve' ) + form( 20 ) ); } );
	$refused = false;
} catch ( RuntimeException $e ) {
	$refused = 'nonce' === $e->getMessage();
}
check( 'the form without a valid nonce is refused', $refused && 'pending' === $GLOBALS['posts'][20]->post_status );

$GLOBALS['nonce'] = 'spoko_content_review_20';
try {
	Spoko_Content_MCP_Review::handle( array( 'post' => 20, 'decision' => 'approve' ) + form( 20 ) );
	$refused = false;
} catch ( RuntimeException $e ) {
	$refused = 0 === strpos( $e->getMessage(), 'die:' );
}
check( 'a user without publish_post is refused by the form handler', $refused && 'pending' === $GLOBALS['posts'][20]->post_status );

$stale_form = form( 20 );
$GLOBALS['posts'][20]->post_title = 'Changed after loading';
$url = as_user( 3, function () use ( $stale_form ) { return Spoko_Content_MCP_Review::handle( array( 'post' => 20, 'decision' => 'approve' ) + $stale_form ); } );
check( 'a changed post refuses the approval (fingerprint)', false !== strpos( $url, 'spoko_review=changed' ) && 'pending' === $GLOBALS['posts'][20]->post_status );
$GLOBALS['posts'][20]->meta['terms'] = array( 5 );
check( 'changed terms refuse it too', 'changed' === code( as_user( 3, function () use ( $stale_form ) { return Spoko_Content_MCP_Publishing::decide( 20, 'approve', $stale_form ); } ) ) );

$GLOBALS['updates'] = array();
$url = as_user( 3, function () { return Spoko_Content_MCP_Review::handle( array( 'post' => 20, 'decision' => 'approve' ) + form( 20 ) ); } );
$update = end( $GLOBALS['updates'] );
check( 'approval publishes', false !== strpos( $url, 'spoko_review=published' ) && 'publish' === $GLOBALS['posts'][20]->post_status );
check( 'under the approver, not the agent', 3 === $update['by'] && 3 === Spoko_Content_MCP_Publishing::get_request( 20 )['decided_by'] );
check( 'the request is marked approved', 'approved' === Spoko_Content_MCP_Publishing::review_field( 20 )['state'] );
check( 'an approved request cannot be approved again', 'no_request' === code( as_user( 3, function () { return Spoko_Content_MCP_Publishing::decide( 20, 'approve', array( 'request_id' => Spoko_Content_MCP_Publishing::get_request( 20 )['id'] ) ); } ) ) );

draft( 21 );
request( 21, array( 'date' => "$next_year-06-15 09:00" ) );
$r = as_user( 3, function () use ( $next_year ) { return Spoko_Content_MCP_Publishing::decide( 21, 'approve', form( 21, array( 'date' => "$next_year-07-01T10:30" ) ) ); } );
check( 'the approver can change the date: scheduled', 'scheduled' === $r && 'future' === $GLOBALS['posts'][21]->post_status );
check( 'the date from the form is site time', "$next_year-07-01 08:30:00" === $GLOBALS['posts'][21]->post_date_gmt && "$next_year-07-01 10:30:00" === $GLOBALS['posts'][21]->post_date );
check( 'a past date on the form is refused', 'bad_date' === code( as_user( 3, function () { draft( 22 ); request( 22 ); return Spoko_Content_MCP_Publishing::decide( 22, 'approve', form( 22, array( 'date' => '2020-01-01T09:00' ) ) ); } ) ) );

$r = as_user( 3, function () { return Spoko_Content_MCP_Publishing::decide( 22, 'send_back', form( 22, array( 'comment' => 'Shorter title, please.' ) ) ); } );
$review = Spoko_Content_MCP_Publishing::review_field( 22 );
check( 'send back returns the post to draft', 'sent_back' === $r && 'draft' === $GLOBALS['posts'][22]->post_status );
check( 'and the agent reads the comment through find-posts\' review field', 'sent_back' === $review['state'] && 'Shorter title, please.' === $review['comment'] );

draft( 23 );
request( 23 );
$GLOBALS['posts'][23]->meta[ Spoko_Content_MCP_Publishing::REQUEST_META ]['requested'] = time() - 8 * 86400;
check( 'a request older than 7 days has expired', 'expired' === Spoko_Content_MCP_Publishing::review_field( 23 )['state'] );
check( 'an expired request cannot be approved', 'expired' === code( as_user( 3, function () { return Spoko_Content_MCP_Publishing::decide( 23, 'approve', form( 23 ) ); } ) ) );

as_user( 3, function () { return Spoko_Content_MCP_Publishing::decide( 15, 'approve', form( 15, array( 'date' => '' ) ) ); } );
check( 'a scheduled post approved with an empty date goes live now', 'publish' === $GLOBALS['posts'][15]->post_status );

// ---------------------------------------------------------------------------------------------------------
// publish-post
// ---------------------------------------------------------------------------------------------------------

check( 'publish-post is refused without publish_posts', ! Spoko_Content_MCP_Publishing::can_publish_input_post( array( 'post_id' => 30 ) ) );
check( 'and allowed with it', as_user( 3, function () { return Spoko_Content_MCP_Publishing::can_publish_input_post( array( 'post_id' => 30 ) ); } ) );
draft( 30 );
check( 'publish-post outside direct mode: publishing_off', 'publishing_off' === code( as_user( 3, function () { return publish( 30 ); } ) ) );
$GLOBALS['options']['spoko_content_mcp_settings'] = array( 'publish_mode' => 'direct' );
check( 'a stale hash is refused', 'stale_hash' === code( as_user( 3, function () { return publish( 30, array( 'expected_hash' => 'x' ) ); } ) ) );
check( 'a live post is refused', 'not_a_draft' === code( as_user( 3, function () { return publish( 11 ); } ) ) );
$r = as_user( 3, function () use ( $next_year ) { return publish( 30, array( 'date' => "$next_year-06-15 09:00", 'dry_run' => true ) ); } );
check( 'dry run: would schedule, nothing changed', 'future' === $r['status'] && 'draft' === $GLOBALS['posts'][30]->post_status );
$r = as_user( 3, function () { return publish( 30 ); } );
check( 'publish-post publishes now', true === $r['saved'] && 'publish' === $r['status'] && 'draft' === $r['previous_status'] && 'publish' === $GLOBALS['posts'][30]->post_status );
check( 'the content is not touched', md5( para( 'Body' ) ) === $r['content_hash'] );

draft( 31, array( 'post_status' => 'pending' ) );
request( 31 );
$r = as_user( 3, function () use ( $next_year ) { return publish( 31, array( 'date' => "$next_year-06-15 09:00" ) ); } );
check( 'publish-post schedules', 'future' === $r['status'] && "$next_year-06-15 07:00:00" === $r['date_gmt'] );
check( 'and settles an open request', null === Spoko_Content_MCP_Publishing::get_request( 31 ) );
$r = as_user( 3, function () use ( $next_year ) { return publish( 31, array( 'date' => "$next_year-08-01 09:00" ) ); } );
check( 'a new date reschedules a scheduled post', 'future' === $r['status'] && "$next_year-08-01 07:00:00" === $r['date_gmt'] );
$r = as_user( 3, function () { return publish( 31, array( 'action' => 'unschedule' ) ); } );
check( 'unschedule takes it back to draft', 'draft' === $r['status'] && 'future' === $r['previous_status'] );

draft( 32, array( 'post_content' => para( '<a href="/gone/">gone</a>' ) ) );
$GLOBALS['url_posts']['https://cms.example.com/gone/'] = 999; // A post that no longer exists.
$r = as_user( 3, function () { return publish( 32, array( 'dry_run' => true ) ); } );
check( 'broken links only warn by default', 'publish' === $r['status'] && array( 'broken' ) === array_column( $r['links'], 'result' ) );
$GLOBALS['filters']['spoko_content_mcp_block_on_broken_links'] = function () { return true; };
$r = as_user( 3, function () { return publish( 32 ); } );
check( 'a site can make them block publish-post', 'broken_links' === code( $r ) && 'broken' === $r->get_error_data()['links'][0]['result'] && 'draft' === $GLOBALS['posts'][32]->post_status );
$GLOBALS['filters'] = array();

// ---------------------------------------------------------------------------------------------------------
// queue
// ---------------------------------------------------------------------------------------------------------

$GLOBALS['filters']['spoko_content_mcp_schedule_slots'] = function () { return array( 'mon-fri 09:00', 'bad slot' ); };
// The next two weekday 09:00 slots in Warsaw, at least a minute ahead.
$slots = array();
$day   = new DateTimeImmutable( 'today', wp_timezone() );
while ( count( $slots ) < 2 ) {
	$at = $day->setTime( 9, 0 );
	if ( (int) $day->format( 'N' ) <= 5 && $at->getTimestamp() >= time() + 60 ) {
		$slots[] = $at->getTimestamp();
	}
	$day = $day->modify( '+1 day' );
}
draft( 40 );
$r = request( 40, array( 'queue' => true ) );
check( 'queue: the first free slot', gmdate( 'Y-m-d H:i:s', $slots[0] ) === $r['date_gmt'] );
add_post( 41, array( 'post_status' => 'future', 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $slots[0] + 3600 ) ) );
$r = request( 40, array( 'queue' => true ) );
check( 'a slot with a post scheduled in it is taken: the next one', gmdate( 'Y-m-d H:i:s', $slots[1] ) === $r['date_gmt'] );
$GLOBALS['filters'] = array();

// ---------------------------------------------------------------------------------------------------------
// The link and image check
// ---------------------------------------------------------------------------------------------------------

@mkdir( $GLOBALS['upload_basedir'] . '/2026/12', 0777, true );
touch( $GLOBALS['upload_basedir'] . '/2026/12/photo.jpg' );
touch( $GLOBALS['upload_basedir'] . '/2026/12/other.jpg' );
add_post( 60, array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta' => array( '_wp_attached_file' => '2026/12/photo.jpg' ) ) );
$GLOBALS['attached_files'][60] = $GLOBALS['upload_basedir'] . '/2026/12/photo.jpg';
add_post( 61, array( 'post_type' => 'attachment', 'post_status' => 'inherit' ) );
add_post( 62, array( 'post_status' => 'publish' ) );
add_post( 63, array( 'post_status' => 'private' ) );
$GLOBALS['url_posts']['https://cms.example.com/live/']    = 62;
$GLOBALS['url_posts']['https://cms.example.com/private/'] = 63;
$up  = 'https://cms.example.com/wp-content/uploads/2026/12/';
$img = function ( $id, $file ) use ( $up ) {
	return '<!-- wp:image {"id":' . $id . '} -->' . "\n<figure class=\"wp-block-image\"><img src=\"$up$file\" class=\"wp-image-$id\"/></figure>\n<!-- /wp:image -->";
};
$content = implode(
	"\n\n",
	array(
		$img( 60, 'photo-300x200.jpg' ),
		$img( 60, 'other.jpg' ),
		$img( 61, 'photo.jpg' ),
		$img( 404, 'photo.jpg' ),
		para( "<a href=\"/live/\">a</a> <a href=\"/private/\">b</a> <a href=\"#intro\">c</a> <a href=\"#nowhere\">d</a> <a href=\"javascript:alert(1)\">e</a> <a href=\"tel:123\">f</a> <img src=\"{$up}missing.jpg\" alt=\"\">" ),
		"<!-- wp:heading -->\n<h2 class=\"wp-block-heading\" id=\"intro\">Intro</h2>\n<!-- /wp:heading -->",
		'<!-- wp:embed {"url":"https://youtu.be/x"} /-->',
	)
);
$report = Spoko_Content_MCP_Links::check( $content, 404 );
$by     = array();
foreach ( $report['links'] as $link ) {
	$by[ $link['path'] . ' ' . $link['attribute'] . ' ' . $link['url'] ] = $link['result'];
}
check( 'a size variant of an existing file is ok', 'ok' === $by[ "0 src {$up}photo-300x200.jpg" ] );
check( 'an image whose id names another file is mismatch', 'mismatch' === $by[ "2 src {$up}other.jpg" ] );
check( 'an attachment without its file is missing_file', 'missing_file' === $by['4 id 61'] );
check( 'a deleted attachment is no_attachment', 'no_attachment' === $by['6 id 404'] );
check( 'a link to a published post is ok', 'ok' === $by['8 href /live/'] );
check( 'a link to a private post is not_public', 'not_public' === $by['8 href /private/'] );
check( 'a #fragment with a target is ok', 'ok' === $by['8 href #intro'] );
check( 'a #fragment without a target is broken', 'broken' === $by['8 href #nowhere'] );
check( 'javascript: is broken', 'broken' === $by['8 href javascript:alert(1)'] );
check( 'tel: has nothing to check', 'ok' === $by['8 href tel:123'] );
check( 'a missing file is missing_file', 'missing_file' === $by[ "8 src {$up}missing.jpg" ] );
check( 'an embed is unchecked', 'unchecked' === $by['12 url https://youtu.be/x'] );
check( 'a deleted featured image is no_attachment', 'no_attachment' === $by['featured_image _thumbnail_id 404'] );
check( 'problems() leaves out what is ok', ! in_array( 'ok', array_column( Spoko_Content_MCP_Links::problems( $report ), 'result' ), true ) );
check( 'the summary counts the results', 2 <= $report['summary']['broken'] && 1 === $report['summary']['mismatch'] );
$GLOBALS['filters']['spoko_content_mcp_internal_url'] = function ( $id, $url ) { return 'https://frontend.example.com/live/' === $url ? 62 : $id; };
$report = Spoko_Content_MCP_Links::check( para( '<a href="https://frontend.example.com/live/">x</a> <a href="https://elsewhere.example.org/">y</a>' ) );
check( 'spoko_content_mcp_internal_url maps a frontend URL to a post', 'ok' === $report['links'][0]['result'] );
check( 'other sites are unchecked and not listed as problems', 'unchecked' === $report['links'][1]['result'] && array() === Spoko_Content_MCP_Links::problems( $report ) );
$GLOBALS['filters'] = array();

// Headings without an id: the site adds one from the heading's text when it renders the post.
$heading = function ( $level, $text ) {
	return "<!-- wp:heading {\"level\":$level} -->\n<h$level class=\"wp-block-heading\">$text</h$level>\n<!-- /wp:heading -->";
};
$fragments = array( '#1-damaged-wiring-harness', '#symptoms', '#symptoms-2', '#1-damaged-wiring-harness-symptoms', '#2-fuse-box-symptoms', '#2-fuse-box-tip', '#nowhere', '#added' );
$content   = implode(
	"\n\n",
	array(
		para( implode( ' ', array_map( function ( $f ) { return "<a href=\"$f\">x</a>"; }, $fragments ) ) ),
		$heading( 2, '1. Damaged <em>Wiring</em> Harness' ),
		$heading( 3, 'Symptoms' ),
		$heading( 2, '2. Fuse box' ),
		$heading( 3, 'Symptoms' ),
		$heading( 4, 'Tip &amp; trick' ),
		$heading( 3, 'Tip' ),
	)
);
$results = function () use ( $content ) {
	$by = array();
	foreach ( Spoko_Content_MCP_Links::check( $content )['links'] as $link ) {
		$by[ $link['url'] ] = $link['result'];
	}
	return $by;
};
$by = $results();
check( 'a link to a heading without an id, by its slug, is ok', 'ok' === $by['#1-damaged-wiring-harness'] );
check( 'a repeated heading title is ok', 'ok' === $by['#symptoms'] && 'ok' === $by['#symptoms-2'] );
check( 'a repeated heading under its parent heading is ok', 'ok' === $by['#1-damaged-wiring-harness-symptoms'] && 'ok' === $by['#2-fuse-box-symptoms'] );
check( 'a heading\'s parent is the closest higher heading, not a deeper one before it', 'ok' === $by['#2-fuse-box-tip'] );
check( 'a #fragment matching no heading is still broken', 'broken' === $by['#nowhere'] && 'broken' === $by['#added'] );
$GLOBALS['filters']['spoko_content_mcp_link_anchors'] = function ( $ids, $c ) use ( &$content ) { return $c === $content ? array_merge( $ids, array( 'added' ) ) : $ids; };
check( 'spoko_content_mcp_link_anchors adds IDs the site renders', 'ok' === $results()['#added'] );
$GLOBALS['filters'] = array();
unlink( $GLOBALS['upload_basedir'] . '/2026/12/photo.jpg' );
unlink( $GLOBALS['upload_basedir'] . '/2026/12/other.jpg' );
@rmdir( $GLOBALS['upload_basedir'] . '/2026/12' );
@rmdir( $GLOBALS['upload_basedir'] . '/2026' );
@rmdir( $GLOBALS['upload_basedir'] );

// ---------------------------------------------------------------------------------------------------------
// check-links and links to other sites over HTTP
// ---------------------------------------------------------------------------------------------------------

$tools = abilities();
check( 'check-links is registered, read only', isset( $tools['spoko-content/check-links'] ) && true === $tools['spoko-content/check-links']['meta']['annotations']['readonly'] );
check( 'it needs edit_post on the post', array( 'Spoko_Content_MCP', 'can_edit_input_post' ) === $tools['spoko-content/check-links']['permission_callback'] );

$GLOBALS['http'] = array(
	'https://a.example.org/ok'       => 200,
	'https://a.example.org/gone'     => 404,
	'https://a.example.org/removed'  => 410,
	'https://b.example.org/moved'    => 301,
	'https://b.example.org/temp'     => 302,
	'https://c.example.org/bots'     => 403,
	'https://c.example.org/limit'    => 429,
	'https://d.example.org/slow'     => 'timeout',
	'https://d.example.org/nohead'   => array( 405, 200 ),
	'https://d.example.org/down'     => 503,
);
$GLOBALS['http_location']['https://b.example.org/moved'] = 'https://b.example.org/new-home';
$GLOBALS['http_rounds'] = array();
$hrefs = '';
foreach ( array_merge( array_keys( $GLOBALS['http'] ), array( 'http://192.168.1.10/admin', 'https://cms.example.com/category/news/' ) ) as $url ) {
	$hrefs .= "<a href=\"$url\">x</a> ";
}
draft( 70, array( 'post_content' => para( $hrefs ) ) );
$r  = Spoko_Content_MCP::check_links( array( 'post_id' => 70, 'all' => true ) );
$by = array();
foreach ( $r['links'] as $link ) {
	$by[ $link['url'] ] = $link;
}
check( '200 is ok', 'ok' === $by['https://a.example.org/ok']['result'] );
check( '404 and 410 are broken', 'broken' === $by['https://a.example.org/gone']['result'] && 'broken' === $by['https://a.example.org/removed']['result'] && 404 === $by['https://a.example.org/gone']['status'] );
check( '301 is redirect, with the new address', 'redirect' === $by['https://b.example.org/moved']['result'] && 'https://b.example.org/new-home' === $by['https://b.example.org/moved']['redirect_to'] );
check( '302 is ok (temporary redirects are often deliberate)', 'ok' === $by['https://b.example.org/temp']['result'] );
check( '403 and 429 are unchecked, not broken', 'blocked_by_server' === $by['https://c.example.org/bots']['reason'] && 'unchecked' === $by['https://c.example.org/limit']['result'] );
check( 'a timeout is unchecked', 'unchecked' === $by['https://d.example.org/slow']['result'] && 'timeout' === $by['https://d.example.org/slow']['reason'] );
check( '405 to HEAD is retried with GET', 'ok' === $by['https://d.example.org/nohead']['result'] && in_array( 'GET', array_merge( ...$GLOBALS['http_rounds'] ), true ) );
check( '5xx is unchecked (may be temporary)', 'server_error' === $by['https://d.example.org/down']['reason'] );
$requested = array();
foreach ( $GLOBALS['http_rounds'] as $round ) {
	$requested = array_merge( $requested, array_keys( $round ) );
}
check( 'a private address is never requested', ! in_array( 'http://192.168.1.10/admin', $requested, true ) && 'unsafe_address' === $by['http://192.168.1.10/admin']['reason'] );
check( 'an address of this site that is not a post is requested too', in_array( 'https://cms.example.com/category/news/', $requested, true ) && 'ok' === $by['https://cms.example.com/category/news/']['result'] );
$per_host = 0;
foreach ( $GLOBALS['http_rounds'] as $round ) {
	$hosts    = array_count_values( array_map( function ( $u ) { return parse_url( $u, PHP_URL_HOST ); }, array_keys( $round ) ) );
	$per_host = max( $per_host, max( $hosts ) );
}
check( 'at most 3 requests at a time to one host', $per_host <= 3 );
check( 'only problems are listed without all', ! in_array( 'ok', array_column( Spoko_Content_MCP::check_links( array( 'post_id' => 70 ) )['links'], 'result' ), true ) );

$GLOBALS['http_rounds'] = array();
Spoko_Content_MCP::check_links( array( 'post_id' => 70 ) );
check( 'a second call is served from the cache', array() === $GLOBALS['http_rounds'] );
check( 'results that may be temporary are kept for an hour, the rest for a day', 3600 === $GLOBALS['transient_ttl'][ 'spoko_content_mcp_link_' . md5( 'https://d.example.org/slow' ) ] && 86400 === $GLOBALS['transient_ttl'][ 'spoko_content_mcp_link_' . md5( 'https://a.example.org/gone' ) ] );
$GLOBALS['blocked_hosts'] = array( 'a.example.org' );
$r = Spoko_Content_MCP::check_links( array( 'post_id' => 70, 'fresh' => true, 'all' => true ) );
check( 'hosts the site blocks (WP_HTTP_BLOCK_EXTERNAL) are not requested', 'blocked_by_site' === $r['links'][0]['reason'] );
$GLOBALS['blocked_hosts'] = array();
Spoko_Content_MCP::check_links( array( 'post_id' => 70, 'fresh' => true ) );
check( 'fresh skips the cache', array() !== $GLOBALS['http_rounds'] );
$r = Spoko_Content_MCP::check_links( array( 'post_id' => 70, 'external' => false, 'all' => true ) );
check( 'external: false requests nothing', 'external' === $r['links'][0]['reason'] );

$GLOBALS['filters']['spoko_content_mcp_check_external'] = function () { return false; };
$GLOBALS['http_rounds'] = array();
$r = Spoko_Content_MCP::check_links( array( 'post_id' => 70, 'fresh' => true, 'all' => true ) );
check( 'a site can turn external checks off: unchecked (disabled), nothing requested', 'disabled' === $r['links'][0]['reason'] && array() === $GLOBALS['http_rounds'] );
$GLOBALS['filters'] = array();

// The time budget: one round fits, the rest is unchecked (budget).
$budget = new ReflectionProperty( 'Spoko_Content_MCP_Links', 'http_budget' );
if ( PHP_VERSION_ID < 80100 ) {
	$budget->setAccessible( true );
}
$budget->setValue( null, Spoko_Content_MCP_Links::HTTP_TIMEOUT + 0.2 );
$GLOBALS['http_delay'] = 0.3;
$hrefs = '';
for ( $i = 1; $i <= 5; $i++ ) {
	$hrefs .= "<a href=\"https://e.example.org/$i\">x</a> ";
}
draft( 71, array( 'post_content' => para( $hrefs ) ) );
$rounds_before = count( $GLOBALS['http_rounds'] );
$r             = Spoko_Content_MCP::check_links( array( 'post_id' => 71, 'all' => true ) );
$results       = array_count_values( array_column( $r['links'], 'reason' ) );
check( 'the budget stops after the round that fits', 1 === count( $GLOBALS['http_rounds'] ) - $rounds_before );
check( 'three of five fit into the one round, two are over budget', 3 === ( $results[''] ?? 0 ) && 2 === ( $results['budget'] ?? 0 ) );
$budget->setValue( null, 20.0 );
$GLOBALS['http_delay'] = 0;

// ---------------------------------------------------------------------------------------------------------
// find-posts: the schedule, the review field, languages
// ---------------------------------------------------------------------------------------------------------

$GLOBALS['user'] = 3;
$r    = Spoko_Content_MCP::find_posts( array( 'status' => 'future' ) );
$args = $GLOBALS['get_posts_args'];
check( 'find-posts status future: only scheduled posts, soonest first, no search needed', array( 'future' ) === $args['post_status'] && 'date' === $args['orderby'] && 'ASC' === $args['order'] && ! isset( $args['s'] ) );
check( 'every language unless one is asked for', '' === $args['lang'] );
check( 'without Polylang translations is null', null === $r['posts'][0]['translations'] );
check( 'each post has its date and review field', array_key_exists( 'date', $r['posts'][0] ) && array_key_exists( 'review', $r['posts'][0] ) );
if ( true ) {
	function pll_get_post_language( $id ) { return 'en'; }
	function pll_get_post_translations( $id ) { return array( 'en' => $id, 'pl' => 999 ); }
}
$r = Spoko_Content_MCP::find_posts( array( 'search' => 'x', 'lang' => 'pl' ) );
check( 'lang filters by language', 'pl' === $GLOBALS['get_posts_args']['lang'] );
$r = Spoko_Content_MCP::find_posts( array( 'status' => 'draft' ) );
check( 'with Polylang each post lists its translations', 999 === $r['posts'][0]['translations']->pl );
$GLOBALS['user'] = 7;

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
