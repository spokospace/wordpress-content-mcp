<?php
/**
 * Tests for the top of Settings → Spoko Content Editor: the warning notices, the status of what is in effect, the
 * risk notices next to their fields, the Copy button and where its script is loaded. Each case renders the screen
 * in a child process (constants cannot be undefined) with stand-ins for WordPress's functions.
 *
 * Run: php tests/settings-status.php
 */

define( 'ABSPATH', __DIR__ . '/' );

if ( false !== getenv( 'SPOKO_TEST_CASE' ) ) {
	$case = json_decode( getenv( 'SPOKO_TEST_CASE' ), true );

	foreach ( $case['constants'] as $name => $value ) {
		define( $name, $value );
	}
	$GLOBALS['filters']  = $case['filters'];
	$GLOBALS['options']  = array( 'spoko_content_mcp_settings' => $case['settings'] );
	$GLOBALS['enqueued'] = array();
	$GLOBALS['posts']    = array();
	$GLOBALS['users']    = array();
	$GLOBALS['super_admins'] = $case['super_admins'];
	// Accounts that stand before the named ones in the user query, to fill the list past its limit.
	$filler = array();
	for ( $i = 0; $i < $case['filler']; $i++ ) {
		$filler[] = array( 'login' => 'filler-' . $i, 'role' => 'author', 'caps' => array( 'publish_posts' ) );
	}
	foreach ( array_merge( $filler, $case['users'] ) as $i => $user ) {
		$GLOBALS['users'][] = (object) array(
			'ID'         => $i + 1,
			'user_login' => $user['login'],
			'display_name' => isset( $user['name'] ) ? $user['name'] : $user['login'],
			'roles'      => array( $user['role'] ),
			'allcaps'    => $user['caps'],
			// An empty application-password row (the last password was revoked), and an account of the network
			// that has no role on this site.
			'revoked'    => ! empty( $user['revoked'] ),
			'member'     => ! isset( $user['member'] ) || $user['member'],
		);
	}
	if ( $case['adapter'] ) {
		class Fake_Adapter {}
		class_alias( 'Fake_Adapter', 'WP\MCP\Core\McpAdapter' );
		define( 'WP_MCP_VERSION', '0.7.2' );
	}
	class WP_Application_Passwords {
		const USERMETA_KEY_APPLICATION_PASSWORDS = '_application_passwords';
		public static function get_user_application_passwords( $id ) { return $GLOBALS['users'][ $id - 1 ]->revoked ? array() : array( array( 'name' => 'agent' ) ); }
	}
	function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ] : $value; }
	function has_filter( $tag ) { return isset( $GLOBALS['filters'][ $tag ] ); }
	function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $s ) ); }
	function wp_unslash( $s ) { return $s; }
	function wp_register_style( $handle, $src, $deps = array(), $ver = false ) { $GLOBALS['enqueued'][] = array( 'register_style', $handle, $src ); }
	function wp_enqueue_style( $handle ) { $GLOBALS['enqueued'][] = array( 'enqueue_style', $handle ); }
	function wp_add_inline_style( $handle, $css ) { $GLOBALS['enqueued'][] = array( 'inline_style', $handle, 0 === strpos( $css, '.wrap.spoko-mcp' ) ); }
	function wp_kses( $s, $allowed = array() ) { return $s; }
	function add_action() {}
	function add_filter() {}
	function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
	function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
	function is_admin() { return true; }
	function __( $s ) { return $s; }
	function _n( $single, $plural, $number ) { return 1 === $number ? $single : $plural; }
	function esc_html__( $s ) { return htmlspecialchars( $s ); }
	function esc_attr__( $s ) { return htmlspecialchars( $s ); }
	function esc_html_e( $s ) { echo htmlspecialchars( $s ); }
	function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
	function esc_attr( $s ) { return htmlspecialchars( (string) $s ); }
	function esc_url( $s ) { return htmlspecialchars( (string) $s ); }
	function wp_kses_post( $s ) { return $s; }
	function admin_url( $path = '' ) { return 'https://cms.example.com/wp-admin/' . $path; }
	// A path only, as on a site that filters rest_url(): the screen must still show the endpoint with scheme and host.
	function rest_url( $path = '' ) { return '/wp-json/' . $path; }
	function site_url() { return 'https://cms.example.com'; }
	class WP_Http {
		public static function make_absolute_url( $maybe, $url ) { return 0 === strpos( $maybe, 'http' ) ? $maybe : rtrim( $url, '/' ) . $maybe; }
	}
	function get_edit_user_link( $id ) { return 'https://cms.example.com/wp-admin/user-edit.php?user_id=' . $id; }
	function current_user_can( $cap, ...$args ) { return in_array( $cap, array( 'manage_options', 'edit_post' ), true ); }
	// A held edit left from before, when the case asks for one (Review::open_edits() looks for posts with the meta).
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
	// A super administrator of a network can do everything, with or without a role on the site.
	function user_can( $user, $cap ) { return in_array( $cap, $user->allcaps, true ) || in_array( $user->user_login, get_super_admins(), true ); }
	function is_multisite() { return array() !== $GLOBALS['super_admins']; }
	function get_super_admins() { return $GLOBALS['super_admins']; }
	// As WP_User_Query: the users of this site (of the whole network with blog_id 0), "capability" keeps the users
	// whose role or own capabilities have it, "login__in" the named ones, "number" cuts the list.
	function get_users( $args ) {
		$users = $GLOBALS['users'];
		if ( ! isset( $args['blog_id'] ) || 0 !== $args['blog_id'] ) {
			$users = array_values( array_filter( $users, function ( $user ) { return $user->member; } ) );
		}
		if ( isset( $args['login__in'] ) ) {
			$users = array_values( array_filter( $users, function ( $user ) use ( $args ) { return in_array( $user->user_login, $args['login__in'], true ); } ) );
		}
		if ( isset( $args['capability'] ) ) {
			$users = array_values( array_filter( $users, function ( $user ) use ( $args ) { return in_array( $args['capability'], $user->allcaps, true ); } ) );
		}
		return isset( $args['number'] ) ? array_slice( $users, 0, $args['number'] ) : $users;
	}
	function wp_roles() { return (object) array( 'role_names' => array( 'administrator' => 'Administrator', 'editor' => 'Editor' ) ); }
	function translate_user_role( $name ) { return $name; }
	function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
	// What WordPress holds: this plugin's registered tools (as register_abilities() leaves them) and another plugin's
	// tool in the same category (SPOKO Enhanced WP REST API names its abilities spoko/…).
	class Fake_Ability {
		private $name;
		public function __construct( $name ) { $this->name = $name; }
		public function get_name() { return $this->name; }
	}
	function wp_get_abilities() {
		$abilities = array();
		foreach ( Spoko_Content_MCP::tool_names() as $name ) {
			$abilities[] = new Fake_Ability( $name );
		}
		$abilities[] = new Fake_Ability( 'spoko/posts-get' );
		return $abilities;
	}
	function wp_get_upload_dir() { return array( 'baseurl' => 'https://cms.example.com/wp-content/uploads' ); }
	function settings_fields( $group ) {}
	function submit_button() { echo '<input type="submit" class="button button-primary" value="Save Changes">'; }
	function checked( $value, $current = true, $echo = true ) { $out = (string) $value === (string) $current ? "checked='checked'" : ''; if ( $echo ) { echo $out; } return $out; }
	function disabled( $value, $current = true, $echo = true ) { $out = (string) $value === (string) $current ? "disabled='disabled'" : ''; if ( $echo ) { echo $out; } return $out; }
	function add_options_page( $title, $menu, $cap, $slug, $callback ) { return 'settings_page_' . $slug; }
	function wp_enqueue_script( $handle ) { $GLOBALS['enqueued'][] = array( 'enqueue', $handle ); }
	function wp_add_inline_script( $handle, $code ) { $GLOBALS['enqueued'][] = array( 'inline', $handle, strlen( $code ) > 0 ); }
	function taxonomy_exists( $taxonomy ) { return in_array( $taxonomy, array( 'category', 'post_tag' ), true ); }
	require __DIR__ . '/post-types-stub.php';
	require dirname( __DIR__ ) . '/spoko-content-mcp.php';

	if ( $case['leftover'] ) {
		$GLOBALS['posts'][12] = (object) array(
			'ID'          => 12,
			'post_title'  => 'Held post',
			'post_type'   => 'post',
			'post_status' => 'publish',
			'meta'        => array( Spoko_Content_MCP_Held::META => array( 'id' => 'h1', 'content' => 'Proposed', 'author' => 7 ) ),
		);
	}
	$_GET = '' === $case['tab'] ? array() : array( 'tab' => $case['tab'] );
	if ( 'css' === $case['action'] ) {
		echo Spoko_Content_MCP_Settings::css();
		exit( 0 );
	}
	if ( 'enqueue' === $case['action'] ) {
		Spoko_Content_MCP_Settings::menu();
		Spoko_Content_MCP_Settings::enqueue( 'edit.php' );
		Spoko_Content_MCP_Settings::enqueue( 'settings_page_spoko-content-mcp' );
		echo json_encode( $GLOBALS['enqueued'] );
		exit( 0 );
	}
	Spoko_Content_MCP_Settings::render();
	exit( 0 );
}

$pass = 0;
$fail = 0;
function check( $name, $ok ) {
	global $pass, $fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$ok ? $pass++ : $fail++;
}

// Runs a case in a child process and returns what it printed.
function run_case( array $case ): string {
	$case += array(
		'settings'  => array(),
		'constants' => array(),
		'filters'   => array(),
		'users'     => array(),
		'filler'    => 0,
		'super_admins' => array(),
		'adapter'   => true,
		'leftover'  => false,
		'tab'       => '',
		'action'    => 'render',
	);
	$cmd  = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ );
	// putenv() instead of a `VAR=value` prefix: cmd.exe on Windows does not understand the prefix.
	putenv( 'SPOKO_TEST_CASE=' . json_encode( $case ) );
	$out = (string) shell_exec( $cmd . ' 2>&1' );
	putenv( 'SPOKO_TEST_CASE' );
	return $out;
}

// The part of the screen above the status.
function warnings_of( string $html ): string {
	$end = strpos( $html, '<section aria-labelledby="spoko-content-mcp-status">' );
	return false === $end ? '' : substr( $html, 0, $end );
}

// The status tiles.
function status_of( string $html ): string {
	$start = strpos( $html, '<section aria-labelledby="spoko-content-mcp-status">' );
	$end   = strpos( $html, '</section>', (int) $start );
	return false === $start || false === $end ? '' : substr( $html, $start, $end - $start );
}

// The value line of a tile, by its label.
function tile( string $html, string $label ): string {
	$status = status_of( $html );
	if ( 1 === preg_match( '/<p class="tile-label">' . preg_quote( $label, '/' ) . ' .*?<\/li>/s', $status, $m ) ) {
		return $m[0];
	}
	return '';
}

$admin       = array( 'login' => 'marta', 'role' => 'administrator', 'caps' => array( 'manage_options', 'publish_posts', 'edit_published_posts' ) );
$other_admin = array( 'login' => 'piotr', 'role' => 'administrator', 'caps' => array( 'manage_options' ) );
$editor      = array( 'login' => 'content-agent', 'role' => 'editor', 'caps' => array( 'publish_posts', 'delete_others_posts' ) );
$author      = array( 'login' => 'draft-agent', 'role' => 'author', 'caps' => array( 'edit_posts' ) );

// Nothing to warn about: the adapter is there, publishing needs approval, no account has an application password.
$html = run_case( array() );
check( 'the screen renders', false !== strpos( $html, '<h1>Spoko Content Editor for MCP</h1>' ) );
check( 'with nothing wrong there is no warning notice', 0 === substr_count( warnings_of( $html ), 'notice-warning' ) );
check( 'the warnings and the status stand above the first setting', strpos( $html, 'id="spoko-content-mcp-status"' ) < strpos( $html, 'name="spoko_content_mcp_settings[create_drafts]"' ) );
check( 'the status names the adapter, its version and this site\'s endpoint', false !== strpos( tile( $html, 'MCP Adapter' ), '<p class="tile-value">Active</p>' ) && false !== strpos( tile( $html, 'MCP Adapter' ), 'Version 0.7.2.' ) && false !== strpos( tile( $html, 'MCP Adapter' ), 'https://cms.example.com/wp-json/spoko/content' ) );
check( 'the header badge says the adapter is active', false !== strpos( $html, 'MCP Adapter active</p>' ) );
check( 'the status says what publishing does in approval mode', false !== strpos( tile( $html, 'Publishing' ), '<p class="tile-value">Approval</p>' ) );
check( 'the status says edits to published posts are not held', false !== strpos( tile( $html, 'Published posts' ), '<p class="tile-value">Not held</p>' ) );
check( 'with no application password the status points to Connection', false !== strpos( tile( $html, 'Accounts' ), 'None yet' ) && false !== strpos( tile( $html, 'Accounts' ), 'page=spoko-content-mcp&amp;tab=connection' ) );
check( 'a plain setup has no source notes in the status', false === strpos( status_of( $html ), 'wp-config.php' ) && false === strpos( status_of( $html ), 'code on this site' ) );

// The MCP Adapter.
$html = run_case( array( 'adapter' => false ) );
check( 'adapter missing: one warning notice above the status', 1 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( warnings_of( $html ), 'is not active, so no MCP client can reach the tools' ) );
check( 'adapter missing: the status and the badge say so', false !== strpos( tile( $html, 'MCP Adapter' ), 'Not active' ) && false !== strpos( $html, 'MCP Adapter not active</p>' ) );
check( 'adapter present: that warning is gone', false === strpos( warnings_of( run_case( array() ) ), 'is not active' ) );

// Direct mode, in each way it can come about.
$html = run_case( array( 'settings' => array( 'publish_mode' => 'direct' ) ) );
check( 'Direct saved: a warning notice names it', 1 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( warnings_of( $html ), 'Publishing is in Direct mode.' ) );
check( 'Direct saved: the status shows Direct and no source note', false !== strpos( tile( $html, 'Publishing' ), '<p class="tile-value">Direct</p>' ) && false === strpos( status_of( $html ), 'wp-config.php' ) );
foreach ( array( 'off', 'approval' ) as $mode ) {
	check( "publishing $mode: no Direct warning", false === strpos( warnings_of( run_case( array( 'settings' => array( 'publish_mode' => $mode ) ) ) ), 'Direct mode' ) );
}
$html = run_case( array( 'constants' => array( 'SPOKO_CONTENT_MCP_PUBLISH' => 'direct' ), 'settings' => array( 'publish_mode' => 'off' ) ) );
check( 'Direct fixed in wp-config.php over a saved Off: warned, and the status names the constant', false !== strpos( warnings_of( $html ), 'Direct mode' ) && false !== strpos( tile( $html, 'Publishing' ), '<p class="tile-value">Direct</p>' ) && false !== strpos( status_of( $html ), 'Fixed in wp-config.php (SPOKO_CONTENT_MCP_PUBLISH).' ) );
$html = run_case( array( 'filters' => array( 'spoko_content_mcp_publish_mode' => 'direct' ), 'settings' => array( 'publish_mode' => 'approval' ) ) );
check( 'Direct forced by code over a saved Approval: warned, and the status names the filter', false !== strpos( warnings_of( $html ), 'Direct mode' ) && false !== strpos( status_of( $html ), 'Set by code on this site (the filter spoko_content_mcp_publish_mode), not by the saved setting.' ) );
check( 'the field still shows the saved value (Approval)', 1 === preg_match( '/value="approval" aria-describedby="[^"]*" checked=\'checked\'/', $html ) );
$html = run_case( array( 'constants' => array( 'SPOKO_CONTENT_MCP_PUBLISH' => 'approval' ), 'filters' => array( 'spoko_content_mcp_publish_mode' => 'direct' ) ) );
check( 'code overriding a constant is named as the source', false !== strpos( status_of( $html ), 'which overrides wp-config.php (SPOKO_CONTENT_MCP_PUBLISH)' ) );
$html = run_case( array( 'filters' => array( 'spoko_content_mcp_publish_mode' => 'approval' ) ) );
check( 'a filter that leaves the value alone is mentioned, not blamed; no warning', 0 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( status_of( $html ), 'Code on this site uses the filter spoko_content_mcp_publish_mode, which can change this value.' ) && false === strpos( status_of( $html ), 'Set by code' ) );
check( 'publishing off: the status says there is no publishing tool', false !== strpos( status_of( run_case( array( 'settings' => array( 'publish_mode' => 'off' ) ) ) ), 'There is no publishing tool' ) );

// Edits to published posts: the status shows the value in effect.
$html = run_case( array( 'settings' => array( 'hold_live_edits' => true ) ) );
check( 'held edits on: the status says edits wait for approval', false !== strpos( tile( $html, 'Published posts' ), '<p class="tile-value">Edits held</p>' ) );
$html = run_case( array( 'settings' => array( 'hold_live_edits' => true ), 'constants' => array( 'SPOKO_CONTENT_MCP_HOLD_LIVE_EDITS' => false ) ) );
check( 'held edits switched off in wp-config.php: the status shows Not held and names the constant', false !== strpos( tile( $html, 'Published posts' ), 'Not held' ) && false !== strpos( status_of( $html ), 'Fixed in wp-config.php (SPOKO_CONTENT_MCP_HOLD_LIVE_EDITS).' ) );
$html = run_case( array( 'filters' => array( 'spoko_content_mcp_hold_live_edits' => true ) ) );
check( 'held edits turned on by code: the status shows Held and names the filter', false !== strpos( tile( $html, 'Published posts' ), 'Edits held' ) && false !== strpos( status_of( $html ), 'Set by code on this site (the filter spoko_content_mcp_hold_live_edits), not by the saved setting.' ) );

// Not held: new edits are saved at once, and edits held before still wait (the sentence only when one exists).
$html = run_case( array( 'settings' => array( 'hold_live_edits' => false ) ) );
check( 'not held: the status speaks about new edits, with no leftovers no sentence about them', false !== strpos( status_of( $html ), 'New edits to published posts are saved at once; they do not wait for approval.' ) && false === strpos( status_of( $html ), 'held before' ) );
$html = run_case( array( 'settings' => array( 'hold_live_edits' => false ), 'leftover' => true ) );
check( 'not held, a held edit left from before: the status says it still waits and further edits go into it', false !== strpos( status_of( $html ), 'Edits that were held before still wait for a decision on Posts → Agent requests, and further edits to those posts go into them.' ) );
$html = run_case( array( 'settings' => array( 'hold_live_edits' => false ), 'filters' => array( 'spoko_content_mcp_hold_live_edits' => false ) ) );
check( 'not held, code on the site that can hold some posts: not "saved at once" without a condition', false !== strpos( status_of( $html ), 'saved at once unless code on this site holds them for a post' ) && false === strpos( status_of( $html ), 'they do not wait for approval' ) );
$html = run_case( array( 'settings' => array( 'hold_live_edits' => true ), 'leftover' => true ) );
check( 'held: no sentence about edits held before', false === strpos( status_of( $html ), 'held before' ) );

// Accounts with an application password.
$html = run_case( array( 'users' => array( $admin, $editor ) ) );
check( 'an administrator with an application password: one warning, naming the account and linking to its profile', 1 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( warnings_of( $html ), 'The administrator account <a href="https://cms.example.com/wp-admin/user-edit.php?user_id=1">marta</a> has an application password.' ) );
check( 'the warning links to the Accounts tab', false !== strpos( warnings_of( $html ), 'page=spoko-content-mcp&amp;tab=accounts' ) );
check( 'the other account is not named in the warning', false === strpos( warnings_of( $html ), 'content-agent' ) );
check( 'the status counts accounts, administrators and accounts that can do more than the tools need', false !== strpos( tile( $html, 'Accounts' ), '<p class="tile-value">2 accounts</p>' ) && false !== strpos( tile( $html, 'Accounts' ), 'Administrators: 1.' ) && false !== strpos( tile( $html, 'Accounts' ), 'Can do more than the tools need: 2.' ) );
check( 'the warning cannot be dismissed (no dismiss class)', false === strpos( warnings_of( $html ), 'is-dismissible' ) );
$html = run_case( array( 'users' => array( $admin, $other_admin ) ) );
check( 'two administrators: both named in one warning', 1 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( warnings_of( $html ), 'The administrator accounts <a' ) && false !== strpos( warnings_of( $html ), '>marta</a>, <a' ) && false !== strpos( warnings_of( $html ), '>piotr</a>' ) );
// A random-looking login is named as the account's user name, before the words "application password", never
// after them, so it cannot be read as the password itself.
$random_admin = array( 'login' => 'gtHu6xPW2PGh36eD', 'name' => 'Szymon', 'role' => 'administrator', 'caps' => array( 'manage_options' ) );
$html         = run_case( array( 'users' => array( $random_admin ) ) );
check( 'an administrator with a display name: the warning names the account and labels the login as its user name', false !== strpos( warnings_of( $html ), 'The administrator account <a href="https://cms.example.com/wp-admin/user-edit.php?user_id=1">Szymon</a> (user name: <span class="login">gtHu6xPW2PGh36eD</span>) has an application password.' ) );
check( 'no account name right after "application password:"', false === strpos( $html, 'application password:' ) );
$html = run_case( array( 'tab' => 'accounts', 'users' => array( $random_admin ) ) );
check( 'accounts tab: display name linked, login labelled as the user name', false !== strpos( $html, '<a class="user" href="https://cms.example.com/wp-admin/user-edit.php?user_id=1">Szymon</a> (user name: <span class="login">gtHu6xPW2PGh36eD</span>)' ) );
$html = run_case( array( 'users' => array( $editor, $author ) ) );
check( 'an Editor and an Author with application passwords: no warning (D9)', 0 === substr_count( warnings_of( $html ), 'notice-warning' ) );
check( 'but the status still counts what the Editor can do', false !== strpos( tile( $html, 'Accounts' ), 'Administrators: 0.' ) && false !== strpos( tile( $html, 'Accounts' ), 'Can do more than the tools need: 1.' ) );
$html = run_case( array( 'users' => array( $author ) ) );
check( 'one account: singular', false !== strpos( tile( $html, 'Accounts' ), '<p class="tile-value">1 account</p>' ) );

// Several causes at once: one notice each, and none after the causes are gone.
$html = run_case( array( 'adapter' => false, 'settings' => array( 'publish_mode' => 'direct' ), 'users' => array( $admin ) ) );
check( 'all three causes: three warning notices', 3 === substr_count( warnings_of( $html ), 'notice-warning' ) );

// The risk of Direct and the limit of holding edits are notices next to their fields, not description text.
$html = run_case( array() );
check( 'the risk of Direct is a notice', 1 === preg_match( '/<div id="spoko-content-mcp-publish-direct-risk" class="notice notice-warning warn inline inset">.*?<strong>Direct lets an agent put content live without a person<\/strong>/s', $html ) );
check( 'the limit of holding edits is a notice', 1 === preg_match( '/<div class="notice notice-info info inline inset">.*?<strong>This holds the plugin&#039;s tools only\.<\/strong>/s', $html ) );
check( 'neither is description text any more', 0 === preg_match( '/class="(description|desc)"[^>]*>(Direct mode means|This holds the plugin)/', $html ) );
check( 'the risk of Direct stands inside the Direct option, and the field points to it', strpos( $html, 'id="spoko-content-mcp-publish-direct"' ) < strpos( $html, 'Direct lets an agent' ) && strpos( $html, 'Direct lets an agent' ) < strpos( $html, 'name="spoko_content_mcp_settings[hold_live_edits]"' ) && false !== strpos( $html, 'aria-describedby="spoko-content-mcp-publish-direct-desc spoko-content-mcp-publish-direct-risk"' ) );

// The tabs: four ordinary links, the current one says so, each opens its own part.
check( 'four tab links in order, the first without an argument', 1 === preg_match( '/<nav class="tabs" aria-label="Sections"><a href="[^"]*page=spoko-content-mcp" aria-current="page">Settings<\/a> <a href="[^"]*&amp;tab=tools">Tools.*?<\/a><a href="[^"]*&amp;tab=accounts">Accounts.*?<\/a><a href="[^"]*&amp;tab=connection">Connection<\/a><\/nav>/s', preg_replace( '/>\s+</', '> <', $html ) ) || 1 === preg_match( '/<nav class="tabs"[^>]*><a [^>]*aria-current="page">Settings<\/a><a [^>]*tab=tools[^>]*>Tools.*?<\/a><a [^>]*tab=accounts[^>]*>Accounts.*?<\/a><a [^>]*tab=connection[^>]*>Connection<\/a><\/nav>/s', $html ) );
check( 'the tab counts: tools on of all, accounts', false !== strpos( $html, '<span aria-hidden="true">20/24</span><span class="screen-reader-text">20 of 24 on</span>' ) );
foreach ( array( 'tools' => 'Tools', 'accounts' => 'Accounts', 'connection' => 'Connection' ) as $tab => $name ) {
	$page = run_case( array( 'tab' => $tab ) );
	check( "tab $tab: only that tab says it is current", 1 === substr_count( $page, 'aria-current="page"' ) && 1 === preg_match( '/<a href="[^"]*tab=' . $tab . '" aria-current="page">' . $name . '/', $page ) );
	check( "tab $tab: the settings form is not on it", false === strpos( $page, '[_form]" value="settings"' ) && false === strpos( $page, '[create_drafts]' ) && ( 'connection' === $tab || ( false === strpos( $page, '<form' ) && false === strpos( $page, 'type="submit"' ) ) ) );
	check( "tab $tab: the warnings and the status are still above it", false !== strpos( $page, 'id="spoko-content-mcp-status"' ) );
}
foreach ( array( '', 'nonsense', 'settings' ) as $tab ) {
	$page = run_case( array( 'tab' => $tab ) );
	check( "tab '$tab': opens the first tab", false !== strpos( $page, '<form' ) && 1 === substr_count( $page, 'aria-current="page"' ) && 1 === preg_match( '/aria-current="page">Settings/', $page ) );
}

// The Settings tab: one form with its five fields and Save, nothing but fields between the first field and Save,
// the switches under "Permissions" and "Media". The public media address is on the Connection tab.
$html  = run_case( array() );
$form  = strpos( $html, '<form' );
$close = strpos( $html, '</form>' );
check( 'one form on the screen', 1 === substr_count( $html, '<form' ) && 1 === substr_count( $html, '</form>' ) && false !== $form && $form < $close );
check( 'the form says it is the Settings form', false !== strpos( $html, 'name="spoko_content_mcp_settings[_form]" value="settings"' ) );
$keys = array( 'create_drafts' => 1, 'create_terms' => 1, 'publish_mode' => 3, 'hold_live_edits' => 1, 'media_upload' => 1 );
$all_inside = true;
foreach ( $keys as $key => $times ) {
	$all_inside = $all_inside && $times === substr_count( $html, 'name="spoko_content_mcp_settings[' . $key . ']"' );
	$offset     = 0;
	while ( false !== ( $at = strpos( $html, 'name="spoko_content_mcp_settings[' . $key . ']"', $offset ) ) ) {
		$all_inside = $all_inside && $at > $form && $at < $close;
		$offset     = $at + 1;
	}
}
check( 'each of the five fields is in the form: one box each, the three publishing options for the mode', $all_inside );
check( 'the public media address is not on the Settings tab', false === strpos( $html, '[media_base]' ) && false === strpos( $html, 'Public media address' ) );
$save = strpos( $html, 'type="submit"' );
check( 'Save is in the form, once', 1 === substr_count( $html, 'type="submit"' ) && $save > $form && $save < $close );
$first = strpos( $html, 'name="spoko_content_mcp_settings[create_drafts]"' );
$last  = strpos( $html, 'name="spoko_content_mcp_settings[media_upload]"' );
check( 'upload is the last field and Save follows it', $last > $first && $last < $save && ! preg_match( '/name="spoko_content_mcp_settings\[/', substr( $html, $save ) ) );
$between = substr( $html, $first, $save - $first );
check( 'no tool or account table between the first field and Save', false === strpos( $between, '<table' ) && false === strpos( $between, '<code>find-posts</code>' ) && false === strpos( $between, 'application password' ) );
check( 'Permissions heading before the first field, Media after the publishing fields', strpos( $html, '>Permissions</h2>' ) < $first && strpos( $html, '>Media</h2>' ) > strpos( $html, 'name="spoko_content_mcp_settings[hold_live_edits]"' ) && strpos( $html, '>Media</h2>' ) < $last );
check( 'no tool name on the Settings tab except as what a switch adds', false === strpos( $html, '<code>get-blocks</code>' ) && false !== strpos( $html, '<code>create-draft</code>' ) );
check( 'the publishing options have a group name that is read out', false !== strpos( $html, '<fieldset><legend class="screen-reader-text">Publishing</legend>' ) );
check( 'every field has a label', 5 <= substr_count( $html, '<label' ) && 3 === preg_match_all( '/<label for="spoko-content-mcp-publish-[a-z]+">/', $html ) );

// The Connection tab: the public media address in a form of its own, under "Headless site", after the connection steps.
$html  = run_case( array( 'tab' => 'connection' ) );
$form  = strpos( $html, '<form' );
$close = strpos( $html, '</form>' );
$field = strpos( $html, 'name="spoko_content_mcp_settings[media_base]"' );
$save  = strpos( $html, 'type="submit"' );
check( 'connection tab: one form, the media address and Save inside it', 1 === substr_count( $html, '<form' ) && 1 === substr_count( $html, 'name="spoko_content_mcp_settings[media_base]"' ) && $form < $field && $field < $save && $save < $close );
check( 'connection tab: the form says it is the Connection form and posts no other setting', false !== strpos( $html, 'name="spoko_content_mcp_settings[_form]" value="connection"' ) && 2 === preg_match_all( '/name="spoko_content_mcp_settings\[/', $html ) );
check( 'connection tab: under "Headless site", after the client configuration, with its label', strpos( $html, '>Headless site</h2>' ) > strpos( $html, 'MCP client configuration' ) && strpos( $html, '>Headless site</h2>' ) < $field && false !== strpos( $html, '<label for="spoko-content-mcp-media-base">Public media address</label>' ) );
$html = run_case( array( 'tab' => 'connection', 'constants' => array( 'SPOKO_CONTENT_MCP_MEDIA_BASE' => 'https://const.example.com/img' ) ) );
check( 'connection tab: the constant locks the field and says so', false !== strpos( $html, 'Set in wp-config.php (<code>SPOKO_CONTENT_MCP_MEDIA_BASE</code>)' ) && 1 === preg_match( '/id="spoko-content-mcp-media-base"[^>]*disabled/', $html ) );
$html = run_case( array() );
check( 'one main heading', 1 === substr_count( $html, '<h1' ) );
check( 'the Settings tab does not list the tools', false === strpos( $html, 'class="tool-grid"' ) );

// The Tools tab.
$html = run_case( array( 'tab' => 'tools' ) );
check( 'the Tools heading heads the list', false !== strpos( $html, '<h2 id="spoko-content-mcp-tools">Tools</h2>' ) && 1 === substr_count( $html, '>Tools</h2>' ) );
preg_match_all( '/<h3>([^<]+)<\/h3>\s*<span class="muted">\s*(\d+ of \d+ on)\s*<\/span>/s', $html, $groups, PREG_SET_ORDER );
check( 'six group headings in order, each with "n of m on"', array( 'Posts and pages', 'Blocks', 'Media', 'Categories and tags', 'Links', 'Publishing and approval' ) === array_column( $groups, 1 ) && array( '3 of 3 on', '8 of 8 on', '6 of 8 on', '1 of 1 on', '1 of 1 on', '1 of 3 on' ) === array_column( $groups, 2 ) );
check( 'all 24 tools are listed once, the other plugin\'s tool is not', 24 === preg_match_all( '/<li>\s*<code>[a-z-]+<\/code>/', $html ) && false === strpos( $html, 'posts-get' ) );
check( 'a tool that is off says "Off" in words, with its setting', false !== strpos( preg_replace( '/\s+/', ' ', $html ), '<span class="badge outline">Off</span> <span class="why">Setting: Media → Upload.</span>' ) && false !== strpos( $html, 'Setting: Permissions → Publishing (Direct).' ) && false !== strpos( $html, 'Setting: Permissions → Published posts.' ) );
check( 'access is a word on each tool: 7 read, 11 write, 6 can replace or delete (the status counts only those on)', 7 === substr_count( $html, '>reads</span>' ) && 11 === substr_count( $html, '>writes</span>' ) && 6 === substr_count( $html, '>can replace or delete</span>' ) );
check( 'the status says how many tools are on, by kind of access', false !== strpos( tile( $html, 'Tools' ), '<p class="tile-value">20 of 24 on</p>' ) && false !== strpos( tile( $html, 'Tools' ), '7 read, 9 write, 4 can replace or delete content.' ) );

$html = run_case( array( 'tab' => 'tools', 'settings' => array( 'publish_mode' => 'direct', 'hold_live_edits' => true, 'media_upload' => true ) ) );
check( 'everything on: no tool says Off, the status says 24 of 24', false === strpos( $html, '>Off</span>' ) && false !== strpos( tile( $html, 'Tools' ), '<p class="tile-value">24 of 24 on</p>' ) && false !== strpos( tile( $html, 'Tools' ), '7 read, 11 write, 6 can replace or delete content.' ) );
$html = run_case( array( 'tab' => 'tools', 'constants' => array( 'SPOKO_CONTENT_MCP_PUBLISH' => 'off' ) ) );
$listed = substr( $html, strpos( $html, 'class="tool-grid"' ) );
check( 'publishing fixed to Off in wp-config.php: both publishing tools say Off and name the constant', 2 === substr_count( $listed, 'Fixed in wp-config.php (SPOKO_CONTENT_MCP_PUBLISH).' ) );

// The Accounts tab.
$html = run_case( array( 'tab' => 'accounts', 'settings' => array( 'hold_live_edits' => true ), 'users' => array( $admin, $editor ) ) );
check( 'accounts tab: the administrator row is marked in words, the other is not', 1 === substr_count( $html, 'Named in the warning above' ) && 1 === substr_count( $html, 'class="row-warn"' ) && false !== strpos( $html, '>Administrator</span>' ) );
check( 'accounts tab: what each can also do is listed', false !== strpos( $html, '<li>publish</li>' ) && false !== strpos( $html, '<li>delete other people&#039;s posts</li>' ) && false !== strpos( $html, '<li>change published posts without approval</li>' ) );

// More accounts than the list shows (#88): the administrator past the limit is still warned about and listed.
$html = run_case( array( 'filler' => 101, 'users' => array( $admin ) ) );
check( 'an administrator after 101 other accounts: the warning names it', 1 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( warnings_of( $html ), 'The administrator account <a href="https://cms.example.com/wp-admin/user-edit.php?user_id=102">marta</a> has an application password.' ) );
check( 'the status says the totals are a lower bound and counts the administrator exactly', false !== strpos( tile( $html, 'Accounts' ), '<p class="tile-value">101 or more accounts</p>' ) && false !== strpos( tile( $html, 'Accounts' ), 'Administrators: 1.' ) && false !== strpos( tile( $html, 'Accounts' ), 'Can do more than the tools need: at least 101.' ) );
check( 'the Accounts tab count says there are more', false !== strpos( $html, '<span class="count">101+</span>' ) );
$html = run_case( array( 'tab' => 'accounts', 'filler' => 101, 'users' => array( $admin ) ) );
check( 'accounts tab: the first 100 accounts and the administrator are listed, and the page says the list is cut', 101 === substr_count( $html, '<a class="user"' ) && 1 === substr_count( $html, 'class="row-warn"' ) && false !== strpos( $html, '>marta</a>' ) && false === strpos( $html, '>filler-100</a>' ) && false !== strpos( $html, 'The list shows the first 100 accounts with an application password and every administrator account. This site may have more.' ) );
$html = run_case( array( 'tab' => 'accounts', 'filler' => 100, 'users' => array( $admin, $other_admin ) ) );
check( 'two administrators past the limit: both listed once, both in the warning', 102 === substr_count( $html, '<a class="user"' ) && 2 === substr_count( $html, 'class="row-warn"' ) && false !== strpos( warnings_of( $html ), '>marta</a>, <a' ) && false !== strpos( warnings_of( $html ), '>piotr</a>' ) );
$html = run_case( array( 'tab' => 'accounts', 'filler' => 99, 'users' => array( $admin ) ) );
check( 'exactly 100 accounts: exact totals, no "or more", no note about a cut list', false !== strpos( tile( $html, 'Accounts' ), '<p class="tile-value">100 accounts</p>' ) && false !== strpos( tile( $html, 'Accounts' ), 'Can do more than the tools need: 100.' ) && false !== strpos( $html, '<span class="count">100</span>' ) && false === strpos( $html, 'This site may have more.' ) && 100 === substr_count( $html, '<a class="user"' ) );
$revoked = array( 'login' => 'old-agent', 'role' => 'author', 'caps' => array( 'publish_posts' ), 'revoked' => true );
$html    = run_case( array( 'tab' => 'accounts', 'filler' => 99, 'users' => array( $revoked, $author, $admin ) ) );
check( 'an empty password row among the first 101 matches does not hide that the query was cut: the administrator after them is warned about and listed', false !== strpos( warnings_of( $html ), '>marta</a>' ) && 1 === substr_count( $html, 'class="row-warn"' ) && false === strpos( $html, '>old-agent</a>' ) && false !== strpos( tile( $html, 'Accounts' ), 'or more accounts' ) && false !== strpos( $html, 'This site may have more.' ) );
// On a network: a super administrator can manage the site without a role on it.
$network_admin = array( 'login' => 'root', 'role' => 'none', 'caps' => array(), 'member' => false );
$site_editor   = array( 'login' => 'ewa', 'role' => 'editor', 'caps' => array( 'publish_posts' ) );
$html          = run_case( array( 'tab' => 'accounts', 'users' => array( $author, $network_admin ), 'super_admins' => array( 'root', 'ewa' ) ) );
check( 'network, few accounts: a super administrator without a role on the site is warned about and listed', false !== strpos( warnings_of( $html ), '>root</a>' ) && 1 === substr_count( $html, 'class="row-warn"' ) && false !== strpos( tile( $html, 'Accounts' ), '<p class="tile-value">2 accounts</p>' ) && false !== strpos( tile( $html, 'Accounts' ), 'Administrators: 1.' ) );
$html = run_case( array( 'tab' => 'accounts', 'filler' => 101, 'users' => array( $site_editor, $network_admin ), 'super_admins' => array( 'root', 'ewa' ) ) );
check( 'network, more than 100 accounts: super administrators after the limit, with a smaller role on the site or with none, are both warned about and listed', false !== strpos( warnings_of( $html ), '>ewa</a>' ) && false !== strpos( warnings_of( $html ), '>root</a>' ) && 2 === substr_count( $html, 'class="row-warn"' ) && false !== strpos( tile( $html, 'Accounts' ), 'Administrators: 2.' ) );
$html = run_case( array( 'users' => array( $author, array( 'login' => 'root', 'role' => 'none', 'caps' => array(), 'member' => false, 'revoked' => true ) ), 'super_admins' => array( 'root' ) ) );
check( 'network: a super administrator whose application password was revoked is not warned about', 0 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( tile( $html, 'Accounts' ), '<p class="tile-value">1 account</p>' ) );
$html = run_case( array( 'filler' => 101 ) );
check( 'more than 100 accounts and no administrator: no warning', 0 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( tile( $html, 'Accounts' ), 'Administrators: 0.' ) );

$html = run_case( array( 'tab' => 'accounts' ) );
check( 'accounts tab, no account: an empty state that points to Connection', false !== strpos( $html, '<h3>No accounts yet</h3>' ) && false !== strpos( $html, 'tab=connection' ) && false === strpos( $html, '<table' ) );

// The Connection tab: the endpoint, the steps, Copy.
$html = run_case( array( 'tab' => 'connection' ) );
check( 'connection tab: the endpoint is shown', false !== strpos( $html, '<code class="endpoint" aria-labelledby="spoko-content-mcp-endpoint-label">https://cms.example.com/wp-json/spoko/content</code>' ) );
check( 'connection tab: three steps', 3 === substr_count( substr( $html, strpos( $html, '<ol class="steps">' ) ), '<li>' ) );
preg_match( '/data-clipboard-text="([^"]*)"/', $html, $copied );
preg_match( '/<pre[^>]*><code[^>]*>(.*?)<\/code><\/pre>/s', $html, $shown );
$copied = html_entity_decode( $copied[1] ?? '', ENT_QUOTES );
$shown  = html_entity_decode( $shown[1] ?? '', ENT_QUOTES );
check( 'the Copy button carries exactly the configuration shown', '' !== $copied && $copied === $shown && 'https://cms.example.com/wp-json/spoko/content' === ( json_decode( $copied, true )['mcpServers']['spoko-content']['env']['WP_API_URL'] ?? '' ) );
check( 'the Copy button is hidden until the script has run (no dead button without JavaScript)', 1 === preg_match( '/<button type="button" class="button spoko-content-mcp-copy" style="display:none" /', $html ) && 1 === substr_count( $html, 'spoko-content-mcp-copy"' ) );
check( 'the result is written as text into a live region', false !== strpos( $html, '<span class="copied" id="spoko-content-mcp-copy-status" role="status"></span>' ) && false !== strpos( $html, 'data-status="spoko-content-mcp-copy-status"' ) );
check( 'the success text says Copied', false !== strpos( $html, 'data-copied="Copied."' ) );
check( 'the failure text says copying failed and does not begin with Copied', 1 === preg_match( '/data-failed="Copying failed\./', $html ) );
check( 'the configuration is still in the page to select by hand', '' !== $shown );

// The plugin's style rules: loaded on this screen with the clipboard script, no <style> in the page, and every rule
// starts with the plugin's wrapper, so no other admin page can change.
$loaded = json_decode( run_case( array( 'action' => 'enqueue' ) ), true );
check( 'the style rules and the clipboard script are loaded once, for the settings screen only', array( array( 'register_style', 'spoko-content-mcp-admin', false ), array( 'enqueue_style', 'spoko-content-mcp-admin' ), array( 'inline_style', 'spoko-content-mcp-admin', true ), array( 'enqueue', 'clipboard' ), array( 'inline', 'clipboard', true ) ) === $loaded );
check( 'no style element is printed in the page', false === strpos( run_case( array() ), '<style' ) );
$css = run_case( array( 'action' => 'css' ) );
$css = preg_replace( '!/\*.*?\*/!s', '', $css );
$bare = array();
preg_match_all( '/(?:^|\})\s*([^{}@]+)\{/', $css, $selectors );
foreach ( $selectors[1] as $list ) {
	foreach ( explode( ',', $list ) as $selector ) {
		if ( 0 !== strpos( trim( $selector ), '.wrap.spoko-mcp' ) ) {
			$bare[] = trim( $selector );
		}
	}
}
check( 'every rule starts with the plugin\'s wrapper (' . implode( ' | ', array_slice( $bare, 0, 3 ) ) . ')', array() === $bare && count( $selectors[1] ) > 100 );
check( 'the rules fit the page: no import, no external address', false === strpos( $css, '@import' ) && false === strpos( $css, 'http' ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
