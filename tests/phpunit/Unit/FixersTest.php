<?php
/**
 * Unit tests for safe auto-fixers verifying WP_HTML_Tag_Processor integrity,
 * Gutenberg JSON comment preservation (SEC-T06), and XSS stripping (SEC-T05).
 *
 * @package WpPulse\Tests\Unit
 */

declare(strict_types=1);

namespace WpPulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpPulse\Fixer\Fixers\AddLinkNoopenerFixer;
use WpPulse\Fixer\Fixers\SetExcerptFixer;
use WpPulse\Fixer\Fixers\SetImageAltFixer;
use WpPulse\Tests\Stubs\TestState;

final class FixersTest extends TestCase {
	protected function setUp(): void {
		TestState::reset();
		TestState::setUser( 1, 'administrator' );
	}

	public function testAddLinkNoopenerPreservesGutenbergJsonEscapesAndExistingRel(): void {
		$original = '<!-- wp:paragraph {"content":"Escaped \\u003cspan\\u003e"} -->'
			. '<p><a href="https://developer.wordpress.org/" target="_blank" rel="external">Docs</a></p>'
			. '<!-- /wp:paragraph -->';

		$post   = new \WP_Post( [ 'ID' => 10, 'post_content' => $original ] );
		$fixer  = new AddLinkNoopenerFixer();
		$result = $fixer->prepare( $post, [] );

		$this->assertNotInstanceOf( \WP_Error::class, $result );
		$this->assertTrue( $result->changed );
		$this->assertSame( 1, $result->changesApplied );
		$this->assertNotNull( $result->updatedPostContent );
		$this->assertStringContainsString( 'rel="external noopener noreferrer"', $result->updatedPostContent );
		// Gutenberg comment JSON including \u003c escape MUST remain byte-for-byte intact (SEC-T06).
		$this->assertStringContainsString( '<!-- wp:paragraph {"content":"Escaped \\u003cspan\\u003e"} -->', $result->updatedPostContent );

		// Re-running is idempotent.
		$postAfter = new \WP_Post( [ 'ID' => 10, 'post_content' => $result->updatedPostContent ] );
		$second    = $fixer->prepare( $postAfter, [] );
		$this->assertNotInstanceOf( \WP_Error::class, $second );
		$this->assertFalse( $second->changed );
	}

	public function testSetImageAltStripsXssAndPreservesBlockJson(): void {
		$original = '<!-- wp:image {"id":10,"sizeSlug":"large","className":"is-style-rounded"} -->'
			. '<figure class="wp-block-image"><img src="https://example.com/a.jpg" alt="" class="wp-image-10" /></figure>'
			. '<!-- /wp:image -->';

		$post   = new \WP_Post( [ 'ID' => 11, 'post_content' => $original ] );
		$fixer  = new SetImageAltFixer();
		$result = $fixer->prepare(
			$post,
			[
				'block_index'   => 0,
				'attachment_id' => 10,
				'alt'           => '" onerror="alert(1)<script>alert(1)</script> Architecture diagram',
			]
		);

		$this->assertNotInstanceOf( \WP_Error::class, $result );
		$this->assertTrue( $result->changed );
		$this->assertNotNull( $result->updatedPostContent );
		// Script tag stripped; quotes escaped inside attribute by WP_HTML_Tag_Processor (SEC-T05).
		$this->assertStringNotContainsString( '<script>', $result->updatedPostContent );
		$this->assertStringNotContainsString( '" onerror="', $result->updatedPostContent );
		$this->assertStringContainsString( '&quot; onerror=&quot;alert(1) Architecture diagram', $result->updatedPostContent );
		$this->assertStringContainsString( '<!-- wp:image {"id":10,"sizeSlug":"large","className":"is-style-rounded"} -->', $result->updatedPostContent );
	}

	public function testSetExcerptStripsHtmlAndRejectsTooShortInput(): void {
		$post  = new \WP_Post( [ 'ID' => 12, 'post_excerpt' => '' ] );
		$fixer = new SetExcerptFixer();

		$bad = $fixer->prepare( $post, [ 'excerpt' => '<script>alert(1)</script>hi' ] );
		$this->assertInstanceOf( \WP_Error::class, $bad );
		$this->assertSame( 'rest_invalid_param', $bad->get_error_code() );

		$ok = $fixer->prepare(
			$post,
			[ 'excerpt' => "<p>Clean editorial summary</p>\x07 covering key accessibility improvements." ]
		);
		$this->assertNotInstanceOf( \WP_Error::class, $ok );
		$this->assertTrue( $ok->changed );
		$this->assertSame( 'Clean editorial summary covering key accessibility improvements.', $ok->updatedPostExcerpt );
	}
}
