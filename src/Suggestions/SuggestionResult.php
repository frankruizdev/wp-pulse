<?php
/**
 * Immutable response DTO for editorial draft suggestions.
 *
 * @package WpPulse\Suggestions
 */

declare(strict_types=1);

namespace WpPulse\Suggestions;

use WpPulse\Domain\SuggestionSource;
use WpPulse\Domain\SuggestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Matches API_CONTRACT.md Section 3.4 response shape verbatim.
 */
final readonly class SuggestionResult {
	/**
	 * Constructor.
	 *
	 * @param int                                                  $postId          Target post ID.
	 * @param SuggestionType                                       $suggestionType  Suggestion slug.
	 * @param SuggestionSource                                     $source          Provenance source.
	 * @param string|null                                          $fallbackReason  Reason code if deterministic fallback, else null.
	 * @param string                                               $suggestion      Sanitized editable draft text.
	 * @param string                                               $rationale       Brief explanation of the suggestion.
	 * @param array{fix_type: string, payload: array<string, mixed>} $applyFixPayload Ready-to-submit POST /fix payload after editor approval.
	 */
	public function __construct(
		public int $postId,
		public SuggestionType $suggestionType,
		public SuggestionSource $source,
		public ?string $fallbackReason,
		public string $suggestion,
		public string $rationale,
		public array $applyFixPayload
	) {
	}

	/**
	 * Serializes the result into the API_CONTRACT.md Section 3.4 JSON envelope.
	 *
	 * @return array{
	 *     post_id: int,
	 *     suggestion_type: string,
	 *     source: string,
	 *     fallback_reason: string|null,
	 *     suggestion: string,
	 *     rationale: string,
	 *     character_count: int,
	 *     requires_confirmation: bool,
	 *     apply_fix_payload: array{fix_type: string, payload: array<string, mixed>}
	 * }
	 */
	public function toArray(): array {
		return [
			'post_id'               => $this->postId,
			'suggestion_type'       => $this->suggestionType->value,
			'source'                => $this->source->value,
			'fallback_reason'       => $this->fallbackReason,
			'suggestion'            => $this->suggestion,
			'rationale'             => $this->rationale,
			'character_count'       => mb_strlen( $this->suggestion, 'UTF-8' ),
			'requires_confirmation' => true,
			'apply_fix_payload'     => $this->applyFixPayload,
		];
	}
}
