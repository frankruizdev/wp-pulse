<?php
/**
 * Unit tests for AssetLoader verifying webpack output paths (build/sidebar/index.* & build/admin/index.*)
 * and graceful degradation when bundles are absent (QA-001).
 *
 * @package WpPulse\Tests\Unit
 */

declare(strict_types=1);

namespace WpPulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpPulse\Admin\AdminDashboard;
use WpPulse\Admin\AssetLoader;
use WpPulse\Security\PostAccessPolicy;
use WpPulse\Tests\Stubs\TestState;

final class AssetLoaderTest extends TestCase {
	private string $tempPluginDir;

	protected function setUp(): void {
		TestState::reset();
		TestState::setUser( 1, 'administrator', true );
		$this->tempPluginDir = sys_get_temp_dir() . '/wp-pulse-asset-test-' . uniqid( '', true );
		mkdir( $this->tempPluginDir, 0777, true );
	}

	protected function tearDown(): void {
		$this->removeDir( $this->tempPluginDir );
	}

	public function testSkipsEnqueuingGracefullyWhenBundlesAreAbsent(): void {
		$loader = new AssetLoader(
			new PostAccessPolicy(),
			$this->tempPluginDir,
			'https://pulse-demo.test/wp-content/plugins/wp-pulse/'
		);

		$this->assertFalse( $loader->isAdminBundleBuilt() );
		$this->assertFalse( $loader->isSidebarBundleBuilt() );

		$loader->enqueueSidebarAssets();
		$loader->enqueueAdminAssets( 'toplevel_page_' . AdminDashboard::MENU_SLUG );

		$this->assertSame( [], TestState::$enqueuedScripts );
		$this->assertSame( [], TestState::$enqueuedStyles );
	}

	public function testEnqueuesWebpackSidebarAndAdminEntrypointsWithClientConfig(): void {
		mkdir( $this->tempPluginDir . '/build/sidebar', 0777, true );
		mkdir( $this->tempPluginDir . '/build/admin', 0777, true );

		file_put_contents(
			$this->tempPluginDir . '/build/sidebar/index.asset.php',
			"<?php return [ 'dependencies' => [ 'wp-plugins', 'wp-editor' ], 'version' => 'abc123' ];"
		);
		file_put_contents( $this->tempPluginDir . '/build/sidebar/index.js', '// sidebar bundle' );
		file_put_contents( $this->tempPluginDir . '/build/sidebar/style-index.css', '/* sidebar css */' );

		file_put_contents(
			$this->tempPluginDir . '/build/admin/index.asset.php',
			"<?php return [ 'dependencies' => [ 'wp-element', 'wp-components' ], 'version' => 'def456' ];"
		);
		file_put_contents( $this->tempPluginDir . '/build/admin/index.js', '// admin bundle' );
		file_put_contents( $this->tempPluginDir . '/build/admin/style-index.css', '/* admin css */' );

		$loader = new AssetLoader(
			new PostAccessPolicy(),
			$this->tempPluginDir,
			'https://pulse-demo.test/wp-content/plugins/wp-pulse/'
		);

		$this->assertTrue( $loader->isAdminBundleBuilt() );
		$this->assertTrue( $loader->isSidebarBundleBuilt() );

		$loader->enqueueSidebarAssets();
		$loader->enqueueAdminAssets( 'toplevel_page_' . AdminDashboard::MENU_SLUG );

		$this->assertArrayHasKey( AssetLoader::SIDEBAR_HANDLE, TestState::$enqueuedScripts );
		$this->assertSame(
			'https://pulse-demo.test/wp-content/plugins/wp-pulse/build/sidebar/index.js',
			TestState::$enqueuedScripts[ AssetLoader::SIDEBAR_HANDLE ]['src']
		);
		$this->assertArrayHasKey( AssetLoader::SIDEBAR_HANDLE . '-style-index', TestState::$enqueuedStyles );

		$this->assertArrayHasKey( AssetLoader::ADMIN_HANDLE, TestState::$enqueuedScripts );
		$this->assertSame(
			'https://pulse-demo.test/wp-content/plugins/wp-pulse/build/admin/index.js',
			TestState::$enqueuedScripts[ AssetLoader::ADMIN_HANDLE ]['src']
		);
		$this->assertArrayHasKey( AssetLoader::ADMIN_HANDLE . '-style-index', TestState::$enqueuedStyles );

		// Unrelated admin screens must NOT enqueue the dashboard bundle.
		TestState::$enqueuedScripts = [];
		$loader->enqueueAdminAssets( 'edit.php' );
		$this->assertSame( [], TestState::$enqueuedScripts );

		// Verify window.wpPulseConfig keys.
		$config = $loader->getClientConfig();
		$this->assertArrayHasKey( 'restRoot', $config );
		$this->assertArrayHasKey( 'nonce', $config );
		$this->assertArrayHasKey( 'aiSupported', $config );
		$this->assertArrayHasKey( 'connectorsUrl', $config );
		$this->assertArrayHasKey( 'editPostBaseUrl', $config );
		$this->assertArrayHasKey( 'currentUserCanEditOthers', $config );
		$this->assertArrayHasKey( 'version', $config );
	}

	private function removeDir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = scandir( $dir );
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				if ( '.' === $item || '..' === $item ) {
					continue;
				}
				$path = $dir . '/' . $item;
				if ( is_dir( $path ) ) {
					$this->removeDir( $path );
				} else {
					unlink( $path );
				}
			}
		}
		rmdir( $dir );
	}
}
