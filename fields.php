<?php
/**
 * The fields of a post outside its content: title, excerpt and the SEO plugin's title, description and focus keyword.
 * update-live-fields changes them on a published, private or scheduled post, always as an edit held for approval
 * (held.php); create-draft, update-draft and get-outline share the seo object.
 *
 * Fields are named "title", "excerpt" and "seo.<name>" in a flat list here and in a held edit; the tools take and
 * return the seo ones as an object.
 *
 * Design: .ai/specs/2026-12-25-live-fields-seo.md.
 *
 * @package spoko-content-mcp
 */

defined( 'ABSPATH' ) || exit;

final class Spoko_Content_MCP_Fields {

	/**
	 * Field name => WP_Post property, for the fields WordPress itself has.
	 */
	const POST_FIELDS = array(
		'title'   => 'post_title',
		'excerpt' => 'post_excerpt',
	);

	/**
	 * Rank Math's post meta. Its robots, canonical and social fields are left out on purpose: a wrong value there
	 * takes a page out of search results.
	 */
	const RANK_MATH = array(
		'title'         => 'rank_math_title',
		'description'   => 'rank_math_description',
		'focus_keyword' => 'rank_math_focus_keyword',
	);

	/**
	 * SEO field => post meta key, or an empty array when the site has no supported SEO plugin. Sites with another
	 * plugin map its meta with the filter spoko_content_mcp_seo_meta ($map); the keys stay title, description and
	 * focus_keyword.
	 *
	 * @return array<string, string>
	 */
	public static function seo_map(): array {
		$map = (array) apply_filters( 'spoko_content_mcp_seo_meta', defined( 'RANK_MATH_VERSION' ) ? self::RANK_MATH : array() );
		return array_filter( array_intersect_key( $map, self::RANK_MATH ), 'is_string' );
	}

	/**
	 * The input schema of the seo object, shared by the tools that take one.
	 */
	public static function seo_schema(): array {
		return array(
			'type'                 => 'object',
			'description'          => 'Rank Math title, description and focus keyword (comma-separated), as plain text; Rank Math variables such as %title% work. Send only the ones to change; "" clears one, so the site\'s template applies again. Refused with seo_inactive when the site has no supported SEO plugin.',
			'properties'           => array(
				'title'         => array(
					'type'      => 'string',
					'maxLength' => 300,
				),
				'description'   => array(
					'type'      => 'string',
					'maxLength' => 1000,
				),
				'focus_keyword' => array(
					'type'      => 'string',
					'maxLength' => 500,
				),
			),
			'minProperties'        => 1,
			'additionalProperties' => false,
		);
	}

	/**
	 * The update-live-fields ability, registered only while edits to live posts are held.
	 *
	 * @param array $post_id Shared post_id schema.
	 * @param array $hash    Shared expected_hash schema.
	 * @param array $dry_run Shared dry_run schema.
	 * @param array $meta    Annotations.
	 */
	public static function ability( array $post_id, array $hash, array $dry_run, array $meta ): array {
		return array(
			'label'               => 'Propose fields of a published post',
			'description'         => 'Propose a new title, excerpt or SEO title, description and focus keyword (seo) for a PUBLISHED, private or scheduled post. Nothing goes live: the change joins the post\'s edit held for approval, next to any content changes, and a person approves both on review_url. Send only the fields to change; get-outline has the current values. The slug is not a field here, since changing it breaks the address. expected_hash is the content_hash of your latest read. The response has previous (what is published) and current (what is proposed) for every field sent; sending the published value again withdraws that field. For a draft use update-draft. Run with dry_run first.',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id'       => $post_id,
					'expected_hash' => $hash,
					'title'         => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 300,
					),
					'excerpt'       => array(
						'type'      => 'string',
						'maxLength' => 1000,
					),
					'seo'           => self::seo_schema(),
					'dry_run'       => $dry_run,
				),
				'required'             => array( 'post_id', 'expected_hash' ),
				'additionalProperties' => false,
			),
			'execute_callback'    => array( __CLASS__, 'update_live' ),
			'permission_callback' => array( 'Spoko_Content_MCP', 'can_edit_input_post' ),
			'meta'                => array( 'annotations' => $meta ),
		);
	}

	/**
	 * The fields in a tool's input, cleaned, as a flat list; or the error that refuses the call. Plain text only:
	 * wp_strip_all_tags(), not sanitize_text_field(), which removes "%ca" from a variable such as %category%.
	 *
	 * @param array    $input Tool input.
	 * @param string[] $only  Which of title, excerpt and seo to read.
	 * @return array<string, string>|WP_Error
	 */
	public static function from_input( array $input, array $only = array( 'title', 'excerpt', 'seo' ) ) {
		$input  = array_intersect_key( $input, array_flip( $only ) );
		$fields = array();
		foreach ( array_keys( self::POST_FIELDS ) as $name ) {
			if ( isset( $input[ $name ] ) ) {
				$fields[ $name ] = trim( wp_strip_all_tags( (string) $input[ $name ] ) );
			}
		}
		if ( isset( $fields['title'] ) && '' === $fields['title'] ) {
			return new WP_Error( 'no_title', 'The title is empty.' );
		}
		if ( ! empty( $input['seo'] ) ) {
			$map = self::seo_map();
			foreach ( (array) $input['seo'] as $name => $value ) {
				if ( ! isset( $map[ $name ] ) ) {
					return new WP_Error( 'seo_inactive', sprintf( 'This site has no SEO plugin with the field "%s" that this tool supports (Rank Math). Nothing was changed.', $name ) );
				}
				$fields[ 'seo.' . $name ] = trim( wp_strip_all_tags( (string) $value, true ) );
			}
		}
		return $fields;
	}

	/**
	 * What the database has for these fields.
	 *
	 * @param WP_Post  $post  The post as it is in the database.
	 * @param string[] $names Field names.
	 * @return array<string, string>
	 */
	public static function stored( $post, array $names ): array {
		$map    = self::seo_map();
		$values = array();
		foreach ( $names as $name ) {
			if ( isset( self::POST_FIELDS[ $name ] ) ) {
				$values[ $name ] = (string) $post->{ self::POST_FIELDS[ $name ] };
				continue;
			}
			$key             = $map[ substr( $name, 4 ) ] ?? '';
			$value           = '' === $key ? '' : get_post_meta( $post->ID, $key, true );
			$values[ $name ] = is_scalar( $value ) ? (string) $value : '';
		}
		return $values;
	}

	/**
	 * The seo object of a post for get-outline: the stored values with the held ones over them, or null when the site
	 * has no supported SEO plugin. "" means that the site's template applies.
	 *
	 * @param int   $post_id Post.
	 * @param array $held    Fields of the held edit to show, if any.
	 * @return array|null
	 */
	public static function seo( int $post_id, array $held = array() ) {
		$names = self::seo_names();
		if ( ! $names ) {
			return null;
		}
		$post = get_post( $post_id );
		return self::nested( array_merge( self::stored( $post, $names ), array_intersect_key( $held, array_flip( $names ) ) ) )['seo'];
	}

	/**
	 * @return string[] The names of the SEO fields this site has ("seo.title"…).
	 */
	private static function seo_names(): array {
		return array_map(
			static function ( $name ) {
				return 'seo.' . $name;
			},
			array_keys( self::seo_map() )
		);
	}

	/**
	 * Whether a flat list has SEO fields this site cannot save now: the SEO plugin was turned off after the agent
	 * proposed them.
	 *
	 * @param array<string, string> $fields Flat list.
	 */
	public static function seo_missing( array $fields ): bool {
		return array() !== array_diff( array_keys( array_diff_key( $fields, self::POST_FIELDS ) ), self::seo_names() );
	}

	/**
	 * A flat field list as the tools return it: the seo fields in an object.
	 *
	 * @param array<string, string> $fields Flat list.
	 */
	public static function nested( array $fields ): array {
		$out = array();
		foreach ( $fields as $name => $value ) {
			if ( 0 === strpos( $name, 'seo.' ) ) {
				$out['seo'][ substr( $name, 4 ) ] = $value;
			} else {
				$out[ $name ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The wp_update_post() array (without the ID) for the title and excerpt in a flat list.
	 *
	 * @param array<string, string> $fields Flat list.
	 */
	public static function postarr( array $fields ): array {
		$postarr = array();
		foreach ( array_intersect_key( $fields, self::POST_FIELDS ) as $name => $value ) {
			$postarr[ self::POST_FIELDS[ $name ] ] = $value;
		}
		return $postarr;
	}

	/**
	 * The SEO fields in a flat list as post meta key => value.
	 *
	 * @param array<string, string> $fields Flat list.
	 */
	public static function seo_meta( array $fields ): array {
		$meta = array();
		foreach ( self::seo_map() as $name => $key ) {
			if ( isset( $fields[ 'seo.' . $name ] ) ) {
				$meta[ $key ] = $fields[ 'seo.' . $name ];
			}
		}
		return $meta;
	}

	/**
	 * Saves the SEO fields in a flat list; an empty one is deleted, so the site's template applies.
	 *
	 * @param int                   $post_id Post.
	 * @param array<string, string> $fields  Flat list.
	 */
	public static function save_seo( int $post_id, array $fields ): void {
		foreach ( self::seo_meta( $fields ) as $key => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
			}
		}
	}

	/**
	 * A field's name for a person.
	 */
	public static function label( string $name ): string {
		switch ( $name ) {
			case 'title':
				return __( 'Title', 'spoko-content-mcp' );
			case 'excerpt':
				return __( 'Excerpt', 'spoko-content-mcp' );
			case 'seo.title':
				return __( 'SEO title', 'spoko-content-mcp' );
			case 'seo.description':
				return __( 'SEO description', 'spoko-content-mcp' );
			default:
				return __( 'Focus keyword', 'spoko-content-mcp' );
		}
	}

	/**
	 * update-live-fields: adds the fields to the post's held edit. Every check runs before the write.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function update_live( $input = array() ) {
		$fields = self::from_input( (array) $input );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		if ( ! $fields ) {
			return new WP_Error( 'nothing_to_update', 'Send at least one of title, excerpt or seo.' );
		}
		return Spoko_Content_MCP::locked_write(
			$input,
			static function ( $post, bool $held ) use ( $input, $fields ) {
				if ( ! $held ) {
					return new WP_Error( 'not_held', sprintf( 'Post %d has status "%s" and its edits are not held for approval, so this tool does not change it. Use update-draft for a draft.', $post->ID, $post->post_status ) );
				}
				// $post is the held version; previous is what is published.
				$previous = self::stored( get_post( $post->ID ), array_keys( $fields ) );
				$changed  = array_keys( array_diff_assoc( $fields, $previous ) );
				$result   = array(
					'post_id'  => $post->ID,
					'changed'  => $changed,
					'previous' => self::nested( $previous ),
					'current'  => self::nested( $fields ),
				);
				if ( ! empty( $input['dry_run'] ) ) {
					return array(
						'dry_run'      => true,
						'saved'        => false,
						'held'         => true,
						'content_hash' => Spoko_Content_MCP::hash( (string) $post->post_content ),
					) + $result;
				}
				$lost = Spoko_Content_MCP::check_lock();
				if ( $lost ) {
					return $lost;
				}
				$stored = Spoko_Content_MCP_Held::store( $post->ID, array( 'fields' => $fields ) );
				return is_wp_error( $stored ) ? $stored : $stored + $result;
			}
		);
	}
}
