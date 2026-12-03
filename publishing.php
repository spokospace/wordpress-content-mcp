<?php
/**
 * Publishing: the publish modes, request-publish (an agent asks, a person approves on the review page),
 * publish-post (direct publishing, only in "direct" mode), the scheduling input both take, and the publish request
 * record that the review page (review.php) and find-posts read.
 *
 * Design: .ai/specs/2026-12-01-create-draft-from-markdown.md, "Review, approval and publishing".
 *
 * @package spoko-content-mcp
 */

defined( 'ABSPATH' ) || exit;

final class Spoko_Content_MCP_Publishing {

	/**
	 * off: no publishing tool. approval (default): request-publish, a person approves. direct: also publish-post.
	 */
	const MODES = array( 'off', 'approval', 'direct' );

	/**
	 * Post meta: the latest publish request of a post (one per post; a new request replaces it). An array: id,
	 * state (requested, approved, sent_back), user, requested (Unix time), action (publish, unschedule), date_gmt
	 * (null = when approved), note, links, and once decided: decided, decided_by, comment, status.
	 */
	const REQUEST_META = '_spoko_content_mcp_publish_request';

	/**
	 * The review page's slug: wp-admin/admin.php?page=spoko-content-review&post=<ID> (a public contract).
	 */
	const REVIEW_PAGE = 'spoko-content-review';

	/**
	 * Days ahead in which queue: true looks for a free slot.
	 */
	const QUEUE_DAYS = 60;

	/**
	 * The publish mode: the constant SPOKO_CONTENT_MCP_PUBLISH, else the settings screen, else "approval"; then the
	 * filter spoko_content_mcp_publish_mode ($mode, $post), which runs with $post = null when the tools are
	 * registered and again with the post when a tool runs. An unknown value counts as "approval".
	 *
	 * @param WP_Post|null $post The post a tool works on, or null at registration.
	 */
	public static function mode( $post = null ): string {
		$mode = strtolower( trim( (string) apply_filters( 'spoko_content_mcp_publish_mode', Spoko_Content_MCP::setting( 'publish_mode' ), $post ) ) );
		return in_array( $mode, self::MODES, true ) ? $mode : 'approval';
	}

	/**
	 * The publishing abilities for the current mode.
	 *
	 * @return array<string, array>
	 */
	public static function abilities(): array {
		$mode = self::mode();
		if ( 'off' === $mode ) {
			return array();
		}

		$properties = array(
			'post_id'       => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'expected_hash' => array(
				'type'        => 'string',
				'description' => 'content_hash from the latest read of this post.',
			),
			'date'          => array(
				'type'        => 'string',
				'description' => 'When to publish, ISO 8601: "2026-12-03 09:00" in the site time zone, or with an offset ("2026-12-03T09:00:00+01:00"). A future date schedules; leave it out to publish now. A past date is refused.',
				'maxLength'   => 40,
			),
			'queue'         => array(
				'type'        => 'boolean',
				'description' => 'Instead of a date: the first free slot of the site publishing plan (no_slots when the site has none).',
			),
			'action'        => array(
				'type'        => 'string',
				'enum'        => array( 'publish', 'unschedule' ),
				'description' => 'publish (default): publish or schedule. unschedule: take a scheduled post back to draft.',
			),
			'dry_run'       => array(
				'type'        => 'boolean',
				'description' => 'Check everything and return the result without changing the post.',
			),
		);

		$abilities = array(
			'spoko-content/request-publish' => array(
				'label'               => 'Request publishing',
				'description'         => 'Ask a person to publish or schedule a prepared post. Takes a draft, pending or scheduled post; a draft becomes Pending Review. Checks the post (title, block structure, links and images) and returns review_url. Then ASK the person in the conversation, e.g. "Ready to publish \'Title\' on 3 Dec at 09:00. Review and approve here: <review_url>", and give them the link. Never open review_url yourself: only a person logged in to WordPress can approve, and the approval publishes under their account. Without date or queue the post goes live when approved. Read the outcome later with find-posts (field review).' . ( Spoko_Content_MCP_Held::enabled() ? ' On a published post with an edit held for approval, it only attaches note for the person who reviews that edit.' : '' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => $properties + array(
						'note' => array(
							'type'        => 'string',
							'description' => 'Plain text for the reviewer: what the post is, what changed, the source file.',
							'maxLength'   => 1000,
						),
					),
					'required'             => array( 'post_id', 'expected_hash' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'request_publish' ),
				'permission_callback' => array( 'Spoko_Content_MCP', 'can_edit_input_post' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			),
		);

		if ( 'direct' === $mode ) {
			$abilities['spoko-content/publish-post'] = array(
				'label'               => 'Publish post',
				'description'         => 'Publish or schedule a draft, pending or scheduled post now, without a person\'s approval (this site turned direct publishing on). Also reschedules a scheduled post (a new date) or takes it back to draft (action "unschedule"). Content is not changed. Checks the title, block structure, links and images first. Run with dry_run first.',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => $properties,
					'required'             => array( 'post_id', 'expected_hash' ),
					'additionalProperties' => false,
				),
				'execute_callback'    => array( __CLASS__, 'publish_post' ),
				'permission_callback' => array( __CLASS__, 'can_publish_input_post' ),
				// destructiveHint: clients that confirm destructive tools ask before putting content live.
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => false,
					),
				),
			);
		}
		return $abilities;
	}

	/**
	 * publish-post's permission: edit_post and publish_post (the post type's publish_posts) on the post, for the
	 * agent's own user.
	 *
	 * @param array $input Ability input.
	 */
	public static function can_publish_input_post( $input = array() ): bool {
		return self::can_approve( isset( $input['post_id'] ) ? (int) $input['post_id'] : 0 );
	}

	/**
	 * Whether the current user may approve a request for this post: edit_post and publish_post.
	 */
	public static function can_approve( int $post_id ): bool {
		return $post_id > 0 && current_user_can( 'edit_post', $post_id ) && current_user_can( 'publish_post', $post_id );
	}

	/* ---------------------------------------------------------------------
	 * request-publish
	 * ------------------------------------------------------------------- */

	/**
	 * request-publish: checks the post, makes a draft Pending Review (a scheduled post keeps its schedule until the
	 * person decides), stores the request and returns the review link. Never needs publish_posts and never sets any
	 * status but pending.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function request_publish( $input = array() ) {
		// Other sites are requested before the write lock is taken, so a slow one does not hold the post.
		Spoko_Content_MCP_Links::prefetch( get_post( (int) $input['post_id'] ) );
		return Spoko_Content_MCP::locked_write(
			$input,
			static function ( $post ) use ( $input ) {
				if ( 'off' === self::mode( $post ) ) {
					return new WP_Error( 'publishing_off', 'Publishing requests are turned off for this post. A person publishes it in WordPress.' );
				}
				// A published post's held edit is already waiting for review (held.php): the request only adds a note.
				if ( Spoko_Content_MCP_Held::takes_note( $post ) ) {
					return Spoko_Content_MCP_Held::add_note( $post, $input );
				}
				$prepared = self::prepare( $post, $input );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;
				}
				list( $action, $date ) = $prepared;
				if ( null === $date && 'future' === $post->post_status && 'publish' === $action && ! isset( $input['date'] ) ) {
					// A scheduled post asked to go live without a new date: keep its schedule, the person may change it.
					$date = $post->post_date_gmt;
				}

				$links   = Spoko_Content_MCP_Links::problems( Spoko_Content_MCP_Links::check_post( $post, true ) );
				$request = array(
					'id'        => wp_generate_uuid4(),
					'state'     => 'requested',
					'user'      => get_current_user_id(),
					'requested' => time(),
					'action'    => $action,
					'date_gmt'  => $date,
					'note'      => self::clean_text( $input['note'] ?? '' ),
					'links'     => $links,
				);
				$status  = 'draft' === $post->post_status ? 'pending' : $post->post_status;
				$result  = array(
					'post_id'      => $post->ID,
					'status'       => $status,
					'action'       => $action,
					'date_gmt'     => $date,
					'links'        => $links,
					'content_hash' => Spoko_Content_MCP::hash( $post->post_content ),
				);
				if ( ! empty( $input['dry_run'] ) ) {
					return array(
						'dry_run' => true,
						'saved'   => false,
					) + $result;
				}

				$lost = Spoko_Content_MCP::check_lock();
				if ( $lost ) {
					return $lost;
				}
				if ( 'draft' === $post->post_status ) {
					$updated = wp_update_post(
						array(
							'ID'          => $post->ID,
							'post_status' => 'pending',
						),
						true
					);
					if ( is_wp_error( $updated ) ) {
						return $updated;
					}
				}
				update_post_meta( $post->ID, self::REQUEST_META, wp_slash( $request ) );

				$saved = get_post( $post->ID );
				return array(
					'saved'        => true,
					'status'       => $saved->post_status,
					'request_id'   => $request['id'],
					'review_url'   => self::review_url( $post->ID ),
					'preview_link' => get_preview_post_link( $saved ),
					'edit_link'    => get_edit_post_link( $post->ID, 'raw' ),
					'expires_gmt'  => gmdate( 'Y-m-d H:i:s', $request['requested'] + self::ttl() ),
					'content_hash' => Spoko_Content_MCP::hash( $saved->post_content ),
				) + $result;
			}
		);
	}

	/* ---------------------------------------------------------------------
	 * publish-post
	 * ------------------------------------------------------------------- */

	/**
	 * publish-post ("direct" mode only): publishes, schedules, reschedules or unschedules under the agent user's own
	 * publish_post, under the hash check and the write lock. The content is not touched.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function publish_post( $input = array() ) {
		Spoko_Content_MCP_Links::prefetch( get_post( (int) $input['post_id'] ) );
		return Spoko_Content_MCP::locked_write(
			$input,
			static function ( $post ) use ( $input ) {
				if ( 'direct' !== self::mode( $post ) ) {
					return new WP_Error( 'publishing_off', 'Direct publishing is not turned on for this post. Use request-publish and ask a person to approve it.' );
				}
				$prepared = self::prepare( $post, $input );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;
				}
				list( $action, $date ) = $prepared;

				$links = 'publish' === $action ? Spoko_Content_MCP_Links::problems( Spoko_Content_MCP_Links::check_post( $post, true ) ) : array();
				$dead  = Spoko_Content_MCP_Links::broken( $links );
				/**
				 * Whether broken links and images stop publish-post. Off by default: a server that is down for a
				 * minute should not stop a scheduled pipeline.
				 *
				 * @param bool    $block Whether to refuse.
				 * @param WP_Post $post  The post.
				 */
				if ( $dead && apply_filters( 'spoko_content_mcp_block_on_broken_links', false, $post ) ) {
					return new WP_Error(
						'broken_links',
						'The post has broken links or images: ' . implode( ' | ', array_map( array( 'Spoko_Content_MCP_Links', 'describe' ), $dead ) ),
						array( 'links' => $dead )
					);
				}

				$plan = self::plan( $action, $date );
				if ( ! empty( $input['dry_run'] ) ) {
					return array(
						'dry_run'         => true,
						'saved'           => false,
						'post_id'         => $post->ID,
						'status'          => $plan['status'],
						'previous_status' => $post->post_status,
						'date_gmt'        => $plan['date_gmt'],
						'links'           => $links,
						'content_hash'    => Spoko_Content_MCP::hash( $post->post_content ),
					);
				}
				$lost = Spoko_Content_MCP::check_lock();
				if ( $lost ) {
					return $lost;
				}
				$done = self::apply( $post, $plan );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				// An open request is settled: the post was published (or unscheduled) without it.
				delete_post_meta( $post->ID, self::REQUEST_META );
				return array(
					'saved' => true,
					'links' => $links,
				) + $done;
			}
		);
	}

	/* ---------------------------------------------------------------------
	 * The review page's decisions (review.php renders the page)
	 * ------------------------------------------------------------------- */

	/**
	 * Carries out what the person chose on the review page, as the current user, under the post's write lock.
	 *
	 * @param int    $post_id  Post.
	 * @param string $decision approve, send_back or recheck.
	 * @param array  $form     request_id, fingerprint, date (site time, "Y-m-d H:i" or "Y-m-dTH:i", empty = now),
	 *                         comment.
	 * @return string|WP_Error The outcome: published, scheduled, unscheduled, sent_back, rechecked.
	 */
	public static function decide( int $post_id, string $decision, array $form ) {
		if ( ! self::can_approve( $post_id ) ) {
			return new WP_Error( 'cannot_publish', 'You are not allowed to publish this post.' );
		}
		if ( 'recheck' === $decision ) {
			// Other sites again, before the lock (see Spoko_Content_MCP_Links::prefetch()).
			Spoko_Content_MCP_Links::prefetch( get_post( $post_id ), true );
		}
		return Spoko_Content_MCP::with_lock(
			(string) $post_id,
			static function () use ( $post_id, $decision, $form ) {
				wp_cache_delete( $post_id, 'posts' );
				$post    = get_post( $post_id );
				$request = $post ? self::get_request( $post_id ) : null;
				if ( ! $request || 'requested' !== $request['state'] || (string) ( $form['request_id'] ?? '' ) !== $request['id'] ) {
					return new WP_Error( 'no_request', 'This request was already decided or replaced by a newer one.' );
				}
				if ( 'recheck' === $decision ) {
					$request['links'] = Spoko_Content_MCP_Links::problems( Spoko_Content_MCP_Links::check_post( $post, true ) );
					update_post_meta( $post_id, self::REQUEST_META, wp_slash( $request ) );
					return 'rechecked';
				}
				if ( self::expired( $request ) ) {
					return new WP_Error( 'expired', 'This request has expired. Ask the agent to request publishing again.' );
				}
				// The person approves what the page showed them, nothing that changed since.
				if ( ! hash_equals( self::fingerprint( $post, $request ), (string) ( $form['fingerprint'] ?? '' ) ) ) {
					return new WP_Error( 'changed', 'The post changed after this page was loaded. Review it again.' );
				}

				$lost = Spoko_Content_MCP::check_lock();
				if ( $lost ) {
					return $lost;
				}
				$request['decided']    = time();
				$request['decided_by'] = get_current_user_id();

				if ( 'send_back' === $decision ) {
					if ( 'pending' === $post->post_status ) {
						$updated = wp_update_post(
							array(
								'ID'          => $post_id,
								'post_status' => 'draft',
							),
							true
						);
						if ( is_wp_error( $updated ) ) {
							return $updated;
						}
					}
					$request['state']   = 'sent_back';
					$request['comment'] = self::clean_text( $form['comment'] ?? '' );
					update_post_meta( $post_id, self::REQUEST_META, wp_slash( $request ) );
					return 'sent_back';
				}
				if ( 'approve' !== $decision ) {
					return new WP_Error( 'bad_decision', 'Unknown decision.' );
				}

				$bad = self::check_publishable( $post, $request['action'] );
				if ( $bad ) {
					return $bad;
				}
				$date = null;
				if ( 'publish' === $request['action'] ) {
					$date = self::parse_date( (string) ( $form['date'] ?? '' ) );
					if ( is_wp_error( $date ) ) {
						return $date;
					}
				}
				$done = self::apply( $post, self::plan( $request['action'], $date ) );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				$request['state']    = 'approved';
				$request['status']   = $done['status'];
				$request['date_gmt'] = $done['date_gmt'];
				update_post_meta( $post_id, self::REQUEST_META, wp_slash( $request ) );
				$outcomes = array(
					'publish' => 'published',
					'future'  => 'scheduled',
				);
				return $outcomes[ $done['status'] ] ?? 'unscheduled';
			}
		);
	}

	/**
	 * A fingerprint of what the review page shows: title, slug, excerpt, content, terms, featured image, status and
	 * the request. The approval carries it; any change in between refuses the approval.
	 *
	 * @param WP_Post $post    The post.
	 * @param array   $request Its request.
	 */
	public static function fingerprint( $post, array $request ): string {
		$terms = wp_get_object_terms( $post->ID, array( 'category', 'post_tag' ), array( 'fields' => 'ids' ) );
		$terms = is_array( $terms ) ? array_map( 'intval', $terms ) : array();
		sort( $terms );
		return md5(
			(string) wp_json_encode(
				array(
					$post->post_title,
					$post->post_name,
					$post->post_excerpt,
					Spoko_Content_MCP::hash( $post->post_content ),
					$terms,
					(int) get_post_thumbnail_id( $post ),
					$post->post_status,
					$request['id'],
				)
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * The request record
	 * ------------------------------------------------------------------- */

	/**
	 * The post's latest publish request, or null.
	 */
	public static function get_request( int $post_id ) {
		$request = get_post_meta( $post_id, self::REQUEST_META, true );
		return is_array( $request ) && isset( $request['id'], $request['state'] ) ? $request + array(
			'action'   => 'publish',
			'date_gmt' => null,
			'note'     => '',
			'links'    => array(),
		) : null;
	}

	/**
	 * Seconds a request stays open: 7 days, or the filter spoko_content_mcp_review_ttl.
	 */
	public static function ttl(): int {
		return max( 60, (int) apply_filters( 'spoko_content_mcp_review_ttl', 7 * 86400 ) );
	}

	/**
	 * Whether an open request is past its time.
	 */
	public static function expired( array $request ): bool {
		return 'requested' === $request['state'] && (int) $request['requested'] + self::ttl() < time();
	}

	/**
	 * Whether a request (from get_request(), or null) still waits for a decision.
	 *
	 * @param array|null $request The request.
	 */
	public static function is_open( $request ): bool {
		return $request && 'requested' === $request['state'] && ! self::expired( $request );
	}

	/**
	 * Plain text from the agent or the reviewer (note, comment), at most 1,000 characters.
	 *
	 * @param mixed $text The text.
	 */
	public static function clean_text( $text ): string {
		return mb_substr( trim( sanitize_textarea_field( (string) $text ) ), 0, 1000 );
	}

	/**
	 * A Unix time as "Y-m-d H:i:s" UTC for a tool's output, or null for none (0).
	 *
	 * @param int|string $unix Unix time.
	 * @return string|null
	 */
	public static function gmt( $unix ) {
		return $unix ? gmdate( 'Y-m-d H:i:s', (int) $unix ) : null;
	}

	public static function review_url( int $post_id ): string {
		return admin_url( 'admin.php?page=' . self::REVIEW_PAGE . '&post=' . $post_id );
	}

	/**
	 * find-posts' review field: the state of the post's latest request (requested, approved, sent_back, expired),
	 * or null when it has none.
	 *
	 * @param int $post_id Post.
	 * @return array|null
	 */
	public static function review_field( int $post_id ) {
		$request = self::get_request( $post_id );
		if ( ! $request ) {
			return null;
		}
		return array(
			'state'      => self::expired( $request ) ? 'expired' : $request['state'],
			'request_id' => $request['id'],
			'action'     => $request['action'],
			'requested'  => self::gmt( $request['requested'] ?? 0 ),
			'date_gmt'   => $request['date_gmt'],
			'decided'    => self::gmt( $request['decided'] ?? 0 ),
			'comment'    => $request['comment'] ?? null,
			'review_url' => self::review_url( $post_id ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Checks and scheduling
	 * ------------------------------------------------------------------- */

	/**
	 * What may be published: a draft, pending or scheduled post with a title and an intact block structure; only a
	 * scheduled one can be unscheduled. Posts already live are #9's (held edits), not this tool's.
	 *
	 * @param WP_Post $post   The post.
	 * @param string  $action publish or unschedule.
	 * @return WP_Error|null
	 */
	public static function check_publishable( $post, string $action ) {
		$allowed = 'unschedule' === $action ? array( 'future' ) : array( 'draft', 'pending', 'future' );
		if ( ! in_array( $post->post_status, $allowed, true ) ) {
			$message = 'unschedule' === $action
				? sprintf( 'Only a scheduled post can be unscheduled; this one is "%s".', $post->post_status )
				: sprintf( 'Only a draft, pending or scheduled post can be published this way; this one is "%s".', $post->post_status );
			return new WP_Error( 'not_a_draft', $message, array( 'status' => $post->post_status ) );
		}
		if ( 'publish' === $action && '' === trim( (string) $post->post_title ) ) {
			return new WP_Error( 'no_title', 'The post has no title.' );
		}
		$problems = Spoko_Content_MCP::find_problems( (string) $post->post_content );
		if ( $problems ) {
			return new WP_Error( 'invalid_result', 'The post has broken block structure: ' . implode( ' | ', $problems ) );
		}
		return null;
	}

	/**
	 * What request-publish and publish-post check first: the action, the post, and the date asked for.
	 *
	 * @param WP_Post $post  The post.
	 * @param array   $input Ability input.
	 * @return array|WP_Error array( action, UTC date or null ).
	 */
	private static function prepare( $post, array $input ) {
		$action = isset( $input['action'] ) ? (string) $input['action'] : 'publish';
		$bad    = self::check_publishable( $post, $action );
		if ( $bad ) {
			return $bad;
		}
		$date = self::requested_date( $input, $post, $action );
		return is_wp_error( $date ) ? $date : array( $action, $date );
	}

	/**
	 * The date a tool call asks for, in UTC: from date, from queue, or null for "now".
	 *
	 * @param array   $input  Ability input.
	 * @param WP_Post $post   The post (queue looks at its type).
	 * @param string  $action publish or unschedule.
	 * @return string|null|WP_Error
	 */
	private static function requested_date( array $input, $post, string $action ) {
		$date  = isset( $input['date'] ) ? trim( (string) $input['date'] ) : '';
		$queue = ! empty( $input['queue'] );
		if ( 'unschedule' === $action && ( '' !== $date || $queue ) ) {
			return new WP_Error( 'bad_date', 'unschedule takes no date or queue.' );
		}
		if ( '' !== $date && $queue ) {
			return new WP_Error( 'bad_date', 'Send either date or queue, not both.' );
		}
		return $queue ? self::queue_slot( $post ) : self::parse_date( $date );
	}

	/**
	 * Parses a date: ISO 8601, with an offset taken as given, without one in the site's time zone. Empty means now.
	 * A date in the past (more than a minute) is refused: no backdating.
	 *
	 * @param string $date The date.
	 * @return string|null|WP_Error UTC "Y-m-d H:i:s", or null for now.
	 */
	public static function parse_date( string $date ) {
		$date = trim( $date );
		if ( '' === $date ) {
			return null;
		}
		$bad = new WP_Error( 'bad_date', sprintf( 'Cannot read the date "%s". Send ISO 8601, e.g. "2026-12-03 09:00" (site time) or "2026-12-03T09:00:00+01:00".', $date ) );
		if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?(Z|[+-]\d{2}:?\d{2})?)?$/i', $date, $m ) ) {
			return $bad;
		}
		$offset = $m[5] ?? '';
		try {
			$parsed = new DateTimeImmutable( $date, '' === $offset ? wp_timezone() : null );
		} catch ( Exception $e ) {
			return $bad;
		}
		// PHP rolls 2026-02-31 over to March: refuse it instead. Also hours over 23 or minutes over 59.
		if ( $parsed->format( 'Y-m-d' ) !== $m[1] || ( isset( $m[2] ) && '' !== $m[2] && $parsed->format( 'H:i' ) !== $m[2] . ':' . $m[3] ) ) {
			return $bad;
		}
		$time = $parsed->getTimestamp();
		if ( $time < time() - 60 ) {
			return new WP_Error( 'bad_date', sprintf( 'The date %s is in the past. Leave the date out to publish now.', $date ) );
		}
		return gmdate( 'Y-m-d H:i:s', $time );
	}

	/**
	 * queue: true: the first free slot of the site's publishing plan, the filter spoko_content_mcp_schedule_slots
	 * ($slots, $post_type). Each slot is "HH:MM" (every day) or days and a time: "mon 09:00", "mon-fri 09:00",
	 * "tue,thu 14:30", in the site's time zone. A slot is taken when a scheduled post of the same type falls between
	 * it and the next slot.
	 *
	 * @param WP_Post $post The post being scheduled.
	 * @return string|WP_Error UTC "Y-m-d H:i:s", or no_slots.
	 */
	public static function queue_slot( $post ) {
		$plan = array();
		foreach ( (array) apply_filters( 'spoko_content_mcp_schedule_slots', array(), $post->post_type ) as $slot ) {
			$parsed = is_string( $slot ) ? self::parse_slot( $slot ) : null;
			if ( $parsed ) {
				$plan[] = $parsed;
			}
		}
		if ( ! $plan ) {
			return new WP_Error( 'no_slots', 'This site has no publishing plan (filter spoko_content_mcp_schedule_slots). Send a date instead.' );
		}

		$zone  = wp_timezone();
		$now   = time();
		$today = new DateTimeImmutable( 'today', $zone );
		$times = array();
		for ( $day = 0; $day < self::QUEUE_DAYS; $day++ ) {
			$date = $today->modify( "+$day day" );
			foreach ( $plan as $slot ) {
				if ( in_array( (int) $date->format( 'N' ), $slot[0], true ) ) {
					$time = $date->setTime( $slot[1], $slot[2] )->getTimestamp();
					if ( $time >= $now + 60 ) {
						$times[ $time ] = $time;
					}
				}
			}
		}
		sort( $times );

		$taken = array();
		foreach ( get_posts(
			array(
				'post_type'              => $post->post_type,
				'post_status'            => 'future',
				'posts_per_page'         => 500,
				'post__not_in'           => array( $post->ID ),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'lang'                   => '', // Polylang: every language.
			)
		) as $scheduled ) {
			$taken[] = strtotime( $scheduled->post_date_gmt . ' UTC' );
		}
		foreach ( $times as $i => $start ) {
			$end = $times[ $i + 1 ] ?? PHP_INT_MAX;
			$hit = array_filter(
				$taken,
				static function ( $time ) use ( $start, $end ) {
					return $time >= $start && $time < $end;
				}
			);
			if ( ! $hit ) {
				return gmdate( 'Y-m-d H:i:s', $start );
			}
		}
		return new WP_Error( 'no_slots', sprintf( 'No free slot in the next %d days. Send a date instead.', self::QUEUE_DAYS ) );
	}

	/**
	 * One slot of the publishing plan: array( ISO day numbers, hour, minute ), or null when it cannot be read.
	 */
	private static function parse_slot( string $slot ) {
		if ( ! preg_match( '/^\s*(?:([a-z,\-]+)\s+)?(\d{1,2}):(\d{2})\s*$/i', $slot, $m ) || (int) $m[2] > 23 || (int) $m[3] > 59 ) {
			return null;
		}
		$names = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
		$days  = '' === $m[1] ? range( 1, 7 ) : array();
		foreach ( '' === $m[1] ? array() : explode( ',', strtolower( $m[1] ) ) as $part ) {
			$range = explode( '-', $part );
			$from  = array_search( $range[0], $names, true );
			$to    = array_search( $range[1] ?? $range[0], $names, true );
			if ( false === $from || false === $to || count( $range ) > 2 ) {
				return null;
			}
			for ( $d = $from; ; $d = ( $d + 1 ) % 7 ) {
				$days[] = $d + 1;
				if ( $d === $to ) {
					break;
				}
			}
		}
		return array( array_values( array_unique( $days ) ), (int) $m[2], (int) $m[3] );
	}

	/**
	 * What a decision does to the post: the status and the UTC date it gets.
	 *
	 * @param string      $action   publish or unschedule.
	 * @param string|null $date_gmt The date asked for, null for now.
	 * @return array array( 'status', 'date_gmt' ).
	 */
	private static function plan( string $action, $date_gmt ): array {
		if ( 'unschedule' === $action ) {
			return array(
				'status'   => 'draft',
				'date_gmt' => null,
			);
		}
		$now  = time();
		$time = null === $date_gmt ? $now : strtotime( $date_gmt . ' UTC' );
		// Less than a minute ahead is now.
		return $time < $now + 60
			? array(
				'status'   => 'publish',
				'date_gmt' => gmdate( 'Y-m-d H:i:s', $now ),
			)
			: array(
				'status'   => 'future',
				'date_gmt' => gmdate( 'Y-m-d H:i:s', $time ),
			);
	}

	/**
	 * Gives the post its new status and date as the current user. The content is not touched, so WordPress saves no
	 * revision; transition_post_status fires as for any publish (rebuild hooks of headless sites run).
	 *
	 * @param WP_Post $post The post.
	 * @param array   $plan What plan() returned.
	 * @return array|WP_Error post_id, status, previous_status, date_gmt, permalink, content_hash.
	 */
	private static function apply( $post, array $plan ) {
		$postarr = array(
			'ID'          => $post->ID,
			'post_status' => $plan['status'],
		);
		if ( null === $plan['date_gmt'] ) {
			// Back to a draft whose date floats again, so publishing it later uses that day's date.
			$postarr['post_date_gmt'] = '0000-00-00 00:00:00';
		} else {
			$postarr['post_date']     = get_date_from_gmt( $plan['date_gmt'] );
			$postarr['post_date_gmt'] = $plan['date_gmt'];
			$postarr['edit_date']     = true;
		}
		$updated = wp_update_post( $postarr, true );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		$saved = get_post( $post->ID );
		return array(
			'post_id'         => $post->ID,
			'status'          => $saved->post_status,
			'previous_status' => $post->post_status,
			'date_gmt'        => Spoko_Content_MCP::date_gmt( $saved ),
			'permalink'       => get_permalink( $saved ),
			'content_hash'    => Spoko_Content_MCP::hash( $saved->post_content ),
		);
	}
}
