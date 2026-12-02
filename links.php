<?php
/**
 * The link and image check of one post: every link, image and media reference in its blocks, and its featured
 * image. Internal links and media are checked in the database and on disk (no HTTP): a link to a post that does not
 * exist or is not public, an attachment that was deleted, a file missing from the uploads folder, an image whose id
 * and file disagree, a #fragment with no target. Links to other sites are listed as unchecked.
 *
 * Used by create-draft (warnings), request-publish (stored with the request), the review page and publish-post.
 *
 * @package spoko-content-mcp
 */

defined( 'ABSPATH' ) || exit;

final class Spoko_Content_MCP_Links {

	/**
	 * Results that mean a reader would hit a dead end. A site can make these block publish-post
	 * (spoko_content_mcp_block_on_broken_links).
	 */
	const BROKEN = array( 'broken', 'not_public', 'missing_file', 'no_attachment' );

	/**
	 * Reasons of an "unchecked" result that are not worth showing: nothing was wrong, the link was simply not
	 * looked at (another site, or a scheme such as mailto: that has nothing to check).
	 */
	const QUIET = array( 'external' );

	/**
	 * Block attributes that hold media: attachment IDs, and URLs.
	 */
	const MEDIA_ATTRS = array(
		'core/image'      => array( array( 'id' ), array( 'url' ) ),
		'core/cover'      => array( array( 'id' ), array( 'url' ) ),
		'core/media-text' => array( array( 'mediaId' ), array( 'mediaUrl' ) ),
		'core/file'       => array( array( 'id' ), array( 'href' ) ),
		'core/video'      => array( array( 'id' ), array( 'src' ) ),
		'core/audio'      => array( array( 'id' ), array( 'src' ) ),
		'core/gallery'    => array( array( 'ids' ), array() ),
	);

	/**
	 * Results already found during the running check(), by address and by "#<attachment ID>".
	 *
	 * @var array<string, string[]>
	 */
	private static $seen = array();

	/**
	 * Checks one saved post: its content and its featured image.
	 *
	 * @param WP_Post $post The post.
	 * @return array array( 'summary' => counts per result, 'links' => every finding ).
	 */
	public static function check_post( $post ): array {
		return self::check( (string) $post->post_content, (int) get_post_thumbnail_id( $post ) );
	}

	/**
	 * Checks block markup and a featured image.
	 *
	 * @param string $content   Serialized blocks.
	 * @param int    $thumbnail Featured image ID, 0 for none.
	 * @return array array( 'summary' => counts per result, 'links' => every finding ).
	 */
	public static function check( string $content, int $thumbnail = 0 ): array {
		self::$seen = array();
		$anchors    = self::anchors( $content );
		$links   = array();
		self::walk( parse_blocks( $content ), array(), $anchors, $links );
		if ( $thumbnail ) {
			$links[] = self::finding( 'featured_image', '', '_thumbnail_id', (string) $thumbnail, self::check_attachment( $thumbnail ) );
		}

		// One finding per place and address: an <img> and its block attribute often name the same file.
		$unique = array();
		foreach ( $links as $link ) {
			$key            = $link['path'] . '|' . $link['url'];
			$unique[ $key ] = $unique[ $key ] ?? $link;
		}
		$links   = array_values( $unique );
		$summary = array_count_values( array_column( $links, 'result' ) );
		ksort( $summary );
		return array(
			'summary' => $summary,
			'links'   => $links,
		);
	}

	/**
	 * The findings worth showing: everything that is not ok, except links that were simply not looked at.
	 *
	 * @param array $report What check() returned.
	 * @return array[]
	 */
	public static function problems( array $report ): array {
		return array_values(
			array_filter(
				$report['links'],
				static function ( $link ) {
					return 'ok' !== $link['result'] && ! ( 'unchecked' === $link['result'] && in_array( $link['reason'], self::QUIET, true ) );
				}
			)
		);
	}

	/**
	 * The findings that would make a reader hit a dead end (BROKEN).
	 *
	 * @param array[] $links Findings.
	 * @return array[]
	 */
	public static function broken( array $links ): array {
		return array_values(
			array_filter(
				$links,
				static function ( $link ) {
					return in_array( $link['result'], self::BROKEN, true );
				}
			)
		);
	}

	/**
	 * One line per finding, for messages and the review page.
	 */
	public static function describe( array $link ): string {
		$where = 'featured_image' === $link['path'] ? 'featured image' : 'block ' . $link['path'];
		return sprintf( '%s at %s: %s', $link['result'], $where, '' === $link['reason'] ? $link['url'] : $link['reason'] . ' (' . $link['url'] . ')' );
	}

	/**
	 * Collects the findings of a block tree.
	 *
	 * @param array    $blocks  Parsed blocks.
	 * @param int[]    $prefix  Path of the parent.
	 * @param string[] $anchors Element IDs present in the post.
	 * @param array    $links   Collected findings.
	 */
	private static function walk( array $blocks, array $prefix, array $anchors, array &$links ): void {
		foreach ( $blocks as $i => $block ) {
			$path  = implode( '.', array_merge( $prefix, array( $i ) ) );
			$name  = (string) $block['blockName'];
			$attrs = (array) $block['attrs'];

			if ( 'core/embed' === $name || 0 === strpos( $name, 'core-embed/' ) ) {
				if ( ! empty( $attrs['url'] ) ) {
					$links[] = self::finding( $path, $name, 'url', (string) $attrs['url'], array( 'unchecked', 'embed' ) );
				}
			}

			list( $id_attrs, $url_attrs ) = self::MEDIA_ATTRS[ $name ] ?? array( array(), array() );
			foreach ( $id_attrs as $attr ) {
				foreach ( array_filter( array_map( 'intval', (array) ( $attrs[ $attr ] ?? array() ) ) ) as $id ) {
					$links[] = self::finding( $path, $name, $attr, (string) $id, self::check_attachment( $id ) );
				}
			}
			foreach ( $url_attrs as $attr ) {
				if ( ! empty( $attrs[ $attr ] ) && is_string( $attrs[ $attr ] ) ) {
					$links[] = self::finding( $path, $name, $attr, $attrs[ $attr ], self::check_url( $attrs[ $attr ], $anchors ) );
				}
			}

			$html = (string) $block['innerHTML'];
			if ( '' !== trim( $html ) ) {
				$tags = new WP_HTML_Tag_Processor( $html );
				while ( $tags->next_tag() ) {
					$tag = $tags->get_tag();
					if ( 'A' === $tag ) {
						$href = $tags->get_attribute( 'href' );
						if ( is_string( $href ) ) {
							$links[] = self::finding( $path, $name, 'href', $href, self::check_url( $href, $anchors ) );
						}
					} elseif ( 'IMG' === $tag ) {
						$src = $tags->get_attribute( 'src' );
						if ( is_string( $src ) ) {
							$result = self::check_url( $src, $anchors );
							if ( 'ok' === $result[0] && 'core/image' === $name && ! empty( $attrs['id'] ) ) {
								$result = self::check_image_id( (int) $attrs['id'], $src );
							}
							$links[] = self::finding( $path, $name, 'src', $src, $result );
						}
						$srcset = $tags->get_attribute( 'srcset' );
						foreach ( is_string( $srcset ) ? explode( ',', $srcset ) : array() as $entry ) {
							$url = preg_replace( '/\s.*$/s', '', trim( $entry ) );
							if ( '' !== $url ) {
								$links[] = self::finding( $path, $name, 'srcset', $url, self::check_url( $url, $anchors ) );
							}
						}
					}
				}
			}

			self::walk( $block['innerBlocks'], array_merge( $prefix, array( $i ) ), $anchors, $links );
		}
	}

	/**
	 * Element IDs in the post, the targets of its #fragment links.
	 *
	 * @return string[]
	 */
	private static function anchors( string $content ): array {
		$ids  = array();
		$tags = new WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag() ) {
			$id = $tags->get_attribute( 'id' );
			if ( is_string( $id ) && '' !== $id ) {
				$ids[ $id ] = true;
			}
		}
		// Block anchors are written into the HTML as id, but a dynamic block may only have the attribute.
		if ( preg_match_all( '/"anchor":"((?:[^"\\\\]|\\\\.)*)"/', $content, $matches ) ) {
			foreach ( $matches[1] as $anchor ) {
				$ids[ (string) json_decode( '"' . $anchor . '"' ) ] = true;
			}
		}
		return array_keys( $ids );
	}

	/**
	 * @param string   $path      Block path, or "featured_image".
	 * @param string   $block     Block name.
	 * @param string   $attribute Attribute that holds the address.
	 * @param string   $url       The address (or attachment ID).
	 * @param string[] $result    array( result, reason ).
	 */
	private static function finding( string $path, string $block, string $attribute, string $url, array $result ): array {
		return array(
			'path'      => $path,
			'block'     => $block,
			'attribute' => $attribute,
			'url'       => $url,
			'result'    => $result[0],
			'reason'    => $result[1] ?? '',
		);
	}

	/**
	 * Checks an address found in the post.
	 *
	 * @param string   $url     The address as written.
	 * @param string[] $anchors Element IDs present in the post.
	 * @return string[] array( result, reason ).
	 */
	private static function check_url( string $url, array $anchors ): array {
		$url = trim( $url );
		if ( ! isset( self::$seen[ $url ] ) ) {
			self::$seen[ $url ] = self::check_address( $url, $anchors );
		}
		return self::$seen[ $url ];
	}

	/**
	 * check_url() without the memo.
	 *
	 * @param string   $url     The address, trimmed.
	 * @param string[] $anchors Element IDs present in the post.
	 * @return string[] array( result, reason ).
	 */
	private static function check_address( string $url, array $anchors ): array {
		if ( '' === $url ) {
			return array( 'broken', 'empty' );
		}
		if ( '#' === $url[0] ) {
			$target = rawurldecode( substr( $url, 1 ) );
			return '' === $target || 'top' === $target || in_array( $target, $anchors, true ) ? array( 'ok' ) : array( 'broken', 'no_anchor' );
		}
		if ( preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $url, $m ) && ! in_array( strtolower( $m[1] ), array( 'http', 'https' ), true ) ) {
			// mailto:, tel: and the like have nothing to check; javascript: never belongs in a link.
			return 'javascript' === strtolower( $m[1] ) ? array( 'broken', 'javascript' ) : array( 'ok' );
		}
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		} elseif ( '/' === $url[0] ) {
			$url = home_url( $url );
		} elseif ( ! preg_match( '#^https?://#i', $url ) ) {
			// "page.html" or "?p=1": where it leads depends on the page that shows it.
			return array( 'unchecked', 'relative' );
		}

		$media = Spoko_Content_MCP::library_file( $url );
		if ( null !== $media ) {
			return self::check_media_file( $media );
		}

		$home    = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host    = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$own     = '' !== $host && $host === $home;
		$post_id = $own ? (int) url_to_postid( $url ) : 0;
		/**
		 * Maps an address to a post of this site, for headless sites whose frontend has its own host, so links to
		 * the frontend are checked in the database too.
		 *
		 * @param int    $post_id The post the address leads to, 0 when none is known.
		 * @param string $url     The address.
		 */
		$post_id = (int) apply_filters( 'spoko_content_mcp_internal_url', $post_id, $url );
		if ( $post_id > 0 ) {
			return self::check_target( $post_id );
		}
		// An archive, a feed or a route of this site, or another site: not checked here.
		return array( 'unchecked', $own ? 'not_a_post' : 'external' );
	}

	/**
	 * A post a link leads to: readers can open it only when it is published.
	 *
	 * @return string[] array( result, reason ).
	 */
	private static function check_target( int $post_id ): array {
		$target = get_post( $post_id );
		if ( ! $target || 'trash' === $target->post_status ) {
			return array( 'broken', 'not_found' );
		}
		if ( 'attachment' === $target->post_type || 'publish' === $target->post_status ) {
			return array( 'ok' );
		}
		return array( 'not_public', $target->post_status );
	}

	/**
	 * An attachment named by ID: it exists and its file is on disk.
	 *
	 * @return string[] array( result, reason ).
	 */
	private static function check_attachment( int $id ): array {
		$key = '#' . $id;
		if ( ! isset( self::$seen[ $key ] ) ) {
			$file               = 'attachment' === get_post_type( $id ) ? get_attached_file( $id ) : null;
			self::$seen[ $key ] = null === $file ? array( 'no_attachment', '' ) : ( $file && file_exists( $file ) ? array( 'ok' ) : array( 'missing_file', '' ) );
		}
		return self::$seen[ $key ];
	}

	/**
	 * A file in the media library, by its path inside the uploads folder. A size variant ("-300x200") counts as
	 * present when its original is, since some sites make sizes on request.
	 *
	 * @return string[] array( result, reason ).
	 */
	private static function check_media_file( string $relative ): array {
		$base = rtrim( (string) wp_get_upload_dir()['basedir'], '/\\' ) . '/';
		if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
			return array( 'missing_file', '' );
		}
		if ( file_exists( $base . $relative ) ) {
			return array( 'ok' );
		}
		$original = preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $relative );
		return $original !== $relative && file_exists( $base . $original ) ? array( 'ok' ) : array( 'missing_file', '' );
	}

	/**
	 * A core/image whose id names one attachment and whose src shows another file is "mismatch": the editor and the
	 * page show different images.
	 *
	 * @return string[] array( result, reason ).
	 */
	private static function check_image_id( int $id, string $src ): array {
		$found = self::check_attachment( $id );
		if ( 'ok' !== $found[0] ) {
			return $found;
		}
		$path = Spoko_Content_MCP::library_file( '/' === $src[0] && '/' !== ( $src[1] ?? '' ) ? home_url( $src ) : $src );
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( null === $path || '' === $file ) {
			return array( 'ok' );
		}
		$base = static function ( $name ) {
			return strtolower( preg_replace( '/(-\d+x\d+|-scaled)(\.[a-z0-9]+)$/i', '$2', $name ) );
		};
		return $base( $path ) === $base( $file ) ? array( 'ok' ) : array( 'mismatch', 'id ' . $id . ' is ' . $file );
	}
}
