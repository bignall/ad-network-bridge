<?php
/**
 * The integrations the Bridge knows, and which of them are on.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Integrations;

use AdNetworkBridge\Settings;

final class Integrations {

	/** @var array<string, Integration>|null */
	private static ?array $all = null;

	/** Collect the integrations and let the active ones add their hooks. */
	public static function start(): void {
		foreach ( self::active() as $integration ) {
			$integration->hook();
		}
	}

	/**
	 * Every integration, by id.
	 *
	 * @return array<string, Integration>
	 */
	public static function all(): array {
		if ( null === self::$all ) {
			/**
			 * Integrations the Bridge can turn into ads.
			 *
			 * @param list<Integration> $integrations Integrations.
			 */
			$list = (array) apply_filters( 'adn_bridge_integrations', self::builtIn() );
			$all  = array();
			foreach ( $list as $integration ) {
				if ( $integration instanceof Integration ) {
					$all[ $integration->id() ] = $integration;
				}
			}
			self::$all = $all;
		}
		return self::$all;
	}

	/**
	 * The Bridge's own integrations.
	 *
	 * @return list<Integration>
	 */
	public static function builtIn(): array {
		return array( new PulseQuestion(), new RecommendationShelf() );
	}

	/** @return array<string, Integration> */
	public static function active(): array {
		return array_filter( self::all(), static fn ( Integration $i ): bool => $i->active() );
	}

	public static function get( string $id ): ?Integration {
		return self::all()[ $id ] ?? null;
	}

	/** The active integration for a post type, if any. */
	public static function forPostType( string $post_type ): ?Integration {
		foreach ( self::active() as $integration ) {
			if ( $integration->postType() === $post_type ) {
				return $integration;
			}
		}
		return null;
	}

	/** Whether an integration has a rolling "today" ad. */
	public static function hasToday( Integration $integration ): bool {
		return array_key_exists( 'today', $integration->defaults() );
	}

	/** One of an integration's settings (see Integration::defaults()). */
	public static function setting( Integration $integration, string $key ): string|int {
		$value = Settings::get( $integration->prefix() . '_' . $key );
		if ( null === $value || '' === $value ) {
			$value = $integration->defaults()[ $key ] ?? '';
		}
		return is_int( $value ) ? $value : (string) $value;
	}

	/** Forget the collected list (tests). */
	public static function reset(): void {
		self::$all = null;
	}
}
