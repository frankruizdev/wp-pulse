<?php
/**
 * Integration security tests for blocks/health-badge/render.php (SEC-T13 & SEC-T14).
 *
 * Verifies default-deny visibility gate across public, draft, password-protected, and demoMode
 * states, zero leaked nonces/edit links in public HTML, and literal escaping of XSS payloads.
 *
 * @package WpPulse\Tests\Integration
 */

declare(strict_types=1);

namespace WpPulse\Tests\Integration;

use PHPUnit\Framework\TestCase;
use WpPulse\Plugin;
use WpPulse\Tests\Stubs\TestState;

final class HealthBadgeRenderSecurityTest extends TestCase {
	private string $renderFile;

	protected function setUp(): void {
		TestState::reset();
		Plugin::resetInstance();
		Plugin::instance()->boot();
		$this->renderFile = dirname( __DIR__, 3 ) . '/blocks/health-badge/render.php';
	}

	/**
	 * Executes blocks/health-badge/render.php in isolated scope and returns rendered HTML.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param int                  $postId     Target post ID passed via WP_Block context.
	 * @return string
	 */
	private function renderBadge( array $attributes, int $postId ): string {
		$content = '';
		$block   = new \WP_Block( [ 'postId' => $postId ] );

		ob_start();
		try {
			$returned = include $this->renderFile;
			$buffered = (string) ob_get_clean();
		} catch ( \Throwable $e ) {
			ob_end_clean();
			throw $e;
		}

		if ( '' === $buffered && is_string( $returned ) ) {
			return $returned;
		}

		return $buffered;
	}

	public function testSecT13aUnauthenticatedPublicPostWithDemoModeFalseReturnsEmpty(): void {
		TestState::seedPost(
			[
				'ID'           => 200,
				'post_status'  => 'publish',
				'post_title'   => 'Public Post Without Demo Mode',
				'post_content' => '<p>Hello world</p>',
			]
		);
		TestState::logout();

		$html = $this->renderBadge( [ 'demoMode' => false ], 200 );
		$this->assertSame( '', $html );
	}

	public function testSecT13bUnauthenticatedDraftPostWithDemoModeTrueReturnsEmpty(): void {
		TestState::seedPost(
			[
				'ID'           => 201,
				'post_status'  => 'draft',
				'post_title'   => 'Unpublished Embargoed Draft',
				'post_content' => '<img src="secret.png">',
			]
		);
		TestState::logout();

		$html = $this->renderBadge( [ 'demoMode' => true ], 201 );
		$this->assertSame( '', $html );
	}

	public function testSecT13cUnauthenticatedPasswordProtectedPostWithDemoModeTrueReturnsEmpty(): void {
		TestState::seedPost(
			[
				'ID'            => 202,
				'post_status'   => 'publish',
				'post_password' => 'top-secret',
				'post_title'    => 'Password Protected Post',
				'post_content'  => '<img src="protected.png">',
			]
		);
		TestState::logout();

		$html = $this->renderBadge( [ 'demoMode' => true ], 202 );
		$this->assertSame( '', $html );
	}

	public function testSecT13dAndSecT14PublicDemoModeRendersWithoutNoncesOrEditLinksAndEscapesXss(): void {
		TestState::seedPost(
			[
				'ID'           => 203,
				'post_status'  => 'publish',
				'post_title'   => 'Public Demo Showcase Article Title',
				// Generic filename alt containing XSS characters triggers generic_or_filename_alt with alt echoed in message.
				'post_content' => '<p><a href="http://example.com/<script>alert(1)</script>">click here</a></p>',
			]
		);
		TestState::logout();

		$html = $this->renderBadge( [ 'demoMode' => true ], 203 );

		$this->assertNotSame( '', $html );
		$this->assertStringContainsString( 'data-wp-interactive="wp-pulse/health-badge"', $html );
		$this->assertStringContainsString( 'WP Pulse', $html );

		// SEC-T13d: Zero REST nonces and zero wp-admin edit links emitted to unauthenticated visitors.
		$this->assertStringNotContainsString( 'wp_rest', $html );
		$this->assertStringNotContainsString( 'wp-admin/post.php', $html );
		$this->assertStringNotContainsString( 'Edit post in Gutenberg', $html );

		// SEC-T14: Script tag inside issue message is HTML-escaped as literal text.
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
	}

	public function testAuthenticatedEditorCanViewBadgeAndEditLinkOnDraftPost(): void {
		TestState::setUser( 1, 'editor', true );
		TestState::seedPost(
			[
				'ID'           => 204,
				'post_author'  => '1',
				'post_status'  => 'draft',
				'post_title'   => 'Editor Draft Review',
				'post_content' => '<p>Body text</p>',
			]
		);

		$html = $this->renderBadge( [ 'demoMode' => false ], 204 );

		$this->assertNotSame( '', $html );
		$this->assertStringContainsString( 'wp-admin/post.php?post=204', $html );
		$this->assertStringContainsString( 'Edit post in Gutenberg', $html );
	}
}
