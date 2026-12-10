<?php
/**
 * Unit test bootstrap: Composer autoloader plus Brain Monkey for WordPress functions.
 *
 * @package AdNetworkBridge
 */

declare(strict_types=1);

if ( file_exists( dirname( __DIR__, 2 ) . '/vendor-prefixed/autoload.php' ) ) {
	require_once dirname( __DIR__, 2 ) . '/vendor-prefixed/autoload.php';
}
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// Ad Network itself, for the classes the add-on uses: a checkout next to this one, or ADN_PATH.
$adn = getenv( 'ADN_PATH' ) ? getenv( 'ADN_PATH' ) : dirname( __DIR__, 3 ) . '/ad-network';
if ( ! file_exists( $adn . '/vendor/autoload.php' ) ) {
	fwrite( STDERR, "Ad Network not found at {$adn}. Set ADN_PATH to an Ad Network checkout with composer install run.\n" );
	exit( 1 );
}
if ( file_exists( $adn . '/vendor-prefixed/autoload.php' ) ) {
	require_once $adn . '/vendor-prefixed/autoload.php';
}
require_once $adn . '/vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}
foreach ( array( 'MINUTE_IN_SECONDS' => 60, 'HOUR_IN_SECONDS' => 3600, 'DAY_IN_SECONDS' => 86400, 'WEEK_IN_SECONDS' => 604800 ) as $name => $value ) {
	if ( ! defined( $name ) ) {
		define( $name, $value );
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
	class WP_Error {
		public function __construct( public string $code = '', public string $message = '' ) {}
		public function get_error_code(): string {
			return $this->code;
		}
		public function get_error_message(): string {
			return $this->message;
		}
	}
}
