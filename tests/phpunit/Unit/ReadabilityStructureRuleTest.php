<?php
/**
 * Unit tests for ReadabilityStructureRule covering wall-of-text paragraphs & subheading cadence.
 *
 * @package WpPulse\Tests\Unit
 */

declare(strict_types=1);

namespace WpPulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpPulse\Domain\AuditContext;
use WpPulse\Engine\Rules\ReadabilityStructureRule;

final class ReadabilityStructureRuleTest extends TestCase {
	private ReadabilityStructureRule $rule;

	protected function setUp(): void {
		$this->rule = new ReadabilityStructureRule();
	}

	public function testShortScannablePostAndCodeBlocksPass(): void {
		$codeBlock = '<!-- wp:code --><pre><code>' . str_repeat( 'token ', 500 ) . '</code></pre><!-- /wp:code -->';
		$para      = '<!-- wp:paragraph --><p>' . str_repeat( 'word ', 80 ) . '</p><!-- /wp:paragraph -->';

		$ctx = new AuditContext( 1, 'post', 'publish', 'Test', '', $para . $codeBlock );

		$this->assertSame( [], $this->rule->evaluate( $ctx ) );
	}

	public function testWallOfTextAndMissingSubheadingsLongPostFlagged(): void {
		$p1  = '<!-- wp:paragraph --><p>' . str_repeat( 'alpha ', 175 ) . '</p><!-- /wp:paragraph -->';
		$p2  = '<!-- wp:paragraph --><p>' . str_repeat( 'beta ', 185 ) . '</p><!-- /wp:paragraph -->';
		$p3  = '<!-- wp:paragraph --><p>' . str_repeat( 'gamma ', 100 ) . '</p><!-- /wp:paragraph -->';
		$ctx = new AuditContext( 1, 'post', 'publish', 'Long Unstructured', '', $p1 . $p2 . $p3 );

		$issues = $this->rule->evaluate( $ctx );
		$codes  = array_map( static fn ( $i ): string => $i->checkCode, $issues );

		$this->assertSame(
			[
				'wall_of_text_paragraph',
				'wall_of_text_paragraph',
				'missing_subheadings_long_post',
			],
			$codes
		);
	}

	public function testSparseSubheadingsInVeryLongPostFlagged(): void {
		$blocks = '<!-- wp:heading --><h2>Single Section</h2><!-- /wp:heading -->';
		for ( $i = 0; $i < 10; ++$i ) {
			$blocks .= '<!-- wp:paragraph --><p>' . str_repeat( 'prose ', 100 ) . '</p><!-- /wp:paragraph -->';
		}

		$ctx    = new AuditContext( 1, 'post', 'publish', 'Very Long', '', $blocks );
		$issues = $this->rule->evaluate( $ctx );

		$this->assertCount( 1, $issues );
		$this->assertSame( 'sparse_subheadings_long_post', $issues[0]->checkCode );
		$this->assertSame( 10, $issues[0]->penalty );
	}
}
