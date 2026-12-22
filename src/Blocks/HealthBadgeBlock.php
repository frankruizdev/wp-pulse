<?php
/**
 * Registers the wp-pulse/health-badge Interactivity API dynamic block.
 *
 * @package WpPulse\Blocks
 */

declare(strict_types=1);

namespace WpPulse\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the dynamic Gutenberg block cleanly whether built into build/blocks/
 * or running from raw source in WordPress Playground.
 */
final class HealthBadgeBlock {
	/**
	 * Constructor.
	 *
	 * @param string $pluginDir Absolute path to plugin root directory.
	 */
	public function __construct(
		private readonly string $pluginDir
	) {
	}

	/**
	 * Hooks block registration onto init.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', [ $this, 'registerBlock' ] );
	}

	/**
	 * Registers the wp-pulse/health-badge block from its metadata directory.
	 *
	 * @return void
	 */
	public function registerBlock(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		$builtDir  = $this->pluginDir . '/build/blocks/health-badge';
		$sourceDir = $this->pluginDir . '/blocks/health-badge';

		if ( file_exists( $builtDir . '/block.json' ) ) {
			register_block_type( $builtDir );
		} elseif ( file_exists( $sourceDir . '/block.json' ) ) {
			register_block_type( $sourceDir );
		}
	}
}
