<?php
/**
 * Makes and rebuilds the Ad Network ads for an integration's posts.
 *
 * Each post gets one ad, with one HTML version for each turned-on ad size that a layout suits. An
 * integration with a "today" post also gets one rolling ad, rebuilt for whichever post is today's.
 *
 * Versions keep the same id for the same size (see versionId()), so rebuilding keeps their view and
 * click counts. The ids the Bridge made are kept on the ad, and only those are ever replaced or
 * removed: versions added by hand in Ad Network are left alone.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Ads;

use AdNetwork\Ads;
use AdNetwork\Members;
use AdNetwork\Sizes;
use AdNetworkBridge\Integrations\Integration;
use AdNetworkBridge\Integrations\Integrations;
use AdNetworkBridge\Settings;
use AdNetworkBridge\Templates\Fit;
use AdNetworkBridge\Templates\Layouts;
use AdNetworkBridge\Templates\Renderer;

final class Maker {

	/** On an ad: where it comes from, "{integration}:{post id}" or "{integration}:today". */
	public const SOURCE = '_adn_bridge_source';

	/** On an ad: ids of the versions the Bridge made. */
	public const OWNED = '_adn_bridge_versions';

	/** On a post: its ad. */
	public const AD = '_adn_bridge_ad';

	/** On an ad the Bridge paused, because its post isn't published: the status it had. */
	public const PAUSED = '_adn_bridge_paused';

	/** On a rolling ad: the post it shows. */
	public const SHOWS = '_adn_bridge_shows';

	public const TODAY = 'today';

	public static function source( Integration $integration, int|string $post ): string {
		return $integration->id() . ':' . $post;
	}

	/**
	 * An ad's source, split.
	 *
	 * @return array{integration: string, post: string}|null
	 */
	public static function parseSource( string $source ): ?array {
		if ( ! preg_match( '/^([a-z0-9_\-]+):(\d+|' . self::TODAY . ')$/', $source, $m ) ) {
			return null;
		}
		return array(
			'integration' => $m[1],
			'post'        => $m[2],
		);
	}

	/** The ad made from a source (in any status, the trash included), or 0. */
	public static function find( string $source ): int {
		$ids = get_posts(
			array(
				'post_type'        => Ads::POST_TYPE,
				'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' ),
				'numberposts'      => 1,
				'fields'           => 'ids',
				'suppress_filters' => true,
				'meta_key'         => self::SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'       => $source,      // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/** A post's ad, or 0. */
	public static function adFor( Integration $integration, int $post_id ): int {
		$source = self::source( $integration, $post_id );
		$ad     = (int) get_post_meta( $post_id, self::AD, true );
		if ( $ad && get_post_meta( $ad, self::SOURCE, true ) === $source && get_post_type( $ad ) === Ads::POST_TYPE ) {
			return $ad;
		}
		$ad = self::find( $source );
		if ( $ad ) {
			update_post_meta( $post_id, self::AD, $ad );
		}
		return $ad;
	}

	public static function todayAd( Integration $integration ): int {
		return self::find( self::source( $integration, self::TODAY ) );
	}

	/**
	 * Every ad the Bridge made.
	 *
	 * @return list<int>
	 */
	public static function all(): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'        => Ads::POST_TYPE,
					'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
					'numberposts'      => -1,
					'fields'           => 'ids',
					'suppress_filters' => true,
					'meta_key'         => self::SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			)
		);
	}

	/** The id a size's version always has, so a rebuilt version keeps its counts. */
	public static function versionId( string $size ): string {
		return 'br' . substr( md5( $size ), 0, 10 );
	}

	/**
	 * Sizes the ads are made in: the turned-on sizes that a layout suits.
	 *
	 * @return array<string, array{width: int, height: int, format: string, layout: string}>
	 */
	public static function sizes(): array {
		$out = array();
		foreach ( Sizes::enabled() as $key => $size ) {
			$layout = Layouts::forSize( $size );
			if ( null !== $layout ) {
				$out[ $key ] = array(
					'width'  => (int) $size['width'],
					'height' => (int) $size['height'],
					'format' => (string) $size['format'],
					'layout' => $layout,
				);
			}
		}
		return $out;
	}

	/**
	 * Everything the templates show for a post: the integration's values plus the label above the
	 * title, the button text and the source line.
	 *
	 * @return array<string, string>
	 */
	public static function values( Integration $integration, \WP_Post $post, bool $today ): array {
		$values = $integration->values( $post );
		$site   = Settings::siteName();

		$values['kicker']      = $today
			? (string) Integrations::setting( $integration, 'today_label' )
			: ( '' !== ( $values['category'] ?? '' ) ? $values['category'] : ( $values['kicker'] ?? $integration->label() ) );
		$values['mark']        = $values['mark'] ?? '?';
		$values['fit']         = 'contain' === ( $values['fit'] ?? '' ) ? 'contain' : 'cover';
		$values['button']      = (string) Integrations::setting( $integration, 'button' );
		$values['button_long'] = (string) Integrations::setting( $integration, 'button_long' );
		$values['site']        = $site;
		$values['source']      = str_replace( '{site}', $site, (string) Integrations::setting( $integration, 'source' ) );
		return $values;
	}

	/**
	 * The HTML versions for a post, one per size.
	 *
	 * @param array<string, string> $values See values().
	 * @return list<array{id: string, size: string, type: string, html: string}>
	 */
	public static function build( array $values ): array {
		$colors = array(
			'accent' => (string) Settings::get( 'color_button' ),
			'panel'  => (string) Settings::get( 'color_panel' ),
			'label'  => (string) Settings::get( 'color_label' ),
		);
		// Ad Network's "open ads in a new tab" (image ads get it when shown; HTML ads carry it).
		$new_tab = (bool) \AdNetwork\Settings::get( 'new_tab' );
		$title   = (string) ( $values['title'] ?? '' );
		$image   = '' !== ( $values['image'] ?? '' );
		$thumb   = '' !== ( $values['thumb'] ?? '' );
		$out     = array();
		foreach ( self::sizes() as $key => $size ) {
			// The description, or in a banner, which has no other place for it, e.g. "At Chewy".
			$blurb = (string) ( $values['short'] ?? '' );
			if ( '' === trim( $blurb ) && str_starts_with( $size['layout'], 'banner' ) ) {
				$blurb = (string) ( $values['meta'] ?? '' );
			}
			$measure = Layouts::measure( $size['layout'], $size['width'], $size['height'], $image, $title, $thumb, $blurb );
			$values['blurb'] = $measure['blurb_lines'] ? Fit::trim( $blurb, $measure['blurb_chars'], $measure['blurb_lines'] ) : '';

			// The widest banners have room for the longer button text, unless it's very long.
			$long             = (string) ( $values['button_long'] ?? '' );
			$values['banner'] = $measure['foot_full'] && '' !== $long && mb_strlen( $long ) <= 22 ? $long : (string) ( $values['button'] ?? '' );

			$out[] = array(
				'id'   => self::versionId( $key ),
				'size' => $key,
				'type' => Ads::TYPE_HTML,
				'html' => Renderer::render( Settings::template( $size['layout'] ), $values, $measure, $colors, $new_tab ),
			);
		}
		return $out;
	}

	/**
	 * Put newly built versions into an ad's versions: the Bridge's own are replaced (same id) or
	 * added, those of sizes no longer built are removed, and the rest are kept where they are.
	 *
	 * @param list<array<string, mixed>> $existing The ad's versions now.
	 * @param list<string>               $owned    Ids of the versions the Bridge made.
	 * @param list<array<string, mixed>> $built    The new versions.
	 * @return array{creatives: list<array<string, mixed>>, owned: list<string>}
	 */
	public static function merge( array $existing, array $owned, array $built ): array {
		$by_id = array();
		foreach ( $built as $row ) {
			$by_id[ (string) $row['id'] ] = $row;
		}
		$out = array();
		foreach ( $existing as $row ) {
			$id = (string) ( $row['id'] ?? '' );
			if ( isset( $by_id[ $id ] ) ) {
				// Ours, rebuilt in place. (Also takes back a version whose id matches, which only ours have.)
				$out[] = $by_id[ $id ];
				unset( $by_id[ $id ] );
			} elseif ( ! in_array( $id, $owned, true ) ) {
				$out[] = $row; // Added by hand.
			}
		}
		foreach ( $by_id as $row ) {
			$out[] = $row;
		}
		return array(
			'creatives' => array_slice( $out, 0, Ads::MAX_SIZES ),
			'owned'     => array_values( array_map( static fn ( array $row ): string => (string) $row['id'], $built ) ),
		);
	}

	/**
	 * Make a post's ad, or rebuild it if it has one.
	 *
	 * @return int|\WP_Error The ad.
	 */
	public static function make( Integration $integration, \WP_Post $post ): int|\WP_Error {
		if ( ! $integration->live( $post ) ) {
			return new \WP_Error( 'adn_bridge_not_live', __( 'Only published posts can have an ad, since the ad links to them.', 'ad-network-bridge' ) );
		}
		$existing = self::adFor( $integration, (int) $post->ID );
		if ( $existing ) {
			self::rebuild( $existing );
			return $existing;
		}

		$values = self::values( $integration, $post, false );
		/* translators: 1: integration, e.g. "Pulse Question", 2: the post's title */
		$title = sprintf( __( '%1$s: %2$s', 'ad-network-bridge' ), $integration->label(), $values['title'] );
		$names = array_merge( array( (string) Integrations::setting( $integration, 'category' ) ), $integration->categories( $post ) );

		$ad = self::create( $integration, self::source( $integration, (int) $post->ID ), $title, $values, $names, (int) $post->post_author );
		if ( ! is_wp_error( $ad ) ) {
			update_post_meta( (int) $post->ID, self::AD, $ad );
		}
		return $ad;
	}

	/**
	 * Make the rolling ad for today's post, or rebuild it if there is one.
	 *
	 * @return int|\WP_Error The ad.
	 */
	public static function makeToday( Integration $integration ): int|\WP_Error {
		$existing = self::todayAd( $integration );
		if ( $existing ) {
			self::rebuild( $existing );
			return $existing;
		}
		$today = $integration->today();
		$post  = $today > 0 ? get_post( $today ) : null;
		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error( 'adn_bridge_no_today', __( 'There\'s no post of the day yet.', 'ad-network-bridge' ) );
		}
		$values = self::values( $integration, $post, true );
		/* translators: 1: integration, e.g. "Pulse Question", 2: e.g. "Today's question" */
		$title = sprintf( __( '%1$s: %2$s', 'ad-network-bridge' ), $integration->label(), $values['kicker'] );
		$names = array( (string) Integrations::setting( $integration, 'category' ) );
		$ad    = self::create( $integration, self::source( $integration, self::TODAY ), $title, $values, $names, (int) $post->post_author );
		if ( ! is_wp_error( $ad ) ) {
			update_post_meta( $ad, self::SHOWS, $today );
		}
		return $ad;
	}

	/**
	 * Rebuild an ad the Bridge made, from its post as it is now. When the post is gone or not
	 * published the ad is paused instead, since it links there, and it resumes once the post is back.
	 *
	 * @return bool Whether the ad changed.
	 */
	public static function rebuild( int $ad_id ): bool {
		$source = self::parseSource( (string) get_post_meta( $ad_id, self::SOURCE, true ) );
		if ( null === $source ) {
			return false;
		}
		$integration = Integrations::get( $source['integration'] );
		if ( null === $integration || ! $integration->active() ) {
			return false;
		}
		$today   = self::TODAY === $source['post'];
		$post_id = $today ? $integration->today() : (int) $source['post'];
		// (get_post( 0 ) would be the current global post.)
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof \WP_Post || ! $integration->live( $post ) ) {
			return self::pause( $ad_id );
		}

		$values = self::values( $integration, $post, $today );
		$owned  = array_map( 'strval', (array) get_post_meta( $ad_id, self::OWNED, true ) );
		$before = Ads::creatives( $ad_id );
		$merged = self::merge( $before, $owned, self::build( $values ) );
		$link   = (string) ( $values['link'] ?? '' );

		$changed = false;
		if ( Ads::cleanCreatives( $merged['creatives'] ) !== $before ) {
			Ads::setCreatives( $ad_id, $merged['creatives'] );
			$changed = true;
		}
		if ( $merged['owned'] !== $owned ) {
			update_post_meta( $ad_id, self::OWNED, $merged['owned'] );
		}
		if ( '' !== $link && Ads::meta( $ad_id, 'url' ) !== $link ) {
			Ads::setMeta( $ad_id, 'url', $link );
			$changed = true;
		}
		if ( $today ) {
			update_post_meta( $ad_id, self::SHOWS, $post_id );
		}
		if ( self::resume( $ad_id ) ) {
			$changed = true;
		}
		if ( $changed ) {
			Ads::flushCache();
		}
		return $changed;
	}

	/** Stop showing an ad whose post isn't published, remembering the status it had. */
	private static function pause( int $ad_id ): bool {
		$status = (string) get_post_status( $ad_id );
		if ( ! in_array( $status, array( 'publish', 'future' ), true ) ) {
			return false;
		}
		update_post_meta( $ad_id, self::PAUSED, $status );
		wp_update_post(
			array(
				'ID'          => $ad_id,
				'post_status' => 'draft',
			)
		);
		return true;
	}

	/** Show an ad the Bridge paused again. Ads that are drafts for any other reason stay drafts. */
	private static function resume( int $ad_id ): bool {
		$status = (string) get_post_meta( $ad_id, self::PAUSED, true );
		$now    = (string) get_post_status( $ad_id );
		if ( '' === $status || 'trash' === $now ) {
			return false;
		}
		delete_post_meta( $ad_id, self::PAUSED );
		if ( 'draft' !== $now ) {
			return false; // Published or sent for review by hand meanwhile.
		}
		wp_update_post(
			array(
				'ID'          => $ad_id,
				// A member could have changed the paused ad, so theirs are reviewed again.
				'post_status' => Members::isMember( (int) get_post_field( 'post_author', $ad_id ) ) ? 'pending' : $status,
			)
		);
		return true;
	}

	/** Whether the Bridge paused an ad because its post isn't published. */
	public static function isPaused( int $ad_id ): bool {
		return 'draft' === get_post_status( $ad_id ) && '' !== (string) get_post_meta( $ad_id, self::PAUSED, true );
	}

	/**
	 * Create an ad.
	 *
	 * @param array<string, string> $values     See values().
	 * @param list<string>          $categories Ad category names (made if they don't exist).
	 * @return int|\WP_Error
	 */
	private static function create( Integration $integration, string $source, string $title, array $values, array $categories, int $author ): int|\WP_Error {
		$built = self::build( $values );
		if ( ! $built ) {
			return new \WP_Error( 'adn_bridge_no_sizes', __( 'None of the ad sizes turned on in Ad Network suits these ads. Turn on a banner, rectangle or tall size under Ads → Settings.', 'ad-network-bridge' ) );
		}

		$ad = wp_insert_post(
			array(
				'post_type'   => Ads::POST_TYPE,
				'post_status' => (string) Settings::get( 'new_status' ),
				'post_title'  => $title,
				'post_author' => $author > 0 ? $author : get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $ad ) ) {
			return $ad;
		}
		$ad = (int) $ad;

		update_post_meta( $ad, self::SOURCE, $source );
		update_post_meta( $ad, self::OWNED, array_column( $built, 'id' ) );
		Ads::setCreatives( $ad, $built );
		Ads::setMeta( $ad, 'url', (string) ( $values['link'] ?? '' ) );
		Ads::setMeta( $ad, 'rating', Ads::DEFAULT_RATING );
		self::setCategories( $ad, $categories );
		Ads::flushCache();

		/**
		 * An ad was made from an integration's post.
		 *
		 * @param int         $ad          The ad.
		 * @param string      $source      Its source, e.g. "pulse_question:12" or "pulse_question:today".
		 * @param Integration $integration The integration.
		 */
		do_action( 'adn_bridge_ad_made', $ad, $source, $integration );
		return $ad;
	}

	/**
	 * Put an ad in categories by name, making the ones that don't exist.
	 *
	 * @param list<string> $names Category names.
	 */
	private static function setCategories( int $ad, array $names ): void {
		$ids = array();
		foreach ( array_unique( array_filter( array_map( 'trim', $names ) ) ) as $name ) {
			$term = term_exists( $name, Ads::TAXONOMY );
			if ( ! $term ) {
				$term = wp_insert_term( $name, Ads::TAXONOMY );
			}
			if ( is_array( $term ) && isset( $term['term_id'] ) ) {
				$ids[] = (int) $term['term_id'];
			}
		}
		if ( $ids ) {
			wp_set_object_terms( $ad, $ids, Ads::TAXONOMY );
		}
	}
}
