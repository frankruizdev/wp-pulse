<?php
/**
 * Unit tests for HeadingHierarchyRule outline state machine.
 *
 * @package WpPulse\Tests\Unit
 */

declare(strict_types=1);

namespace WpPulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpPulse\Domain\AuditContext;
use WpPulse\Engine\Rules\HeadingHierarchyRule;

final class HeadingHierarchyRuleTest extends TestCase {
	private HeadingHierarchyRule $rule;

	protected function setUp(): void {
		$this->rule = new HeadingHierarchyRule();
	}

	public function testValidOutlineSteppingBackUpPasses(): void {
		$content = '<!-- wp:heading --><h2>Section A</h2><!-- /wp:heading -->'
			. '<!-- wp:heading {"level":3} --><h3>Detail B</h3><!-- /wp:heading -->'
			. '<!-- wp:heading --><h2>Section C</h2><!-- /wp:heading -->';

		$ctx = new AuditContext( 1, 'post', 'publish', 'Test', '', $content );

		$this->assertSame( [], $this->rule->evaluate( $ctx ) );
	}

	public function testOpeningH3SkipsImplicitH1ToH3(): void {
		$ctx    = new AuditContext( 1, 'post', 'publish', 'Test', '', '<h3>Subheading without H2</h3>' );
		$issues = $this->rule->evaluate( $ctx );

		$this->assertCount( 1, $issues );
		$this->assertSame( 'skipped_heading_level', $issues[0]->checkCode );
		$this->assertSame( 12, $issues[0]->penalty );
	}

	public function testEscapedH1InsideCodeBlockIsIgnored(): void {
		$content = '<!-- wp:code --><pre class="wp-block-code"><code>&lt;h1&gt;Example&lt;/h1&gt;</code></pre><!-- /wp:code -->';
		$ctx     = new AuditContext( 1, 'post', 'publish', 'Test', '', $content );

		$this->assertSame( [], $this->rule->evaluate( $ctx ) );
	}

	public function testBodyH1SkippedH4AndEmptyHeadingAllDetected(): void {
		$content = '<!-- wp:heading {"level":1} --><h1>Body H1</h1><!-- /wp:heading -->'
			. '<!-- wp:heading {"level":4} --><h4>Jumped H4</h4><!-- /wp:heading -->'
			. '<!-- wp:heading --><h2>   </h2><!-- /wp:heading -->';

		$ctx    = new AuditContext( 1, 'post', 'publish', 'Test', '', $content );
		$issues = $this->rule->evaluate( $ctx );
		$codes  = array_map( static fn ( $i ): string => $i->checkCode, $issues );

		$this->assertSame( [ 'h1_in_post_body', 'skipped_heading_level', 'empty_heading' ], $codes );
		$this->assertSame( 15, $issues[0]->penalty );
		$this->assertSame( 12, $issues[1]->penalty );
		$this->assertSame( 10, $issues[2]->penalty );
	}
}
