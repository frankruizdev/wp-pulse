<?php
/**
 * Unit tests for MetaCompletenessRule exact multibyte thresholds and featured image checks.
 *
 * @package WpPulse\Tests\Unit
 */

declare(strict_types=1);

namespace WpPulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpPulse\Domain\AuditContext;
use WpPulse\Domain\FixType;
use WpPulse\Domain\SuggestionType;
use WpPulse\Engine\Rules\MetaCompletenessRule;

final class MetaCompletenessRuleTest extends TestCase {
	private MetaCompletenessRule $rule;

	protected function setUp(): void {
		$this->rule = new MetaCompletenessRule();
	}

	public function testExactTitleAndExcerptSweetSpotBoundariesPass(): void {
		// Exact 25-char multibyte title (with em-dash) and exact 110-char excerpt.
		$title25    = 'WordPress — Block Guide!!';
		$excerpt110 = str_repeat( 'a', 110 );
		$this->assertSame( 25, mb_strlen( $title25, 'UTF-8' ) );

		$ctxMin = new AuditContext( 1, 'post', 'publish', $title25, $excerpt110, '', true, 10, 1200 );
		$this->assertSame( [], $this->rule->evaluate( $ctxMin ) );

		// Exact 65-char title and exact 160-char excerpt.
		$title65    = str_repeat( 'é', 65 );
		$excerpt160 = str_repeat( 'b', 160 );
		$ctxMax     = new AuditContext( 1, 'post', 'publish', $title65, $excerpt160, '', true, 10, 1600 );
		$this->assertSame( [], $this->rule->evaluate( $ctxMax ) );
	}

	public function testBoundaryFailuresTriggerExactChecks(): void {
		$title24    = str_repeat( 'a', 24 );
		$excerpt109 = str_repeat( 'b', 109 );

		$ctxShort = new AuditContext( 1, 'post', 'publish', $title24, $excerpt109, '', true, 10, 800 );
		$codes    = array_map( static fn ( $i ): string => $i->checkCode, $this->rule->evaluate( $ctxShort ) );
		$this->assertSame( [ 'title_too_short', 'excerpt_too_short', 'featured_image_low_res' ], $codes );

		$title66    = str_repeat( 'a', 66 );
		$excerpt161 = str_repeat( 'b', 161 );

		$ctxLong = new AuditContext( 1, 'post', 'publish', $title66, $excerpt161, '', false, 0, 0 );
		$issues  = $this->rule->evaluate( $ctxLong );
		$codes   = array_map( static fn ( $i ): string => $i->checkCode, $issues );
		$this->assertSame( [ 'title_too_long', 'excerpt_too_long', 'missing_featured_image' ], $codes );
		$this->assertSame( FixType::SetExcerpt, $issues[1]->fixType );
		$this->assertSame( SuggestionType::SetExcerpt, $issues[1]->suggestionType );
	}

	public function testAutoDraftTitleTriggersMissingTitleCritical(): void {
		$ctx    = new AuditContext( 1, 'post', 'auto-draft', 'Auto Draft', '', '', false, 0, 0 );
		$issues = $this->rule->evaluate( $ctx );

		$this->assertSame( 'missing_title', $issues[0]->checkCode );
		$this->assertSame( 35, $issues[0]->penalty );
	}
}
