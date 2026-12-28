<?php
/**
 * Plugin definition: lifecycle handled by WP Foundation.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge;

use AdNetworkBridge\Vendor\Bignall\WPFoundation\Plugin;

final class Bootstrap {

	public const PREFIX = 'adn_bridge';

	/** The oldest Ad Network the add-on works with. */
	public const NEEDS_AD_NETWORK = '0.26.0';

	public static function plugin( string $file ): Plugin {
		return Plugin::create( $file, self::PREFIX )
			->requires( php: '8.1', wp: '6.4', extensions: array( 'json', 'mbstring' ) )
			->requirement( array( self::class, 'adNetworkMissing' ) )
			->settings( Settings::store() )
			// Rebuilds that didn't fit in the request that asked for them (see Ads\Queue).
			->cron( Ads\Queue::HOOK, 'hourly' )
			// Ads show the short description where there's room.
			->migration( '0.3.0', array( Ads\Queue::class, 'afterUpdate' ) )
			->deleteDataOnUninstall( static fn (): bool => (bool) Settings::get( 'remove_data' ) )
			->onReady( static fn ( Plugin $plugin ) => App::start( $plugin ) );
	}

	/**
	 * Why the add-on can't run, or null when Ad Network is active and new enough. In English only:
	 * this runs while plugins load, before translations can.
	 *
	 * @internal A WP Foundation requirement.
	 */
	public static function adNetworkMissing(): ?string {
		$version = self::adNetworkVersion();
		if ( null === $version ) {
			return 'Ad Network Bridge needs the Ad Network plugin. Install and activate Ad Network first.';
		}
		if ( version_compare( $version, self::NEEDS_AD_NETWORK, '<' ) ) {
			return sprintf( 'Ad Network Bridge needs Ad Network %1$s or later (this site has %2$s). Update Ad Network.', self::NEEDS_AD_NETWORK, $version );
		}
		return null;
	}

	/** The active Ad Network's version, or null when it isn't active. */
	public static function adNetworkVersion(): ?string {
		if ( ! defined( 'ADN_FILE' ) || ! function_exists( 'get_file_data' ) ) {
			return null;
		}
		$data = get_file_data( (string) constant( 'ADN_FILE' ), array( 'Version' => 'Version' ) );
		return '' !== (string) $data['Version'] ? (string) $data['Version'] : null;
	}
}
