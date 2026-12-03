<?php
/**
 * Round-trip tests for the innerBlocks / innerContent bookkeeping of the write tools (#6), with WordPress's
 * real block parser and serializer and stubs for the rest. Each case parses a post, applies one tool through
 * its public method, serializes, parses the result again and checks that:
 * - at every level, the number of innerBlocks equals the number of null placeholders in innerContent;
 * - serializing the reparsed tree gives the saved content back byte for byte (the post round-trips);
 * - the block texts come out in the expected order;
 * - the wrapper HTML of the parents (everything in innerContent that is not whitespace) is untouched.
 *
 * Run: php tests/inner-content.php /path/to/wordpress spoko-content-mcp.php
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

// Agent markup is kept as sent (a trusted user and the opt-in filter): these tests are about structure, not kses.
function apply_filters( $tag, $value, ...$args ) { return 'spoko_content_mcp_allow_unfiltered_html' === $tag ? true : $value; }
function add_action() {}
function add_filter() {}
function do_action() {}
function get_option( $name, $default = false ) { return $default; }
function is_admin() { return false; }
function current_user_can() { return true; }
function esc_url( $u ) { return $u; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_slash( $s ) { return $s; }
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function wp_get_post_revisions() { return array( 999 => true ); }
function wp_cache_delete() {}
class WP_Error { public $code; public $message; public $data; function __construct( $c = '', $m = '', $d = '' ) { $this->code = $c; $this->message = $m; $this->data = $d; } function get_error_code() { return $this->code; } }
class WP_Post { public $ID; public $post_type = 'post'; public $post_status = 'publish'; public $post_content; public $post_title = ''; }

$GLOBALS['posts'] = array();
function get_post( $id ) { return isset( $GLOBALS['posts'][ $id ] ) ? clone $GLOBALS['posts'][ $id ] : null; }
// No post here has an edit held for approval (held.php).
function get_post_meta( $id, $key, $single = false ) { return ''; }
function wp_update_post( $arr ) {
	$GLOBALS['posts'][ $arr['ID'] ]->post_content = $arr['post_content'];
	return $arr['ID'];
}

// $wpdb that grants every write lock at once (the lock itself is tested in tests/write-path.php).
class Fake_WPDB {
	public $options    = 'wp_options';
	public $last_error = '';
	public function suppress_errors( $on = true ) { return false; }
	public function prepare( $query, ...$args ) { return $query; }
	public function query( $sql ) { return 1; }
	public function get_var( $sql ) { return null; }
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
function check( $name, $ok, $detail = '' ) {
	global $pass, $fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	if ( ! $ok && '' !== $detail ) {
		echo "     $detail\n";
	}
	$ok ? $pass++ : $fail++;
}

function para( $text ) {
	return "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
}
// A container block (group, columns, column) around blank-line separated inner blocks.
function container( $name, array $inner ) {
	return "<!-- wp:$name -->\n<div class=\"wp-block-$name\">" . implode( "\n\n", $inner ) . "</div>\n<!-- /wp:$name -->";
}
function group( array $inner ) {
	return container( 'group', $inner );
}
function column( array $inner ) {
	return container( 'column', $inner );
}
function columns( array $inner ) {
	return container( 'columns', $inner );
}
// True when the content has a "\n" that is not part of a "\r\n".
function bare_lf( $content ) {
	return (bool) preg_match( "/(?<!\r)\n/", $content );
}
function make_post( array $blocks, $eol = "\n" ) {
	$post               = new WP_Post();
	$post->ID           = 1;
	$post->post_content = str_replace( "\n", $eol, implode( "\n\n", $blocks ) );
	$GLOBALS['posts'][1] = $post;
	return md5( $post->post_content );
}
function content() {
	return $GLOBALS['posts'][1]->post_content;
}

// Texts of the paragraphs in document order, at any depth.
function texts( array $blocks ) {
	$out = array();
	foreach ( $blocks as $block ) {
		if ( 'core/paragraph' === $block['blockName'] ) {
			$out[] = trim( strip_tags( $block['innerHTML'] ) );
		}
		$out = array_merge( $out, texts( $block['innerBlocks'] ) );
	}
	return $out;
}

// Problems with the placeholders anywhere in the tree, as "path: n blocks, m placeholders".
function placeholder_problems( array $blocks, $prefix = '' ) {
	$out = array();
	foreach ( $blocks as $i => $block ) {
		$path  = '' === $prefix ? (string) $i : "$prefix.$i";
		$nulls = count(
			array_filter(
				$block['innerContent'],
				function ( $chunk ) {
					return null === $chunk;
				}
			)
		);
		if ( count( $block['innerBlocks'] ) !== $nulls ) {
			$out[] = "$path: " . count( $block['innerBlocks'] ) . " blocks, $nulls placeholders";
		}
		$out = array_merge( $out, placeholder_problems( $block['innerBlocks'], $path ) );
	}
	return $out;
}

// Wrapper HTML of every container block (anything but a paragraph or freeform), in document order, whitespace
// removed. A container left empty counts too.
function wrappers( array $blocks, array &$out = array() ) {
	foreach ( $blocks as $block ) {
		if ( $block['blockName'] && 'core/paragraph' !== $block['blockName'] ) {
			$html  = implode( '', array_filter( $block['innerContent'], 'is_string' ) );
			$out[] = $block['blockName'] . ' ' . preg_replace( '/\s+/', '', $html );
		}
		wrappers( $block['innerBlocks'], $out );
	}
	return $out;
}

/**
 * Checks a tool result and the saved post: saved, placeholders in sync, stable round trip, texts, wrappers.
 *
 * @param string     $name     Case name.
 * @param mixed      $result   Tool result.
 * @param string[]   $texts    Expected paragraph texts in document order.
 * @param array|null $wrappers Expected wrappers(), or null to skip.
 */
function check_roundtrip( $name, $result, array $texts, $wrappers = null ) {
	if ( is_wp_error( $result ) || empty( $result['saved'] ) ) {
		check( "$name: saved", false, is_wp_error( $result ) ? $result->code . ': ' . $result->message : json_encode( $result ) );
		return;
	}
	$content  = content();
	$parsed   = parse_blocks( $content );
	$problems = placeholder_problems( $parsed );
	check( "$name: innerBlocks match placeholders", ! $problems, implode( '; ', $problems ) );
	check( "$name: serialize(parse(saved)) === saved", serialize_blocks( $parsed ) === $content );
	$got = texts( $parsed );
	check( "$name: texts in order", $texts === $got, 'expected ' . json_encode( $texts ) . ', got ' . json_encode( $got ) );
	if ( null !== $wrappers ) {
		$got = wrappers( $parsed );
		check( "$name: wrapper HTML untouched", $wrappers === $got, 'expected ' . json_encode( $wrappers ) . ', got ' . json_encode( $got ) );
	}
}

$g   = 'core/group <divclass="wp-block-group"></div>';
$cs  = 'core/columns <divclass="wp-block-columns"></div>';
$col = 'core/column <divclass="wp-block-column"></div>';

// ---------------------------------------------------------------------------------------------------------
// insert-blocks
// ---------------------------------------------------------------------------------------------------------

$hash = make_post( array( para( 'A' ), para( 'B' ) ) );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '0', 'position' => 'before', 'markup' => para( 'X' ) . para( 'Y' ), 'expected_hash' => $hash ) );
check_roundtrip( 'insert before, top level', $r, array( 'X', 'Y', 'A', 'B' ) );

$hash = make_post( array( para( 'A' ), para( 'B' ) ) );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '2', 'position' => 'after', 'markup' => para( 'X' ) . para( 'Y' ), 'expected_hash' => $hash ) );
check_roundtrip( 'insert after, top level (last block)', $r, array( 'A', 'B', 'X', 'Y' ) );

$hash = make_post( array( para( 'A' ), para( 'B' ) ) );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '0', 'position' => 'after', 'markup' => para( 'X' ), 'expected_hash' => $hash ) );
check_roundtrip( 'insert after, top level (between)', $r, array( 'A', 'X', 'B' ) );

$hash = make_post( array( group( array( para( 'A' ), para( 'B' ) ) ) ) );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '0.0', 'position' => 'before', 'markup' => para( 'X' ) . para( 'Y' ), 'expected_hash' => $hash ) );
check_roundtrip( 'insert before, in a group (first child)', $r, array( 'X', 'Y', 'A', 'B' ), array( $g ) );

$hash = make_post( array( group( array( para( 'A' ), para( 'B' ) ) ) ) );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '0.1', 'position' => 'after', 'markup' => para( 'X' ) . para( 'Y' ), 'expected_hash' => $hash ) );
check_roundtrip( 'insert after, in a group (last child)', $r, array( 'A', 'B', 'X', 'Y' ), array( $g ) );

$hash = make_post( array( group( array( para( 'A' ), para( 'B' ) ) ) ) );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '0.1', 'position' => 'before', 'markup' => para( 'X' ), 'expected_hash' => $hash ) );
check_roundtrip( 'insert before, in a group (between)', $r, array( 'A', 'X', 'B' ), array( $g ) );

$cols = columns( array( column( array( para( 'A' ) ) ), column( array( para( 'B' ), para( 'C' ) ) ) ) );
$hash = make_post( array( $cols ) );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '0.1.0', 'position' => 'after', 'markup' => para( 'X' ), 'expected_hash' => $hash ) );
check_roundtrip( 'insert after, columns > column', $r, array( 'A', 'B', 'X', 'C' ), array( $cs, $col, $col ) );

$hash = make_post( array( $cols ) );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '0.0.0', 'position' => 'before', 'markup' => para( 'X' ) . para( 'Y' ), 'expected_hash' => $hash ) );
check_roundtrip( 'insert before, columns > column', $r, array( 'X', 'Y', 'A', 'B', 'C' ), array( $cs, $col, $col ) );

$hash = make_post( array( $cols ) );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '0.1', 'position' => 'after', 'markup' => column( array( para( 'X' ) ) ), 'expected_hash' => $hash ) );
check_roundtrip( 'insert a column after a column', $r, array( 'A', 'B', 'C', 'X' ), array( $cs, $col, $col, $col ) );

// ---------------------------------------------------------------------------------------------------------
// delete-block
// ---------------------------------------------------------------------------------------------------------

$hash = make_post( array( para( 'A' ), para( 'B' ), para( 'C' ) ) );
$r    = Spoko_Content_MCP::delete_block( array( 'post_id' => 1, 'path' => '2', 'expected_hash' => $hash ) );
check_roundtrip( 'remove, top level (middle)', $r, array( 'A', 'C' ) );
check( 'remove, top level: its separator goes too', para( 'A' ) . "\n\n" . para( 'C' ) === content() );

$hash = make_post( array( para( 'A' ), para( 'B' ) ) );
$r    = Spoko_Content_MCP::delete_block( array( 'post_id' => 1, 'path' => '0', 'expected_hash' => $hash ) );
check_roundtrip( 'remove, top level (first)', $r, array( 'B' ) );

$hash = make_post( array( para( 'A' ), para( 'B' ) ) );
$r    = Spoko_Content_MCP::delete_block( array( 'post_id' => 1, 'path' => '2', 'expected_hash' => $hash ) );
check_roundtrip( 'remove, top level (last)', $r, array( 'A' ) );
check( 'remove, top level (last): no blank line left behind', para( 'A' ) === content() );

// In a group, the separator after the placeholder (first child) or before it (last child) goes; the wrapper stays.
$hash = make_post( array( group( array( para( 'A' ), para( 'B' ), para( 'C' ) ) ) ) );
$r    = Spoko_Content_MCP::delete_block( array( 'post_id' => 1, 'path' => '0.0', 'expected_hash' => $hash ) );
check_roundtrip( 'remove, in a group (first child)', $r, array( 'B', 'C' ), array( $g ) );
check( 'remove, in a group (first child): separator after it removed', group( array( para( 'B' ), para( 'C' ) ) ) === content() );

$hash = make_post( array( group( array( para( 'A' ), para( 'B' ), para( 'C' ) ) ) ) );
$r    = Spoko_Content_MCP::delete_block( array( 'post_id' => 1, 'path' => '0.2', 'expected_hash' => $hash ) );
check_roundtrip( 'remove, in a group (last child)', $r, array( 'A', 'B' ), array( $g ) );
check( 'remove, in a group (last child): separator before it removed', group( array( para( 'A' ), para( 'B' ) ) ) === content() );

$hash = make_post( array( group( array( para( 'A' ), para( 'B' ), para( 'C' ) ) ) ) );
$r    = Spoko_Content_MCP::delete_block( array( 'post_id' => 1, 'path' => '0.1', 'expected_hash' => $hash ) );
check_roundtrip( 'remove, in a group (middle child)', $r, array( 'A', 'C' ), array( $g ) );
check( 'remove, in a group (middle child): one separator removed', group( array( para( 'A' ), para( 'C' ) ) ) === content() );

// The only child: nothing but the wrapper around it, which must stay.
$hash = make_post( array( group( array( para( 'A' ) ) ), para( 'B' ) ) );
$r    = Spoko_Content_MCP::delete_block( array( 'post_id' => 1, 'path' => '0.0', 'expected_hash' => $hash ) );
check_roundtrip( 'remove, in a group (only child)', $r, array( 'B' ) );
check( 'remove, in a group (only child): wrapper kept', group( array() ) . "\n\n" . para( 'B' ) === content() );

$hash = make_post( array( columns( array( column( array( para( 'A' ), para( 'B' ) ) ), column( array( para( 'C' ) ) ) ) ) ) );
$r    = Spoko_Content_MCP::delete_block( array( 'post_id' => 1, 'path' => '0.0.1', 'expected_hash' => $hash ) );
check_roundtrip( 'remove, columns > column', $r, array( 'A', 'C' ), array( $cs, $col, $col ) );

$hash = make_post( array( columns( array( column( array( para( 'A' ) ) ), column( array( para( 'B' ) ) ), column( array( para( 'C' ) ) ) ) ) ) );
$r    = Spoko_Content_MCP::delete_block( array( 'post_id' => 1, 'path' => '0.1', 'expected_hash' => $hash ) );
check_roundtrip( 'remove a whole column', $r, array( 'A', 'C' ), array( $cs, $col, $col ) );

// ---------------------------------------------------------------------------------------------------------
// move-blocks
// ---------------------------------------------------------------------------------------------------------

// Top level: paths 0, 2, 4, 6 (separators at 1, 3, 5).
$hash = make_post( array( para( 'A' ), para( 'B' ), para( 'C' ), para( 'D' ) ) );
$r    = Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '0', 'count' => 2, 'target_path' => '6', 'position' => 'after', 'expected_hash' => $hash ) );
check_roundtrip( 'move forwards, top level', $r, array( 'C', 'D', 'A', 'B' ) );

$hash = make_post( array( para( 'A' ), para( 'B' ), para( 'C' ), para( 'D' ) ) );
$r    = Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '4', 'count' => 2, 'target_path' => '0', 'position' => 'before', 'expected_hash' => $hash ) );
check_roundtrip( 'move backwards, top level', $r, array( 'C', 'D', 'A', 'B' ) );

$hash = make_post( array( group( array( para( 'A' ), para( 'B' ), para( 'C' ), para( 'D' ) ) ) ) );
$r    = Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '0.0', 'count' => 2, 'target_path' => '0.2', 'position' => 'after', 'expected_hash' => $hash ) );
check_roundtrip( 'move forwards, within a group', $r, array( 'C', 'A', 'B', 'D' ), array( $g ) );

$hash = make_post( array( group( array( para( 'A' ), para( 'B' ), para( 'C' ), para( 'D' ) ) ) ) );
$r    = Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '0.3', 'target_path' => '0.0', 'position' => 'before', 'expected_hash' => $hash ) );
check_roundtrip( 'move backwards, within a group', $r, array( 'D', 'A', 'B', 'C' ), array( $g ) );

$cols = columns( array( column( array( para( 'A' ), para( 'B' ) ) ), column( array( para( 'C' ) ) ) ) );
$hash = make_post( array( $cols ) );
$r    = Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '0.0.0', 'count' => 2, 'target_path' => '0.1.0', 'position' => 'after', 'expected_hash' => $hash ) );
check_roundtrip( 'move across parents (column to column)', $r, array( 'C', 'A', 'B' ), array( $cs, $col, $col ) );
$parsed = parse_blocks( content() );
check( 'move across parents: source column left empty, wrapper kept', array() === $parsed[0]['innerBlocks'][0]['innerBlocks'] );

$hash = make_post( array( para( 'A' ), group( array( para( 'B' ), para( 'C' ) ) ) ) );
$r    = Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '2.1', 'target_path' => '0', 'position' => 'before', 'expected_hash' => $hash ) );
check_roundtrip( 'move from nested to the top level', $r, array( 'C', 'A', 'B' ), array( $g ) );

$hash = make_post( array( para( 'A' ), group( array( para( 'B' ) ) ) ) );
$r    = Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '0', 'target_path' => '2.0', 'position' => 'after', 'expected_hash' => $hash ) );
check_roundtrip( 'move from the top level into a group', $r, array( 'B', 'A' ), array( $g ) );

// A target inside the moved range (one of the moved blocks, or a block inside one) is refused and nothing is saved.
$hash   = make_post( array( para( 'A' ), group( array( para( 'B' ) ) ), para( 'C' ) ) );
$before = content();
$r      = Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '0', 'count' => 2, 'target_path' => '2.0', 'position' => 'after', 'expected_hash' => $hash ) );
check( 'move: target inside a moved block refused', is_wp_error( $r ) && 'bad_target' === $r->code && $before === content() );
$r = Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '0', 'count' => 2, 'target_path' => '2', 'position' => 'after', 'expected_hash' => $hash ) );
check( 'move: target that is a moved block refused', is_wp_error( $r ) && 'bad_target' === $r->code && $before === content() );

// ---------------------------------------------------------------------------------------------------------
// unwrap-block
// ---------------------------------------------------------------------------------------------------------

$hash = make_post( array( para( 'A' ), group( array( para( 'B' ), para( 'C' ) ) ), para( 'D' ) ) );
$r    = Spoko_Content_MCP::unwrap_block( array( 'post_id' => 1, 'path' => '2', 'expected_hash' => $hash ) );
check_roundtrip( 'unwrap, top level', $r, array( 'A', 'B', 'C', 'D' ), array() );
check( 'unwrap, top level: blocks separated by blank lines', implode( "\n\n", array( para( 'A' ), para( 'B' ), para( 'C' ), para( 'D' ) ) ) === content() );

$hash = make_post( array( group( array( para( 'A' ), group( array( para( 'B' ), para( 'C' ) ) ), para( 'D' ) ) ) ) );
$r    = Spoko_Content_MCP::unwrap_block( array( 'post_id' => 1, 'path' => '0.1', 'expected_hash' => $hash ) );
check_roundtrip( 'unwrap, nested', $r, array( 'A', 'B', 'C', 'D' ), array( $g ) );

$hash = make_post( array( columns( array( column( array( para( 'A' ), para( 'B' ) ) ) ) ) ) );
$r    = Spoko_Content_MCP::unwrap_block( array( 'post_id' => 1, 'path' => '0.0', 'expected_hash' => $hash ) );
check_roundtrip( 'unwrap a column into its columns', $r, array( 'A', 'B' ), array( $cs ) );

// ---------------------------------------------------------------------------------------------------------
// replace-block
// ---------------------------------------------------------------------------------------------------------

$hash = make_post( array( para( 'A' ), para( 'B' ), para( 'C' ) ) );
$r    = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '2', 'markup' => para( 'X' ) . "\n\n" . para( 'Y' ) . para( 'Z' ), 'expected_hash' => $hash ) );
check_roundtrip( 'replace with several blocks, top level', $r, array( 'A', 'X', 'Y', 'Z', 'C' ) );

$hash = make_post( array( group( array( para( 'A' ), para( 'B' ), para( 'C' ) ) ) ) );
$r    = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '0.1', 'markup' => para( 'X' ) . para( 'Y' ), 'expected_hash' => $hash ) );
check_roundtrip( 'replace with several blocks, in a group', $r, array( 'A', 'X', 'Y', 'C' ), array( $g ) );

$hash = make_post( array( para( 'A' ), group( array( para( 'B' ) ) ) ) );
$r    = Spoko_Content_MCP::replace_block( array( 'post_id' => 1, 'path' => '2', 'markup' => group( array( para( 'X' ), para( 'Y' ) ) ) . para( 'Z' ), 'expected_hash' => $hash ) );
check_roundtrip( 'replace a group with a new group and a block', $r, array( 'A', 'X', 'Y', 'Z' ), array( $g ) );

// ---------------------------------------------------------------------------------------------------------
// CRLF content keeps CRLF: no bare "\n" anywhere after a write.
// ---------------------------------------------------------------------------------------------------------

$hash = make_post( array( para( 'A' ), group( array( para( 'B' ), para( 'C' ) ) ) ), "\r\n" );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '2.0', 'position' => 'after', 'markup' => str_replace( "\n", "\r\n", para( 'X' ) ), 'expected_hash' => $hash ) );
check_roundtrip( 'CRLF: insert in a group', $r, array( 'A', 'B', 'X', 'C' ), array( $g ) );
check( 'CRLF: insert in a group keeps CRLF', ! bare_lf( content() ) );

$hash = make_post( array( para( 'A' ), para( 'B' ) ), "\r\n" );
$r    = Spoko_Content_MCP::insert_blocks( array( 'post_id' => 1, 'path' => '0', 'position' => 'after', 'markup' => str_replace( "\n", "\r\n", para( 'X' ) ), 'expected_hash' => $hash ) );
check_roundtrip( 'CRLF: insert at the top level', $r, array( 'A', 'X', 'B' ) );
check( 'CRLF: insert at the top level keeps CRLF', ! bare_lf( content() ) );

$hash = make_post( array( para( 'A' ), group( array( para( 'B' ), para( 'C' ) ) ), para( 'D' ) ), "\r\n" );
$r    = Spoko_Content_MCP::move_blocks( array( 'post_id' => 1, 'from_path' => '2.1', 'target_path' => '4', 'position' => 'after', 'expected_hash' => $hash ) );
check_roundtrip( 'CRLF: move out of a group', $r, array( 'A', 'B', 'D', 'C' ), array( $g ) );
check( 'CRLF: move keeps CRLF', ! bare_lf( content() ) );

$hash = make_post( array( para( 'A' ), group( array( para( 'B' ), para( 'C' ) ) ) ), "\r\n" );
$r    = Spoko_Content_MCP::unwrap_block( array( 'post_id' => 1, 'path' => '2', 'expected_hash' => $hash ) );
check_roundtrip( 'CRLF: unwrap', $r, array( 'A', 'B', 'C' ) );
check( 'CRLF: unwrap keeps CRLF', ! bare_lf( content() ) );

$hash = make_post( array( group( array( para( 'A' ), para( 'B' ), para( 'C' ) ) ) ), "\r\n" );
$r    = Spoko_Content_MCP::delete_block( array( 'post_id' => 1, 'path' => '0.1', 'expected_hash' => $hash ) );
check_roundtrip( 'CRLF: remove in a group', $r, array( 'A', 'C' ), array( $g ) );
check( 'CRLF: remove keeps CRLF', ! bare_lf( content() ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
