<?php
/**
 * On an integration's post screens: an "Ad" box on the edit screen, a "Make ad" row action, and a
 * "Make ads" bulk action for posts that already went live. Recommendation Shelf items have the box
 * as a tab of the item editor, with a field for the ad's own text.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Admin;

use AdNetwork\Ads;
use AdNetworkBridge\Ads\Maker;
use AdNetworkBridge\Ai\AdWriter;
use AdNetworkBridge\App;
use AdNetworkBridge\Integrations\Integration;
use AdNetworkBridge\Integrations\Integrations;
use AdNetworkBridge\Integrations\RecommendationShelf;

final class PostScreens {

	public const ACTION_MAKE  = 'adn_bridge_make';
	public const ACTION_TODAY = 'adn_bridge_today';
	public const BULK         = 'adn_bridge_make_ads';

	private const NONCE = 'adn_bridge_text_nonce';

	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'hookTypes' ) );
		add_action( 'add_meta_boxes', array( self::class, 'addBox' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION_MAKE, array( self::class, 'make' ) );
		add_action( 'admin_post_' . self::ACTION_TODAY, array( self::class, 'makeToday' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'save_post_' . RecommendationShelf::POST_TYPE, array( self::class, 'saveText' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	/** Who may make ads: someone who can edit ads and the post. */
	public static function canMake( int $post_id = 0 ): bool {
		return current_user_can( 'edit_adn_ads' ) && ( 0 === $post_id || current_user_can( 'edit_post', $post_id ) );
	}

	public static function hookTypes(): void {
		// Here rather than in init(), so the tab comes after Affiliate Tools' Images tab (also at 10),
		// and before its Write with AI tab, which is meant to be last (11).
		add_filter( 'bignall_rs_item_tabs', array( self::class, 'addTab' ), 10, 2 );
		foreach ( Integrations::active() as $integration ) {
			$type = $integration->postType();
			add_filter( 'bulk_actions-edit-' . $type, array( self::class, 'bulkActions' ) );
			add_filter( 'handle_bulk_actions-edit-' . $type, array( self::class, 'bulk' ), 10, 3 );
		}
		add_filter( 'post_row_actions', array( self::class, 'rowActions' ), 10, 2 );
	}

	/**
	 * @param array<string, string> $actions Bulk actions.
	 * @return array<string, string>
	 */
	public static function bulkActions( array $actions ): array {
		if ( self::canMake() ) {
			$actions[ self::BULK ] = __( 'Make ads', 'ad-network-bridge' );
		}
		return $actions;
	}

	/**
	 * @param string    $redirect Where to go after.
	 * @param string    $action   The bulk action.
	 * @param list<int> $ids      Posts.
	 */
	public static function bulk( string $redirect, string $action, array $ids ): string {
		if ( self::BULK !== $action || ! self::canMake() ) {
			return $redirect;
		}
		$made    = 0;
		$skipped = 0;
		foreach ( $ids as $id ) {
			$post        = get_post( (int) $id );
			$integration = $post ? Integrations::forPostType( $post->post_type ) : null;
			if ( ! $post || null === $integration || ! self::canMake( (int) $id ) || Maker::adFor( $integration, (int) $id ) ) {
				++$skipped;
				continue;
			}
			is_wp_error( Maker::make( $integration, $post ) ) ? ++$skipped : ++$made;
		}
		return add_query_arg(
			array(
				'adn_bridge_made'    => $made,
				'adn_bridge_skipped' => $skipped,
			),
			$redirect
		);
	}

	/**
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_Post              $post    Post.
	 * @return array<string, string>
	 */
	public static function rowActions( array $actions, \WP_Post $post ): array {
		$integration = Integrations::forPostType( $post->post_type );
		if ( null === $integration || ! self::canMake( (int) $post->ID ) || ! $integration->live( $post ) ) {
			return $actions;
		}
		$ad = Maker::adFor( $integration, (int) $post->ID );
		if ( $ad ) {
			$actions['adn_bridge'] = '<a href="' . esc_url( (string) get_edit_post_link( $ad ) ) . '">' . esc_html__( 'Edit ad', 'ad-network-bridge' ) . '</a>';
		} else {
			$actions['adn_bridge'] = '<a href="' . esc_url( self::makeUrl( (int) $post->ID ) ) . '">' . esc_html__( 'Make ad', 'ad-network-bridge' ) . '</a>';
		}
		return $actions;
	}

	public static function makeUrl( int $post_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION_MAKE . '&post=' . $post_id ), self::ACTION_MAKE . '_' . $post_id );
	}

	public static function todayUrl( Integration $integration ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION_TODAY . '&integration=' . rawurlencode( $integration->id() ) ), self::ACTION_TODAY );
	}

	/**
	 * @param string  $post_type Post type.
	 * @param mixed   $post      Post.
	 */
	public static function addBox( string $post_type, $post = null ): void {
		$integration = Integrations::forPostType( $post_type );
		if ( null === $integration || ! self::canMake() ) {
			return;
		}
		if ( RecommendationShelf::POST_TYPE === $post_type && ! use_block_editor_for_post_type( $post_type ) ) {
			return; // It has a tab instead. (The block editor doesn't show the item tabs.)
		}
		add_meta_box( 'adn-bridge-ad', __( 'Ad', 'ad-network-bridge' ), array( self::class, 'box' ), $post_type, 'side', 'low' );
	}

	/**
	 * Recommendation Shelf's item editor: the Ad tab.
	 *
	 * @param mixed $tabs Extra tabs.
	 * @param mixed $post Item.
	 * @return mixed
	 */
	public static function addTab( $tabs, $post = null ) {
		if ( is_array( $tabs ) && $post instanceof \WP_Post && Integrations::forPostType( $post->post_type ) && self::canMake( (int) $post->ID ) ) {
			$tabs[] = array(
				'id'     => 'adn-bridge-ad',
				'label'  => __( 'Ad', 'ad-network-bridge' ),
				'render' => array( self::class, 'box' ),
			);
		}
		return $tabs;
	}

	/** Scripts and styles for the ad text field. */
	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen || RecommendationShelf::POST_TYPE !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! self::canMake() ) {
			return;
		}
		wp_enqueue_style( 'adn-bridge-item-ad', App::url( 'assets/item-ad.css' ), array(), App::version() );
		if ( ! AdWriter::ready() ) {
			return;
		}
		wp_enqueue_script( 'adn-bridge-item-ad', App::url( 'assets/item-ad.js' ), array( 'wp-api-fetch' ), App::version(), true );
		wp_localize_script(
			'adn-bridge-item-ad',
			'adnBridgeAd',
			array(
				'item' => (int) get_the_ID(),
				'path' => '/' . AdWriter::NS . AdWriter::ROUTE,
				'text' => array(
					'working'   => __( 'Claude is writing…', 'ad-network-bridge' ),
					'done'      => __( 'Done. Change anything you like, then save the item to update its ad.', 'ad-network-bridge' ),
					'note'      => __( 'Claude\'s note:', 'ad-network-bridge' ),
					'failed'    => __( 'Writing failed:', 'ad-network-bridge' ),
					'putBack'   => __( 'What you had is back.', 'ad-network-bridge' ),
					'saveFirst' => __( 'Save the item once (as a draft is fine) before writing with AI.', 'ad-network-bridge' ),
				),
			)
		);
	}

	/** Save an item's ad text. Its ad is rebuilt after this, once the whole item is saved. */
	public static function saveText( int $post_id ): void {
		if ( ! isset( $_POST[ self::NONCE ], $_POST['adn_bridge_text'] ) || ! is_string( $_POST['adn_bridge_text'] ) || ! is_string( $_POST[ self::NONCE ] )
			|| ! wp_verify_nonce( sanitize_key( $_POST[ self::NONCE ] ), 'adn_bridge_text_' . $post_id )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! self::canMake( $post_id ) ) {
			return;
		}
		$text = RecommendationShelf::cleanText( sanitize_textarea_field( wp_unslash( $_POST['adn_bridge_text'] ) ) );
		if ( '' !== $text ) {
			update_post_meta( $post_id, RecommendationShelf::TEXT, wp_slash( $text ) );
		} else {
			delete_post_meta( $post_id, RecommendationShelf::TEXT );
		}
	}

	/** The ad text field, with Write with AI when Affiliate Tools can do it. */
	private static function textField( \WP_Post $post ): void {
		wp_nonce_field( 'adn_bridge_text_' . $post->ID, self::NONCE, false );
		?>
		<label class="adn-bridge-ad__label" for="adn-bridge-text"><?php esc_html_e( 'Ad text', 'ad-network-bridge' ); ?> <span><?php esc_html_e( '(optional)', 'ad-network-bridge' ); ?></span></label>
		<textarea name="adn_bridge_text" id="adn-bridge-text" class="large-text" rows="2" maxlength="<?php echo esc_attr( (string) RecommendationShelf::TEXT_MAX ); ?>" aria-describedby="adn-bridge-text-help"><?php echo esc_textarea( (string) get_post_meta( $post->ID, RecommendationShelf::TEXT, true ) ); ?></textarea>
		<p class="description" id="adn-bridge-text-help">
			<?php
			/* translators: %d: number of characters */
			echo esc_html( sprintf( __( 'Shown in the ad under the item\'s name, instead of the short description. Give people a reason to click, with the best part first: up to about %d characters fits most sizes, and longer text is shortened in the small ones.', 'ad-network-bridge' ), AdWriter::AIM ) );
			?>
		</p>
		<?php
		if ( AdWriter::ready() ) {
			?>
			<p class="adn-bridge-ad__ai">
				<button type="button" class="button adn-bridge-ad__write" aria-describedby="adn-bridge-ai-help"><?php esc_html_e( 'Write with AI', 'ad-network-bridge' ); ?></button>
				<button type="button" class="button-link adn-bridge-ad__undo" hidden><?php esc_html_e( 'Put back what I had', 'ad-network-bridge' ); ?></button>
				<span class="description" id="adn-bridge-ai-help"><?php esc_html_e( 'Works from the item\'s descriptions and your review. Each use costs a little on your Anthropic account.', 'ad-network-bridge' ); ?></span>
			</p>
			<p class="adn-bridge-ad__status" role="status" aria-live="polite"></p>
			<?php
		} elseif ( AdWriter::available() && '' !== AdWriter::settingsUrl() ) {
			echo '<p class="description">' . wp_kses_post(
				sprintf(
					/* translators: %s: link to the AI Writing settings */
					__( 'Add an Anthropic API key under <a href="%s">AI Writing</a> to have this written with AI.', 'ad-network-bridge' ),
					esc_url( AdWriter::settingsUrl() )
				)
			) . '</p>';
		}
	}

	public static function box( \WP_Post $post ): void {
		$integration = Integrations::forPostType( $post->post_type );
		if ( null === $integration ) {
			return;
		}
		if ( RecommendationShelf::POST_TYPE !== $post->post_type ) {
			self::adStatus( $integration, $post );
			return;
		}
		echo '<div class="adn-bridge-ad">';
		self::textField( $post );
		echo '<div class="adn-bridge-ad__made">';
		self::adStatus( $integration, $post );
		echo '</div></div>';
	}

	/** Whether the post has an ad, and the button to make or edit it. */
	private static function adStatus( Integration $integration, \WP_Post $post ): void {
		$ad = Maker::adFor( $integration, (int) $post->ID );
		if ( $ad ) {
			$status = get_post_status_object( (string) get_post_status( $ad ) );
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: ad status, e.g. "Draft", 2: number of sizes */
					_n( 'Its ad is %1$s, in %2$d size.', 'Its ad is %1$s, in %2$d sizes.', count( Ads::creatives( $ad ) ), 'ad-network-bridge' ),
					strtolower( $status ? (string) $status->label : '' ),
					count( Ads::creatives( $ad ) )
				)
			) . '</p>';
			echo '<p><a class="button" href="' . esc_url( (string) get_edit_post_link( $ad ) ) . '">' . esc_html__( 'Edit ad', 'ad-network-bridge' ) . '</a></p>';
			echo '<p class="description">' . esc_html(
				Maker::isPaused( $ad )
					? __( 'The ad is paused because this isn\'t published. It comes back when you publish this again.', 'ad-network-bridge' )
					: __( 'The ad is rebuilt by itself when this changes.', 'ad-network-bridge' )
			) . '</p>';
			return;
		}
		if ( ! $integration->live( $post ) ) {
			echo '<p class="description">' . esc_html__( 'Once this is published, it can have an ad that links to it.', 'ad-network-bridge' ) . '</p>';
			return;
		}
		echo '<p><a class="button" href="' . esc_url( self::makeUrl( (int) $post->ID ) ) . '">' . esc_html__( 'Make ad', 'ad-network-bridge' ) . '</a></p>';
	}

	/** admin-post: make one post's ad. */
	public static function make(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- checked below.
		check_admin_referer( self::ACTION_MAKE . '_' . $post_id );
		if ( ! self::canMake( $post_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to make ads.', 'ad-network-bridge' ), 403 );
		}
		$post        = $post_id ? get_post( $post_id ) : null;
		$integration = $post ? Integrations::forPostType( $post->post_type ) : null;
		$result      = ( $post && $integration ) ? Maker::make( $integration, $post ) : new \WP_Error( 'adn_bridge_unknown', '' );
		self::back( $result );
	}

	/** admin-post: make an integration's rolling ad now. */
	public static function makeToday(): void {
		check_admin_referer( self::ACTION_TODAY );
		if ( ! self::canMake() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to make ads.', 'ad-network-bridge' ), 403 );
		}
		$id          = isset( $_GET['integration'] ) ? sanitize_key( wp_unslash( (string) $_GET['integration'] ) ) : '';
		$integration = Integrations::get( $id );
		$result      = $integration && $integration->active() ? Maker::makeToday( $integration ) : new \WP_Error( 'adn_bridge_unknown', '' );
		self::back( $result );
	}

	public static function notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- Display only.
		if ( isset( $_GET['adn_bridge_made'] ) ) {
			$made    = absint( $_GET['adn_bridge_made'] );
			$skipped = absint( $_GET['adn_bridge_skipped'] ?? 0 );
			/* translators: %d: number of ads */
			$text = sprintf( _n( 'Made %d ad.', 'Made %d ads.', $made, 'ad-network-bridge' ), $made );
			if ( $skipped ) {
				/* translators: %d: number of posts */
				$text .= ' ' . sprintf( _n( 'Skipped %d that already had an ad or isn\'t published.', 'Skipped %d that already had ads or aren\'t published.', $skipped, 'ad-network-bridge' ), $skipped );
			}
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
		}
		if ( isset( $_GET['adn_bridge_error'] ) ) {
			$message = sanitize_text_field( wp_unslash( (string) $_GET['adn_bridge_error'] ) );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( '' !== $message ? $message : __( 'The ad couldn\'t be made.', 'ad-network-bridge' ) ) . '</p></div>';
		}
		// phpcs:enable
	}

	/**
	 * Go back where the request came from, to the ad if one was made.
	 *
	 * @param int|\WP_Error $result The ad, or why there isn't one.
	 */
	private static function back( int|\WP_Error $result ): void {
		if ( is_wp_error( $result ) ) {
			$to = add_query_arg( 'adn_bridge_error', rawurlencode( $result->get_error_message() ), wp_get_referer() ? wp_get_referer() : admin_url() );
		} else {
			$to = add_query_arg( 'adn_bridge_made', 1, (string) get_edit_post_link( $result, 'url' ) );
		}
		wp_safe_redirect( $to );
		exit;
	}
}
