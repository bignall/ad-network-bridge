<?php
/**
 * Keeps the ads in step with their posts: rebuilt when a post or its answer count changes, made
 * when a post goes live, paused while it isn't published, moved to the trash and back with it, and
 * deleted with it.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Ads;

use AdNetworkBridge\Integrations\Integration;
use AdNetworkBridge\Integrations\Integrations;
use AdNetworkBridge\Settings;

final class Sync {

	public static function init(): void {
		// After the post's terms, featured image and meta are saved too (the block editor saves them
		// after save_post).
		add_action( 'wp_after_insert_post', array( self::class, 'onSave' ), 20, 2 );
		add_action( 'wp_update_comment_count', array( self::class, 'onCount' ) );
		add_action( 'trashed_post', array( self::class, 'onTrashed' ) );
		add_action( 'untrashed_post', array( self::class, 'onUntrashed' ) );
		add_action( 'before_delete_post', array( self::class, 'onDelete' ), 10, 2 );

		// New templates, colours or wording, or other ad sizes: rebuild every ad.
		// (The first save adds the option, so it fires add_option_ rather than update_option_.)
		add_action( 'add_option_' . Settings::OPTION, array( Queue::class, 'everything' ) );
		add_action( 'update_option_' . Settings::OPTION, array( Queue::class, 'everything' ) );
		add_action( 'update_option_adn_settings', array( self::class, 'onAdNetworkSettings' ), 10, 2 );
	}

	/**
	 * A post went live (a new question of the day, say): make its ad if the site wants one for each
	 * post, and move the rolling ad on.
	 */
	public static function wentLive( Integration $integration, int $post_id ): void {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		if ( (int) Integrations::setting( $integration, 'each' ) ) {
			Maker::make( $integration, $post );
		} else {
			self::rebuildFor( $integration, $post_id );
		}
		if ( (int) Integrations::setting( $integration, 'today' ) ) {
			Maker::makeToday( $integration );
		}
	}

	/**
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    Post.
	 */
	public static function onSave( int $post_id, \WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$integration = Integrations::forPostType( $post->post_type );
		if ( null !== $integration ) {
			self::rebuildFor( $integration, $post_id );
		}
	}

	/** An answer was added, approved or removed: the ad shows the count. */
	public static function onCount( int $post_id ): void {
		$type        = (string) get_post_type( $post_id );
		$integration = '' !== $type ? Integrations::forPostType( $type ) : null;
		if ( null !== $integration ) {
			self::rebuildFor( $integration, $post_id );
		}
	}

	/** Rebuild a post's ad, and the rolling ad if the post is today's or the one it shows. */
	public static function rebuildFor( Integration $integration, int $post_id ): void {
		$ad = Maker::adFor( $integration, $post_id );
		if ( $ad ) {
			Maker::rebuild( $ad );
		}
		if ( Integrations::hasToday( $integration ) ) {
			$today = Maker::todayAd( $integration );
			if ( $today && ( $integration->today() === $post_id || (int) get_post_meta( $today, Maker::SHOWS, true ) === $post_id ) ) {
				Maker::rebuild( $today );
			}
		}
	}

	public static function onTrashed( int $post_id ): void {
		$ad = self::adOf( $post_id );
		if ( $ad && 'trash' !== get_post_status( $ad ) ) {
			wp_trash_post( $ad );
		}
	}

	public static function onUntrashed( int $post_id ): void {
		$ad = self::adOf( $post_id );
		if ( $ad && 'trash' === get_post_status( $ad ) ) {
			wp_untrash_post( $ad );
		}
	}

	/**
	 * @param int           $post_id Post.
	 * @param \WP_Post|null $post    Post.
	 */
	public static function onDelete( int $post_id, $post = null ): void {
		$ad = self::adOf( $post_id );
		if ( $ad ) {
			wp_delete_post( $ad, true );
		}
	}

	/**
	 * Ad Network's settings changed: if the ad sizes did, rebuild every ad.
	 *
	 * @param mixed $old Old settings.
	 * @param mixed $new New settings.
	 */
	public static function onAdNetworkSettings( $old, $new ): void {
		$pick = static fn ( $s ): array => is_array( $s ) ? array( $s['sizes'] ?? null, $s['custom_sizes'] ?? null ) : array();
		if ( $pick( $old ) !== $pick( $new ) ) {
			Queue::everything();
		}
	}

	/** The ad of a post of an active integration, or 0. */
	private static function adOf( int $post_id ): int {
		$type        = (string) get_post_type( $post_id );
		$integration = '' !== $type ? Integrations::forPostType( $type ) : null;
		return null !== $integration ? Maker::adFor( $integration, $post_id ) : 0;
	}
}
