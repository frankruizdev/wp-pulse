<?php
/**
 * Calibrated deterministic scoring calculator.
 *
 * @package WpPulse\Engine
 */

declare(strict_types=1);

namespace WpPulse\Engine;

use WpPulse\Domain\AuditIssue;
use WpPulse\Domain\HealthGrade;
use WpPulse\Domain\IssueSeverity;
use WpPulse\Domain\RuleCategory;

defined( 'ABSPATH' ) || exit;

/**
 * Computes capped per-rule penalties, category sub-scores, and weighted overall score
 * matching docs/SEO_AUDIT_RULES_SPEC.md Section 4.
 */
final class ScoreCalculator {
	/**
	 * Weighted category contributions summing to 1.00.
	 *
	 * @var array<string, float>
	 */
	private const CATEGORY_WEIGHTS = [
		'accessibility' => 0.30,
		'seo'           => 0.25,
		'performance'   => 0.20,
		'editorial'     => 0.25,
	];

	/**
	 * Maximum penalty points allowed per rule slug.
	 *
	 * @var array<string, int>
	 */
	private const RULE_CAPS = [
		'missing-image-alt'     => 60,
		'heading-hierarchy'     => 40,
		'meta-completeness'     => 100,
		'block-payload-budget'  => 100,
		'link-hygiene'          => 55,
		'readability-structure' => 45,
	];

	/**
	 * Sub-group penalty caps for multi-faceted rules.
	 *
	 * @var array<string, array<string, int>>
	 */
	private const SUB_GROUP_CAPS = [
		'meta-completeness'     => [
			'title'          => 35,
			'excerpt'        => 40,
			'featured_image' => 25,
		],
		'block-payload-budget'  => [
			'block_count'   => 30,
			'nesting_depth' => 30,
			'media_embeds'  => 40,
		],
		'readability-structure' => [
			'long_paragraphs' => 25,
			'subheadings'     => 20,
		],
	];

	/**
	 * Computes overall score, grade, category sub-scores, and severity counts from emitted issues.
	 *
	 * @param list<AuditIssue> $issues Emitted issues across all rules.
	 * @return array{
	 *     score: int,
	 *     grade: HealthGrade,
	 *     category_scores: array{accessibility: int, seo: int, performance: int, editorial: int},
	 *     issue_counts: array{critical: int, warning: int, info: int, total: int}
	 * }
	 */
	public function calculate( array $issues ): array {
		$issuesByRule     = [];
		$ruleToCategory   = [];
		$issueCounts      = [
			'critical' => 0,
			'warning'  => 0,
			'info'     => 0,
			'total'    => 0,
		];

		foreach ( $issues as $issue ) {
			$issuesByRule[ $issue->rule ][] = $issue;
			$ruleToCategory[ $issue->rule ] = $issue->category->value;

			switch ( $issue->severity ) {
				case IssueSeverity::Critical:
					++$issueCounts['critical'];
					break;
				case IssueSeverity::Warning:
					++$issueCounts['warning'];
					break;
				case IssueSeverity::Info:
					++$issueCounts['info'];
					break;
			}

			++$issueCounts['total'];
		}

		$categoryPenalties = [
			RuleCategory::Accessibility->value => 0,
			RuleCategory::Seo->value           => 0,
			RuleCategory::Performance->value   => 0,
			RuleCategory::Editorial->value     => 0,
		];

		foreach ( $issuesByRule as $ruleSlug => $ruleIssues ) {
			$rawRulePenalty = 0;

			if ( isset( self::SUB_GROUP_CAPS[ $ruleSlug ] ) ) {
				$groupSums  = [];
				$ungrouped  = 0;
				$groupCaps  = self::SUB_GROUP_CAPS[ $ruleSlug ];

				foreach ( $ruleIssues as $issue ) {
					$penalty = max( 0, $issue->penalty );
					if ( null !== $issue->capGroup && isset( $groupCaps[ $issue->capGroup ] ) ) {
						$groupSums[ $issue->capGroup ] = ( $groupSums[ $issue->capGroup ] ?? 0 ) + $penalty;
					} else {
						$ungrouped += $penalty;
					}
				}

				foreach ( $groupSums as $groupKey => $groupSum ) {
					$rawRulePenalty += min( $groupCaps[ $groupKey ], $groupSum );
				}

				$rawRulePenalty += $ungrouped;
			} else {
				foreach ( $ruleIssues as $issue ) {
					$rawRulePenalty += max( 0, $issue->penalty );
				}
			}

			$ruleCap           = self::RULE_CAPS[ $ruleSlug ] ?? 100;
			$cappedRulePenalty = min( $ruleCap, $rawRulePenalty );
			$categoryKey       = $ruleToCategory[ $ruleSlug ];

			$categoryPenalties[ $categoryKey ] += $cappedRulePenalty;
		}

		$categoryScores = [
			'accessibility' => max( 0, min( 100, 100 - $categoryPenalties['accessibility'] ) ),
			'seo'           => max( 0, min( 100, 100 - $categoryPenalties['seo'] ) ),
			'performance'   => max( 0, min( 100, 100 - $categoryPenalties['performance'] ) ),
			'editorial'     => max( 0, min( 100, 100 - $categoryPenalties['editorial'] ) ),
		];

		$weighted =
			( self::CATEGORY_WEIGHTS['accessibility'] * $categoryScores['accessibility'] )
			+ ( self::CATEGORY_WEIGHTS['seo'] * $categoryScores['seo'] )
			+ ( self::CATEGORY_WEIGHTS['performance'] * $categoryScores['performance'] )
			+ ( self::CATEGORY_WEIGHTS['editorial'] * $categoryScores['editorial'] );

		$overall = max( 0, min( 100, (int) round( $weighted, 0, PHP_ROUND_HALF_UP ) ) );

		return [
			'score'           => $overall,
			'grade'           => HealthGrade::fromScore( $overall ),
			'category_scores' => $categoryScores,
			'issue_counts'    => $issueCounts,
		];
	}
}
