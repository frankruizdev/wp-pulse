<?php
/**
 * Immutable audit issue value object.
 *
 * @package WpPulse\Domain
 */

declare(strict_types=1);

namespace WpPulse\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Represents a single deterministic finding produced by an audit rule.
 */
final readonly class AuditIssue {
	/**
	 * Constructor.
	 *
	 * @param string              $id             Deterministic 12-char hex identifier.
	 * @param string              $rule           Rule slug.
	 * @param string              $checkCode      Sub-check identifier for scoring & testing.
	 * @param RuleCategory        $category       Primary scoring category.
	 * @param IssueSeverity       $severity       Severity level.
	 * @param int                 $penalty        Positive point deduction before capping.
	 * @param string|null         $capGroup       Optional sub-group cap key within multi-faceted rules.
	 * @param string              $message        Concise human-readable issue summary.
	 * @param string              $recommendation Actionable remediation guidance.
	 * @param bool                $fixable        Whether an allowlisted safe fix exists.
	 * @param FixType|null        $fixType        Allowlisted fix slug if fixable.
	 * @param bool                $suggestible    Whether AI/deterministic draft suggestion is available.
	 * @param SuggestionType|null $suggestionType Allowlisted suggestion slug if suggestible.
	 * @param IssueTarget         $target         Structural location anchor.
	 */
	public function __construct(
		public string $id,
		public string $rule,
		public string $checkCode,
		public RuleCategory $category,
		public IssueSeverity $severity,
		public int $penalty,
		public ?string $capGroup,
		public string $message,
		public string $recommendation,
		public bool $fixable,
		public ?FixType $fixType,
		public bool $suggestible,
		public ?SuggestionType $suggestionType,
		public IssueTarget $target
	) {
	}

	/**
	 * Generates a deterministic 12-character hex issue identifier.
	 *
	 * @param string   $rule       Rule slug.
	 * @param string   $checkCode  Sub-check identifier.
	 * @param int|null $blockIndex Block index or null for post-level checks.
	 * @param int      $occurrence Zero-based occurrence counter within the rule.
	 * @return string
	 */
	public static function generateId( string $rule, string $checkCode, ?int $blockIndex, int $occurrence ): string {
		$blockKey = null === $blockIndex ? 'post' : (string) $blockIndex;

		return substr( hash( 'sha256', "{$rule}:{$checkCode}:{$blockKey}:{$occurrence}" ), 0, 12 );
	}

	/**
	 * Serializes the issue into the strict API_CONTRACT.md JSON shape (no additional properties).
	 *
	 * @return array{
	 *     id: string,
	 *     rule: string,
	 *     category: string,
	 *     severity: string,
	 *     message: string,
	 *     recommendation: string,
	 *     fixable: bool,
	 *     fix_type: string|null,
	 *     suggestible: bool,
	 *     suggestion_type: string|null,
	 *     target: array{
	 *         block_index: int|null,
	 *         block_name: string|null,
	 *         selector: string|null,
	 *         attachment_id: int|null,
	 *         snippet: string|null
	 *     }
	 * }
	 */
	public function toArray(): array {
		return [
			'id'              => $this->id,
			'rule'            => $this->rule,
			'category'        => $this->category->value,
			'severity'        => $this->severity->value,
			'message'         => $this->message,
			'recommendation'  => $this->recommendation,
			'fixable'         => $this->fixable,
			'fix_type'        => $this->fixType?->value,
			'suggestible'     => $this->suggestible,
			'suggestion_type' => $this->suggestionType?->value,
			'target'          => $this->target->toArray(),
		];
	}

	/**
	 * Rehydrates an AuditIssue from a cached API array representation.
	 *
	 * @param array<string, mixed> $data Cached issue array.
	 * @return self|null Returns null if required fields are malformed.
	 */
	public static function fromArray( array $data ): ?self {
		if (
			! isset( $data['id'], $data['rule'], $data['category'], $data['severity'], $data['message'], $data['recommendation'] )
			|| ! is_string( $data['id'] )
			|| ! is_string( $data['rule'] )
			|| ! is_string( $data['category'] )
			|| ! is_string( $data['severity'] )
			|| ! is_string( $data['message'] )
			|| ! is_string( $data['recommendation'] )
		) {
			return null;
		}

		$category = RuleCategory::tryFrom( $data['category'] );
		$severity = IssueSeverity::tryFrom( $data['severity'] );

		if ( null === $category || null === $severity ) {
			return null;
		}

		$fixType = isset( $data['fix_type'] ) && is_string( $data['fix_type'] )
			? FixType::tryFrom( $data['fix_type'] )
			: null;

		$suggestionType = isset( $data['suggestion_type'] ) && is_string( $data['suggestion_type'] )
			? SuggestionType::tryFrom( $data['suggestion_type'] )
			: null;

		$targetData = isset( $data['target'] ) && is_array( $data['target'] ) ? $data['target'] : [];

		return new self(
			id: $data['id'],
			rule: $data['rule'],
			checkCode: '',
			category: $category,
			severity: $severity,
			penalty: 0,
			capGroup: null,
			message: $data['message'],
			recommendation: $data['recommendation'],
			fixable: (bool) ( $data['fixable'] ?? false ),
			fixType: $fixType,
			suggestible: (bool) ( $data['suggestible'] ?? false ),
			suggestionType: $suggestionType,
			target: IssueTarget::fromArray( $targetData )
		);
	}
}
