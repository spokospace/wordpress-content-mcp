<?php
/**
 * Tests for create-term with stubbed WordPress terms, capabilities and Polylang: registration and the switch, the
 * taxonomy list and its filter, the edit_terms permission, creating, dry run, slashing, duplicates by slug and name
 * (no second term), parents, a race with wp_insert_term(), and Polylang (lang, translation_of, parents).
 *
 * Run: php tests/create-term.php
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['filters'] = array();
$GLOBALS['options'] = array();
function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ]( $value, ...$args ) : $value; }
// Hooks run for real: create-term listens on create_term to know which term wp_insert_term() really made.
$GLOBALS['actions'] = array();
function add_action( $tag, $cb, $priority = 10, $args = 1 ) { $GLOBALS['actions'][ $tag ][] = $cb; }
function remove_action( $tag, $cb, $priority = 10 ) {
	foreach ( $GLOBALS['actions'][ $tag ] ?? array() as $i => $known ) {
		if ( $known === $cb ) {
			unset( $GLOBALS['actions'][ $tag ][ $i ] );
			return true;
		}
	}
	return false;
}
function do_action( $tag, ...$args ) {
	foreach ( $GLOBALS['actions'][ $tag ] ?? array() as $cb ) {
		$cb( ...$args );
	}
}
function add_filter() {}
function plugin_basename( $f ) { return 'spoko-content-mcp/spoko-content-mcp.php'; }
function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
function is_admin() { return false; }
function __( $s ) { return $s; }
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( $s ) ); }
function sanitize_title( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $s ) ), '-' ); }
function wp_slash( $value ) { return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value ); }
function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value ); }
class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $c = '', $m = '', $d = '' ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data( $code = '' ) { return $this->data; }
}
class WP_Term {
	public $term_id; public $name; public $slug; public $taxonomy; public $parent = 0; public $description = '';
}

// Capabilities of the current user; edit_term is refused for the IDs in $GLOBALS['uneditable'].
$GLOBALS['caps']       = array( 'edit_categories', 'edit_post_tags', 'edit_posts' );
$GLOBALS['uneditable'] = array();
function current_user_can( $cap, ...$args ) {
	if ( 'edit_term' === $cap ) {
		return ! in_array( $args[0] ?? 0, $GLOBALS['uneditable'], true );
	}
	return in_array( $cap, $GLOBALS['caps'], true );
}

// Taxonomies: category (hierarchical), post_tag and genre (flat). Terms: [ id, taxonomy, name, slug, parent ].
function taxonomy_exists( $taxonomy ) { return isset( $GLOBALS['taxonomies'][ $taxonomy ] ); }
$GLOBALS['taxonomies'] = array(
	'category' => array( 'hierarchical' => true, 'edit' => 'edit_categories' ),
	'post_tag' => array( 'hierarchical' => false, 'edit' => 'edit_post_tags' ),
	'genre'    => array( 'hierarchical' => false, 'edit' => 'edit_genres' ),
);
function get_taxonomy( $taxonomy ) {
	return isset( $GLOBALS['taxonomies'][ $taxonomy ] ) ? (object) array( 'cap' => (object) array( 'edit_terms' => $GLOBALS['taxonomies'][ $taxonomy ]['edit'] ) ) : false;
}
function is_taxonomy_hierarchical( $taxonomy ) { return ! empty( $GLOBALS['taxonomies'][ $taxonomy ]['hierarchical'] ); }
function make_term( $row ) {
	$t = new WP_Term();
	list( $t->term_id, $t->taxonomy, $t->name, $t->slug, $t->parent ) = $row;
	$t->description = $row[5] ?? '';
	return $t;
}
$GLOBALS['terms'] = array(
	array( 3, 'category', 'News', 'news', 0 ),
	array( 4, 'category', 'Volkswagen Polo', 'volkswagen-polo', 0 ),
	array( 5, 'category', 'Reviews', 'reviews', 3 ),
	array( 10, 'post_tag', 'seo', 'seo', 0 ),
	array( 12, 'post_tag', 'seo', 'seo-pl', 0 ),
	array( 13, 'post_tag', 'wheels', 'wheels', 0 ),
	array( 14, 'post_tag', 'plain', 'plain', 0 ),
);
$GLOBALS['next_id']  = 100;
$GLOBALS['inserts']  = array();
function get_term( $id, $taxonomy = '' ) {
	foreach ( $GLOBALS['terms'] as $row ) {
		if ( $row[0] === (int) $id && ( '' === $taxonomy || $row[1] === $taxonomy ) ) {
			return make_term( $row );
		}
	}
	return null;
}
function get_term_by( $field, $value, $taxonomy ) {
	foreach ( $GLOBALS['terms'] as $row ) {
		if ( $row[1] === $taxonomy && 'slug' === $field && $row[3] === $value ) {
			return make_term( $row );
		}
	}
	return false;
}
// As core: a string is tried as a slug (sanitized), then as a name (case-insensitive); a parent narrows both. Core
// unslashes the string, so a backslash in a name is lost ("A\B" is looked up as "AB").
function term_exists( $term, $taxonomy = '', $parent = null ) {
	foreach ( array( 'slug', 'name' ) as $by ) {
		foreach ( $GLOBALS['terms'] as $row ) {
			$hit = 'slug' === $by ? $row[3] === sanitize_title( $term ) : 0 === strcasecmp( $row[2], stripslashes( $term ) );
			if ( $row[1] === $taxonomy && $hit && ( null === $parent || $row[4] === $parent ) ) {
				return array( 'term_id' => (string) $row[0], 'term_taxonomy_id' => (string) $row[0] );
			}
		}
	}
	return null;
}
// As core: unslashes name and description and stores & as &amp;. A second name (flat taxonomy: anywhere,
// hierarchical: under the same parent) is refused with term_exists, unless a slug was sent that differs from the
// existing term's and no sibling has; slugs are made unique with a suffix. $GLOBALS['insert_error'] forces an error,
// $GLOBALS['insert_returns'] an older term's ID as core's duplicate check gives it.
function wp_insert_term( $name, $taxonomy, $args = array() ) {
	$GLOBALS['inserts'][] = array( $name, $taxonomy, $args );
	if ( isset( $GLOBALS['insert_error'] ) ) {
		$e = $GLOBALS['insert_error'];
		unset( $GLOBALS['insert_error'] );
		return $e;
	}
	$name   = wp_unslash( $name );
	$stored = preg_replace( '/&(?!#?\w+;)/', '&amp;', $name ); // _wp_specialchars(), no double encoding
	$parent = (int) ( $args['parent'] ?? 0 );
	$slug   = ! empty( $args['slug'] ) ? $args['slug'] : sanitize_title( $name );
	$taken  = false; // The slug anywhere in the taxonomy: made unique.
	$near   = false; // The slug on a sibling (anywhere in a flat taxonomy): with a name twin, term_exists.
	foreach ( $GLOBALS['terms'] as $row ) {
		$hit   = $row[1] === $taxonomy && $row[3] === $slug;
		$taken = $taken || $hit;
		$near  = $near || ( $hit && ( ! is_taxonomy_hierarchical( $taxonomy ) || $row[4] === $parent ) );
	}
	foreach ( $GLOBALS['terms'] as $row ) {
		$same_scope = ! is_taxonomy_hierarchical( $taxonomy ) || $row[4] === $parent;
		if ( $row[1] === $taxonomy && 0 === strcasecmp( $row[2], $stored ) && $same_scope && ( empty( $args['slug'] ) || $near || $row[3] === $slug ) ) {
			return new WP_Error( 'term_exists', 'Istnieje już taksonomia o takiej nazwie i uproszczonej nazwie.', $row[0] );
		}
	}
	if ( isset( $GLOBALS['insert_returns'] ) ) {
		// Core's duplicate check after the insert: the new row is dropped and an older term comes back, no create_term.
		$id = $GLOBALS['insert_returns'];
		unset( $GLOBALS['insert_returns'] );
		return array( 'term_id' => $id, 'term_taxonomy_id' => $id );
	}
	if ( $taken ) {
		$slug .= '-2';
	}
	$id                 = $GLOBALS['next_id']++;
	$GLOBALS['terms'][] = array( $id, $taxonomy, $stored, $slug, $parent, wp_unslash( $args['description'] ?? '' ) );
	do_action( 'create_term', $id, $id, $taxonomy, $args );
	return array( 'term_id' => $id, 'term_taxonomy_id' => $id );
}
function get_edit_term_link( $id, $taxonomy ) { return "https://cms.example.com/wp-admin/term.php?tag_ID=$id&taxonomy=$taxonomy"; }
// As core's get_terms( slug | name, parent, lang ): every language (lang '' or none), oldest first. A name has its
// slashes stripped (so a backslash survives only when the caller slashed it) and is compared as stored (& as &amp;).
function get_terms( $args ) {
	$GLOBALS['get_terms_calls'][] = $args;
	$found = array();
	foreach ( $GLOBALS['terms'] as $row ) {
		if ( $row[1] !== $args['taxonomy'] || ( isset( $args['parent'] ) && $row[4] !== (int) $args['parent'] ) ) {
			continue;
		}
		$hit = isset( $args['slug'] ) ? $row[3] === $args['slug'] : 0 === strcasecmp( $row[2], preg_replace( '/&(?!#?\w+;)/', '&amp;', stripslashes( $args['name'] ) ) );
		if ( $hit ) {
			$found[ $row[0] ] = 'ids' === ( $args['fields'] ?? '' ) ? $row[0] : make_term( $row );
		}
	}
	ksort( $found );
	return array_values( $found );
}
function wp_delete_term( $id, $taxonomy ) {
	$GLOBALS['deleted_terms'][] = $id;
	foreach ( $GLOBALS['terms'] as $i => $row ) {
		if ( $row[0] === (int) $id && $row[1] === $taxonomy ) {
			unset( $GLOBALS['terms'][ $i ] );
			return true;
		}
	}
	return false;
}
function wp_generate_uuid4() { return uniqid( '', true ); }
// The options table, for the write lock create-term takes (INSERT IGNORE / SELECT / DELETE on one row).
class Fake_WPDB {
	public $options    = 'wp_options';
	public $rows       = array();
	public $log        = array();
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
		if ( preg_match( "/^DELETE FROM wp_options WHERE option_name = '([^']*)' AND option_value = '([^']*)'$/", $sql, $m ) ) {
			if ( isset( $this->rows[ $m[1] ] ) && $this->rows[ $m[1] ] === $m[2] ) {
				unset( $this->rows[ $m[1] ] );
				return 1;
			}
			return 0;
		}
		// check_lock(): compare-and-renew; MySQL reports 0 rows when the value does not change.
		if ( preg_match( "/^UPDATE wp_options SET option_value = '([^']*)' WHERE option_name = '([^']*)' AND option_value = '([^']*)'$/", $sql, $m ) ) {
			if ( isset( $this->rows[ $m[2] ] ) && $this->rows[ $m[2] ] === $m[3] ) {
				$this->rows[ $m[2] ] = $m[1];
				return $m[1] === $m[3] ? 0 : 1;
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
$GLOBALS['wpdb']            = new Fake_WPDB();
$GLOBALS['get_terms_calls'] = array();
$GLOBALS['deleted_terms']   = array();

require __DIR__ . '/post-types-stub.php';
require dirname( __DIR__ ) . '/spoko-content-mcp.php';

$pass = 0;
$fail = 0;
function check( $name, $ok ) {
	global $pass, $fail;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$ok ? $pass++ : $fail++;
}
function abilities() {
	$m = new ReflectionMethod( 'Spoko_Content_MCP', 'abilities' );
	return $m->invoke( null );
}
function create( $input ) {
	return Spoko_Content_MCP::create_term( $input + array( 'taxonomy' => 'post_tag', 'name' => 'New tag' ) );
}
function code( $r ) { return is_wp_error( $r ) ? $r->code : 'ok'; }
function warning_codes( $r ) { return array_column( $r['warnings'], 'code' ); }
function inserted_count() { return count( $GLOBALS['inserts'] ); }

// ---------------------------------------------------------------------------------------------------------
// Registration, the switch and the taxonomy list
// ---------------------------------------------------------------------------------------------------------

$tool = abilities()['spoko-content/create-term'] ?? null;
check( 'create-term is registered by default', null !== $tool );
check( 'the taxonomy enum is category and post_tag', array( 'category', 'post_tag' ) === $tool['input_schema']['properties']['taxonomy']['enum'] );
check( 'taxonomy and name are required, nothing else is accepted', array( 'taxonomy', 'name' ) === $tool['input_schema']['required'] && false === $tool['input_schema']['additionalProperties'] );
check( 'no status-like or user fields in the schema', array( 'taxonomy', 'name', 'slug', 'parent', 'description', 'lang', 'translation_of', 'dry_run' ) === array_keys( $tool['input_schema']['properties'] ) );
check( 'a write that is not destructive', false === $tool['meta']['annotations']['readonly'] && false === $tool['meta']['annotations']['destructive'] );
check( 'it is idempotent: a repeated call returns the term and changes nothing', true === $tool['meta']['annotations']['idempotent'] );
check( 'it has an execute and a permission callback', is_callable( $tool['execute_callback'] ) && is_callable( $tool['permission_callback'] ) );

$GLOBALS['options'][ Spoko_Content_MCP::SETTINGS_OPTION ] = array( 'create_terms' => false );
check( 'the saved setting turns it off', ! isset( abilities()['spoko-content/create-term'] ) );
$GLOBALS['filters']['spoko_content_mcp_create_terms'] = function () { return true; };
check( 'the switch filter has the last word', isset( abilities()['spoko-content/create-term'] ) );
$GLOBALS['filters'] = array();
$GLOBALS['options'] = array();

$GLOBALS['filters']['spoko_content_mcp_term_taxonomies'] = function ( $list ) { return array_merge( $list, array( 'genre', 'nope', 7, 'genre' ) ); };
check( 'the taxonomy filter adds a registered taxonomy once and drops the rest', array( 'category', 'post_tag', 'genre' ) === abilities()['spoko-content/create-term']['input_schema']['properties']['taxonomy']['enum'] );
$GLOBALS['filters']['spoko_content_mcp_term_taxonomies'] = function () { return array( 'nope' ); };
check( 'with no usable taxonomy the tool is not registered', ! isset( abilities()['spoko-content/create-term'] ) );
$GLOBALS['filters']['spoko_content_mcp_term_taxonomies'] = function () { return array( 'post_tag' ); };
check( 'the filter can narrow the list', array( 'post_tag' ) === abilities()['spoko-content/create-term']['input_schema']['properties']['taxonomy']['enum'] );
$GLOBALS['filters'] = array();

// ---------------------------------------------------------------------------------------------------------
// Permission: the taxonomy's edit_terms, for a taxonomy on the list
// ---------------------------------------------------------------------------------------------------------

$can = array( 'Spoko_Content_MCP', 'can_create_input_term' );
check( 'an Editor (edit_categories, edit_post_tags) may create categories and tags', $can( array( 'taxonomy' => 'category' ) ) && $can( array( 'taxonomy' => 'post_tag' ) ) );
$GLOBALS['caps'] = array( 'edit_posts', 'assign_post_tags' );
check( 'an Author or Contributor (edit_posts only) may not', ! $can( array( 'taxonomy' => 'category' ) ) && ! $can( array( 'taxonomy' => 'post_tag' ) ) );
$GLOBALS['caps'] = array( 'edit_post_tags' );
check( 'the right is per taxonomy', ! $can( array( 'taxonomy' => 'category' ) ) && $can( array( 'taxonomy' => 'post_tag' ) ) );
$GLOBALS['caps'] = array( 'edit_categories', 'edit_post_tags', 'edit_genres' );
check( 'a taxonomy off the list is refused even with its capability', ! $can( array( 'taxonomy' => 'genre' ) ) && ! $can( array( 'taxonomy' => 'nope' ) ) && ! $can( array() ) );
$GLOBALS['filters']['spoko_content_mcp_term_taxonomies'] = function ( $list ) { return array_merge( $list, array( 'genre' ) ); };
check( 'and allowed once the filter lists it', $can( array( 'taxonomy' => 'genre' ) ) );
$r = create( array( 'taxonomy' => 'genre', 'name' => 'Jazz' ) );
check( 'a filter-added taxonomy works', true === $r['created'] && 'genre' === $r['term']['taxonomy'] );
$GLOBALS['filters'] = array();
$r = create( array( 'taxonomy' => 'genre', 'name' => 'Blues' ) );
check( 'execute refuses a taxonomy off the list too', 'cannot_create_terms' === code( $r ) );
$GLOBALS['caps'] = array( 'edit_categories', 'edit_post_tags' );

// ---------------------------------------------------------------------------------------------------------
// Creating
// ---------------------------------------------------------------------------------------------------------

$r = create( array( 'name' => 'Brand new' ) );
check( 'a new tag is created', true === $r['saved'] && true === $r['created'] && 'Brand new' === $r['term']['name'] && 'brand-new' === $r['term']['slug'] && 'post_tag' === $r['term']['taxonomy'] && array() === $r['warnings'] );
check( 'the term has an ID, no parent, an edit link, and no language', $r['term']['term_id'] >= 100 && 0 === $r['term']['parent'] && false !== strpos( $r['term']['edit_link'], 'tag_ID=' ) && null === $r['term']['lang'] && null === $r['term']['translations'] );
check( 'it is not marked as a match', ! isset( $r['matched_by'] ) );
$id = $r['term']['term_id'];
check( 'it exists in the store', null !== get_term( $id, 'post_tag' ) );

$before = inserted_count();
$r      = create( array( 'name' => 'Dry tag', 'dry_run' => true ) );
check( 'a dry run creates nothing', $before === inserted_count() && true === $r['dry_run'] && false === $r['saved'] && false === $r['created'] && true === $r['would_create'] && null === $r['term']['term_id'] && 'Dry tag' === $r['term']['name'] );

$r = create( array( 'name' => "O'Brien \\ <b>R&D</b>", 'description' => " <i>About</i> it's " ) );
check( 'tags are stripped, backslashes and quotes survive wp_insert_term()', true === $r['created'] && "O'Brien \\ R&D" === $r['term']['name'] && "About it's" === $r['term']['description'] );
$last = end( $GLOBALS['inserts'] );
check( 'name and arguments were slashed for wp_insert_term()', "O\\'Brien \\\\ R&D" === $last[0] && "About it\\'s" === $last[2]['description'] );
// A backslash name with a slug of its own: only the name can find it again (get_terms() must get it slashed).
$r         = create( array( 'name' => 'A\\B', 'slug' => 'literal-path' ) );
$backslash = $r['term']['term_id'];
$before    = inserted_count();
$r         = create( array( 'name' => 'A\\B', 'slug' => 'another-path' ) );
check( 'a name with a backslash is found again by name, also with a new slug (no twin)', false === $r['created'] && $backslash === $r['term']['term_id'] && 'name' === $r['matched_by'] && $before === inserted_count() );
$r = create( array( 'name' => 'A\\B' ) );
check( 'and without a slug', false === $r['created'] && $backslash === $r['term']['term_id'] && $before === inserted_count() );
$r = create( array( 'name' => 'AB' ) );
check( 'the name without the backslash is another term', true === $r['created'] && $backslash !== $r['term']['term_id'] );

$r = create( array( 'name' => 'Fish & Chips' ) );
check( 'a name with & is returned as it was sent, though core stores &amp;', true === $r['created'] && 'Fish & Chips' === $r['term']['name'] && 'Fish &amp; Chips' === get_term( $r['term']['term_id'], 'post_tag' )->name );
$amp = $r['term']['term_id'];
$r   = create( array( 'name' => 'Fish & Chips' ) );
check( 'the same name again is the existing tag, matched by name, still shown with &', false === $r['created'] && $amp === $r['term']['term_id'] && 'name' === $r['matched_by'] && 'Fish & Chips' === $r['term']['name'] );
$r = create( array( 'name' => 'Rock &amp; Roll' ) );
check( 'an entity already in the name is not encoded again, and is shown decoded', true === $r['created'] && 'Rock & Roll' === $r['term']['name'] );

$r = create( array( 'name' => 'Custom slug', 'slug' => 'My Slug!' ) );
check( 'a slug is sanitized and used', 'my-slug' === $r['term']['slug'] );
check( 'a slug with no usable characters is refused', 'bad_slug' === code( create( array( 'slug' => '!!!' ) ) ) );
check( 'a blank slug is the same as none', true === create( array( 'name' => 'Blank slug', 'slug' => '  ' ) )['created'] );
check( 'a name that is only markup is refused', 'no_name' === code( create( array( 'name' => ' <b></b> ' ) ) ) );

// ---------------------------------------------------------------------------------------------------------
// Duplicates: the existing term comes back, a second one is never made
// ---------------------------------------------------------------------------------------------------------

$before = inserted_count();
$r      = create( array( 'name' => 'WHEELS' ) );
check( 'the same name in another case returns the existing tag', false === $r['created'] && false === $r['saved'] && 13 === $r['term']['term_id'] && 'name' === $r['matched_by'] && $before === inserted_count() );
$r = create( array( 'name' => 'Something else', 'slug' => 'wheels', 'description' => 'ignored', 'dry_run' => true ) );
check( 'the same slug returns the existing tag, matched by slug, and a dry run says nothing would be made', 13 === $r['term']['term_id'] && 'slug' === $r['matched_by'] && true === $r['dry_run'] && false === $r['would_create'] && 'wheels' === $r['term']['name'] );
$r = create( array( 'name' => 'Wheels!!' ) );
check( 'a name whose slug exists is matched by slug', 13 === $r['term']['term_id'] && 'slug' === $r['matched_by'] );
$r = create( array( 'name' => 'Brand new' ) );
check( 'a tag made earlier in this run is found', false === $r['created'] && $id === $r['term']['term_id'] );
$r = create( array( 'taxonomy' => 'category', 'name' => 'News' ) );
check( 'a top-level category with the same name is found', 3 === $r['term']['term_id'] && false === $r['created'] );
$r = create( array( 'name' => 'News' ) );
check( 'the same name in another taxonomy is not a duplicate', true === $r['created'] && 'post_tag' === $r['term']['taxonomy'] );
$before = inserted_count();
$r      = create( array( 'taxonomy' => 'category', 'name' => 'Reviews' ) );
check( 'a child category is not found under the top level', true === $r['created'] && 0 === $r['term']['parent'] && 5 !== $r['term']['term_id'] );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Reviews', 'parent' => 3 ) );
check( 'a category with that name under the same parent is found', false === $r['created'] && 5 === $r['term']['term_id'] && 3 === $r['term']['parent'] );

// ---------------------------------------------------------------------------------------------------------
// Parents
// ---------------------------------------------------------------------------------------------------------

$r = create( array( 'taxonomy' => 'category', 'name' => 'Polo news', 'parent' => 4 ) );
check( 'a category is created under a parent', true === $r['created'] && 4 === $r['term']['parent'] );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Reviews', 'parent' => 4 ) );
check( 'the same name under another parent is a new category (core allows it)', true === $r['created'] && 4 === $r['term']['parent'] && 'reviews' !== $r['term']['slug'] );
$before = inserted_count();
check( 'a tag takes no parent', 'bad_parent' === code( create( array( 'parent' => 3 ) ) ) );
check( 'a parent that does not exist is refused', 'unknown_parent' === code( create( array( 'taxonomy' => 'category', 'name' => 'Orphan', 'parent' => 999 ) ) ) );
check( 'a parent of another taxonomy does not exist for this one', 'unknown_parent' === code( create( array( 'taxonomy' => 'category', 'name' => 'Orphan', 'parent' => 10 ) ) ) );
check( 'refused calls inserted nothing', $before === inserted_count() );

// ---------------------------------------------------------------------------------------------------------
// wp_insert_term() answering for itself
// ---------------------------------------------------------------------------------------------------------

$GLOBALS['insert_error'] = new WP_Error( 'term_exists', 'exists', 13 );
$r                       = create( array( 'name' => 'Raced tag' ) );
check( 'a term_exists from WordPress (a race) returns that term', false === $r['created'] && 13 === $r['term']['term_id'] && 'name' === $r['matched_by'] );
$GLOBALS['insert_error'] = new WP_Error( 'db_insert_error', 'broken' );
check( 'another WordPress error is passed through', 'db_insert_error' === code( create( array( 'name' => 'Broken tag' ) ) ) );
// Core's duplicate check after the insert hands back an older term as a success, without create_term.
$GLOBALS['insert_returns'] = 13;
$deleted                   = count( $GLOBALS['deleted_terms'] );
$r                         = create( array( 'name' => 'Raced by slug' ) );
check( 'an older term wp_insert_term() hands back is the match, not a term this call made', false === $r['created'] && 13 === $r['term']['term_id'] && $deleted === count( $GLOBALS['deleted_terms'] ) );
// Another create_term callback (registered earlier, so it runs first) inserts a helper term of the same taxonomy.
$helper = function ( $id, $tt_id, $tax ) {
	static $done = false;
	if ( ! $done && 'post_tag' === $tax ) {
		$done = true;
		wp_insert_term( 'Helper tag', 'post_tag' );
	}
};
add_action( 'create_term', $helper );
$r = create( array( 'name' => 'Nested tag' ) );
remove_action( 'create_term', $helper );
check( 'a term another create_term callback inserts first does not hide the one this call made', true === $r['created'] && 'Nested tag' === $r['term']['name'] );

// ---------------------------------------------------------------------------------------------------------
// Polylang
// ---------------------------------------------------------------------------------------------------------

$r = create( array( 'name' => 'Pl tag', 'lang' => 'pl' ) );
check( 'without Polylang lang is ignored with a warning', true === $r['created'] && array( 'polylang_inactive' ) === warning_codes( $r ) && null === $r['term']['lang'] );
$r = create( array( 'name' => 'Pl tag two', 'lang' => 'pl', 'translation_of' => 10 ) );
check( 'without Polylang translation_of is ignored with a warning too', true === $r['created'] && array( 'polylang_inactive', 'polylang_inactive' ) === warning_codes( $r ) );

// Declared inside a block, so they exist only from here on (top-level functions exist from the start).
if ( true ) {
	function pll_languages_list( $args ) { return array( 'en', 'pl', 'de' ); }
	// Tags are translated (categories only from the last section on). Tags 10 (en) and 12 (pl) are translations of
	// each other; 13 is English only; 14 has no language.
	function pll_is_translated_taxonomy( $taxonomy ) { return in_array( $taxonomy, $GLOBALS['translated'], true ); }
	function pll_set_term_language( $id, $lang ) { $GLOBALS['term_lang'][ $id ] = $lang; }
	function pll_get_term_language( $id ) { return $GLOBALS['term_lang'][ $id ] ?? false; }
	function pll_get_term_translations( $id ) {
		foreach ( $GLOBALS['term_groups'] as $group ) {
			if ( in_array( $id, $group, true ) ) {
				return $group;
			}
		}
		return isset( $GLOBALS['term_lang'][ $id ] ) ? array( $GLOBALS['term_lang'][ $id ] => $id ) : array();
	}
	function pll_save_term_translations( $group ) {
		if ( ! empty( $GLOBALS['refuse_pairing'] ) ) {
			return array();
		}
		$GLOBALS['saved_groups'][] = $group;
		foreach ( $GLOBALS['term_groups'] as $i => $old ) {
			if ( array_intersect( $old, $group ) ) {
				unset( $GLOBALS['term_groups'][ $i ] );
			}
		}
		$GLOBALS['term_groups'][] = $group;
		return $group;
	}
}
$GLOBALS['translated']  = array( 'post_tag' );
$GLOBALS['term_lang']   = array( 10 => 'en', 12 => 'pl', 13 => 'en' );
$GLOBALS['term_groups'] = array( array( 'en' => 10, 'pl' => 12 ) );

$before = inserted_count();
check( 'an unknown language is refused', 'unknown_language' === code( create( array( 'lang' => 'xx' ) ) ) && $before === inserted_count() );
$r = create( array( 'name' => 'Lang tag', 'lang' => 'de' ) );
check( 'the language is set on the new term', true === $r['created'] && 'de' === ( $GLOBALS['term_lang'][ $r['term']['term_id'] ] ?? null ) && 'de' === $r['term']['lang'] && array() === $r['warnings'] );
check( 'and the term lists its translations', array( 'de' => $r['term']['term_id'] ) == (array) $r['term']['translations'] );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Untranslated cat', 'lang' => 'pl' ) );
check( 'a taxonomy Polylang does not translate: lang ignored with a warning', true === $r['created'] && array( 'polylang_untranslated_taxonomy' ) === warning_codes( $r ) && null === $r['term']['lang'] && ! isset( $GLOBALS['term_lang'][ $r['term']['term_id'] ] ) );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Untranslated cat two', 'lang' => 'pl', 'translation_of' => 3 ) );
check( 'a taxonomy Polylang does not translate: translation_of ignored with a warning too', array( 'polylang_untranslated_taxonomy', 'polylang_untranslated_taxonomy' ) === warning_codes( $r ) );

// The same name in another language is not a duplicate. Core refuses a second term of that name unless the slug
// differs, so the new term gets <slug>-<lang> (Polylang's convention); a slug the agent sent is kept.
$GLOBALS['terms'][]    = array( 15, 'post_tag', 'tires', 'tires', 0 );
$GLOBALS['term_lang'][15] = 'en';
$before = inserted_count();
$r      = create( array( 'name' => 'tires', 'lang' => 'pl', 'dry_run' => true ) );
check( 'a dry run shows the slug the Polish tag would get and creates nothing', true === $r['would_create'] && 'tires-pl' === $r['term']['slug'] && $before === inserted_count() );
$r = create( array( 'name' => 'tires', 'lang' => 'pl', 'translation_of' => 15 ) );
check( 'a tag with the English name is created in Polish with the slug tires-pl and paired', true === $r['created'] && 'tires' === $r['term']['name'] && 'tires-pl' === $r['term']['slug'] && 'pl' === $r['term']['lang'] && 15 !== $r['term']['term_id'] );
check( 'and it joined the English tag\'s group', array( 'en' => 15, 'pl' => $r['term']['term_id'] ) == end( $GLOBALS['saved_groups'] ) );
$pl_tires = $r['term']['term_id'];
$r         = create( array( 'name' => 'tires', 'lang' => 'pl' ) );
check( 'the same call again returns that Polish tag, matched by name', false === $r['created'] && $pl_tires === $r['term']['term_id'] && 'name' === $r['matched_by'] );
$r = create( array( 'name' => 'tires', 'lang' => 'de' ) );
check( 'a third language gets its own suffix', true === $r['created'] && 'tires-de' === $r['term']['slug'] && 'de' === $r['term']['lang'] );
$r = create( array( 'name' => 'seo', 'lang' => 'de', 'slug' => 'seo-niemiecki' ) );
check( 'a slug the agent sent is kept, not suffixed', true === $r['created'] && 'seo-niemiecki' === $r['term']['slug'] && 'seo' === $r['term']['name'] );
$r = create( array( 'name' => 'Same again', 'lang' => 'en' ) );
$r = create( array( 'name' => 'Same again', 'lang' => 'pl' ) );
check( 'a name only the other language has is suffixed too', true === $r['created'] && 'same-again-pl' === $r['term']['slug'] );

// A category at the root: the same rule (the hierarchy narrows the name to the same parent).
$GLOBALS['translated'][] = 'category';
$GLOBALS['term_lang'][3] = 'en';
$GLOBALS['term_lang'][4] = 'en';
$GLOBALS['term_lang'][5] = 'en';
$r = create( array( 'taxonomy' => 'category', 'name' => 'News', 'lang' => 'pl', 'translation_of' => 3 ) );
check( 'a root category with the English name is created in Polish with the slug news-pl and paired', true === $r['created'] && 'news-pl' === $r['term']['slug'] && 'pl' === $r['term']['lang'] && 0 === $r['term']['parent'] && array( 'en' => 3, 'pl' => $r['term']['term_id'] ) == end( $GLOBALS['saved_groups'] ) );
$r = create( array( 'taxonomy' => 'category', 'name' => 'News', 'lang' => 'en' ) );
check( 'the English one is still the existing category', false === $r['created'] && 3 === $r['term']['term_id'] );

// The suffixed slug is taken by a term of a third language: the call is refused in English with that term's ID.
$GLOBALS['terms'][]            = array( 300, 'post_tag', 'Odd', 'odd', 0 );
$GLOBALS['terms'][]            = array( 301, 'post_tag', 'Other', 'odd-pl', 0 );
$GLOBALS['term_lang'][300]     = 'en';
$GLOBALS['term_lang'][301]     = 'de';
$before                        = inserted_count();
$r                             = create( array( 'name' => 'Odd', 'lang' => 'pl' ) );
check( 'a suffixed slug that is another language\'s term: own English term_exists with the term ID, nothing inserted', 'term_exists' === code( $r ) && array( 'term_id' => 301 ) === $r->data && false !== strpos( $r->message, 'term 301' ) && $before === inserted_count() );
$GLOBALS['term_lang'][301]     = 'pl';
$r                             = create( array( 'name' => 'Odd', 'lang' => 'pl' ) );
check( 'a suffixed slug already in this language is the existing term, matched by slug', false === $r['created'] && 301 === $r['term']['term_id'] && 'slug' === $r['matched_by'] );

// What core refuses (a name another language has, with a slug sent that is taken) is refused before the insert,
// in English, and a dry run answers the same.
$before = inserted_count();
$r      = create( array( 'name' => 'wheels', 'lang' => 'pl', 'slug' => 'wheels', 'dry_run' => true ) );
check( 'a dry run of what WordPress would refuse is term_exists too, not would_create', 'term_exists' === code( $r ) && array( 'term_id' => 13 ) === $r->data && $before === inserted_count() );
$r = create( array( 'name' => 'wheels', 'lang' => 'pl', 'slug' => 'wheels' ) );
check( 'a slug that is taken by another language\'s term: own English term_exists with the term ID, nothing inserted', 'term_exists' === code( $r ) && array( 'term_id' => 13 ) === $r->data && false === strpos( $r->message, 'Istnieje' ) && 'A post_tag term with this name or slug already exists: term 13. Send a different name, or a slug that is not taken.' === $r->message && $before === inserted_count() );
$GLOBALS['insert_error'] = new WP_Error( 'term_exists', 'Istnieje już taksonomia o takiej nazwie i uproszczonej nazwie.', 10 );
$r                       = create( array( 'name' => 'Raced', 'lang' => 'pl' ) );
check( 'a race with a term of another language: own message, not core\'s', 'term_exists' === code( $r ) && array( 'term_id' => 10 ) === $r->data && false === strpos( $r->message, 'Istnieje' ) );
$GLOBALS['insert_error'] = new WP_Error( 'term_exists', 'Istnieje już taksonomia o takiej nazwie i uproszczonej nazwie.' );
$r                       = create( array( 'name' => 'Raced', 'lang' => 'pl' ) );
check( 'a term_exists that names no term still gets the English message', 'term_exists' === code( $r ) && false === strpos( $r->message, 'Istnieje' ) && '' === (string) ( $r->data['term_id'] ?? '' ) );
$before = inserted_count();
$r      = create( array( 'name' => 'Rims', 'lang' => 'pl', 'slug' => 'wheels', 'dry_run' => true ) );
check( 'a dry run with a slug another language\'s term has warns that it would change', true === $r['would_create'] && array( 'slug_changed' ) === warning_codes( $r ) && $before === inserted_count() );
$r = create( array( 'name' => 'Rims', 'lang' => 'pl', 'slug' => 'wheels' ) );
check( 'a slug taken by another language\'s term and changed by WordPress is reported with the new slug', true === $r['created'] && 'wheels-2' === $r['term']['slug'] && array( 'slug_changed' ) === warning_codes( $r ) && false !== strpos( $r['warnings'][0]['message'], '"wheels-2"' ) );
$r = create( array( 'name' => 'Rims free', 'lang' => 'pl', 'slug' => 'rims-free' ) );
check( 'a slug that is kept gives no warning', true === $r['created'] && 'rims-free' === $r['term']['slug'] && array() === $r['warnings'] );
$r = create( array( 'name' => 'wheels', 'lang' => 'en' ) );
check( 'the same name in the same language is the existing term', false === $r['created'] && 13 === $r['term']['term_id'] );
$r = create( array( 'name' => 'wheels' ) );
check( 'without lang the existing term is returned', 13 === $r['term']['term_id'] && false === $r['created'] );

// Every same-name term is looked at, not only the oldest: an English twin with a lower ID does not hide the Polish
// term (which has its own slug), so no second Polish term is made.
$GLOBALS['terms'][]        = array( 310, 'post_tag', 'Common', 'common', 0 );
$GLOBALS['terms'][]        = array( 311, 'post_tag', 'Common', 'common-polski', 0 );
$GLOBALS['term_lang'][310] = 'en';
$GLOBALS['term_lang'][311] = 'pl';
$before                    = inserted_count();
$r                         = create( array( 'name' => 'Common', 'lang' => 'pl' ) );
check( 'the Polish term with its own slug is found behind the older English one', false === $r['created'] && 311 === $r['term']['term_id'] && 'name' === $r['matched_by'] && $before === inserted_count() );
$r = create( array( 'name' => 'Common', 'lang' => 'pl', 'dry_run' => true ) );
check( 'and a dry run says the same', false === $r['would_create'] && 311 === $r['term']['term_id'] );

// translation_of
$before = inserted_count();
check( 'translation_of needs lang', 'bad_translation' === code( create( array( 'translation_of' => 13 ) ) ) );
check( 'a missing original is refused', 'bad_translation' === code( create( array( 'translation_of' => 999, 'lang' => 'pl' ) ) ) );
check( 'an original of another taxonomy is refused', 'bad_translation' === code( create( array( 'translation_of' => 3, 'lang' => 'pl' ) ) ) );
$GLOBALS['uneditable'] = array( 13 );
$r                     = create( array( 'translation_of' => 13, 'lang' => 'pl' ) );
check( 'an original the user may not edit is refused like a missing one', 'bad_translation' === code( $r ) && 0 === strpos( $r->message, 'Term 13 is not a post_tag term you can edit' ) );
$GLOBALS['uneditable'] = array();
check( 'an original with no language is refused', 'bad_translation' === code( create( array( 'translation_of' => 14, 'lang' => 'de' ) ) ) );
check( 'the original in the same language is refused', 'bad_translation' === code( create( array( 'translation_of' => 13, 'lang' => 'en' ) ) ) );
$r = create( array( 'translation_of' => 10, 'lang' => 'pl' ) );
check( 'a group that has the language already: translation_exists with the term', 'translation_exists' === code( $r ) && array( 'term_id' => 12 ) === $r->data );
check( 'none of the refusals inserted anything', $before === inserted_count() );

$r = create( array( 'name' => 'Koła', 'slug' => 'kola', 'translation_of' => 13, 'lang' => 'pl' ) );
check( 'a translation is created in its language', true === $r['created'] && 'pl' === $r['term']['lang'] );
$new = $r['term']['term_id'];
check( 'it joined the original\'s group', array( 'en' => 13, 'pl' => $new ) == end( $GLOBALS['saved_groups'] ) );
$r = create( array( 'name' => 'Koła', 'translation_of' => 13, 'lang' => 'pl' ) );
check( 'a repeated call is translation_exists with the term, not a second one', 'translation_exists' === code( $r ) && array( 'term_id' => $new ) === $r->data );
$r = create( array( 'name' => 'Unrelated', 'slug' => 'plain', 'translation_of' => 10, 'lang' => 'de' ) );
check( 'an existing term that is not in the group is returned with a warning', false === $r['created'] && 14 === $r['term']['term_id'] && array( 'not_in_translation_group' ) === warning_codes( $r ) );
$before = inserted_count();
$r      = create( array( 'name' => 'Dry translation', 'translation_of' => 13, 'lang' => 'de', 'dry_run' => true ) );
check( 'a dry run checks the pairing and creates nothing', true === $r['dry_run'] && 13 === $r['term']['translation_of'] && $before === inserted_count() );

// Parents and languages: from here categories are translated too. Category 4 is Polish, 3 and 5 are English.
$GLOBALS['translated'][] = 'category';
$GLOBALS['term_lang'][3] = 'en';
$GLOBALS['term_lang'][4] = 'pl';
$GLOBALS['term_lang'][5] = 'en';
$before = inserted_count();
$r      = create( array( 'taxonomy' => 'category', 'name' => 'Wrong language child', 'parent' => 4, 'lang' => 'en' ) );
check( 'a parent in another language is refused', 'bad_parent' === code( $r ) && $before === inserted_count() );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Polish child', 'parent' => 4, 'lang' => 'pl' ) );
check( 'a parent in the same language is accepted', true === $r['created'] && 'pl' === $r['term']['lang'] && 4 === $r['term']['parent'] );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Inheriting child', 'parent' => 4 ) );
check( 'without lang the new term takes the parent\'s language', true === $r['created'] && 'pl' === $r['term']['lang'] && 'pl' === $GLOBALS['term_lang'][ $r['term']['term_id'] ] );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Reviews', 'parent' => 3, 'lang' => 'pl' ) );
check( 'an existing English category is not the match for a Polish one, and a parent in English is refused first', 'bad_parent' === code( $r ) );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Reviews', 'parent' => 3, 'lang' => 'en' ) );
check( 'in the language of the existing category the match is returned', false === $r['created'] && 5 === $r['term']['term_id'] );

// The <slug>-<lang> made for a root category belongs to a Polish child elsewhere in the tree: not a match.
$GLOBALS['terms'][]        = array( 320, 'category', 'Desk', 'desk', 0 );
$GLOBALS['terms'][]        = array( 321, 'category', 'Desk', 'desk-pl', 4 );
$GLOBALS['term_lang'][320] = 'en';
$GLOBALS['term_lang'][321] = 'pl';
$before                    = inserted_count();
$r                         = create( array( 'taxonomy' => 'category', 'name' => 'Desk', 'lang' => 'pl' ) );
check( 'a made slug held by a term under another parent is term_exists, never that term as the match', 'term_exists' === code( $r ) && array( 'term_id' => 321 ) === $r->data && $before === inserted_count() );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Desk', 'lang' => 'pl', 'parent' => 4 ) );
check( 'under its own parent it is the match', false === $r['created'] && 321 === $r['term']['term_id'] );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Desk', 'lang' => 'pl', 'slug' => 'desk-polski' ) );
check( 'with a slug of its own the Polish root category is made', true === $r['created'] && 0 === $r['term']['parent'] && 'desk-polski' === $r['term']['slug'] );
// A slug sent that only a non-sibling has: core makes it unique, no term_exists (hierarchical taxonomy).
$GLOBALS['terms'][]        = array( 322, 'category', 'Chair', 'chair', 4 );
$GLOBALS['terms'][]        = array( 323, 'category', 'Lamp', 'lamp', 0 );
$GLOBALS['term_lang'][322] = 'de';
$GLOBALS['term_lang'][323] = 'en';
$r                         = create( array( 'taxonomy' => 'category', 'name' => 'Lamp', 'lang' => 'pl', 'slug' => 'chair', 'dry_run' => true ) );
check( 'a sent slug held by a term under another parent: a dry run would create, with slug_changed', true === $r['would_create'] && array( 'slug_changed' ) === warning_codes( $r ) );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Lamp', 'lang' => 'pl', 'slug' => 'chair' ) );
check( 'and the real call creates the root category with a unique slug', true === $r['created'] && 0 === $r['term']['parent'] && 'chair-2' === $r['term']['slug'] && array( 'slug_changed' ) === warning_codes( $r ) );

// ---------------------------------------------------------------------------------------------------------
// The write lock: one real call per taxonomy, from the first check to the last write
// ---------------------------------------------------------------------------------------------------------

$wait = new ReflectionProperty( 'Spoko_Content_MCP', 'lock_wait' );
$wait->setValue( null, 0.2 );
$key                    = Spoko_Content_MCP::LOCK_PREFIX . 'term_' . md5( 'post_tag' );
$GLOBALS['wpdb']->rows  = array( $key => time() . ':other-call' );
$before                 = inserted_count();
$r                      = create( array( 'name' => 'Locked out' ) );
check( 'while another create-term call in the taxonomy runs: term_busy, nothing inserted', 'term_busy' === code( $r ) && $before === inserted_count() );
$r = create( array( 'taxonomy' => 'category', 'name' => 'Other taxonomy' ) );
check( 'another taxonomy is not held up', true === $r['created'] );
$r = create( array( 'name' => 'Locked out', 'dry_run' => true ) );
check( 'a dry run takes no lock', true === $r['would_create'] );
$GLOBALS['wpdb']->rows = array();
$GLOBALS['wpdb']->log  = array();
$r                     = create( array( 'name' => 'Unlocked' ) );
check( 'a real call takes the lock and releases it', true === $r['created'] && array() === $GLOBALS['wpdb']->rows && 1 === count( preg_grep( '/^INSERT IGNORE .*' . preg_quote( $key, '/' ) . '/', $GLOBALS['wpdb']->log ) ) );
check( 'and confirms it still holds the lock before the insert and again before Polylang', 2 === count( preg_grep( '/^UPDATE wp_options .*' . preg_quote( $key, '/' ) . '/', $GLOBALS['wpdb']->log ) ) );
$GLOBALS['wpdb']->log = array();
$r                    = create( array( 'taxonomy' => 'nav_menu', 'name' => 'Menu' ) );
check( 'a taxonomy the tool does not serve is refused before any lock', 'cannot_create_terms' === code( $r ) && array() === $GLOBALS['wpdb']->log );
// Another call takes the taxonomy over while wp_insert_term() runs: no language, no pairing, the new term goes.
$steal = function () use ( $key ) { $GLOBALS['wpdb']->rows[ $key ] = time() . ':other-call'; };
add_action( 'create_term', $steal );
$before  = inserted_count();
$deleted = count( $GLOBALS['deleted_terms'] );
$r       = create( array( 'name' => 'Overtaken', 'translation_of' => 13, 'lang' => 'de' ) );
remove_action( 'create_term', $steal );
check( 'a lock lost during the insert: lock_lost, the term this call made is removed, nothing paired', 'lock_lost' === code( $r ) && false !== strpos( $r->message, 'create-term' ) && $before + 1 === inserted_count() && $deleted + 1 === count( $GLOBALS['deleted_terms'] ) && ! isset( pll_get_term_translations( 13 )['de'] ) );
$GLOBALS['wpdb']->rows = array();
$wait->setValue( null, 10.0 );

// Polylang does not keep the pairing: the new term is removed again and the call fails.
$GLOBALS['refuse_pairing'] = true;
$before                    = inserted_count();
$r                         = create( array( 'name' => 'Unpaired', 'translation_of' => 13, 'lang' => 'de' ) );
$made                      = end( $GLOBALS['inserts'] );
check( 'a pairing Polylang did not save: translation_failed', 'translation_failed' === code( $r ) && false !== strpos( $r->message, 'term 13' ) && $before + 1 === inserted_count() );
check( 'and the term the call made is gone', ! array_filter( $GLOBALS['terms'], function ( $row ) { return 'Unpaired' === $row[2]; } ) && count( $GLOBALS['deleted_terms'] ) > 0 );
unset( $GLOBALS['refuse_pairing'] );
$r = create( array( 'name' => 'Unpaired', 'translation_of' => 13, 'lang' => 'de' ) );
check( 'once Polylang saves it, the same call pairs the term', true === $r['created'] && 'de' === $r['term']['lang'] && $r['term']['term_id'] === ( pll_get_term_translations( 13 )['de'] ?? null ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
