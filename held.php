<?php
/**
 * Held edits: with "hold edits to live posts" on, a write tool called on a published, private or scheduled post
 * stores the change next to the post (one record in protected post meta) instead of saving it. The agent keeps
 * working on the held version (reads return it and its content_hash); a person applies, sends back or discards it on
 * the review page (review.php, &kind=edit), and only applying saves the post, with a revision, under that person's
 * rights.
 *
 * Design: .ai/specs/2026-12-02-hold-published-edits.md.
 *
 * @package spoko-content-mcp
 */

defined( 'ABSPATH' ) || exit;

final class Spoko_Content_MCP_Held {

	/**
	 * Post meta: the held edit of a post (one per post). An array: id (new on every change), content, base_hash and
	 * base_thumb (the live post when the hold started), author, updated_by, created, updated (Unix times), note,
	 * review { state: open|sent_back, comment }, and, when the edit changes them, fields and base_fields (flat lists,
	 * fields.php). Protected (underscore), not registered for REST, not revisioned.
	 */
	const META = '_spoko_content_mcp_held_edit';

	/**
	 * Post meta: the held featured image (an attachment ID, 0 removes it), only when the edit changes it. A meta of
	 * its own, so find-media-usage finds it with the same indexed lookup as _thumbnail_id.
	 */
	const THUMB_META = '_spoko_content_mcp_held_thumb';

	/**
	 * Post meta on the revision that applying a held edit made: agent, updated_by, record (id), approver.
	 */
	const APPLIED_META = '_spoko_content_mcp_applied';

	/**
	 * Statuses whose posts are live (or go live by themselves): writes to them are held.
	 */
	const LIVE_STATUSES = array( 'publish', 'private', 'future' );

	/**
	 * Query argument of the preview link: the record ID.
	 */
	const QUERY_ARG = 'spoko_held';

	/**
	 * Default size limit of a record, serialized, in bytes. All of a post's meta is one object cache entry, and
	 * memcached refuses entries over 1 MB by default.
	 */
	const MAX_BYTES = 524288;

	/**
	 * Post ID whose held version the current front-end request previews, or 0.
	 *
	 * @var int
	 */
	private static $previewing = 0;

	/**
	 * Records read in this request, by post ID (null: none). A record can be 512 KB; every write reads it several
	 * times. Writes forget() the post when they take its lock, so a decision never works on a stale copy.
	 *
	 * @var array
	 */
	private static $records = array();

	public static function init(): void {
		add_filter( 'the_posts', array( __CLASS__, 'preview_posts' ), 10, 2 );
		// Other plugins that copy post meta to a new post (translations, duplicates) must not copy a held edit.
		add_filter( 'pll_copy_post_metas', array( __CLASS__, 'without_meta' ) );
		add_filter( 'duplicate_post_excludelist_filter', array( __CLASS__, 'with_meta' ) );
	}

	/* ---------------------------------------------------------------------
	 * The switch and the record
	 * ------------------------------------------------------------------- */

	/**
	 * Whether edits to live posts are held: the constant SPOKO_CONTENT_MCP_HOLD_LIVE_EDITS, else the settings
	 * screen, else off; then the filter spoko_content_mcp_hold_live_edits ($hold, $post), which runs with $post = null
	 * when the tools are registered and with the post when a tool runs.
	 *
	 * @param WP_Post|null $post The post, or null at registration.
	 */
	public static function enabled( $post = null ): bool {
		return (bool) apply_filters( 'spoko_content_mcp_hold_live_edits', Spoko_Content_MCP::setting( 'hold_live_edits' ), $post );
	}

	/**
	 * The post's held edit, or null.
	 *
	 * @return array|null
	 */
	public static function get( int $post_id ) {
		if ( array_key_exists( $post_id, self::$records ) ) {
			return self::$records[ $post_id ];
		}
		$record = get_post_meta( $post_id, self::META, true );
		if ( ! is_array( $record ) || ! isset( $record['id'], $record['content'] ) ) {
			self::$records[ $post_id ] = null;
			return null;
		}
		$record           = array_merge( self::blank( $record['author'] ?? 0, (int) ( $record['created'] ?? 0 ) ), $record );
		$record['review'] = (array) $record['review'] + array(
			'state'   => 'open',
			'comment' => '',
		);
		$thumb = get_post_meta( $post_id, self::THUMB_META, true );
		if ( '' !== $thumb && false !== $thumb ) {
			$record['thumbnail'] = (int) $thumb;
		}
		self::$records[ $post_id ] = $record;
		return $record;
	}

	/**
	 * Drops what this request read of the post's held edit, so the next get() reads the database.
	 */
	public static function forget( int $post_id ): void {
		unset( self::$records[ $post_id ] );
	}

	/**
	 * The shape of a record, with its defaults.
	 *
	 * @param int $author  User who started the edit.
	 * @param int $created Unix time.
	 */
	private static function blank( $author, int $created ): array {
		return array(
			'id'         => '',
			'content'    => '',
			'base_hash'  => '',
			'base_thumb' => 0,
			'author'     => (int) $author,
			'updated_by' => (int) $author,
			'created'    => $created,
			'updated'    => $created,
			'note'       => '',
			'review'     => array(
				'state'   => 'open',
				'comment' => '',
			),
			// Title, excerpt and SEO fields the edit changes, and what was published when each was first proposed.
			'fields'      => array(),
			'base_fields' => array(),
		);
	}

	/**
	 * Saves a record (and its featured image, when the edit changes it).
	 *
	 * @param int   $post_id Post.
	 * @param array $record  The record, as get() returns it.
	 */
	private static function put( int $post_id, array $record ): void {
		$stored = $record;
		unset( $stored['thumbnail'] );
		update_post_meta( $post_id, self::META, wp_slash( $stored ) );
		if ( array_key_exists( 'thumbnail', $record ) ) {
			update_post_meta( $post_id, self::THUMB_META, (int) $record['thumbnail'] );
		}
		self::$records[ $post_id ] = $record;
	}

	/**
	 * Deletes the post's held edit.
	 */
	private static function drop( int $post_id ): void {
		delete_post_meta( $post_id, self::META );
		delete_post_meta( $post_id, self::THUMB_META );
		self::$records[ $post_id ] = null;
	}

	/**
	 * A dry-run result: nothing saved.
	 *
	 * @param array $result What the call would return.
	 */
	private static function dry( array $result ): array {
		return array(
			'dry_run' => true,
			'saved'   => false,
		) + $result;
	}

	/**
	 * Whether request-publish on this post only attaches a note to its held edit: a published or private post
	 * (scheduled ones go through the publish request) with a held edit.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function takes_note( $post ): bool {
		return in_array( $post->post_status, array( 'publish', 'private' ), true ) && null !== self::get( $post->ID );
	}

	/**
	 * Whether a write to this post goes to the hold: the post has a held edit (it stays held until a person decides,
	 * whatever its status or the switch is now), or it is live and the switch is on for it.
	 *
	 * @param WP_Post $post The post as it is in the database.
	 */
	public static function applies( $post ): bool {
		if ( self::get( $post->ID ) ) {
			return true;
		}
		return in_array( $post->post_status, self::LIVE_STATUSES, true ) && self::enabled( $post );
	}

	/**
	 * Whether the current user may propose a held edit to a post it cannot edit: the hold applies, and the user has
	 * the post type's edit_posts and read_post (a Contributor). A proposal changes nothing live.
	 */
	public static function can_propose( int $post_id ): bool {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post || ! in_array( $post->post_type, Spoko_Content_MCP::post_types(), true ) || ! self::applies( $post ) ) {
			return false;
		}
		$type = get_post_type_object( $post->post_type );
		return $type && current_user_can( $type->cap->edit_posts ) && current_user_can( 'read_post', $post_id );
	}

	/**
	 * Whether the current user may apply, send back or discard a held edit on the review page: edit_post on the post
	 * (for a live post, edit_published_posts, plus edit_others_posts for someone else's).
	 */
	public static function can_approve( int $post_id ): bool {
		return $post_id > 0 && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * The post as the agent works on it: a copy with the held content, title and excerpt, or the post itself when it has none.
	 *
	 * @param WP_Post $post The post as it is in the database.
	 * @return WP_Post
	 */
	public static function working( $post ) {
		$record = self::get( $post->ID );
		if ( ! $record ) {
			return $post;
		}
		return self::with_held( clone $post, $record );
	}

	/**
	 * Puts the held content, title and excerpt into a copy of the post.
	 *
	 * @param WP_Post $copy   A copy, never the cached object.
	 * @param array   $record The held edit.
	 * @return WP_Post
	 */
	private static function with_held( $copy, array $record ) {
		$copy->post_content = (string) $record['content'];
		foreach ( Spoko_Content_MCP_Fields::postarr( $record['fields'] ) as $property => $value ) {
			$copy->$property = $value;
		}
		return $copy;
	}

	/**
	 * The post for a read tool: the held version, unless the input asks for version "live".
	 *
	 * @param WP_Post $post  The post as it is in the database.
	 * @param array   $input Ability input.
	 * @return WP_Post
	 */
	public static function view( $post, array $input ) {
		return isset( $input['version'] ) && 'live' === $input['version'] ? $post : self::working( $post );
	}

	/**
	 * The title, excerpt and SEO fields the held edit changes, as a read tool shows them: none for version "live".
	 *
	 * @param int   $post_id Post.
	 * @param array $input   Ability input.
	 * @return array<string, string>
	 */
	public static function fields( int $post_id, array $input ): array {
		$record = isset( $input['version'] ) && 'live' === $input['version'] ? null : self::get( $post_id );
		return $record ? $record['fields'] : array();
	}

	/**
	 * Adds the held field to a read result, only when the post has a held edit.
	 *
	 * @param array $result  The read result.
	 * @param int   $post_id Post.
	 * @return array
	 */
	public static function annotate( array $result, int $post_id ): array {
		$field = self::field( $post_id );
		return $field ? $result + array( 'held' => $field ) : $result;
	}

	/**
	 * What reads and find-posts say about a held edit, or null when there is none.
	 *
	 * @return array|null
	 */
	public static function field( int $post_id ) {
		$record = self::get( $post_id );
		$live   = $record ? get_post( $post_id ) : null;
		if ( ! $live ) {
			return null;
		}
		$live_changed = self::live_changed( $live, $record );
		$field        = array(
			'state'        => $record['review']['state'],
			'comment'      => '' === $record['review']['comment'] ? null : $record['review']['comment'],
			'since'        => Spoko_Content_MCP_Publishing::gmt( $record['created'] ),
			'updated'      => Spoko_Content_MCP_Publishing::gmt( $record['updated'] ),
			'live_changed' => $live_changed,
			'review_url'   => self::review_url( $post_id ),
			'preview_link' => self::preview_link( $live, $record ),
		);
		if ( $live_changed ) {
			$field['message'] = 'The published post changed after your held edit started. Discard it (discard-held-edit) and redo the change on the current post, or ask the person to decide on the review page.';
		}
		return $field;
	}

	/**
	 * Whether the live post changed since the hold started: its content, or a field or the featured image that the
	 * edit changes too.
	 *
	 * @param WP_Post $live   The post as it is in the database.
	 * @param array   $record Its held edit.
	 */
	public static function live_changed( $live, array $record ): bool {
		if ( Spoko_Content_MCP::hash( (string) $live->post_content ) !== (string) $record['base_hash'] ) {
			return true;
		}
		if ( Spoko_Content_MCP_Fields::stored( $live, array_keys( $record['base_fields'] ) ) !== $record['base_fields'] ) {
			return true;
		}
		return array_key_exists( 'thumbnail', $record ) && (int) get_post_thumbnail_id( $live ) !== (int) $record['base_thumb'];
	}

	public static function review_url( int $post_id ): string {
		return add_query_arg( 'kind', 'edit', Spoko_Content_MCP_Publishing::review_url( $post_id ) );
	}

	/**
	 * The preview link of the held version. Headless sites point it at their own frontend with the filter
	 * spoko_content_mcp_held_preview_link ($url, $post, $record).
	 *
	 * @param WP_Post $post   The post.
	 * @param array   $record Its held edit.
	 */
	public static function preview_link( $post, array $record ): string {
		$url = add_query_arg( self::QUERY_ARG, rawurlencode( (string) $record['id'] ), (string) get_preview_post_link( $post ) );
		return (string) apply_filters( 'spoko_content_mcp_held_preview_link', $url, $post, $record );
	}

	/* ---------------------------------------------------------------------
	 * Writing to the hold (called under the post's write lock)
	 * ------------------------------------------------------------------- */

	/**
	 * Stores a change in the post's held edit: new content, fields (fields.php), a new featured image (0 removes
	 * it). Creates the record on the first held write; drops it when the result is the live post again. The caller holds the
	 * post's write lock and has checked it (check_lock()).
	 *
	 * @param int   $post_id Post.
	 * @param array $changes content (string, as WordPress would save it), fields (flat list) and/or thumbnail (int).
	 * @return array|WP_Error The write result: saved, held, post_id, content_hash, revision_id, review_url, preview_link.
	 */
	public static function store( int $post_id, array $changes ) {
		$live   = get_post( $post_id );
		$thumb  = (int) get_post_thumbnail_id( $live );
		$record = self::get( $post_id );
		$now    = time();
		$user   = get_current_user_id();
		if ( ! $record ) {
			$record = array(
				'content'    => (string) $live->post_content,
				'base_hash'  => Spoko_Content_MCP::hash( (string) $live->post_content ),
				'base_thumb' => $thumb,
			) + self::blank( $user, $now );
		}
		if ( array_key_exists( 'content', $changes ) ) {
			$record['content'] = (string) $changes['content'];
		}
		if ( array_key_exists( 'thumbnail', $changes ) ) {
			$record['thumbnail'] = (int) $changes['thumbnail'];
		}
		if ( ! empty( $changes['fields'] ) ) {
			$published = Spoko_Content_MCP_Fields::stored( $live, array_keys( $changes['fields'] ) );
			foreach ( $changes['fields'] as $name => $value ) {
				if ( $value === $published[ $name ] ) {
					// The published value again: the edit no longer changes this field.
					unset( $record['fields'][ $name ], $record['base_fields'][ $name ] );
					continue;
				}
				$record['fields'][ $name ]       = $value;
				$record['base_fields'][ $name ] = $record['base_fields'][ $name ] ?? $published[ $name ];
			}
		}

		$result = array(
			'saved'       => true,
			'post_id'     => $post_id,
			// No revision until a person applies the edit; the key stays so the result has a direct save's shape.
			'revision_id' => null,
		);
		$same_thumb = ! array_key_exists( 'thumbnail', $record ) || (int) $record['thumbnail'] === $thumb;
		if ( $record['content'] === (string) $live->post_content && $same_thumb && ! $record['fields'] ) {
			// Back to what is live: nothing waits for approval.
			self::drop( $post_id );
			return $result + array(
				'held'         => false,
				'content_hash' => Spoko_Content_MCP::hash( (string) $live->post_content ),
			);
		}

		$record['id']              = wp_generate_uuid4();
		$record['updated']         = $now;
		$record['updated_by']      = $user;
		// A new change reopens a held edit that was sent back; the comment stays for the record.
		$record['review']['state'] = 'open';

		$max = (int) apply_filters( 'spoko_content_mcp_held_max_bytes', self::MAX_BYTES );
		// The content is nearly all of the record; the margin covers the other fields (the note is at most 1,000 chars).
		if ( strlen( $record['content'] ) + strlen( (string) wp_json_encode( array( $record['fields'], $record['base_fields'] ) ) ) + 4096 > $max ) {
			return new WP_Error( 'held_too_large', sprintf( 'This edit is too large to hold for approval (over %d KB). Ask a person to make it in the editor.', (int) ( $max / 1024 ) ) );
		}
		self::put( $post_id, $record );

		return $result + array(
			'held'         => true,
			'content_hash' => Spoko_Content_MCP::hash( $record['content'] ),
			'review_url'   => self::review_url( $post_id ),
			'preview_link' => self::preview_link( $live, $record ),
			'message'      => 'Held for approval: the published post is unchanged. Tell the person and give them review_url; never open it yourself.',
		);
	}

	/**
	 * The content as WordPress would save it for the current user: content_save_pre, which is where kses filters a
	 * user without unfiltered_html. A held edit is saved later by someone else, so it is filtered now, for its author.
	 */
	public static function as_saved( string $content ): string {
		return wp_unslash( (string) apply_filters( 'content_save_pre', wp_slash( $content ) ) );
	}

	/**
	 * request-publish on a published or private post with a held edit: stores the agent's note for the reviewer.
	 *
	 * @param WP_Post $post  The post.
	 * @param array   $input Ability input.
	 * @return array|WP_Error
	 */
	public static function add_note( $post, array $input ) {
		$record = self::get( $post->ID );
		$result = array(
			'post_id'      => $post->ID,
			'status'       => $post->post_status,
			'held'         => true,
			'review_url'   => self::review_url( $post->ID ),
			'preview_link' => self::preview_link( $post, $record ),
			'content_hash' => Spoko_Content_MCP::hash( $record['content'] ),
		);
		if ( ! empty( $input['dry_run'] ) ) {
			return self::dry( $result );
		}
		$lost = Spoko_Content_MCP::check_lock();
		if ( $lost ) {
			return $lost;
		}
		$record['note'] = Spoko_Content_MCP_Publishing::clean_text( $input['note'] ?? '' );
		self::put( $post->ID, $record );
		return array( 'saved' => true ) + $result;
	}

	/**
	 * discard-held-edit: drops the post's held edit, under the hash check and the write lock. The live post is not
	 * touched.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function discard( $input = array() ) {
		return Spoko_Content_MCP::locked_write(
			$input,
			static function ( $post ) use ( $input ) {
				$record = self::get( $post->ID );
				if ( ! $record ) {
					return new WP_Error( 'nothing_held', 'This post has no held edit.' );
				}
				$live   = get_post( $post->ID );
				$result = array(
					'post_id'      => $post->ID,
					'discarded'    => $record['id'],
					'held'         => false,
					'content_hash' => Spoko_Content_MCP::hash( (string) $live->post_content ),
				);
				if ( ! empty( $input['dry_run'] ) ) {
					return self::dry( $result );
				}
				$lost = Spoko_Content_MCP::check_lock();
				if ( $lost ) {
					return $lost;
				}
				self::drop( $post->ID );
				return array( 'saved' => true ) + $result;
			}
		);
	}

	/* ---------------------------------------------------------------------
	 * The review page's decisions (review.php renders the page)
	 * ------------------------------------------------------------------- */

	/**
	 * Carries out what the person chose for a held edit, as the current user, under the post's write lock.
	 *
	 * @param int    $post_id  Post.
	 * @param string $decision apply, send_back or discard.
	 * @param array  $form     record_id, fingerprint, replace_live ('1' when the person accepts replacing changes
	 *                         made to the live post since), comment.
	 * @return string|WP_Error The outcome: applied, edit_sent_back, discarded.
	 */
	public static function decide( int $post_id, string $decision, array $form ) {
		if ( ! self::can_approve( $post_id ) ) {
			return new WP_Error( 'cannot_edit', 'You are not allowed to edit this post.' );
		}
		return Spoko_Content_MCP::with_lock(
			(string) $post_id,
			static function () use ( $post_id, $decision, $form ) {
				wp_cache_delete( $post_id, 'posts' );
				self::forget( $post_id );
				$live   = get_post( $post_id );
				$record = $live ? self::get( $post_id ) : null;
				if ( ! $record || (string) ( $form['record_id'] ?? '' ) !== $record['id'] ) {
					return new WP_Error( 'no_held', 'This held edit was already decided, or the agent changed it since.' );
				}
				// The person decides on what the page showed them: the same held edit and the same live post.
				if ( ! hash_equals( self::fingerprint( $live, $record ), (string) ( $form['fingerprint'] ?? '' ) ) ) {
					return new WP_Error( 'changed', 'The post changed after this page was loaded. Review it again.' );
				}
				$lost = Spoko_Content_MCP::check_lock();
				if ( $lost ) {
					return $lost;
				}

				if ( 'discard' === $decision ) {
					self::drop( $post_id );
					return 'discarded';
				}
				if ( 'send_back' === $decision ) {
					$record['review'] = array(
						'state'   => 'sent_back',
						'comment' => Spoko_Content_MCP_Publishing::clean_text( $form['comment'] ?? '' ),
					);
					self::put( $post_id, $record );
					return 'edit_sent_back';
				}
				if ( 'apply' !== $decision ) {
					return new WP_Error( 'bad_decision', 'Unknown decision.' );
				}
				if ( Spoko_Content_MCP_Fields::seo_missing( $record['fields'] ) ) {
					// Never drop part of what the person approves in silence.
					return new WP_Error( 'seo_inactive', 'This edit changes SEO fields, but the SEO plugin is not active. Turn it on, or send the edit back.' );
				}
				if ( self::live_changed( $live, $record ) && empty( $form['replace_live'] ) ) {
					return new WP_Error( 'live_changed', 'The published post changed after the agent started this edit. Tick the box to replace those changes, or send the edit back.' );
				}

				$postarr = Spoko_Content_MCP_Fields::postarr( $record['fields'] );
				if ( (string) $record['content'] !== (string) $live->post_content ) {
					$postarr['post_content'] = (string) $record['content'];
				}
				$before = Spoko_Content_MCP::latest_revision_id( $post_id );
				if ( $postarr || $record['fields'] ) {
					// SEO fields alone save the post too: its modified date moves and caches of the page are cleared. They
					// go first, so what runs on that save already reads the new ones; put back when the save fails.
					$seo = Spoko_Content_MCP_Fields::stored( $live, array_keys( $record['fields'] ) );
					Spoko_Content_MCP_Fields::save_seo( $post_id, $record['fields'] );
					// The approving person's own save must not remove a PDF or iframe the published post already has.
					$updated = Spoko_Content_MCP::keeping_embeds(
						(string) $live->post_content,
						static function () use ( $post_id, $postarr ) {
							return wp_update_post( wp_slash( array( 'ID' => $post_id ) + $postarr ), true );
						}
					);
					if ( is_wp_error( $updated ) ) {
						Spoko_Content_MCP_Fields::save_seo( $post_id, $seo );
						return $updated;
					}
				}
				if ( array_key_exists( 'thumbnail', $record ) ) {
					if ( $record['thumbnail'] ) {
						set_post_thumbnail( $post_id, (int) $record['thumbnail'] );
					} else {
						delete_post_thumbnail( $post_id );
					}
				}
				self::drop( $post_id );

				$revision = Spoko_Content_MCP::latest_revision_id( $post_id );
				if ( $revision && $revision !== $before ) {
					// Only on the revision this made: a featured image or SEO fields alone make none.
					// update_post_meta() would write to the parent post: a revision takes update_metadata().
					update_metadata(
						'post',
						$revision,
						self::APPLIED_META,
						wp_slash(
							array(
								'agent'      => (int) $record['author'],
								'updated_by' => (int) $record['updated_by'],
								'record'     => $record['id'],
								'approver'   => get_current_user_id(),
							)
						)
					);
				}
				return 'applied';
			}
		);
	}

	/**
	 * A fingerprint of what the review page shows: the held edit and the live post's content, featured image and the
	 * fields the edit changes.
	 *
	 * @param WP_Post $live   The post as it is in the database.
	 * @param array   $record Its held edit.
	 */
	public static function fingerprint( $live, array $record ): string {
		return md5(
			(string) wp_json_encode(
				array(
					$record['id'],
					Spoko_Content_MCP::hash( (string) $live->post_content ),
					(int) get_post_thumbnail_id( $live ),
					Spoko_Content_MCP_Fields::stored( $live, array_keys( $record['fields'] ) ),
				)
			)
		);
	}


	/* ---------------------------------------------------------------------
	 * Preview of the held version
	 * ------------------------------------------------------------------- */

	/**
	 * the_posts: on the front end, with ?spoko_held=<record id> and a viewer who can edit the post, the main query's
	 * post is replaced by a copy with the held content. A copy, never the cached object changed in place, so the
	 * held content cannot reach the object cache for other visitors.
	 *
	 * @param WP_Post[] $posts The posts found.
	 * @param WP_Query  $query The query.
	 * @return WP_Post[]
	 */
	public static function preview_posts( $posts, $query ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view, gated by edit_post below.
		if ( is_admin() || ! isset( $_GET[ self::QUERY_ARG ] ) || ! is_array( $posts ) || 1 !== count( $posts ) || ! $query->is_main_query() ) {
			return $posts;
		}
		$post   = reset( $posts );
		$record = $post instanceof WP_Post ? self::get( $post->ID ) : null;
		if ( ! $record || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $posts;
		}
		self::$previewing = $post->ID;
		// Only now: every other request skips the filter, which runs on each meta read.
		add_filter( 'get_post_metadata', array( __CLASS__, 'preview_thumbnail' ), 10, 4 );
		$copy = self::with_held( new WP_Post( $post ), $record );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		return array( $copy );
	}

	/**
	 * get_post_metadata: the held featured image of the post being previewed.
	 *
	 * @param mixed  $value     Null, or a value another filter returned.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Whether one value is asked for.
	 * @return mixed
	 */
	public static function preview_thumbnail( $value, $object_id, $meta_key, $single ) {
		if ( 0 === self::$previewing || (int) $object_id !== self::$previewing || '_thumbnail_id' !== $meta_key ) {
			return $value;
		}
		$record = self::get( self::$previewing );
		if ( ! $record || ! array_key_exists( 'thumbnail', $record ) ) {
			return $value;
		}
		$thumb = (string) (int) $record['thumbnail'];
		return $single ? $thumb : array( $thumb );
	}

	/**
	 * @param array $keys Meta keys another plugin copies.
	 * @return array
	 */
	public static function without_meta( $keys ) {
		return array_values( array_diff( (array) $keys, array( self::META, self::THUMB_META ) ) );
	}

	/**
	 * @param array $keys Meta keys another plugin leaves out.
	 * @return array
	 */
	public static function with_meta( $keys ) {
		return array_merge( (array) $keys, array( self::META, self::THUMB_META ) );
	}
}
