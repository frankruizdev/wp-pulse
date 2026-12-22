<?php
/**
 * Plugin Name:       WP Pulse
 * Plugin URI:        https://github.com/frankruizdev/wp-pulse
 * Description:       Lean editorial health, accessibility (WCAG 2.1 AA), SEO, and Core Web Vitals audit engine for WordPress with Gutenberg Sidebar, Interactivity API block, Abilities API, and WordPress 7.0 Core AI Client integration.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Author:            WP Pulse Contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-pulse
 *
 * @package WpPulse
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

define( 'WP_PULSE_VERSION', '1.0.0' );
define( 'WP_PULSE_PLUGIN_FILE', __FILE__ );
define( 'WP_PULSE_PLUGIN_DIR', __DIR__ );
define( 'WP_PULSE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '8.2.0', '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'WP Pulse requires PHP 8.2 or higher. Please upgrade your PHP version to activate WP Pulse.', 'wp-pulse' )
			);
		}
	);
	return;
}

$wp_pulse_composer_autoload = __DIR__ . '/vendor/autoload.php';

if ( file_exists( $wp_pulse_composer_autoload ) ) {
	require_once $wp_pulse_composer_autoload;
} else {
	// PSR-4 fallback autoloader for environments without Composer (e.g. WordPress Playground git:directory).
	spl_autoload_register(
		static function ( string $class_name ): void {
			$prefix = 'WpPulse\\';
			if ( ! str_starts_with( $class_name, $prefix ) ) {
				return;
			}

			$relative_class = substr( $class_name, strlen( $prefix ) );
			$file           = __DIR__ . '/src/' . str_replace( '\\', '/', $relative_class ) . '.php';

			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	);
}

add_action(
	'plugins_loaded',
	static function (): void {
		\WpPulse\Plugin::instance()->boot();
	}
);
