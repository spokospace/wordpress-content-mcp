<?php
/**
 * Tests for find-media-usage and delete-media with stubs for WordPress: where a file or an attachment ID counts as
 * used (content of drafts and private posts, featured images, post meta, widgets, theme mods, the site icon), what
 * does not (revisions, longer file names and IDs, an attachment's own row), and which IDs delete-media skips.
 * The stub $wpdb runs the plugin's LIKE filters over the rows below, so a needle the SQL misses fails the test.
 *
 * Run: php tests/media-usage.php
 *
 * The same rows and checks against a real MySQL or MariaDB server, through WordPress's own wpdb (tests/media-usage-db.php
 * creates the tables in the given database, which it empties first):
 * SPOKO_TEST_DB=user[:password]@host:port/database php tests/media-usage.php /path/to/wordpress
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['filters'] = array();
function apply_filters( $tag, $value, ...$args ) { return $value; }
function add_action() {}
function add_filter() {}
function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
function is_admin() { return false; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error { public $code; public $message; function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; } }

/**
 * A row of wp_posts.
 */
function row( $id, $type, $status, $content = '', $title = '' ) {
	return (object) array(
		'ID'           => $id,
		'post_type'    => $type,
		'post_status'  => $status,
		'post_title'   => $title ? $title : "Post $id",
		'post_content' => $content,
		'post_parent'  => 0,
	);
}

$up = 'https://cms.example.com/images/';

// Attachments: _wp_attachment_metadata per ID (a PDF has no 'file' in it, only _wp_attached_file).
$GLOBALS['meta'] = array(
	100 => array( 'file' => '2026/10/unused.jpg', 'sizes' => array( 'medium' => array( 'file' => 'unused-300x200.jpg', 'width' => 300, 'height' => 200 ) ) ),
	101 => array( 'file' => '2026/10/in-post.jpg', 'sizes' => array( 'medium' => array( 'file' => 'in-post-300x200.jpg', 'width' => 300, 'height' => 200 ) ) ),
	102 => array( 'file' => '2026/10/class-only.jpg' ),
	103 => array( 'file' => '2026/10/block-id.jpg' ),
	104 => array( 'file' => '2026/10/featured.jpg' ),
	105 => array( 'file' => '2026/10/widget.jpg' ),
	106 => array( 'file' => '2026/10/media-widget.jpg' ),
	107 => array( 'file' => '2026/10/icon.png' ),
	108 => array( 'file' => '2026/10/logo.png' ),
	109 => array( 'file' => '2026/10/revision-only.jpg' ),
	110 => array( 'file' => '2026/10/og.jpg' ),
	111 => array( 'file' => '2023/08/old.jpg' ),
	112 => array( 'file' => '2026/10/plate.jpg' ),
	113 => array( 'file' => '2026/10/big-scaled.jpg', 'original_image' => 'big.jpg' ),
	114 => array( 'file' => '2026/10/not-mine.jpg' ),
	115 => array( 'file' => '2026/10/fails.jpg' ),
	116 => array( 'file' => '2026/10/my photo.jpg' ),
	117 => array(),
	118 => array( 'file' => '2026/10/gallery.jpg' ),
	119 => array( 'file' => '2026/10/held.jpg' ),
	120 => array( 'file' => '2026/10/held-featured.jpg' ),
);
$GLOBALS['attached'] = array( 117 => '2026/10/manual.pdf' );

$GLOBALS['posts'] = array();
foreach ( array_keys( $GLOBALS['meta'] ) as $id ) {
	$GLOBALS['posts'][ $id ] = row( $id, 'attachment', 'inherit', '', "Attachment $id" );
}
// The attachment's own description names its file: not a use.
$GLOBALS['posts'][100]->post_content = '<img src="' . $up . '2026/10/unused.jpg">';
$GLOBALS['posts'] += array(
	// Published post: a size of 101 on another host; look-alikes of 112 that are other files; wp-image-1120.
	1  => row( 1, 'post', 'publish', '<img src="https://img.example.com/2026/10/in-post-300x200.jpg" class="wp-image-1120"> 2026/10/plate.jpg.webp 2026/10/plate.jpg-old 2026/10/myplate.jpg' ),
	// Draft using 102 by its class only.
	2  => row( 2, 'post', 'draft', '<figure><img src="https://elsewhere.example.com/x.jpg" class="wp-image-102"/></figure>' ),
	// Private page using 103 by its block id; 1030 must not count for 103.
	3  => row( 3, 'page', 'private', "<!-- wp:image {\"id\":103,\"sizeSlug\":\"large\"} -->\n<figure></figure>\n<!-- /wp:image -->\n<!-- wp:image {\"id\":1030} -->\n<!-- /wp:image -->", 'Secret page' ),
	// A revision with 109: revisions never count.
	4  => row( 4, 'revision', 'inherit', '<img src="' . $up . '2026/10/revision-only.jpg">' ),
	// Trashed post linking the original upload of 113, with JSON-escaped slashes.
	5  => row( 5, 'post', 'trash', '<!-- wp:spoko/x {"url":"https:\/\/cms.example.com\/images\/2026\/10\/big.jpg"} /-->' ),
	// Custom post type with 116, whose name is URL-encoded in the content.
	6  => row( 6, 'product', 'publish', '<img src="' . $up . '2026/10/my%20photo.jpg">' ),
	// Plain post, not an attachment: delete-media refuses it.
	7  => row( 7, 'post', 'publish', 'Hello' ),
	// A menu item linking the PDF.
	8  => row( 8, 'nav_menu_item', 'publish' ),
);

// wp_postmeta rows: post_id, meta_key, meta_value.
$GLOBALS['postmeta'] = array(
	array( 1, '_thumbnail_id', '104' ),
	array( 4, '_thumbnail_id', '109' ),
	array( 1, 'rank_math_facebook_image', $up . '2026/10/og.jpg' ),
	array( 8, '_menu_item_url', $up . '2026/10/manual.pdf' ),
	// Attachments' own meta: never a use.
	array( 100, '_wp_attached_file', '2026/10/unused.jpg' ),
	array( 111, '_source_url', $up . '2026/10/unused.jpg' ),
	// An edit held for approval on post 7: its content uses 119, its featured image is 120.
	array( 7, '_spoko_content_mcp_held_edit', serialize( array( 'id' => 'r1', 'content' => '<img src="' . $up . '2026/10/held.jpg">' ) ) ),
	array( 7, '_spoko_content_mcp_held_thumb', '120' ),
);

$GLOBALS['options'] = array(
	'site_icon'              => '107',
	'widget_block'           => serialize( array( 2 => array( 'content' => '<!-- wp:image --><img src="' . $up . '2026/10/widget.jpg"/><!-- /wp:image -->' ) ) ),
	'widget_media_image'     => serialize( array( 3 => array( 'attachment_id' => 106, 'url' => 'https://elsewhere.example.com/a.jpg' ) ) ),
	'theme_mods_twentytwenty' => serialize( array( 'custom_logo' => 108, 'header_image' => 'https://elsewhere.example.com/h.jpg' ) ),
	'widget_media_gallery'   => serialize( array( 5 => array( 'ids' => array( 5, 118 ) ) ) ),
	'widget_text'            => serialize( array( 4 => array( 'text' => 'attachment 1060 and wp-image-10' ) ) ),
);
function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }

function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
function wp_get_attachment_metadata( $id ) { return $GLOBALS['meta'][ $id ] ?? false; }
function get_post_meta( $id, $key, $single = false ) { return '_wp_attached_file' === $key ? ( $GLOBALS['attached'][ $id ] ?? '' ) : ''; }

// The user may read everything but post 3 and delete every existing post but 114; core refuses delete_post for a
// missing post.
function current_user_can( $cap, ...$args ) {
	$id = $args[0] ?? 0;
	if ( 'read_post' === $cap ) {
		return 3 !== $id;
	}
	if ( 'delete_post' === $cap ) {
		return isset( $GLOBALS['posts'][ $id ] ) && 114 !== $id;
	}
	return 'upload_files' === $cap;
}

$GLOBALS['deleted'] = array();
function wp_delete_attachment( $id, $force ) {
	if ( 115 === $id || true !== $force ) {
		return false;
	}
	$GLOBALS['deleted'][] = $id;
	return $GLOBALS['posts'][ $id ];
}

$GLOBALS['queries'] = 0;
if ( getenv( 'SPOKO_TEST_DB' ) ) {
	// The same rows in a real database, queried by WordPress's own wpdb (see the file header).
	require __DIR__ . '/media-usage-db.php';
} else {
	$GLOBALS['wpdb']    = new class() {
		public $posts    = 'wp_posts';
		public $postmeta = 'wp_postmeta';
		public $options  = 'wp_options';
		private $args    = array();

		public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
		public function prepare( $query, ...$args ) {
			$this->args = is_array( $args[0] ?? null ) ? $args[0] : $args;
			if ( substr_count( $query, '%s' ) !== count( $this->args ) ) {
				throw new Exception( 'placeholder count' );
			}
			return $query;
		}
		// As MySQL: a %...% LIKE with the default case-insensitive collation.
		private function like( $value ) {
			foreach ( $this->args as $like ) {
				if ( false !== stripos( $value, stripcslashes( substr( $like, 1, -1 ) ) ) ) {
					return true;
				}
			}
			return false;
		}
		public function get_results( $query ) {
			++$GLOBALS['queries'];
			$rows = array();
			if ( false !== strpos( $query, 'FROM wp_posts WHERE' ) ) {
				foreach ( $GLOBALS['posts'] as $post ) {
					if ( 'revision' !== $post->post_type && $this->like( $post->post_content ) ) {
						$rows[] = $post;
					}
				}
			} elseif ( false !== strpos( $query, "'_thumbnail_id'" ) ) {
				foreach ( $GLOBALS['postmeta'] as $m ) {
					$post = $GLOBALS['posts'][ $m[0] ];
					// meta_key IN ( '_thumbnail_id', %s ): the first argument is the held-image key, the rest are IDs.
					$key = '_thumbnail_id' === $m[1] || $this->args[0] === $m[1];
					if ( $key && 'revision' !== $post->post_type && in_array( $m[2], array_slice( $this->args, 1 ), true ) ) {
						$rows[] = (object) ( (array) $post + array( 'meta_key' => $m[1], 'meta_value' => $m[2] ) );
					}
				}
			} elseif ( false !== strpos( $query, 'FROM wp_postmeta' ) ) {
				foreach ( $GLOBALS['postmeta'] as $m ) {
					$post = $GLOBALS['posts'][ $m[0] ];
					if ( ! in_array( $post->post_type, array( 'revision', 'attachment' ), true ) && $this->like( $m[2] ) ) {
						$rows[] = (object) array_merge( (array) $post, array( 'meta_key' => $m[1], 'meta_value' => $m[2] ) );
					}
				}
			} elseif ( false !== strpos( $query, 'FROM wp_options' ) ) {
				foreach ( $GLOBALS['options'] as $name => $value ) {
					if ( 0 === strpos( $name, 'widget_' ) || 0 === strpos( $name, 'theme_mods_' ) ) {
						$rows[] = (object) array( 'option_name' => $name, 'option_value' => $value );
					}
				}
			}
			return $rows;
		}
	};
}

require dirname( __DIR__ ) . '/spoko-content-mcp.php';

$ok = true;
function check( $label, $cond ) { global $ok; $ok = $ok && $cond; echo ( $cond ? 'PASS ' : 'FAIL ' ), $label, "\n"; }

// 1. find-media-usage.
$r     = Spoko_Content_MCP::find_media_usage( array( 'ids' => array( 100, 101, 102, 103, 104, 105, 106, 107, 108, 109, 110, 112, 113, 116, 117, 118, 7, 99999, 101 ) ) );
$media = array_column( $r['media'], null, 'id' );
function places( $media, $id ) { return array_map( function ( $p ) { return array_intersect_key( $p, array_flip( array( 'where', 'post_id', 'meta_key', 'option', 'matches' ) ) ); }, $media[ $id ]['usage'] ); }

check( 'duplicate IDs listed once, in order', array( 100, 101, 102, 103, 104, 105, 106, 107, 108, 109, 110, 112, 113, 116, 117, 118 ) === array_keys( $media ) );
check( 'non-attachment and missing IDs skipped alike', array( array( 'id' => 7, 'reason' => 'not_found' ), array( 'id' => 99999, 'reason' => 'not_found' ) ) === $r['skipped'] );
check( 'files: full file, sizes, original upload', array( '2026/10/in-post.jpg', '2026/10/in-post-300x200.jpg' ) === $media[101]['files'] && array( '2026/10/big-scaled.jpg', '2026/10/big.jpg' ) === $media[113]['files'] );
check( 'unused: own description and own meta do not count', false === $media[100]['used'] && array() === $media[100]['usage'] );
check( 'size on another host in a published post', array( array( 'where' => 'post_content', 'post_id' => 1, 'matches' => array( '2026/10/in-post-300x200.jpg' ) ) ) === places( $media, 101 ) );
check( 'draft by wp-image class', array( array( 'where' => 'post_content', 'post_id' => 2, 'matches' => array( 'wp-image-102' ) ) ) === places( $media, 102 ) );
check( 'private page by block id, title hidden', array( array( 'where' => 'post_content', 'post_id' => 3, 'matches' => array( '"id":103' ) ) ) === places( $media, 103 ) && ! isset( $media[103]['usage'][0]['title'] ) && 'private' === $media[103]['usage'][0]['post_status'] );
check( 'title shown for readable posts', 'Post 2' === $media[102]['usage'][0]['title'] );
check( 'featured image, not the revision\'s', array( array( 'where' => 'featured_image', 'post_id' => 1 ) ) === places( $media, 104 ) );
check( 'block widget by path', array( array( 'where' => 'widget', 'option' => 'widget_block', 'matches' => array( '2026/10/widget.jpg' ) ) ) === places( $media, 105 ) );
check( 'media widget by attachment_id', array( array( 'where' => 'widget', 'option' => 'widget_media_image', 'matches' => array( 'attachment_id:106' ) ) ) === places( $media, 106 ) );
check( 'gallery widget by ids', array( array( 'where' => 'widget', 'option' => 'widget_media_gallery', 'matches' => array( 'ids:118' ) ) ) === places( $media, 118 ) );
check( 'site icon', array( array( 'where' => 'site_icon' ) ) === places( $media, 107 ) );
check( 'custom logo in theme mods', array( array( 'where' => 'theme_mod', 'option' => 'theme_mods_twentytwenty', 'matches' => array( 'custom_logo:108' ) ) ) === places( $media, 108 ) );
check( 'revision only: unused', false === $media[109]['used'] );
check( 'SEO image in post meta', array( array( 'where' => 'post_meta', 'post_id' => 1, 'meta_key' => 'rank_math_facebook_image', 'matches' => array( '2026/10/og.jpg' ) ) ) === places( $media, 110 ) );
check( 'longer names and IDs are not uses', false === $media[112]['used'] );
check( 'original upload, escaped slashes, trashed post', array( array( 'where' => 'post_content', 'post_id' => 5, 'matches' => array( '2026/10/big.jpg' ) ) ) === places( $media, 113 ) );
check( 'URL-encoded file name in a custom post type', array( array( 'where' => 'post_content', 'post_id' => 6, 'matches' => array( '2026/10/my photo.jpg' ) ) ) === places( $media, 116 ) );
check( 'PDF from _wp_attached_file, linked from a menu item', array( '2026/10/manual.pdf' ) === $media[117]['files'] && array( array( 'where' => 'post_meta', 'post_id' => 8, 'meta_key' => '_menu_item_url', 'matches' => array( '2026/10/manual.pdf' ) ) ) === places( $media, 117 ) );
check( 'four queries for the whole batch', 4 === $GLOBALS['queries'] );

$GLOBALS['queries'] = 0;
check( 'nothing to check: no query', array( 'media' => array(), 'skipped' => array( array( 'id' => 7, 'reason' => 'not_found' ) ) ) === Spoko_Content_MCP::find_media_usage( array( 'ids' => array( 7 ) ) ) && 0 === $GLOBALS['queries'] );

// Edits held for approval: their content and their featured image are uses.
$r     = Spoko_Content_MCP::find_media_usage( array( 'ids' => array( 119, 120 ) ) );
$media = array_column( $r['media'], null, 'id' );
check( 'held edit content', array( array( 'where' => 'held_edit', 'post_id' => 7, 'matches' => array( '2026/10/held.jpg' ) ) ) === places( $media, 119 ) );
check( 'held edit featured image', array( array( 'where' => 'held_edit', 'post_id' => 7 ) ) === places( $media, 120 ) );

// 2. delete-media: dry run.
$ids = array( 100, 101, 111, 114, 7, 99999, 112, 115 );
$r   = Spoko_Content_MCP::delete_media( array( 'ids' => $ids, 'only_path_prefix' => '/2026/10/', 'dry_run' => true ) );
$why = array_column( $r['skipped'], 'reason', 'id' );
check( 'dry run deletes nothing', true === $r['dry_run'] && ! $GLOBALS['deleted'] );
check( 'dry run lists what would go', array( array( 'id' => 100, 'file' => '2026/10/unused.jpg' ), array( 'id' => 112, 'file' => '2026/10/plate.jpg' ), array( 'id' => 115, 'file' => '2026/10/fails.jpg' ) ) === $r['deleted'] );
check( 'skip reasons', array( 111 => 'outside_prefix', 114 => 'not_allowed', 7 => 'not_attachment', 99999 => 'not_allowed', 101 => 'in_use' ) === $why );
$in_use = array_column( $r['skipped'], null, 'id' )[101];
check( 'in_use carries the places', 1 === $in_use['usage'][0]['post_id'] && '2026/10/in-post.jpg' === $in_use['file'] );
check( 'a forbidden ID does not show its file', ! isset( array_column( $r['skipped'], null, 'id' )[114]['file'] ) );

// 3. delete-media for real.
$r   = Spoko_Content_MCP::delete_media( array( 'ids' => $ids, 'only_path_prefix' => '2026/10/' ) );
$why = array_column( $r['skipped'], 'reason', 'id' );
check( 'deletes unused attachments with their files', array( 100, 112 ) === $GLOBALS['deleted'] && array( 100, 112 ) === array_column( $r['deleted'], 'id' ) && false === $r['dry_run'] );
check( 'a failed delete is reported', 'delete_failed' === $why[115] );
check( 'used attachment kept', ! in_array( 101, $GLOBALS['deleted'], true ) );

// 4. Without a prefix any folder goes.
$GLOBALS['deleted'] = array();
$r = Spoko_Content_MCP::delete_media( array( 'ids' => array( 111 ) ) );
check( 'no prefix: 2023/08 deleted', array( 111 ) === $GLOBALS['deleted'] );

echo $ok ? "\nALL PASS\n" : "\nFAILURES\n";
exit( $ok ? 0 : 1 );
