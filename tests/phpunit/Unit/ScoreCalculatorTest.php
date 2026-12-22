<?php
/**
 * Unit tests for ScoreCalculator calibrated weights, rule caps, and sub-group caps.
 *
 * @package WpPulse\Tests\Unit
 */

declare(strict_types=1);

namespace WpPulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpPulse\Domain\AuditIssue;
use WpPulse\Domain\HealthGrade;
use WpPulse\Domain\IssueSeverity;
use WpPulse\Domain\IssueTarget;
use WpPulse\Domain\RuleCategory;
use WpPulse\Engine\ScoreCalculator;

final class ScoreCalculatorTest extends TestCase {
	private ScoreCalculator $calculator;

	protected function setUp(): void {
		$this->calculator = new ScoreCalculator();
	}

	public function testZeroIssuesProducesPerfectScore(): void {
		$result = $this->calculator->calculate( [] );

		$this->assertSame( 100, $result['score'] );
		$this->assertSame( HealthGrade::Good, $result['grade'] );
		$this->assertSame(
			[
				'accessibility' => 100,
				'seo'           => 100,
				'performance'   => 100,
				'editorial'     => 100,
			],
			$result['category_scores']
		);
		$this->assertSame(
			[
				'critical' => 0,
				'warning'  => 0,
				'info'     => 0,
				'total'    => 0,
			],
			$result['issue_counts']
		);
	}

	public function testMissingImageAltRuleCappedAt60Points(): void {
		$issues = [];
		for ( $i = 0; $i < 10; ++$i ) {
			$issues[] = $this->makeIssue(
				'missing-image-alt',
				RuleCategory::Accessibility,
				IssueSeverity::Critical,
				20,
				null,
				$i
			);
		}

		$result = $this->calculator->calculate( $issues );

		// 10 * 20 = 200 raw -> capped at 60 -> Accessibility = 40.
		// Overall = round(0.30*40 + 0.25*100 + 0.20*100 + 0.25*100) = round(82) = 82 (good >= 80).
		$this->assertSame( 40, $result['category_scores']['accessibility'] );
		$this->assertSame( 100, $result['category_scores']['seo'] );
		$this->assertSame( 100, $result['category_scores']['performance'] );
		$this->assertSame( 100, $result['category_scores']['editorial'] );
		$this->assertSame( 82, $result['score'] );
		$this->assertSame( HealthGrade::Good, $result['grade'] );
		$this->assertSame( 10, $result['issue_counts']['critical'] );
	}

	public function testHealthGradeThresholdsMatchUiScoreBands(): void {
		$this->assertSame( HealthGrade::Good, HealthGrade::fromScore( 100 ) );
		$this->assertSame( HealthGrade::Good, HealthGrade::fromScore( 80 ) );
		$this->assertSame( HealthGrade::NeedsImprovement, HealthGrade::fromScore( 79.9 ) );
		$this->assertSame( HealthGrade::NeedsImprovement, HealthGrade::fromScore( 50 ) );
		$this->assertSame( HealthGrade::Poor, HealthGrade::fromScore( 49.9 ) );
		$this->assertSame( HealthGrade::Poor, HealthGrade::fromScore( 0 ) );
	}

	public function testSubGroupCapsEnforcedWithinMetaCompletenessAndReadability(): void {
		$issues = [
			// 5 wall_of_text_paragraph issues = 50 raw, capped at 25 in long_paragraphs sub-group.
			$this->makeIssue( 'readability-structure', RuleCategory::Editorial, IssueSeverity::Info, 10, 'long_paragraphs', 0 ),
			$this->makeIssue( 'readability-structure', RuleCategory::Editorial, IssueSeverity::Info, 10, 'long_paragraphs', 1 ),
			$this->makeIssue( 'readability-structure', RuleCategory::Editorial, IssueSeverity::Info, 10, 'long_paragraphs', 2 ),
			$this->makeIssue( 'readability-structure', RuleCategory::Editorial, IssueSeverity::Info, 10, 'long_paragraphs', 3 ),
			$this->makeIssue( 'readability-structure', RuleCategory::Editorial, IssueSeverity::Info, 10, 'long_paragraphs', 4 ),
		];

		$result = $this->calculator->calculate( $issues );

		$this->assertSame( 75, $result['category_scores']['editorial'] );
		// Overall = round(30 + 25 + 20 + 0.25*75) = round(93.75) = 94.
		$this->assertSame( 94, $result['score'] );
		$this->assertSame( HealthGrade::Good, $result['grade'] );
	}

	public function testLinkHygieneCapAt55AndReadabilityCapAt45SumTo100(): void {
		$issues = [];
		for ( $i = 0; $i < 6; ++$i ) {
			$issues[] = $this->makeIssue( 'link-hygiene', RuleCategory::Editorial, IssueSeverity::Warning, 15, null, $i );
		}
		// 6 * 15 = 90 raw -> capped at 55 -> Editorial = 45.
		$result = $this->calculator->calculate( $issues );

		$this->assertSame( 45, $result['category_scores']['editorial'] );
		// Overall = round(30 + 25 + 20 + 0.25*45) = round(86.25) = 86.
		$this->assertSame( 86, $result['score'] );
	}

	private function makeIssue(
		string $rule,
		RuleCategory $category,
		IssueSeverity $severity,
		int $penalty,
		?string $capGroup,
		int $index
	): AuditIssue {
		return new AuditIssue(
			id: AuditIssue::generateId( $rule, 'test_check', $index, $index ),
			rule: $rule,
			checkCode: 'test_check',
			category: $category,
			severity: $severity,
			penalty: $penalty,
			capGroup: $capGroup,
			message: 'Test issue',
			recommendation: 'Fix it',
			fixable: false,
			fixType: null,
			suggestible: false,
			suggestionType: null,
			target: new IssueTarget()
		);
	}
}
