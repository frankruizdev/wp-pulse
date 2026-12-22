<?php
/**
 * Unit tests for MissingImageAltRule covering WCAG 1.1.1 decorative, linked, and filename cases.
 *
 * @package WpPulse\Tests\Unit
 */

declare(strict_types=1);

namespace WpPulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpPulse\Domain\AuditContext;
use WpPulse\Domain\FixType;
use WpPulse\Domain\IssueSeverity;
use WpPulse\Domain\SuggestionType;
use WpPulse\Engine\Rules\MissingImageAltRule;

final class MissingImageAltRuleTest extends TestCase {
	private MissingImageAltRule $rule;

	protected function setUp(): void {
		$this->rule = new MissingImageAltRule();
	}

	public function testDecorativeImageWithRolePresentationPasses(): void {
		$ctx = new AuditContext(
			postId: 1,
			postType: 'post',
			postStatus: 'publish',
			title: 'Test',
			excerpt: '',
			rawContent: '<!-- wp:image --><figure><img src="divider.png" alt="" role="presentation" width="800" height="24" /></figure><!-- /wp:image -->'
		);

		$this->assertSame( [], $this->rule->evaluate( $ctx ) );
	}

	public function testCoverBackgroundImageWithInnerTextPasses(): void {
		$content = '<!-- wp:cover --><div class="wp-block-cover"><img class="wp-block-cover__image-background" src="bg.jpg" alt="" />'
			. '<!-- wp:paragraph --><p>Hero Headline</p><!-- /wp:paragraph --></div><!-- /wp:cover -->';

		$ctx = new AuditContext( 1, 'post', 'publish', 'Test', '', $content );

		$this->assertSame( [], $this->rule->evaluate( $ctx ) );
	}

	public function testTrackingPixelPasses(): void {
		$ctx = new AuditContext( 1, 'post', 'publish', 'Test', '', '<img src="pixel.gif" width="1" height="1" />' );

		$this->assertSame( [], $this->rule->evaluate( $ctx ) );
	}

	public function testLinkedImageWithEmptyAltEmitsCriticalEmptyAltInLinkedImage(): void {
		$ctx = new AuditContext(
			1,
			'post',
			'publish',
			'Test',
			'',
			'<!-- wp:paragraph --><p><a href="/about"><img src="team.png" alt=""></a></p><!-- /wp:paragraph -->'
		);

		$issues = $this->rule->evaluate( $ctx );

		$this->assertCount( 1, $issues );
		$this->assertSame( 'empty_alt_in_linked_image', $issues[0]->checkCode );
		$this->assertSame( IssueSeverity::Critical, $issues[0]->severity );
		$this->assertSame( 20, $issues[0]->penalty );
		$this->assertSame( FixType::SetImageAlt, $issues[0]->fixType );
		$this->assertSame( SuggestionType::SetImageAlt, $issues[0]->suggestionType );
	}

	public function testMissingAltAttributeEmitsCritical(): void {
		$ctx = new AuditContext(
			1,
			'post',
			'publish',
			'Test',
			'',
			'<!-- wp:image {"id":42} --><figure class="wp-block-image"><img src="https://example.com/chart.png" class="wp-image-42" /></figure><!-- /wp:image -->'
		);

		$issues = $this->rule->evaluate( $ctx );

		$this->assertCount( 1, $issues );
		$this->assertSame( 'missing_alt_attribute', $issues[0]->checkCode );
		$this->assertSame( 20, $issues[0]->penalty );
		$this->assertSame( 42, $issues[0]->target->attachmentId );
		$this->assertSame( 0, $issues[0]->target->blockIndex );
	}

	public function testEmptyAltWithoutDecorativeSignalEmitsCritical18(): void {
		$ctx = new AuditContext(
			1,
			'post',
			'publish',
			'Test',
			'',
			'<!-- wp:image --><figure><img src="product.jpg" alt="" /></figure><!-- /wp:image -->'
		);

		$issues = $this->rule->evaluate( $ctx );

		$this->assertCount( 1, $issues );
		$this->assertSame( 'empty_alt_on_content_image', $issues[0]->checkCode );
		$this->assertSame( 18, $issues[0]->penalty );
	}

	public function testFilenameAndGenericAltEmitsWarning12(): void {
		$ctx = new AuditContext(
			1,
			'post',
			'publish',
			'Test',
			'',
			'<img src="a.png" alt="Screenshot_20260412.png"><img src="b.png" alt="IMG_4821.jpg"><img src="c.png" alt="placeholder">'
		);

		$issues = $this->rule->evaluate( $ctx );

		$this->assertCount( 3, $issues );
		foreach ( $issues as $issue ) {
			$this->assertSame( 'generic_or_filename_alt', $issue->checkCode );
			$this->assertSame( IssueSeverity::Warning, $issue->severity );
			$this->assertSame( 12, $issue->penalty );
			$this->assertTrue( $issue->fixable );
		}
	}

	public function testRedundantPrefixAndExcessiveLengthEmitInfo(): void {
		$longAlt = 'Photo of ' . str_repeat( 'descriptive editorial text ', 8 );
		$ctx     = new AuditContext( 1, 'post', 'publish', 'Test', '', '<img src="hero.jpg" alt="' . $longAlt . '">' );

		$issues = $this->rule->evaluate( $ctx );

		$codes = array_map( static fn ( $i ): string => $i->checkCode, $issues );
		$this->assertSame( [ 'redundant_alt_prefix', 'excessive_alt_length' ], $codes );
		$this->assertFalse( $issues[0]->fixable );
		$this->assertFalse( $issues[1]->fixable );
	}
}
