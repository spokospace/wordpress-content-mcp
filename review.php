<?php
/**
 * The review page, where a person approves what an agent asked to publish: Posts → Agent requests lists the open
 * requests, and admin.php?page=spoko-content-review&post=<ID> shows one post as it would go live, with Approve and
 * Send back. The decision itself is Spoko_Content_MCP_Publishing::decide(), run under the approver's own rights.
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
	);

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_post' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
	}

	/**
	 * Posts → Agent requests, with a count of the requests the user can approve.
	 */
	public static function menu(): void {
		$count = current_user_can( 'publish_posts' ) ? count( self::open_requests() ) : 0;
		$label = __( 'Agent requests', 'spoko-content-mcp' );
		if ( $count ) {
			$label .= sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count">%1$d</span></span>', $count );
		}
		add_submenu_page( 'edit.php', __( 'Agent requests', 'spoko-content-mcp' ), $label, 'publish_posts', Spoko_Content_MCP_Publishing::REVIEW_PAGE, array( __CLASS__, 'render' ) );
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
		if ( null !== $open ) {
			return $open;
		}
		$posts = get_posts(
			array(
				'post_type'      => Spoko_Content_MCP::post_types(),
				'post_status'    => array( 'draft', 'pending', 'future' ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one indexed meta_key lookup.
				'meta_key'       => Spoko_Content_MCP_Publishing::REQUEST_META,
				'posts_per_page' => 100,
				'orderby'                => 'modified',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'lang'                   => '', // Polylang: every language.
			)
		);
		$open  = array_values(
			array_filter(
				$posts,
				static function ( $post ) {
					return Spoko_Content_MCP_Publishing::is_open( Spoko_Content_MCP_Publishing::get_request( $post->ID ) ) && Spoko_Content_MCP_Publishing::can_approve( $post->ID );
				}
			)
		);
		return $open;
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
		$code = is_wp_error( $outcome ) ? $outcome->get_error_code() : $outcome;
		return add_query_arg( 'spoko_review', rawurlencode( $code ), Spoko_Content_MCP_Publishing::review_url( $post_id ) );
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
		echo '<div class="wrap">';
		if ( $post_id ) {
			self::render_review( $post_id );
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	private static function render_list(): void {
		echo '<h1>' . esc_html__( 'Agent requests', 'spoko-content-mcp' ) . '</h1>';
		echo '<p>' . esc_html__( 'Posts an AI agent prepared and asked to publish. Nothing goes live until someone approves it here.', 'spoko-content-mcp' ) . '</p>';
		$posts = self::open_requests();
		if ( ! $posts ) {
			echo '<p>' . esc_html__( 'No open requests.', 'spoko-content-mcp' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped" style="max-width:60rem">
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
						<td><a href="<?php echo esc_url( Spoko_Content_MCP_Publishing::review_url( $post->ID ) ); ?>"><strong><?php echo esc_html( '' === $post->post_title ? __( '(no title)', 'spoko-content-mcp' ) : $post->post_title ); ?></strong></a></td>
						<td><?php echo esc_html( self::by( (int) $request['user'], (int) $request['requested'] ) ); ?></td>
						<td><?php echo esc_html( self::goes_live( $request ) ); ?></td>
						<td><?php echo esc_html( (string) count( $request['links'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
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
		$problem = Spoko_Content_MCP::find_problems( (string) $post->post_content );
		?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Title', 'spoko-content-mcp' ); ?></th><td><strong><?php echo esc_html( $post->post_title ); ?></strong></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Status', 'spoko-content-mcp' ); ?></th><td><?php echo esc_html( self::status_label( $post->post_status ) ); ?></td></tr>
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
					<?php self::render_revisions_link( $post_id ); ?>
					<p class="description"><?php echo $problem ? esc_html( __( 'Broken block structure:', 'spoko-content-mcp' ) . ' ' . implode( ' | ', $problem ) ) : esc_html__( 'Block structure: no problems.', 'spoko-content-mcp' ); ?></p>
				</td>
			</tr>
			<tr><th scope="row"><?php esc_html_e( 'Requested by', 'spoko-content-mcp' ); ?></th><td><?php echo esc_html( self::by( (int) $request['user'], (int) $request['requested'] ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Agent note', 'spoko-content-mcp' ); ?></th><td><?php echo '' === $request['note'] ? '—' : nl2br( esc_html( $request['note'] ) ); ?></td></tr>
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
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( self::ACTION . '_' . $post_id ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<input type="hidden" name="post" value="<?php echo esc_attr( (string) $post_id ); ?>">
			<input type="hidden" name="request_id" value="<?php echo esc_attr( $request['id'] ); ?>">
			<input type="hidden" name="fingerprint" value="<?php echo esc_attr( Spoko_Content_MCP_Publishing::fingerprint( $post, $request ) ); ?>">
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
				<tr>
					<th scope="row"><label for="spoko-review-comment"><?php esc_html_e( 'Comment for the agent', 'spoko-content-mcp' ); ?></label></th>
					<td>
						<textarea id="spoko-review-comment" name="comment" rows="3" cols="60" maxlength="1000"></textarea>
						<p class="description"><?php esc_html_e( 'Used when you send the post back: what to change.', 'spoko-content-mcp' ); ?></p>
					</td>
				</tr>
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
		$revisions = wp_get_post_revisions( $post_id, array( 'posts_per_page' => 1 ) );
		if ( $revisions ) {
			$url = admin_url( 'revision.php?revision=' . (int) array_key_first( $revisions ) );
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

	private static function status_label( string $status ): string {
		$object = get_post_status_object( $status );
		return $object ? $object->label : $status;
	}
}
