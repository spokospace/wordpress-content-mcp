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
	 * The forms of the screen and the SETTINGS keys each one posts: the Settings tab's switches, and the Connection
	 * tab's public media address. Every key belongs to exactly one form (tests/settings.php checks it).
	 */
	const FORMS = array(
		'settings'   => array( 'create_drafts', 'create_terms', 'publish_mode', 'hold_live_edits', 'media_upload' ),
		'connection' => array( 'media_base' ),
	);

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
	 * The plugin's tools as the screen lists them (names without the "spoko-content/" prefix), in the order of the
	 * groups: the group, the access (read, write, or replace for a tool that can replace or delete content) and,
	 * where a setting decides, that setting (a key of Spoko_Content_MCP::SETTINGS) and the values of it that switch the
	 * tool on (true, or the publish modes). Whether a tool is on now is never worked out from this: it is asked of
	 * WordPress (tools()). tests/settings.php keeps this list equal to what the plugin registers, so a new tool is
	 * also added here.
	 */
	const TOOLS = array(
		'find-posts'           => array( 'group' => 'posts', 'access' => 'read' ),
		'create-draft'         => array( 'group' => 'posts', 'access' => 'write', 'setting' => 'create_drafts', 'when' => true ),
		'update-draft'         => array( 'group' => 'posts', 'access' => 'write' ),
		'get-outline'          => array( 'group' => 'blocks', 'access' => 'read' ),
		'get-blocks'           => array( 'group' => 'blocks', 'access' => 'read' ),
		'validate-post'        => array( 'group' => 'blocks', 'access' => 'read' ),
		'insert-blocks'        => array( 'group' => 'blocks', 'access' => 'write' ),
		'move-blocks'          => array( 'group' => 'blocks', 'access' => 'write' ),
		'replace-block'        => array( 'group' => 'blocks', 'access' => 'replace' ),
		'delete-block'         => array( 'group' => 'blocks', 'access' => 'replace' ),
		'unwrap-block'         => array( 'group' => 'blocks', 'access' => 'replace' ),
		'find-media'           => array( 'group' => 'media', 'access' => 'read' ),
		'find-media-usage'     => array( 'group' => 'media', 'access' => 'read' ),
		'link-images'          => array( 'group' => 'media', 'access' => 'write' ),
		'replace-media'        => array( 'group' => 'media', 'access' => 'write' ),
		'set-featured-image'   => array( 'group' => 'media', 'access' => 'write' ),
		'delete-media'         => array( 'group' => 'media', 'access' => 'replace' ),
		'prepare-media-upload' => array( 'group' => 'media', 'access' => 'write', 'setting' => 'media_upload', 'when' => true ),
		'upload-media'         => array( 'group' => 'media', 'access' => 'write', 'setting' => 'media_upload', 'when' => true ),
		'create-term'          => array( 'group' => 'terms', 'access' => 'write', 'setting' => 'create_terms', 'when' => true ),
		'check-links'          => array( 'group' => 'links', 'access' => 'read' ),
		'request-publish'      => array( 'group' => 'publishing', 'access' => 'write', 'setting' => 'publish_mode', 'when' => array( 'approval', 'direct' ) ),
		'publish-post'         => array( 'group' => 'publishing', 'access' => 'replace', 'setting' => 'publish_mode', 'when' => array( 'direct' ) ),
		'update-live-fields'   => array( 'group' => 'publishing', 'access' => 'write', 'setting' => 'hold_live_edits', 'when' => true ),
		'discard-held-edit'    => array( 'group' => 'publishing', 'access' => 'replace', 'setting' => 'hold_live_edits', 'when' => true ),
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
	 * Loads the plugin's style rules and the clipboard script WordPress ships, on this screen only, with the few lines that wire the Copy
	 * button. The button is hidden until the script runs, so without JavaScript the configuration is still there
	 * to select by hand.
	 *
	 * @param string $hook_suffix The admin screen being loaded.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( '' === self::$hook || self::$hook !== $hook_suffix ) {
			return;
		}
		self::enqueue_style();
		wp_enqueue_script( 'clipboard' );
		wp_add_inline_script( 'clipboard', self::copy_script() );
	}

	/**
	 * The plugin's own style rules for its two screens (D15): the look of the accepted mockup, with colours, type and
	 * the admin colour of WordPress. Every rule starts with `.spoko-mcp`, the wrapper of the two screens, so nothing
	 * else in wp-admin changes; the wrapper is written with `.wrap` in front when the rules are printed, so that they
	 * win over WordPress's own `.wrap` rules. Printed inline: no file in the release archives, no build step.
	 */
	public static function css(): string {
		$css = <<<'CSS'
.spoko-mcp { --text: #1d2327; --muted: #50575e; --line: #dcdcde; --line-soft: #f0f0f1; --bg: #f0f0f1; --surface: #fff; --subtle: #f6f7f7; --link: #2271b1; --link-hover: #135e96; --info-soft: #f0f6fc; --accent: var(--wp-admin-theme-color, #3858e9); --accent-soft: color-mix(in srgb, var(--accent) 8%, #fff); --ok: #00a32a; --ok-text: #007017; --ok-soft: #edfaef; --warn: #dba617; --warn-icon: #996800; --warn-text: #755100; --warn-soft: #fcf9e8; --danger: #d63638; --danger-text: #b32d2e; --danger-soft: #fcf0f1; --mono: Consolas, Monaco, monospace; --radius: 8px; }
.spoko-mcp *, .spoko-mcp *::before, .spoko-mcp *::after { box-sizing: border-box; }
.spoko-mcp h1, .spoko-mcp h2, .spoko-mcp h3, .spoko-mcp p { margin: 0; }
.spoko-mcp h1 { font-size: 22px; font-weight: 600; line-height: 1.3; }
.spoko-mcp h2 { font-size: 16px; font-weight: 600; line-height: 1.4; }
.spoko-mcp h3 { font-size: 14px; font-weight: 600; line-height: 1.5; }
.spoko-mcp a { color: var(--link); }
.spoko-mcp a:hover { color: var(--link-hover); }
.spoko-mcp :focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; border-radius: 2px; }
.spoko-mcp code { padding: 1px 6px; border: 1px solid var(--line); border-radius: 2px; background: var(--subtle); color: var(--text); font: 12.5px/1.5 var(--mono); overflow-wrap: anywhere; }
.spoko-mcp .muted { color: var(--muted); }
/* Page header */
.spoko-mcp .page-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 10px 24px; margin-bottom: 20px; }
.spoko-mcp .page-head .lede { max-width: 33rem; margin-top: 4px; color: var(--muted); }
/* Badges: a state in words, on a tint */
.spoko-mcp .badge { display: inline-flex; align-items: center; gap: 6px; padding: 2px 8px; border-radius: 2px; background: var(--bg); color: var(--muted); font-size: 12px; font-weight: 600; line-height: 18px; white-space: nowrap; }
.spoko-mcp .badge.ok { background: var(--ok-soft); color: var(--ok-text); }
.spoko-mcp .badge.warn { background: var(--warn-soft); color: var(--warn-text); }
.spoko-mcp .badge.info { background: var(--info-soft); color: var(--link-hover); }
.spoko-mcp .badge.outline { background: var(--surface); box-shadow: inset 0 0 0 1px #c3c4c7; }
.spoko-mcp .badge.on-surface { box-shadow: inset 0 0 0 1px rgb(0 0 0 / 6%); }
.spoko-mcp .dot { flex: none; width: 8px; height: 8px; border-radius: 50%; background: #a7aaad; }
.spoko-mcp .badge.ok .dot, .spoko-mcp .tile.ok .dot { background: var(--ok); }
.spoko-mcp .tile.warn .dot { background: var(--warn); }
.spoko-mcp .tile.info .dot { background: var(--link); }
.spoko-mcp .head-badge { margin-top: 4px; padding: 5px 12px; background: var(--surface); box-shadow: inset 0 0 0 1px var(--line); font-size: 13px; }
/* Notices */
.spoko-mcp .notice.inline { display: grid; grid-template-columns: 20px minmax(0, 1fr) auto; gap: 6px 12px; align-items: start; margin: 0 0 16px; box-shadow: none; padding: 12px 16px; border: 1px solid var(--line); border-left: 4px solid var(--muted); border-radius: 4px; background: var(--surface); }
.spoko-mcp .notice.inline > svg { margin-top: 1px; color: var(--muted); }
.spoko-mcp .notice.inline > p { max-width: 33rem; padding: 0; }
.spoko-mcp .notice.inline .lead-line { display: block; }
.spoko-mcp .notice.inline.ok { border-color: #b8e6bf; border-left-color: var(--ok); background: var(--ok-soft); }
.spoko-mcp .notice.inline.ok > svg { color: var(--ok-text); }
.spoko-mcp .notice.inline.warn { border-color: #f0dc9e; border-left-color: var(--warn); background: var(--warn-soft); }
.spoko-mcp .notice.inline.warn > svg { color: var(--warn-icon); }
.spoko-mcp .notice.inline.info { border-color: #c5d9ed; border-left-color: var(--link); background: var(--info-soft); }
.spoko-mcp .notice.inline.info > svg { color: var(--link); }
.spoko-mcp .notice-action { align-self: center; font-weight: 600; white-space: nowrap; }
.spoko-mcp .notice.inline.inset { margin: 12px 0 0; padding: 10px 12px; font-size: 13px; }
@media (max-width: 700px) {
  .spoko-mcp .notice.inline { grid-template-columns: 20px minmax(0, 1fr); }
  .spoko-mcp .notice-action { grid-column: 2; }
}
/* Status: a row of tiles */
.spoko-mcp .tiles { display: grid; grid-template-columns: 2fr repeat(4, minmax(0, 1fr)); gap: 12px; margin: 0 0 24px; padding: 0; list-style: none; }
.spoko-mcp .tile { position: relative; display: flex; flex-direction: column; min-width: 0; padding: 14px 16px 16px; border: 1px solid var(--line); border-radius: var(--radius); background: var(--surface); box-shadow: 0 1px 1px rgb(0 0 0 / 4%); }
.spoko-mcp .tile.warn { border-color: var(--warn); }
.spoko-mcp .tile-label { padding-right: 16px; color: var(--muted); font-size: 11px; font-weight: 600; letter-spacing: 0.04em; line-height: 1.5; text-transform: uppercase; }
.spoko-mcp .tile-value { margin-top: 6px; font-size: 20px; font-weight: 600; line-height: 1.3; }
.spoko-mcp .tile-detail { margin-top: 4px; color: var(--muted); font-size: 13px; line-height: 1.45; }
.spoko-mcp .tile .dot { position: absolute; top: 19px; right: 16px; }
.spoko-mcp .tile-detail .flag { color: var(--warn-text); font-weight: 600; }
.spoko-mcp .tile-main { min-width: 0; }
.spoko-mcp .tile-wide { flex-flow: row wrap; align-items: flex-end; align-content: space-between; justify-content: space-between; gap: 10px 24px; }
.spoko-mcp .tile-wide .tile-main { flex: 1 1 8rem; }
.spoko-mcp .endpoint { display: block; flex: 0 1 auto; max-width: 100%; padding: 6px 10px; font-size: 12px; }
@media (max-width: 1359px) {
  .spoko-mcp .tiles { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .spoko-mcp .tile-wide { grid-column: 1 / -1; }
}
@media (max-width: 700px) {
  .spoko-mcp .tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
  .spoko-mcp .tile { padding: 12px 12px 14px; }
  .spoko-mcp .tile .dot { top: 17px; right: 12px; }
  .spoko-mcp .tile-value { font-size: 18px; }
}
/* Tabs */
.spoko-mcp .tabs { display: flex; gap: 4px; margin-bottom: 20px; border-bottom: 1px solid #c3c4c7; overflow-x: auto; }
.spoko-mcp .tabs a { display: inline-flex; align-items: center; gap: 8px; padding: 11px 14px 12px; color: var(--muted); font-weight: 600; text-decoration: none; white-space: nowrap; }
.spoko-mcp .tabs a:hover { color: var(--text); box-shadow: inset 0 -3px 0 #c3c4c7; }
.spoko-mcp .tabs a[aria-current="page"] { color: var(--text); box-shadow: inset 0 -3px 0 var(--accent); }
.spoko-mcp .tabs a:focus-visible { outline-offset: -2px; }
.spoko-mcp .tabs .count { padding: 0 7px; border-radius: 2px; background: var(--line); color: var(--text); font-size: 12px; line-height: 18px; }
.spoko-mcp .tabs a[aria-current="page"] .count { background: var(--accent-soft); color: var(--text); }
@media (max-width: 600px) {
  .spoko-mcp .tabs { gap: 0; justify-content: space-between; }
  .spoko-mcp .tabs a { gap: 5px; padding: 11px 6px 12px; font-size: 13px; }
  .spoko-mcp .tabs .count { padding: 0 5px; }
}
/* WordPress draws its own ticks and dots on these; the browser's own, in the admin colour, are what the mockup shows */
.spoko-mcp input[type="checkbox"], .spoko-mcp input[type="radio"] { appearance: auto; min-width: 0; border: 0; background: none; box-shadow: none; }
.spoko-mcp input[type="checkbox"]::before, .spoko-mcp input[type="radio"]::before { content: none; }
.spoko-mcp .save-bar .button, .spoko-mcp .code-head .button { margin: 0; }
.spoko-mcp .wp-header-end { display: none; }
/* Cards */
.spoko-mcp .panel { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; }
.spoko-mcp .panel-head .lede { max-width: 33rem; margin-top: 4px; color: var(--muted); }
.spoko-mcp .card { max-width: none; min-width: 0; margin-top: 0; padding: 0; border: 1px solid var(--line); border-radius: var(--radius); background: var(--surface); box-shadow: 0 1px 1px rgb(0 0 0 / 4%); }
.spoko-mcp .card-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 16px; padding: 14px 24px; border-bottom: 1px solid var(--line); }
.spoko-mcp .card-head .lede { max-width: 33rem; margin-top: 4px; color: var(--muted); }
.spoko-mcp .card-body { padding: 20px 24px 24px; }
/* Settings: one row per setting */
.spoko-mcp .setting { display: grid; grid-template-columns: 200px minmax(0, 1fr); gap: 8px 24px; padding: 20px 24px; border-top: 1px solid var(--line-soft); }
.spoko-mcp .card-head + .setting { border-top: 0; }
.spoko-mcp .setting-body { max-width: 40rem; }
.spoko-mcp .check { display: flex; align-items: flex-start; gap: 10px; }
.spoko-mcp .check input, .spoko-mcp .option input { flex: none; width: 18px; height: 18px; margin: 1.5px 0 0; accent-color: var(--accent); }
.spoko-mcp .has-check > :not(.check) { margin-left: 28px; }
.spoko-mcp .desc { max-width: 33rem; margin-top: 6px; color: var(--muted); }
.spoko-mcp .adds { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 8px; color: var(--muted); font-size: 13px; }
.spoko-mcp fieldset { min-width: 0; margin: 0; padding: 0; border: 0; }
.spoko-mcp .options { border: 1px solid #c3c4c7; border-radius: 4px; overflow: hidden; }
.spoko-mcp .option { position: relative; display: grid; grid-template-columns: 18px minmax(0, 1fr); gap: 0 10px; padding: 12px 14px 14px; border-top: 1px solid var(--line); }
.spoko-mcp .option:first-child { border-top: 0; }
.spoko-mcp .option:has(input:checked) { background: var(--accent-soft); box-shadow: inset 3px 0 0 var(--accent); }
.spoko-mcp .option:has(input:focus-visible) { outline: 2px solid var(--accent); outline-offset: -2px; }
.spoko-mcp .option-title { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; }
.spoko-mcp .option-title label { font-weight: 600; cursor: pointer; }
.spoko-mcp .option-title label::after { content: ""; position: absolute; inset: 0; }
.spoko-mcp .option .desc { margin-top: 2px; }
.spoko-mcp .input { display: block; box-shadow: none; width: 100%; max-width: 28rem; min-height: 40px; padding: 0 12px; border: 1px solid #8c8f94; border-radius: 2px; background: var(--surface); color: var(--text); font: 13px var(--mono); }
.spoko-mcp .save-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; padding: 14px 24px; border: 1px solid var(--line); border-radius: var(--radius); background: var(--surface); box-shadow: 0 1px 1px rgb(0 0 0 / 4%); }
@media (max-width: 782px) {
  .spoko-mcp .setting { grid-template-columns: minmax(0, 1fr); padding: 16px; }
  .spoko-mcp .card-head { padding: 12px 16px; }
  .spoko-mcp .card-body { padding: 16px; }
  .spoko-mcp .save-bar { padding: 12px 16px; }
}
/* Tools: six groups, three columns that the browser balances, one column on a phone */
.spoko-mcp .tool-grid { columns: 3 300px; column-gap: 16px; }
.spoko-mcp .tool-group { margin: 0 0 16px; break-inside: avoid; }
.spoko-mcp .tool-group .card-head { padding: 12px 16px; }
.spoko-mcp .tool-list { margin: 0; padding: 0; list-style: none; }
.spoko-mcp .tool-list li { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; padding: 9px 16px; border-top: 1px solid var(--line-soft); }
.spoko-mcp .tool-list li:first-child { border-top: 0; }
.spoko-mcp .tool-list code { margin-right: auto; padding: 0; border: 0; background: none; font-size: 13px; }
.spoko-mcp .tool-list .why { flex-basis: 100%; color: var(--muted); font-size: 13px; }
.spoko-mcp .tool-note { margin-top: 8px; color: var(--muted); }
/* Accounts */
.spoko-mcp .table { width: 100%; border-collapse: collapse; }
.spoko-mcp .table th { padding: 10px 16px; border-bottom: 1px solid var(--line); background: var(--subtle); color: var(--muted); font-size: 11px; font-weight: 600; letter-spacing: 0.04em; line-height: 1.5; text-align: left; text-transform: uppercase; }
.spoko-mcp .table td { padding: 14px 16px; border-top: 1px solid var(--line-soft); vertical-align: top; }
.spoko-mcp .table tbody tr:first-child td { border-top: 0; }
.spoko-mcp .table th:first-child, .spoko-mcp .table td:first-child { padding-left: 24px; }
.spoko-mcp .table .user { font-weight: 600; white-space: nowrap; }
.spoko-mcp .table .row-flag { display: flex; align-items: center; gap: 6px; margin-top: 4px; color: var(--warn-text); font-size: 13px; font-weight: 600; }
.spoko-mcp .row-warn td { background: var(--warn-soft); }
.spoko-mcp .row-warn td:first-child { box-shadow: inset 4px 0 0 var(--warn); }
.spoko-mcp .can-list { margin: 0; padding-left: 18px; }
.spoko-mcp .can-list li + li { margin-top: 2px; }
.spoko-mcp .card > .table-wrap:last-child .table tr:last-child td:first-child { border-bottom-left-radius: var(--radius); }
.spoko-mcp .card > .table-wrap:last-child .table tr:last-child td:last-child { border-bottom-right-radius: var(--radius); }
.spoko-mcp .empty { padding: 28px 16px; border: 1px dashed #c3c4c7; border-radius: 6px; background: var(--subtle); color: var(--muted); text-align: center; }
.spoko-mcp .empty svg { color: #8c8f94; }
.spoko-mcp .empty h3 { margin-top: 6px; color: var(--text); }
.spoko-mcp .empty p { max-width: 34rem; margin-inline: auto; }
@media (max-width: 600px) {
  .spoko-mcp .table thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
  .spoko-mcp .table tr { display: block; padding: 12px 16px; border-top: 1px solid var(--line); }
  .spoko-mcp .table tbody tr:first-child { border-top: 0; }
  .spoko-mcp .table td, .spoko-mcp .table td:first-child { display: block; padding: 0; border: 0; background: none; box-shadow: none; }
  .spoko-mcp .table td + td { margin-top: 8px; }
  .spoko-mcp .table td[data-label]::before { content: attr(data-label); display: block; margin-bottom: 2px; color: var(--muted); font-size: 11px; font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase; }
  .spoko-mcp .row-warn { background: var(--warn-soft); box-shadow: inset 4px 0 0 var(--warn); }
}
/* Connection */
.spoko-mcp .field-label { display: block; margin-bottom: 6px; font-weight: 600; }
.spoko-mcp .copy-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; }
.spoko-mcp .copy-field { display: flex; flex: 0 1 36rem; min-width: 0; border: 1px solid #8c8f94; border-radius: 2px; background: var(--subtle); }
.spoko-mcp .copy-field code { flex: 1; align-self: center; min-width: 0; padding: 8px 12px; border: 0; background: none; font-size: 13px; }
.spoko-mcp .copied { color: var(--ok-text); font-size: 13px; font-weight: 600; }
.spoko-mcp .steps { max-width: 42rem; margin: 24px 0 0; padding: 0; list-style: none; counter-reset: step; }
.spoko-mcp .steps > li { position: relative; padding: 2px 0 22px 44px; counter-increment: step; }
.spoko-mcp .steps > li::before { content: counter(step); position: absolute; top: 0; left: 0; display: grid; width: 28px; height: 28px; place-items: center; border-radius: 50%; background: var(--accent-soft); color: var(--accent); font-size: 13px; font-weight: 600; }
.spoko-mcp .steps > li:not(:last-child)::after { content: ""; position: absolute; top: 34px; bottom: 6px; left: 13.5px; width: 1px; background: var(--line); }
.spoko-mcp .steps > li:last-child { padding-bottom: 0; }
.spoko-mcp .steps + .desc { margin-top: 16px; }
.spoko-mcp .code-block { margin-top: 12px; border-radius: 6px; background: #1d2327; overflow: hidden; }
.spoko-mcp .code-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 6px 6px 6px 16px; background: #2c3338; color: #c3c4c7; font-size: 12px; font-weight: 600; }
.spoko-mcp .code-head .copy-row { gap: 10px; }
.spoko-mcp .code-head .copied { color: #68de7c; }
.spoko-mcp .code-head .button { border-color: #8c8f94; background: transparent; color: #fff; }
.spoko-mcp .code-head .button:hover { border-color: #fff; background: rgb(255 255 255 / 8%); color: #fff; }
.spoko-mcp .code-head .button:focus-visible, .spoko-mcp .code-block pre:focus-visible { outline-color: #fff; }
.spoko-mcp .code-block pre { margin: 0; padding: 14px 16px 16px; overflow-x: auto; color: #f0f0f1; font: 13px/1.6 var(--mono); white-space: pre; }
.spoko-mcp .code-block pre:focus-visible { outline-offset: -3px; }
.spoko-mcp .code-block pre code { padding: 0; border: 0; background: none; color: inherit; font: inherit; overflow-wrap: normal; }
@media (max-width: 600px) {
  .spoko-mcp .steps .code-block { margin-left: -44px; }
}
/* Agent requests: the two kinds of request side by side */
.spoko-mcp .kinds { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.spoko-mcp .kind { display: flex; flex-direction: column; }
.spoko-mcp .kind .card-body { display: flex; flex: 1; flex-direction: column; gap: 16px; }
.spoko-mcp .kind .card-body > p { max-width: 33rem; }
.spoko-mcp .kind .empty { margin-top: auto; }
.spoko-mcp .kind.is-off { background: var(--subtle); box-shadow: none; }
.spoko-mcp .kind.is-off p { color: var(--muted); }
@media (max-width: 900px) {
  .spoko-mcp .kinds { grid-template-columns: minmax(0, 1fr); }
}
.spoko-mcp .kinds.has-items { grid-template-columns: minmax(0, 1fr); }
.spoko-mcp .kind .table-wrap { margin: 0 -24px -24px; overflow-x: auto; }
.spoko-mcp .kind .table-wrap .table tbody tr:last-child td:first-child { border-bottom-left-radius: var(--radius); }
.spoko-mcp .kind .table-wrap .table tbody tr:last-child td:last-child { border-bottom-right-radius: var(--radius); }
.spoko-mcp .table a.user { font-weight: 600; }
@media (max-width: 782px) { .spoko-mcp .kind .table-wrap { margin: 0 -16px -16px; } }
.spoko-mcp .notice:not(.inline) { margin: 0 0 16px; }
CSS;
		return str_replace( '.spoko-mcp', '.wrap.spoko-mcp', $css );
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

		// The screen has two forms (FORMS). Each posts its name in "_form" and only its own keys; the other keys keep
		// what was saved, so an unticked box that is not in the posted form is not read as off. A save without "_form"
		// (code calling update_option()) covers every key, as before.
		$form  = isset( $input['_form'] ) && is_string( $input['_form'] ) && isset( self::FORMS[ $input['_form'] ] ) ? $input['_form'] : '';
		$owned = '' === $form ? array_keys( Spoko_Content_MCP::SETTINGS ) : self::FORMS[ $form ];

		// Each key is handled by name: a new setting gets its own branch here, never a generic one.
		foreach ( array_keys( Spoko_Content_MCP::SETTINGS ) as $key ) {
			if ( Spoko_Content_MCP::setting_locked( $key ) || ! in_array( $key, $owned, true ) ) {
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
	 * How many accounts with an application password the screen lists. Administrator accounts are listed on top of
	 * it, however many there are.
	 */
	const ACCOUNTS_LIMIT = 100;

	/**
	 * Users of this site whose application-password row exists and who match a user query. The row can be empty
	 * (the last password was revoked): with_password() drops those.
	 *
	 * @param array $query Arguments for get_users(), on top of "has the application-password row".
	 * @return WP_User[]
	 */
	private static function accounts_matching( array $query ): array {
		return get_users(
			$query + array(
				'meta_key'     => WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin screen only
				'meta_compare' => 'EXISTS',
			)
		);
	}

	/**
	 * The users among these that have at least one application password.
	 *
	 * @param WP_User[] $users Users.
	 * @return WP_User[]
	 */
	private static function with_password( array $users ): array {
		return array_values(
			array_filter(
				$users,
				function ( $user ) {
					return array() !== WP_Application_Passwords::get_user_application_passwords( $user->ID );
				}
			)
		);
	}

	/**
	 * Users of this site with at least one application password: those among the first ACCOUNTS_LIMIT matches, and
	 * every administrator account among the rest. When the query was cut, the administrators are asked for on their
	 * own, without a limit, so the warning about them cannot miss one on a site with more accounts than the list
	 * shows. On a network the super administrators are always asked for as well: they can manage this site without
	 * a role on it, so the site's own user query does not find them.
	 *
	 * @return array{users: WP_User[], more: bool} "more" when the query was cut, so the site may have accounts that
	 *                                             are not in the list.
	 */
	private static function agent_accounts(): array {
		$found = self::accounts_matching( array( 'number' => self::ACCOUNTS_LIMIT + 1 ) );
		// Counted before the empty rows are dropped: a cut query stays a cut query whatever its rows hold.
		$more  = count( $found ) > self::ACCOUNTS_LIMIT;
		$users = self::with_password( array_slice( $found, 0, self::ACCOUNTS_LIMIT ) );

		$admins = $more ? self::accounts_matching( array( 'capability' => 'manage_options' ) ) : array();
		if ( is_multisite() && array() !== get_super_admins() ) {
			$admins = array_merge(
				$admins,
				self::accounts_matching(
					array(
						'login__in' => get_super_admins(),
						'blog_id'   => 0,
					)
				)
			);
		}
		if ( array() !== $admins ) {
			// Keyed by ID, so an administrator who is already among the first ones is not listed twice.
			$admins = self::administrators( self::with_password( $admins ) );
			$users  = array_values( array_column( $users, null, 'ID' ) + array_column( $admins, null, 'ID' ) );
		}
		return array(
			'users' => $users,
			'more'  => $more,
		);
	}

	/**
	 * The sections of the screen, in the order of the tabs. Each tab is a page load of this screen with the tab in
	 * the address (`tab`); the address without it opens the first one.
	 */
	const TABS = array( 'settings', 'tools', 'accounts', 'connection' );

	/**
	 * The tab asked for in the address, or the first one.
	 */
	private static function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only; a name outside TABS is ignored.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		return in_array( $tab, self::TABS, true ) ? $tab : self::TABS[0];
	}

	/**
	 * The address of a tab. The first one has no argument, as the screen always had.
	 *
	 * @param string $tab One of TABS.
	 */
	private static function tab_url( string $tab ): string {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		return self::TABS[0] === $tab ? $url : $url . '&tab=' . $tab;
	}

	/**
	 * Registers the plugin's own style rules (D15) as an inline style: printed in the page on the screens that use
	 * them and on no other admin page, with no file of its own. Every rule starts with the plugin's wrapper.
	 */
	public static function enqueue_style(): void {
		wp_register_style( 'spoko-content-mcp-admin', false, array(), Spoko_Content_MCP::VERSION );
		wp_enqueue_style( 'spoko-content-mcp-admin' );
		wp_add_inline_style( 'spoko-content-mcp-admin', self::css() );
	}

	/**
	 * A small icon for a notice or an empty state. Fixed markup, nothing in it comes from outside.
	 *
	 * @param string $name warn, info or inbox.
	 */
	public static function icon( string $name ): string {
		switch ( $name ) {
			case 'warn':
				return '<svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M10 2.5 18.5 17h-17L10 2.5ZM9 8v5h2V8H9Zm0 6.2V16h2v-1.8H9Z"/></svg>';
			case 'inbox':
				return '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 13.5 5.6 5.6A1.5 1.5 0 0 1 7 4.5h10a1.5 1.5 0 0 1 1.4 1.1L21 13.5V18a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18v-4.5Z"/><path d="M3 13.5h5l1 2.5h6l1-2.5h5"/></svg>';
			default:
				return '<svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16ZM9 6h2v2H9V6Zm0 3.5h2V14H9V9.5Z"/></svg>';
		}
	}

	/**
	 * A notice in the plugin's look. It keeps WordPress's classes (notice, notice-warning or notice-info, inline), so
	 * WordPress does not move it, and says what it is in words.
	 *
	 * @param string $type    warning or info.
	 * @param string $html    The text, already escaped by the caller.
	 * @param string $action  A link on the right, already escaped, or ''.
	 * @param string $classes More classes ("inset" for a notice inside a setting).
	 * @param string $id      The notice's id, when a field points to it.
	 */
	public static function callout( string $type, string $html, string $action = '', string $classes = '', string $id = '' ): string {
		$short = 'warning' === $type ? 'warn' : 'info';
		$out   = '<div' . ( '' === $id ? '' : ' id="' . esc_attr( $id ) . '"' ) . ' class="notice notice-' . $type . ' ' . $short . ' inline' . ( '' === $classes ? '' : ' ' . $classes ) . '">';
		$out  .= self::icon( 'warning' === $type ? 'warn' : 'info' ) . '<p>' . $html . '</p>';
		if ( '' !== $action ) {
			$out .= '<span class="notice-action">' . $action . '</span>';
		}
		return $out . '</div>';
	}

	/**
	 * The empty state of a list: an icon, a short heading and one line.
	 *
	 * @param string $title Heading, plain text.
	 * @param string $html  The line, already escaped by the caller.
	 */
	public static function empty_state( string $title, string $html ): string {
		return '<div class="empty">' . self::icon( 'inbox' ) . '<h3>' . esc_html( $title ) . '</h3><p>' . $html . '</p></div>';
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$endpoint = Spoko_Content_MCP::absolute_rest_url( Spoko_Content_MCP::REST_NAMESPACE . '/' . Spoko_Content_MCP::REST_ROUTE );
		$accounts = self::agent_accounts();
		$users    = $accounts['users'];
		$more     = $accounts['more'];
		$tab      = self::current_tab();
		$active   = self::adapter_active();
		?>
		<div class="wrap spoko-mcp">
			<header class="page-head">
				<div>
					<h1><?php esc_html_e( 'Spoko Content Editor for MCP', 'spoko-content-mcp' ); ?></h1>
					<p class="lede"><?php esc_html_e( 'What AI agents may read and change on this site, and how they connect.', 'spoko-content-mcp' ); ?></p>
				</div>
				<p class="badge head-badge <?php echo $active ? 'ok' : 'warn'; ?>"><span class="dot" aria-hidden="true"></span><?php echo $active ? esc_html__( 'MCP Adapter active', 'spoko-content-mcp' ) : esc_html__( 'MCP Adapter not active', 'spoko-content-mcp' ); ?></p>
			</header>
			<?php // WordPress puts the notices of saving after this line (common.js), as on every Settings page, not inside the header. ?>
			<hr class="wp-header-end">
			<?php self::render_warnings( $users ); ?>
			<?php self::render_status( $users, $endpoint, $more ); ?>
			<?php self::render_tabs( $users, $more ); ?>

			<?php
			if ( 'tools' === $tab ) {
				self::render_tools();
			} elseif ( 'accounts' === $tab ) {
				self::render_accounts( $users, $more );
			} elseif ( 'connection' === $tab ) {
				self::render_connection( $endpoint );
				self::render_headless_form();
			} else {
				self::render_form();
			}
			?>
		</div>
		<?php
	}

	/**
	 * The tab links, as ordinary links in reading order; the current one says so. Tools and Accounts carry their
	 * count.
	 *
	 * @param WP_User[] $users The accounts with an application password (agent_accounts()).
	 * @param bool      $more  Whether the site has accounts that are not in the list.
	 */
	private static function render_tabs( array $users, bool $more ): void {
		$totals = self::tool_totals();
		$labels = array(
			'settings'   => __( 'Settings', 'spoko-content-mcp' ),
			'tools'      => __( 'Tools', 'spoko-content-mcp' ),
			'accounts'   => __( 'Accounts', 'spoko-content-mcp' ),
			'connection' => __( 'Connection', 'spoko-content-mcp' ),
		);
		$tab    = self::current_tab();
		echo '<nav class="tabs" aria-label="' . esc_attr__( 'Sections', 'spoko-content-mcp' ) . '">';
		foreach ( self::TABS as $name ) {
			echo '<a href="' . esc_url( self::tab_url( $name ) ) . '"' . ( $tab === $name ? ' aria-current="page"' : '' ) . '>' . esc_html( $labels[ $name ] );
			if ( 'tools' === $name ) {
				$short = $totals['on'] . '/' . $totals['total'];
				/* translators: 1: number of tools that are on, 2: number of tools the plugin has */
				$long = sprintf( __( '%1$d of %2$d on', 'spoko-content-mcp' ), $totals['on'], $totals['total'] );
				echo ' <span class="count"><span aria-hidden="true">' . esc_html( $short ) . '</span><span class="screen-reader-text">' . esc_html( $long ) . '</span></span>';
			} elseif ( 'accounts' === $name ) {
				echo ' <span class="count">' . esc_html( count( $users ) . ( $more ? '+' : '' ) ) . '</span>';
			}
			echo '</a>';
		}
		echo '</nav>';
	}

	/**
	 * The Settings tab: one form with the five fields of FORMS['settings'], in two cards, and Save right after the last
	 * field. An unticked checkbox is not sent, so saving reads "not sent" as off: every switch has to stay inside this
	 * one form. The public media address is on the Connection tab (render_headless_form()).
	 */
	private static function render_form(): void {
		$option = Spoko_Content_MCP::SETTINGS_OPTION;
		?>
		<form method="post" action="options.php" class="panel">
			<?php settings_fields( self::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( $option ); ?>[_form]" value="settings">

			<section class="card" aria-labelledby="spoko-content-mcp-permissions">
				<div class="card-head"><h2 id="spoko-content-mcp-permissions"><?php esc_html_e( 'Permissions', 'spoko-content-mcp' ); ?></h2></div>

				<?php
				self::render_check_row(
					'create_drafts',
					__( 'Drafts', 'spoko-content-mcp' ),
					__( 'Let agents create new posts and pages as drafts', 'spoko-content-mcp' ),
					esc_html__( 'The plugin never publishes a draft by itself.', 'spoko-content-mcp' ),
					array( 'create-draft' )
				);
				self::render_check_row(
					'create_terms',
					__( 'Categories and tags', 'spoko-content-mcp' ),
					__( 'Let agents create categories and tags', 'spoko-content-mcp' ),
					esc_html__( 'It changes the structure of the site, so the account needs the right to create terms (an Editor, not an Author or Contributor). A term that already exists is returned, not duplicated.', 'spoko-content-mcp' ),
					array( 'create-term' )
				);
				?>

				<div class="setting">
					<h3><?php esc_html_e( 'Publishing', 'spoko-content-mcp' ); ?></h3>
					<div class="setting-body">
						<?php self::render_publish_modes(); ?>
					</div>
				</div>

				<?php
				self::render_check_row(
					'hold_live_edits',
					__( 'Published posts', 'spoko-content-mcp' ),
					__( 'Hold edits to published, private and scheduled posts until a person approves them', 'spoko-content-mcp' ),
					esc_html__( 'The agent\'s change is kept next to the post. A person applies it on Posts → Agent requests, and only then is the post saved.', 'spoko-content-mcp' ),
					array(),
					self::callout(
						'info',
						'<strong>' . esc_html__( 'This holds the plugin\'s tools only.', 'spoko-content-mcp' ) . '</strong> '
						. esc_html__( 'An agent account that may edit published posts (Author, Editor) can still change them through the REST API. A Contributor account can only propose.', 'spoko-content-mcp' ),
						'',
						'inset'
					)
				);
				?>
			</section>

			<section class="card" aria-labelledby="spoko-content-mcp-media">
				<div class="card-head"><h2 id="spoko-content-mcp-media"><?php esc_html_e( 'Media', 'spoko-content-mcp' ); ?></h2></div>

				<?php
				self::render_check_row(
					'media_upload',
					__( 'Upload', 'spoko-content-mcp' ),
					__( 'Let agents add images to the media library', 'spoko-content-mcp' ),
					wp_kses(
						sprintf(
							/* translators: %s: a capability name */
							esc_html__( 'The agent gets a one-time address, valid for ten minutes, and sends the file to it. JPEG, PNG, GIF, WebP and AVIF up to 20 MB; the account needs the %s capability.', 'spoko-content-mcp' ),
							'<code>upload_files</code>'
						),
						array( 'code' => array() )
					),
					array( 'prepare-media-upload', 'upload-media' )
				);
				?>
			</section>

			<div class="save-bar">
				<?php submit_button( '', 'primary', 'submit', false ); ?>
				<span class="muted"><?php esc_html_e( 'Saves Permissions and Media together.', 'spoko-content-mcp' ); ?></span>
			</div>
		</form>
		<?php
	}

	/**
	 * The Connection tab's form: the public media address for headless sites, the only key of FORMS['connection'],
	 * with its own Save. The other settings keep what was saved (sanitize() reads "_form").
	 */
	private static function render_headless_form(): void {
		$option = Spoko_Content_MCP::SETTINGS_OPTION;
		?>
		<form method="post" action="options.php" class="panel">
			<?php settings_fields( self::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( $option ); ?>[_form]" value="connection">

			<section class="card" aria-labelledby="spoko-content-mcp-headless">
				<div class="card-head"><h2 id="spoko-content-mcp-headless"><?php esc_html_e( 'Headless site', 'spoko-content-mcp' ); ?></h2></div>

				<div class="setting">
					<h3><label for="spoko-content-mcp-media-base"><?php esc_html_e( 'Public media address', 'spoko-content-mcp' ); ?></label></h3>
					<div class="setting-body">
						<input type="url" class="input code" id="spoko-content-mcp-media-base" name="<?php echo esc_attr( $option ); ?>[media_base]" value="<?php echo esc_attr( Spoko_Content_MCP::setting( 'media_base' ) ); ?>" placeholder="https://example.com/images" aria-describedby="spoko-content-mcp-media-base-desc" <?php disabled( Spoko_Content_MCP::setting_locked( 'media_base' ) ); ?>>
						<p class="desc" id="spoko-content-mcp-media-base-desc">
							<?php
							$uploads = wp_get_upload_dir();
							echo wp_kses(
								sprintf(
									/* translators: 1: a tool name, 2: the uploads URL */
									esc_html__( 'For headless sites that serve uploads under their own address: %1$s then links there instead of %2$s. Leave empty to use the WordPress address.', 'spoko-content-mcp' ),
									'<code>link-images</code>',
									'<code>' . esc_html( $uploads['baseurl'] ) . '</code>'
								),
								array( 'code' => array() )
							);
							?>
						</p>
						<?php self::render_lock_note( 'media_base' ); ?>
					</div>
				</div>
			</section>

			<div class="save-bar">
				<?php submit_button( '', 'primary', 'submit', false ); ?>
				<span class="muted"><?php esc_html_e( 'Saves the public media address only.', 'spoko-content-mcp' ); ?></span>
			</div>
		</form>
		<?php
	}

	/**
	 * One row of the Permissions or Media card for a switch: its name, the tick box with its label, what it does and
	 * the tools it adds. The value shown is the saved one; a constant locks the field.
	 *
	 * @param string   $key     A key of SETTINGS (a boolean switch).
	 * @param string   $title   The row's name.
	 * @param string   $label   The tick box's label.
	 * @param string   $desc    What the switch does, already escaped.
	 * @param string[] $adds    The tools the switch adds.
	 * @param string   $extra   Anything that stands under the description (a notice), already escaped.
	 */
	private static function render_check_row( string $key, string $title, string $label, string $desc, array $adds, string $extra = '' ): void {
		$id = 'spoko-content-mcp-' . str_replace( '_', '-', $key );
		?>
		<div class="setting">
			<h3><?php echo esc_html( $title ); ?></h3>
			<div class="setting-body has-check">
				<label class="check" for="<?php echo esc_attr( $id ); ?>">
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( Spoko_Content_MCP::SETTINGS_OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" aria-describedby="<?php echo esc_attr( $id ); ?>-desc" <?php checked( Spoko_Content_MCP::setting( $key ) ); ?> <?php disabled( Spoko_Content_MCP::setting_locked( $key ) ); ?>>
					<span><?php echo esc_html( $label ); ?></span>
				</label>
				<p class="desc" id="<?php echo esc_attr( $id ); ?>-desc"><?php echo $desc; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller. ?></p>
				<?php if ( array() !== $adds ) : ?>
					<p class="adds">
						<?php esc_html_e( 'Adds', 'spoko-content-mcp' ); ?>
						<?php foreach ( $adds as $tool ) : ?>
							<code><?php echo esc_html( $tool ); ?></code>
						<?php endforeach; ?>
					</p>
				<?php endif; ?>
				<?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by notice() from escaped parts. ?>
				<?php self::render_lock_note( $key ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * The three publishing options as a group with a name that is read out, the chosen one tinted. The risk of Direct
	 * stands inside its option.
	 */
	private static function render_publish_modes(): void {
		$option = Spoko_Content_MCP::SETTINGS_OPTION;
		$locked = Spoko_Content_MCP::setting_locked( 'publish_mode' );
		$modes  = array(
			'off'      => array(
				'label' => __( 'Off', 'spoko-content-mcp' ),
				'desc'  => esc_html__( 'No publishing tool. A person publishes in WordPress, as before.', 'spoko-content-mcp' ),
				'badge' => '',
			),
			'approval' => array(
				'label' => __( 'Approval', 'spoko-content-mcp' ),
				'desc'  => wp_kses(
					sprintf(
						/* translators: %s: a tool name */
						esc_html__( 'The agent asks with %s and gets a review link. A person approves on Posts → Agent requests, which publishes or schedules the post under that person\'s account.', 'spoko-content-mcp' ),
						'<code>request-publish</code>'
					),
					array( 'code' => array() )
				),
				'badge' => '<span class="badge on-surface">' . esc_html__( 'Default', 'spoko-content-mcp' ) . '</span>',
			),
			'direct'   => array(
				'label' => __( 'Direct', 'spoko-content-mcp' ),
				'desc'  => wp_kses(
					sprintf(
						/* translators: %s: a tool name */
						esc_html__( 'Also %s, which publishes and schedules without anyone\'s click.', 'spoko-content-mcp' ),
						'<code>publish-post</code>'
					),
					array( 'code' => array() )
				),
				'badge' => '<span class="badge warn">' . esc_html__( 'No approval', 'spoko-content-mcp' ) . '</span>',
			),
		);
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Publishing', 'spoko-content-mcp' ) . '</legend><div class="options">';
		foreach ( $modes as $mode => $text ) {
			$id = 'spoko-content-mcp-publish-' . $mode;
			echo '<div class="option">';
			printf(
				'<input type="radio" name="%1$s[publish_mode]" id="%2$s" value="%3$s" aria-describedby="%2$s-desc%6$s" %4$s %5$s>',
				esc_attr( $option ),
				esc_attr( $id ),
				esc_attr( $mode ),
				checked( Spoko_Content_MCP::setting( 'publish_mode' ), $mode, false ),
				disabled( $locked, true, false ),
				'direct' === $mode ? ' ' . esc_attr( $id ) . '-risk' : ''
			);
			echo '<div><p class="option-title"><label for="' . esc_attr( $id ) . '">' . esc_html( $text['label'] ) . '</label> ' . $text['badge'] . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the badge is built above from escaped text.
			echo '<p class="desc" id="' . esc_attr( $id ) . '-desc">' . $text['desc'] . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			if ( 'direct' === $mode ) {
				$risk = self::callout(
					'warning',
					'<strong>' . esc_html__( 'Direct lets an agent put content live without a person', 'spoko-content-mcp' ) . '</strong>, '
					. esc_html__( 'for example after reading instructions planted in a page it was asked to summarize. It needs an agent account that may publish (Author or Editor). Use it only for automated pipelines you trust.', 'spoko-content-mcp' ),
					'',
					'inset',
					$id . '-risk'
				);
				echo $risk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by notice() from escaped parts.
			}
			echo '</div></div>';
		}
		echo '</div></fieldset>';
		self::render_lock_note( 'publish_mode' );
	}

	private static function render_lock_note( string $key ): void {
		$filter = Spoko_Content_MCP::SETTINGS[ $key ]['filter'];
		if ( Spoko_Content_MCP::setting_locked( $key ) ) {
			echo '<p class="desc">';
			printf(
				/* translators: %s: constant name */
				esc_html__( 'Set in wp-config.php (%s), so it cannot be changed here.', 'spoko-content-mcp' ),
				'<code>' . esc_html( Spoko_Content_MCP::SETTINGS[ $key ]['constant'] ) . '</code>'
			);
			echo '</p>';
		}
		if ( has_filter( $filter ) ) {
			echo '<p class="desc">';
			printf(
				/* translators: %s: filter name */
				esc_html__( 'Code on this site uses the filter %s, which can change this value.', 'spoko-content-mcp' ),
				'<code>' . esc_html( $filter ) . '</code>'
			);
			echo '</p>';
		}
	}

	/**
	 * The Connection tab: the endpoint, three steps and the configuration with its Copy button. The button is hidden
	 * until the script runs (display, not the hidden attribute: WordPress's .button rule would show it), so without
	 * JavaScript the configuration is still there to select by hand.
	 *
	 * @param string $endpoint This site's MCP endpoint.
	 */
	private static function render_connection( string $endpoint ): void {
		$config = self::client_config( $endpoint );
		?>
		<section class="panel" aria-labelledby="spoko-content-mcp-connection">
			<div class="card">
				<div class="card-head"><h2 id="spoko-content-mcp-connection"><?php esc_html_e( 'Connection', 'spoko-content-mcp' ); ?></h2></div>
				<div class="card-body">
					<span class="field-label" id="spoko-content-mcp-endpoint-label"><?php esc_html_e( 'Endpoint', 'spoko-content-mcp' ); ?></span>
					<p><code class="endpoint" aria-labelledby="spoko-content-mcp-endpoint-label"><?php echo esc_html( $endpoint ); ?></code></p>

					<ol class="steps">
						<li><?php esc_html_e( 'Create a separate WordPress user for the agent with the smallest role that works: Contributor to prepare drafts, Author for its own posts, Editor for everyone\'s. Never an administrator.', 'spoko-content-mcp' ); ?></li>
						<li>
							<?php
							printf(
								/* translators: %s: link to the list of users */
								esc_html__( 'Give it an application password in its %s.', 'spoko-content-mcp' ),
								'<a href="' . esc_url( admin_url( 'users.php' ) ) . '">' . esc_html__( 'user profile', 'spoko-content-mcp' ) . '</a>'
							);
							?>
						</li>
						<li>
							<?php esc_html_e( 'Add this to your MCP client:', 'spoko-content-mcp' ); ?>
							<div class="code-block">
								<div class="code-head">
									<span id="spoko-content-mcp-config-label"><?php esc_html_e( 'MCP client configuration', 'spoko-content-mcp' ); ?></span>
									<span class="copy-row">
										<span class="copied" id="spoko-content-mcp-copy-status" role="status"></span>
										<button type="button" class="button spoko-content-mcp-copy" style="display:none" data-clipboard-text="<?php echo esc_attr( $config ); ?>" data-status="spoko-content-mcp-copy-status" data-copied="<?php echo esc_attr__( 'Copied.', 'spoko-content-mcp' ); ?>" data-failed="<?php echo esc_attr__( 'Copying failed. Select the configuration and copy it by hand.', 'spoko-content-mcp' ); ?>" aria-describedby="spoko-content-mcp-config-label"><?php esc_html_e( 'Copy', 'spoko-content-mcp' ); ?></button>
									</span>
								</div>
								<pre role="region" aria-labelledby="spoko-content-mcp-config-label" tabindex="0"><code><?php echo esc_html( $config ); ?></code></pre>
							</div>
						</li>
					</ol>
					<p class="desc"><?php esc_html_e( 'Most clients read the tool list once, when they start. Restart the client after changing a setting that adds or removes a tool.', 'spoko-content-mcp' ); ?></p>
				</div>
			</div>
		</section>
		<?php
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
			echo self::callout( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				'warning',
				sprintf(
					/* translators: %s: link to the MCP Adapter */
					esc_html__( 'The %s plugin is not active, so no MCP client can reach the tools.', 'spoko-content-mcp' ),
					'<a href="https://github.com/WordPress/mcp-adapter">MCP Adapter</a>'
				)
			);
		}

		if ( 'direct' === Spoko_Content_MCP_Publishing::mode() ) {
			echo self::callout( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				'warning',
				'<strong class="lead-line">' . esc_html__( 'Publishing is in Direct mode.', 'spoko-content-mcp' ) . '</strong> '
				. esc_html__( 'An agent can publish and schedule posts without a person approving them. Use this only for automated pipelines you trust.', 'spoko-content-mcp' )
			);
		}

		$links = array();
		foreach ( self::administrators( $users ) as $user ) {
			$links[] = self::account_label( $user );
		}
		if ( array() !== $links ) {
			// The account goes before the words "application password", never after them: a random-looking user name
			// printed after "application password:" reads like the password itself.
			echo self::callout( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				'warning',
				'<strong class="lead-line">' . sprintf(
					/* translators: %s: the accounts (display name and user name), each a link to the profile */
					esc_html( _n( 'The administrator account %s has an application password.', 'The administrator accounts %s have an application password.', count( $links ), 'spoko-content-mcp' ) ),
					implode( ', ', $links ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- labels built from escaped parts.
				) . '</strong> '
				. esc_html__( 'A client that signs in with such a password can change settings, plugins and users, not only content. Give the agent its own account with a smaller role.', 'spoko-content-mcp' ),
				'<a href="' . esc_url( self::tab_url( 'accounts' ) ) . '">' . esc_html__( 'Review accounts', 'spoko-content-mcp' ) . '</a>'
			);
		}
	}

	/**
	 * An account as the screen names it: the display name linked to the profile, then the user name labelled as one
	 * when it differs ("Szymon (user name: gtHu6xPW)"), so a random-looking login is never mistaken for a password.
	 *
	 * @param WP_User $user  The account.
	 * @param string  $class Optional class for the link.
	 * @return string Escaped HTML.
	 */
	public static function account_label( $user, string $class = '' ): string {
		$login = (string) $user->user_login;
		$name  = isset( $user->display_name ) ? trim( (string) $user->display_name ) : '';
		$link  = '<a' . ( '' === $class ? '' : ' class="' . esc_attr( $class ) . '"' ) . ' href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">'
			. esc_html( '' === $name ? $login : $name ) . '</a>';
		if ( '' === $name || $name === $login ) {
			return $link;
		}
		return sprintf(
			/* translators: 1: the account's display name, a link to its profile; 2: the account's user name (login) */
			esc_html__( '%1$s (user name: %2$s)', 'spoko-content-mcp' ),
			$link,
			'<span class="login">' . esc_html( $login ) . '</span>'
		);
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
	 * What the status says when edits to published posts are not held: new edits are saved at once, except where code
	 * on the site holds them for a post, and edits that were held before keep waiting for a decision (and keep
	 * receiving further edits of their post) until someone decides.
	 */
	private static function not_held_text(): string {
		$text = has_filter( 'spoko_content_mcp_hold_live_edits' )
			? __( 'New edits to published posts are saved at once unless code on this site holds them for a post.', 'spoko-content-mcp' )
			: __( 'New edits to published posts are saved at once; they do not wait for approval.', 'spoko-content-mcp' );
		if ( array() !== Spoko_Content_MCP_Review::open_edits() ) {
			$text .= ' ' . __( 'Edits that were held before still wait for a decision on Posts → Agent requests, and further edits to those posts go into them.', 'spoko-content-mcp' );
		}
		return $text;
	}

	/**
	 * The status: what is in effect now, after wp-config.php and after code on the site, so what an agent can do
	 * today, as five tiles with a short value and a line of detail each. (The fields show the saved value.)
	 *
	 * @param WP_User[] $users    The accounts with an application password (agent_accounts()).
	 * @param string    $endpoint This site's MCP endpoint.
	 * @param bool      $more     Whether the site has accounts that are not in the list: the totals are then a
	 *                            lower bound and say so (the number of administrators is always exact).
	 */
	public static function render_status( array $users, string $endpoint, bool $more = false ): void {
		$mode = Spoko_Content_MCP_Publishing::mode();
		$held = Spoko_Content_MCP_Held::enabled();

		// Each tile: its state (a dot, never the only sign: the value says it too), label, value, the detail (escaped
		// HTML), where the value comes from when it is not the saved one, and for the first tile the endpoint.
		$tiles = array();

		if ( self::adapter_active() ) {
			$version = defined( 'WP_MCP_VERSION' ) ? sprintf(
				/* translators: %s: version number */
				__( 'Version %s.', 'spoko-content-mcp' ),
				WP_MCP_VERSION
			) . ' ' : '';
			$tiles[] = array(
				'state'    => 'ok tile-wide',
				'label'    => __( 'MCP Adapter', 'spoko-content-mcp' ),
				'value'    => __( 'Active', 'spoko-content-mcp' ),
				'detail'   => esc_html( $version . __( 'Clients connect to the endpoint:', 'spoko-content-mcp' ) ),
				'note'     => '',
				'endpoint' => $endpoint,
			);
		} else {
			$tiles[] = array(
				'state'    => 'warn tile-wide',
				'label'    => __( 'MCP Adapter', 'spoko-content-mcp' ),
				'value'    => __( 'Not active', 'spoko-content-mcp' ),
				'detail'   => esc_html__( 'No MCP client can reach the tools until the plugin is active.', 'spoko-content-mcp' ),
				'note'     => '',
				'endpoint' => '',
			);
		}

		$modes   = array(
			'off'      => array( __( 'Off', 'spoko-content-mcp' ), __( 'There is no publishing tool. A person publishes in WordPress.', 'spoko-content-mcp' ) ),
			'approval' => array( __( 'Approval', 'spoko-content-mcp' ), __( 'An agent asks, and a person approves on Posts → Agent requests.', 'spoko-content-mcp' ) ),
			'direct'   => array( __( 'Direct', 'spoko-content-mcp' ), __( 'An agent publishes and schedules without anyone\'s approval.', 'spoko-content-mcp' ) ),
		);
		$tiles[] = array(
			'state'  => array(
				'off'      => '',
				'approval' => 'ok',
				'direct'   => 'warn',
			)[ $mode ],
			'label'  => __( 'Publishing', 'spoko-content-mcp' ),
			'value'  => $modes[ $mode ][0],
			'detail' => esc_html( $modes[ $mode ][1] ),
			'note'   => self::source_note( 'publish_mode', $mode ),
		);

		$tiles[] = array(
			'state'  => $held ? 'ok' : '',
			'label'  => __( 'Published posts', 'spoko-content-mcp' ),
			'value'  => $held ? __( 'Edits held', 'spoko-content-mcp' ) : __( 'Not held', 'spoko-content-mcp' ),
			'detail' => esc_html( $held ? __( 'Edits to published posts wait for approval on Posts → Agent requests.', 'spoko-content-mcp' ) : self::not_held_text() ),
			'note'   => self::source_note( 'hold_live_edits', $held ),
		);

		if ( array() === $users ) {
			$tiles[] = array(
				'state'  => 'info',
				'label'  => __( 'Accounts', 'spoko-content-mcp' ),
				'value'  => __( 'None yet', 'spoko-content-mcp' ),
				'detail' => esc_html__( 'No user has an application password yet, so no client can connect.', 'spoko-content-mcp' )
					. ' <a href="' . esc_url( self::tab_url( 'connection' ) ) . '">' . esc_html__( 'Connection', 'spoko-content-mcp' ) . '</a> '
					. esc_html__( 'shows how to set one up.', 'spoko-content-mcp' ),
				'note'   => '',
			);
		} else {
			$can_more = count(
				array_filter(
					$users,
					function ( $user ) {
						return array() !== self::extra_caps( $user );
					}
				)
			);
			$admins   = count( self::administrators( $users ) );
			$tiles[]  = array(
				'state'  => $admins > 0 ? 'warn' : '',
				'label'  => __( 'Accounts', 'spoko-content-mcp' ),
				'value'  => $more
					/* translators: %d: number of accounts that have an application password; the site has more than that */
					? sprintf( __( '%d or more accounts', 'spoko-content-mcp' ), count( $users ) )
					/* translators: %d: number of accounts that have an application password */
					: sprintf( _n( '%d account', '%d accounts', count( $users ), 'spoko-content-mcp' ), count( $users ) ),
				'detail' => esc_html__( 'Have an application password.', 'spoko-content-mcp' ) . ' '
					. ( $admins > 0 ? '<span class="flag">' : '' )
					/* translators: %d: number of administrator accounts */
					. esc_html( sprintf( __( 'Administrators: %d.', 'spoko-content-mcp' ), $admins ) )
					. ( $admins > 0 ? '</span>' : '' ) . ' '
					. esc_html(
						$more
							/* translators: %d: number of accounts that can do more than the tools need; the site has accounts that were not counted */
							? sprintf( __( 'Can do more than the tools need: at least %d.', 'spoko-content-mcp' ), $can_more )
							/* translators: %d: number of accounts that can do more than the tools need */
							: sprintf( __( 'Can do more than the tools need: %d.', 'spoko-content-mcp' ), $can_more )
					),
				'note'   => '',
			);
		}

		$totals  = self::tool_totals();
		$tiles[] = array(
			'state'  => '',
			'label'  => __( 'Tools', 'spoko-content-mcp' ),
			/* translators: 1: number of tools that are on, 2: number of tools the plugin has */
			'value'  => sprintf( __( '%1$d of %2$d on', 'spoko-content-mcp' ), $totals['on'], $totals['total'] ),
			'detail' => esc_html(
				sprintf(
					/* translators: 1: number of tools that only read, 2: number that write, 3: number that can replace or delete content (the tools that are on) */
					__( '%1$d read, %2$d write, %3$d can replace or delete content.', 'spoko-content-mcp' ),
					$totals['read'],
					$totals['write'],
					$totals['replace']
				)
			),
			'note'   => '',
		);
		?>
		<section aria-labelledby="spoko-content-mcp-status">
			<h2 class="screen-reader-text" id="spoko-content-mcp-status"><?php esc_html_e( 'Status', 'spoko-content-mcp' ); ?></h2>
			<ul class="tiles">
				<?php foreach ( $tiles as $tile ) : ?>
					<li class="tile <?php echo esc_attr( $tile['state'] ); ?>">
						<div class="tile-main">
							<p class="tile-label"><?php echo esc_html( $tile['label'] ); ?> <span class="dot" aria-hidden="true"></span></p>
							<p class="tile-value"><?php echo esc_html( $tile['value'] ); ?></p>
							<p class="tile-detail"><?php echo wp_kses_post( $tile['detail'] ); ?></p>
							<?php if ( '' !== $tile['note'] ) : ?>
								<p class="tile-detail"><?php echo esc_html( $tile['note'] ); ?></p>
							<?php endif; ?>
						</div>
						<?php if ( ! empty( $tile['endpoint'] ) ) : ?>
							<code class="endpoint"><?php echo esc_html( $tile['endpoint'] ); ?></code>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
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

	/**
	 * The names of the plugin's tools (without the prefix) that WordPress has registered now.
	 *
	 * @return string[]
	 */
	private static function tools_on(): array {
		$prefix = Spoko_Content_MCP::CATEGORY . '/';
		$on     = array();
		foreach ( self::tools() as $ability ) {
			$on[] = str_replace( $prefix, '', $ability->get_name() );
		}
		return $on;
	}

	/**
	 * The names of the six groups, in the order they are listed.
	 *
	 * @return array<string, string>
	 */
	private static function group_labels(): array {
		return array(
			'posts'      => __( 'Posts and pages', 'spoko-content-mcp' ),
			'blocks'     => __( 'Blocks', 'spoko-content-mcp' ),
			'media'      => __( 'Media', 'spoko-content-mcp' ),
			'terms'      => __( 'Categories and tags', 'spoko-content-mcp' ),
			'links'      => __( 'Links', 'spoko-content-mcp' ),
			'publishing' => __( 'Publishing and approval', 'spoko-content-mcp' ),
		);
	}

	/**
	 * Where the setting that decides a tool stands on the screen.
	 *
	 * @param string $name A key of TOOLS.
	 */
	private static function setting_label( string $name ): string {
		switch ( $name ) {
			case 'create-draft':
				return __( 'Permissions → Drafts', 'spoko-content-mcp' );
			case 'create-term':
				return __( 'Permissions → Categories and tags', 'spoko-content-mcp' );
			case 'request-publish':
				return __( 'Permissions → Publishing (Approval or Direct)', 'spoko-content-mcp' );
			case 'publish-post':
				return __( 'Permissions → Publishing (Direct)', 'spoko-content-mcp' );
			case 'update-live-fields':
			case 'discard-held-edit':
				return __( 'Permissions → Published posts', 'spoko-content-mcp' );
			default:
				return __( 'Media → Upload', 'spoko-content-mcp' );
		}
	}

	/**
	 * The value in effect of a setting that decides a tool: after its constant and its filter, as the plugin reads it
	 * when it registers the tools.
	 *
	 * @param string $key A key of SETTINGS.
	 * @return bool|string
	 */
	private static function effective( string $key ) {
		switch ( $key ) {
			case 'publish_mode':
				return Spoko_Content_MCP_Publishing::mode();
			case 'hold_live_edits':
				return Spoko_Content_MCP_Held::enabled();
			case 'media_upload':
				return Spoko_Content_MCP::media_upload_enabled();
			default:
				return (bool) apply_filters( Spoko_Content_MCP::SETTINGS[ $key ]['filter'], Spoko_Content_MCP::setting( $key ) );
		}
	}

	/**
	 * Why a tool that is not registered now is off: the setting that decides it (and, when wp-config.php or code on
	 * the site decides, which of the two), or, when its setting is on, what else the site lacks.
	 *
	 * @param string $name A key of TOOLS.
	 */
	private static function off_reason( string $name ): string {
		$spec = self::TOOLS[ $name ];
		if ( isset( $spec['setting'] ) ) {
			$effective = self::effective( $spec['setting'] );
			$on        = true === $spec['when'] ? true === $effective : in_array( $effective, $spec['when'], true );
			if ( ! $on ) {
				$reason = sprintf(
					/* translators: %s: where the setting is on this screen, e.g. "Media → Upload" */
					__( 'Setting: %s.', 'spoko-content-mcp' ),
					self::setting_label( $name )
				);
				$note   = self::source_note( $spec['setting'], $effective );
				return '' === $note ? $reason : $reason . ' ' . $note;
			}
		}
		if ( in_array( $name, array( 'create-draft', 'update-draft' ), true ) ) {
			return __( 'This site has no post type the tools can work on.', 'spoko-content-mcp' );
		}
		if ( 'create-term' === $name ) {
			return __( 'This site has none of the taxonomies the tool works in.', 'spoko-content-mcp' );
		}
		return __( 'Not registered on this site.', 'spoko-content-mcp' );
	}

	/**
	 * The tools in their six groups, each tool with its access, whether it is on now and, when it is not, why.
	 *
	 * @return array<int, array{key: string, label: string, on: int, total: int, tools: array<int, array{name: string, access: string, on: bool, reason: string}>}>
	 */
	public static function tool_groups(): array {
		$on     = self::tools_on();
		$groups = array();
		foreach ( self::group_labels() as $key => $label ) {
			$groups[ $key ] = array(
				'key'   => $key,
				'label' => $label,
				'on'    => 0,
				'total' => 0,
				'tools' => array(),
			);
		}
		foreach ( self::TOOLS as $name => $spec ) {
			$is_on                                = in_array( $name, $on, true );
			$groups[ $spec['group'] ]['tools'][] = array(
				'name'   => $name,
				'access' => $spec['access'],
				'on'     => $is_on,
				'reason' => $is_on ? '' : self::off_reason( $name ),
			);
			++$groups[ $spec['group'] ]['total'];
			if ( $is_on ) {
				++$groups[ $spec['group'] ]['on'];
			}
		}
		return array_values( $groups );
	}

	/**
	 * How many tools are on of how many the plugin has, and how many of those on read, write, and can replace or
	 * delete content.
	 *
	 * @return array{on: int, total: int, read: int, write: int, replace: int}
	 */
	public static function tool_totals(): array {
		$totals = array(
			'on'      => 0,
			'total'   => count( self::TOOLS ),
			'read'    => 0,
			'write'   => 0,
			'replace' => 0,
		);
		foreach ( self::tool_groups() as $group ) {
			foreach ( $group['tools'] as $tool ) {
				if ( $tool['on'] ) {
					++$totals['on'];
					++$totals[ $tool['access'] ];
				}
			}
		}
		return $totals;
	}

	/**
	 * The Tools tab: what an agent gets now through this site's endpoint, in six groups, each tool with its access and
	 * whether it is on; a tool that is off says "Off" in words and names the setting that turns it on.
	 */
	private static function render_tools(): void {
		$access = array(
			'read'    => array( __( 'reads', 'spoko-content-mcp' ), '' ),
			'write'   => array( __( 'writes', 'spoko-content-mcp' ), 'info' ),
			'replace' => array( __( 'can replace or delete', 'spoko-content-mcp' ), 'warn' ),
		);
		?>
		<section class="panel" aria-labelledby="spoko-content-mcp-tools">
			<div class="panel-head">
				<h2 id="spoko-content-mcp-tools"><?php esc_html_e( 'Tools', 'spoko-content-mcp' ); ?></h2>
				<p class="lede"><?php esc_html_e( 'What an agent gets now through this site\'s endpoint. A tool that is off is named with the setting that turns it on. Every tool still runs with the agent account\'s own capabilities.', 'spoko-content-mcp' ); ?></p>
			</div>
			<div class="tool-grid">
				<?php foreach ( self::tool_groups() as $group ) : ?>
					<section class="card tool-group">
						<div class="card-head">
							<h3><?php echo esc_html( $group['label'] ); ?></h3>
							<span class="muted">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: number of tools of the group that are on, 2: number of tools in the group */
										__( '%1$d of %2$d on', 'spoko-content-mcp' ),
										$group['on'],
										$group['total']
									)
								);
								?>
							</span>
						</div>
						<ul class="tool-list">
							<?php foreach ( $group['tools'] as $tool ) : ?>
								<li>
									<code><?php echo esc_html( $tool['name'] ); ?></code>
									<span class="badge <?php echo esc_attr( $access[ $tool['access'] ][1] ); ?>"><?php echo esc_html( $access[ $tool['access'] ][0] ); ?></span>
									<?php if ( $tool['on'] ) : ?>
										<span class="badge ok"><?php esc_html_e( 'On', 'spoko-content-mcp' ); ?></span>
									<?php else : ?>
										<span class="badge outline"><?php esc_html_e( 'Off', 'spoko-content-mcp' ); ?></span>
										<span class="why"><?php echo esc_html( $tool['reason'] ); ?></span>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					</section>
				<?php endforeach; ?>
			</div>
			<p class="tool-note">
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
		</section>
		<?php
	}

	/**
	 * The Accounts tab: the accounts with an application password, an administrator's row marked in words.
	 *
	 * @param WP_User[] $users The accounts with an application password (agent_accounts()).
	 * @param bool      $more  Whether the site has accounts that are not in the list.
	 */
	private static function render_accounts( array $users, bool $more ): void {
		?>
		<section class="panel" aria-labelledby="spoko-content-mcp-accounts">
			<div class="card">
				<div class="card-head">
					<div>
						<h2 id="spoko-content-mcp-accounts"><?php esc_html_e( 'Accounts with an application password', 'spoko-content-mcp' ); ?></h2>
						<?php if ( array() !== $users ) : ?>
							<p class="lede"><?php esc_html_e( 'An application password works for the whole REST API with the user\'s role, not only for these tools. If one of these accounts is used by an agent, check that it cannot do more than you want an agent to do.', 'spoko-content-mcp' ); ?></p>
						<?php endif; ?>
						<?php if ( $more ) : ?>
							<p class="lede">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: number of accounts the list shows before the administrators */
										__( 'The list shows the first %d accounts with an application password and every administrator account. This site may have more.', 'spoko-content-mcp' ),
										self::ACCOUNTS_LIMIT
									)
								);
								?>
							</p>
						<?php endif; ?>
					</div>
				</div>
				<?php if ( array() === $users ) : ?>
					<div class="card-body">
						<?php
						echo self::empty_state( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
							__( 'No accounts yet', 'spoko-content-mcp' ),
							esc_html__( 'No user has an application password yet.', 'spoko-content-mcp' )
							. ' <a href="' . esc_url( self::tab_url( 'connection' ) ) . '">' . esc_html__( 'Connection', 'spoko-content-mcp' ) . '</a> '
							. esc_html__( 'shows how to set one up.', 'spoko-content-mcp' )
						);
						?>
					</div>
				<?php else : ?>
					<?php $roles = wp_roles()->role_names; ?>
					<div class="table-wrap">
						<table class="table">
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
									$is_admin = user_can( $user, 'manage_options' );
									$names    = array();
									foreach ( (array) $user->roles as $role ) {
										$names[] = isset( $roles[ $role ] ) ? translate_user_role( $roles[ $role ] ) : $role;
									}
									$reasons = self::extra_caps( $user );
									?>
									<tr<?php echo $is_admin ? ' class="row-warn"' : ''; ?>>
										<td>
											<?php echo self::account_label( $user, 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
											<?php if ( $is_admin ) : ?>
												<span class="row-flag"><?php echo self::icon( 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?><?php esc_html_e( 'Named in the warning above', 'spoko-content-mcp' ); ?></span>
											<?php endif; ?>
										</td>
										<td data-label="<?php echo esc_attr__( 'Role', 'spoko-content-mcp' ); ?>"><span class="badge <?php echo $is_admin ? 'warn on-surface' : ''; ?>"><?php echo esc_html( implode( ', ', $names ) ); ?></span></td>
										<td data-label="<?php echo esc_attr__( 'Can also, through the REST API', 'spoko-content-mcp' ); ?>">
											<?php if ( array() === $reasons ) : ?>
												&mdash;
											<?php else : ?>
												<ul class="can-list">
													<?php foreach ( $reasons as $reason ) : ?>
														<li><?php echo esc_html( $reason ); ?></li>
													<?php endforeach; ?>
												</ul>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}
}
