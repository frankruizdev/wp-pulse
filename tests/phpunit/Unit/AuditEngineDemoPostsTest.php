<?php
/**
 * Calibration tests verifying exact scores across empty post and all 3 Playground Demo Posts
 * defined in docs/SEO_AUDIT_RULES_SPEC.md Section 6.
 *
 * @package WpPulse\Tests\Unit
 */

declare(strict_types=1);

namespace WpPulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpPulse\Domain\AuditContext;
use WpPulse\Engine\AuditEngine;
use WpPulse\Engine\Rules\BlockPayloadBudgetRule;
use WpPulse\Engine\Rules\HeadingHierarchyRule;
use WpPulse\Engine\Rules\LinkHygieneRule;
use WpPulse\Engine\Rules\MetaCompletenessRule;
use WpPulse\Engine\Rules\MissingImageAltRule;
use WpPulse\Engine\Rules\ReadabilityStructureRule;
use WpPulse\Engine\ScoreCalculator;

final class AuditEngineDemoPostsTest extends TestCase {
	private AuditEngine $engine;

	protected function setUp(): void {
		$this->engine = new AuditEngine(
			[
				new MissingImageAltRule(),
				new HeadingHierarchyRule(),
				new MetaCompletenessRule(),
				new LinkHygieneRule(),
				new BlockPayloadBudgetRule(),
				new ReadabilityStructureRule(),
			],
			new ScoreCalculator()
		);
	}

	public function testEmptyNewPostProducesExactExpectedScore78(): void {
		$ctx    = new AuditContext( 1, 'post', 'auto-draft', '', '', '', false, 0, 0 );
		$report = $this->engine->evaluate( $ctx );

		$this->assertSame( 100, $report->categoryScores['accessibility'] );
		$this->assertSame( 10, $report->categoryScores['seo'] );
		$this->assertSame( 100, $report->categoryScores['performance'] );
		$this->assertSame( 100, $report->categoryScores['editorial'] );
		$this->assertSame( 78, $report->score );
	}

	public function testDemoPost1HealthyReferenceScoresExact100(): void {
		$para    = '<!-- wp:paragraph --><p>' . str_repeat( 'Accessible block theme engineering improves Core Web Vitals and user outcomes. ', 6 ) . '</p><!-- /wp:paragraph -->';
		$content = '<!-- wp:image {"id":10} --><figure><img class="wp-image-10" src="https://example.com/hero.png" alt="Diagram showing semantic WordPress block theme layout regions and accessible heading structure" width="1200" height="675" /></figure><!-- /wp:image -->'
			. '<!-- wp:heading --><h2>Semantic Heading Architecture</h2><!-- /wp:heading -->' . $para
			. '<!-- wp:heading {"level":3} --><h3>Landmark Consistency</h3><!-- /wp:heading -->' . $para
			. '<!-- wp:image --><figure><img src="https://example.com/divider.png" alt="" role="presentation" width="800" height="24" loading="lazy" /></figure><!-- /wp:image -->'
			. '<!-- wp:heading --><h2>Core Web Vitals Discipline</h2><!-- /wp:heading -->' . $para
			. '<!-- wp:paragraph --><p>Review the <a href="https://developer.wordpress.org/themes/" target="_blank" rel="noopener noreferrer">WordPress Block Theme Handbook</a> for more details.</p><!-- /wp:paragraph -->';

		$ctx = new AuditContext(
			postId: 101,
			postType: 'post',
			postStatus: 'publish',
			title: 'Shipping Accessible WordPress Block Themes in 2026',
			excerpt: 'Learn how semantic heading outlines, descriptive image alt text, and lean Gutenberg block structures improve Core Web Vitals and WCAG 2.1 AA compliance.',
			rawContent: $content,
			hasFeaturedImage: true,
			thumbnailId: 10,
			featuredImageWidth: 1600,
			siteHost: 'pulse-demo.test'
		);

		$report = $this->engine->evaluate( $ctx );

		$this->assertSame( 100, $report->score );
		$this->assertSame( 0, $report->issueCounts['total'] );
		$this->assertSame(
			[
				'accessibility' => 100,
				'seo'           => 100,
				'performance'   => 100,
				'editorial'     => 100,
			],
			$report->categoryScores
		);
	}

	public function testDemoPost2AccessibilityAndSeoShowcaseScoresExact56(): void {
		$content = '<!-- wp:heading {"level":1} --><h1>Product Release Highlights</h1><!-- /wp:heading -->'
			. '<!-- wp:paragraph --><p>' . str_repeat( 'Short clean paragraph content for release overview. ', 12 ) . '</p><!-- /wp:paragraph -->'
			. '<!-- wp:heading {"level":4} --><h4>Key Customer Outcomes</h4><!-- /wp:heading -->'
			. '<!-- wp:heading --><h2></h2><!-- /wp:heading -->'
			. '<!-- wp:image --><figure><img src="https://example.com/img1.jpg" width="1200" height="675" /></figure><!-- /wp:image -->'
			. '<!-- wp:image --><figure><img src="https://example.com/img2.jpg" alt="" width="1200" height="675" loading="lazy" /></figure><!-- /wp:image -->'
			. '<!-- wp:image --><figure><img src="https://example.com/img3.jpg" alt="IMG_4821.jpg" width="1200" height="675" loading="lazy" /></figure><!-- /wp:image -->'
			. '<!-- wp:paragraph --><p>Visit <a href="https://wordpress.org/news/" target="_blank" rel="noopener noreferrer">WordPress Release Notes</a>.</p><!-- /wp:paragraph -->';

		$ctx = new AuditContext(
			postId: 102,
			postType: 'post',
			postStatus: 'publish',
			title: 'Launch Recap',
			excerpt: '',
			rawContent: $content,
			hasFeaturedImage: false,
			thumbnailId: 0,
			featuredImageWidth: 0,
			siteHost: 'pulse-demo.test'
		);

		$report = $this->engine->evaluate( $ctx );

		$this->assertSame( 13, $report->categoryScores['accessibility'] );
		$this->assertSame( 27, $report->categoryScores['seo'] );
		$this->assertSame( 100, $report->categoryScores['performance'] );
		$this->assertSame( 100, $report->categoryScores['editorial'] );
		$this->assertSame( 56, $report->score );
		$this->assertSame( 9, $report->issueCounts['total'] );
	}

	public function testDemoPost3PerformanceLinkAndReadabilityShowcaseScoresExact55(): void {
		$parts = [];
		// First image within first 2 blocks: missing dimensions + lazy loaded.
		$parts[] = '<!-- wp:image --><figure><img src="https://example.com/pipeline.png" alt="Enterprise multisite migration pipeline diagram" loading="lazy" /></figure><!-- /wp:image -->';
		// Below-fold image: missing dimensions + eager.
		$parts[] = '<!-- wp:image --><figure><img src="https://example.com/cutover.png" alt="Zero-downtime DNS cutover timeline chart" loading="eager" /></figure><!-- /wp:image -->';
		// Two wall-of-text paragraphs (175 and 185 words) + zero subheadings (~540 total words).
		$parts[] = '<!-- wp:paragraph --><p>' . str_repeat( 'migration ', 175 ) . '</p><!-- /wp:paragraph -->';
		$parts[] = '<!-- wp:paragraph --><p>' . str_repeat( 'pipeline ', 185 ) . '</p><!-- /wp:paragraph -->';
		// Link hygiene defects (raw 63 -> capped 55).
		$parts[] = '<!-- wp:paragraph --><p>'
			. '<a href="https://developer.wordpress.org/block-editor/" target="_blank">click here</a> '
			. '<a href="http://example.com/legacy-docs" target="_blank">read more</a> '
			. '<a href="#">Migration checklist PDF</a>'
			. '</p><!-- /wp:paragraph -->';
		// 1 iframe missing loading="lazy".
		$parts[] = '<!-- wp:html --><iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ" title="Migration walkthrough"></iframe><!-- /wp:html -->';
		// 7-level nested group chain (7 blocks total).
		$nested = '<!-- wp:paragraph --><p>Deeply nested migration note.</p><!-- /wp:paragraph -->';
		for ( $d = 0; $d < 6; ++$d ) {
			$nested = '<!-- wp:group --><div class="wp-block-group">' . $nested . '</div><!-- /wp:group -->';
		}
		$parts[] = $nested;
		// Add 52 lightweight checklist paragraphs so total non-empty blocks = 6 + 7 + 52 = 65 (61..100).
		for ( $i = 0; $i < 52; ++$i ) {
			$parts[] = '<!-- wp:paragraph --><p>Step verified cleanly.</p><!-- /wp:paragraph -->';
		}

		$ctx = new AuditContext(
			postId: 103,
			postType: 'post',
			postStatus: 'publish',
			title: 'The Complete Field Guide to Migrating Enterprise Multisite Content Pipelines Without Downtime or Regressions',
			excerpt: 'Migration notes.',
			rawContent: implode( "\n", $parts ),
			hasFeaturedImage: true,
			thumbnailId: 10,
			featuredImageWidth: 1600,
			siteHost: 'pulse-demo.test'
		);

		$report = $this->engine->evaluate( $ctx );

		$this->assertSame( 100, $report->categoryScores['accessibility'] );
		$this->assertSame( 73, $report->categoryScores['seo'] );
		$this->assertSame( 29, $report->categoryScores['performance'] );
		$this->assertSame( 5, $report->categoryScores['editorial'] );
		$this->assertSame( 55, $report->score );
	}
}
