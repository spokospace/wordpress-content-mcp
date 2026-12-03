<?php
/**
 * The link and image check of one post: every link, image and media reference in its blocks, and its featured
 * image. Internal links and media are checked in the database and on disk: a link to a post that does not exist or
 * is not public, an attachment that was deleted, a file missing from the uploads folder, an image whose id and file
 * disagree, a #fragment with no target. With $external, links to other sites (and addresses of this site that are
 * not a post or a file) are requested with HEAD, in parallel, within a time budget, and cached for a day.
 *
 * Used by check-links, create-draft (warnings), request-publish (stored with the request), the review page and
 * publish-post.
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
	const QUIET = array( 'external', 'disabled' );

	/**
	 * Seconds one request may take.
	 */
	const HTTP_TIMEOUT = 5;

	/**
	 * Requests sent at once to one host, and in all.
	 */
	const PER_HOST  = 3;
	const PER_ROUND = 12;

	/**
	 * Seconds an external result is cached (transient spoko_content_mcp_link_<md5 of the URL>); results that may be
	 * temporary (unchecked: timeouts, server errors, refusals) only for an hour.
	 */
	const CACHE_TTL        = 86400;
	const CACHE_TTL_UNSURE = 3600;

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
	 * Seconds all external requests of one check may take together; what does not fit is unchecked (budget).
	 *
	 * @var float
	 */
	private static $http_budget = 20.0;

	/**
	 * External results of this request, by URL, budget ones included: a check run before a write lock is taken
	 * (prefetch()) answers the same check under the lock without HTTP.
	 *
	 * @var array<string, array>
	 */
	private static $http_memo = array();

	/**
	 * Checks one saved post: its content and its featured image.
	 *
	 * @param WP_Post $post The post.
	 * @return array array( 'summary' => counts per result, 'links' => every finding ).
	 */
	public static function check_post( $post, bool $external = false, bool $fresh = false ): array {
		return self::check( (string) $post->post_content, (int) get_post_thumbnail_id( $post ), $external, $fresh );
	}

	/**
	 * Requests the post's external links now, before a caller takes the post's write lock, so the check it runs
	 * under the lock (check_post() with $external) needs no HTTP and the lock is not held for up to the budget.
	 *
	 * @param WP_Post|null $post  The post.
	 * @param bool         $fresh Skip the cache.
	 */
	public static function prefetch( $post, bool $fresh = false ): void {
		if ( $post ) {
			self::check_post( $post, true, $fresh );
		}
	}

	/**
	 * Checks block markup and a featured image.
	 *
	 * @param string $content   Serialized blocks.
	 * @param int    $thumbnail Featured image ID, 0 for none.
	 * @param bool   $external  Also request links to other sites over HTTP.
	 * @param bool   $fresh     Skip the cache of external results.
	 * @return array array( 'summary' => counts per result, 'links' => every finding ).
	 */
	public static function check( string $content, int $thumbnail = 0, bool $external = false, bool $fresh = false ): array {
		self::$seen = array();
		$anchors    = self::anchors( $content );
		$links      = array();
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
		$links = array_values( $unique );
		if ( $external ) {
			$links = self::check_external( $links, $fresh );
		}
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
		$text  = sprintf( '%s at %s: %s', $link['result'], $where, '' === $link['reason'] ? $link['url'] : $link['reason'] . ' (' . $link['url'] . ')' );
		return empty( $link['redirect_to'] ) ? $text : $text . ' -> ' . $link['redirect_to'];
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
		foreach ( self::heading_anchors( $content ) as $id ) {
			$ids[ $id ] = true;
		}
		/**
		 * Filters the element IDs a #fragment link in the post may point to, for IDs the site adds when it renders
		 * the post and that the saved content does not have.
		 *
		 * @param string[] $ids     IDs found in the content and derived from its headings.
		 * @param string   $content The post content.
		 */
		$ids = (array) apply_filters( 'spoko_content_mcp_link_anchors', array_keys( $ids ), $content );
		return array_values( array_unique( array_map( 'strval', $ids ) ) );
	}

	/**
	 * IDs that table-of-contents plugins and REST filters commonly give headings without one when the post is
	 * rendered, so a link to them works on the page although the saved content has no such id: the heading's text as
	 * a slug, the same under its closest higher heading ("parent-title", used for repeated titles), and numbered
	 * ("title-2") for each repeat. Accepting a few IDs the page may not have keeps real links from being reported.
	 *
	 * @return string[]
	 */
	private static function heading_anchors( string $content ): array {
		preg_match_all( '#<h([1-6])\b[^>]*>(.*?)</h\1>#is', $content, $matches, PREG_SET_ORDER );
		$ids    = array();
		$parents = array(); // Level => slug of the latest heading at that level.
		$counts  = array();
		foreach ( $matches as $match ) {
			$level = (int) $match[1];
			$slugs = self::heading_slugs( strip_tags( html_entity_decode( $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
			if ( ! $slugs ) {
				continue;
			}
			$parents = array_filter( $parents, fn ( $l ) => $l < $level, ARRAY_FILTER_USE_KEY );
			$parent  = $parents ? end( $parents ) : '';
			foreach ( $slugs as $slug ) {
				$counts[ $slug ] = ( $counts[ $slug ] ?? 0 ) + 1;
				$ids[]           = $slug;
				if ( $counts[ $slug ] > 1 ) {
					$ids[] = $slug . '-' . $counts[ $slug ];
				}
				if ( '' !== $parent ) {
					$ids[] = $parent . '-' . $slug;
				}
			}
			$parents[ $level ] = $slugs[0];
		}
		return $ids;
	}

	/**
	 * Slugs of a heading's text: ASCII letters, digits and hyphens (accents removed), and WordPress's own slug.
	 *
	 * @return string[]
	 */
	private static function heading_slugs( string $text ): array {
		$plain = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
		$slugs = array( trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $plain ) ), '-' ) );
		if ( function_exists( 'sanitize_title' ) ) {
			$slugs[] = sanitize_title( $text );
		}
		return array_values( array_unique( array_filter( $slugs, 'strlen' ) ) );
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
			'path'        => $path,
			'block'       => $block,
			'attribute'   => $attribute,
			'url'         => $url,
			'result'      => $result[0],
			'reason'      => $result[1] ?? '',
			'status'      => null,
			'redirect_to' => null,
		);
	}

	/**
	 * Requests the addresses no database check could answer: other sites, and addresses of this site that are not a
	 * post or a file. A site turns this off with spoko_content_mcp_check_external (false).
	 *
	 * @param array[] $links Findings.
	 * @param bool    $fresh Skip the cache.
	 * @return array[]
	 */
	private static function check_external( array $links, bool $fresh ): array {
		$targets = array();
		foreach ( $links as $i => $link ) {
			if ( 'unchecked' === $link['result'] && in_array( $link['reason'], array( 'external', 'not_a_post' ), true ) ) {
				$targets[ $i ] = self::absolute( $link['url'] );
			}
		}
		if ( ! $targets ) {
			return $links;
		}
		$urls = array_unique( $targets );
		/**
		 * Whether links to other sites are requested over HTTP. When false they stay unchecked (disabled).
		 *
		 * @param bool $check Whether to check.
		 */
		$results = apply_filters( 'spoko_content_mcp_check_external', true )
			? self::http_results( $urls, $fresh )
			: array_fill_keys( $urls, array( 'unchecked', 'disabled', null, null ) );
		foreach ( $targets as $i => $url ) {
			list( $links[ $i ]['result'], $links[ $i ]['reason'], $links[ $i ]['status'], $links[ $i ]['redirect_to'] ) = $results[ $url ];
		}
		return $links;
	}

	/**
	 * The address as requested: protocol-relative and root-relative ones made absolute.
	 */
	private static function absolute( string $url ): string {
		$url = trim( $url );
		if ( 0 === strpos( $url, '//' ) ) {
			return 'https:' . $url;
		}
		return '' !== $url && '/' === $url[0] ? home_url( $url ) : $url;
	}

	/**
	 * Results for external addresses, from the cache or over HTTP: HEAD requests sent in parallel, at most PER_HOST
	 * at a time to one host, within $http_budget seconds; what does not fit is unchecked (budget). Addresses that
	 * wp_http_validate_url() refuses (private and local networks, other ports) are never requested, nor those the
	 * site blocks with WP_HTTP_BLOCK_EXTERNAL.
	 *
	 * @param string[] $urls  Absolute http(s) addresses.
	 * @param bool     $fresh Skip the cache.
	 * @return array<string, array> URL => array( result, reason, HTTP status or null, redirect_to or null ).
	 */
	private static function http_results( array $urls, bool $fresh ): array {
		$results = array();
		$queue   = array();
		$http    = new WP_Http();
		foreach ( $urls as $url ) {
			$cached = $fresh ? false : ( self::$http_memo[ $url ] ?? get_transient( self::cache_key( $url ) ) );
			if ( is_array( $cached ) ) {
				$results[ $url ] = $cached;
			} elseif ( ! wp_http_validate_url( $url ) ) {
				$results[ $url ] = array( 'unchecked', 'unsafe_address', null, null );
			} elseif ( $http->block_request( $url ) ) {
				$results[ $url ] = array( 'unchecked', 'blocked_by_site', null, null );
			} else {
				$queue[ $url ] = 'HEAD';
			}
		}


		$deadline = microtime( true ) + self::$http_budget;
		while ( $queue && microtime( true ) + self::HTTP_TIMEOUT <= $deadline ) {
			$round = array();
			$hosts = array();
			foreach ( $queue as $url => $method ) {
				$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				if ( ( $hosts[ $host ] ?? 0 ) < self::PER_HOST && count( $round ) < self::PER_ROUND ) {
					$hosts[ $host ] = ( $hosts[ $host ] ?? 0 ) + 1;
					$round[ $url ]  = $method;
				}
			}
			foreach ( self::send( $round ) as $url => $response ) {
				unset( $queue[ $url ] );
				$result = self::classify( $url, $response );
				if ( null === $result && 'HEAD' === $round[ $url ] ) {
					// 405 or 501 to HEAD: once more with GET, asking for one byte.
					$queue[ $url ] = 'GET';
					continue;
				}
				$result                  = $result ?? array( 'unchecked', 'head_refused', (int) $response->status_code, null );
				$results[ $url ]         = $result;
				self::$http_memo[ $url ] = $result;
				set_transient( self::cache_key( $url ), $result, 'unchecked' === $result[0] ? self::CACHE_TTL_UNSURE : self::CACHE_TTL );
			}
		}
		foreach ( array_keys( $queue ) as $url ) {
			$results[ $url ]         = array( 'unchecked', 'budget', null, null );
			self::$http_memo[ $url ] = $results[ $url ];
		}
		return $results;
	}

	/**
	 * Sends one round of requests in parallel.
	 *
	 * @param array<string, string> $round URL => method.
	 * @return array<string, object> URL => response (status_code, headers) or exception.
	 */
	private static function send( array $round ): array {
		$requests = array();
		$proxy    = new WP_HTTP_Proxy();
		foreach ( $round as $url => $method ) {
			$options = array(
				// As WP_Http: the CA bundle, unless the site turns verification off.
				'verify' => apply_filters( 'https_ssl_verify', true, $url ) ? ABSPATH . WPINC . '/certificates/ca-bundle.crt' : false,
			);
			if ( $proxy->is_enabled() && $proxy->send_through_proxy( $url ) ) {
				// The site's outbound proxy (WP_PROXY_HOST), as wp_remote_*() would use.
				$options['proxy'] = new \WpOrg\Requests\Proxy\Http( $proxy->use_authentication() ? array( $proxy->host() . ':' . $proxy->port(), $proxy->username(), $proxy->password() ) : $proxy->host() . ':' . $proxy->port() );
			}
			$requests[ $url ] = array(
				'url'     => $url,
				'type'    => $method,
				'headers' => 'GET' === $method ? array( 'Range' => 'bytes=0-0' ) : array(),
				'options' => $options,
			);
		}
		$responses = \WpOrg\Requests\Requests::request_multiple(
			$requests,
			array(
				'timeout'          => self::HTTP_TIMEOUT,
				'connect_timeout'  => self::HTTP_TIMEOUT,
				'follow_redirects' => false,
				'useragent'        => 'Spoko Content Editor for MCP/' . Spoko_Content_MCP::VERSION . ' (link check; ' . home_url() . ')',
			)
		);
		return (array) $responses;
	}

	/**
	 * What a response means for the link; null for a 405 or 501 to HEAD (try GET).
	 *
	 * @param string $url      The address.
	 * @param object $response A response, or the exception of a failed request.
	 * @return array|null array( result, reason, status, redirect_to ).
	 */
	private static function classify( string $url, $response ) {
		if ( ! is_object( $response ) || ! isset( $response->status_code ) ) {
			$reason = is_object( $response ) && method_exists( $response, 'getMessage' ) && false !== stripos( $response->getMessage(), 'timed out' ) ? 'timeout' : 'no_response';
			return array( 'unchecked', $reason, null, null );
		}
		$status = (int) $response->status_code;
		if ( 405 === $status || 501 === $status ) {
			return null;
		}
		if ( 301 === $status || 308 === $status ) {
			$location = isset( $response->headers['location'] ) ? (string) $response->headers['location'] : '';
			$target   = '' === $location ? '' : WP_Http::make_absolute_url( $location, $url );
			if ( '' !== $target && $target !== $url ) {
				return array( 'redirect', 'moved', $status, $target );
			}
			return array( 'ok', '', $status, null );
		}
		if ( $status >= 200 && $status < 400 ) {
			// 2xx, and temporary redirects (logins, language detection) that are often deliberate.
			return array( 'ok', '', $status, null );
		}
		if ( 404 === $status || 410 === $status ) {
			return array( 'broken', 'not_found', $status, null );
		}
		if ( in_array( $status, array( 401, 403, 429 ), true ) ) {
			// Many sites refuse bots: not called broken.
			return array( 'unchecked', 'blocked_by_server', $status, null );
		}
		return array( 'unchecked', $status >= 500 ? 'server_error' : 'http_' . $status, $status, null );
	}

	private static function cache_key( string $url ): string {
		return 'spoko_content_mcp_link_' . md5( $url );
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
		$url = self::absolute( $url );
		if ( ! preg_match( '#^https?://#i', $url ) ) {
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
