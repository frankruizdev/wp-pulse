<?php
/**
 * Unit tests for LinkHygieneRule covering rel=noopener, HTTP exemptions, and generic anchors.
 *
 * @package WpPulse\Tests\Unit
 */

declare(strict_types=1);

namespace WpPulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpPulse\Domain\AuditContext;
use WpPulse\Domain\FixType;
use WpPulse\Engine\Rules\LinkHygieneRule;

final class LinkHygieneRuleTest extends TestCase {
	private LinkHygieneRule $rule;

	protected function setUp(): void {
		$this->rule = new LinkHygieneRule();
	}

	public function testCleanExternalAndLocalDevLinksPass(): void {
		$html = '<p>'
			. '<a href="https://developer.wordpress.org/" target="_blank" rel="noopener noreferrer">WordPress Developer Docs</a> '
			. '<a href="https://example.com/guide" aria-label="Read the full security whitepaper">Read more</a> '
			. '<a href="http://localhost:8888/test">Local preview environment</a> '
			. '<a href="#section-overview">Jump to overview</a> '
			. '<a href="mailto:team@example.com">Email editorial desk</a>'
			. '</p>';

		$ctx = new AuditContext( 1, 'post', 'publish', 'Test', '', $html, siteHost: 'mysite.org' );

		$this->assertSame( [], $this->rule->evaluate( $ctx ) );
	}

	public function testRelExternalWithoutNoopenerFailsAndIsFixable(): void {
		$html   = '<p><a href="https://wordpress.org/" target="_blank" rel="external">WordPress Core</a></p>';
		$ctx    = new AuditContext( 1, 'post', 'publish', 'Test', '', $html, siteHost: 'mysite.org' );
		$issues = $this->rule->evaluate( $ctx );

		$this->assertCount( 1, $issues );
		$this->assertSame( 'missing_noopener', $issues[0]->checkCode );
		$this->assertTrue( $issues[0]->fixable );
		$this->assertSame( FixType::AddLinkNoopener, $issues[0]->fixType );
	}

	public function testMultipleDefectsFireOnSingleLinkAndBareHashFlagged(): void {
		$html = '<p>'
			. '<a href="http://example.com/legacy-docs" target="_blank">read more...</a> '
			. '<a href="#">Download checklist PDF</a>'
			. '</p>';

		$ctx    = new AuditContext( 1, 'post', 'publish', 'Test', '', $html, siteHost: 'mysite.org' );
		$issues = $this->rule->evaluate( $ctx );
		$codes  = array_map( static fn ( $i ): string => $i->checkCode, $issues );

		$this->assertSame(
			[
				'insecure_http_link',
				'missing_noopener',
				'generic_anchor_text',
				'empty_or_placeholder_href',
			],
			$codes
		);
	}
}
