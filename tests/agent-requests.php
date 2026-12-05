<?php
/**
 * Tests for the Posts → Agent requests list page: which explanation and which "nothing waiting" line it gives for
 * each combination of publishing mode and holding edits, that the settings link is there only for a person who can
 * open the settings, and that the "No open requests." line is gone. Each case renders the page in a child process
 * (the page caches what is waiting for the length of a request) with stand-ins for WordPress's output functions.
 *
 * Run: php tests/agent-requests.php
 */

define( 'ABSPATH', __DIR__ . '/' );

if ( false !== getenv( 'SPOKO_TEST_CASE' ) ) {
	$case = json_decode( getenv( 'SPOKO_TEST_CASE' ), true );

	// Code on the site that decides per post, as the two filters allow: they run with the post a tool works on and
	// with none for the site-wide question the page asks. Held edits only for post 12, publishing only for post 5.
	$GLOBALS['filters'] = array();
	if ( 'hold' === $case['per_post'] ) {
		$GLOBALS['filters']['spoko_content_mcp_hold_live_edits'] = static function ( $value, $post = null ) { return $post && 12 === $post->ID ? true : $value; };
	}
	if ( 'publish' === $case['per_post'] ) {
		$GLOBALS['filters']['spoko_content_mcp_publish_mode'] = static function ( $value, $post = null ) { return $post && 5 === $post->ID ? 'approval' : $value; };
	}
	$GLOBALS['options'] = array( 'spoko_content_mcp_settings' => $case['settings'] );
	$GLOBALS['posts']   = array();
	function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ]( $value, ...$args ) : $value; }
	function has_filter( $tag ) { return isset( $GLOBALS['filters'][ $tag ] ); }
	function add_action() {}
	function add_filter() {}
	function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
	function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
	function is_admin() { return true; }
	function __( $s ) { return $s; }
	function esc_html__( $s ) { return $s; }
	function esc_html_e( $s ) { echo htmlspecialchars( $s ); }
	function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
	function esc_attr( $s ) { return htmlspecialchars( (string) $s ); }
	function esc_attr__( $s ) { return htmlspecialchars( $s ); }
	function wp_register_style( $handle, $src, $deps = array(), $ver = false ) { $GLOBALS['enqueued'][] = array( 'register_style', $handle ); }
	function wp_enqueue_style( $handle ) { $GLOBALS['enqueued'][] = array( 'enqueue_style', $handle ); }
	function wp_add_inline_style( $handle, $css ) { $GLOBALS['enqueued'][] = array( 'inline_style', $handle, 0 === strpos( $css, '.wrap.spoko-mcp' ) ); }
	function add_submenu_page( $parent, $title, $label, $cap, $slug, $callback ) { return 'posts_page_' . $slug; }
	function esc_url( $s ) { return htmlspecialchars( (string) $s ); }
	function wp_kses( $s ) { return $s; }
	function admin_url( $path = '' ) { return 'https://cms.example.com/wp-admin/' . $path; }
	function add_query_arg( $key, $value, $url ) { return $url . '&' . $key . '=' . $value; }
	function current_user_can( $cap, ...$args ) { return in_array( $cap, $GLOBALS['caps'], true ); }
	function wp_date( $format, $unix ) { return gmdate( $format, $unix ); }
	function get_userdata( $id ) { return (object) array( 'display_name' => 'Agent' ); }
	function get_post_thumbnail_id() { return 0; }
	function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['posts'][ $id ]->meta[ $key ] ?? ''; }
	function get_posts( $args ) {
		$found = array();
		foreach ( $GLOBALS['posts'] as $post ) {
			if ( isset( $post->meta[ $args['meta_key'] ] ) && in_array( $post->post_status, (array) $args['post_status'], true ) ) {
				$found[] = $post;
			}
		}
		return $found;
	}
	function taxonomy_exists( $taxonomy ) { return in_array( $taxonomy, array( 'category', 'post_tag' ), true ); }
	require __DIR__ . '/post-types-stub.php';
	require dirname( __DIR__ ) . '/spoko-content-mcp.php';

	$GLOBALS['caps'] = $case['caps'];
	if ( $case['request'] ) {
		$GLOBALS['posts'][5] = (object) array(
			'ID'          => 5,
			'post_title'  => 'Waiting post',
			'post_type'   => 'post',
			'post_status' => 'pending',
			'meta'        => array(
				Spoko_Content_MCP_Publishing::REQUEST_META => array(
					'id'        => 'r1',
					'state'     => 'requested',
					'user'      => 7,
					'requested' => time(),
				),
			),
		);
	}
	if ( $case['held'] ) {
		$GLOBALS['posts'][12] = (object) array(
			'ID'           => 12,
			'post_title'   => 'Held post',
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_content' => 'Live',
			'meta'         => array(
				Spoko_Content_MCP_Held::META => array(
					'id'        => 'h1',
					'content'   => 'Proposed',
					'author'    => 7,
					'base_hash' => Spoko_Content_MCP::hash( 'Live' ),
				),
			),
		);
	}
	$GLOBALS['enqueued'] = array();
	$_GET = array();
	if ( 'enqueue' === $case['action'] ) {
		Spoko_Content_MCP_Review::menu();
		Spoko_Content_MCP_Review::enqueue( 'edit.php' );
		Spoko_Content_MCP_Review::enqueue( 'posts_page_spoko-content-review' );
		echo json_encode( $GLOBALS['enqueued'] );
		exit( 0 );
	}
	Spoko_Content_MCP_Review::render();
	exit( 0 );
}

$pass = 0;
$fail = 0;
function check( $name, $ok ) {
	global $pass, $fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$ok ? $pass++ : $fail++;
}

// Renders the page for a case and returns its HTML.
function page( array $settings, array $caps, bool $request = false, bool $held = false, string $per_post = '', string $action = 'render' ): string {
	$case = array(
		'settings' => $settings,
		'caps'     => $caps,
		'request'  => $request,
		'held'     => $held,
		'per_post' => $per_post,
		'action'   => $action,
	);
	$cmd  = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ );
	// putenv() instead of a `VAR=value` prefix: cmd.exe on Windows does not understand the prefix.
	putenv( 'SPOKO_TEST_CASE=' . json_encode( $case ) );
	$html = (string) shell_exec( $cmd . ' 2>&1' );
	putenv( 'SPOKO_TEST_CASE' );
	return $html;
}

$admin  = array( 'manage_options', 'publish_posts', 'edit_post', 'publish_post' );
$editor = array( 'publish_posts', 'edit_post', 'publish_post' );
$link   = 'options-general.php?page=spoko-content-mcp';

// Both kinds on (publishing in approval mode, edits held): both explanations, both "nothing waiting" lines.
$html = page( array( 'publish_mode' => 'approval', 'hold_live_edits' => true ), $admin );
check( 'names the plugin', false !== strpos( $html, 'Spoko Content Editor for MCP' ) );
check( 'an administrator gets the settings link', false !== strpos( $html, $link ) );
check( 'the publish kind is on, with its explanation and its own empty line', false !== strpos( $html, 'asks to publish it and the request appears here' ) && false !== strpos( $html, 'No post is waiting to be published' ) );
check( 'approval mode says nothing goes live without approval', false !== strpos( $html, 'Nothing goes live until someone approves it here' ) );
check( 'the held kind is on, with its explanation and its own empty line', false !== strpos( $html, 'the change waits here' ) && false !== strpos( $html, 'No edit is waiting for approval' ) );
check( 'the old one-line empty state is gone', false === strpos( $html, 'No open requests' ) );
check( 'no "cannot arrive" notice when something can arrive', false === strpos( $html, 'No request can arrive' ) );

// An Editor (cannot open the settings) reads the same explanations but gets no link.
$html = page( array( 'publish_mode' => 'approval', 'hold_live_edits' => true ), $editor );
check( 'an editor gets no settings link', false === strpos( $html, $link ) && false === strpos( $html, 'options-general.php' ) );
check( 'an editor is told an administrator sets this', false !== strpos( $html, 'An administrator sets what agents may ask for' ) );
check( 'an editor still reads which kinds are on', false !== strpos( $html, 'the change waits here' ) && false !== strpos( $html, 'asks to publish it and the request appears here' ) );

// Publishing off, edits held.
$html = page( array( 'publish_mode' => 'off', 'hold_live_edits' => true ), $admin );
check( 'publishing off: says agents cannot ask to publish', false !== strpos( $html, 'Publishing is switched off in the settings, so agents cannot ask to publish' ) );
check( 'publishing off: no empty line for publish requests', false === strpos( $html, 'No post is waiting to be published' ) );
check( 'publishing off: the held kind is still on', false !== strpos( $html, 'the change waits here' ) && false !== strpos( $html, 'No edit is waiting for approval' ) );
check( 'publishing off: no "cannot arrive" notice', false === strpos( $html, 'No request can arrive' ) );

// Publishing on, edits not held.
$html = page( array( 'publish_mode' => 'approval', 'hold_live_edits' => false ), $admin );
check( 'edits not held: says they are saved at once', false !== strpos( $html, 'new edits to published posts are saved at once' ) );
check( 'edits not held: no empty line for held edits', false === strpos( $html, 'No edit is waiting for approval' ) );
check( 'edits not held: the publish kind is on', false !== strpos( $html, 'No post is waiting to be published' ) );

// Both off: the page says that nothing can arrive.
$html = page( array( 'publish_mode' => 'off', 'hold_live_edits' => false ), $admin );
check( 'both off: says both kinds are switched off in the settings', false !== strpos( $html, 'Both kinds of request are switched off in the settings' ) );
check( 'both off: neither empty line', false === strpos( $html, 'No post is waiting' ) && false === strpos( $html, 'No edit is waiting' ) );

// Direct mode: the page does not promise that everything passes through it.
$html = page( array( 'publish_mode' => 'direct', 'hold_live_edits' => false ), $admin );
check( 'direct mode: the publish kind is on', false !== strpos( $html, 'asks to publish it and the request appears here' ) );
check( 'direct mode: no promise that nothing goes live without approval', false === strpos( $html, 'Nothing goes live until someone approves it here' ) );

// A held edit waiting with no publish request: the table is there and "No open requests." is not under it.
$html = page( array( 'publish_mode' => 'approval', 'hold_live_edits' => true ), $editor, false, true );
check( 'a held edit waiting is listed', false !== strpos( $html, 'Held post' ) && false !== strpos( $html, 'Waiting for approval' ) );
check( 'with a held edit waiting, the publish kind keeps its own empty line', false !== strpos( $html, 'No post is waiting to be published' ) );
check( 'with a held edit waiting, no empty line for held edits', false === strpos( $html, 'No edit is waiting for approval' ) );
check( 'with a held edit waiting, "No open requests." never appears', false === strpos( $html, 'No open requests' ) );

// A publish request waiting.
$html = page( array( 'publish_mode' => 'approval', 'hold_live_edits' => true ), $editor, true );
check( 'a publish request waiting is listed', false !== strpos( $html, 'Waiting post' ) && false === strpos( $html, 'No post is waiting to be published' ) );

// Switched off with something left from before: still listed, and says why.
$html = page( array( 'publish_mode' => 'off', 'hold_live_edits' => false ), $editor, true, true );
check( 'off, with leftovers: both are still listed', false !== strpos( $html, 'Waiting post' ) && false !== strpos( $html, 'Held post' ) );
check( 'off, with leftovers: the page says they are from before', false !== strpos( $html, 'made before it was switched off' ) && false !== strpos( $html, 'held before it was switched off' ) );

check( 'off, with leftovers: held edits keep going into the held edit until someone decides', false !== strpos( $html, 'keep going into the held edit until someone decides' ) );
check( 'off, with leftovers: no "cannot arrive" notice while something is listed', false === strpos( $html, 'switched off in the settings:' ) );
check( 'no code on the site: no sentence about a filter', false === strpos( $html, 'Code on this site' ) );

// Both kinds off in the settings and nothing listed, with and without code on the site that decides per post.
$html = page( array( 'publish_mode' => 'off', 'hold_live_edits' => false ), $admin );
check( 'both off, plain site: the notice does not mention code', false !== strpos( $html, 'Both kinds of request are switched off in the settings' ) && false === strpos( $html, 'Code on this site' ) );
check( 'both off: the texts speak about the settings, never "no request can arrive"', false === strpos( $html, 'No request can arrive' ) && false === strpos( $html, 'so nothing new waits here' ) && false !== strpos( $html, 'Holding edits is switched off in the settings' ) );
$html = page( array( 'publish_mode' => 'off', 'hold_live_edits' => false ), $admin, false, false, 'hold' );
check( 'edits held for one post by code: the page does not claim that no request can arrive', false === strpos( $html, 'No request can arrive' ) && false !== strpos( $html, 'a request can still arrive for some posts' ) );
check( 'edits held for one post by code: the Off text names the filter and says it can hold some posts', false !== strpos( $html, 'spoko_content_mcp_hold_live_edits, which can hold the edits of some posts' ) );
$html = page( array( 'publish_mode' => 'off', 'hold_live_edits' => false ), $admin, false, false, 'publish' );
check( 'publishing allowed for one post by code: the Off text says so and the notice says a request can still arrive', false !== strpos( $html, 'spoko_content_mcp_publish_mode, which can allow it for some posts' ) && false !== strpos( $html, 'a request can still arrive for some posts' ) );
$html = page( array( 'publish_mode' => 'approval', 'hold_live_edits' => true ), $admin, false, false, 'hold' );
check( 'a filter with the switches on: nothing about code is added to the On texts', false === strpos( $html, 'Code on this site' ) );

// A leftover held edit while the switch is off: listed, and the page says further edits still go into it.
$html = page( array( 'publish_mode' => 'approval', 'hold_live_edits' => false ), $editor, false, true );
check( 'leftover held edit, switch off: listed, with the true sentence instead of "saved at once" for those posts', false !== strpos( $html, 'Held post' ) && false !== strpos( $html, 'Further edits an agent makes to those posts keep going into the held edit until someone decides' ) && false !== strpos( $html, 'Holding edits is switched off in the settings' ) );

// The look: two cards under one main heading, the plugin's wrapper, the style rules loaded on this page only.
$html = page( array( 'publish_mode' => 'approval', 'hold_live_edits' => true ), $admin );
check( 'the list has the plugin\'s wrapper, one main heading and two cards with their own headings', false !== strpos( $html, '<div class="wrap spoko-mcp">' ) && 1 === substr_count( $html, '<h1>' ) && 2 === substr_count( $html, '<section class="card kind' ) && 2 === substr_count( $html, '<h2 id=' ) );
check( 'both kinds on: an On badge in words on each card', 2 === substr_count( $html, '<span class="badge ok">On</span>' ) );
check( 'nothing waiting: each card has its empty state, the cards sit side by side', 2 === substr_count( $html, '<h3>Nothing waiting</h3>' ) && false !== strpos( $html, '<div class="kinds">' ) );
$html = page( array( 'publish_mode' => 'off', 'hold_live_edits' => true ), $admin );
check( 'a kind that is off says so in words and has no empty state', false !== strpos( $html, '<span class="badge outline">Off in the settings</span>' ) && 1 === substr_count( $html, '<h3>Nothing waiting</h3>' ) );
$html = page( array( 'publish_mode' => 'approval', 'hold_live_edits' => true ), $editor, false, true );
check( 'something waiting: the table is inside its card and the cards stand one under the other', false !== strpos( $html, '<div class="kinds has-items">' ) && false !== strpos( $html, '<table class="table">' ) && false === strpos( $html, 'widefat' ) );
$loaded = json_decode( page( array(), $admin, false, false, '', 'enqueue' ), true );
check( 'the style rules are loaded on the Agent requests page and on no other', array( array( 'register_style', 'spoko-content-mcp-admin' ), array( 'enqueue_style', 'spoko-content-mcp-admin' ), array( 'inline_style', 'spoko-content-mcp-admin', true ) ) === $loaded );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
