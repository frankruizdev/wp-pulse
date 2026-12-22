<?php
/**
 * PHPUnit bootstrap for WP Pulse standalone unit and integration tests.
 *
 * @package WpPulse\Tests
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}

if ( ! defined( 'WP_PULSE_VERSION' ) ) {
	define( 'WP_PULSE_VERSION', '1.0.0' );
}

if ( ! defined( 'WP_PULSE_PLUGIN_DIR' ) ) {
	define( 'WP_PULSE_PLUGIN_DIR', dirname( __DIR__, 2 ) );
}

if ( ! defined( 'WP_PULSE_PLUGIN_URL' ) ) {
	define( 'WP_PULSE_PLUGIN_URL', 'https://pulse-demo.test/wp-content/plugins/wp-pulse/' );
}

$composerAutoload = dirname( __DIR__, 2 ) . '/vendor/autoload.php';
if ( file_exists( $composerAutoload ) ) {
	require_once $composerAutoload;
} else {
	spl_autoload_register(
		static function ( string $className ): void {
			$map = [
				'WpPulse\\Tests\\' => __DIR__ . '/',
				'WpPulse\\'        => dirname( __DIR__, 2 ) . '/src/',
			];

			foreach ( $map as $prefix => $baseDir ) {
				if ( str_starts_with( $className, $prefix ) ) {
					$relative = substr( $className, strlen( $prefix ) );
					$file     = $baseDir . str_replace( '\\', '/', $relative ) . '.php';
					if ( file_exists( $file ) ) {
						require_once $file;
					}
					return;
				}
			}
		}
	);
}

require_once __DIR__ . '/Stubs/TestState.php';
require_once __DIR__ . '/Stubs/WpHtmlTagProcessorStub.php';
require_once __DIR__ . '/Stubs/WordPressStubs.php';
