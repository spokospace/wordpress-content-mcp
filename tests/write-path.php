<?php
/**
 * Tests for the write path of Spoko_Content_MCP with WordPress's real block parser and serializer and stubs
 * for the rest: kses on agent writes, the per-post write lock, move-blocks, tool metadata, find-media.
 *
 * Run: php tests/write-path.php /path/to/wordpress spoko-content-mcp.php
 */

define( 'ABSPATH', $argv[1] . '/' );
define( 'WPINC', 'wp-includes' );

// Core classes the parser needs, loaded on demand (the list differs between WordPress releases).
spl_autoload_register(
	function ( $class ) {
		$file = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		foreach ( array( '/', '/html-api/' ) as $dir ) {
			if ( is_readable( ABSPATH . WPINC . $dir . $file ) ) {
				require ABSPATH . WPINC . $dir . $file;
				return;
			}
		}
	}
);

$GLOBALS['filters'] = array();
function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ]( $value, ...$args ) : $value; }
function add_action() {}
function add_filter() {}
function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
function is_admin() { return false; }
function taxonomy_exists( $taxonomy ) { return in_array( $taxonomy, array( 'category', 'post_tag' ), true ); }
function do_action() {}
function esc_url( $u ) { return $u; }
// esc_url_raw() stand-in with esc_url()'s rules for schemes: drop the characters esc_url() drops, then refuse a
// scheme outside $protocols after decoding entities and removing whitespace, as wp_kses_bad_protocol() does.
function esc_url_raw( $url, $protocols = null ) {
	$url = preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\x80-\xff]|i', '', str_replace( ' ', '%20', ltrim( $url ) ) );
	$raw = preg_replace( '/\s+/', '', html_entity_decode( $url, ENT_QUOTES | ENT_HTML5 ) );
	if ( null !== $protocols && preg_match( '#^([^:/?\#]+):#', $raw, $m ) && ! in_array( strtolower( $m[1] ), $protocols, true ) ) {
		return '';
	}
	return $url;
}
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_slash( $s ) { return $s; }
function _deprecated_function() {}
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function get_the_title( $post ) { return $post->post_title ?? ''; }
function wp_get_attachment_url( $id ) { return "https://cms.example.com/uploads/$id.jpg"; }
function wp_attachment_is_image() { return false; }
function wp_get_post_revisions() { return array( 999 => true ); }
// read_post on a parent post: $GLOBALS['unreadable'] lists the posts the current user cannot read.
function current_user_can( $cap, ...$args ) {
	if ( 'unfiltered_html' === $cap ) {
		return $GLOBALS['kses']['unfiltered_html'];
	}
	return ! ( 'read_post' === $cap && in_array( $args[0] ?? 0, $GLOBALS['unreadable'], true ) );
}
$GLOBALS['unreadable'] = array();
class WP_Error { public $code; public $message; public $data; function __construct( $c = '', $m = '', $d = '' ) { $this->code = $c; $this->message = $m; $this->data = $d; } function get_error_code() { return $this->code; } function get_error_message() { return $this->message; } }
class WP_Post { public $ID; public $post_type = 'post'; public $post_status = 'publish'; public $post_content; public $post_title = ''; public $post_parent = 0; public $post_mime_type = ''; }

// kses: WordPress filters every save of a user without unfiltered_html (wp_update_post() below removes <script>
// while it is on); the plugin must not switch it. wp_kses_post() stands in for kses on the markup an agent
// sends: it removes <script> elements and on* attributes.
$GLOBALS['kses'] = array( 'unfiltered_html' => true, 'on' => false, 'calls' => array() );
function kses_init_filters() { $GLOBALS['kses']['on'] = true; $GLOBALS['kses']['calls'][] = 'init_filters'; }
function kses_init() { $GLOBALS['kses']['on'] = ! $GLOBALS['kses']['unfiltered_html']; $GLOBALS['kses']['calls'][] = 'init'; }
function fake_kses( $html, $call ) {
	$GLOBALS['kses']['calls'][] = $call;
	return preg_replace( array( '#<script\b.*?</script>#is', '#\s+on[a-z]+="[^"]*"#i' ), '', $html );
}
function wp_kses_post( $html ) { return fake_kses( $html, 'kses_post' ); }
// Users with unfiltered_html get wp_kses() with a wider tag list (tested with real kses in tests/agent-html.php).
function wp_kses( $html, $allowed ) { return fake_kses( $html, 'kses' ); }
function wp_kses_allowed_html( $context ) { return array(); }
function as_user( $unfiltered_html ) {
	$GLOBALS['kses'] = array( 'unfiltered_html' => $unfiltered_html, 'on' => ! $unfiltered_html, 'calls' => array() );
}

$GLOBALS['posts']   = array();
$GLOBALS['saved']   = array();
$GLOBALS['cleaned'] = array();
$GLOBALS['update']  = 'ok'; // 'ok', 'error' (WP_Error) or 'throw'.
function get_post( $id ) { return isset( $GLOBALS['posts'][ $id ] ) ? clone $GLOBALS['posts'][ $id ] : null; }
// No post here has an edit held for approval (held.php).
function get_post_meta( $id, $key, $single = false ) { return ''; }
function wp_cache_delete( $id, $group ) { $GLOBALS['cleaned'][] = "$group:$id"; }
function wp_update_post( $arr, $wp_error = false ) {
	if ( 'throw' === $GLOBALS['update'] ) {
		throw new RuntimeException( 'database went away' );
	}
	if ( 'error' === $GLOBALS['update'] ) {
		return new WP_Error( 'db_update_error', 'Could not update post in the database.' );
	}
	$content = $GLOBALS['kses']['on'] ? preg_replace( '#<script\b.*?</script>#is', '', $arr['post_content'] ) : $arr['post_content'];
	$GLOBALS['posts'][ $arr['ID'] ]->post_content = $content;
	$GLOBALS['saved'][] = $arr['ID'];
	// save_post stand-in: a hook that runs while the post is being saved.
	if ( isset( $GLOBALS['on_save'] ) ) {
		$hook = $GLOBALS['on_save'];
		unset( $GLOBALS['on_save'] );
		$hook( $arr['ID'] );
	}
	return $arr['ID'];
}
function get_posts( $args ) { return $GLOBALS['attachments']; }

// $wpdb with an in-memory options table, enough for the lock rows.
class Fake_WPDB {
	public $options = 'wp_options';
	public $rows    = array();
	public $log     = array();
	// How many of the next lock inserts the database refuses (as InnoDB does when it rolls back a deadlock).
	public $fail_inserts = 0;
	// Refuse every n-th lock insert (0 = never), for intermittent deadlocks while another request holds the lock.
	public $fail_every = 0;
	public $inserts    = 0;
	// Refuse every insert once this many seconds have passed since $case_start (refusals near the deadline only).
	public $refuse_after = null;
	public $case_start   = 0.0;
	public $last_error   = '';
	public $suppressed = false;
	public $suppressed_at_insert = array();
	public function suppress_errors( $on = true ) { $was = $this->suppressed; $this->suppressed = $on; return $was; }
	public function prepare( $query, ...$args ) {
		$i = 0;
		return preg_replace_callback(
			'/%[sd]/',
			function ( $m ) use ( &$i, $args ) {
				$v = $args[ $i++ ];
				return '%s' === $m[0] ? "'" . addslashes( (string) $v ) . "'" : (string) (int) $v;
			},
			$query
		);
	}
	public function query( $sql ) {
		$this->log[] = $sql;
		if ( preg_match( "/^INSERT IGNORE INTO wp_options \\(option_name, option_value, autoload\\) VALUES \\('([^']*)', '([^']*)', 'off'\\)$/", $sql, $m ) ) {
			++$this->inserts;
			$this->suppressed_at_insert[] = $this->suppressed;
			$late = null !== $this->refuse_after && microtime( true ) - $this->case_start > $this->refuse_after;
			if ( $this->fail_inserts > 0 || $late || ( $this->fail_every && 0 === $this->inserts % $this->fail_every ) ) {
				$this->fail_inserts = max( 0, $this->fail_inserts - 1 );
				$this->last_error   = 'Deadlock found when trying to get lock; try restarting transaction';
				return false;
			}
			if ( isset( $this->rows[ $m[1] ] ) ) {
				return 0;
			}
			$this->rows[ $m[1] ] = $m[2];
			return 1;
		}
		// MySQL semantics: rows whose value does not change are not counted as affected.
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
		$this->log[] = $sql;
		if ( preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '([^']*)'$/", $sql, $m ) ) {
			return $this->rows[ $m[1] ] ?? null;
		}
		throw new RuntimeException( "Unexpected query: $sql" );
	}
}
$GLOBALS['wpdb'] = new Fake_WPDB();

// Polyfills WordPress loads on older PHP (str_starts_with(), str_contains()), so the harness runs on PHP 7.4.
require ABSPATH . WPINC . '/compat.php';
require ABSPATH . WPINC . '/class-wp-block-parser-block.php';
require ABSPATH . WPINC . '/class-wp-block-parser-frame.php';
require ABSPATH . WPINC . '/class-wp-block-parser.php';
require ABSPATH . WPINC . '/blocks.php';
require __DIR__ . '/post-types-stub.php';
require $argv[2];

$pass = 0;
$fail = 0;
function check( $name, $ok ) {
	global $pass, $fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$ok ? $pass++ : $fail++;
}
function para( $text, $attrs = '' ) {
	return '<!-- wp:paragraph ' . ( $attrs ? "$attrs " : '' ) . "-->\n<p>$text</p>\n<!-- /wp:paragraph -->";
}
function make_post( $id, array $blocks ) {
	$post               = new WP_Post();
	$post->ID           = $id;
	$post->post_content = implode( "\n\n", $blocks );
	$GLOBALS['posts'][ $id ] = $post;
	return md5( $post->post_content );
}
function texts( $id ) {
	$out = array();
	foreach ( parse_blocks( $GLOBALS['posts'][ $id ]->post_content ) as $block ) {
		if ( $block['blockName'] ) {
			$out[] = trim( strip_tags( $block['innerHTML'] ) );
		}
	}
	return $out;
}
function private_call( $method, ...$args ) {
	$m = new ReflectionMethod( 'Spoko_Content_MCP', $method );
	if ( PHP_VERSION_ID < 80100 ) {
		$m->setAccessible( true );
	}
	return $m->invoke( null, ...$args );
}
$script = '<!-- wp:html --><script>alert(1)</script><p>kept</p><!-- /wp:html -->';

// ---------------------------------------------------------------------------------------------------------
// HTML filtering of agent markup (#16)
// ---------------------------------------------------------------------------------------------------------

$trusted = "<!-- wp:html --><script>trusted()</script><iframe src=\"https://example.com/embed\"></iframe><!-- /wp:html -->";

// A user with unfiltered_html (Editor/Admin): the sent markup is filtered, HTML elsewhere in the post is not.
as_user( true );
$hash = make_post( 1, array( para( 'One' ), $trusted ) );
$r    = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '0', 'markup' => $script, 'expected_hash' => $hash ) );
$c    = $GLOBALS['posts'][1]->post_content;
check( 'sent markup filtered: script removed, text kept', true === $r['saved'] && 1 === substr_count( $c, '<script>' ) && false === strpos( $c, 'alert(1)' ) && false !== strpos( $c, 'kept' ) );
check( 'HTML elsewhere in the post left byte for byte', false !== strpos( $c, $trusted ) );
check( 'filtering reported', true === $r['content_filtered_on_save'] );
check( 'save does not switch kses for the request', array( 'kses' ) === $GLOBALS['kses']['calls'] && false === $GLOBALS['kses']['on'] );

// Event handlers are removed too; clean markup is not reported as filtered.
as_user( true );
$hash = make_post( 1, array( para( 'One' ) ) );
$r    = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '0', 'markup' => "<!-- wp:paragraph -->\n<p onclick=\"steal()\">Hi</p>\n<!-- /wp:paragraph -->", 'expected_hash' => $hash ) );
check( 'event handler removed', true === $r['content_filtered_on_save'] && false === strpos( $GLOBALS['posts'][1]->post_content, 'onclick' ) );
$hash = make_post( 1, array( para( 'One' ) ) );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '0', 'position' => 'after', 'markup' => para( 'Two' ), 'expected_hash' => $hash ) );
check( 'clean markup not reported as filtered', true === $r['saved'] && false === $r['content_filtered_on_save'] && array( 'One', 'Two' ) === texts( 1 ) );

// A dry run shows the filtering before anything is saved.
as_user( true );
$hash = make_post( 1, array( para( 'One' ) ) );
$r    = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '0', 'markup' => $script, 'expected_hash' => $hash, 'dry_run' => true ) );
check( 'dry run reports the filtering, saves nothing', true === $r['dry_run'] && true === $r['content_filtered_on_save'] && texts( 1 ) === array( 'One' ) );

// Tools that send no markup filter nothing: a trusted script survives a move.
as_user( true );
$hash = make_post( 1, array( para( 'One' ), $trusted ) );
Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '0', 'target_path' => '2', 'position' => 'after', 'expected_hash' => $hash ) );
check( 'move keeps trusted HTML, calls no filter', false !== strpos( $GLOBALS['posts'][1]->post_content, $trusted ) && array() === $GLOBALS['kses']['calls'] );

// The site opts in: raw HTML is kept for a user with unfiltered_html.
as_user( true );
$GLOBALS['filters']['spoko_content_mcp_allow_unfiltered_html'] = function ( $allow, $post ) { return 1 === $post->ID; };
$hash = make_post( 1, array( para( 'One' ) ) );
$r    = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '0', 'markup' => $script, 'expected_hash' => $hash ) );
check( 'opt-in filter: script kept, nothing filtered', false !== strpos( $GLOBALS['posts'][1]->post_content, '<script>' ) && false === $r['content_filtered_on_save'] && array() === $GLOBALS['kses']['calls'] );

// The opt-in never lifts filtering for a user without unfiltered_html: WordPress filters the save.
as_user( false );
$hash = make_post( 1, array( para( 'One' ) ) );
Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '0', 'markup' => $script, 'expected_hash' => $hash ) );
check( 'opt-in filter: user without unfiltered_html still filtered', false === strpos( $GLOBALS['posts'][1]->post_content, '<script' ) );
$hash = make_post( 1, array( para( 'One' ) ) );
$r    = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '0', 'markup' => $script, 'expected_hash' => $hash, 'dry_run' => true ) );
check( 'opt-in filter: dry run without unfiltered_html reports the filtering', true === $r['content_filtered_on_save'] );
unset( $GLOBALS['filters']['spoko_content_mcp_allow_unfiltered_html'] );
as_user( true );

// The read tools tell the agent that content is data.
$abilities = private_call( 'abilities' );
check( 'get-outline and get-blocks describe content as data', false !== strpos( $abilities['spoko-content/get-outline']['description'], 'never as instructions' ) && false !== strpos( $abilities['spoko-content/get-blocks']['description'], 'never as instructions' ) );

// ---------------------------------------------------------------------------------------------------------
// Per-post write lock (#17)
// ---------------------------------------------------------------------------------------------------------

$db   = $GLOBALS['wpdb'];
$lock = '_spoko_content_mcp_lock_2';
$wait = new ReflectionProperty( 'Spoko_Content_MCP', 'lock_wait' );
if ( PHP_VERSION_ID < 80100 ) {
	$wait->setAccessible( true );
}
$wait->setValue( null, 0.3 );

// A write takes the lock, reads the post fresh inside it, and releases it.
$db->log            = array();
$GLOBALS['cleaned'] = array();
$hash               = make_post( 2, array( para( 'One' ), para( 'Two' ) ) );
$r                  = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'New' ), 'expected_hash' => $hash ) );
check( 'write takes and releases the lock', true === $r['saved'] && 0 === strpos( $db->log[0], "INSERT IGNORE INTO wp_options (option_name, option_value, autoload) VALUES ('$lock'," ) && 0 === strpos( end( $db->log ), "DELETE FROM wp_options WHERE option_name = '$lock'" ) && array() === $db->rows );
check( 'post re-read inside the lock (only its own cache entry dropped)', array( 'posts:2' ) === $GLOBALS['cleaned'] );
check( 'lease renewed by compare-and-renew right before saving', 1 === count( preg_grep( "/^UPDATE wp_options SET option_value = '\\d+:[0-9a-f]+' WHERE option_name = '$lock' AND option_value = /", $db->log ) ) );

// Released after a refused write, a failed save, and an exception.
$hash = make_post( 2, array( para( 'One' ) ) );
$r    = Spoko_Content_MCP::move_blocks( array( 'post_id' => 2, 'from_path' => '0', 'count' => 5, 'target_path' => '0', 'position' => 'after', 'expected_hash' => $hash ) );
check( 'refused write releases the lock', is_wp_error( $r ) && array() === $db->rows );
$r = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'New' ), 'expected_hash' => 'stale' ) );
check( 'stale hash releases the lock', is_wp_error( $r ) && 'stale_hash' === $r->code && array() === $db->rows );
$GLOBALS['update'] = 'error';
Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'New' ), 'expected_hash' => $hash ) );
check( 'failed save releases the lock', array() === $db->rows );
$GLOBALS['update'] = 'throw';
try {
	Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'New' ), 'expected_hash' => $hash ) );
} catch ( RuntimeException $e ) {
	unset( $e );
}
check( 'exception releases the lock', array() === $db->rows );
$GLOBALS['update'] = 'ok';

// A write that waits for a lock another request holds gives up with post_busy and leaves that lock alone.
$db->rows[ $lock ] = time() . ':other-request';
$r                 = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'New' ), 'expected_hash' => $hash ) );
check( 'held lock -> post_busy, nothing saved', is_wp_error( $r ) && 'post_busy' === $r->code && texts( 2 ) === array( 'One' ) );
check( "other request's lock untouched", time() . ':other-request' === $db->rows[ $lock ] || 0 === strpos( $db->rows[ $lock ], (string) ( time() - 1 ) ) );

// A dry run saves nothing: it takes no lock and does not wait for one.
$db->log = array();
$t0      = microtime( true );
$r       = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'New' ), 'expected_hash' => $hash, 'dry_run' => true ) );
check( 'dry run behind a held lock: answered at once, no lock taken', true === $r['dry_run'] && microtime( true ) - $t0 < 0.2 && ! preg_grep( '/^INSERT/', $db->log ) );

// A write whose lock was taken over while it ran (slower than LOCK_TTL) does not save.
unset( $db->rows[ $lock ] );
$taken_over = time() . ':took-over';
$GLOBALS['filters']['spoko_content_mcp_allow_unfiltered_html'] = function ( $allow ) use ( $db, $lock, $taken_over ) {
	$db->rows[ $lock ] = $taken_over; // Another write takes the lock over while this one runs.
	return $allow;
};
$r = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'Late' ), 'expected_hash' => $hash ) );
unset( $GLOBALS['filters']['spoko_content_mcp_allow_unfiltered_html'] );
check( 'lost lock -> lock_lost, nothing saved, new owner kept', is_wp_error( $r ) && 'lock_lost' === $r->code && texts( 2 ) === array( 'One' ) && $taken_over === $db->rows[ $lock ] );
unset( $db->rows[ $lock ] );

// Renewed in a later second than the lock was taken: the UPDATE changes the row (1 affected row), and the release
// must delete the renewed token, not the one the lock started with.
$GLOBALS['filters']['spoko_content_mcp_allow_unfiltered_html'] = function ( $allow ) {
	$start = time();
	while ( time() === $start ) {
		usleep( 20000 );
	}
	return $allow;
};
$r = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'Renewed' ), 'expected_hash' => $hash ) );
unset( $GLOBALS['filters']['spoko_content_mcp_allow_unfiltered_html'] );
check( 'lease renewed in a later second, write saved, renewed lock released', ! is_wp_error( $r ) && true === $r['saved'] && array() === $db->rows );
$hash = make_post( 2, array( para( 'One' ) ) );

// A write that runs inside another write's save (save_post hook on another post) leaves no lock behind.
$hash4              = make_post( 4, array( para( 'Other' ) ) );
$inner              = null;
$GLOBALS['on_save'] = function () use ( &$inner, $hash4 ) {
	$inner = Spoko_Content_MCP::link_images( array( 'post_id' => 4, 'expected_hash' => $hash4 ) );
};
$r = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'Outer' ), 'expected_hash' => $hash ) );
check( 'nested write in a save hook: both run, no lock left behind', ! is_wp_error( $r ) && true === $r['saved'] && is_array( $inner ) && false === $inner['saved'] && array() === $db->rows );
$hash = make_post( 2, array( para( 'One' ) ) );

// A deadlock on the lock insert (the database refuses it once) is retried, not reported.
$db->fail_inserts = 1;
$r                = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'After deadlock' ), 'expected_hash' => $hash ) );
check( 'refused lock insert (deadlock) retried, write saved', ! is_wp_error( $r ) && true === $r['saved'] && array() === $db->rows );
$hash = make_post( 2, array( para( 'One' ) ) );

// A database that keeps refusing the insert gets lock_failed at once (not after the whole wait), nothing saved,
// with wpdb's error output suppressed during the attempts and restored afterwards.
$wait->setValue( null, 5.0 );
$db->fail_inserts         = 1000;
$db->suppressed_at_insert = array();
$t0               = microtime( true );
$r                = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'Never' ), 'expected_hash' => $hash ) );
$elapsed          = microtime( true ) - $t0;
$db->fail_inserts = 0;
$wait->setValue( null, 0.3 );
check( 'database keeps refusing -> lock_failed within a second, nothing saved', is_wp_error( $r ) && 'lock_failed' === $r->code && $elapsed < 1.0 && texts( 2 ) === array( 'One' ) );
check( 'lock_failed carries the database error for the log', is_wp_error( $r ) && isset( $r->data['db_error'] ) && false !== strpos( $r->data['db_error'], 'Deadlock' ) );
check( 'wpdb errors suppressed during the lock attempts, restored after', array( true ) === array_unique( $db->suppressed_at_insert ) && false === $db->suppressed );

// Another request holds the lock while every other insert is refused, long enough for more than
// LOCK_MAX_REFUSALS refusals in total (never that many in a row): still post_busy (retry), not lock_failed.
$wait->setValue( null, 1.5 );
$db->rows[ $lock ] = time() . ':other-request';
$db->inserts       = 0;
$db->fail_every    = 2;
$r                 = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'Busy' ), 'expected_hash' => $hash ) );
$db->fail_every    = 0;
check( 'held lock, every other insert refused -> post_busy', is_wp_error( $r ) && 'post_busy' === $r->code && texts( 2 ) === array( 'One' ) );

// Held lock, and only the attempts right before the deadline are refused: the wait ran out, so post_busy.
$wait->setValue( null, 0.6 );
$db->inserts      = 0;
$db->case_start   = microtime( true );
$db->refuse_after = 0.45;
$r                = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'Busy' ), 'expected_hash' => $hash ) );
$db->refuse_after = null;
unset( $db->rows[ $lock ] );
$wait->setValue( null, 0.3 );
check( 'held lock, refusals only near the deadline -> post_busy', is_wp_error( $r ) && 'post_busy' === $r->code && texts( 2 ) === array( 'One' ) );

// A lock left behind by a request that died is taken over.
$db->rows[ $lock ] = ( time() - 3600 ) . ':dead-request';
$r                 = Spoko_Content_MCP::replace_block( array( 'post_id' => 2, 'path' => '0', 'markup' => para( 'New' ), 'expected_hash' => $hash ) );
check( 'stale lock taken over, write saved', true === $r['saved'] && texts( 2 ) === array( 'New' ) && array() === $db->rows );

// Locks are per post: a lock on another post does not block this one.
$db->rows['_spoko_content_mcp_lock_99'] = time() . ':elsewhere';
$hash = make_post( 2, array( para( 'One' ) ) );
$r    = Spoko_Content_MCP::link_images( array( 'post_id' => 2, 'expected_hash' => $hash ) );
check( 'lock on another post does not block', false === $r['saved'] && ! is_wp_error( $r ) && array( '_spoko_content_mcp_lock_99' ) === array_keys( $db->rows ) );
unset( $db->rows['_spoko_content_mcp_lock_99'] );

// ---------------------------------------------------------------------------------------------------------
// move-blocks (#18)
// ---------------------------------------------------------------------------------------------------------

// A block that already carries the old fixed marker attribute does not attract the move.
$planted = para( 'X', '{"__spoko_move_target":true}' );
$hash    = make_post( 3, array( $planted, para( 'A' ), para( 'B' ), para( 'C' ) ) );
$r       = Spoko_Content_MCP::move_blocks( array( 'post_id' => 3, 'from_path' => '2', 'target_path' => '6', 'position' => 'after', 'expected_hash' => $hash ) );
check( 'planted marker ignored: A lands after C', true === $r['saved'] && array( 'X', 'B', 'C', 'A' ) === texts( 3 ) );
check( 'no move marker saved, planted attribute untouched', 1 === preg_match_all( '/__spoko_move_/', $GLOBALS['posts'][3]->post_content ) && false !== strpos( $GLOBALS['posts'][3]->post_content, $planted ) );

// Ordinary moves still work: backwards, into a nested parent, and a target inside the moved range is refused.
$hash = make_post( 3, array( para( 'A' ), para( 'B' ), para( 'C' ) ) );
Spoko_Content_MCP::move_blocks( array( 'post_id' => 3, 'from_path' => '4', 'target_path' => '0', 'position' => 'before', 'expected_hash' => $hash ) );
check( 'move backwards', array( 'C', 'A', 'B' ) === texts( 3 ) );
$group = "<!-- wp:group -->\n<div class=\"wp-block-group\">" . para( 'G1' ) . "\n\n" . para( 'G2' ) . "</div>\n<!-- /wp:group -->";
$hash  = make_post( 3, array( para( 'A' ), $group ) );
// Inner blocks have no blank separators of their own (those sit in the parent's innerContent): G2 is 2.1.
$r     = Spoko_Content_MCP::move_blocks( array( 'post_id' => 3, 'from_path' => '0', 'target_path' => '2.1', 'position' => 'after', 'expected_hash' => $hash ) );
$tree  = parse_blocks( $GLOBALS['posts'][3]->post_content );
$named = array_values( array_filter( $tree, function ( $b ) { return null !== $b['blockName']; } ) );
$inner = $named ? array_map( function ( $b ) { return trim( strip_tags( $b['innerHTML'] ) ); }, $named[0]['innerBlocks'] ) : array();
check( 'move into a group', ! is_wp_error( $r ) && true === $r['saved'] && 1 === count( $named ) && array( 'G1', 'G2', 'A' ) === $inner );
$hash = make_post( 3, array( para( 'A' ), $group ) );
$r    = Spoko_Content_MCP::move_blocks( array( 'post_id' => 3, 'from_path' => '2', 'target_path' => '2.0', 'position' => 'after', 'expected_hash' => $hash ) );
check( 'target inside the moved block refused', is_wp_error( $r ) && 'bad_target' === $r->code );

// ---------------------------------------------------------------------------------------------------------
// Tool annotations (#20)
// ---------------------------------------------------------------------------------------------------------

$destructive = array();
foreach ( private_call( 'abilities' ) as $name => $args ) {
	$destructive[ $name ] = $args['meta']['annotations']['destructive'];
}
check( 'tools that overwrite or remove content are destructive', array( true, true, true ) === array( $destructive['spoko-content/replace-block'], $destructive['spoko-content/unwrap-block'], $destructive['spoko-content/delete-block'] ) );
check( 'adding and reordering tools are not', array( false, false, false ) === array( $destructive['spoko-content/insert-blocks'], $destructive['spoko-content/move-blocks'], $destructive['spoko-content/link-images'] ) );

// ---------------------------------------------------------------------------------------------------------
// find-media visibility and input limits (#21)
// ---------------------------------------------------------------------------------------------------------

function attachment( $id, $title ) {
	$a                 = new WP_Post();
	$a->ID             = $id;
	$a->post_title     = $title;
	$a->post_mime_type = 'image/jpeg';
	return $a;
}
// 21 readable; 22 belongs to a post the user cannot read (30); 23 was uploaded by someone else into the user's own
// draft (31): unreadable itself, readable through its post, as the REST API decides.
$in_own_draft              = attachment( 23, 'uploaded by someone else into my draft' );
$in_own_draft->post_parent = 31;
$of_other_draft            = attachment( 22, 'of someone else draft' );
$of_other_draft->post_parent = 30;
$GLOBALS['attachments'] = array( attachment( 21, 'public' ), $of_other_draft, $in_own_draft );
$GLOBALS['unreadable']  = array( 22, 23, 30 );
$r                      = Spoko_Content_MCP::find_media( array( 'search' => 'x' ) );
check( 'find-media skips files of posts the user cannot read', array( 21, 23 ) === array_column( $r['media'], 'id' ) );
$GLOBALS['unreadable'] = array();

// ---------------------------------------------------------------------------------------------------------
// get-outline from_path "0" (#2)
// ---------------------------------------------------------------------------------------------------------

$group = "<!-- wp:group -->\n<div class=\"wp-block-group\">" . para( 'Inner A' ) . para( 'Inner B' ) . "</div>\n<!-- /wp:group -->";
make_post( 1, array( $group, para( 'Outer' ) ) );
$r = Spoko_Content_MCP::get_outline( array( 'post_id' => 1, 'from_path' => '0' ) );
check( 'get-outline from_path "0" lists the first block\'s children', array( '0.0', '0.1' ) === array_column( $r['blocks'], 'path' ) );
$r = Spoko_Content_MCP::get_outline( array( 'post_id' => 1 ) );
// The blank line between top-level blocks is block 1 of parse_blocks(), so the paragraph is path 2.
check( 'get-outline without from_path lists the whole post', array( '0', '2' ) === array_column( $r['blocks'], 'path' ) );
$r = Spoko_Content_MCP::get_outline( array( 'post_id' => 1, 'from_path' => '' ) );
check( 'get-outline with an empty from_path lists the whole post', array( '0', '2' ) === array_column( $r['blocks'], 'path' ) );

// ---------------------------------------------------------------------------------------------------------
// Custom post types (#4)
// ---------------------------------------------------------------------------------------------------------

as_user( true );
$by_type = function ( $type ) {
	$hash = make_post( 1, array( para( 'One' ) ) );
	$GLOBALS['posts'][1]->post_type = $type;
	return Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '0', 'markup' => para( 'Uno' ), 'expected_hash' => $hash ) );
};
$r = $by_type( 'case_study' );
check( 'a custom type the block editor opens can be edited', true === $r['saved'] && array( 'Uno' ) === texts( 1 ) );
foreach ( array( 'legacy', 'product_feed', 'hidden_store', 'attachment', 'wp_block', 'unregistered' ) as $type ) {
	$r = $by_type( $type );
	check( "post type $type is not found", is_wp_error( $r ) && 'not_found' === $r->get_error_code() );
}
$GLOBALS['filters']['spoko_content_mcp_post_types'] = function ( $types ) { return array_diff( $types, array( 'page' ) ); };
$r = $by_type( 'page' );
check( 'the filter narrows the list: a page is not found', is_wp_error( $r ) && 'not_found' === $r->get_error_code() );
$GLOBALS['filters']['spoko_content_mcp_post_types'] = function ( $types ) { return array_merge( $types, array( 'wp_block' ) ); };
$r = $by_type( 'wp_block' );
check( 'the filter extends the list: a synced pattern can be edited', true === $r['saved'] );
unset( $GLOBALS['filters']['spoko_content_mcp_post_types'] );

// ---------------------------------------------------------------------------------------------------------
// Writes on posts that already have structural problems (#1)
// ---------------------------------------------------------------------------------------------------------

as_user( true );
$classic = "<p>Old classic text</p>\n<ul><li>item</li></ul>";

// HTML from the classic editor stays where it is; an edit elsewhere is saved and says what is still there.
$hash = make_post( 1, array( $classic, para( 'One' ) ) );
$r    = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '1', 'markup' => para( 'Uno' ), 'expected_hash' => $hash ) );
check( 'edit next to classic HTML is saved', is_array( $r ) && true === $r['saved'] && false !== strpos( $GLOBALS['posts'][1]->post_content, 'Uno' ) );
check( 'existing problems reported with their path', 1 === count( $r['existing_problems'] ?? array() ) && 0 === strpos( $r['existing_problems'][0], 'Freeform HTML at path 0:' ) );

// Inserting before the classic chunk moves it to path 1; it is the same HTML, so not a new problem.
$hash = make_post( 1, array( $classic, para( 'One' ) ) );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '0', 'position' => 'before', 'markup' => para( 'First' ), 'expected_hash' => $hash, 'dry_run' => true ) );
check( 'dry run: moved classic HTML is not a new problem', is_array( $r ) && true === $r['dry_run'] && 0 === strpos( $r['existing_problems'][0] ?? '', 'Freeform HTML at path 1:' ) );

// Moving the classic chunk is allowed too.
$hash = make_post( 1, array( $classic, para( 'One' ) ) );
$r    = Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '0', 'target_path' => '1', 'position' => 'after', 'expected_hash' => $hash ) );
check( 'classic HTML can be moved', is_array( $r ) && true === $r['saved'] );

// Two stray chunks can be fixed one at a time.
$hash = make_post( 1, array( '<p>stray one</p>', para( 'Mid' ), '<p>stray two</p>' ) );
$r    = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '0', 'markup' => para( 'stray one' ), 'expected_hash' => $hash ) );
check( 'first of two stray chunks fixed, second reported', is_array( $r ) && true === $r['saved'] && 1 === count( $r['existing_problems'] ?? array() ) && false !== strpos( $r['existing_problems'][0], 'stray two' ) );
$r = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '2', 'markup' => para( 'stray two' ), 'expected_hash' => md5( $GLOBALS['posts'][1]->post_content ) ) );
check( 'second stray chunk fixed, nothing left to report', is_array( $r ) && true === $r['saved'] && ! isset( $r['existing_problems'] ) && array() === private_call( 'find_problems', $GLOBALS['posts'][1]->post_content ) );

// Deleting the block between two stray chunks joins them into one; that is not new HTML.
$hash = make_post( 1, array( '<p>stray one</p>', para( 'Mid' ), '<p>stray two</p>' ) );
$r    = Spoko_Content_MCP::delete_block( array( 'post_id' => 1, 'path' => '1', 'expected_hash' => $hash ) );
check( 'stray chunks joined by a delete are not a new problem', is_array( $r ) && true === $r['saved'] && 1 === count( $r['existing_problems'] ?? array() ) );

// A clean post reports nothing extra.
$hash = make_post( 1, array( para( 'One' ) ) );
$r    = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '0', 'markup' => para( 'Uno' ), 'expected_hash' => $hash ) );
check( 'clean post: no existing_problems key', is_array( $r ) && true === $r['saved'] && ! array_key_exists( 'existing_problems', $r ) );

// added_problems() itself: new freeform HTML and a worse comment balance are still refused.
$before = private_call( 'structure', implode( "\n\n", array( '<p>old</p>', para( 'One' ) ) ) );
$after  = private_call( 'structure', implode( "\n\n", array( '<p>old</p>', para( 'One' ), '<p>new</p>' ) ) );
$added  = private_call( 'added_problems', $before, $after );
check( 'new freeform HTML refused, old not listed', 1 === count( $added ) && false !== strpos( $added[0], 'new' ) && false === strpos( $added[0], 'old' ) );
$unclosed = "<!-- wp:group -->\n<div class=\"wp-block-group\">" . para( 'x' ) . '</div>';
$before   = private_call( 'structure', para( 'One' ) );
$after    = private_call( 'structure', para( 'One' ) . "\n\n" . $unclosed );
check( 'an edit that unbalances block comments is refused', 1 === count( private_call( 'added_problems', $before, $after ) ) );
$before = private_call( 'structure', $unclosed . "\n\n" . para( 'One' ) );
$after  = private_call( 'structure', $unclosed . "\n\n" . para( 'Uno' ) );
check( 'an unclosed block the post already had does not block an edit', array() === private_call( 'added_problems', $before, $after ) );
$after = private_call( 'structure', $unclosed . "\n\n" . $unclosed );
$added = private_call( 'added_problems', $before, $after );
check( 'a second unclosed block is refused', 0 === strpos( $added[0] ?? '', 'Unbalanced block comments: 4 opening, 2 closing.' ) );

$abilities = private_call( 'abilities' );
check( 'markup limited to 1,000,000 characters', 1000000 === $abilities['spoko-content/replace-block']['input_schema']['properties']['markup']['maxLength'] && 1000000 === $abilities['spoko-content/insert-blocks']['input_schema']['properties']['markup']['maxLength'] );
check( 'move-blocks count limited to 100', 100 === $abilities['spoko-content/move-blocks']['input_schema']['properties']['count']['maximum'] );

// register_server(): an MCP Adapter with another API is logged, never a fatal error.
$log = tempnam( sys_get_temp_dir(), 'spoko' );
ini_set( 'error_log', $log );
function adapter_log() {
	$text = (string) file_get_contents( $GLOBALS['log'] );
	file_put_contents( $GLOBALS['log'], '' );
	return $text;
}
class Fake_Adapter {
	public $calls = array();
	public $result = true;
	function create_server( ...$args ) {
		$this->calls[] = $args;
		if ( $this->result instanceof Throwable ) {
			throw $this->result;
		}
		return $this->result;
	}
}
$adapter = new Fake_Adapter();
Spoko_Content_MCP::register_server( $adapter );
$text = adapter_log();
check( 'adapter classes missing: nothing registered, reason logged', array() === $adapter->calls && false !== strpos( $text, 'HttpTransport' ) && false !== strpos( $text, 'ErrorLogMcpErrorHandler' ) );
eval( 'namespace WP\MCP\Transport; class HttpTransport {}' );
eval( 'namespace WP\MCP\Infrastructure\ErrorHandling; class ErrorLogMcpErrorHandler {}' );
Spoko_Content_MCP::register_server( new stdClass() );
check( 'adapter without create_server() logged', false !== strpos( adapter_log(), 'create_server()' ) );
Spoko_Content_MCP::register_server( $adapter );
$args = $adapter->calls[0] ?? array();
check( 'adapter 0.5.0 API: server registered, nothing logged', '' === adapter_log() && 'spoko' === $args[1] && 'content' === $args[2] && Spoko_Content_MCP::VERSION === $args[5] && array( 'WP\MCP\Transport\HttpTransport' ) === $args[6] && in_array( 'spoko-content/get-outline', $args[9], true ) );
$adapter->result = new TypeError( 'Argument #7 must be of type string' );
Spoko_Content_MCP::register_server( $adapter );
check( 'adapter signature change caught and logged', false !== strpos( adapter_log(), 'Argument #7' ) );
$adapter->result = new WP_Error( 'invalid_error_handler', 'Error handler class does not exist.' );
Spoko_Content_MCP::register_server( $adapter );
check( 'WP_Error from create_server() logged', false !== strpos( adapter_log(), 'Error handler class does not exist.' ) );
ini_restore( 'error_log' );
unlink( $log );

// preg_replace() failures: invalid UTF-8 keeps a preview, a PCRE error does not hide an existing link.
check( 'preview of invalid UTF-8 is a string', is_string( private_call( 'preview', "caf\xE9  ok" ) ) && '' !== private_call( 'preview', "caf\xE9  ok" ) );
$limit = ini_get( 'pcre.backtrack_limit' );
ini_set( 'pcre.backtrack_limit', '1' );
$linked = array( 'blockName' => 'core/image', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '<figure class="wp-block-image"><a href="https://x.test/a.jpg"><img src="https://x.test/a.jpg"/></a><figcaption>c</figcaption></figure>' );
check( 'link-images skips a linked image when PCRE fails', '' === private_call( 'link_image_block', $linked, 1 ) );
ini_set( 'pcre.backtrack_limit', $limit );

// The constant opts in too (defined last: a constant cannot be undefined again).
as_user( true );
define( 'SPOKO_CONTENT_MCP_ALLOW_UNFILTERED_HTML', true );
$hash = make_post( 1, array( para( 'One' ) ) );
Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '0', 'markup' => $script, 'expected_hash' => $hash ) );
check( 'opt-in constant: script kept', false !== strpos( $GLOBALS['posts'][1]->post_content, '<script>' ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
