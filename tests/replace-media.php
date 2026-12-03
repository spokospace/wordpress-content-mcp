<?php
// Harness for Spoko_Content_MCP::replace_media using WordPress's real block parser/serializer.
// argv[1] = WordPress root, argv[2] = plugin file.
define( 'ABSPATH', $argv[1] . '/' );
define( 'WPINC', 'wp-includes' );
$GLOBALS['filters'] = array();
function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ]( $value, ...$args ) : $value; }
function add_action() {}
function add_filter() {}
function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
function is_admin() { return false; }
function do_action() {}
function esc_url( $u ) { return $u; }
function esc_url_raw( $url, $protocols = null ) {
	if ( null !== $protocols && preg_match( '#^([^:/?\#]+):#', $url, $m ) && ! in_array( strtolower( $m[1] ), $protocols, true ) ) {
		return '';
	}
	return $url;
}
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_slash( $s ) { return $s; }
$GLOBALS['can'] = true;
function current_user_can() { return $GLOBALS['can']; }
function _deprecated_function() {}
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
class WP_Error { public $code; public $message; function __construct( $c, $m ) { $this->code = $c; $this->message = $m; } }
class WP_Post { public $ID; public $post_type = 'post'; public $post_status = 'publish'; public $post_content = ''; public $post_parent = 0; }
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
require ABSPATH . WPINC . '/compat.php';
require ABSPATH . WPINC . '/class-wp-block-parser-block.php';
require ABSPATH . WPINC . '/class-wp-block-parser-frame.php';
require ABSPATH . WPINC . '/class-wp-block-parser.php';
require ABSPATH . WPINC . '/blocks.php';

$GLOBALS['posts'] = array();
$GLOBALS['saved'] = array();
function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
// No post here has an edit held for approval (held.php).
function get_post_meta( $id, $key, $single = false ) { return ''; }
function wp_update_post( $arr ) { $GLOBALS['posts'][ $arr['ID'] ]->post_content = $arr['post_content']; $GLOBALS['saved'][] = $arr['ID']; return $arr['ID']; }
function wp_get_post_revisions() { return array( 999 => true ); }
function kses_init_filters() {}
function kses_init() {}
function wp_cache_delete() {}
function wp_generate_uuid4() { return 'uuid'; }
$GLOBALS['wpdb'] = new class() {
	public $options = 'wp_options';
	private $args   = array();
	private $token  = null;
	public function prepare( $query, ...$args ) { $this->args = $args; return $query; }
	public function query( $query ) {
		if ( 0 === strpos( $query, 'INSERT' ) ) {
			$this->token = $this->args[1];
		}
		if ( 0 === strpos( $query, 'UPDATE' ) ) {
			$this->token = $this->args[0];
		}
		return 1;
	}
	public function get_var() { return $this->token; }
	public function suppress_errors( $on = true ) { return false; }
};
function wp_get_upload_dir() { return array( 'baseurl' => 'http://cms.example.com/images' ); }

// The media library: duplicate copies (2026/10) made by an import plugin, and their originals.
$GLOBALS['meta'] = array(
	// Copy of a resized original: its own full file is 1200x2133, with smaller sizes of its own.
	32209 => array( 'file' => '2026/10/rosette-1-1200x2133.jpg', 'width' => 1200, 'height' => 2133, 'sizes' => array( 'medium' => array( 'file' => 'rosette-1-1200x2133-300x533.jpg', 'width' => 300, 'height' => 533 ) ) ),
	// The original: a big upload, scaled, with a size of the same dimensions as the copy.
	21621 => array( 'file' => '2023/08/rosette-1-scaled.jpg', 'width' => 2160, 'height' => 3840, 'original_image' => 'rosette-1.jpg', 'sizes' => array(
		'thumbnail'      => array( 'file' => 'rosette-1-150x150.jpg', 'width' => 150, 'height' => 150 ),
		'large'          => array( 'file' => 'rosette-1-450x800.jpg', 'width' => 450, 'height' => 800 ),
		'post-thumbnail' => array( 'file' => 'rosette-1-1200x2133.jpg', 'width' => 1200, 'height' => 2133 ),
	) ),
	// Copy and original of a small image that was never resized.
	32216 => array( 'file' => '2026/10/plate.jpg', 'width' => 800, 'height' => 600, 'sizes' => array() ),
	20530 => array( 'file' => '2023/07/plate.jpg', 'width' => 800, 'height' => 600, 'sizes' => array() ),
	// An image nobody asked to replace.
	32300 => array( 'file' => '2026/10/other-1200x900.jpg', 'width' => 1200, 'height' => 900, 'sizes' => array() ),
);
foreach ( array_keys( $GLOBALS['meta'] ) as $id ) {
	$a = new WP_Post(); $a->ID = $id; $a->post_type = 'attachment';
	$GLOBALS['posts'][ $id ] = $a;
}
$doc = new WP_Post(); $doc->ID = 40000; $doc->post_type = 'attachment';
$GLOBALS['posts'][40000] = $doc;
function wp_attachment_is_image( $id ) { return isset( $GLOBALS['meta'][ $id ] ); }
function wp_get_attachment_metadata( $id ) { return $GLOBALS['meta'][ $id ] ?? false; }
function wp_get_attachment_url( $id ) { return isset( $GLOBALS['meta'][ $id ] ) ? 'http://cms.example.com/images/' . $GLOBALS['meta'][ $id ]['file'] : false; }

require __DIR__ . '/post-types-stub.php';
require $argv[2];

$GLOBALS['filters']['spoko_content_mcp_media_base']    = function () { return 'https://example.com/images'; };
$GLOBALS['filters']['spoko_content_mcp_media_aliases'] = function ( $bases ) { return array_merge( $bases, array( 'https://img.example.com' ) ); };

function img( $id, $inner ) {
	$json = json_encode( array_merge( $id ? array( 'id' => $id ) : array(), array( 'sizeSlug' => 'large', 'linkDestination' => 'media' ) ) );
	return "<!-- wp:image $json -->\n$inner\n<!-- /wp:image -->";
}
$cms     = 'https://cms.example.com/images/';
$content = implode( "\n\n", array(
	"<!-- wp:gallery {\"linkTo\":\"media\"} -->\n<figure class=\"wp-block-gallery has-nested-images columns-default is-cropped\">"
	// The block already has the original's id; only the src points at the copy (seen on polo.blue). The href is on the old host.
	. img( 21621, '<figure class="wp-block-image size-large"><a href="https://img.example.com/2023/08/rosette-1-scaled.jpg"><img src="' . $cms . '2026/10/rosette-1-1200x2133.jpg" alt="" class="wp-image-21621"/></a></figure>' ) . "\n\n"
	// Everything points at the copy: id, class, href (its full file), src (its medium size, which the original lacks).
	. img( 32209, '<figure class="wp-block-image size-large"><a href="' . $cms . '2026/10/rosette-1-1200x2133.jpg"><img src="' . $cms . '2026/10/rosette-1-1200x2133-300x533.jpg" alt="x" class="wp-image-32209"/></a></figure>' )
	. "</figure>\n<!-- /wp:gallery -->",
	"<!-- wp:columns -->\n<div class=\"wp-block-columns\"><!-- wp:column -->\n<div class=\"wp-block-column\">"
	// Nested, src already on the public media address.
	. img( 32216, '<figure class="wp-block-image size-full"><a href="https://example.com/images/2026/10/plate.jpg"><img src="https://example.com/images/2026/10/plate.jpg?v=2" alt="" class="wp-image-32216"/></a></figure>' )
	. "</div>\n<!-- /wp:column --></div>\n<!-- /wp:columns -->",
	// Not in the replace list.
	img( 32300, '<figure class="wp-block-image size-large"><img src="' . $cms . '2026/10/other-1200x900.jpg" alt="" class="wp-image-32300"/></figure>' ),
	// A reference outside image blocks: reported as remaining, not changed.
	"<!-- wp:paragraph -->\n<p>See <a href=\"" . $cms . "2026/10/plate.jpg\">the plate</a>; not plate.jpg.webp or 2026/10/plate.jpg-old.</p>\n<!-- /wp:paragraph -->",
) );
$post = new WP_Post(); $post->ID = 1; $post->post_content = $content;
$GLOBALS['posts'][1] = $post;
$hash    = md5( $content );
$replace = array( array( 'from' => 32209, 'to' => 21621 ), array( 'from' => 32216, 'to' => 20530 ) );

$ok = true;
function check( $label, $cond ) { global $ok; $ok = $ok && $cond; echo ( $cond ? 'PASS ' : 'FAIL ' ), $label, "\n"; }
function code( $r ) { return is_wp_error( $r ) ? $r->code : null; }

// 1. Input checks, before any read of the post.
check( 'stale hash refused', 'stale_hash' === code( Spoko_Content_MCP::replace_media( array( 'post_id' => 1, 'expected_hash' => 'nope', 'replace' => $replace ) ) ) );
check( 'from = to refused', 'bad_replace' === code( Spoko_Content_MCP::replace_media( array( 'post_id' => 1, 'expected_hash' => $hash, 'replace' => array( array( 'from' => 32209, 'to' => 32209 ) ) ) ) ) );
check( 'from twice refused', 'bad_replace' === code( Spoko_Content_MCP::replace_media( array( 'post_id' => 1, 'expected_hash' => $hash, 'replace' => array( array( 'from' => 32209, 'to' => 21621 ), array( 'from' => 32209, 'to' => 20530 ) ) ) ) ) );
check( 'non-image refused', 'bad_media' === code( Spoko_Content_MCP::replace_media( array( 'post_id' => 1, 'expected_hash' => $hash, 'replace' => array( array( 'from' => 32209, 'to' => 40000 ) ) ) ) ) );
check( 'missing attachment refused', 'bad_media' === code( Spoko_Content_MCP::replace_media( array( 'post_id' => 1, 'expected_hash' => $hash, 'replace' => array( array( 'from' => 99999, 'to' => 21621 ) ) ) ) ) );
$GLOBALS['can'] = false;
check( 'unreadable attachment refused', 'bad_media' === code( Spoko_Content_MCP::replace_media( array( 'post_id' => 1, 'expected_hash' => $hash, 'replace' => $replace ) ) ) );
$GLOBALS['can'] = true;
check( 'nothing saved by refused calls', ! $GLOBALS['saved'] );

// 2. Dry run.
$r = Spoko_Content_MCP::replace_media( array( 'post_id' => 1, 'expected_hash' => $hash, 'replace' => $replace, 'dry_run' => true ) );
echo json_encode( array_intersect_key( $r, array_flip( array( 'replaced', 'skipped', 'remaining' ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), "\n";
check( 'dry run does not save', ! $GLOBALS['saved'] && $GLOBALS['posts'][1]->post_content === $content && true === $r['dry_run'] );
check( 'three blocks replaced', array( '0.0', '0.1', '2.0.0' ) === array_column( $r['replaced'], 'path' ) );
check( 'nothing skipped', array() === $r['skipped'] );
check( 'one reference left in the paragraph', 1 === $r['remaining'] );

// 3. Save.
$r   = Spoko_Content_MCP::replace_media( array( 'post_id' => 1, 'expected_hash' => $hash, 'replace' => $replace ) );
$new = $GLOBALS['posts'][1]->post_content;
check( 'saved once', array( 1 ) === $GLOBALS['saved'] && true === $r['saved'] && md5( $new ) === $r['content_hash'] );
check( 'src -> same-size file of the original, public address; id and old-host href kept',
	false !== strpos( $new, '<!-- wp:image {"id":21621,"sizeSlug":"large","linkDestination":"media"} -->' . "\n" . '<figure class="wp-block-image size-large"><a href="https://img.example.com/2023/08/rosette-1-scaled.jpg"><img src="https://example.com/images/2023/08/rosette-1-1200x2133.jpg" alt="" class="wp-image-21621"/></a></figure>' ) );
check( 'first block reports src only', array( 'src' => 'https://example.com/images/2023/08/rosette-1-1200x2133.jpg', 'from' => array( 32209 ), 'to' => array( 21621 ) ) === array_diff_key( $r['replaced'][0], array( 'path' => 0 ) ) );
check( 'copy id and class -> original; href by size; src falls back to a same-ratio size at least as wide',
	false !== strpos( $new, '<!-- wp:image {"id":21621,"sizeSlug":"large","linkDestination":"media"} -->' . "\n" . '<figure class="wp-block-image size-large"><a href="https://example.com/images/2023/08/rosette-1-1200x2133.jpg"><img src="https://example.com/images/2023/08/rosette-1-450x800.jpg" alt="x" class="wp-image-21621"/></a></figure>' ) );
check( 'fallback reported', ! empty( $r['replaced'][1]['size_fallback'] ) && 21621 === $r['replaced'][1]['id'] && empty( $r['replaced'][0]['size_fallback'] ) );
check( 'public-address src with query -> full file of the original',
	false !== strpos( $new, '{"id":20530,"sizeSlug":"large","linkDestination":"media"} -->' . "\n" . '<figure class="wp-block-image size-full"><a href="https://example.com/images/2023/07/plate.jpg"><img src="https://example.com/images/2023/07/plate.jpg" alt="" class="wp-image-20530"/></a></figure>' ) );
check( 'other image untouched', false !== strpos( $new, $cms . '2026/10/other-1200x900.jpg" alt="" class="wp-image-32300"' ) );
check( 'paragraph untouched', false !== strpos( $new, '<a href="' . $cms . '2026/10/plate.jpg">the plate</a>' ) );
// Only URLs, ids and wp-image classes may differ.
function normalized( $html ) {
	return preg_replace( array( '/\b(src|href)="[^"]*"/', '/"id":\d+/', '/wp-image-\d+/' ), array( '$1=""', '"id":0', 'wp-image-0' ), $html );
}
check( 'everything else byte-identical', normalized( $new ) === normalized( $content ) );

// 4. Idempotent: nothing left to replace, nothing saved.
$GLOBALS['saved'] = array();
$r = Spoko_Content_MCP::replace_media( array( 'post_id' => 1, 'expected_hash' => md5( $new ), 'replace' => $replace ) );
check( 'second run is a no-op', ! $r['replaced'] && false === $r['saved'] && ! $GLOBALS['saved'] && 1 === $r['remaining'] );

// 5. Without a public media address, URLs stay on the uploads base URL.
$GLOBALS['filters']['spoko_content_mcp_media_base'] = function () { return ''; };
$GLOBALS['posts'][1]->post_content = $content;
$r = Spoko_Content_MCP::replace_media( array( 'post_id' => 1, 'expected_hash' => $hash, 'replace' => $replace, 'dry_run' => true ) );
check( 'no media base: uploads URL', 'http://cms.example.com/images/2023/08/rosette-1-1200x2133.jpg' === $r['replaced'][0]['src'] );
check( 'no media base: public-address URLs are not recognised, only the id changes', array( 'from' => array( 32216 ), 'to' => array( 20530 ), 'id' => 20530 ) == array_diff_key( $r['replaced'][2], array( 'path' => 0 ) ) );

echo $ok ? "\nALL PASS\n" : "\nFAILURES\n";
exit( $ok ? 0 : 1 );
