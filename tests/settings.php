<?php
/**
 * Tests for the settings: the order constant > saved option > default, the filters still running last, the
 * sanitizer of the settings screen, the client configuration and the extra capabilities shown per account.
 * Runs separate PHP processes for the constants, since a constant cannot be undefined.
 *
 * Run: php tests/settings.php
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['filters'] = array();
$GLOBALS['options'] = array();
$GLOBALS['errors']  = array();
function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ]( $value, ...$args ) : $value; }
function add_action() {}
function has_filter( $tag ) { return isset( $GLOBALS['filters'][ $tag ] ); }
function add_filter() {}
function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
function is_admin() { return true; }
function add_settings_error( $setting, $code, $message, $type = 'error' ) { $GLOBALS['errors'][] = $code; }
function get_settings_errors( $setting = '' ) {
	return array_map( function ( $code ) { return array( 'code' => $code ); }, $GLOBALS['errors'] );
}
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function esc_url_raw( $url, $protocols = null ) {
	$scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );
	return in_array( $scheme, (array) $protocols, true ) ? $url : '';
}
function user_can( $user, $cap ) { return in_array( $cap, $user->allcaps, true ); }
function __( $s ) { return $s; }

$constant = getenv( 'SPOKO_TEST_CONSTANT' );
if ( 'drafts_off' === $constant ) {
	define( 'SPOKO_CONTENT_MCP_CREATE_DRAFTS', false );
} elseif ( 'media' === $constant ) {
	define( 'SPOKO_CONTENT_MCP_MEDIA_BASE', 'https://const.example.com/img' );
} elseif ( 'publish' === $constant ) {
	define( 'SPOKO_CONTENT_MCP_PUBLISH', 'off' );
} elseif ( 'terms_off' === $constant ) {
	define( 'SPOKO_CONTENT_MCP_CREATE_TERMS', false );
}

// The tool list reads the registered post types and taxonomies.
require __DIR__ . '/post-types-stub.php';
function taxonomy_exists( $taxonomy ) { return in_array( $taxonomy, array( 'category', 'post_tag' ), true ); }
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

$opt = Spoko_Content_MCP::SETTINGS_OPTION;

// The screen's tool list, flattened: name => group key, access, on, reason.
function tool_map(): array {
	$map = array();
	foreach ( Spoko_Content_MCP_Settings::tool_groups() as $group ) {
		foreach ( $group['tools'] as $tool ) {
			$map[ $tool['name'] ] = $tool + array( 'group' => $group['key'] );
		}
	}
	return $map;
}
function off_tools(): array {
	return array_keys( array_filter( tool_map(), function ( $tool ) { return ! $tool['on']; } ) );
}

if ( 'drafts_off' === $constant ) {
	$GLOBALS['options'][ $opt ] = array( 'create_drafts' => true );
	check( 'the constant beats a saved option', false === Spoko_Content_MCP::setting( 'create_drafts' ) );
	$out = Spoko_Content_MCP_Settings::sanitize( array( 'media_base' => '' ) );
	check( 'a locked field keeps what was saved, though the disabled checkbox is not posted', true === $out['create_drafts'] );
	register_all_abilities();
	check( 'the tool list says create-draft is off and that wp-config.php decides', in_array( 'create-draft', off_tools(), true ) && false !== strpos( tool_map()['create-draft']['reason'], 'Fixed in wp-config.php (SPOKO_CONTENT_MCP_CREATE_DRAFTS).' ) && false !== strpos( tool_map()['create-draft']['reason'], 'Permissions → Drafts' ) );
	echo "\n$pass passed, $fail failed\n";
	exit( $fail ? 1 : 0 );
}
if ( 'terms_off' === $constant ) {
	$GLOBALS['options'][ $opt ] = array( 'create_terms' => true );
	check( 'the create-term constant beats a saved option', false === Spoko_Content_MCP::setting( 'create_terms' ) );
	$out = Spoko_Content_MCP_Settings::sanitize( array( 'media_base' => '' ) );
	check( 'a locked create-term keeps what was saved', true === $out['create_terms'] );
	register_all_abilities();
	check( 'the tool list says create-term is off and that wp-config.php decides', array( 'create-term' ) === array_values( array_intersect( off_tools(), array( 'create-term' ) ) ) && false !== strpos( tool_map()['create-term']['reason'], 'Fixed in wp-config.php (SPOKO_CONTENT_MCP_CREATE_TERMS).' ) );
	echo "\n$pass passed, $fail failed\n";
	exit( $fail ? 1 : 0 );
}
if ( 'publish' === $constant ) {
	$GLOBALS['options'][ $opt ] = array( 'publish_mode' => 'direct' );
	check( 'the publish constant beats a saved option', 'off' === Spoko_Content_MCP_Publishing::mode() );
	$out = Spoko_Content_MCP_Settings::sanitize( array( 'publish_mode' => 'approval' ) );
	check( 'a locked publish mode keeps what was saved', 'direct' === $out['publish_mode'] );
	register_all_abilities();
	check( 'the tool list says both publishing tools are off and that wp-config.php decides', array( 'request-publish', 'publish-post' ) === array_values( array_intersect( off_tools(), array( 'request-publish', 'publish-post' ) ) ) && false !== strpos( tool_map()['publish-post']['reason'], 'Fixed in wp-config.php (SPOKO_CONTENT_MCP_PUBLISH).' ) && false !== strpos( tool_map()['request-publish']['reason'], 'Fixed in wp-config.php (SPOKO_CONTENT_MCP_PUBLISH).' ) );
	echo "
$pass passed, $fail failed
";
	exit( $fail ? 1 : 0 );
}
if ( 'media' === $constant ) {
	$GLOBALS['options'][ $opt ] = array( 'media_base' => 'https://saved.example.com' );
	check( 'the media constant beats a saved option', 'https://const.example.com/img' === Spoko_Content_MCP::setting( 'media_base' ) );
	echo "\n$pass passed, $fail failed\n";
	exit( $fail ? 1 : 0 );
}

// Defaults and saved options.
check( 'create-draft is on by default', true === Spoko_Content_MCP::setting( 'create_drafts' ) );
check( 'no media base by default', '' === Spoko_Content_MCP::setting( 'media_base' ) );
$GLOBALS['options'][ $opt ] = array(
	'create_drafts' => false,
	'media_base'    => 'https://example.com/images',
);
check( 'a saved option replaces the default', false === Spoko_Content_MCP::setting( 'create_drafts' ) );
check( 'a saved media base is used', 'https://example.com/images' === Spoko_Content_MCP::setting( 'media_base' ) );
$GLOBALS['options'][ $opt ] = 'garbage';
check( 'a corrupted option falls back to the defaults', true === Spoko_Content_MCP::setting( 'create_drafts' ) );

// The filters keep the last word (create_drafts_enabled and public_media_base are private).
$enabled = new ReflectionMethod( 'Spoko_Content_MCP', 'create_drafts_enabled' );
$base    = new ReflectionMethod( 'Spoko_Content_MCP', 'public_media_base' );
$GLOBALS['options'][ $opt ] = array( 'create_drafts' => false, 'media_base' => 'https://example.com/images/' );
check( 'create-draft follows the saved option', false === $enabled->invoke( null ) );
check( 'the media base loses its trailing slash', 'https://example.com/images' === $base->invoke( null ) );
$GLOBALS['filters']['spoko_content_mcp_create_drafts'] = function () { return true; };
$GLOBALS['filters']['spoko_content_mcp_media_base']    = function ( $v ) { return $v . 'x'; };
check( 'the filter overrides the saved option', true === $enabled->invoke( null ) );
check( 'the media filter gets the saved value', 'https://example.com/images/x' === $base->invoke( null ) );
$GLOBALS['filters'] = array();

// Sanitizer.
$GLOBALS['options'][ $opt ] = array( 'media_base' => 'https://old.example.com' );
$out = Spoko_Content_MCP_Settings::sanitize(
	array(
		'create_drafts' => '1',
		'media_base'    => ' https://example.com/images/ ',
		'evil'          => '<script>',
	)
);
check( 'only known keys are stored', array( 'create_drafts', 'create_terms', 'media_base', 'publish_mode', 'hold_live_edits', 'media_upload' ) === array_keys( $out ) );
check( 'the checkbox becomes true', true === $out['create_drafts'] );
check( 'the media base is trimmed, without a trailing slash', 'https://example.com/images' === $out['media_base'] );
$out = Spoko_Content_MCP_Settings::sanitize( array() );
check( 'an unticked checkbox turns create-draft off', false === $out['create_drafts'] );
check( 'turning create-draft off asks to restart the client', in_array( 'restart_client', $GLOBALS['errors'], true ) );
$GLOBALS['errors']          = array();
$GLOBALS['options'][ $opt ] = array( 'create_drafts' => true, 'create_terms' => true );
Spoko_Content_MCP_Settings::sanitize( array( 'create_drafts' => '1', 'create_terms' => '1' ) );
check( 'saving without a change asks for no restart', array() === $GLOBALS['errors'] );
// create_drafts and create_terms saved as off, so the media cases below (no checkbox posted) change nothing else.
$GLOBALS['options'][ $opt ] = array( 'create_drafts' => false, 'create_terms' => false, 'media_base' => 'https://old.example.com' );
check( 'an empty media base clears it', '' === $out['media_base'] );
$GLOBALS['errors'] = array();
$out = Spoko_Content_MCP_Settings::sanitize( array( 'media_base' => 'javascript:alert(1)' ) );
check( 'a non-http media base is refused and the old one kept', 'https://old.example.com' === $out['media_base'] && array( 'bad_media_base' ) === $GLOBALS['errors'] );
$GLOBALS['errors'] = array();
$out = Spoko_Content_MCP_Settings::sanitize( array( 'media_base' => 'https://' ) );
check( 'a media base without a host is refused', 'https://old.example.com' === $out['media_base'] && array( 'bad_media_base' ) === $GLOBALS['errors'] );
Spoko_Content_MCP_Settings::sanitize( array( 'media_base' => 'https://' ) );
check( 'a second sanitizer run on the same save adds no second notice', array( 'bad_media_base' ) === $GLOBALS['errors'] );
$out = Spoko_Content_MCP_Settings::sanitize( 'not an array' );
check( 'a non-array post is treated as empty', array( 'create_drafts' => false, 'create_terms' => false, 'media_base' => '', 'publish_mode' => 'approval', 'hold_live_edits' => false, 'media_upload' => false ) === $out );
$out = Spoko_Content_MCP_Settings::sanitize( array( 'hold_live_edits' => '1' ) );
check( 'hold_live_edits: a ticked box is stored as true', true === $out['hold_live_edits'] );
check( 'media_upload is off by default', false === Spoko_Content_MCP::setting( 'media_upload' ) && false === Spoko_Content_MCP::media_upload_enabled() );
$out = Spoko_Content_MCP_Settings::sanitize( array( 'media_upload' => '1' ) );
check( 'media_upload: a ticked box is stored as true', true === $out['media_upload'] );

// Two forms: each saves only its own keys (FORMS), the rest keeps what was saved.
$in_forms = array_merge( ...array_values( Spoko_Content_MCP_Settings::FORMS ) );
$all_keys = array_keys( Spoko_Content_MCP::SETTINGS );
sort( $in_forms );
sort( $all_keys );
check( 'every setting belongs to exactly one form', $in_forms === $all_keys );
$GLOBALS['errors']          = array();
$saved                      = array( 'create_drafts' => true, 'create_terms' => true, 'media_base' => 'https://old.example.com', 'publish_mode' => 'direct', 'hold_live_edits' => true, 'media_upload' => true );
$GLOBALS['options'][ $opt ] = $saved;
$out = Spoko_Content_MCP_Settings::sanitize( array( '_form' => 'connection', 'media_base' => 'https://cdn.example.com/' ) );
check( 'the Connection form saves the media address and keeps every switch on', array_merge( $saved, array( 'media_base' => 'https://cdn.example.com' ) ) == $out && array() === $GLOBALS['errors'] );
$out = Spoko_Content_MCP_Settings::sanitize( array( '_form' => 'settings', 'create_drafts' => '1' ) );
check( 'the Settings form keeps the media address and reads its unticked boxes as off', 'https://old.example.com' === $out['media_base'] && true === $out['create_drafts'] && false === $out['create_terms'] && false === $out['hold_live_edits'] && false === $out['media_upload'] );
check( '"_form" is never stored', ! array_key_exists( '_form', $out ) );
$out = Spoko_Content_MCP_Settings::sanitize( array( '_form' => 'nonsense' ) );
check( 'an unknown form name covers every key, as a save without one', false === $out['create_drafts'] && '' === $out['media_base'] );
$GLOBALS['options'][ $opt ] = array();
$GLOBALS['options'][ $opt ] = array( 'media_upload' => true );
check( 'media_upload: the saved option turns it on', true === Spoko_Content_MCP::media_upload_enabled() );
$GLOBALS['filters']['spoko_content_mcp_media_upload'] = function ( $on ) { return false; };
check( 'media_upload: the filter has the last word', false === Spoko_Content_MCP::media_upload_enabled() );
unset( $GLOBALS['filters']['spoko_content_mcp_media_upload'] );
$GLOBALS['options'] = array();

// create-term.
$terms_on = new ReflectionMethod( 'Spoko_Content_MCP', 'create_terms_enabled' );
check( 'create-term is on by default', true === Spoko_Content_MCP::setting( 'create_terms' ) && true === $terms_on->invoke( null ) );
$GLOBALS['options'][ $opt ] = array( 'create_terms' => false );
check( 'create-term follows the saved option', false === $terms_on->invoke( null ) );
$GLOBALS['filters']['spoko_content_mcp_create_terms'] = function ( $on ) { return true; };
check( 'create-term: the filter has the last word', true === $terms_on->invoke( null ) );
$GLOBALS['filters'] = array();
$GLOBALS['errors']  = array();
$out = Spoko_Content_MCP_Settings::sanitize( array() );
check( 'an unticked box keeps create-term off, with no restart notice', false === $out['create_terms'] && ! in_array( 'restart_client_terms', $GLOBALS['errors'], true ) );
$GLOBALS['options'][ $opt ] = array( 'create_terms' => true );
$out = Spoko_Content_MCP_Settings::sanitize( array() );
check( 'turning create-term off asks to restart the client', false === $out['create_terms'] && in_array( 'restart_client_terms', $GLOBALS['errors'], true ) );
$GLOBALS['options'] = array();
$GLOBALS['errors']  = array();

// Publish mode.
$GLOBALS['options'][ $opt ] = array();
$GLOBALS['errors']          = array();
check( 'the publish mode is approval by default', 'approval' === Spoko_Content_MCP_Publishing::mode() );
$out = Spoko_Content_MCP_Settings::sanitize( array( 'publish_mode' => 'direct' ) );
check( 'the screen can turn direct mode on', 'direct' === $out['publish_mode'] );
check( 'changing the mode asks to restart the client', in_array( 'restart_client_publish', $GLOBALS['errors'], true ) );
$out = Spoko_Content_MCP_Settings::sanitize( array( 'publish_mode' => 'yolo' ) );
check( 'an unknown mode is not stored; the current one is kept', 'approval' === $out['publish_mode'] );
$GLOBALS['options'][ $opt ] = array( 'publish_mode' => 'off' );
check( 'a saved mode is used', 'off' === Spoko_Content_MCP_Publishing::mode() );
$GLOBALS['options'][ $opt ] = array( 'publish_mode' => 'nonsense' );
check( 'a corrupted saved mode counts as approval', 'approval' === Spoko_Content_MCP_Publishing::mode() );
$GLOBALS['filters']['spoko_content_mcp_publish_mode'] = function ( $mode, $post ) { return null === $post ? 'direct' : 'off'; };
check( 'the mode filter runs last, at registration with no post', 'direct' === Spoko_Content_MCP_Publishing::mode() );
check( 'and per post', 'off' === Spoko_Content_MCP_Publishing::mode( (object) array( 'ID' => 1 ) ) );
$GLOBALS['filters'] = array();
$GLOBALS['options'][ $opt ] = array();

// Client configuration.
$config = json_decode( Spoko_Content_MCP_Settings::client_config( 'https://cms.example.com/wp-json/spoko/content' ), true );
check( 'the client config carries this site\'s endpoint', 'https://cms.example.com/wp-json/spoko/content' === $config['mcpServers']['spoko-content']['env']['WP_API_URL'] );
check( 'the client config runs mcp-wordpress-remote', array( '-y', '@automattic/mcp-wordpress-remote@latest' ) === $config['mcpServers']['spoko-content']['args'] );

// Extra capabilities per account.
$contributor = (object) array( 'allcaps' => array( 'read', 'edit_posts' ) );
$editor      = (object) array( 'allcaps' => array( 'edit_posts', 'publish_posts', 'delete_others_posts', 'unfiltered_html' ) );
$admin       = (object) array( 'allcaps' => array( 'manage_options', 'publish_posts' ) );
check( 'a Contributor can do nothing beyond the tools', array() === Spoko_Content_MCP_Settings::extra_caps( $contributor ) );
check( 'an Editor shows raw HTML, deleting and publishing', 3 === count( Spoko_Content_MCP_Settings::extra_caps( $editor ) ) );
check( 'an administrator is told never to be used for an agent', false !== strpos( Spoko_Content_MCP_Settings::extra_caps( $admin )[0], 'never use this account' ) );
$GLOBALS['options'][ $opt ] = array( 'publish_mode' => 'direct' );
check( 'in direct mode publishing is not flagged', 2 === count( Spoko_Content_MCP_Settings::extra_caps( $editor ) ) );
$GLOBALS['options'][ $opt ] = array();

// The tool table lists what the MCP server is created with: this plugin's tools, not everything in its category.
class Fake_Ability {
	private $name;
	private $category;
	public function __construct( $name, $category ) {
		$this->name     = $name;
		$this->category = $category;
	}
	public function get_name() { return $this->name; }
	public function get_category() { return $this->category; }
}
class Fake_Adapter {
	public $tools = array();
	public function create_server( ...$args ) {
		$this->tools = end( $args );
		return true;
	}
}
class Fake_Adapter_Part {}
class_alias( 'Fake_Adapter_Part', 'WP\MCP\Transport\HttpTransport' );
class_alias( 'Fake_Adapter_Part', 'WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler' );
function is_wp_error( $x ) { return false; }
function wp_get_abilities() { return $GLOBALS['abilities']; }
// What WordPress holds after every plugin registered its abilities: this plugin's (as register_abilities() does),
// another plugin's in the same category (SPOKO Enhanced WP REST API names its abilities spoko/…), and core's.
function register_all_abilities() {
	$GLOBALS['abilities'] = array( new Fake_Ability( 'core/get-site-info', 'site' ) );
	foreach ( Spoko_Content_MCP::tool_names() as $name ) {
		$GLOBALS['abilities'][] = new Fake_Ability( $name, Spoko_Content_MCP::CATEGORY );
	}
	$GLOBALS['abilities'][] = new Fake_Ability( 'spoko/posts-get', Spoko_Content_MCP::CATEGORY );
}
function table_tools() {
	return array_map( function ( $ability ) { return $ability->get_name(); }, Spoko_Content_MCP_Settings::tools() );
}
function server_tools() {
	$adapter = new Fake_Adapter();
	Spoko_Content_MCP::register_server( $adapter );
	return $adapter->tools;
}
register_all_abilities();
check( 'the plugin has tools to list', in_array( 'spoko-content/get-blocks', table_tools(), true ) && in_array( 'spoko-content/create-draft', table_tools(), true ) );
check( "another plugin's tool in the same category is not in the tool table", ! in_array( 'spoko/posts-get', table_tools(), true ) );
check( 'the tool table lists exactly the tools the MCP server is created with', server_tools() === table_tools() );
$GLOBALS['options'][ $opt ] = array( 'create_drafts' => false );
register_all_abilities();
check( 'a tool that a setting turns off leaves the table and the server together', ! in_array( 'spoko-content/create-draft', table_tools(), true ) && server_tools() === table_tools() );
$GLOBALS['options'][ $opt ] = array();

// ---------------------------------------------------------------------------------------------------------
// The tool list on the screen: six groups, what is on and off, why
// ---------------------------------------------------------------------------------------------------------

// Every switch that adds or removes a tool, in every combination: what the screen calls on is exactly what the MCP
// server is created with, another plugin's tool is in neither, and every tool is on or off (never missing).
function set_switches( bool $drafts, bool $terms, string $mode, bool $hold, bool $upload ): void {
	$GLOBALS['options'][ $GLOBALS['opt'] ] = array(
		'create_drafts'   => $drafts,
		'create_terms'    => $terms,
		'publish_mode'    => $mode,
		'hold_live_edits' => $hold,
		'media_upload'    => $upload,
	);
	register_all_abilities();
}
$GLOBALS['opt'] = $opt;
$all_ok         = true;
$off_has_reason = true;
$combinations   = 0;
foreach ( array( true, false ) as $drafts ) {
	foreach ( array( true, false ) as $terms ) {
		foreach ( array( 'off', 'approval', 'direct' ) as $mode ) {
			foreach ( array( true, false ) as $hold ) {
				foreach ( array( true, false ) as $upload ) {
					set_switches( $drafts, $terms, $mode, $hold, $upload );
					++$combinations;
					$map     = tool_map();
					$on      = array_map( function ( $name ) { return 'spoko-content/' . $name; }, array_keys( array_filter( $map, function ( $tool ) { return $tool['on']; } ) ) );
					$served  = server_tools();
					sort( $on );
					sort( $served );
					$all_ok  = $all_ok && $on === $served && ! in_array( 'spoko/posts-get', $on, true ) && 25 === count( $map );
					foreach ( off_tools() as $name ) {
						$off_has_reason = $off_has_reason && '' !== $map[ $name ]['reason'];
					}
				}
			}
		}
	}
}
check( "for all $combinations combinations of the switches the screen's tools on are exactly the tools the server is created with", $all_ok );
check( 'every tool that is off says why', $off_has_reason );
check( "another plugin's tool in the same category is in no group", ! array_key_exists( 'posts-get', tool_map() ) && ! array_key_exists( 'spoko/posts-get', tool_map() ) );

// The screen's list equals what the plugin registers, with every switch on: names and access.
set_switches( true, true, 'direct', true, true );
$all_names = array_map( function ( $name ) { return str_replace( 'spoko-content/', '', $name ); }, Spoko_Content_MCP::tool_names() );
$listed    = array_keys( Spoko_Content_MCP_Settings::TOOLS );
sort( $all_names );
sort( $listed );
check( 'the screen lists every tool the plugin can register, and no other', 25 === count( $listed ) && $all_names === $listed );
$definitions = ( new ReflectionMethod( 'Spoko_Content_MCP', 'abilities' ) )->invoke( null );
$access_ok = true;
foreach ( Spoko_Content_MCP_Settings::TOOLS as $name => $spec ) {
	$hints  = $definitions[ 'spoko-content/' . $name ]['meta']['annotations'];
	$actual = ! empty( $hints['readonly'] ) ? 'read' : ( ! empty( $hints['destructive'] ) ? 'replace' : 'write' );
	$access_ok = $access_ok && $actual === $spec['access'];
}
check( "each tool's access on the screen is what its annotations say", $access_ok );
$in_group = array();
foreach ( Spoko_Content_MCP_Settings::tool_groups() as $group ) {
	$in_group[ $group['key'] ] = array_column( $group['tools'], 'name' );
}
check( 'six groups in the order of the spec', array( 'posts', 'blocks', 'media', 'terms', 'links', 'publishing' ) === array_keys( $in_group ) );
check( 'Posts and pages: find-posts, create-draft, update-draft', array( 'find-posts', 'create-draft', 'update-draft' ) === $in_group['posts'] );
check( 'Blocks: eight tools', array( 'get-outline', 'get-blocks', 'validate-post', 'insert-blocks', 'move-blocks', 'replace-block', 'delete-block', 'unwrap-block' ) === $in_group['blocks'] );
check( 'Media: eight tools', array( 'find-media', 'find-media-usage', 'link-images', 'replace-media', 'set-featured-image', 'delete-media', 'prepare-media-upload', 'upload-media' ) === $in_group['media'] );
check( 'Categories and tags, Links and Publishing and approval', array( 'create-term' ) === $in_group['terms'] && array( 'check-links' ) === $in_group['links'] && array( 'request-publish', 'publish-post', 'update-live-fields', 'discard-held-edit' ) === $in_group['publishing'] );
check( 'no tool is in two groups', 25 === count( array_unique( array_merge( ...array_values( $in_group ) ) ) ) );

// Each switch, turned off from everything on, takes exactly its tools off.
$off_cases = array(
	'drafts off'            => array( array( false, true, 'direct', true, true ), array( 'create-draft' ) ),
	'categories and tags off' => array( array( true, false, 'direct', true, true ), array( 'create-term' ) ),
	'publishing Approval'   => array( array( true, true, 'approval', true, true ), array( 'publish-post' ) ),
	'publishing Off'        => array( array( true, true, 'off', true, true ), array( 'request-publish', 'publish-post' ) ),
	'published posts off'   => array( array( true, true, 'direct', false, true ), array( 'update-live-fields', 'discard-held-edit' ) ),
	'media upload off'      => array( array( true, true, 'direct', true, false ), array( 'prepare-media-upload', 'upload-media' ) ),
);
set_switches( true, true, 'direct', true, true );
check( 'with everything on, no tool is off', array() === off_tools() );
foreach ( $off_cases as $label => $case ) {
	set_switches( ...$case[0] );
	$off = off_tools();
	sort( $off );
	$expected = $case[1];
	sort( $expected );
	check( "$label: exactly " . implode( ', ', $case[1] ) . ' go off', $off === $expected );
	check( "$label: each says which setting turns it on", array() === array_filter( $expected, function ( $name ) { return 0 !== strpos( tool_map()[ $name ]['reason'], 'Setting: ' ); } ) );
	set_switches( true, true, 'direct', true, true );
	check( "$label: turned on again, nothing is off", array() === off_tools() );
}
set_switches( true, true, 'approval', true, true );
check( 'the reason names the place on the screen', 'Setting: Permissions → Publishing (Direct).' === tool_map()['publish-post']['reason'] );
set_switches( true, true, 'off', true, true );
check( 'publishing Off: request-publish names Approval or Direct', 'Setting: Permissions → Publishing (Approval or Direct).' === tool_map()['request-publish']['reason'] );
set_switches( true, true, 'direct', false, false );
check( 'the media and held-edit reasons name their settings', 'Setting: Media → Upload.' === tool_map()['upload-media']['reason'] && 'Setting: Permissions → Published posts.' === tool_map()['discard-held-edit']['reason'] );

// Group counts and totals for a known combination: the defaults (drafts and terms on, Approval, nothing held, no upload).
$GLOBALS['options'][ $opt ] = array();
register_all_abilities();
$counts = array();
foreach ( Spoko_Content_MCP_Settings::tool_groups() as $group ) {
	$counts[ $group['key'] ] = $group['on'] . '/' . $group['total'];
}
check( 'group counts for the defaults', array( 'posts' => '3/3', 'blocks' => '8/8', 'media' => '6/8', 'terms' => '1/1', 'links' => '1/1', 'publishing' => '1/4' ) === $counts );
check( 'totals for the defaults: 20 of 25, 7 read, 9 write, 4 can replace or delete', array( 'on' => 20, 'total' => 25, 'read' => 7, 'write' => 9, 'replace' => 4 ) === Spoko_Content_MCP_Settings::tool_totals() );
set_switches( true, true, 'direct', true, true );
check( 'totals with everything on: 25 of 25, 7 read, 12 write, 6 can replace or delete', array( 'on' => 25, 'total' => 25, 'read' => 7, 'write' => 12, 'replace' => 6 ) === Spoko_Content_MCP_Settings::tool_totals() );
set_switches( true, true, 'approval', true, true );
check( 'totals on the owner\'s site (only publish-post off): 24 of 25, 7 read, 12 write, 5 can replace or delete', array( 'on' => 24, 'total' => 25, 'read' => 7, 'write' => 12, 'replace' => 5 ) === Spoko_Content_MCP_Settings::tool_totals() );

// Code on the site decides: the reason says so.
set_switches( true, true, 'direct', true, false );
$GLOBALS['filters']['spoko_content_mcp_media_upload'] = function () { return false; };
register_all_abilities();
check( 'a filter that turns upload off: the reason names the filter', in_array( 'upload-media', off_tools(), true ) && false !== strpos( tool_map()['upload-media']['reason'], 'the filter spoko_content_mcp_media_upload' ) );
$GLOBALS['options'][ $opt ] = array( 'media_upload' => true );
register_all_abilities();
check( 'a filter that turns off what the saved setting turned on: off, and the reason says it is code, not the setting', in_array( 'upload-media', off_tools(), true ) && false !== strpos( tool_map()['upload-media']['reason'], 'Set by code on this site (the filter spoko_content_mcp_media_upload), not by the saved setting.' ) );
unset( $GLOBALS['filters']['spoko_content_mcp_media_upload'] );
$GLOBALS['options'][ $opt ] = array();
register_all_abilities();

// The constants, each in its own process.
foreach ( array( 'drafts_off', 'media', 'publish', 'terms_off' ) as $case ) {
	$cmd = sprintf( '%s %s', escapeshellarg( PHP_BINARY ), escapeshellarg( __FILE__ ) );
	putenv( "SPOKO_TEST_CONSTANT=$case" );
	exec( $cmd, $lines, $code );
	putenv( 'SPOKO_TEST_CONSTANT' );
	foreach ( $lines as $line ) {
		if ( 0 === strpos( $line, 'PASS ' ) || 0 === strpos( $line, 'FAIL ' ) ) {
			check( "[$case] " . substr( $line, 5 ), 0 === strpos( $line, 'PASS ' ) );
		}
	}
	check( "[$case] process exits 0", 0 === $code );
	$lines = array();
}

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
