<?php
/**
 * The review page, where a person approves what an agent asked to publish: Posts → Agent requests lists the open
 * requests, and admin.php?page=spoko-content-review&post=<ID> shows one post as it would go live, with Approve and
 * Send back. The decision itself is Spoko_Content_MCP_Publishing::decide(), run under the approver's own rights.
 * With &kind=edit the page shows an edit to a live post held for approval (held.php): the diff against the published
 * content, Approve and apply, Send back and Discard, decided by Spoko_Content_MCP_Held::decide().
 * The menu's count and the toolbar item in wp-admin show the same requests as the list (waiting()).
 *
 * Plain server-rendered admin, no JavaScript. Everything the agent wrote (title, excerpt, note) is escaped; the
 * content is shown only through the preview link, never inline.
 *
 * @package spoko-content-mcp
 */

defined( 'ABSPATH' ) || exit;

final class Spoko_Content_MCP_Review {

	/**
	 * admin-post.php action of the review form.
	 */
	const ACTION = 'spoko_content_review';

	/**
	 * Id of the toolbar item; its entries are <id>-publish-<post ID>, <id>-edit-<post ID> and <id>-all.
	 */
	const BAR_ID = 'spoko-content-review';

	/**
	 * Requests named in the toolbar item's submenu; with more waiting, its last entry opens the whole list.
	 */
	const BAR_LIMIT = 10;

	/**
	 * Messages shown after a decision, by the code in the redirect.
	 */
	const MESSAGES = array(
		'published'   => array( 'success', 'Approved: the post is published.' ),
		'scheduled'   => array( 'success', 'Approved: the post is scheduled.' ),
		'unscheduled' => array( 'success', 'Approved: the post is back to draft.' ),
		'sent_back'   => array( 'success', 'Sent back: the post is a draft again and the agent can read your comment.' ),
		'rechecked'   => array( 'info', 'Links and images checked again.' ),
		'changed'     => array( 'warning', 'The post changed after you loaded this page, so nothing was approved. Review it again.' ),
		'no_request'  => array( 'warning', 'This request was already decided or replaced by a newer one.' ),
		'expired'     => array( 'warning', 'This request has expired. The agent can request publishing again.' ),
		'bad_date'    => array( 'error', 'That date cannot be used: pick a later date, or leave it empty to publish now.' ),
		'not_a_draft' => array( 'error', 'The post is no longer a draft, pending or scheduled post, so nothing was changed.' ),
		'no_title'    => array( 'error', 'The post has no title, so nothing was published.' ),
		'invalid_result' => array( 'error', 'The post has broken block structure, so nothing was published. Open it in the editor.' ),
		'post_busy'   => array( 'warning', 'The post is being saved by someone else right now. Try again in a moment.' ),
		'applied'        => array( 'success', 'Applied: the edit is saved to the published post, with a revision.' ),
		'edit_sent_back' => array( 'success', 'Sent back: the edit stays held and the agent can read your comment.' ),
		'discarded'      => array( 'success', 'Discarded: the published post is unchanged.' ),
		'no_held'        => array( 'warning', 'This edit was already decided, or the agent changed it after you loaded this page. Review it again.' ),
		'seo_inactive'   => array( 'error', 'This edit changes SEO fields, but the SEO plugin is not active, so nothing was saved. Turn it on and approve again, or send the edit back.' ),
		'live_changed'   => array( 'warning', 'The published post changed after the agent started this edit. Tick the box to replace those changes, or send the edit back.' ),
	);

	/**
	 * Hook suffix of the page (what add_submenu_page() returned), to load the plugin's style rules there only.
	 *
	 * @var string
	 */
	private static $hook = '';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_bar_style' ) );
		// After core's Comments (60), before New (70).
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 65 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_post' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
	}

	/**
	 * Posts → Agent requests, with a count of the requests the user can approve.
	 */
	public static function menu(): void {
		$count = count( self::waiting() );
		$label = __( 'Agent requests', 'spoko-content-mcp' );
		if ( $count ) {
			$label .= sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%1$d</span></span>', $count );
		}
		$hook = add_submenu_page( 'edit.php', __( 'Agent requests', 'spoko-content-mcp' ), $label, 'publish_posts', Spoko_Content_MCP_Publishing::REVIEW_PAGE, array( __CLASS__, 'render' ) );
		self::$hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Everything the Agent requests page lists for the current user, in its order: publish requests, then held edits.
	 * Empty for a user who cannot open the page. Costs no query of its own: both lists are read once per request.
	 *
	 * @return array[] Each with kind (publish, edit) and post (WP_Post).
	 */
	private static function waiting(): array {
		if ( ! current_user_can( 'publish_posts' ) ) {
			return array();
		}
		$items = array();
		foreach ( self::open_requests() as $post ) {
			$items[] = array(
				'kind' => 'publish',
				'post' => $post,
			);
		}
		foreach ( self::open_edits() as $post ) {
			$items[] = array(
				'kind' => 'edit',
				'post' => $post,
			);
		}
		return $items;
	}

	/**
	 * "Agent requests" in the wp-admin toolbar while something waits for the current user: the count, a link to the
	 * list, and a submenu that opens each request. Nothing waiting, no item.
	 *
	 * @param WP_Admin_Bar $bar The toolbar.
	 */
	public static function admin_bar( $bar ): void {
		$items = self::waiting();
		$count = count( $items );
		if ( ! $count ) {
			return;
		}
		$list = admin_url( 'edit.php?page=' . Spoko_Content_MCP_Publishing::REVIEW_PAGE );
		/* translators: Hidden accessibility text, read after "Agent requests". %s: number of requests */
		$text = sprintf( _n( '%s waiting for a decision', '%s waiting for a decision', $count, 'spoko-content-mcp' ), number_format_i18n( $count ) );
		$bar->add_node(
			array(
				'id'    => self::BAR_ID,
				'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Agent requests', 'spoko-content-mcp' ) . '</span> '
					. '<span class="spoko-bar-count" aria-hidden="true">' . esc_html( number_format_i18n( $count ) ) . '</span>'
					. '<span class="screen-reader-text">' . esc_html( $text ) . '</span>',
				'href'  => $list,
			)
		);
		foreach ( array_slice( $items, 0, self::BAR_LIMIT ) as $item ) {
			$post = $item['post'];
			if ( 'edit' === $item['kind'] ) {
				/* translators: %s: post title */
				$label = sprintf( __( 'Edit: %s', 'spoko-content-mcp' ), self::title( $post ) );
				$url   = Spoko_Content_MCP_Held::review_url( $post->ID );
			} else {
				/* translators: %s: post title */
				$label = sprintf( __( 'Publish: %s', 'spoko-content-mcp' ), self::title( $post ) );
				$url   = Spoko_Content_MCP_Publishing::review_url( $post->ID );
			}
			$bar->add_node(
				array(
					'parent' => self::BAR_ID,
					'id'     => self::BAR_ID . '-' . $item['kind'] . '-' . $post->ID,
					'title'  => esc_html( $label ), // The toolbar prints titles as they are.
					'href'   => $url,
				)
			);
		}
		if ( $count > self::BAR_LIMIT ) {
			$bar->add_node(
				array(
					'parent' => self::BAR_ID,
					'id'     => self::BAR_ID . '-all',
					/* translators: %s: number of requests */
					'title'  => esc_html( sprintf( __( 'Show all %s', 'spoko-content-mcp' ), number_format_i18n( $count ) ) ),
					'href'   => $list,
				)
			);
		}
	}

	/**
	 * The toolbar item's few rules, added to core's toolbar style only while the item is there. On a phone core hides
	 * the toolbar items it does not know and clips .ab-label, so the item is shown there as its icon and count.
	 */
	public static function enqueue_bar_style(): void {
		if ( ! self::waiting() ) {
			return;
		}
		$item = '#wpadminbar #wp-admin-bar-' . self::BAR_ID;
		wp_add_inline_style(
			'admin-bar',
			$item . ' > .ab-item .ab-icon:before{content:"\\f12a";top:2px}'
			. $item . ' .spoko-bar-count{display:inline-block;min-width:18px;height:18px;margin-left:4px;padding:0 5px;box-sizing:border-box;border-radius:9px;background:#d63638;color:#fff;font-size:11px;line-height:18px;text-align:center;vertical-align:middle;position:relative;top:-1px}'
			. $item . ' .ab-submenu .ab-item{max-width:480px;overflow:hidden;text-overflow:ellipsis}'
			. '@media screen and (max-width:782px){'
			. '#wpadminbar li#wp-admin-bar-' . self::BAR_ID . '{display:block;position:static}'
			. $item . ' > .ab-sub-wrapper{left:0;right:0}'
			. $item . ' .ab-submenu .ab-item{max-width:none;height:auto;white-space:normal}'
			. $item . ' > .ab-item{position:relative}'
			. $item . ' > .ab-item .ab-icon:before{font-size:32px;top:5px}'
			. $item . ' .spoko-bar-count{position:absolute;top:4px;right:2px;margin:0}'
			. '}'
		);
	}

	/**
	 * "Review agent request" in the posts list, on posts with an open request.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    The post.
	 * @return array
	 */
	public static function row_action( $actions, $post ) {
		$request = Spoko_Content_MCP_Publishing::get_request( $post->ID );
		if ( Spoko_Content_MCP_Publishing::is_open( $request ) && Spoko_Content_MCP_Publishing::can_approve( $post->ID ) ) {
			$actions['spoko_content_review'] = '<a href="' . esc_url( Spoko_Content_MCP_Publishing::review_url( $post->ID ) ) . '">' . esc_html__( 'Review agent request', 'spoko-content-mcp' ) . '</a>';
		}
		if ( Spoko_Content_MCP_Held::get( $post->ID ) && Spoko_Content_MCP_Held::can_approve( $post->ID ) ) {
			$actions['spoko_content_review_edit'] = '<a href="' . esc_url( Spoko_Content_MCP_Held::review_url( $post->ID ) ) . '">' . esc_html__( 'Review agent edit', 'spoko-content-mcp' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Open, unexpired requests the current user can approve.
	 *
	 * @return WP_Post[]
	 */
	public static function open_requests(): array {
		// The menu counts them on every admin page, and the list shows them: one query per request.
		static $open = null;
		if ( null === $open ) {
			$open = self::posts_with_meta(
				Spoko_Content_MCP_Publishing::REQUEST_META,
				array( 'draft', 'pending', 'future' ),
				static function ( $post ) {
					return Spoko_Content_MCP_Publishing::is_open( Spoko_Content_MCP_Publishing::get_request( $post->ID ) ) && Spoko_Content_MCP_Publishing::can_approve( $post->ID );
				}
			);
		}
		return $open;
	}

	/**
	 * Posts with a held edit (held.php) the current user can decide on. The menu counts them on every admin page,
	 * so the records themselves (up to 512 KB each) are not loaded here.
	 *
	 * @return WP_Post[]
	 */
	public static function open_edits(): array {
		static $open = null;
		if ( null === $open ) {
			$open = self::posts_with_meta(
				Spoko_Content_MCP_Held::META,
				array( 'publish', 'private', 'future', 'draft', 'pending' ),
				static function ( $post ) {
					return Spoko_Content_MCP_Held::can_approve( $post->ID );
				},
				false
			);
		}
		return $open;
	}

	/**
	 * Up to 100 posts of the plugin's types and these statuses that have the meta key, newest change first, that
	 * $keep accepts.
	 *
	 * @param string   $meta_key   Meta key.
	 * @param string[] $statuses   Post statuses.
	 * @param callable $keep       Receives a WP_Post, returns bool.
	 * @param bool     $meta_cache Whether to load the posts' meta ($keep reads it).
	 * @return WP_Post[]
	 */
	private static function posts_with_meta( string $meta_key, array $statuses, callable $keep, bool $meta_cache = true ): array {
		$posts = get_posts(
			array(
				'post_type'              => Spoko_Content_MCP::post_types(),
				'post_status'            => $statuses,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one indexed meta_key lookup.
				'meta_key'               => $meta_key,
				'posts_per_page'         => 100,
				'orderby'                => 'modified',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => $meta_cache,
				'lang'                   => '', // Polylang: every language.
			)
		);
		return array_values( array_filter( $posts, $keep ) );
	}

	/**
	 * The form's target: checks the nonce and the user, decides, and returns where to go next.
	 *
	 * @param array $data The posted form (unslashed).
	 * @return string The review page URL with the outcome.
	 */
	public static function handle( array $data ): string {
		$post_id = isset( $data['post'] ) ? absint( $data['post'] ) : 0;
		check_admin_referer( self::ACTION . '_' . $post_id );
		if ( 'edit' === ( $data['kind'] ?? '' ) ) {
			return self::handle_edit( $post_id, $data );
		}
		if ( ! Spoko_Content_MCP_Publishing::can_approve( $post_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to publish this post.', 'spoko-content-mcp' ), 403 );
		}
		$outcome = Spoko_Content_MCP_Publishing::decide(
			$post_id,
			isset( $data['decision'] ) ? sanitize_key( $data['decision'] ) : '',
			array(
				'request_id'  => (string) ( $data['request_id'] ?? '' ),
				'fingerprint' => (string) ( $data['fingerprint'] ?? '' ),
				'date'        => (string) ( $data['date'] ?? '' ),
				'comment'     => (string) ( $data['comment'] ?? '' ),
			)
		);
		return self::outcome_url( $outcome, Spoko_Content_MCP_Publishing::review_url( $post_id ) );
	}

	/**
	 * The review page URL with a decision's outcome code, which render_notice() shows.
	 *
	 * @param string|WP_Error $outcome The outcome code, or the error.
	 * @param string          $url     The review page URL.
	 */
	private static function outcome_url( $outcome, string $url ): string {
		$code = is_wp_error( $outcome ) ? $outcome->get_error_code() : $outcome;
		return add_query_arg( 'spoko_review', rawurlencode( $code ), $url );
	}

	/**
	 * A decision on a held edit (the nonce is checked): apply, send back or discard. decide() checks the person's
	 * rights and reads record_id, fingerprint, replace_live and comment from the form.
	 *
	 * @param int   $post_id Post.
	 * @param array $data    The posted form (unslashed).
	 * @return string The held edit's review page URL with the outcome.
	 */
	private static function handle_edit( int $post_id, array $data ): string {
		$outcome = Spoko_Content_MCP_Held::decide( $post_id, isset( $data['decision'] ) ? sanitize_key( $data['decision'] ) : '', $data );
		return self::outcome_url( $outcome, Spoko_Content_MCP_Held::review_url( $post_id ) );
	}

	/**
	 * admin-post.php handler.
	 */
	public static function handle_post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- handle() checks the nonce first.
		wp_safe_redirect( self::handle( wp_unslash( $_POST ) ) );
		exit;
	}

	public static function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view; the form carries a nonce.
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view.
		$kind = isset( $_GET['kind'] ) ? sanitize_key( $_GET['kind'] ) : '';
		if ( ! $post_id ) {
			// The list has the plugin's look (its wrapper class); the page of one request is unchanged.
			echo '<div class="wrap spoko-mcp">';
			self::render_list();
			echo '</div>';
			return;
		}
		echo '<div class="wrap">';
		if ( 'edit' === $kind ) {
			self::render_held_review( $post_id );
		} else {
			self::render_review( $post_id );
		}
		echo '</div>';
	}

	/**
	 * Loads the plugin's style rules (Spoko_Content_MCP_Settings::css()) on this page only.
	 *
	 * @param string $hook_suffix The admin screen being loaded.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( '' !== self::$hook && self::$hook === $hook_suffix ) {
			Spoko_Content_MCP_Settings::enqueue_style();
		}
	}

	/**
	 * Posts → Agent requests: whose page it is, which of the two kinds of request can arrive now, and what is waiting,
	 * as two cards. The two switches are the site-wide values: code on the site can decide per post, and a post that
	 * already has a held edit keeps routing edits into it. So the page speaks about the settings and never says that
	 * something cannot happen.
	 */
	private static function render_list(): void {
		$publish_on   = 'off' !== Spoko_Content_MCP_Publishing::mode();
		$held_on      = Spoko_Content_MCP_Held::enabled();
		$publishing   = self::open_requests();
		$edits        = self::open_edits();
		$publish_code = (bool) has_filter( 'spoko_content_mcp_publish_mode' );
		$held_code    = (bool) has_filter( 'spoko_content_mcp_hold_live_edits' );

		echo '<header class="page-head"><div><h1>' . esc_html__( 'Agent requests', 'spoko-content-mcp' ) . '</h1>';
		self::render_lede();
		echo '</div></header><hr class="wp-header-end">';

		if ( ! $publish_on && ! $held_on && ! $publishing && ! $edits ) {
			$text = '<strong>' . esc_html__( 'Both kinds of request are switched off in the settings:', 'spoko-content-mcp' ) . '</strong> '
				. esc_html__( 'agents cannot ask to publish, and their new edits to published posts are not held.', 'spoko-content-mcp' );
			if ( $publish_code || $held_code ) {
				$text .= ' ' . esc_html__( 'Code on this site decides some of this per post, so a request can still arrive for some posts.', 'spoko-content-mcp' );
			}
			echo Spoko_Content_MCP_Settings::callout( 'info', $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}

		// A table inside a card needs the whole width: with something waiting the two cards stand one under the other.
		echo '<div class="kinds' . ( $publishing || $edits ? ' has-items' : '' ) . '">';

		// Posts waiting to be published.
		$text = '';
		if ( $publish_on ) {
			$text = esc_html__( 'When an agent has prepared a post, it asks to publish it and the request appears here. You can preview the post, see its broken links, approve it (the post is then published or scheduled under your account) or send it back with a comment.', 'spoko-content-mcp' );
			if ( 'direct' !== Spoko_Content_MCP_Publishing::mode() ) {
				$text .= ' ' . esc_html__( 'Nothing goes live until someone approves it here.', 'spoko-content-mcp' );
			}
		} else {
			$text = esc_html__( 'Publishing is switched off in the settings, so agents cannot ask to publish. A person publishes in WordPress, as before.', 'spoko-content-mcp' );
			if ( $publish_code ) {
				$text .= ' ' . esc_html__( 'Code on this site uses the filter spoko_content_mcp_publish_mode, which can allow it for some posts.', 'spoko-content-mcp' );
			}
			if ( $publishing ) {
				$text .= ' ' . esc_html__( 'Requests made before it was switched off are listed below.', 'spoko-content-mcp' );
			}
		}
		self::render_kind(
			'spoko-content-mcp-publish-requests',
			__( 'Posts waiting to be published', 'spoko-content-mcp' ),
			$publish_on,
			$text,
			$publishing,
			array( __CLASS__, 'render_request_table' ),
			__( 'No post is waiting to be published.', 'spoko-content-mcp' )
		);

		// Edits to published posts.
		if ( $held_on ) {
			$text = esc_html__( 'When an agent changes a published, private or scheduled post, the post stays as it is and the change waits here. You can preview the change, compare it with the published post, approve it or send it back with a comment.', 'spoko-content-mcp' );
		} else {
			$text = esc_html__( 'Holding edits is switched off in the settings, so an agent\'s new edits to published posts are saved at once.', 'spoko-content-mcp' );
			if ( $held_code ) {
				$text .= ' ' . esc_html__( 'Code on this site uses the filter spoko_content_mcp_hold_live_edits, which can hold the edits of some posts.', 'spoko-content-mcp' );
			}
			if ( $edits ) {
				$text .= ' ' . esc_html__( 'Edits held before it was switched off are listed below. Further edits an agent makes to those posts keep going into the held edit until someone decides.', 'spoko-content-mcp' );
			}
		}
		self::render_kind(
			'spoko-content-mcp-held-edits',
			__( 'Edits to published posts', 'spoko-content-mcp' ),
			$held_on,
			$text,
			$edits,
			array( __CLASS__, 'render_held_table' ),
			__( 'No edit is waiting for approval.', 'spoko-content-mcp' )
		);

		echo '</div>';
	}

	/**
	 * One kind of request as a card: its name and whether it is on in the settings, what it is, and either what is
	 * waiting or, for a kind that is on, its own "nothing waiting" line. A kind that is off and has nothing waiting
	 * has no such line.
	 *
	 * @param string   $id      Id of the heading.
	 * @param string   $title   The kind's name.
	 * @param bool     $on      Whether it is switched on.
	 * @param string   $text    What it is, already escaped.
	 * @param WP_Post[] $posts  What is waiting.
	 * @param callable $table   Prints the table of what is waiting.
	 * @param string   $nothing The "nothing waiting" line.
	 */
	private static function render_kind( string $id, string $title, bool $on, string $text, array $posts, callable $table, string $nothing ): void {
		echo '<section class="card kind' . ( $on ? '' : ' is-off' ) . '" aria-labelledby="' . esc_attr( $id ) . '">';
		echo '<div class="card-head"><h2 id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</h2>';
		echo $on
			? '<span class="badge ok">' . esc_html__( 'On', 'spoko-content-mcp' ) . '</span>'
			: '<span class="badge outline">' . esc_html__( 'Off in the settings', 'spoko-content-mcp' ) . '</span>';
		echo '</div><div class="card-body"><p>' . $text . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		if ( $posts ) {
			$table( $posts );
		} elseif ( $on ) {
			echo Spoko_Content_MCP_Settings::empty_state( __( 'Nothing waiting', 'spoko-content-mcp' ), esc_html( $nothing ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}
		echo '</div></section>';
	}

	/**
	 * The line under the title: the plugin the page belongs to and, for a person who can open the settings, a link
	 * to them; everybody else is told who sets this.
	 */
	private static function render_lede(): void {
		echo '<p class="lede">';
		if ( current_user_can( 'manage_options' ) ) {
			$link = '<a href="' . esc_url( admin_url( 'options-general.php?page=' . Spoko_Content_MCP_Settings::PAGE ) ) . '">' . esc_html__( 'Settings → Spoko Content Editor', 'spoko-content-mcp' ) . '</a>';
			echo wp_kses(
				sprintf(
					/* translators: 1: plugin name, 2: link to its settings screen */
					__( 'Part of %1$s. What agents may ask for is set in %2$s.', 'spoko-content-mcp' ),
					'<strong>' . esc_html__( 'Spoko Content Editor for MCP', 'spoko-content-mcp' ) . '</strong>',
					$link
				),
				array(
					'strong' => array(),
					'a'      => array( 'href' => array() ),
				)
			);
		} else {
			echo wp_kses(
				sprintf(
					/* translators: %s: plugin name */
					__( 'Part of %s. An administrator sets what agents may ask for.', 'spoko-content-mcp' ),
					'<strong>' . esc_html__( 'Spoko Content Editor for MCP', 'spoko-content-mcp' ) . '</strong>'
				),
				array( 'strong' => array() )
			);
		}
		echo '</p>';
	}

	/**
	 * The table of open publish requests.
	 *
	 * @param WP_Post[] $posts The posts with an open request.
	 */
	public static function render_request_table( array $posts ): void {
		?>
		<div class="table-wrap">
		<table class="table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Title', 'spoko-content-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Requested by', 'spoko-content-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Goes live', 'spoko-content-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Problems', 'spoko-content-mcp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $posts as $post ) :
					$request = Spoko_Content_MCP_Publishing::get_request( $post->ID );
					?>
					<tr>
						<td><a class="user" href="<?php echo esc_url( Spoko_Content_MCP_Publishing::review_url( $post->ID ) ); ?>"><?php echo esc_html( self::title( $post ) ); ?></a></td>
						<td data-label="<?php echo esc_attr__( 'Requested by', 'spoko-content-mcp' ); ?>"><?php echo esc_html( self::by( (int) $request['user'], (int) $request['requested'] ) ); ?></td>
						<td data-label="<?php echo esc_attr__( 'Goes live', 'spoko-content-mcp' ); ?>"><?php echo esc_html( self::goes_live( $request ) ); ?></td>
						<td data-label="<?php echo esc_attr__( 'Problems', 'spoko-content-mcp' ); ?>"><?php echo esc_html( (string) count( $request['links'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
	}

	private static function render_review( int $post_id ): void {
		if ( ! Spoko_Content_MCP_Publishing::can_approve( $post_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to publish this post.', 'spoko-content-mcp' ), 403 );
		}
		$post    = get_post( $post_id );
		$request = $post ? Spoko_Content_MCP_Publishing::get_request( $post_id ) : null;
		echo '<h1>' . esc_html__( 'Review agent request', 'spoko-content-mcp' ) . '</h1>';
		self::render_notice();
		if ( ! $request ) {
			echo '<p>' . esc_html__( 'This post has no publish request.', 'spoko-content-mcp' ) . '</p>';
			return;
		}

		$open    = Spoko_Content_MCP_Publishing::is_open( $request );
		$terms   = static function ( $taxonomy ) use ( $post_id ) {
			$names = wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'names' ) );
			return is_array( $names ) && $names ? implode( ', ', $names ) : '—';
		};
		?>
		<table class="form-table" role="presentation">
			<?php self::render_post_rows( $post ); ?>
			<tr><th scope="row"><?php esc_html_e( 'Slug', 'spoko-content-mcp' ); ?></th><td><code><?php echo esc_html( '' === $post->post_name ? sanitize_title( $post->post_title ) : $post->post_name ); ?></code></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Excerpt', 'spoko-content-mcp' ); ?></th><td><?php echo esc_html( '' === $post->post_excerpt ? '—' : $post->post_excerpt ); ?></td></tr>
			<?php if ( 'post' === $post->post_type ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'Categories', 'spoko-content-mcp' ); ?></th><td><?php echo esc_html( $terms( 'category' ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Tags', 'spoko-content-mcp' ); ?></th><td><?php echo esc_html( $terms( 'post_tag' ) ); ?></td></tr>
			<?php endif; ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Featured image', 'spoko-content-mcp' ); ?></th>
				<td><?php echo has_post_thumbnail( $post ) ? get_the_post_thumbnail( $post, 'thumbnail' ) : '—'; ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Content', 'spoko-content-mcp' ); ?></th>
				<td>
					<a class="button" href="<?php echo esc_url( (string) get_preview_post_link( $post ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'spoko-content-mcp' ); ?></a>
					<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $post_id, 'raw' ) ); ?>"><?php esc_html_e( 'Open in the editor', 'spoko-content-mcp' ); ?></a>
					<?php
					self::render_revisions_link( $post_id );
					self::render_structure( (string) $post->post_content );
					?>
				</td>
			</tr>
			<tr><th scope="row"><?php esc_html_e( 'Requested by', 'spoko-content-mcp' ); ?></th><td><?php echo esc_html( self::by( (int) $request['user'], (int) $request['requested'] ) ); ?></td></tr>
			<?php self::render_note_row( (string) $request['note'] ); ?>
			<tr><th scope="row"><?php esc_html_e( 'Asked for', 'spoko-content-mcp' ); ?></th><td><?php echo esc_html( self::goes_live( $request ) ); ?></td></tr>
		</table>

		<h2><?php esc_html_e( 'Broken links and images', 'spoko-content-mcp' ); ?></h2>
		<?php self::render_links( $post_id, $request['links'] ); ?>

		<?php
		if ( ! $open ) {
			self::render_outcome( $request );
			return;
		}
		$date = '';
		if ( 'publish' === $request['action'] && $request['date_gmt'] && strtotime( $request['date_gmt'] . ' UTC' ) > time() ) {
			$date = get_date_from_gmt( $request['date_gmt'], 'Y-m-d\TH:i' );
		}
		?>
		<?php
		self::render_form_start(
			$post_id,
			array(
				'request_id'  => $request['id'],
				'fingerprint' => Spoko_Content_MCP_Publishing::fingerprint( $post, $request ),
			)
		);
		?>
			<h2><?php esc_html_e( 'Decision', 'spoko-content-mcp' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php if ( 'publish' === $request['action'] ) : ?>
					<tr>
						<th scope="row"><label for="spoko-review-date"><?php esc_html_e( 'Publish on', 'spoko-content-mcp' ); ?></label></th>
						<td>
							<input type="datetime-local" id="spoko-review-date" name="date" value="<?php echo esc_attr( $date ); ?>">
							<p class="description">
								<?php
								printf(
									/* translators: %s: time zone */
									esc_html__( 'Site time (%s). Leave empty to publish now, or pick a later date to schedule.', 'spoko-content-mcp' ),
									esc_html( wp_timezone_string() )
								);
								?>
							</p>
						</td>
					</tr>
				<?php endif; ?>
				<?php self::render_comment_row( __( 'Used when you send the post back: what to change.', 'spoko-content-mcp' ) ); ?>
			</table>
			<p class="submit">
				<button type="submit" name="decision" value="approve" class="button button-primary">
					<?php
					if ( 'unschedule' === $request['action'] ) {
						esc_html_e( 'Approve: back to draft', 'spoko-content-mcp' );
					} else {
						esc_html_e( 'Approve and publish', 'spoko-content-mcp' );
					}
					?>
				</button>
				<button type="submit" name="decision" value="send_back" class="button"><?php esc_html_e( 'Send back', 'spoko-content-mcp' ); ?></button>
				<button type="submit" name="decision" value="recheck" class="button-link"><?php esc_html_e( 'Check links again', 'spoko-content-mcp' ); ?></button>
			</p>
		</form>
		<?php
	}

	/**
	 * The table of edits to live posts held for approval.
	 *
	 * @param WP_Post[] $posts The posts with a held edit.
	 */
	public static function render_held_table( array $posts ): void {
		?>
		<div class="table-wrap">
		<table class="table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Title', 'spoko-content-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Proposed by', 'spoko-content-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'State', 'spoko-content-mcp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $posts as $post ) :
					$record = Spoko_Content_MCP_Held::get( $post->ID );
					if ( ! $record ) {
						continue;
					}
					?>
					<tr>
						<td><a class="user" href="<?php echo esc_url( Spoko_Content_MCP_Held::review_url( $post->ID ) ); ?>"><?php echo esc_html( self::title( $post ) ); ?></a></td>
						<td data-label="<?php echo esc_attr__( 'Proposed by', 'spoko-content-mcp' ); ?>"><?php echo esc_html( self::by( $record['author'], $record['updated'] ) ); ?></td>
						<td data-label="<?php echo esc_attr__( 'State', 'spoko-content-mcp' ); ?>"><?php echo esc_html( self::held_state( $record, Spoko_Content_MCP_Held::live_changed( $post, $record ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
	}

	/**
	 * One held edit: what it changes against the published post, and the decision form.
	 */
	private static function render_held_review( int $post_id ): void {
		if ( ! Spoko_Content_MCP_Held::can_approve( $post_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit this post.', 'spoko-content-mcp' ), 403 );
		}
		$post   = get_post( $post_id );
		$record = $post ? Spoko_Content_MCP_Held::get( $post_id ) : null;
		echo '<h1>' . esc_html__( 'Review agent edit', 'spoko-content-mcp' ) . '</h1>';
		self::render_notice();
		if ( ! $record ) {
			echo '<p>' . esc_html__( 'This post has no edit waiting for approval.', 'spoko-content-mcp' ) . '</p>';
			return;
		}
		$changed = Spoko_Content_MCP_Held::live_changed( $post, $record );
		if ( Spoko_Content_MCP_Fields::seo_missing( $record['fields'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'This edit changes SEO fields, but the SEO plugin is not active. Turn it on before you approve, or send the edit back.', 'spoko-content-mcp' ) . '</p></div>';
		}
		?>
		<p><?php esc_html_e( 'An AI agent proposed this change to a published post. The published post stays as it is until you approve the change here.', 'spoko-content-mcp' ); ?></p>
		<table class="form-table" role="presentation">
			<?php self::render_post_rows( $post ); ?>
			<tr><th scope="row"><?php esc_html_e( 'Proposed by', 'spoko-content-mcp' ); ?></th><td><?php echo esc_html( self::by( $record['author'], $record['created'] ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Last change', 'spoko-content-mcp' ); ?></th><td><?php echo esc_html( self::by( $record['updated_by'], $record['updated'] ) ); ?></td></tr>
			<?php self::render_note_row( (string) $record['note'] ); ?>
			<tr><th scope="row"><?php esc_html_e( 'State', 'spoko-content-mcp' ); ?></th><td><?php echo esc_html( self::held_state( $record, $changed ) ); ?></td></tr>
			<?php if ( array_key_exists( 'thumbnail', $record ) ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Featured image', 'spoko-content-mcp' ); ?></th>
					<td>
						<?php echo has_post_thumbnail( $post ) ? get_the_post_thumbnail( $post, 'thumbnail' ) : '—'; ?>
						&rarr;
						<?php echo $record['thumbnail'] ? wp_get_attachment_image( (int) $record['thumbnail'], 'thumbnail' ) : esc_html__( '(removed)', 'spoko-content-mcp' ); ?>
					</td>
				</tr>
			<?php endif; ?>
			<?php self::render_field_rows( $post, $record['fields'] ); ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Content', 'spoko-content-mcp' ); ?></th>
				<td>
					<a class="button" href="<?php echo esc_url( Spoko_Content_MCP_Held::preview_link( $post, $record ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview the edit', 'spoko-content-mcp' ); ?></a>
					<a class="button" href="<?php echo esc_url( (string) get_permalink( $post ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View the published post', 'spoko-content-mcp' ); ?></a>
					<?php
					self::render_revisions_link( $post_id );
					self::render_structure( (string) $record['content'] );
					?>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Changes to the content', 'spoko-content-mcp' ); ?></h2>
		<?php
		$diff = wp_text_diff(
			(string) $post->post_content,
			(string) $record['content'],
			array(
				// wp_text_diff() prints these as they are.
				'title_left'  => esc_html__( 'Published', 'spoko-content-mcp' ),
				'title_right' => esc_html__( 'Held edit', 'spoko-content-mcp' ),
			)
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_text_diff() escapes both texts; the titles are escaped above.
		echo '' === $diff ? '<p>' . esc_html__( 'No change to the content.', 'spoko-content-mcp' ) . '</p>' : $diff;

		if ( $changed ) {
			echo '<div class="notice notice-warning inline"><p>';
			echo esc_html(
				sprintf(
					/* translators: %s: user and time */
					__( 'The published post changed after the agent started this edit (last saved by %s). Approving replaces those changes; Compare revisions shows them.', 'spoko-content-mcp' ),
					self::by( (int) get_post_meta( $post_id, '_edit_last', true ), (int) strtotime( $post->post_modified_gmt . ' UTC' ) )
				)
			);
			echo '</p></div>';
		}
		?>
		<?php
		self::render_form_start(
			$post_id,
			array(
				'kind'        => 'edit',
				'record_id'   => (string) $record['id'],
				'fingerprint' => Spoko_Content_MCP_Held::fingerprint( $post, $record ),
			)
		);
		?>
			<h2><?php esc_html_e( 'Decision', 'spoko-content-mcp' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php if ( $changed ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Changes made since', 'spoko-content-mcp' ); ?></th>
						<td><label><input type="checkbox" name="replace_live" value="1"> <?php esc_html_e( 'Replace the changes made to the published post since this edit started', 'spoko-content-mcp' ); ?></label></td>
					</tr>
				<?php endif; ?>
				<?php self::render_comment_row( __( 'Used when you send the edit back: what to change.', 'spoko-content-mcp' ) ); ?>
			</table>
			<p class="submit">
				<button type="submit" name="decision" value="apply" class="button button-primary"><?php esc_html_e( 'Approve and apply', 'spoko-content-mcp' ); ?></button>
				<button type="submit" name="decision" value="send_back" class="button"><?php esc_html_e( 'Send back', 'spoko-content-mcp' ); ?></button>
				<button type="submit" name="decision" value="discard" class="button-link button-link-delete"><?php esc_html_e( 'Discard the edit', 'spoko-content-mcp' ); ?></button>
			</p>
		</form>
		<?php
	}

	/**
	 * A row for every title, excerpt or SEO field the held edit changes: what is published and what is proposed.
	 *
	 * @param WP_Post               $post   The post as it is published.
	 * @param array<string, string> $fields The held fields (fields.php).
	 */
	private static function render_field_rows( $post, array $fields ): void {
		$published = Spoko_Content_MCP_Fields::stored( $post, array_keys( $fields ) );
		foreach ( $fields as $name => $value ) {
			?>
			<tr>
				<th scope="row">
					<?php
					/* translators: %s: field name, e.g. "SEO title" */
					echo esc_html( sprintf( __( 'New: %s', 'spoko-content-mcp' ), Spoko_Content_MCP_Fields::label( $name ) ) );
					?>
				</th>
				<td>
					<p><?php esc_html_e( 'Published:', 'spoko-content-mcp' ); ?> <?php echo esc_html( '' === $published[ $name ] ? __( '(empty)', 'spoko-content-mcp' ) : $published[ $name ] ); ?></p>
					<p><?php esc_html_e( 'Proposed:', 'spoko-content-mcp' ); ?> <strong><?php echo esc_html( '' === $value ? __( '(empty)', 'spoko-content-mcp' ) : $value ); ?></strong></p>
				</td>
			</tr>
			<?php
		}
	}

	/**
	 * "Waiting", "Sent back" or "Published post changed since" for a held edit.
	 *
	 * @param array $record  The held edit.
	 * @param bool  $changed Whether the live post changed since it started (Spoko_Content_MCP_Held::live_changed()).
	 */
	private static function held_state( array $record, bool $changed ): string {
		if ( $changed ) {
			return __( 'Waiting; the published post changed since', 'spoko-content-mcp' );
		}
		if ( 'sent_back' === $record['review']['state'] ) {
			return __( 'Sent back', 'spoko-content-mcp' ) . ( '' === $record['review']['comment'] ? '' : ': ' . $record['review']['comment'] );
		}
		return __( 'Waiting for approval', 'spoko-content-mcp' );
	}

	/**
	 * The Title and Status rows of a review page.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function render_post_rows( $post ): void {
		?>
		<tr><th scope="row"><?php esc_html_e( 'Title', 'spoko-content-mcp' ); ?></th><td><strong><?php echo esc_html( $post->post_title ); ?></strong></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Status', 'spoko-content-mcp' ); ?></th><td><?php echo esc_html( self::status_label( $post->post_status ) ); ?></td></tr>
		<?php
	}

	private static function render_note_row( string $note ): void {
		?>
		<tr><th scope="row"><?php esc_html_e( 'Agent note', 'spoko-content-mcp' ); ?></th><td><?php echo '' === $note ? '—' : nl2br( esc_html( $note ) ); ?></td></tr>
		<?php
	}

	/**
	 * The block structure check of the content the person would approve.
	 */
	private static function render_structure( string $content ): void {
		$problem = Spoko_Content_MCP::find_problems( $content );
		echo '<p class="description">' . ( $problem ? esc_html( __( 'Broken block structure:', 'spoko-content-mcp' ) . ' ' . implode( ' | ', $problem ) ) : esc_html__( 'Block structure: no problems.', 'spoko-content-mcp' ) ) . '</p>';
	}

	/**
	 * Opens the decision form: its nonce, the admin-post action, the post and the hidden fields.
	 *
	 * @param int   $post_id Post.
	 * @param array $hidden  Hidden field name => value.
	 */
	private static function render_form_start( int $post_id, array $hidden ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION . '_' . $post_id );
		$fields = array(
			'action' => self::ACTION,
			'post'   => (string) $post_id,
		) + $hidden;
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
	}

	/**
	 * The "Comment for the agent" row of a decision form.
	 *
	 * @param string $description What the comment is for (translated).
	 */
	private static function render_comment_row( string $description ): void {
		?>
		<tr>
			<th scope="row"><label for="spoko-review-comment"><?php esc_html_e( 'Comment for the agent', 'spoko-content-mcp' ); ?></label></th>
			<td>
				<textarea id="spoko-review-comment" name="comment" rows="3" cols="60" maxlength="1000"></textarea>
				<p class="description"><?php echo esc_html( $description ); ?></p>
			</td>
		</tr>
		<?php
	}

	private static function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, a known code.
		$code = isset( $_GET['spoko_review'] ) ? sanitize_key( $_GET['spoko_review'] ) : '';
		if ( '' === $code ) {
			return;
		}
		// Only known texts: the URL cannot put words on this page.
		list( $type, $message ) = self::MESSAGES[ $code ] ?? array( 'error', 'Nothing was changed (' . $code . ').' );
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $type ), esc_html( $message ) );
	}

	/**
	 * @param int     $post_id Post.
	 * @param array[] $links   Findings stored with the request.
	 */
	private static function render_links( int $post_id, array $links ): void {
		if ( ! $links ) {
			echo '<p>' . esc_html__( 'None found.', 'spoko-content-mcp' ) . '</p>';
			return;
		}
		$edit = (string) get_edit_post_link( $post_id, 'raw' );
		?>
		<table class="widefat striped" style="max-width:60rem">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Problem', 'spoko-content-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Where', 'spoko-content-mcp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Address', 'spoko-content-mcp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $links as $link ) : ?>
					<tr>
						<td><?php echo esc_html( $link['result'] . ( '' === $link['reason'] ? '' : ' (' . $link['reason'] . ')' ) ); ?></td>
						<td><a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( 'featured_image' === $link['path'] ? __( 'featured image', 'spoko-content-mcp' ) : $link['block'] . ' ' . $link['path'] ); ?></a></td>
						<td>
							<code><?php echo esc_html( $link['url'] ); ?></code>
							<?php if ( ! empty( $link['redirect_to'] ) ) : ?>
								<br><?php esc_html_e( 'moved to', 'spoko-content-mcp' ); ?> <code><?php echo esc_html( $link['redirect_to'] ); ?></code>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * A link to WordPress's revisions screen, which shows the diff against earlier versions.
	 */
	private static function render_revisions_link( int $post_id ): void {
		$revision = Spoko_Content_MCP::latest_revision_id( $post_id );
		if ( $revision ) {
			$url = admin_url( 'revision.php?revision=' . $revision );
			echo ' <a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Compare revisions', 'spoko-content-mcp' ) . '</a>';
		}
	}

	private static function render_outcome( array $request ): void {
		if ( Spoko_Content_MCP_Publishing::expired( $request ) ) {
			echo '<p>' . esc_html__( 'This request has expired. The agent can request publishing again.', 'spoko-content-mcp' ) . '</p>';
			return;
		}
		$who = self::by( (int) ( $request['decided_by'] ?? 0 ), (int) ( $request['decided'] ?? 0 ) );
		if ( 'sent_back' === $request['state'] ) {
			echo '<p>' . esc_html( sprintf( /* translators: %s: user and time */ __( 'Sent back by %s.', 'spoko-content-mcp' ), $who ) ) . '</p>';
			if ( ! empty( $request['comment'] ) ) {
				echo '<blockquote>' . nl2br( esc_html( $request['comment'] ) ) . '</blockquote>';
			}
			return;
		}
		echo '<p>' . esc_html( sprintf( /* translators: %s: user and time */ __( 'Approved by %s.', 'spoko-content-mcp' ), $who ) ) . '</p>';
	}

	private static function goes_live( array $request ): string {
		if ( 'unschedule' === $request['action'] ) {
			return __( 'Take the scheduled post back to draft', 'spoko-content-mcp' );
		}
		if ( ! $request['date_gmt'] ) {
			return __( 'Publish when approved', 'spoko-content-mcp' );
		}
		return sprintf( /* translators: %s: date */ __( 'Schedule for %s', 'spoko-content-mcp' ), self::local_time( $request['date_gmt'] ) );
	}

	/**
	 * "Name, date time" of whoever did something, in the site's formats.
	 */
	private static function by( int $user_id, int $unix ): string {
		return self::user_name( $user_id ) . ', ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $unix );
	}

	private static function local_time( string $gmt ): string {
		return get_date_from_gmt( $gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
	}

	private static function user_name( int $user_id ): string {
		$user = $user_id ? get_userdata( $user_id ) : false;
		return $user ? $user->display_name : __( 'unknown user', 'spoko-content-mcp' );
	}

	/**
	 * The post's title for a list, not escaped.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function title( $post ): string {
		return '' === $post->post_title ? __( '(no title)', 'spoko-content-mcp' ) : $post->post_title;
	}

	private static function status_label( string $status ): string {
		$object = get_post_status_object( $status );
		return $object ? $object->label : $status;
	}
}
