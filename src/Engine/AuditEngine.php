<?php
/**
 * Deterministic audit orchestrator.
 *
 * @package WpPulse\Engine
 */

declare(strict_types=1);

namespace WpPulse\Engine;

use WpPulse\Domain\AuditContext;
use WpPulse\Domain\AuditIssue;
use WpPulse\Domain\AuditReport;

defined( 'ABSPATH' ) || exit;

/**
 * Runs all registered RuleInterface implementations against an immutable AuditContext
 * and builds a scored AuditReport.
 */
final class AuditEngine {
	/**
	 * Ruleset and schema version matching SEO_AUDIT_RULES_SPEC.md.
	 */
	public const RULESET_VERSION = AuditContext::RULESET_VERSION;

	/**
	 * Schema version alias for API serialization.
	 */
	public const SCHEMA_VERSION = self::RULESET_VERSION;

	/**
	 * Registered audit rules.
	 *
	 * @var list<RuleInterface>
	 */
	private array $rules;

	/**
	 * Constructor.
	 *
	 * @param iterable<RuleInterface> $rules           Audit rule instances.
	 * @param ScoreCalculator         $scoreCalculator Score calculator.
	 */
	public function __construct(
		iterable $rules,
		private readonly ScoreCalculator $scoreCalculator
	) {
		$this->rules = [];
		foreach ( $rules as $rule ) {
			$this->rules[] = $rule;
		}
	}

	/**
	 * Evaluates all active rules deterministically and returns an immutable AuditReport.
	 *
	 * @param AuditContext $context Immutable input snapshot.
	 * @return AuditReport
	 */
	public function evaluate( AuditContext $context ): AuditReport {
		$startNs = hrtime( true );

		/**
		 * Filters the list of active RuleInterface instances evaluated by AuditEngine.
		 *
		 * @param list<RuleInterface> $rules   Registered rules.
		 * @param AuditContext        $context Current audit context.
		 */
		$filteredRules = function_exists( 'apply_filters' )
			? apply_filters( 'wp_pulse_audit_rules', $this->rules, $context )
			: $this->rules;

		$activeRules = is_array( $filteredRules ) ? $filteredRules : $this->rules;

		/** @var list<AuditIssue> $issues */
		$issues = [];

		foreach ( $activeRules as $rule ) {
			if ( ! $rule instanceof RuleInterface ) {
				continue;
			}

			foreach ( $rule->evaluate( $context ) as $issue ) {
				if ( $issue instanceof AuditIssue ) {
					$issues[] = $issue;
				}
			}
		}

		$scored     = $this->scoreCalculator->calculate( $issues );
		$durationMs = ( hrtime( true ) - $startNs ) / 1_000_000;

		return new AuditReport(
			postId: $context->postId,
			postTitle: $context->title,
			postType: $context->postType,
			postStatus: $context->postStatus,
			schemaVersion: self::SCHEMA_VERSION,
			contentHash: $context->contentHash,
			auditedAt: gmdate( 'c' ),
			cached: false,
			engineDurationMs: round( $durationMs, 2 ),
			score: $scored['score'],
			grade: $scored['grade'],
			categoryScores: $scored['category_scores'],
			issueCounts: $scored['issue_counts'],
			issues: $issues
		);
	}
}
