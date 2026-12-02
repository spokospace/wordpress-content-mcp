<?php
/**
 * A stub of WordPress's post type registry for the tests that load posts. $GLOBALS['post_types'] maps each
 * registered type to the arguments Spoko_Content_MCP::post_types() reads: _builtin, show_ui, show_in_rest and
 * supports.
 */

$GLOBALS['post_types'] = array(
	'post'         => array( '_builtin' => true, 'show_ui' => true, 'show_in_rest' => true, 'supports' => array( 'editor', 'thumbnail' ) ),
	'page'         => array( '_builtin' => true, 'show_ui' => true, 'show_in_rest' => true, 'supports' => array( 'editor', 'thumbnail' ) ),
	'attachment'   => array( '_builtin' => true, 'show_ui' => true, 'show_in_rest' => true, 'supports' => array() ),
	'wp_block'     => array( '_builtin' => true, 'show_ui' => true, 'show_in_rest' => true, 'supports' => array( 'editor' ) ),
	// A custom type the block editor opens.
	'case_study'   => array( '_builtin' => false, 'show_ui' => true, 'show_in_rest' => true, 'supports' => array( 'editor', 'thumbnail' ) ),
	// Custom types the block editor cannot open: not in the REST API, without the editor, or without an edit screen.
	'legacy'       => array( '_builtin' => false, 'show_ui' => true, 'show_in_rest' => false, 'supports' => array( 'editor' ) ),
	'product_feed' => array( '_builtin' => false, 'show_ui' => true, 'show_in_rest' => true, 'supports' => array() ),
	'hidden_store' => array( '_builtin' => false, 'show_ui' => false, 'show_in_rest' => true, 'supports' => array( 'editor' ) ),
);
function get_post_types( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['post_types'] as $name => $type ) {
		foreach ( $args as $key => $value ) {
			if ( $type[ $key ] !== $value ) {
				continue 2;
			}
		}
		$out[ $name ] = $name;
	}
	return $out;
}
function get_post_types_by_support( $feature ) {
	return array_keys( array_filter( $GLOBALS['post_types'], function ( $type ) use ( $feature ) { return in_array( $feature, $type['supports'], true ); } ) );
}
function post_type_exists( $type ) { return isset( $GLOBALS['post_types'][ $type ] ); }
function post_type_supports( $type, $feature ) { return in_array( $feature, $GLOBALS['post_types'][ $type ]['supports'] ?? array(), true ); }
