<?php
/**
 * Tests for the HTML an agent may write as a user with unfiltered_html (embeds, PDFs, inline SVG), with
 * WordPress's own kses, HTML API and URL functions (no database needed).
 *
 * Run: php tests/agent-html.php /path/to/wordpress spoko-content-mcp.php
 */

define( 'ABSPATH', rtrim( $argv[1], '/\\' ) . '/' );
define( 'WPINC', 'wp-includes' );
// WordPress's own filtering code, loaded without a database: hooks, formatting, kses, URL parsing, HTML API.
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
foreach ( array( 'compat', 'load', 'plugin', 'utf8', 'formatting', 'kses', 'http', 'html-api/html5-named-character-references' ) as $file ) {
	if ( is_readable( ABSPATH . WPINC . "/$file.php" ) ) {
		require_once ABSPATH . WPINC . "/$file.php";
	}
}
// The rest of WordPress this needs, as a site at https://site.example with its media on the same host.
function get_option( $name ) { return 'blog_charset' === $name ? 'UTF-8' : false; }
function home_url( $path = '' ) { return 'https://site.example' . $path; }
function wp_get_upload_dir() { return array( 'baseurl' => 'https://site.example/wp-content/uploads' ); }
function wp_upload_dir() { return array( 'url' => 'https://site.example/wp-content/uploads/2026/12', 'baseurl' => 'https://site.example/wp-content/uploads' ); }
function wp_allowed_protocols() { return array( 'http', 'https', 'ftp', 'ftps', 'mailto', 'news', 'irc', 'irc6', 'ircs', 'gopher', 'nntp', 'feed', 'telnet', 'mms', 'rtsp', 'sms', 'svn', 'tel', 'fax', 'xmpp', 'webcal', 'urn' ); }
function current_user_can( $cap ) { return 'unfiltered_html' === $cap ? $GLOBALS['unfiltered_html'] : true; }
// Declared only when the WordPress files above do not (conditional, so PHP does not hoist them over the core ones).
if ( ! function_exists( 'wp_normalize_path' ) ) {
	function wp_normalize_path( $p ) { return str_replace( '\\', '/', $p ); }
}
if ( ! function_exists( '_doing_it_wrong' ) ) {
	function _doing_it_wrong() {}
}
if ( ! function_exists( '__' ) ) {
	function __( $t ) { return $t; }
}
define( 'WP_PLUGIN_DIR', dirname( __DIR__, 2 ) );
define( 'WPMU_PLUGIN_DIR', WP_PLUGIN_DIR . '/mu' );
$GLOBALS['wp_plugin_paths'] = array();
class WP_Post { public $ID = 1; }
require $argv[2];

$pass = 0;
$fail = 0;
function check( $name, $ok ) {
	global $pass, $fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$ok ? $pass++ : $fail++;
}
function filter_as( $markup, $unfiltered_html = true ) {
	$GLOBALS['unfiltered_html'] = $unfiltered_html;
	$m = new ReflectionMethod( 'Spoko_Content_MCP', 'filter_agent_markup' );
	return $m->invoke( null, $markup, new WP_Post() );
}

$own_pdf = wp_get_upload_dir()['baseurl'] . '/2026/11/cennik.pdf';
// Each entry: markup, and text the filtered markup must still contain (its address or drawing).
$keep = array(
	'YouTube'           => array( '<iframe width="560" height="315" src="https://www.youtube.com/embed/abc123" title="Film" allow="autoplay; encrypted-media" allowfullscreen></iframe>', 'src="https://www.youtube.com/embed/abc123"' ),
	'YouTube nocookie'  => array( '<iframe src="https://www.youtube-nocookie.com/embed/abc123"></iframe>', 'youtube-nocookie.com/embed/abc123' ),
	'Vimeo'             => array( '<iframe src="https://player.vimeo.com/video/76979871?h=8272103f6e" width="640" height="360" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>', 'player.vimeo.com/video/76979871' ),
	'Google Maps'       => array( '<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12" width="600" height="450" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>', 'google.com/maps/embed' ),
	'Drive PDF'         => array( '<iframe src="https://drive.google.com/file/d/1AbC/preview" width="640" height="480"></iframe>', 'drive.google.com/file/d/1AbC' ),
	'own PDF iframe'    => array( '<iframe src="' . $own_pdf . '" width="100%" height="600"></iframe>', 'src="' . $own_pdf . '"' ),
	'public base PDF'   => array( '<iframe src="https://cdn.example.com/images/2026/11/cennik.pdf"></iframe>', 'cdn.example.com/images/2026/11/cennik.pdf' ),
	'media alias PDF'   => array( '<iframe src="http://old.example.net/uploads/cennik.pdf"></iframe>', 'old.example.net/uploads/cennik.pdf' ),
	'File block PDF'    => array( '<!-- wp:file {"id":5,"href":"' . $own_pdf . '","displayPreview":true} --><div class="wp-block-file"><object class="wp-block-file__embed" data="' . $own_pdf . '" type="application/pdf" style="width:100%;height:600px" aria-label="Embed of cennik."></object><a id="wp-block-file--media-1" href="' . $own_pdf . '">cennik</a></div><!-- /wp:file -->', 'class="wp-block-file__embed" data="' . $own_pdf . '" type="application/pdf" style="width:100%;height:600px" aria-label="Embed of cennik."' ),
);
add_filter( 'spoko_content_mcp_media_base', function () { return 'https://cdn.example.com/images/'; } );
add_filter( 'spoko_content_mcp_media_aliases', function ( $bases ) { $bases[] = 'https://old.example.net/uploads'; return $bases; } );
foreach ( $keep as $name => list( $html, $needle ) ) {
	check( "kept: $name", false !== strpos( filter_as( $html ), $needle ) );
}

// SVG comes back byte for byte: WordPress 7.x kses writes attribute names in lowercase (viewbox), and the plugin
// gives the SVG ones their camelCase back. Look-alike names in text, values, block comments or HTML stay.
$unchanged = array(
	'SVG icon'         => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2L2 22h20z"></path><circle cx="12" cy="17" r="1"></circle></svg>',
	'SVG gradient'     => '<svg viewBox="0 0 10 10" preserveAspectRatio="xMidYMid meet"><defs><linearGradient id="g" x1="0" x2="1" gradientUnits="userSpaceOnUse" gradientTransform="rotate(90)"><stop offset="0" stop-color="#fff"></stop></linearGradient><clipPath id="c" clipPathUnits="objectBoundingBox"><rect width="1" height="1"></rect></clipPath></defs><path d="M0 0h10" pathLength="1"></path><rect width="10" height="10" fill="url(#g)"></rect></svg>',
	'SVG in a block'   => '<!-- wp:html {"note":"a viewbox=b"} --><svg viewBox="0 0 1 1" aria-label="viewbox=x"><title>viewbox="y"</title></svg><!-- /wp:html -->',
	'SVG then HTML'    => '<svg viewBox="0 0 1 1"><path d="M0 0"></path></svg><p class="viewbox">text</p><svg viewBox="0 0 2 2"></svg>',
);
foreach ( $unchanged as $name => $html ) {
	check( "unchanged: $name", filter_as( $html ) === $html );
}

$drop = array(
	'iframe other host'      => array( '<iframe src="https://evil.example/x"></iframe>', 'evil.example' ),
	'iframe lookalike host'  => array( '<iframe src="https://youtube.com.evil.example/embed/x"></iframe>', 'evil.example' ),
	'iframe suffix host'     => array( '<iframe src="https://notyoutube.com/embed/x"></iframe>', 'notyoutube' ),
	'iframe http YouTube'    => array( '<iframe src="http://www.youtube.com/embed/x"></iframe>', 'youtube' ),
	'iframe YouTube watch'   => array( '<iframe src="https://www.youtube.com/watch?v=x"></iframe>', 'youtube' ),
	'iframe dot segments'    => array( '<iframe src="https://www.youtube.com/embed/../redirect?q=x"></iframe>', 'redirect' ),
	'iframe userinfo'        => array( '<iframe src="https://www.youtube.com@evil.example/embed/x"></iframe>', 'evil.example' ),
	'iframe javascript'      => array( '<iframe src="javascript:alert(1)"></iframe>', 'alert' ),
	'iframe srcdoc'          => array( '<iframe srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;"></iframe>', 'srcdoc' ),
	'iframe onload'          => array( '<iframe src="https://www.youtube.com/embed/x" onload="alert(1)"></iframe>', 'onload' ),
	'own page in iframe'     => array( '<iframe src="' . home_url( '/wp-admin/' ) . '"></iframe>', 'wp-admin' ),
	'object other host pdf'  => array( '<object data="https://evil.example/x.pdf" type="application/pdf"></object>', 'evil.example' ),
	'object own html'        => array( '<object data="' . home_url( '/x.html' ) . '" type="text/html"></object>', 'x.html' ),
	'object own pdf no type' => array( '<object data="' . $own_pdf . '"></object>', 'cennik' ),
	'public base, not a PDF' => array( '<iframe src="https://cdn.example.com/images/page.html"></iframe>', 'cdn.example.com' ),
	'PDF on another host'    => array( '<iframe src="https://evil.example/cennik.pdf"></iframe>', 'evil.example' ),
	'object YouTube'         => array( '<object data="https://www.youtube.com/embed/x" type="application/pdf"></object>', 'youtube' ),
	'embed tag'              => array( '<embed src="' . $own_pdf . '">', '<embed' ),
	'SVG script'             => array( '<svg><script>alert(1)</script></svg>', '<script' ),
	'SVG onload'             => array( '<svg onload="alert(1)"><path d="M0 0"></path></svg>', 'onload' ),
	'SVG use href'           => array( '<svg><use href="https://evil.example/s.svg#x"></use></svg>', 'evil.example' ),
	'SVG a xlink'            => array( '<svg><a xlink:href="javascript:alert(1)"><text>x</text></a></svg>', 'javascript' ),
	'SVG animate'            => array( '<svg><animate attributeName="href" values="javascript:alert(1)"></animate></svg>', 'javascript' ),
	'SVG foreignObject'      => array( '<svg><foreignObject><iframe src="https://evil.example"></iframe></foreignObject></svg>', 'evil.example' ),
	'SVG image'              => array( '<svg><image href="https://evil.example/x.png"></image></svg>', 'evil.example' ),
	'script'                 => array( '<script>alert(1)</script><p>kept</p>', '<script' ),
);
foreach ( $drop as $name => list( $html, $needle ) ) {
	$out = filter_as( $html );
	check( "dropped: $name", false === stripos( $out, $needle ) );
}

// Without unfiltered_html: the plain post rules (WordPress strips iframes on save for these users anyway).
check( 'no unfiltered_html: iframe removed as for Authors', false === strpos( filter_as( $keep['Vimeo'][0], false ), 'vimeo' ) );

// keeping_embeds(): embeds the post already has survive WordPress's filter of the whole post; new addresses do not.
$off_host = '<object class="wp-block-file__embed" data="https://img.example/a.pdf" type="application/pdf" style="width:100%;height:600px" aria-label="A"></object>';
$frame    = '<iframe src="https://old.example/w?a=1&amp;b=2" width="300" sandbox="allow-scripts"></iframe>';
$has      = $off_host . $frame;
$keeping  = function ( $post, $html, $unfiltered_html = false ) {
	return Spoko_Content_MCP::keeping_embeds( $post, function () use ( $html, $unfiltered_html ) { return filter_as( $html, $unfiltered_html ); } );
};
check( 'core alone empties a PDF preview on another host', '<object></object>' === filter_as( $off_host, false ) );
check( 'existing PDF preview kept, with its attributes', false !== strpos( $out = $keeping( $has, $has ), 'data="https://img.example/a.pdf"' ) && false !== strpos( $out, 'application/pdf' ) && false !== strpos( $out, 'aria-label="A"' ) );
check( 'existing iframe kept, its address with & and its sandbox too', false !== strpos( $out, 'https://old.example/w?a=1&amp;b=2' ) && false !== strpos( $out, 'sandbox="allow-scripts"' ) );
check( 'a new PDF address is still removed', false === strpos( $keeping( $has, str_replace( 'a.pdf', 'b.pdf', $has ) ), 'b.pdf' ) );
check( 'a new iframe address is still removed', false === strpos( $keeping( $has, '<iframe src="https://evil.example/"></iframe>' ), 'evil.example' ) );
check( 'an existing object may not become another type', false === strpos( $keeping( $has, str_replace( 'application/pdf', 'text/html', $off_host ) ), 'img.example' ) );
check( 'srcdoc and event handlers never', false === strpos( $out = $keeping( $has, str_replace( '<iframe', '<iframe srcdoc="x" onload="y()"', $frame ) ), 'srcdoc' ) && false === strpos( $out, 'onload' ) );
check( 'an address that is only text in the post does not count', false === strpos( $keeping( '<p>https://evil.example/ &lt;iframe</p>' . $off_host, '<iframe src="https://evil.example/"></iframe>' ), 'evil.example' ) );
check( 'a javascript: address in the post does not count', false === strpos( $keeping( '<iframe src="javascript:alert(1)"></iframe>', '<iframe src="javascript:alert(1)"></iframe>' ), 'javascript' ) );
check( 'with unfiltered_html: the embed list still works, the known address too', false !== strpos( $keeping( $has, $keep['Vimeo'][0], true ), 'vimeo' ) && false !== strpos( $keeping( $has, $frame, true ), 'old.example' ) );
check( 'the site\'s own PDFs still work', false !== strpos( $keeping( $has, str_replace( 'https://img.example/a.pdf', $own_pdf, $off_host ) ), $own_pdf ) );
check( 'nothing stays allowed afterwards', '<object></object>' === filter_as( $off_host, false ) );

// Markup without embeds comes back exactly as wp_kses() returns it.
$para = "<!-- wp:paragraph -->\n<p>Plain <strong>text</strong></p>\n<!-- /wp:paragraph -->";
check( 'plain block unchanged', filter_as( $para ) === $para );

// The filters: a site adds a host and removes a tag.
add_filter( 'spoko_content_mcp_embed_hosts', function ( $e ) { $e[] = 'embed.example.org/widget/'; return $e; } );
check( 'filter: added host kept', false !== strpos( filter_as( '<iframe src="https://embed.example.org/widget/1"></iframe>' ), 'embed.example.org' ) );
add_filter( 'spoko_content_mcp_allowed_html', function ( $t ) { unset( $t['svg'] ); return $t; } );
check( 'filter: svg removed from the list', false === strpos( filter_as( $unchanged['SVG icon'] ), '<svg' ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
