<?php
/**
 * Scoped, graceful asset loader for Gutenberg Sidebar and WP Admin Dashboard.
 *
 * @package WpPulse\Admin
 */

declare(strict_types=1);

namespace WpPulse\Admin;

use WpPulse\Plugin;
use WpPulse\Security\PostAccessPolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues compiled React/TypeScript bundles strictly on their target admin screens
 * and publishes typed window.wpPulseConfig without fataling when build/ assets are absent.
 */
final class AssetLoader {
	/**
	 * Script handle for the Gutenberg Block Editor sidebar.
	 */
	public const SIDEBAR_HANDLE = 'wp-pulse-sidebar';

	/**
	 * Script handle for the WP Admin dashboard.
	 */
	public const ADMIN_HANDLE = 'wp-pulse-admin';

	/**
	 * Constructor.
	 *
	 * @param PostAccessPolicy $accessPolicy Supported post types policy.
	 * @param string           $pluginDir    Absolute path to plugin root directory.
	 * @param string           $pluginUrl    Public URL to plugin root directory (trailing slash).
	 */
	public function __construct(
		private readonly PostAccessPolicy $accessPolicy,
		private readonly string $pluginDir,
		private readonly string $pluginUrl
	) {
	}

	/**
	 * Hooks asset enqueue callbacks into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueueSidebarAssets' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueueAdminAssets' ] );
	}

	/**
	 * Checks whether the compiled admin dashboard JS bundle is present on disk.
	 *
	 * @return bool
	 */
	public function isAdminBundleBuilt(): bool {
		return file_exists( $this->pluginDir . '/build/admin/index.asset.php' )
			&& file_exists( $this->pluginDir . '/build/admin/index.js' );
	}

	/**
	 * Checks whether the compiled Gutenberg sidebar JS bundle is present on disk.
	 *
	 * @return bool
	 */
	public function isSidebarBundleBuilt(): bool {
		return file_exists( $this->pluginDir . '/build/sidebar/index.asset.php' )
			&& file_exists( $this->pluginDir . '/build/sidebar/index.js' );
	}

	/**
	 * Builds the window.wpPulseConfig object shared with frontend React apps.
	 *
	 * @return array{
	 *     restRoot: string,
	 *     nonce: string,
	 *     aiSupported: bool,
	 *     connectorsUrl: string|null,
	 *     editPostBaseUrl: string,
	 *     currentUserCanEditOthers: bool,
	 *     version: string
	 * }
	 */
	public function getClientConfig(): array {
		$supportsAiFn = function_exists( 'wp_supports_ai' );

		return [
			'restRoot'                 => esc_url_raw( rest_url( 'wp-pulse/v1' ) ),
			'nonce'                    => wp_create_nonce( 'wp_rest' ),
			'aiSupported'              => $supportsAiFn && (bool) wp_supports_ai(),
			'connectorsUrl'            => $supportsAiFn ? esc_url_raw( admin_url( 'options-connectors.php' ) ) : null,
			'editPostBaseUrl'          => esc_url_raw( admin_url( 'post.php' ) ),
			'currentUserCanEditOthers' => current_user_can( 'edit_others_posts' ),
			'version'                  => Plugin::VERSION,
		];
	}

	/**
	 * Enqueues Gutenberg Block Editor sidebar bundle only for supported post types.
	 *
	 * @return void
	 */
	public function enqueueSidebarAssets(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null !== $screen && '' !== $screen->post_type && ! $this->accessPolicy->isSupportedPostType( $screen->post_type ) ) {
			return;
		}

		$assetPath = $this->pluginDir . '/build/sidebar/index.asset.php';
		$scriptUrl = $this->pluginUrl . 'build/sidebar/index.js';

		if ( ! file_exists( $assetPath ) || ! file_exists( $this->pluginDir . '/build/sidebar/index.js' ) ) {
			return;
		}

		$asset        = $this->loadAssetMetadata( $assetPath );
		$dependencies = $asset['dependencies'];
		$version      = $asset['version'];

		wp_enqueue_script(
			self::SIDEBAR_HANDLE,
			$scriptUrl,
			$dependencies,
			$version,
			true
		);

		$this->attachClientConfig( self::SIDEBAR_HANDLE );

		foreach ( [ 'build/sidebar/index.css', 'build/sidebar/style-index.css' ] as $cssRelative ) {
			if ( file_exists( $this->pluginDir . '/' . $cssRelative ) ) {
				wp_enqueue_style(
					self::SIDEBAR_HANDLE . '-' . basename( $cssRelative, '.css' ),
					$this->pluginUrl . $cssRelative,
					[ 'wp-components' ],
					$version
				);
			}
		}
	}

	/**
	 * Enqueues WP Admin Dashboard bundle strictly on toplevel_page_wp-pulse.
	 *
	 * @param string $hookSuffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueueAdminAssets( string $hookSuffix ): void {
		if ( 'toplevel_page_' . AdminDashboard::MENU_SLUG !== $hookSuffix ) {
			return;
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$assetPath = $this->pluginDir . '/build/admin/index.asset.php';
		$scriptUrl = $this->pluginUrl . 'build/admin/index.js';

		if ( ! file_exists( $assetPath ) || ! file_exists( $this->pluginDir . '/build/admin/index.js' ) ) {
			return;
		}

		$asset        = $this->loadAssetMetadata( $assetPath );
		$dependencies = $asset['dependencies'];
		$version      = $asset['version'];

		wp_enqueue_script(
			self::ADMIN_HANDLE,
			$scriptUrl,
			$dependencies,
			$version,
			true
		);

		$this->attachClientConfig( self::ADMIN_HANDLE );

		foreach ( [ 'build/admin/index.css', 'build/admin/style-index.css' ] as $cssRelative ) {
			if ( file_exists( $this->pluginDir . '/' . $cssRelative ) ) {
				wp_enqueue_style(
					self::ADMIN_HANDLE . '-' . basename( $cssRelative, '.css' ),
					$this->pluginUrl . $cssRelative,
					[ 'wp-components' ],
					$version
				);
			}
		}
	}

	/**
	 * Injects window.wpPulseConfig before the target script handle using strict JSON types.
	 *
	 * @param string $handle Registered script handle.
	 * @return void
	 */
	private function attachClientConfig( string $handle ): void {
		$encoded = wp_json_encode( $this->getClientConfig() );
		if ( false === $encoded ) {
			return;
		}

		wp_add_inline_script(
			$handle,
			'window.wpPulseConfig = ' . $encoded . ';',
			'before'
		);
	}

	/**
	 * Loads dependencies and version safely from a @wordpress/scripts *.asset.php manifest.
	 *
	 * @param string $assetPath Absolute path to *.asset.php.
	 * @return array{dependencies: list<string>, version: string}
	 */
	private function loadAssetMetadata( string $assetPath ): array {
		$raw = include $assetPath;

		$deps = [];
		if ( is_array( $raw ) && isset( $raw['dependencies'] ) && is_array( $raw['dependencies'] ) ) {
			foreach ( $raw['dependencies'] as $dep ) {
				if ( is_string( $dep ) ) {
					$deps[] = $dep;
				}
			}
		}

		$version = is_array( $raw ) && isset( $raw['version'] ) && is_string( $raw['version'] )
			? $raw['version']
			: Plugin::VERSION;

		return [
			'dependencies' => $deps,
			'version'      => $version,
		];
	}
}
