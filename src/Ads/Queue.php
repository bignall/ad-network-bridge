<?php
/**
 * Rebuilds many ads in the background (after the templates or the ad sizes change), a batch at a
 * time, so a site with hundreds of question ads doesn't do them all in one request.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge\Ads;

final class Queue {

	/** Cron hook: one batch. Also runs hourly, in case a batch was missed. */
	public const HOOK = 'adn_bridge_rebuild';

	/** Option: ads still to rebuild. */
	public const OPTION = 'adn_bridge_queue';

	public const BATCH = 25;

	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
	}

	/** Rebuild every ad the Bridge made. */
	public static function everything(): void {
		self::add( Maker::all() );
	}

	/** Rebuild every ad after an update that changes the built-in templates. */
	public static function afterUpdate(): void {
		if ( did_action( 'init' ) ) {
			self::everything();
		} else {
			add_action( 'init', array( self::class, 'everything' ), 50 ); // Once ads are registered.
		}
	}

	/**
	 * @param list<int> $ads Ads to rebuild.
	 */
	public static function add( array $ads ): void {
		$queue = array_values( array_unique( array_merge( self::pending(), array_map( 'intval', $ads ) ) ) );
		update_option( self::OPTION, $queue, false );
		self::schedule();
	}

	/** @return list<int> */
	public static function pending(): array {
		$queue = get_option( self::OPTION, array() );
		return is_array( $queue ) ? array_values( array_map( 'intval', $queue ) ) : array();
	}

	/** Rebuild one batch, and schedule the next if there's more. */
	public static function run(): void {
		$queue = self::pending();
		if ( ! $queue ) {
			return;
		}
		$batch = array_splice( $queue, 0, self::BATCH );
		update_option( self::OPTION, $queue, false );
		foreach ( $batch as $ad ) {
			Maker::rebuild( $ad );
		}
		if ( $queue ) {
			self::schedule();
		}
	}

	private static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) || (int) wp_next_scheduled( self::HOOK ) > time() + 60 ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
	}
}
