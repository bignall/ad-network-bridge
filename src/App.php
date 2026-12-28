<?php
/**
 * Wires the add-on's runtime services once WP Foundation says it's ready and Ad Network is running.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

namespace AdNetworkBridge;

use AdNetworkBridge\Vendor\Bignall\WPFoundation\Plugin;

final class App {

	private static ?self $instance = null;

	private function __construct( public readonly Plugin $plugin ) {}

	/**
	 * Start once Ad Network is ready: it loads first (both start on `plugins_loaded`), but if it
	 * hasn't yet, wait for it.
	 *
	 * @param Plugin $plugin The add-on.
	 */
	public static function start( Plugin $plugin ): void {
		if ( class_exists( '\\AdNetwork\\App' ) && \AdNetwork\App::ready() ) {
			self::boot( $plugin );
		} else {
			add_action( 'adn_ready', static fn () => self::boot( $plugin ) );
		}
	}

	public static function boot( Plugin $plugin ): void {
		if ( null !== self::$instance ) {
			return;
		}
		self::$instance = new self( $plugin );

		load_plugin_textdomain( 'ad-network-bridge', false, dirname( $plugin->basename() ) . '/languages' );

		Ads\Queue::init();
		Ads\Sync::init();
		Ai\AdWriter::init();
		// Integrations are collected on init, after the other plugins have loaded and registered theirs.
		add_action( 'init', array( Integrations\Integrations::class, 'start' ), 30 );

		if ( is_admin() ) {
			Admin\SettingsPage::init( $plugin );
			Admin\PostScreens::init();
		}
	}

	public static function ready(): bool {
		return null !== self::$instance;
	}

	public static function instance(): self {
		if ( null === self::$instance ) {
			throw new \LogicException( 'Ad Network Bridge is not ready yet.' );
		}
		return self::$instance;
	}

	public static function url( string $path = '' ): string {
		return plugins_url( $path, ADN_BRIDGE_FILE );
	}

	public static function version(): string {
		return self::instance()->plugin->currentVersion();
	}
}
