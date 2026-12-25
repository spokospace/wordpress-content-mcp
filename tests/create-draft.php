<?php
/**
 * Tests for create-draft with WordPress's real block parser and serializer and stubs for the rest: the draft-only
 * status, the permission check, HTML filtering, terms, the featured image, source_key duplicates and their lock,
 * warnings, Polylang and the off switch.
 *
 * Run: php tests/create-draft.php /path/to/wordpress spoko-content-mcp.php
 */

define( 'ABSPATH', $argv[1] . '/' );
define( 'WPINC', 'wp-includes' );

$GLOBALS['filters'] = array();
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
	public $post_parent = 0; public $post_mime_type = ''; public $post_name = ''; public $post_author = 0; public $meta = array(); public $filter = '';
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
	$GLOBALS['get_terms_calls'][] = $args;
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
function para( $text ) {
	return "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
}
function create( array $input ) {
	return Spoko_Content_MCP::create_draft( $input + array( 'title' => 'Hello', 'markup' => para( 'One' ) ) );
}
function warning_codes( $r ) {
	return array_column( $r['warnings'], 'code' );
}
function inserted_count() {
	return count( $GLOBALS['inserted'] );
}

// ---------------------------------------------------------------------------------------------------------
// Registration and permission
// ---------------------------------------------------------------------------------------------------------

$abilities = private_call( 'abilities' );
$tool      = $abilities['spoko-content/create-draft'] ?? null;
check( 'create-draft is registered by default', null !== $tool );
check( 'its schema has no status, date or author field', ! array_intersect( array( 'status', 'post_status', 'date', 'author' ), array_keys( $tool['input_schema']['properties'] ) ) );
check( 'fields outside the schema are refused', false === $tool['input_schema']['additionalProperties'] );
check( 'title and markup are required', array( 'title', 'markup' ) === $tool['input_schema']['required'] );
check( 'markup has the same limit as the other write tools', 1000000 === $tool['input_schema']['properties']['markup']['maxLength'] );
check( 'not destructive, not read-only', false === $tool['meta']['annotations']['destructive'] && false === $tool['meta']['annotations']['readonly'] );
check( 'the description says it never publishes', false !== strpos( $tool['description'], 'never publishes' ) );

$GLOBALS['filters']['spoko_content_mcp_create_drafts'] = function () { return false; };
check( 'the filter turns it off', ! isset( private_call( 'abilities' )['spoko-content/create-draft'] ) );
unset( $GLOBALS['filters']['spoko_content_mcp_create_drafts'] );

$GLOBALS['caps'] = array( 'edit_posts' );
check( 'edit_posts may create a post', Spoko_Content_MCP::can_create_input_post( array( 'post_type' => 'post' ) ) );
check( 'post is the default type', Spoko_Content_MCP::can_create_input_post( array() ) );
check( 'a page needs edit_pages', ! Spoko_Content_MCP::can_create_input_post( array( 'post_type' => 'page' ) ) );
check( 'other post types are refused', ! Spoko_Content_MCP::can_create_input_post( array( 'post_type' => 'attachment' ) ) );
$GLOBALS['caps'] = array();
check( 'without edit_posts nothing', ! Spoko_Content_MCP::can_create_input_post( array( 'post_type' => 'post' ) ) );

// Custom post types (#4): those the block editor opens, each with its own create_posts capability.
$GLOBALS['caps'] = array( 'edit_posts' );
check( 'a custom type needs its own create_posts', ! Spoko_Content_MCP::can_create_input_post( array( 'post_type' => 'case_study' ) ) );
$GLOBALS['caps'] = array( 'edit_case_studies' );
check( 'with it a custom type may be created', Spoko_Content_MCP::can_create_input_post( array( 'post_type' => 'case_study' ) ) );
$GLOBALS['caps'] = array( 'edit_posts' );
check( 'a custom type outside the REST API is refused', ! Spoko_Content_MCP::can_create_input_post( array( 'post_type' => 'legacy' ) ) );
check( 'the post_type enum lists posts, pages and block-editor custom types', array( 'post', 'page', 'case_study' ) === private_call( 'abilities' )['spoko-content/create-draft']['input_schema']['properties']['post_type']['enum'] );
check( 'find-posts takes the same types and any', array( 'post', 'page', 'case_study', 'any' ) === private_call( 'abilities' )['spoko-content/find-posts']['input_schema']['properties']['post_type']['enum'] );
$GLOBALS['filters']['spoko_content_mcp_post_types'] = function ( $types ) { return array( 'post', 'legacy', 'attachment', 'nope', 7 ); };
check( 'the filter extends and narrows; attachment and unknown types are dropped', array( 'post', 'legacy' ) === Spoko_Content_MCP::post_types() );
check( 'a type the filter added may be created', Spoko_Content_MCP::can_create_input_post( array( 'post_type' => 'legacy' ) ) );
$GLOBALS['caps'] = array( 'edit_posts', 'edit_case_studies' );
$GLOBALS['filters']['spoko_content_mcp_post_types'] = function () { return array( 'case_study' ); };
check( 'post filtered out: a call without post_type checks the first type', Spoko_Content_MCP::can_create_input_post( array() ) );
$GLOBALS['filters']['spoko_content_mcp_post_types'] = function () { return array(); };
$empty = private_call( 'abilities' );
check( 'an empty list: no create-draft, find-posts takes only any', ! isset( $empty['spoko-content/create-draft'] ) && array( 'any' ) === $empty['spoko-content/find-posts']['input_schema']['properties']['post_type']['enum'] );
unset( $GLOBALS['filters']['spoko_content_mcp_post_types'] );
check( 'a custom type without an edit screen is not in the list', ! in_array( 'hidden_store', Spoko_Content_MCP::post_types(), true ) );
$GLOBALS['caps'] = array( 'edit_posts', 'edit_pages', 'assign_categories', 'assign_post_tags', 'unfiltered_html' );

// ---------------------------------------------------------------------------------------------------------
// Creating a draft
// ---------------------------------------------------------------------------------------------------------

$markup = para( 'One' ) . "\n" . "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Two</h2>\n<!-- /wp:heading -->";
$r      = create( array( 'title' => ' <b>Hello</b> world ', 'markup' => $markup, 'excerpt' => '<i>Short</i>', 'slug' => 'Hello World!', 'status' => 'publish' ) );
$sent   = end( $GLOBALS['inserted'] );
$saved  = $GLOBALS['posts'][ $r['post_id'] ];
check( 'saved as a draft', true === $r['saved'] && 'draft' === $r['status'] && 'draft' === $sent['post_status'] );
check( 'a status in the input is ignored', 'draft' === $saved->post_status );
check( 'author is the current user', 7 === $sent['post_author'] );
check( 'title and excerpt are plain text', 'Hello world' === $sent['post_title'] && 'Short' === $sent['post_excerpt'] );
check( 'slug sanitized', 'hello-world' === $sent['post_name'] && 'hello-world' === $r['slug'] );
check( 'blocks separated by a blank line', para( 'One' ) . "\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Two</h2>\n<!-- /wp:heading -->" === $saved->post_content );
check( 'top-level paths are 0 and 2, as get-outline counts them', array( 'core/paragraph', null, 'core/heading' ) === array_column( parse_blocks( $saved->post_content ), 'blockName' ) );
check( 'content_hash matches the saved content', md5( $saved->post_content ) === $r['content_hash'] );
check( 'edit and preview links', false !== strpos( $r['edit_link'], 'post=' . $r['post_id'] ) && false !== strpos( $r['preview_link'], 'preview=true' ) );
check( 'marked as made by the agent', isset( $sent['meta_input']['_spoko_content_mcp_created'] ) && ! isset( $sent['meta_input']['_spoko_content_mcp_source_key'] ) );
check( 'the insert gets slashed data', ! empty( $GLOBALS['slashed'] ) );
check( 'no lock without source_key', ! $GLOBALS['wpdb']->log );
check( 'nothing filtered, no warnings', false === $r['content_filtered_on_save'] && array() === $r['warnings'] );

$r = create( array( 'post_type' => 'page' ) );
check( 'a page can be created', 'page' === end( $GLOBALS['inserted'] )['post_type'] && true === $r['saved'] );
$r = create( array( 'post_type' => 'case_study' ) );
check( 'a custom type draft can be created', 'case_study' === end( $GLOBALS['inserted'] )['post_type'] && true === $r['saved'] && 'case_study' === $r['post_type'] );
check( 'a viewable type has a preview link', is_string( $r['preview_link'] ) && '' !== $r['preview_link'] );
$GLOBALS['not_viewable'] = array( 'case_study' );
$r = create( array( 'post_type' => 'case_study' ) );
check( 'a type that is not publicly viewable has preview_link null', true === $r['saved'] && null === $r['preview_link'] );
$GLOBALS['not_viewable'] = array();
$GLOBALS['caps'][]       = 'edit_case_studies';
$GLOBALS['filters']['spoko_content_mcp_post_types'] = function () { return array( 'case_study' ); };
$r = create( array() );
check( 'post filtered out: a draft without post_type gets the first type', true === $r['saved'] && 'case_study' === end( $GLOBALS['inserted'] )['post_type'] );
unset( $GLOBALS['filters']['spoko_content_mcp_post_types'] );

// Dry run.
$before = inserted_count();
$r      = create( array( 'dry_run' => true, 'source_key' => 'posts/dry.md' ) );
check( 'dry run inserts nothing', $before === inserted_count() && true === $r['dry_run'] && false === $r['saved'] );
check( 'dry run returns the would-be hash', md5( para( 'One' ) ) === $r['content_hash'] );
check( 'dry run takes no lock', ! $GLOBALS['wpdb']->log );

// Refusals before anything is inserted.
$before = inserted_count();
$r      = create( array( 'title' => '<b></b>' ) );
check( 'empty title refused', is_wp_error( $r ) && 'no_title' === $r->code );
$r = create( array( 'markup' => '<p>loose</p>' ) );
check( 'HTML outside blocks refused', is_wp_error( $r ) && 'freeform_html' === $r->code );
$r = create( array( 'markup' => '<script>alert(1)</script>' ) );
check( 'markup that is only a script leaves no blocks', is_wp_error( $r ) && in_array( $r->code, array( 'no_blocks', 'freeform_html' ), true ) );
check( 'nothing inserted by refused calls', $before === inserted_count() );
// The content is re-serialized from the parsed blocks, so an unclosed block comes out closed.
$r = create( array( 'markup' => "<!-- wp:group -->\n<div>" . para( 'x' ) ) );
check( 'an unclosed block is closed by the serializer', ! is_wp_error( $r ) && array() === private_call( 'find_problems', $GLOBALS['posts'][ $r['post_id'] ]->post_content ) && 1 === substr_count( $GLOBALS['posts'][ $r['post_id'] ]->post_content, '<!-- /wp:group -->' ) );

// ---------------------------------------------------------------------------------------------------------
// HTML filtering, as for every other write
// ---------------------------------------------------------------------------------------------------------

$script = "<!-- wp:paragraph -->\n<p>Hi<script>alert(1)</script></p>\n<!-- /wp:paragraph -->";
$GLOBALS['caps'] = array( 'edit_posts' );
$GLOBALS['kses_calls'] = array();
$r = create( array( 'markup' => $script ) );
check( 'without unfiltered_html: wp_kses_post, script removed', array( 'kses_post' ) === $GLOBALS['kses_calls'] && false === strpos( $GLOBALS['posts'][ $r['post_id'] ]->post_content, '<script>' ) && true === $r['content_filtered_on_save'] );
$GLOBALS['caps'] = array( 'edit_posts', 'edit_pages', 'assign_categories', 'assign_post_tags', 'unfiltered_html' );
$GLOBALS['kses_calls'] = array();
$r = create( array( 'markup' => $script ) );
check( 'with unfiltered_html: still filtered by default', array( 'kses' ) === $GLOBALS['kses_calls'] && false === strpos( $GLOBALS['posts'][ $r['post_id'] ]->post_content, '<script>' ) );
$GLOBALS['filters']['spoko_content_mcp_allow_unfiltered_html'] = function ( $allow, $post ) {
	$GLOBALS['filter_post'] = $post;
	return true;
};
$r = create( array( 'markup' => $script ) );
check( 'opt-in keeps it', false !== strpos( $GLOBALS['posts'][ $r['post_id'] ]->post_content, '<script>' ) );
check( 'the filter gets an unsaved WP_Post of the right type', $GLOBALS['filter_post'] instanceof WP_Post && 0 === $GLOBALS['filter_post']->ID && 'post' === $GLOBALS['filter_post']->post_type && 'draft' === $GLOBALS['filter_post']->post_status );
unset( $GLOBALS['filters']['spoko_content_mcp_allow_unfiltered_html'] );

// ---------------------------------------------------------------------------------------------------------
// Terms
// ---------------------------------------------------------------------------------------------------------

$r    = create( array( 'categories' => array( 'NEWS', 'volkswagen-polo', 3 ), 'tags' => array( 'seo', '2024', 10 ) ) );
$sent = end( $GLOBALS['inserted'] );
check( 'categories by name, slug and ID, without duplicates', array( 3, 4 ) === $sent['post_category'] && array( 3, 4 ) === $r['categories'] );
check( 'tags passed as IDs, so no tag is created; "2024" is a name before an ID', array( 10, 11 ) === $sent['tags_input'] && array( 10, 11 ) === $r['tags'] );

$before = inserted_count();
$r      = create( array( 'categories' => array( 'News', 'Nope' ), 'tags' => array( 'missing' ) ) );
check( 'unknown terms refused with the list', is_wp_error( $r ) && 'unknown_term' === $r->code && array( 'categories' => array( 'Nope' ), 'tags' => array( 'missing' ) ) === $r->data['unknown'] );
$r = create( array( 'post_type' => 'page', 'categories' => array( 'News' ) ) );
check( 'a page takes no categories', is_wp_error( $r ) && 'unknown_term' === $r->code );
check( 'the unknown_term message points to create-term while it is on', false !== strpos( $r->message, 'create-term' ) );
$GLOBALS['options'][ Spoko_Content_MCP::SETTINGS_OPTION ] = array( 'create_terms' => false );
$r2 = create( array( 'categories' => array( 'Nope' ) ) );
check( 'and does not once it is off', 'unknown_term' === $r2->code && false === strpos( $r2->message, 'create-term' ) );
unset( $GLOBALS['options'][ Spoko_Content_MCP::SETTINGS_OPTION ] );
$GLOBALS['caps'] = array( 'edit_posts' );
$r = create( array( 'tags' => array( 'seo' ) ) );
check( 'assigning needs assign_terms', is_wp_error( $r ) && 'cannot_assign_terms' === $r->code );
$GLOBALS['caps'] = array( 'edit_posts', 'edit_pages', 'assign_categories', 'assign_post_tags', 'unfiltered_html' );
check( 'nothing inserted when terms are refused', $before === inserted_count() );

// ---------------------------------------------------------------------------------------------------------
// Featured image
// ---------------------------------------------------------------------------------------------------------

add_post( 50, array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/jpeg' ) );
// Files on disk for the link check: attachment 50 and the library images used below.
$files = array( '2026/12/a.jpg', '2026/12/no-id.jpg', '2026/12/public.jpg', '2026/12/relative.jpg' );
foreach ( $files as $file ) {
	@mkdir( dirname( $GLOBALS['upload_basedir'] . '/' . $file ), 0777, true );
	touch( $GLOBALS['upload_basedir'] . '/' . $file );
}
register_shutdown_function(
	function () use ( $files ) {
		foreach ( $files as $file ) {
			@unlink( $GLOBALS['upload_basedir'] . '/' . $file );
		}
		@rmdir( $GLOBALS['upload_basedir'] . '/2026/12' );
		@rmdir( $GLOBALS['upload_basedir'] . '/2026' );
		@rmdir( $GLOBALS['upload_basedir'] );
	}
);
$GLOBALS['attached_files'][50]                   = $GLOBALS['upload_basedir'] . '/2026/12/a.jpg';
$GLOBALS['posts'][50]->meta['_wp_attached_file'] = '2026/12/a.jpg';
add_post( 51, array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'application/pdf' ) );
add_post( 52, array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/png', 'post_parent' => 60 ) );
$r = create( array( 'featured_media' => 50 ) );
check( 'featured image set', 50 === ( $GLOBALS['thumbnails'][ $r['post_id'] ] ?? null ) && 50 === $r['featured_media'] );
$before = inserted_count();
$r1     = create( array( 'featured_media' => 51 ) );
$r2     = create( array( 'featured_media' => 999 ) );
$GLOBALS['unreadable'] = array( 52, 60 );
$r3 = create( array( 'featured_media' => 52 ) );
$GLOBALS['unreadable'] = array();
check( 'a PDF, a missing ID and an unreadable image are all bad_media', is_wp_error( $r1 ) && is_wp_error( $r2 ) && is_wp_error( $r3 ) && array( 'bad_media', 'bad_media', 'bad_media' ) === array( $r1->code, $r2->code, $r3->code ) );
check( 'one message for missing and unreadable', $r2->message === str_replace( '52', '999', $r3->message ) );
check( 'nothing inserted for a bad featured image', $before === inserted_count() );

// ---------------------------------------------------------------------------------------------------------
// source_key: duplicates and the lock
// ---------------------------------------------------------------------------------------------------------

$GLOBALS['wpdb']->log = array();
$r1       = create( array( 'source_key' => 'content/posts/a.md' ) );
$lock_row = '_spoko_content_mcp_lock_src_' . md5( 'post:content/posts/a.md' );
check( 'source_key stored', 'content/posts/a.md' === $GLOBALS['posts'][ $r1['post_id'] ]->meta['_spoko_content_mcp_source_key'] );
check( 'the create took the lock on the key and released it', false !== strpos( implode( "\n", $GLOBALS['wpdb']->log ), $lock_row ) && ! $GLOBALS['wpdb']->rows );
$before = inserted_count();
$r2     = create( array( 'source_key' => 'content/posts/a.md' ) );
check( 'a second create with the key: draft_exists with the post', is_wp_error( $r2 ) && 'draft_exists' === $r2->code && $r1['post_id'] === $r2->data['post_id'] && 'draft' === $r2->data['status'] );
$r3 = create( array( 'source_key' => 'content/posts/a.md', 'dry_run' => true ) );
check( 'a dry run reports it too', is_wp_error( $r3 ) && 'draft_exists' === $r3->code );
check( 'no second draft', $before === inserted_count() );
$r4 = create( array( 'source_key' => 'content/posts/a.md', 'post_type' => 'page' ) );
check( 'the key is per post type', true === $r4['saved'] );
$GLOBALS['posts'][ $r1['post_id'] ]->post_status = 'publish';
$r5 = create( array( 'source_key' => 'content/posts/a.md' ) );
check( 'a published post with the key also blocks it', is_wp_error( $r5 ) && 'publish' === $r5->data['status'] );
$GLOBALS['uneditable'] = array( $r1['post_id'] );
$r5b = create( array( 'source_key' => 'content/posts/a.md' ) );
check( "someone else's post: draft_exists without its ID or status", is_wp_error( $r5b ) && 'draft_exists' === $r5b->code && '' === $r5b->data && false === strpos( $r5b->message, (string) $r1['post_id'] ) );
$GLOBALS['uneditable'] = array();
$GLOBALS['posts'][ $r1['post_id'] ]->post_status = 'trash';
$r6 = create( array( 'source_key' => 'content/posts/a.md' ) );
check( 'a trashed one does not', true === $r6['saved'] );

// Another create with the same key holds the lock: this one waits, then post_busy, and inserts nothing.
$wait = new ReflectionProperty( 'Spoko_Content_MCP', 'lock_wait' );
$wait->setValue( null, 0.3 );
$GLOBALS['wpdb']->rows[ '_spoko_content_mcp_lock_src_' . md5( 'post:content/posts/b.md' ) ] = time() . ':other';
$before = inserted_count();
$r      = create( array( 'source_key' => 'content/posts/b.md' ) );
check( 'held lock on the key: post_busy, nothing inserted', is_wp_error( $r ) && 'post_busy' === $r->code && $before === inserted_count() );
check( 'the message speaks of the source_key, not a post', false !== strpos( $r->message, 'source_key' ) );
$GLOBALS['wpdb']->rows = array();

$GLOBALS['insert'] = 'error';
$r                 = create( array( 'source_key' => 'content/posts/c.md' ) );
check( 'an insert error is passed through and the lock released', is_wp_error( $r ) && 'db_insert_error' === $r->code && ! $GLOBALS['wpdb']->rows );
unset( $GLOBALS['insert'] );

// ---------------------------------------------------------------------------------------------------------
// Warnings
// ---------------------------------------------------------------------------------------------------------

add_post( 70, array( 'post_type' => 'post', 'post_status' => 'publish', 'post_name' => 'taken' ) );
$r = create( array( 'slug' => 'taken' ) );
check( 'slug in use: warning with the other post', array( 'slug_taken' ) === warning_codes( $r ) && 70 === $r['warnings'][0]['post_id'] && true === $r['saved'] );

$r = create( array( 'slug' => '???' ) );
check( 'a slug with nothing usable is refused', is_wp_error( $r ) && 'bad_slug' === $r->code );
$r = create( array( 'slug' => '  ' ) );
check( 'a blank slug is left out', true === $r['saved'] && null === $r['slug'] );

$GLOBALS['thumbnail_fails'] = true;
$r = create( array( 'featured_media' => 50 ) );
check( 'a featured image WordPress did not set is reported', null === $r['featured_media'] && array( 'featured_media_not_set' ) === warning_codes( $r ) );
unset( $GLOBALS['thumbnail_fails'] );

$image = function ( $attrs, $src ) {
	return '<!-- wp:image ' . json_encode( $attrs ) . " -->\n<figure class=\"wp-block-image\"><img src=\"$src\" alt=\"\"/></figure>\n<!-- /wp:image -->";
};
$markup = implode(
	"\n\n",
	array(
		'<!-- wp:acme/slider /-->',
		$image( array( 'id' => 50 ), 'https://cms.example.com/wp-content/uploads/2026/12/a.jpg' ),
		$image( array( 'id' => 404 ), 'https://cms.example.com/wp-content/uploads/2026/12/gone.jpg' ),
		"<!-- wp:group -->\n<div class=\"wp-block-group\">" . $image( (object) array(), 'https://elsewhere.example.org/hotlink.jpg' ) . "</div>\n<!-- /wp:group -->",
		$image( (object) array(), 'https://cms.example.com/wp-content/uploads/2026/12/no-id.jpg' ),
	)
);
$r     = create( array( 'markup' => $markup, 'dry_run' => true ) );
$paths = array();
foreach ( $r['warnings'] as $w ) {
	$paths[] = $w['code'] . '@' . $w['path'];
}
check( 'unknown block and images outside the library, with outline paths', array( 'unknown_block@0', 'image_not_in_library@4', 'image_not_in_library@6.0' ) === $paths );

// The link check (internal links and media only): a missing file, a link to a draft, a #fragment without a target.
add_post( 60, array( 'post_type' => 'post', 'post_status' => 'draft' ) );
$GLOBALS['url_posts']['https://cms.example.com/draft-post/'] = 60;
$markup = $image( array( 'id' => 50 ), 'https://cms.example.com/wp-content/uploads/2026/12/a.jpg' ) . "

"
	. $image( (object) array(), 'https://cms.example.com/wp-content/uploads/2026/12/deleted.jpg' ) . "

"
	. para( '<a href="/draft-post/">draft</a> <a href="#nowhere">jump</a> <a href="https://elsewhere.example.org/">out</a> <a href="mailto:a@b.c">mail</a>' );
$r     = create( array( 'markup' => $markup, 'dry_run' => true ) );
$paths = array();
foreach ( $r['warnings'] as $w ) {
	$paths[] = $w['code'] . '@' . $w['path'];
}
check( 'link warnings: missing file, link to a draft, missing #fragment; external and mailto not reported', array( 'link_missing_file@2', 'link_not_public@4', 'link_broken@4' ) === $paths );

$GLOBALS['filters']['spoko_content_mcp_media_base'] = function () { return 'https://img.example.com'; };
$markup = $image( (object) array(), 'https://img.example.com/2026/12/public.jpg' ) . "

" . $image( (object) array(), '/wp-content/uploads/2026/12/relative.jpg' );
$r      = create( array( 'markup' => $markup, 'dry_run' => true ) );
check( 'public media base and root-relative uploads count as the library', array() === $r['warnings'] );
unset( $GLOBALS['filters']['spoko_content_mcp_media_base'] );

$GLOBALS['force_status'] = 'publish';
$r = create( array() );
check( 'a plugin that changes the status on save is reported', 'publish' === $r['status'] && array( 'status_changed' ) === warning_codes( $r ) );
unset( $GLOBALS['force_status'] );

// ---------------------------------------------------------------------------------------------------------
// A name that fits more than one term is refused (#71)
// ---------------------------------------------------------------------------------------------------------

// "Turbo test" twice: a root category and a child of "Silnik" (slugs as core makes them: unique in the taxonomy).
$GLOBALS['terms']['category'][] = array( 30, 'Silnik', 'silnik' );
$GLOBALS['terms']['category'][] = array( 31, 'Turbo test', 'turbo-test' );
$GLOBALS['terms']['category'][] = array( 32, 'Turbo test', 'turbo-test-2', 30 );
$GLOBALS['terms']['category'][] = array( 33, 'Turbo solo', 'turbo-solo', 30 );
$GLOBALS['terms']['post_tag'][] = array( 34, 'Twin', 'twin' );
$GLOBALS['terms']['post_tag'][] = array( 35, 'Twin', 'twin-2' );
$before = inserted_count();
$r      = create( array( 'categories' => array( 'Turbo test' ) ) );
check( 'a category name that fits two terms is refused: ambiguous_term, nothing inserted', is_wp_error( $r ) && 'ambiguous_term' === $r->code && $before === inserted_count() );
$candidates = is_wp_error( $r ) ? $r->data['ambiguous']['categories'][0]['candidates'] : array();
check( 'it names the entry it was asked for', 'Turbo test' === $r->data['ambiguous']['categories'][0]['name'] );
check( 'with term_id, slug and parent of each candidate', array( 31, 32 ) === array_column( $candidates, 'term_id' ) && array( 'turbo-test', 'turbo-test-2' ) === array_column( $candidates, 'slug' ) && array( 0, 30 ) === array_column( $candidates, 'parent' ) );
check( 'and the names of the parents down to the term, to tell them apart', array( 'Turbo test', 'Silnik > Turbo test' ) === array_column( $candidates, 'path' ) );
check( 'the message says to send the ID or the slug and lists them', false !== strpos( $r->message, 'term ID or the slug' ) && false !== strpos( $r->message, 'Silnik > Turbo test (term_id 32, slug turbo-test-2)' ) && false !== strpos( $r->message, 'nothing was saved' ) );
foreach ( array( array( 31, 31 ), array( '31', 31 ), array( 'turbo-test', 31 ), array( 32, 32 ), array( '32', 32 ), array( 'turbo-test-2', 32 ) ) as $pair ) {
	$r = create( array( 'categories' => array( $pair[0] ) ) );
	check( 'the ID or slug ' . var_export( $pair[0], true ) . ' still resolves', ! is_wp_error( $r ) && array( $pair[1] ) === $r['categories'] );
}
$r = create( array( 'categories' => array( 'Turbo solo', 'News' ) ) );
check( 'a name that fits one term resolves as before', ! is_wp_error( $r ) && array( 33, 3 ) === $r['categories'] );
$r = create( array( 'categories' => array( 'turbo test' ) ) );
check( 'the name is compared as the database does (case-insensitive): still ambiguous', is_wp_error( $r ) && 'ambiguous_term' === $r->code );
$before = inserted_count();
$r      = create( array( 'categories' => array( 'Turbo test', 'News' ), 'tags' => array( 'seo' ) ) );
check( 'one ambiguous name refuses the whole call, the rest included', is_wp_error( $r ) && 'ambiguous_term' === $r->code && $before === inserted_count() );
$r = create( array( 'categories' => array( 'Turbo test' ), 'dry_run' => true ) );
check( 'a dry run refuses it the same way', is_wp_error( $r ) && 'ambiguous_term' === $r->code );
$r = create( array( 'categories' => array( 'Turbo test', 'Turbo solo' ), 'tags' => array( 'Twin', 'seo' ) ) );
check( 'every ambiguous name is listed, in both fields', is_wp_error( $r ) && 'ambiguous_term' === $r->code && 1 === count( $r->data['ambiguous']['categories'] ) && 'Twin' === $r->data['ambiguous']['tags'][0]['name'] && array( 34, 35 ) === array_column( $r->data['ambiguous']['tags'][0]['candidates'], 'term_id' ) && false !== strpos( $r->message, 'Twin' ) && false !== strpos( $r->message, 'Turbo test' ) );
$r = create( array( 'categories' => array( 'Turbo test', 'Turbo test again' ), 'tags' => array( 'Twin' ) ) );
check( 'an unknown name next to ambiguous ones keeps the code unknown_term, and carries the ambiguous ones', is_wp_error( $r ) && 'unknown_term' === $r->code && array( 'categories' => array( 'Turbo test again' ) ) === $r->data['unknown'] && 'Turbo test' === $r->data['ambiguous']['categories'][0]['name'] && 'Twin' === $r->data['ambiguous']['tags'][0]['name'] && false !== strpos( $r->message, 'term ID or the slug' ) );
$r = create( array( 'tags' => array( 'Twin', 'Twin' ) ) );
check( 'a name sent twice is listed once per entry sent', is_wp_error( $r ) && 2 === count( $r->data['ambiguous']['tags'] ) );
$r = create( array( 'tags' => array( 'Twin', 'twin-2' ) ) );
check( 'but the slug of one of them next to the name still refuses (the name is not guessed)', is_wp_error( $r ) && 1 === count( $r->data['ambiguous']['tags'] ) );

// ---------------------------------------------------------------------------------------------------------
// Polylang
// ---------------------------------------------------------------------------------------------------------

$r = create( array( 'lang' => 'pl' ) );
check( 'without Polylang lang is ignored with a warning', array( 'polylang_inactive' ) === warning_codes( $r ) && null === $r['lang'] );
$r = create( array( 'lang' => 'pl', 'translation_of' => 1 ) );
check( 'without Polylang translation_of is ignored with a warning', array( 'polylang_inactive', 'polylang_inactive' ) === warning_codes( $r ) && null === $r['translation_of'] && true === $r['saved'] );

// Declared inside a block, so they exist only from here on (top-level functions exist from the start).
if ( true ) {
	function pll_languages_list( $args ) { return array( 'en', 'pl' ); }
	function pll_set_post_language( $id, $lang ) { $GLOBALS['languages'][ $id ] = $lang; }
	function pll_is_translated_post_type( $type ) { return in_array( $type, array( 'post', 'page' ), true ); }
	// Tags 10 (en) and 12 (pl) are translations of each other; 11 is English only; categories are not translated.
	// Terms 51/52 (tag), 53/54 (tag with &) and 60/61 (category) have the same name in en and pl and are NOT paired:
	// what create-term makes without translation_of. 62/63 are the same, paired.
	function pll_get_term_language( $id ) { return array( 10 => 'en', 11 => 'en', 12 => 'pl', 51 => 'en', 52 => 'pl', 53 => 'en', 54 => 'pl', 60 => 'en', 61 => 'pl', 62 => 'en', 63 => 'pl', 55 => 'pl', 71 => 'pl', 72 => 'pl', 73 => 'en' )[ $id ] ?? false; }
	function pll_get_term( $id, $lang ) { return array( 10 => array( 'en' => 10, 'pl' => 12 ), 11 => array( 'en' => 11 ), 12 => array( 'en' => 10, 'pl' => 12 ), 51 => array( 'en' => 51 ), 52 => array( 'pl' => 52 ), 53 => array( 'en' => 53 ), 54 => array( 'pl' => 54 ), 60 => array( 'en' => 60 ), 61 => array( 'pl' => 61 ), 62 => array( 'en' => 62, 'pl' => 63 ), 63 => array( 'en' => 62, 'pl' => 63 ), 55 => array( 'pl' => 55 ), 71 => array( 'pl' => 71 ), 72 => array( 'pl' => 72 ), 73 => array( 'en' => 73 ) )[ $id ][ $lang ] ?? false; }
	function pll_get_post_language( $id ) { return $GLOBALS['languages'][ $id ] ?? false; }
	// Translation groups: post ID => group (language => post ID), shared by every post of the group.
	function pll_get_post_translations( $id ) { return $GLOBALS['groups'][ $id ] ?? ( isset( $GLOBALS['languages'][ $id ] ) ? array( $GLOBALS['languages'][ $id ] => $id ) : array() ); }
	function pll_save_post_translations( $group ) {
		$GLOBALS['saved_groups'][] = $group;
		foreach ( $group as $id ) {
			$GLOBALS['groups'][ $id ] = $group;
		}
		return $group;
	}
}
$GLOBALS['terms']['post_tag'][] = array( 51, 'Golf IV test', 'golf-iv-test' );
$GLOBALS['terms']['post_tag'][] = array( 52, 'Golf IV test', 'golf-iv-test-pl' );
$GLOBALS['terms']['post_tag'][] = array( 53, 'Fish &amp; Chips', 'fish-chips' );
$GLOBALS['terms']['post_tag'][] = array( 54, 'Fish &amp; Chips', 'fish-chips-pl' );
$GLOBALS['terms']['post_tag'][] = array( 62, 'Polo test', 'polo-test' );
$GLOBALS['terms']['post_tag'][] = array( 63, 'Polo test', 'polo-test-pl' );
$GLOBALS['terms']['category'][] = array( 60, 'Silnik test', 'silnik-test' );
$GLOBALS['terms']['category'][] = array( 61, 'Silnik test', 'silnik-test-pl' );
$GLOBALS['terms']['post_tag'][] = array( 55, 'A\B tag', 'literal-path' );
// "Turbo test" in the draft language twice (71, 72), once in English (73); the plain 31 and 32 above have no language.
$GLOBALS['terms']['category'][] = array( 71, 'Turbo test', 'turbo-test-pl' );
$GLOBALS['terms']['category'][] = array( 72, 'Turbo test', 'turbo-test-pl-2', 30 );
$GLOBALS['terms']['category'][] = array( 73, 'Turbo test', 'turbo-test-en' );
// What term_exists() finds for "A\B tag" once the backslash is gone: never the answer for A\B tag.
$GLOBALS['terms']['post_tag'][] = array( 56, 'AB tag', 'ab-tag' );
$before = inserted_count();
$r      = create( array( 'lang' => 'de' ) );
check( 'an unknown language is refused', is_wp_error( $r ) && 'unknown_language' === $r->code && $before === inserted_count() );
$r = create( array( 'lang' => 'pl' ) );
$r = create( array( 'lang' => 'pl', 'tags' => array( 'seo' ), 'categories' => array( 'News' ) ) );
check( 'a tag is taken in the draft language; untranslated categories stay', array( 12 ) === $r['tags'] && array( 3 ) === $r['categories'] );
$before = inserted_count();
$r      = create( array( 'lang' => 'pl', 'tags' => array( '2024' ) ) );
check( 'a tag with no translation in that language is unknown', is_wp_error( $r ) && 'unknown_term' === $r->code && $before === inserted_count() );
// Same name in two languages, no pair: the term of the draft's language is found by name (create-term without translation_of).
$r = create( array( 'lang' => 'pl', 'tags' => array( 'Golf IV test' ) ) );
check( 'an unpaired tag of the draft language is found by name', array( 52 ) === $r['tags'] );
$r = create( array( 'lang' => 'en', 'tags' => array( 'Golf IV test' ) ) );
check( 'and the English draft gets the English one', array( 51 ) === $r['tags'] );
$r = create( array( 'lang' => 'pl', 'tags' => array( 'golf-iv-test' ) ) );
check( 'the slug of an English tag with no Polish translation stays unknown (never the English tag itself)', is_wp_error( $r ) && 'unknown_term' === $r->code );
$r = create( array( 'lang' => 'pl', 'tags' => array( 'golf-iv-test-pl', 52, '52' ) ) );
check( 'by slug of the Polish term, by ID and by ID as a string still work', array( 52 ) === $r['tags'] );
$r = create( array( 'lang' => 'pl', 'tags' => array( 'Fish & Chips' ) ) );
check( 'a name with & is found among the Polish tags (stored as &amp;)', array( 54 ) === $r['tags'] );
$r = create( array( 'lang' => 'pl', 'categories' => array( 'Silnik test' ) ) );
check( 'an unpaired category of the draft language is found by name', array( 61 ) === $r['categories'] );
$r = create( array( 'lang' => 'pl', 'tags' => array( 'Polo test' ), 'categories' => array( 'silnik-test-pl' ) ) );
check( 'a paired tag still resolves to its Polish twin; a category by slug', array( 63 ) === $r['tags'] && array( 61 ) === $r['categories'] );
$r = create( array( 'lang' => 'pl', 'tags' => array( 'polo-test' ) ) );
check( 'the English slug of a paired tag gives its Polish translation', array( 63 ) === $r['tags'] );
$before = inserted_count();
$r      = create( array( 'lang' => 'pl', 'tags' => array( 'Golf IV missing' ) ) );
check( 'a name no term has in any language is still unknown', is_wp_error( $r ) && 'unknown_term' === $r->code && $before === inserted_count() );
$GLOBALS['get_terms_calls'] = array();
$r                          = create( array( 'tags' => array( 'Golf IV test' ) ) );
check( 'without lang no language search runs (every call reads every language)', array( '' ) === array_unique( array_column( $GLOBALS['get_terms_calls'], 'lang' ) ) );
check( 'and two unpaired terms of one name in two languages are ambiguous, with their languages', is_wp_error( $r ) && 'ambiguous_term' === $r->code && array( 51, 52 ) === array_column( $r->data['ambiguous']['tags'][0]['candidates'], 'term_id' ) && array( 'en', 'pl' ) === array_column( $r->data['ambiguous']['tags'][0]['candidates'], 'lang' ) );
$r = create( array( 'tags' => array( 'Polo test', 'seo' ) ) );
check( 'a term and its translation are one term, not an ambiguity (the older one is used)', ! is_wp_error( $r ) && array( 62, 10 ) === $r['tags'] );
$r = create( array( 'lang' => 'pl', 'categories' => array( 'Turbo test' ) ) );
check( 'two terms of the name in the draft language are ambiguous there too (the language narrows, it does not pick)', is_wp_error( $r ) && 'ambiguous_term' === $r->code && array( 71, 72 ) === array_column( $r->data['ambiguous']['categories'][0]['candidates'], 'term_id' ) );
$r = create( array( 'lang' => 'en', 'categories' => array( 'Turbo test' ) ) );
check( 'one term in the draft language decides, whatever other languages have under that name (#74)', ! is_wp_error( $r ) && array( 73 ) === $r['categories'] );
$r = create( array( 'lang' => 'pl', 'categories' => array( 'turbo-test-pl', 71, '72' ) ) );
check( 'in the draft language the slug and the ID of each still work', ! is_wp_error( $r ) && array( 71, 72 ) === $r['categories'] );
$GLOBALS['real_slash'] = true;
$r = create( array( 'lang' => 'pl', 'tags' => array( 'A\B tag' ) ) );
check( 'a name with a backslash is found in the draft language', ! is_wp_error( $r ) && array( 55 ) === $r['tags'] );
$r = create( array( 'tags' => array( 'A\B tag' ) ) );
check( 'and without lang: the slashed name first, not the AB tag term_exists() would find', ! is_wp_error( $r ) && array( 55 ) === $r['tags'] );
$GLOBALS['real_slash'] = false;
$r = create( array( 'lang' => 'pl' ) );
check( 'the language is set on the draft', 'pl' === ( $GLOBALS['languages'][ $r['post_id'] ] ?? null ) && 'pl' === $r['lang'] && array() === $r['warnings'] );
$r = create( array( 'post_type' => 'case_study', 'lang' => 'pl' ) );
check( 'a type Polylang does not translate: lang ignored with a warning', true === $r['saved'] && array( 'polylang_untranslated_type' ) === warning_codes( $r ) && null === $r['lang'] && ! isset( $GLOBALS['languages'][ $r['post_id'] ] ) );
$r = create( array( 'post_type' => 'case_study', 'lang' => 'pl', 'translation_of' => 1 ) );
check( 'a type Polylang does not translate: translation_of ignored with a warning too', true === $r['saved'] && array( 'polylang_untranslated_type', 'polylang_untranslated_type' ) === warning_codes( $r ) && null === $r['translation_of'] && null === $r['translations'] );

// ---------------------------------------------------------------------------------------------------------
// find-posts and post types (#4)
// ---------------------------------------------------------------------------------------------------------

add_post( 90, array( 'post_type' => 'case_study', 'post_status' => 'publish', 'post_title' => 'Case' ) );
add_post( 91, array( 'post_type' => 'legacy', 'post_status' => 'publish', 'post_title' => 'Old' ) );
$r = Spoko_Content_MCP::find_posts( array( 'search' => 'a b' ) );
check( 'find-posts without post_type searches every type in the list', array( 'post', 'page', 'case_study' ) === $GLOBALS['get_posts_args']['post_type'] && in_array( 90, array_column( $r['posts'], 'id' ), true ) && ! in_array( 91, array_column( $r['posts'], 'id' ), true ) );
$r = Spoko_Content_MCP::find_posts( array( 'search' => 'a b', 'post_type' => 'any' ) );
check( 'any is the same list', array( 'post', 'page', 'case_study' ) === $GLOBALS['get_posts_args']['post_type'] );
$r = Spoko_Content_MCP::find_posts( array( 'search' => 'a b', 'post_type' => 'case_study' ) );
check( 'one custom type', array( 'case_study' ) === $GLOBALS['get_posts_args']['post_type'] && array( 'case_study' ) === array_unique( array_column( $r['posts'], 'type' ) ) );
$GLOBALS['get_posts_args'] = null;
$r = Spoko_Content_MCP::find_posts( array( 'search' => 'a b', 'post_type' => 'legacy' ) );
check( 'a type outside the list finds nothing and runs no query', array() === $r['posts'] && null === $GLOBALS['get_posts_args'] );
$GLOBALS['filters']['spoko_content_mcp_post_types'] = function () { return array(); };
$r = Spoko_Content_MCP::find_posts( array( 'search' => 'a b', 'post_type' => 'any' ) );
check( 'an empty list finds nothing, never falls back to posts', array() === $r['posts'] && null === $GLOBALS['get_posts_args'] );
unset( $GLOBALS['filters']['spoko_content_mcp_post_types'] );

// translation_of: pairing with the original.
add_post( 300, array( 'post_type' => 'post', 'post_status' => 'publish' ) );
$GLOBALS['languages'][300] = 'en';
add_post( 301, array( 'post_type' => 'post', 'post_status' => 'publish' ) );
$GLOBALS['languages'][301] = 'de';
$GLOBALS['groups'][300]    = array( 'en' => 300, 'de' => 301 );
$GLOBALS['groups'][301]    = array( 'en' => 300, 'de' => 301 );
$GLOBALS['saved_groups']   = array();
$before = inserted_count();
$r      = create( array( 'lang' => 'pl', 'translation_of' => 300, 'dry_run' => true ) );
check( 'dry run: the group it would join, nothing saved', true === $r['dry_run'] && array( 'pl' => 0, 'en' => 300, 'de' => 301 ) === (array) $r['translations'] && $before === inserted_count() && array() === $GLOBALS['saved_groups'] );
$r = create( array( 'lang' => 'pl', 'translation_of' => 300 ) );
check( 'the draft joins the original\'s group, the other translations stay', array( 'en' => 300, 'de' => 301, 'pl' => $r['post_id'] ) === $GLOBALS['saved_groups'][0] && 300 === $r['translation_of'] );
check( 'the response lists the group', array( 'en' => 300, 'de' => 301, 'pl' => $r['post_id'] ) === (array) $r['translations'] );
check( 'the original\'s content is not touched', 1 === count( $GLOBALS['saved_groups'] ) );
$paired = $r['post_id'];
$before = inserted_count();
$r      = create( array( 'lang' => 'pl', 'translation_of' => 300 ) );
check( 'a second translation into the same language is refused, with the existing one', is_wp_error( $r ) && 'translation_exists' === $r->code && $paired === $r->data['post_id'] && $before === inserted_count() );
$GLOBALS['posts'][ $paired ]->post_status = 'trash';
$r = create( array( 'lang' => 'pl', 'translation_of' => 300, 'dry_run' => true ) );
check( 'a trashed translation frees the slot', ! is_wp_error( $r ) );
$GLOBALS['posts'][ $paired ]->post_status = 'draft';
$GLOBALS['uneditable'] = array( $paired );
$r = create( array( 'lang' => 'pl', 'translation_of' => 300 ) );
check( 'someone else\'s translation is named without its ID', is_wp_error( $r ) && 'translation_exists' === $r->code && '' === $r->data );
$GLOBALS['uneditable'] = array();
$r = create( array( 'translation_of' => 300 ) );
check( 'translation_of needs lang', is_wp_error( $r ) && 'bad_translation' === $r->code );
$r = create( array( 'lang' => 'en', 'translation_of' => 300 ) );
check( 'the original\'s own language is refused', is_wp_error( $r ) && 'bad_translation' === $r->code );
add_post( 302, array( 'post_type' => 'post', 'post_status' => 'publish' ) );
$r = create( array( 'lang' => 'pl', 'translation_of' => 302 ) );
check( 'an original without a language is refused', is_wp_error( $r ) && 'bad_translation' === $r->code );
$GLOBALS['uneditable'] = array( 300 );
$r = create( array( 'lang' => 'pl', 'translation_of' => 300 ) );
check( 'an original the user may not edit is refused like a missing one', is_wp_error( $r ) && 'bad_translation' === $r->code && false === strpos( $r->message, 'publish' ) );
$GLOBALS['uneditable'] = array();
$r = create( array( 'post_type' => 'page', 'lang' => 'pl', 'translation_of' => 300 ) );
check( 'an original of another post type is refused', is_wp_error( $r ) && 'bad_translation' === $r->code );
$r = create( array( 'lang' => 'pl', 'translation_of' => 99999 ) );
check( 'a missing original is refused', is_wp_error( $r ) && 'bad_translation' === $r->code );

// ---------------------------------------------------------------------------------------------------------
// Errors as an MCP client gets them (the adapter sends only the message) and find-posts dates
// ---------------------------------------------------------------------------------------------------------

$e = Spoko_Content_MCP::error_for_client( new WP_Error( 'draft_exists', 'Post 5 exists.', array( 'post_id' => 5, 'status' => 'draft' ) ), array(), 'spoko-content-create-draft' );
check( 'an error reaches the client as JSON with its code and data', is_wp_error( $e ) && array( 'code' => 'draft_exists', 'message' => 'Post 5 exists.', 'data' => array( 'post_id' => 5, 'status' => 'draft' ) ) === json_decode( $e->message, true ) && 'draft_exists' === $e->code );
$e = Spoko_Content_MCP::error_for_client( new WP_Error( 'stale_hash', 'Read the post again.' ), array(), 'spoko-content-replace-block' );
check( 'no data, no data key', array( 'code' => 'stale_hash', 'message' => 'Read the post again.' ) === json_decode( $e->message, true ) );
$other = new WP_Error( 'x', 'Other plugin.' );
check( "another server's tools are left alone", $other === Spoko_Content_MCP::error_for_client( $other, array(), 'acme-tool' ) );
check( 'a result that is not an error is left alone', array( 'saved' => true ) === Spoko_Content_MCP::error_for_client( array( 'saved' => true ), array(), 'spoko-content-create-draft' ) );

$draft = new WP_Post( (object) array( 'post_modified' => '2026-12-01 13:05:00', 'post_modified_gmt' => '0000-00-00 00:00:00' ) );
check( 'a never-edited draft gets its modified date from local time', '2026-12-01 12:05:00' === private_call( 'modified_gmt', $draft ) );
$edited = new WP_Post( (object) array( 'post_modified' => '2026-12-01 13:05:00', 'post_modified_gmt' => '2026-12-01 12:05:00' ) );
check( 'a GMT date that is set is kept', '2026-12-01 12:05:00' === private_call( 'modified_gmt', $edited ) );

// ---------------------------------------------------------------------------------------------------------
// set-featured-image on an existing post
// ---------------------------------------------------------------------------------------------------------

$GLOBALS['thumbnail_fails'] = false;
$GLOBALS['unreadable']      = array();
add_post( 80, array( 'post_type' => 'post', 'post_status' => 'publish' ) );
unset( $GLOBALS['thumbnails'][80] );
function featured( $id, $extra = array() ) {
	return Spoko_Content_MCP::set_featured_image( array( 'post_id' => 80, 'featured_media' => $id ) + $extra );
}
$ability = private_call( 'abilities' )['spoko-content/set-featured-image'];
check( 'set-featured-image needs edit_post for the post', array( 'Spoko_Content_MCP', 'can_edit_input_post' ) === $ability['permission_callback'] );
$r = featured( 50, array( 'dry_run' => true ) );
check( 'dry run reports and changes nothing', true === $r['dry_run'] && false === $r['saved'] && 50 === $r['featured_media'] && 0 === $r['previous'] && ! isset( $GLOBALS['thumbnails'][80] ) );
$r = featured( 50 );
check( 'featured image set on an existing post', true === $r['saved'] && 0 === $r['previous'] && 50 === $GLOBALS['thumbnails'][80] );
$r = featured( 52 );
check( 'changed, with the previous ID for undo', true === $r['saved'] && 50 === $r['previous'] && 52 === $GLOBALS['thumbnails'][80] );
$r = featured( 52 );
check( 'same image again saves nothing', false === $r['saved'] && 52 === $r['previous'] );
check( 'a PDF is refused', 'bad_media' === featured( 51 )->code && 52 === $GLOBALS['thumbnails'][80] );
check( 'a missing attachment is refused', 'bad_media' === featured( 999 )->code );
$GLOBALS['unreadable'] = array( 52, 60 );
check( 'an unreadable image is refused', 'bad_media' === featured( 52 )->code );
$GLOBALS['unreadable'] = array();
check( 'an unknown post is refused', 'not_found' === Spoko_Content_MCP::set_featured_image( array( 'post_id' => 12345, 'featured_media' => 50 ) )->code );
$GLOBALS['thumbnail_fails'] = true;
check( 'a refusal by WordPress is an error', 'featured_media_not_set' === featured( 50 )->code );
$GLOBALS['thumbnail_fails'] = false;
$r = featured( 0 );
check( '0 removes it', true === $r['saved'] && 52 === $r['previous'] && 0 === $r['featured_media'] && ! isset( $GLOBALS['thumbnails'][80] ) );

// ---------------------------------------------------------------------------------------------------------
// The constant turns it off (defined last: a constant cannot be undefined again).
// ---------------------------------------------------------------------------------------------------------

define( 'SPOKO_CONTENT_MCP_CREATE_DRAFTS', false );
check( 'the constant turns it off', ! isset( private_call( 'abilities' )['spoko-content/create-draft'] ) );
check( 'the other tools stay', isset( private_call( 'abilities' )['spoko-content/replace-block'] ) );

// SEO fields.
$count = count( $GLOBALS['posts'] );
check( 'no SEO plugin: seo_inactive, no draft made', 'seo_inactive' === create( array( 'seo' => array( 'title' => 'T' ) ) )->get_error_code() && $count === count( $GLOBALS['posts'] ) );
$GLOBALS['filters']['spoko_content_mcp_seo_meta'] = function () { return Spoko_Content_MCP_Fields::RANK_MATH; };
$r = create( array( 'seo' => array( 'title' => 'T', 'description' => '' ) ) );
check( 'SEO fields are saved with the draft, an empty one is left out', array( 'title' => 'T', 'description' => '' ) === $r['seo'] && 'T' === $GLOBALS['posts'][ $r['post_id'] ]->meta['rank_math_title'] && ! isset( $GLOBALS['posts'][ $r['post_id'] ]->meta['rank_math_description'] ) );
unset( $GLOBALS['filters']['spoko_content_mcp_seo_meta'] );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
