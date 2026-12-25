<?php
/**
 * Tests for update-draft with stubbed WordPress: registration and permission, the draft-only rule, the content
 * hash, each field (title, slug, excerpt, categories, tags, featured image), dry_run, the previous and current
 * values, nothing written when a check fails, held edits and Polylang.
 *
 * Run: php tests/update-draft.php /path/to/wordpress spoko-content-mcp.php
 */

define( 'ABSPATH', $argv[1] . '/' );
define( 'WPINC', 'wp-includes' );

$GLOBALS['filters'] = array();
$GLOBALS['options'] = array( 'default_category' => 1 );
function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ]( $value, ...$args ) : $value; }
function add_action() {}
function add_filter() {}
function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
function is_admin() { return false; }
function taxonomy_exists( $taxonomy ) { return in_array( $taxonomy, array( 'category', 'post_tag' ), true ); }
function do_action() {}
function esc_url( $u ) { return $u; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( $s ) ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
// Records that the post data was slashed; slashes for real only where a test asks (term lookups by name).
function wp_slash( $value ) { $GLOBALS['slashed'] = true; return empty( $GLOBALS['real_slash'] ) || ! is_string( $value ) ? $value : addslashes( $value ); }
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function wp_cache_delete() {}
function get_current_user_id() { return 7; }
function sanitize_title( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $s ) ), '-' ); }
// The uploads folder is a temporary one, with the files the link check should find (see "Warnings").
$GLOBALS['upload_basedir'] = sys_get_temp_dir() . '/spoko-create-draft-' . getmypid();
function wp_get_upload_dir() { return array( 'baseurl' => 'https://cms.example.com/wp-content/uploads', 'basedir' => $GLOBALS['upload_basedir'] ); }
function get_edit_post_link( $id, $context ) { return "https://cms.example.com/wp-admin/post.php?post=$id&action=edit"; }
// Types in $GLOBALS['not_viewable'] are not publicly viewable, so WordPress gives them no preview link.
$GLOBALS['not_viewable'] = array();
function get_preview_post_link( $post ) { return in_array( $post->post_type, $GLOBALS['not_viewable'], true ) ? '' : "https://cms.example.com/?p={$post->ID}&preview=true"; }
function get_the_title( $post ) { return $post->post_title; }
function get_permalink( $post ) { return "https://cms.example.com/?p={$post->ID}"; }
function wp_attachment_is_image( $id ) { return isset( $GLOBALS['posts'][ $id ] ) && 0 === strpos( $GLOBALS['posts'][ $id ]->post_mime_type, 'image/' ); }
function set_post_thumbnail( $post_id, $id ) {
	if ( ! empty( $GLOBALS['thumbnail_fails'] ) ) {
		return false;
	}
	$GLOBALS['thumbnails'][ $post_id ] = $id;
	return true;
}
function get_post_thumbnail_id( $post ) { return $GLOBALS['thumbnails'][ is_object( $post ) ? $post->ID : $post ] ?? 0; }
function delete_post_thumbnail( $post_id ) {
	if ( ! empty( $GLOBALS['thumbnail_fails'] ) ) {
		return false;
	}
	unset( $GLOBALS['thumbnails'][ $post_id ] );
	return true;
}
function home_url( $path = '' ) { return 'https://cms.example.com' . $path; }
// The site runs at UTC+1.
function get_gmt_from_date( $date ) { return gmdate( 'Y-m-d H:i:s', strtotime( $date . ' UTC' ) - 3600 ); }

// Capabilities of the current user; read_post is refused for the IDs in $GLOBALS['unreadable'], edit_post for
// those in $GLOBALS['uneditable'].
$GLOBALS['caps']       = array( 'edit_posts', 'edit_pages', 'assign_categories', 'assign_post_tags', 'unfiltered_html' );
$GLOBALS['unreadable'] = array();
$GLOBALS['uneditable'] = array();
function current_user_can( $cap, ...$args ) {
	if ( 'read_post' === $cap ) {
		return ! in_array( $args[0] ?? 0, $GLOBALS['unreadable'], true );
	}
	if ( 'edit_post' === $cap ) {
		return ! in_array( $args[0] ?? 0, $GLOBALS['uneditable'], true );
	}
	return in_array( $cap, $GLOBALS['caps'], true );
}
function get_post_type_object( $type ) {
	$caps = array(
		'post'       => 'edit_posts',
		'page'       => 'edit_pages',
		'case_study' => 'edit_case_studies',
		'legacy'     => 'edit_posts',
	);
	return isset( $caps[ $type ] ) ? (object) array( 'cap' => (object) array( 'create_posts' => $caps[ $type ] ) ) : null;
}

class WP_Error { public $code; public $message; public $data; function __construct( $c = '', $m = '', $d = '' ) { $this->code = $c; $this->message = $m; $this->data = $d; } function get_error_code() { return $this->code; } function get_error_message() { return $this->message; } function get_error_data() { return $this->data; } }
class WP_Post {
	public $ID = 0; public $post_type = 'post'; public $post_status = 'draft'; public $post_content = ''; public $post_title = '';
	public $post_parent = 0; public $post_mime_type = ''; public $post_name = ''; public $post_excerpt = ''; public $post_author = 0; public $meta = array(); public $filter = '';
	public $post_modified = '0000-00-00 00:00:00'; public $post_modified_gmt = '0000-00-00 00:00:00'; public $post_date_gmt = '0000-00-00 00:00:00';
	public function __construct( $post = null ) { foreach ( $post ? get_object_vars( $post ) : array() as $k => $v ) { $this->$k = $v; } }
}
// Block types this "site" has registered.
class WP_Block_Type_Registry {
	public static function get_instance() { return new self(); }
	public function is_registered( $name ) { return in_array( $name, array( 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/image', 'core/group' ), true ); }
}

// kses: the HTML filter the plugin runs on agent markup. Both stand-ins remove <script> elements; wp_kses() is the
// wider list for users with unfiltered_html (tested with real kses in tests/agent-html.php).
$GLOBALS['kses_calls'] = array();
function wp_kses_post( $html ) { $GLOBALS['kses_calls'][] = 'kses_post'; return preg_replace( '#<script\b.*?</script>#is', '', $html ); }
function wp_kses( $html, $allowed ) { $GLOBALS['kses_calls'][] = 'kses'; return preg_replace( '#<script\b.*?</script>#is', '', $html ); }
function wp_kses_allowed_html( $context ) { return array(); }

// Taxonomies and terms.
$GLOBALS['terms'] = array(
	'category' => array( array( 3, 'News', 'news' ), array( 4, 'Volkswagen Polo', 'volkswagen-polo' ) ),
	'post_tag' => array( array( 10, 'seo', 'seo' ), array( 11, '2024', 'year-2024' ), array( 2024, 'other', 'other' ), array( 12, 'seo', 'seo-pl' ) ),
);
function get_taxonomy( $taxonomy ) {
	$assign = array(
		'category' => 'assign_categories',
		'post_tag' => 'assign_post_tags',
	);
	return isset( $assign[ $taxonomy ] ) ? (object) array( 'cap' => (object) array( 'assign_terms' => $assign[ $taxonomy ] ) ) : false;
}
function is_object_in_taxonomy( $type, $taxonomy ) { return 'post' === $type; }
// As core: an integer is an ID; a string is a slug (sanitized), then a name.
function term_exists( $term, $taxonomy ) {
	foreach ( $GLOBALS['terms'][ $taxonomy ] as $row ) {
		if ( is_int( $term ) ? $row[0] === $term : ( $row[2] === sanitize_title( $term ) ) ) {
			return array( 'term_id' => (string) $row[0], 'term_taxonomy_id' => (string) $row[0] );
		}
	}
	foreach ( is_int( $term ) ? array() : $GLOBALS['terms'][ $taxonomy ] as $row ) {
		// Core unslashes the string, so a backslash in a name is lost ("A\B" is looked up as "AB").
		if ( $row[1] === stripslashes( $term ) ) {
			return array( 'term_id' => (string) $row[0], 'term_taxonomy_id' => (string) $row[0] );
		}
	}
	return null;
}

// Term queries, as core's get_terms( slug | name, lang, fields ids ): a name is compared as stored (& as &amp;),
// case-insensitively; lang '' is every language (and Polylang is not there before it is declared). A category row can
// carry a fourth value, the ID of its parent.
function is_taxonomy_hierarchical( $taxonomy ) { return 'category' === $taxonomy; }
function get_terms( $args ) {
	$ids = array();
	foreach ( $GLOBALS['terms'][ $args['taxonomy'] ] as $row ) {
		// A name has its slashes stripped (a backslash survives only when the caller slashed it).
		$hit  = isset( $args['slug'] ) ? $row[2] === $args['slug'] : 0 === strcasecmp( $row[1], preg_replace( '/&(?!#?\w+;)/', '&amp;', stripslashes( $args['name'] ) ) );
		$lang = $args['lang'] ?? '';
		if ( $hit && ( '' === $lang || ( function_exists( 'pll_get_term_language' ) && pll_get_term_language( $row[0] ) === $lang ) ) ) {
			$ids[] = $row[0];
		}
	}
	return $ids;
}
function get_term( $id, $taxonomy ) {
	foreach ( $GLOBALS['terms'][ $taxonomy ] as $row ) {
		if ( $row[0] === $id ) {
			return (object) array( 'term_id' => $row[0], 'name' => $row[1], 'slug' => $row[2], 'parent' => $row[3] ?? 0 );
		}
	}
	return null;
}
function get_ancestors( $id, $taxonomy, $type ) {
	$up   = array();
	$term = get_term( $id, $taxonomy );
	while ( $term && $term->parent ) {
		$up[] = $term->parent;
		$term = get_term( $term->parent, $taxonomy );
	}
	return $up;
}

// Posts: an in-memory table. wp_insert_post() records what it got; $GLOBALS['insert'] = 'error' makes it fail and
// $GLOBALS['force_status'] stands in for a plugin that changes the status on save.
$GLOBALS['posts']    = array();
$GLOBALS['inserted'] = array();
$GLOBALS['next_id']  = 100;
function get_post_type( $id ) { return isset( $GLOBALS['posts'][ $id ] ) ? $GLOBALS['posts'][ $id ]->post_type : false; }
function get_post( $id ) { return isset( $GLOBALS['posts'][ $id ] ) ? clone $GLOBALS['posts'][ $id ] : null; }
function wp_insert_post( $postarr, $wp_error = false ) {
	if ( 'error' === ( $GLOBALS['insert'] ?? '' ) ) {
		return new WP_Error( 'db_insert_error', 'Could not insert post into the database.' );
	}
	$GLOBALS['inserted'][] = $postarr;
	$post                  = new WP_Post();
	$post->ID              = $GLOBALS['next_id']++;
	$post->post_type       = $postarr['post_type'];
	$post->post_status     = $GLOBALS['force_status'] ?? $postarr['post_status'];
	$post->post_content    = $postarr['post_content'];
	$post->post_title      = $postarr['post_title'];
	$post->post_name       = $postarr['post_name'] ?? '';
	$post->post_author     = $postarr['post_author'];
	$post->meta            = $postarr['meta_input'];
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}
function add_post( $id, $fields ) {
	$post = new WP_Post( (object) $fields );
	$post->ID = $id;
	$GLOBALS['posts'][ $id ] = $post;
}
function get_posts( $args ) {
	$GLOBALS['get_posts_args'] = $args;
	$found                     = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( ! in_array( $post->post_type, (array) $args['post_type'], true ) || 'trash' === $post->post_status ) {
			continue;
		}
		if ( isset( $args['name'] ) && $post->post_name !== $args['name'] ) {
			continue;
		}
		if ( in_array( $post->ID, $args['post__not_in'] ?? array(), true ) ) {
			continue;
		}
		if ( isset( $args['meta_query'] ) && ( $post->meta[ $args['meta_query'][0]['key'] ] ?? null ) !== $args['meta_query'][0]['value'] ) {
			continue;
		}
		$found[] = 'ids' === ( $args['fields'] ?? '' ) ? $post->ID : clone $post;
	}
	return $found;
}

// $wpdb with an in-memory options table, enough for the lock rows.
class Fake_WPDB {
	public $options = 'wp_options';
	public $rows    = array();
	public $log     = array();
	public $last_error = '';
	public function suppress_errors( $on = true ) { return false; }
	public function prepare( $query, ...$args ) {
		$i = 0;
		return preg_replace_callback( '/%s/', function () use ( &$i, $args ) { return "'" . addslashes( (string) $args[ $i++ ] ) . "'"; }, $query );
	}
	public function query( $sql ) {
		$this->log[] = $sql;
		if ( preg_match( "/^INSERT IGNORE INTO wp_options \\(option_name, option_value, autoload\\) VALUES \\('([^']*)', '([^']*)', 'off'\\)$/", $sql, $m ) ) {
			if ( isset( $this->rows[ $m[1] ] ) ) {
				return 0;
			}
			$this->rows[ $m[1] ] = $m[2];
			return 1;
		}
		if ( preg_match( "/^UPDATE wp_options SET option_value = '([^']*)' WHERE option_name = '([^']*)' AND option_value = '([^']*)'$/", $sql, $m ) ) {
			if ( ! isset( $this->rows[ $m[2] ] ) || $this->rows[ $m[2] ] !== $m[3] ) {
				return 0;
			}
			$changed             = $m[1] !== $m[3];
			$this->rows[ $m[2] ] = $m[1];
			return $changed ? 1 : 0;
		}
		if ( preg_match( "/^DELETE FROM wp_options WHERE option_name = '([^']*)' AND option_value = '([^']*)'$/", $sql, $m ) ) {
			if ( isset( $this->rows[ $m[1] ] ) && $this->rows[ $m[1] ] === $m[2] ) {
				unset( $this->rows[ $m[1] ] );
				return 1;
			}
			return 0;
		}
		throw new RuntimeException( "Unexpected query: $sql" );
	}
	public function get_var( $sql ) {
		$this->log[] = $sql;
		if ( preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '([^']*)'$/", $sql, $m ) ) {
			return $this->rows[ $m[1] ] ?? null;
		}
		throw new RuntimeException( "Unexpected query: $sql" );
	}
}
$GLOBALS['wpdb'] = new Fake_WPDB();

// The link check (links.php) reads the HTML with WordPress's HTML API, and maps URLs to posts and files.
spl_autoload_register(
	function ( $class ) {
		foreach ( array( '/', '/html-api/' ) as $dir ) {
			$file = ABSPATH . WPINC . $dir . 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
			if ( is_readable( $file ) ) {
				require $file;
				return;
			}
		}
	}
);
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function url_to_postid( $url ) { return $GLOBALS['url_posts'][ $url ] ?? 0; }
function get_attached_file( $id ) { return $GLOBALS['attached_files'][ $id ] ?? false; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['posts'][ $id ]->meta[ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['posts'][ $id ]->meta[ $key ] = $value; return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['posts'][ $id ]->meta[ $key ] ); return true; }
function _doing_it_wrong() {}
function __( $s ) { return $s; }

// WordPress core helpers and fallbacks that WordPress loads at boot.
require ABSPATH . WPINC . '/compat.php';
foreach ( array( 'compat-utf8', 'utf8', 'html-api/html5-named-character-references' ) as $file ) {
	if ( is_readable( ABSPATH . WPINC . "/$file.php" ) ) {
		require_once ABSPATH . WPINC . "/$file.php";
	}
}
require ABSPATH . WPINC . '/class-wp-block-parser-block.php';
require ABSPATH . WPINC . '/class-wp-block-parser-frame.php';
require ABSPATH . WPINC . '/class-wp-block-parser.php';
require ABSPATH . WPINC . '/blocks.php';
require __DIR__ . '/post-types-stub.php';
require $argv[2];

// Writes of update-draft: wp_update_post() applies title, name and excerpt and, like core, saves a revision when one
// of them changed; terms and thumbnails have their own stubs. $GLOBALS['update_fails'] makes wp_update_post() fail.
$GLOBALS['updates']   = array();
$GLOBALS['revisions'] = array();
$GLOBALS['post_terms'] = array();
$GLOBALS['term_writes'] = array();
function wp_update_post( $arr, $wp_error = false ) {
	if ( ! empty( $GLOBALS['update_fails'] ) ) {
		return new WP_Error( 'db_update_error', 'Could not update post in the database.' );
	}
	$GLOBALS['updates'][] = $arr;
	$post                 = $GLOBALS['posts'][ $arr['ID'] ];
	$revise               = false;
	foreach ( array( 'post_title', 'post_name', 'post_excerpt', 'post_content' ) as $key ) {
		if ( isset( $arr[ $key ] ) && $arr[ $key ] !== $post->$key ) {
			$post->$key = isset( $GLOBALS['title_suffix'] ) && 'post_title' === $key ? $arr[ $key ] . $GLOBALS['title_suffix'] : $arr[ $key ];
			$revise = $revise || 'post_name' !== $key;
		}
	}
	if ( $revise ) {
		$GLOBALS['revisions'][ $arr['ID'] ][] = 900 + count( $GLOBALS['revisions'][ $arr['ID'] ] ?? array() );
	}
	return $arr['ID'];
}
function wp_get_post_revisions( $id, $args = array() ) {
	$ids = $GLOBALS['revisions'][ $id ] ?? array();
	return $ids ? array( max( $ids ) => true ) : array();
}
function wp_get_post_terms( $id, $taxonomy, $args = array() ) {
	$GLOBALS['term_reads'][] = $args;
	return $GLOBALS['post_terms'][ $id ][ $taxonomy ] ?? array();
}
function wp_set_post_categories( $id, $ids ) {
	$GLOBALS['term_writes'][]                  = array( 'category', $ids );
	$GLOBALS['post_terms'][ $id ]['category'] = $ids ? $ids : array( 1 );
	return $GLOBALS['post_terms'][ $id ]['category'];
}
function wp_set_post_terms( $id, $ids, $taxonomy ) {
	$GLOBALS['term_writes'][]                  = array( $taxonomy, $ids );
	$GLOBALS['post_terms'][ $id ][ $taxonomy ] = $ids;
	return $ids;
}

$pass = 0;
$fail = 0;
function check( $name, $ok ) {
	global $pass, $fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$ok ? $pass++ : $fail++;
}
function private_call( $method, ...$args ) {
	$m = new ReflectionMethod( 'Spoko_Content_MCP', $method );
	return $m->invoke( null, ...$args );
}
function code( $r ) {
	return is_wp_error( $r ) ? $r->code : null;
}
function para( $text ) {
	return "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
}
$content = para( 'Body' );
function hash_of( $id ) {
	return md5( $GLOBALS['posts'][ $id ]->post_content );
}
// A draft (ID 20) with a title, slug, excerpt, one category, one tag and a featured image.
function reset_draft( array $over = array() ) {
	global $content;
	$GLOBALS['posts'][20] = new WP_Post( (object) ( $over + array(
		'ID'           => 20,
		'post_type'    => 'post',
		'post_status'  => 'draft',
		'post_title'   => 'Old title',
		'post_name'    => 'old-title',
		'post_excerpt' => 'Old excerpt',
		'post_content' => $content,
		'meta'         => array(),
	) ) );
	$GLOBALS['post_terms'][20] = array( 'category' => array( 3 ), 'post_tag' => array( 10 ) );
	$GLOBALS['thumbnails'][20] = 41;
	$GLOBALS['updates']        = array();
	$GLOBALS['term_writes']    = array();
	$GLOBALS['revisions']      = array();
	unset( $GLOBALS['update_fails'], $GLOBALS['thumbnail_fails'], $GLOBALS['title_suffix'] );
	$GLOBALS['wpdb']->rows = array();
	$GLOBALS['wpdb']->log  = array();
}
function update( array $input ) {
	return Spoko_Content_MCP::update_draft( $input + array( 'post_id' => 20, 'expected_hash' => hash_of( 20 ) ) );
}
function unchanged() {
	$p = $GLOBALS['posts'][20];
	return 'Old title' === $p->post_title && 'old-title' === $p->post_name && 'Old excerpt' === $p->post_excerpt
		&& array( 3 ) === $GLOBALS['post_terms'][20]['category'] && array( 10 ) === $GLOBALS['post_terms'][20]['post_tag']
		&& 41 === $GLOBALS['thumbnails'][20] && ! $GLOBALS['updates'] && ! $GLOBALS['term_writes'];
}
add_post( 41, array( 'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg' ) );
add_post( 42, array( 'post_type' => 'attachment', 'post_mime_type' => 'image/png' ) );
add_post( 43, array( 'post_type' => 'attachment', 'post_mime_type' => 'application/pdf' ) );
add_post( 30, array( 'post_type' => 'post', 'post_status' => 'draft', 'post_name' => 'taken', 'post_title' => 'Other' ) );
$GLOBALS['terms']['category'][] = array( 1, 'Uncategorized', 'uncategorized' );
reset_draft();

// ---------------------------------------------------------------------------------------------------------
// Registration and permission
// ---------------------------------------------------------------------------------------------------------

$tool = private_call( 'abilities' )['spoko-content/update-draft'] ?? null;
check( 'update-draft is registered', null !== $tool );
$props = array_keys( $tool['input_schema']['properties'] );
check( 'its fields are the seven, the post, the hash and dry_run', array( 'post_id', 'expected_hash', 'title', 'slug', 'excerpt', 'categories', 'tags', 'featured_media', 'seo', 'dry_run' ) === $props );
check( 'no status, date, author or content field', ! array_intersect( array( 'status', 'post_status', 'date', 'author', 'content', 'markup' ), $props ) );
check( 'fields outside the schema are refused', false === $tool['input_schema']['additionalProperties'] );
check( 'post_id and expected_hash are required', array( 'post_id', 'expected_hash' ) === $tool['input_schema']['required'] );
check( 'featured_media takes 0 to remove the image', 0 === $tool['input_schema']['properties']['featured_media']['minimum'] );
check( 'not destructive, not read-only, idempotent', false === $tool['meta']['annotations']['destructive'] && false === $tool['meta']['annotations']['readonly'] && true === $tool['meta']['annotations']['idempotent'] );
check( 'the description says drafts only and that the hash guards the content only', false !== strpos( $tool['description'], 'DRAFT' ) && false !== strpos( $tool['description'], 'guards the content only' ) );
$GLOBALS['filters']['spoko_content_mcp_create_drafts'] = function () { return false; };
check( 'it stays registered when create-draft is switched off', isset( private_call( 'abilities' )['spoko-content/update-draft'] ) );
unset( $GLOBALS['filters']['spoko_content_mcp_create_drafts'] );
$GLOBALS['filters']['spoko_content_mcp_post_types'] = function () { return array(); };
check( 'with no post type it is not registered', ! isset( private_call( 'abilities' )['spoko-content/update-draft'] ) );
unset( $GLOBALS['filters']['spoko_content_mcp_post_types'] );

check( 'edit_post on the post is the permission', Spoko_Content_MCP::can_update_input_draft( array( 'post_id' => 20 ) ) );
$GLOBALS['uneditable'] = array( 20 );
check( 'without edit_post on that post: refused', ! Spoko_Content_MCP::can_update_input_draft( array( 'post_id' => 20 ) ) );
$GLOBALS['uneditable'] = array();
check( 'no post_id: refused', ! Spoko_Content_MCP::can_update_input_draft( array() ) );

// ---------------------------------------------------------------------------------------------------------
// Title, excerpt, slug
// ---------------------------------------------------------------------------------------------------------

$r = update( array() );
check( 'no field: nothing_to_update', 'nothing_to_update' === code( $r ) && unchanged() );

$hash = hash_of( 20 );
$r    = update( array( 'title' => 'New title' ) );
check( 'a title change is saved', true === $r['saved'] && 'New title' === $GLOBALS['posts'][20]->post_title );
check( 'only the title went to wp_update_post, slashed', 1 === count( $GLOBALS['updates'] ) && array( 'ID' => 20, 'post_title' => 'New title' ) === $GLOBALS['updates'][0] && ! empty( $GLOBALS['slashed'] ) );
check( 'the other fields stay', 'old-title' === $GLOBALS['posts'][20]->post_name && 'Old excerpt' === $GLOBALS['posts'][20]->post_excerpt && array( 3 ) === $GLOBALS['post_terms'][20]['category'] && 41 === $GLOBALS['thumbnails'][20] && ! $GLOBALS['term_writes'] );
check( 'the result has previous and current for the field sent only', array( 'title' => 'Old title' ) === $r['previous'] && array( 'title' => 'New title' ) === $r['current'] && array( 'title' ) === $r['changed'] );
check( 'the content hash is the same and the content untouched', $hash === $r['content_hash'] && $content === $GLOBALS['posts'][20]->post_content );
check( 'the revision is reported', 900 === $r['revision_id'] );
check( 'the write lock is released', array() === $GLOBALS['wpdb']->rows );

// Undo with the previous values.
$r = update( array( 'title' => $r['previous']['title'] ) );
check( 'sending the previous value undoes it', 'Old title' === $GLOBALS['posts'][20]->post_title && true === $r['saved'] );

reset_draft();
$r = update( array( 'title' => 'New title', 'dry_run' => true ) );
check( 'dry_run: the result, nothing written, no lock taken', true === $r['dry_run'] && false === $r['saved'] && array( 'title' ) === $r['changed'] && unchanged() && ! preg_grep( '/INSERT IGNORE/', $GLOBALS['wpdb']->log ?? array() ) );
$r = update( array( 'title' => 'Old title', 'excerpt' => 'Old excerpt', 'slug' => 'old-title' ) );
check( 'the values it already has: saved false, changed empty, no write', false === $r['saved'] && array() === $r['changed'] && unchanged() );
check( 'a no-op has no revision', null === $r['revision_id'] );

$r = update( array( 'title' => '  <b>Bold</b> title ' ) );
check( 'the title is stripped of tags and trimmed, as in create-draft', 'Bold title' === $GLOBALS['posts'][20]->post_title );
reset_draft();
$before = $GLOBALS['updates'];
$r      = update( array( 'title' => ' <i></i> ' ) );
check( 'an empty title is refused', 'no_title' === code( $r ) && unchanged() );

reset_draft();
$r = update( array( 'excerpt' => '<p>New</p> excerpt' ) );
check( 'the excerpt is stripped of tags', 'New excerpt' === $GLOBALS['posts'][20]->post_excerpt && 'Old excerpt' === $r['previous']['excerpt'] );
$r = update( array( 'excerpt' => '' ) );
check( 'an empty excerpt clears it', '' === $GLOBALS['posts'][20]->post_excerpt && true === $r['saved'] );

reset_draft();
$r = update( array( 'slug' => 'New Slug!' ) );
check( 'the slug is sanitized', 'new-slug' === $GLOBALS['posts'][20]->post_name && 'new-slug' === $r['current']['slug'] && 'old-title' === $r['previous']['slug'] );
$r = update( array( 'slug' => '!!!' ) );
check( 'a slug with no usable character is refused', 'bad_slug' === code( $r ) && 'new-slug' === $GLOBALS['posts'][20]->post_name );
$r = update( array( 'slug' => '' ) );
check( 'an empty slug removes it', '' === $GLOBALS['posts'][20]->post_name && true === $r['saved'] && array() === $r['warnings'] );
reset_draft();
$r = update( array( 'slug' => 'taken' ) );
check( 'a slug another post uses: saved, with slug_taken', true === $r['saved'] && 'taken' === $GLOBALS['posts'][20]->post_name && 'slug_taken' === $r['warnings'][0]['code'] && 30 === $r['warnings'][0]['post_id'] );
reset_draft();
$r = update( array( 'slug' => 'old-title', 'title' => 'Other title' ) );
check( 'the post own slug is not slug_taken', array() === $r['warnings'] );

// ---------------------------------------------------------------------------------------------------------
// The post: hash, status, held edit, type
// ---------------------------------------------------------------------------------------------------------

reset_draft();
$r = Spoko_Content_MCP::update_draft( array( 'post_id' => 20, 'expected_hash' => 'stale', 'title' => 'New' ) );
check( 'a stale content hash is refused, nothing written', 'stale_hash' === code( $r ) && unchanged() );
$r = Spoko_Content_MCP::update_draft( array( 'post_id' => 20, 'expected_hash' => 'stale', 'title' => 'New', 'dry_run' => true ) );
check( 'also on a dry run', 'stale_hash' === code( $r ) );
$r = update( array( 'post_id' => 999, 'title' => 'New' ) );
check( 'an unknown post is not_found', 'not_found' === code( $r ) );
$r = update( array( 'post_id' => 41, 'title' => 'New' ) );
check( 'an attachment is not_found', 'not_found' === code( $r ) );

foreach ( array( 'pending', 'publish', 'future', 'private', 'trash', 'auto-draft' ) as $status ) {
	reset_draft( array( 'post_status' => $status ) );
	$r = update( array( 'title' => 'New', 'categories' => array( 'News' ), 'featured_media' => 42 ) );
	check( "status $status: not_a_draft, nothing written", 'not_a_draft' === code( $r ) && false !== strpos( $r->message, $status ) && unchanged() );
}
reset_draft();
$GLOBALS['posts'][20]->meta['_spoko_content_mcp_held_edit'] = array( 'id' => 'abc', 'content' => para( 'Held' ), 'author' => 7 );
$r = update( array( 'title' => 'New', 'expected_hash' => md5( para( 'Held' ) ) ) );
check( 'a draft with a held edit: held_edit, nothing written', 'held_edit' === code( $r ) && unchanged() );
$r = update( array( 'title' => 'New' ) );
check( 'with the hash of the live content the held version is what counts: stale_hash', 'stale_hash' === code( $r ) && unchanged() );
reset_draft( array( 'post_type' => 'page' ) );
$r = update( array( 'title' => 'New page title' ) );
check( 'a page works the same', true === $r['saved'] && 'New page title' === $GLOBALS['posts'][20]->post_title );

reset_draft();
$GLOBALS['uneditable'] = array( 20 );
$r = update( array( 'title' => 'New' ) );
check( 'edit_post is checked again under the lock', 'cannot_edit' === code( $r ) && unchanged() );
$GLOBALS['uneditable'] = array();

// ---------------------------------------------------------------------------------------------------------
// Categories and tags
// ---------------------------------------------------------------------------------------------------------

reset_draft();
$r = update( array( 'categories' => array( 'Volkswagen Polo', 4 ), 'tags' => array( 'seo', 'year-2024' ) ) );
check( 'categories and tags are the complete new list, by name, slug or ID', array( 3, 4 ) !== $GLOBALS['post_terms'][20]['category'] && array( 4 ) === $GLOBALS['post_terms'][20]['category'] && array( 10, 11 ) === $GLOBALS['post_terms'][20]['post_tag'] );
check( 'previous and current are sorted IDs', array( 3 ) === $r['previous']['categories'] && array( 4 ) === $r['current']['categories'] && array( 10 ) === $r['previous']['tags'] && array( 10, 11 ) === $r['current']['tags'] );
check( 'only terms changed: no wp_update_post, no revision', ! $GLOBALS['updates'] && null === $r['revision_id'] && array( 'categories', 'tags' ) === $r['changed'] );
check( 'terms are written as IDs', array( array( 'category', array( 4 ) ), array( 'post_tag', array( 10, 11 ) ) ) === $GLOBALS['term_writes'] );

reset_draft();
$r = update( array( 'tags' => array( 'seo' ) ) );
check( 'the same terms: nothing to write', false === $r['saved'] && array() === $r['changed'] && ! $GLOBALS['term_writes'] );
$r = update( array( 'tags' => array() ) );
check( 'an empty list removes every tag', true === $r['saved'] && array() === $GLOBALS['post_terms'][20]['post_tag'] && array() === $r['current']['tags'] && array( 10 ) === $r['previous']['tags'] );
check( 'categories stay when only tags were sent', array( 3 ) === $GLOBALS['post_terms'][20]['category'] );
$r = update( array( 'categories' => array() ) );
check( 'an empty category list leaves the default category, and current says so', true === $r['saved'] && array( 1 ) === $GLOBALS['post_terms'][20]['category'] && array( 1 ) === $r['current']['categories'] && array() === $r['warnings'] );

// A draft that has only the default category: [] is the effective default, so nothing changes (dry run, real call, repeat).
reset_draft();
$GLOBALS['post_terms'][20]['category'] = array( 1 );
$r = update( array( 'categories' => array(), 'dry_run' => true ) );
check( 'dry run: [] on a draft with only the default category is no change, and reports the default', true === $r['dry_run'] && array() === $r['changed'] && array( 1 ) === $r['current']['categories'] && array( 1 ) === $r['previous']['categories'] );
$r = update( array( 'categories' => array() ) );
check( 'real call: nothing written, no revision, no warning', false === $r['saved'] && array() === $r['changed'] && ! $GLOBALS['term_writes'] && ! $GLOBALS['updates'] && array() === $r['warnings'] );
$r = update( array( 'categories' => array(), 'tags' => array() ) );
check( 'with tags: [] only the tags change, and they are a real empty list', true === $r['saved'] && array( 'tags' => array() ) === array_intersect_key( $r['current'], array( 'tags' => 1 ) ) && array( 'tags' ) === $r['changed'] && array( array( 'post_tag', array() ) ) === $GLOBALS['term_writes'] );
$r = update( array( 'categories' => array( 1 ) ) );
check( 'the explicit default category is the same as []', false === $r['saved'] && array() === $r['changed'] );

reset_draft();
$r = update( array( 'title' => 'New', 'tags' => array( 'seo', 'no such tag' ), 'categories' => array( 'ghost' ) ) );
check( 'an unknown term refuses the whole call, title included', 'unknown_term' === code( $r ) && unchanged() );
check( 'it lists them and names both fields', array( 'categories' => array( 'ghost' ), 'tags' => array( 'no such tag' ) ) === $r->data['unknown'] );
$r = update( array( 'tags' => array( 'no such tag' ), 'dry_run' => true ) );
check( 'also on a dry run', 'unknown_term' === code( $r ) );

$GLOBALS['caps'] = array( 'edit_posts', 'assign_categories' );
$r               = update( array( 'tags' => array( 'seo' ) ) );
check( 'without assign_terms: cannot_assign_terms', 'cannot_assign_terms' === code( $r ) && unchanged() );
$r = update( array( 'tags' => array() ) );
check( 'also to remove every tag', 'cannot_assign_terms' === code( $r ) && unchanged() );
$r = update( array( 'title' => 'Only the title' ) );
check( 'a title change needs no assign_terms', true === $r['saved'] );
$GLOBALS['caps'] = array( 'edit_posts', 'edit_pages', 'assign_categories', 'assign_post_tags', 'unfiltered_html' );

reset_draft( array( 'post_type' => 'page' ) );
$r = update( array( 'tags' => array() ) );
check( 'clearing a taxonomy the type does not have: nothing to do', false === $r['saved'] && ! $GLOBALS['term_writes'] );
$r = update( array( 'tags' => array( 'seo' ) ) );
check( 'naming terms of it: unknown_term, as create-draft', 'unknown_term' === code( $r ) );

// A name that fits more than one term is refused, as in create-draft (#71): nothing is written.
$GLOBALS['terms']['category'][] = array( 40, 'Silnik', 'silnik' );
$GLOBALS['terms']['category'][] = array( 41, 'Turbo test', 'turbo-test' );
$GLOBALS['terms']['category'][] = array( 42, 'Turbo test', 'turbo-test-2', 40 );
$GLOBALS['terms']['post_tag'][] = array( 43, 'Twin', 'twin' );
$GLOBALS['terms']['post_tag'][] = array( 44, 'Twin', 'twin-2' );
reset_draft();
$r = update( array( 'title' => 'New', 'categories' => array( 'Turbo test' ) ) );
check( 'a category name that fits two terms refuses the whole call, title included: ambiguous_term', 'ambiguous_term' === code( $r ) && unchanged() );
check( 'with the candidates (term_id, slug, parent, path)', array( array( 'name' => 'Turbo test', 'candidates' => array(
	array( 'term_id' => 41, 'name' => 'Turbo test', 'slug' => 'turbo-test', 'parent' => 0, 'path' => 'Turbo test' ),
	array( 'term_id' => 42, 'name' => 'Turbo test', 'slug' => 'turbo-test-2', 'parent' => 40, 'path' => 'Silnik > Turbo test' ),
) ) ) === $r->data['ambiguous']['categories'] );
$r = update( array( 'categories' => array( 'Turbo test' ), 'dry_run' => true ) );
check( 'also on a dry run', 'ambiguous_term' === code( $r ) && unchanged() );
$r = update( array( 'tags' => array( 'Twin', 'seo' ), 'categories' => array( 'Turbo test', 'News' ) ) );
check( 'every ambiguous name of both fields is listed, nothing is written', 'ambiguous_term' === code( $r ) && 'Twin' === $r->data['ambiguous']['tags'][0]['name'] && 'Turbo test' === $r->data['ambiguous']['categories'][0]['name'] && unchanged() );
$r = update( array( 'categories' => array( 'turbo-test-2' ) ) );
check( 'the slug of one of them resolves', true === $r['saved'] && array( 42 ) === $r['current']['categories'] && array( 42 ) === $GLOBALS['post_terms'][20]['category'] );
$r = update( array( 'categories' => array( 41 ), 'tags' => array( '44' ) ) );
check( 'so do IDs', true === $r['saved'] && array( 41 ) === $GLOBALS['post_terms'][20]['category'] && array( 44 ) === $GLOBALS['post_terms'][20]['post_tag'] );
reset_draft();
$r = update( array( 'categories' => array( 'News' ), 'tags' => array( 'seo' ) ) );
check( 'a name that fits one term works as before', false === $r['saved'] && array() === $r['changed'] );

// ---------------------------------------------------------------------------------------------------------
// Featured image
// ---------------------------------------------------------------------------------------------------------

reset_draft();
$r = update( array( 'featured_media' => 42 ) );
check( 'the featured image is set', true === $r['saved'] && 42 === $GLOBALS['thumbnails'][20] && 41 === $r['previous']['featured_media'] && 42 === $r['current']['featured_media'] && array( 'featured_media' ) === $r['changed'] );
$r = update( array( 'featured_media' => 0 ) );
check( '0 removes it', true === $r['saved'] && ! isset( $GLOBALS['thumbnails'][20] ) && 0 === $r['current']['featured_media'] && 42 === $r['previous']['featured_media'] );
$r = update( array( 'featured_media' => 0 ) );
check( 'removing none is a no-op', false === $r['saved'] && array() === $r['changed'] );
reset_draft();
foreach ( array( 43 => 'not an image', 999 => 'missing', 20 => 'not an attachment' ) as $id => $why ) {
	$r = update( array( 'title' => 'New', 'featured_media' => $id ) );
	check( "featured_media $why: bad_media, nothing written", 'bad_media' === code( $r ) && unchanged() );
}
$GLOBALS['unreadable'] = array( 42 );
$r                     = update( array( 'featured_media' => 42 ) );
check( 'an image the user cannot read: bad_media', 'bad_media' === code( $r ) && unchanged() );
$GLOBALS['unreadable'] = array();
$GLOBALS['thumbnail_fails'] = true;
$r = update( array( 'featured_media' => 42, 'title' => 'New' ) );
check( 'WordPress not setting the image: the title is saved, a warning and the real value', true === $r['saved'] && 'New' === $GLOBALS['posts'][20]->post_title && 41 === $r['current']['featured_media'] && 'featured_media' === $r['warnings'][0]['field'] && array( 'title' ) === $r['changed'] );

// ---------------------------------------------------------------------------------------------------------
// Several fields, failures, what WordPress changed
// ---------------------------------------------------------------------------------------------------------

reset_draft();
$r = update( array( 'title' => 'T', 'slug' => 's', 'excerpt' => 'E', 'categories' => array( 'News' ), 'tags' => array( 'seo' ), 'featured_media' => 42 ) );
check( 'all fields in one call: one wp_update_post', true === $r['saved'] && 1 === count( $GLOBALS['updates'] ) && array( 'ID', 'post_title', 'post_excerpt', 'post_name' ) === array_keys( $GLOBALS['updates'][0] ) );
check( 'changed lists only what changed', array( 'title', 'excerpt', 'slug', 'featured_media' ) === $r['changed'] );
check( 'one revision', 900 === $r['revision_id'] && 1 === count( $GLOBALS['revisions'][20] ) );

reset_draft();
$GLOBALS['update_fails'] = true;
$r                       = update( array( 'title' => 'New', 'tags' => array( 'seo', '2024' ), 'featured_media' => 42 ) );
check( 'wp_update_post failing: its error, no term or image written', 'db_update_error' === code( $r ) && ! $GLOBALS['term_writes'] && 41 === $GLOBALS['thumbnails'][20] );

reset_draft();
$GLOBALS['title_suffix'] = ' (edited by a plugin)';
$r                       = update( array( 'title' => 'New' ) );
check( 'a title another plugin changed on save: current is what is stored, with a warning', 'New (edited by a plugin)' === $r['current']['title'] && 'field_not_as_requested' === $r['warnings'][0]['code'] && 'title' === $r['warnings'][0]['field'] );

reset_draft();
$GLOBALS['wpdb']->rows['_spoko_content_mcp_lock_20'] = time() . ':other';
$GLOBALS['lock_wait_test'] = true;
$wait = new ReflectionProperty( 'Spoko_Content_MCP', 'lock_wait' );
$wait->setValue( null, 0.3 );
$r = update( array( 'title' => 'New' ) );
check( 'another write holds the post lock: post_busy, nothing written', 'post_busy' === code( $r ) && unchanged() );
$wait->setValue( null, 10 );
$GLOBALS['wpdb']->rows = array();

// ---------------------------------------------------------------------------------------------------------
// Polylang: terms in the language of the post, the other translations untouched
// ---------------------------------------------------------------------------------------------------------

if ( true ) {
	function pll_get_post_language( $id ) { return $GLOBALS['languages'][ $id ] ?? false; }
	function pll_get_term_language( $id ) { return array( 10 => 'en', 11 => 'en', 12 => 'pl' )[ $id ] ?? false; }
	function pll_get_term( $id, $lang ) { return array( 10 => array( 'en' => 10, 'pl' => 12 ), 11 => array( 'en' => 11 ), 12 => array( 'en' => 10, 'pl' => 12 ) )[ $id ][ $lang ] ?? false; }
}
// Posts 20 (pl) and 21 (en) are translations of each other.
reset_draft();
$GLOBALS['languages'] = array( 20 => 'pl', 21 => 'en' );
$other                = new WP_Post( (object) array( 'ID' => 21, 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'English', 'post_name' => 'english', 'post_content' => $content ) );
$GLOBALS['posts'][21] = $other;
$GLOBALS['post_terms'][21] = array( 'category' => array( 3 ), 'post_tag' => array( 10 ) );
$GLOBALS['post_terms'][20]['post_tag'] = array( 12 );
$r = update( array( 'tags' => array( 'seo' ), 'slug' => 'polski', 'title' => 'Polski' ) );
check( 'the tag is taken in the language of the post (12, not 10), so nothing changes', array( 12 ) === $r['current']['tags'] && array( 'title', 'slug' ) === $r['changed'] );
$r = update( array( 'tags' => array( 'seo', 11 ) ) );
check( 'a tag with no translation in the language of the post is unknown', 'unknown_term' === code( $r ) );
check( 'the other translation is untouched', 'English' === $GLOBALS['posts'][21]->post_title && 'english' === $GLOBALS['posts'][21]->post_name && array( 10 ) === $GLOBALS['post_terms'][21]['post_tag'] && array( 3 ) === $GLOBALS['post_terms'][21]['category'] );
check( 'the terms of every language are read to compare', array( '' ) === array_unique( array_column( $GLOBALS['term_reads'], 'lang' ) ) );

// SEO fields.
reset_draft();
$GLOBALS['languages'] = array();
$r = update( array( 'title' => 'With SEO', 'seo' => array( 'title' => 'T' ) ) );
check( 'no SEO plugin: seo_inactive, and the title sent with it is not saved', 'seo_inactive' === code( $r ) && 'With SEO' !== $GLOBALS['posts'][20]->post_title );
$GLOBALS['filters']['spoko_content_mcp_seo_meta'] = function () { return Spoko_Content_MCP_Fields::RANK_MATH; };
$r = update( array( 'seo' => array( 'title' => 'T', 'focus_keyword' => 'abs, polo' ) ) );
check( 'SEO fields alone are saved to the post meta', true === $r['saved'] && array( 'seo' ) === $r['changed'] && 'T' === $GLOBALS['posts'][20]->meta['rank_math_title'] && 'abs, polo' === $GLOBALS['posts'][20]->meta['rank_math_focus_keyword'] && array() === $r['warnings'] );
$r = update( array( 'seo' => array( 'title' => 'T' ) ) );
check( 'the same value is not a change', false === $r['saved'] && array() === $r['changed'] );
$r = update( array( 'seo' => array( 'title' => '' ) ) );
check( 'an empty value deletes the meta', 'T' === $r['previous']['seo']['title'] && ! isset( $GLOBALS['posts'][20]->meta['rank_math_title'] ) );
unset( $GLOBALS['filters']['spoko_content_mcp_seo_meta'] );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
