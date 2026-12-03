<?php
// Harness for Spoko_Content_MCP::link_images using WordPress's real block parser/serializer.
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
function current_user_can() { return true; }
function _deprecated_function() {}
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
class WP_Error { public $code; public $message; function __construct( $c, $m ) { $this->code = $c; $this->message = $m; } }
class WP_Post { public $ID; public $post_type = 'post'; public $post_status = 'publish'; public $post_content; }
// Load the other core classes the parser needs on demand: WordPress 7.x builds it on WP_Block_Processor
// and the HTML API (WP_HTML_Span), and that list changes between releases.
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
// Polyfills WordPress loads on older PHP (str_starts_with(), str_contains()), so the harness runs on PHP 7.4.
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
// save() switches kses on for agent writes; tests/write-path.php covers that.
function kses_init_filters() {}
function kses_init() {}
function wp_cache_delete() {}
function wp_generate_uuid4() { return 'uuid'; }
// The per-post write lock always succeeds here and stays held; tests/write-path.php covers it.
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
// Attachment URLs as the media library returns them: the -scaled original under the uploads base URL.
function wp_get_attachment_url( $id ) { return 24399 === $id ? false : "https://cms.example.com/images/2021/06/att-$id-scaled.jpg"; }
// Stored as http on purpose: the rewrite to the public address must not depend on the scheme.
function wp_get_upload_dir() { return array( 'baseurl' => 'http://cms.example.com/images' ); }
// The media library by _wp_attached_file. productGfx has one attachment per language (Polylang).
$GLOBALS['library'] = array( '2026/05/LnAAAgGpqeA-1920.jpg' => array( 30784 ), '2020/07/productGfx_643a.jpg' => array( 769, 770 ), '2022/01/big-scaled.jpg' => array( 31000 ) );
$GLOBALS['languages'] = array( 1 => 'pl', 769 => 'en', 770 => 'pl' );
function get_posts( $args ) {
	$ids = array();
	foreach ( $args['meta_query'][0]['value'] as $file ) {
		$ids = array_merge( $ids, $GLOBALS['library'][ $file ] ?? array() );
	}
	sort( $ids );
	return $ids;
}
function pll_get_post_language( $id ) { return $GLOBALS['languages'][ $id ] ?? false; }

require __DIR__ . '/post-types-stub.php';
require $argv[2];

// A headless setup: WordPress at cms.example.com, the frontend serves media at example.com/images,
// and an old media host img.example.com.
$GLOBALS['filters']['spoko_content_mcp_media_base']    = function () { return 'https://example.com/images/'; };
$GLOBALS['filters']['spoko_content_mcp_media_aliases'] = function ( $bases ) { return array_merge( $bases, array( 'https://img.example.com' ) ); };

function img( $id, $attrs, $inner ) {
	$json = json_encode( array_merge( $id ? array( 'id' => $id ) : array(), array( 'sizeSlug' => 'large' ), $attrs ) );
	return "<!-- wp:image $json -->\n$inner\n<!-- /wp:image -->";
}
$src = 'https://cms.example.com/images/2026/10/x-%d-1200x900.jpg';
$content = implode( "\n\n", array(
	"<!-- wp:paragraph -->\n<p>Intro</p>\n<!-- /wp:paragraph -->",
	"<!-- wp:gallery {\"linkTo\":\"media\"} -->\n<figure class=\"wp-block-gallery has-nested-images columns-default is-cropped\">"
	// unlinked (as in 24450 gallery 2)
	. img( 24412, array( 'linkDestination' => 'none' ), '<figure class="wp-block-image size-large"><img src="' . sprintf( $src, 1 ) . '" alt="" class="wp-image-24412"/></figure>' ) . "\n\n"
	// already linked (24404)
	. img( 24404, array( 'linkDestination' => 'media' ), '<figure class="wp-block-image size-large"><a href="https://img.example.com/2021/06/linked-scaled-1.jpg"><img src="' . sprintf( $src, 2 ) . '" alt="" class="wp-image-24404"/></a></figure>' ) . "\n\n"
	// linkDestination media but no <a> (24401)
	. img( 24401, array( 'linkDestination' => 'media' ), '<figure class="wp-block-image size-large"><img src="' . sprintf( $src, 3 ) . '" alt="" class="wp-image-24401"/></figure>' )
	. "</figure>\n<!-- /wp:gallery -->",
	// columns > column > gallery > image (24450 path 16)
	"<!-- wp:columns -->\n<div class=\"wp-block-columns\"><!-- wp:column -->\n<div class=\"wp-block-column\"><!-- wp:gallery {\"linkTo\":\"none\"} -->\n<figure class=\"wp-block-gallery has-nested-images columns-default is-cropped\">"
	. img( 24394, array( 'linkDestination' => 'none' ), '<figure class="wp-block-image size-large"><img src="' . sprintf( $src, 4 ) . '" alt="" class="wp-image-24394"/></figure>' )
	. "</figure>\n<!-- /wp:gallery --></div>\n<!-- /wp:column --></div>\n<!-- /wp:columns -->",
	// opt-out
	img( 500, array( 'className' => 'no-lightbox' ), '<figure class="wp-block-image size-large no-lightbox"><img src="' . sprintf( $src, 5 ) . '" alt="" class="wp-image-500"/></figure>' ),
	// no attachment URL, size suffix present -> strip it
	img( 24399, array(), '<figure class="wp-block-image size-large"><img src="https://cms.example.com/images/2021/06/coolbox-1200x900.jpg" alt=""/></figure>' ),
	// no id, no suffix -> skipped
	img( 0, array(), '<figure class="wp-block-image"><img src="https://example.com/plain.jpg" alt=""/></figure>' ),
	// no attachment, old img.example.com src -> public address
	img( 0, array(), '<figure class="wp-block-image"><img src="https://img.example.com/2023/06/IMAG1884-1200x675.jpg" alt=""/></figure>' ),
	// no attachment, foreign host -> left on its host
	img( 0, array(), '<figure class="wp-block-image"><img src="https://photos.example.org/pic-300x200.jpg" alt=""/></figure>' ),
	// link only in caption -> image still gets linked
	img( 600, array(), '<figure class="wp-block-image"><img src="' . sprintf( $src, 6 ) . '" alt="" class="wp-image-600"/><figcaption class="wp-element-caption"><a href="/y">cap</a></figcaption></figure>' ),
	// no id, no suffix, in the uploads -> the src is the full file
	img( 0, array(), '<figure class="wp-block-image size-large"><img src="https://cms.example.com/images/2026/05/LnAAAgGpqeA-1920.jpg" alt=""/></figure>' ),
	// no id, no suffix, on the old media host
	img( 0, array(), '<figure class="wp-block-image"><img src="https://img.example.com/2020/07/productGfx_643a.jpg" alt=""/></figure>' ),
	// id whose attachment is gone (lost on a language switch), no suffix
	img( 24399, array(), '<figure class="wp-block-image"><img src="https://img.example.com/2020/07/lost.jpg" alt="" class="wp-image-24399"/></figure>' ),
	// no id, resized copy of a big upload in the library -> attachment restored, -scaled file
	img( 0, array(), '<figure class="wp-block-image"><img src="https://cms.example.com/images/2022/01/big-1024x768.jpg" alt=""/></figure>' ),
) );

$post = new WP_Post(); $post->ID = 1; $post->post_content = $content;
$GLOBALS['posts'][1] = $post;
$hash = md5( $content );

$ok = true;
function check( $label, $cond ) { global $ok; $ok = $ok && $cond; echo ( $cond ? 'PASS ' : 'FAIL ' ), $label, "\n"; }

// 1. stale hash refused
$r = Spoko_Content_MCP::link_images( array( 'post_id' => 1, 'expected_hash' => 'nope' ) );
check( 'stale hash refused', is_wp_error( $r ) && 'stale_hash' === $r->code );

// 2. dry run: reports, does not save
$r = Spoko_Content_MCP::link_images( array( 'post_id' => 1, 'expected_hash' => $hash, 'dry_run' => true ) );
echo json_encode( array( 'linked' => $r['linked'], 'skipped' => $r['skipped'] ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), "\n";
check( 'dry run does not save', ! $GLOBALS['saved'] && $GLOBALS['posts'][1]->post_content === $content && true === $r['dry_run'] );
check( 'dry run links 11 images', 11 === count( $r['linked'] ) );
check( 'linked paths', array( '2.0', '2.2', '4.0.0.0', '8', '12', '14', '16', '18', '20', '22', '24' ) === array_column( $r['linked'], 'path' ) );
check( 'skips opt-out and unknown file', array( array( 'path' => '6', 'reason' => 'no-lightbox' ), array( 'path' => '10', 'reason' => 'full file unknown' ) ) === $r['skipped'] );

// 3. real save
$r   = Spoko_Content_MCP::link_images( array( 'post_id' => 1, 'expected_hash' => $hash ) );
$new = $GLOBALS['posts'][1]->post_content;
check( 'saved once', array( 1 ) === $GLOBALS['saved'] && true === $r['saved'] && md5( $new ) === $r['content_hash'] );
check( 'href = attachment file on the public address', false !== strpos( $new, '<a href="https://example.com/images/2021/06/att-24412-scaled.jpg"><img src="' . sprintf( $src, 1 ) . '"' ) );
check( 'linkDestination media in attrs', false !== strpos( $new, '"id":24412,"sizeSlug":"large","linkDestination":"media"' ) );
check( 'already linked untouched, no double <a>', 1 === substr_count( $new, 'linked-scaled-1.jpg' ) && 0 === substr_count( $new, 'att-24404' ) );
check( 'nested in columns linked', false !== strpos( $new, 'att-24394-scaled.jpg' ) );
check( 'fallback strips -WxH', false !== strpos( $new, '<a href="https://example.com/images/2021/06/coolbox.jpg">' ) );
check( 'img.example.com src -> public address', false !== strpos( $new, '<a href="https://example.com/images/2023/06/IMAG1884.jpg">' ) );
check( 'restored ids reported', array( '18' => 30784, '20' => 770, '24' => 31000 ) === array_column( array_filter( $r['linked'], function ( $l ) { return isset( $l['restored_id'] ); } ), 'restored_id', 'path' ) );
check( 'found in library -> id and class restored, attachment file', false !== strpos( $new, '<!-- wp:image {"id":30784,"sizeSlug":"large","linkDestination":"media"} -->' ) && false !== strpos( $new, '<a href="https://example.com/images/2021/06/att-30784-scaled.jpg"><img src="https://cms.example.com/images/2026/05/LnAAAgGpqeA-1920.jpg" alt="" class="wp-image-30784"/></a>' ) );
check( 'one file, two languages -> the language of the post', false !== strpos( $new, '<img src="https://img.example.com/2020/07/productGfx_643a.jpg" alt="" class="wp-image-770"/>' ) );
check( 'resized copy -> attachment of the -scaled original', false !== strpos( $new, '{"id":31000,' ) && false !== strpos( $new, 'att-31000-scaled.jpg"><img src="https://cms.example.com/images/2022/01/big-1024x768.jpg" alt="" class="wp-image-31000"/>' ) );
check( 'dead id not in library -> kept, src linked', false !== strpos( $new, '<a href="https://example.com/images/2020/07/lost.jpg"><img src="https://img.example.com/2020/07/lost.jpg" alt="" class="wp-image-24399"/>' ) );
$GLOBALS['filters']['spoko_content_mcp_image_attachment'] = function ( $id, $ids ) { return $ids[0]; };
$f = new ReflectionMethod( 'Spoko_Content_MCP', 'find_attachment' );
if ( PHP_VERSION_ID < 80100 ) {
	$f->setAccessible( true );
}
check( 'filter picks the attachment', 769 === $f->invoke( null, 'https://img.example.com/2020/07/productGfx_643a-300x200.jpg', 1 ) );
check( 'foreign host never looked up', 0 === $f->invoke( null, 'https://photos.example.org/2020/07/productGfx_643a.jpg', 1 ) );
unset( $GLOBALS['filters']['spoko_content_mcp_image_attachment'] );
check( 'foreign host left alone', false !== strpos( $new, '<a href="https://photos.example.org/pic.jpg">' ) );
check( 'no subdomain in any new link', ! preg_grep( '#^https?://(img|cms)\.example\.com/#', array_column( $r['linked'], 'href' ) ) );
check( 'opt-out untouched', false === strpos( $new, 'att-500' ) );
check( 'caption link kept, image linked', false !== strpos( $new, '<a href="https://example.com/images/2021/06/att-600-scaled.jpg"><img' ) && false !== strpos( $new, '<a href="/y">cap</a>' ) );
check( 'img count unchanged', substr_count( $content, '<img' ) === substr_count( $new, '<img' ) );
// Undo what link-images may change: the link, linkDestination, and a restored id and its class.
function unlink_images( $html ) {
	$html = preg_replace( array( '/"id":(30784|770|31000),/', '/ class="wp-image-(30784|770|31000)"/' ), '', $html );
	return preg_replace( '#<a href="[^"]*">(<img[^>]*>)</a>#', '$1', str_replace( ',"linkDestination":"media"', '', str_replace( '"linkDestination":"none"', '"linkDestination":"media"', $html ) ) );
}
check( 'everything outside images byte-identical', unlink_images( $new ) === unlink_images( $content ) );

// 4. idempotent: second run links nothing and does not save
$GLOBALS['saved'] = array();
$r = Spoko_Content_MCP::link_images( array( 'post_id' => 1, 'expected_hash' => md5( $new ) ) );
check( 'second run is a no-op', ! $r['linked'] && false === $r['saved'] && ! $GLOBALS['saved'] );

// 5. public address is optional: without it URLs stay as WordPress gives them
$public = new ReflectionMethod( 'Spoko_Content_MCP', 'public_media_url' );
if ( PHP_VERSION_ID < 80100 ) {
	$public->setAccessible( true );
}
check( 'with base: uploads URL rewritten', 'https://example.com/images/2021/06/a.jpg' === $public->invoke( null, 'https://cms.example.com/images/2021/06/a.jpg' ) );
check( 'with base: foreign host unchanged', 'https://cdn.example.com/a.jpg' === $public->invoke( null, 'https://cdn.example.com/a.jpg' ) );
$GLOBALS['filters']['spoko_content_mcp_media_base'] = function () { return ''; };
check( 'no base: uploads URL unchanged', 'https://cms.example.com/images/2021/06/a.jpg' === $public->invoke( null, 'https://cms.example.com/images/2021/06/a.jpg' ) );
check( 'no base: old host unchanged', 'https://img.example.com/2021/06/a.jpg' === $public->invoke( null, 'https://img.example.com/2021/06/a.jpg' ) );

// 6. only http(s) targets: a javascript: or data: src is never linked; relative srcs still are
$post2               = new WP_Post();
$post2->ID           = 2;
$post2->post_content = implode( "\n\n", array(
	img( 0, array(), '<figure class="wp-block-image"><img src="javascript:alert(1)//x-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src="data:image/png;base64,AAAA-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src=" javascript:alert(1)//x-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src="&#x09;javascript:alert(1)//x-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src="java&#x09;script:alert(1)//x-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src="java&amp;#x09;script:alert(1)//x-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src="java&amp;lt;script:alert(1)//x-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src="java\\script:alert(1)//x-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src="java{script:alert(1)//x-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src="java^script:alert(1)//x-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src="java`script:alert(1)//x-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src="java&amp;gt;script:alert(1)//x-1x1.png" alt=""/></figure>' ),
	img( 0, array(), '<figure class="wp-block-image"><img src="/images/2021/06/rel-300x200.jpg" alt=""/></figure>' ),
) );
$GLOBALS['posts'][2] = $post2;
$r = Spoko_Content_MCP::link_images( array( 'post_id' => 2, 'expected_hash' => md5( $post2->post_content ), 'dry_run' => true ) );
check( 'javascript:, data: and disguised schemes skipped', array( '0', '2', '4', '6', '8', '10', '12', '14', '16', '18', '20', '22' ) === array_column( $r['skipped'], 'path' ) && array( 'full file unknown' ) === array_unique( array_column( $r['skipped'], 'reason' ) ) );
check( 'relative src still linked', array( array( 'path' => '24', 'href' => '/images/2021/06/rel.jpg' ) ) === $r['linked'] );

// 7. a media base with another scheme is refused too (checked after the rewrite)
$GLOBALS['filters']['spoko_content_mcp_media_base'] = function () { return 'ftp://media.example.com'; };
$full = new ReflectionMethod( 'Spoko_Content_MCP', 'full_image_url' );
if ( PHP_VERSION_ID < 80100 ) {
	$full->setAccessible( true );
}
check( 'ftp media base -> not linked', '' === $full->invoke( null, 0, 'https://cms.example.com/images/2021/06/b-300x200.jpg' ) );
$GLOBALS['filters']['spoko_content_mcp_media_base'] = function () { return 'https://example.com/images'; };
check( 'https media base -> linked on it', 'https://example.com/images/2021/06/b.jpg' === $full->invoke( null, 0, 'https://cms.example.com/images/2021/06/b-300x200.jpg' ) );

echo $ok ? "\nALL PASS\n" : "\nFAILURES\n";
exit( $ok ? 0 : 1 );
