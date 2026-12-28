<?php
/**
 * Plugin Name:       Ad Network Bridge
 * Description:       Turns content from your other plugins into Ad Network ads. Pulse Question questions and Recommendation Shelf items become HTML ads built from templates, plus a rolling "today's question" ad.
 * Version:           0.2.2
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  ad-network
 * Author:            RB Creative Solutions
 * Author URI:        https://rbcreativesolutions.net
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ad-network-bridge
 *
 * @package AdNetworkBridge
 */

defined( 'ABSPATH' ) || exit;

// Keep this file PHP 5.6-compatible so old hosts get a notice instead of a parse error.
if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Ad Network Bridge requires PHP 8.1 or newer.', 'ad-network-bridge' ) . '</p></div>';
		}
	);
	return;
}

if ( ! file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Ad Network Bridge is missing its dependencies. Run "composer install" in the plugin folder, or install a release zip.', 'ad-network-bridge' ) . '</p></div>';
		}
	);
	return;
}

if ( file_exists( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	require_once __DIR__ . '/vendor-prefixed/autoload.php';
}
require_once __DIR__ . '/vendor/autoload.php';

define( 'ADN_BRIDGE_FILE', __FILE__ );

AdNetworkBridge\Bootstrap::plugin( __FILE__ )->boot();
