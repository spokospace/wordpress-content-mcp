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
	foreach ( $case['users'] as $i => $user ) {
		$GLOBALS['users'][] = (object) array(
			'ID'         => $i + 1,
			'user_login' => $user['login'],
			'roles'      => array( $user['role'] ),
			'allcaps'    => $user['caps'],
		);
	}
	if ( $case['adapter'] ) {
		class Fake_Adapter {}
		class_alias( 'Fake_Adapter', 'WP\MCP\Core\McpAdapter' );
		define( 'WP_MCP_VERSION', '0.7.2' );
	}
	class WP_Application_Passwords {
		const USERMETA_KEY_APPLICATION_PASSWORDS = '_application_passwords';
		public static function get_user_application_passwords( $id ) { return array( array( 'name' => 'agent' ) ); }
	}
	function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ] : $value; }
	function has_filter( $tag ) { return isset( $GLOBALS['filters'][ $tag ] ); }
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
	function rest_url( $path = '' ) { return 'https://cms.example.com/wp-json/' . $path; }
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
	function user_can( $user, $cap ) { return in_array( $cap, $user->allcaps, true ); }
	function get_users( $args ) { return $GLOBALS['users']; }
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
		'adapter'   => true,
		'leftover'  => false,
		'action'    => 'render',
	);
	$cmd  = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ );
	// putenv() instead of a `VAR=value` prefix: cmd.exe on Windows does not understand the prefix.
	putenv( 'SPOKO_TEST_CASE=' . json_encode( $case ) );
	$out = (string) shell_exec( $cmd . ' 2>&1' );
	putenv( 'SPOKO_TEST_CASE' );
	return $out;
}

// The part of the screen above the "Status" heading, where the warnings stand.
function warnings_of( string $html ): string {
	$end = strpos( $html, '<h2>Status</h2>' );
	return false === $end ? '' : substr( $html, 0, $end );
}

// The status table.
function status_of( string $html ): string {
	$start = strpos( $html, '<h2>Status</h2>' );
	$end   = strpos( $html, '<h2>Permissions</h2>' );
	return false === $start || false === $end ? '' : substr( $html, $start, $end - $start );
}

$admin       = array( 'login' => 'marta', 'role' => 'administrator', 'caps' => array( 'manage_options', 'publish_posts', 'edit_published_posts' ) );
$other_admin = array( 'login' => 'piotr', 'role' => 'administrator', 'caps' => array( 'manage_options' ) );
$editor      = array( 'login' => 'content-agent', 'role' => 'editor', 'caps' => array( 'publish_posts', 'delete_others_posts' ) );
$author      = array( 'login' => 'draft-agent', 'role' => 'author', 'caps' => array( 'edit_posts' ) );

// Nothing to warn about: the adapter is there, publishing needs approval, no account has an application password.
$html = run_case( array() );
check( 'the screen renders', false !== strpos( $html, '<h1>Spoko Content Editor for MCP</h1>' ) );
check( 'with nothing wrong there is no warning notice', 0 === substr_count( warnings_of( $html ), 'notice-warning' ) );
check( 'the warnings and the status stand above the first setting', strpos( $html, '<h2>Status</h2>' ) < strpos( $html, 'name="spoko_content_mcp_settings[create_drafts]"' ) );
check( 'the status names the adapter, its version and this site\'s endpoint', false !== strpos( status_of( $html ), 'Active</strong> 0.7.2' ) && false !== strpos( status_of( $html ), 'https://cms.example.com/wp-json/spoko/content' ) );
check( 'the status says what publishing does in approval mode', false !== strpos( status_of( $html ), '<strong>Approval</strong>' ) );
check( 'the status says edits to published posts are not held', false !== strpos( status_of( $html ), 'Edits are not held' ) );
check( 'with no application password the status points to Connection', false !== strpos( status_of( $html ), 'None yet' ) && false !== strpos( status_of( $html ), 'href="#spoko-content-mcp-connect" style="text-decoration:underline"' ) );
check( 'a plain setup has no source notes in the status', false === strpos( status_of( $html ), 'wp-config.php' ) && false === strpos( status_of( $html ), 'code on this site' ) );

// The MCP Adapter.
$html = run_case( array( 'adapter' => false ) );
check( 'adapter missing: one warning notice above the status', 1 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( warnings_of( $html ), 'is not active, so no MCP client can reach the tools' ) );
check( 'adapter missing: the status says so', false !== strpos( status_of( $html ), 'Not active' ) );
check( 'adapter present: that warning is gone', false === strpos( warnings_of( run_case( array() ) ), 'is not active' ) );

// Direct mode, in each way it can come about.
$html = run_case( array( 'settings' => array( 'publish_mode' => 'direct' ) ) );
check( 'Direct saved: a warning notice names it', 1 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( warnings_of( $html ), 'Publishing is in Direct mode.' ) );
check( 'Direct saved: the status shows Direct and no source note', false !== strpos( status_of( $html ), '<strong>Direct</strong>' ) && false === strpos( status_of( $html ), 'wp-config.php' ) );
foreach ( array( 'off', 'approval' ) as $mode ) {
	check( "publishing $mode: no Direct warning", false === strpos( warnings_of( run_case( array( 'settings' => array( 'publish_mode' => $mode ) ) ) ), 'Direct mode' ) );
}
$html = run_case( array( 'constants' => array( 'SPOKO_CONTENT_MCP_PUBLISH' => 'direct' ), 'settings' => array( 'publish_mode' => 'off' ) ) );
check( 'Direct fixed in wp-config.php over a saved Off: warned, and the status names the constant', false !== strpos( warnings_of( $html ), 'Direct mode' ) && false !== strpos( status_of( $html ), '<strong>Direct</strong>' ) && false !== strpos( status_of( $html ), 'Fixed in wp-config.php (SPOKO_CONTENT_MCP_PUBLISH).' ) );
$html = run_case( array( 'filters' => array( 'spoko_content_mcp_publish_mode' => 'direct' ), 'settings' => array( 'publish_mode' => 'approval' ) ) );
check( 'Direct forced by code over a saved Approval: warned, and the status names the filter', false !== strpos( warnings_of( $html ), 'Direct mode' ) && false !== strpos( status_of( $html ), 'Set by code on this site (the filter spoko_content_mcp_publish_mode), not by the saved setting.' ) );
check( 'the field still shows the saved value (Approval)', 1 === preg_match( '/value="approval" checked=\'checked\'/', $html ) );
$html = run_case( array( 'constants' => array( 'SPOKO_CONTENT_MCP_PUBLISH' => 'approval' ), 'filters' => array( 'spoko_content_mcp_publish_mode' => 'direct' ) ) );
check( 'code overriding a constant is named as the source', false !== strpos( status_of( $html ), 'which overrides wp-config.php (SPOKO_CONTENT_MCP_PUBLISH)' ) );
$html = run_case( array( 'filters' => array( 'spoko_content_mcp_publish_mode' => 'approval' ) ) );
check( 'a filter that leaves the value alone is mentioned, not blamed; no warning', 0 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( status_of( $html ), 'Code on this site uses the filter spoko_content_mcp_publish_mode, which can change this value.' ) && false === strpos( status_of( $html ), 'Set by code' ) );
check( 'publishing off: the status says there is no publishing tool', false !== strpos( status_of( run_case( array( 'settings' => array( 'publish_mode' => 'off' ) ) ) ), 'There is no publishing tool' ) );

// Edits to published posts: the status shows the value in effect.
$html = run_case( array( 'settings' => array( 'hold_live_edits' => true ) ) );
check( 'held edits on: the status says edits wait for approval', false !== strpos( status_of( $html ), 'Edits are held' ) );
$html = run_case( array( 'settings' => array( 'hold_live_edits' => true ), 'constants' => array( 'SPOKO_CONTENT_MCP_HOLD_LIVE_EDITS' => false ) ) );
check( 'held edits switched off in wp-config.php: the status shows Not held and names the constant', false !== strpos( status_of( $html ), 'Edits are not held' ) && false !== strpos( status_of( $html ), 'Fixed in wp-config.php (SPOKO_CONTENT_MCP_HOLD_LIVE_EDITS).' ) );
$html = run_case( array( 'filters' => array( 'spoko_content_mcp_hold_live_edits' => true ) ) );
check( 'held edits turned on by code: the status shows Held and names the filter', false !== strpos( status_of( $html ), 'Edits are held' ) && false !== strpos( status_of( $html ), 'Set by code on this site (the filter spoko_content_mcp_hold_live_edits), not by the saved setting.' ) );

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
check( 'an administrator with an application password: one warning, naming the account and linking to its profile', 1 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( warnings_of( $html ), 'An administrator account has an application password: <a href="https://cms.example.com/wp-admin/user-edit.php?user_id=1" style="text-decoration:underline">marta</a>.' ) );
check( 'the other account is not named in the warning', false === strpos( warnings_of( $html ), 'content-agent' ) );
check( 'the status counts accounts, administrators and accounts that can do more than the tools need', false !== strpos( status_of( $html ), '2 accounts have an application password.' ) && false !== strpos( status_of( $html ), 'Administrators: 1. Can do more than the tools need: 2.' ) );
check( 'the warning cannot be dismissed (no dismiss class)', false === strpos( warnings_of( $html ), 'is-dismissible' ) );
$html = run_case( array( 'users' => array( $admin, $other_admin ) ) );
check( 'two administrators: both named in one warning', 1 === substr_count( warnings_of( $html ), 'notice-warning' ) && false !== strpos( warnings_of( $html ), 'Administrator accounts have an application password:' ) && false !== strpos( warnings_of( $html ), '>marta</a>, <a' ) && false !== strpos( warnings_of( $html ), '>piotr</a>' ) );
$html = run_case( array( 'users' => array( $editor, $author ) ) );
check( 'an Editor and an Author with application passwords: no warning (D9)', 0 === substr_count( warnings_of( $html ), 'notice-warning' ) );
check( 'but the status still counts what the Editor can do', false !== strpos( status_of( $html ), 'Administrators: 0. Can do more than the tools need: 1.' ) );
$html = run_case( array( 'users' => array( $author ) ) );
check( 'one account: singular', false !== strpos( status_of( $html ), '1 account has an application password.' ) );

// Several causes at once: one notice each, and none after the causes are gone.
$html = run_case( array( 'adapter' => false, 'settings' => array( 'publish_mode' => 'direct' ), 'users' => array( $admin ) ) );
check( 'all three causes: three warning notices', 3 === substr_count( warnings_of( $html ), 'notice-warning' ) );

// The risk of Direct and the limit of holding edits are notices next to their fields, not description text.
$html = run_case( array() );
check( 'the risk of Direct is a notice', false !== strpos( $html, '<div class="notice notice-warning inline"><p>Direct mode means an agent can put content live without a person' ) );
check( 'the limit of holding edits is a notice', false !== strpos( $html, '<div class="notice notice-info inline"><p>This holds the plugin&#039;s tools.' ) );
check( 'neither is description text any more', 0 === preg_match( '/class="description">(Direct mode means|This holds the plugin)/', $html ) );
check( 'the risk of Direct stands inside the Publishing row, after its options', strpos( $html, 'value="direct"' ) < strpos( $html, 'Direct mode means' ) && strpos( $html, 'Direct mode means' ) < strpos( $html, 'Published posts</th>', strpos( $html, 'value="direct"' ) ) );

// The arrangement: one form with all six fields and Save, nothing but fields between the first field and Save, the
// tool list after Save under "Tools", the switches under "Permissions".
$html  = run_case( array() );
$form  = strpos( $html, '<form' );
$close = strpos( $html, '</form>' );
check( 'one form on the screen', 1 === substr_count( $html, '<form' ) && 1 === substr_count( $html, '</form>' ) && false !== $form && $form < $close );
$keys = array( 'create_drafts' => 1, 'create_terms' => 1, 'publish_mode' => 3, 'hold_live_edits' => 1, 'media_upload' => 1, 'media_base' => 1 );
$all_inside = true;
foreach ( $keys as $key => $times ) {
	$all_inside = $all_inside && $times === substr_count( $html, 'name="spoko_content_mcp_settings[' . $key . ']"' );
	$offset     = 0;
	while ( false !== ( $at = strpos( $html, 'name="spoko_content_mcp_settings[' . $key . ']"', $offset ) ) ) {
		$all_inside = $all_inside && $at > $form && $at < $close;
		$offset     = $at + 1;
	}
}
check( 'each of the six fields is in the form: one box or field each, the three publishing options for the mode', $all_inside );
$save = strpos( $html, 'type="submit"' );
check( 'Save is in the form, once', 1 === substr_count( $html, 'type="submit"' ) && $save > $form && $save < $close );
$first = strpos( $html, 'name="spoko_content_mcp_settings[create_drafts]"' );
$last  = strpos( $html, 'name="spoko_content_mcp_settings[media_base]"' );
check( 'the media address is the last field and Save follows it', $last > $first && $last < $save && ! preg_match( '/name="spoko_content_mcp_settings\[/', substr( $html, $save ) ) );
$between = substr( $html, $first, $save - $first );
check( 'no tool or account table between the first field and Save', false === strpos( $between, 'widefat' ) && false === strpos( $between, '<code>find-posts</code>' ) && false === strpos( $between, 'application password' ) );
check( 'Permissions heading before the first field, Media after the publishing fields', strpos( $html, '<h2>Permissions</h2>' ) < $first && strpos( $html, '<h2>Media</h2>' ) > strpos( $html, 'name="spoko_content_mcp_settings[hold_live_edits]"' ) && strpos( $html, '<h2>Media</h2>' ) < $last );
$tools = strpos( $html, '<h2 id="spoko-content-mcp-tools">Tools</h2>' );
check( 'the Tools list follows Save, then the accounts, then Connection', false !== $tools && $tools > $close && $tools < strpos( $html, '<h2 id="spoko-content-mcp-accounts">' ) && strpos( $html, '<h2 id="spoko-content-mcp-accounts">' ) < strpos( $html, '<h2 id="spoko-content-mcp-connect">' ) );
check( 'no tool name stands before Save', false === strpos( substr( $html, 0, $save ), '<code>get-blocks</code>' ) );
check( 'the publishing options have a group name that is read out', false !== strpos( $html, '<fieldset><legend class="screen-reader-text">Publishing</legend>' ) );
check( 'the old heading "Tools" does not head the switches', 1 === substr_count( $html, '>Tools</h2>' ) );
preg_match_all( '/<h3>\s*([^<]+?)\s*<span class="description">\s*(\d+ of \d+ on)\s*<\/span>/s', $html, $groups, PREG_SET_ORDER );
check( 'six group headings in order, each with "n of m on"', array( 'Posts and pages', 'Blocks', 'Media', 'Categories and tags', 'Links', 'Publishing and approval' ) === array_column( $groups, 1 ) && array( '3 of 3 on', '8 of 8 on', '6 of 8 on', '1 of 1 on', '1 of 1 on', '1 of 3 on' ) === array_column( $groups, 2 ) );
check( 'all 24 tools are listed once, the other plugin\'s tool is not', 24 === preg_match_all( '/<td[^>]*><code>[a-z-]+<\/code><\/td>/', $html ) && false === strpos( $html, 'posts-get' ) );
check( 'a tool that is off says "Off" in words, with its setting', false !== strpos( $html, '<strong>Off</strong>. Setting: Media → Upload.' ) && false !== strpos( $html, '<strong>Off</strong>. Setting: Permissions → Publishing (Direct).' ) && false !== strpos( $html, '<strong>Off</strong>. Setting: Permissions → Published posts.' ) );
check( 'the status says how many tools are on, by kind of access', false !== strpos( status_of( $html ), '<strong>20 of 24 tools on</strong>. 7 read, 9 write, 4 can replace or delete content.' ) );

$html = run_case( array( 'settings' => array( 'publish_mode' => 'direct', 'hold_live_edits' => true, 'media_upload' => true ) ) );
check( 'everything on: no tool says Off, the status says 24 of 24', false === strpos( $html, '<strong>Off</strong>' ) && false !== strpos( status_of( $html ), '<strong>24 of 24 tools on</strong>. 7 read, 11 write, 6 can replace or delete content.' ) );
$html = run_case( array( 'constants' => array( 'SPOKO_CONTENT_MCP_PUBLISH' => 'off' ) ) );
$listed = substr( $html, strpos( $html, '<h2 id="spoko-content-mcp-tools">' ) );
check( 'publishing fixed to Off in wp-config.php: both publishing tools say Off and name the constant', 2 === substr_count( $listed, 'Fixed in wp-config.php (SPOKO_CONTENT_MCP_PUBLISH).' ) );

// Copy.
preg_match( '/data-clipboard-text="([^"]*)"/', $html, $copied );
preg_match( '/<pre[^>]*><code[^>]*>(.*?)<\/code><\/pre>/s', $html, $shown );
$copied = html_entity_decode( $copied[1] ?? '', ENT_QUOTES );
$shown  = html_entity_decode( $shown[1] ?? '', ENT_QUOTES );
check( 'the Copy button carries exactly the configuration shown', '' !== $copied && $copied === $shown && 'https://cms.example.com/wp-json/spoko/content' === ( json_decode( $copied, true )['mcpServers']['spoko-content']['env']['WP_API_URL'] ?? '' ) );
check( 'the Copy button is hidden until the script has run (no dead button without JavaScript)', 1 === preg_match( '/<button type="button" class="button spoko-content-mcp-copy" style="display:none" /', $html ) );
check( 'the result is written as text into a live region', false !== strpos( $html, '<span id="spoko-content-mcp-copy-status" role="status"></span>' ) && false !== strpos( $html, 'data-status="spoko-content-mcp-copy-status"' ) );
check( 'the success text says Copied', false !== strpos( $html, 'data-copied="Copied."' ) );
check( 'the failure text says copying failed and does not begin with Copied', 1 === preg_match( '/data-failed="Copying failed\./', $html ) );
check( 'the configuration is still in the page to select by hand', '' !== $shown );

// The clipboard script is loaded on this screen only.
$loaded = json_decode( run_case( array( 'action' => 'enqueue' ) ), true );
check( 'the clipboard script and its wiring are loaded once, for the settings screen', array( array( 'enqueue', 'clipboard' ), array( 'inline', 'clipboard', true ) ) === $loaded );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
