<?php
/**
 * Immutable request DTO for editorial draft suggestions.
 *
 * @package WpPulse\Suggestions
 */

declare(strict_types=1);

namespace WpPulse\Suggestions;

use WpPulse\Domain\SuggestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Carries sanitized contextual data extracted from an authorized post for suggestion generation.
 */
final readonly class SuggestionRequest {
	/**
	 * Constructor.
	 *
	 * @param int            $postId          Target post ID.
	 * @param SuggestionType $suggestionType  Allowlisted suggestion type.
	 * @param string         $postTitle       Raw post title.
	 * @param string         $postContent     Raw post content.
	 * @param int|null       $blockIndex      Target top-level block index (for set-image-alt).
	 * @param int|null       $attachmentId    Target attachment ID (for set-image-alt).
	 * @param string         $imageFilename   Extracted image filename or attachment title.
	 * @param string         $imageCaption    Extracted figcaption text if present.
	 * @param string         $surroundingText Nearest preceding heading and adjacent prose context.
	 */
	public function __construct(
		public int $postId,
		public SuggestionType $suggestionType,
		public string $postTitle,
		public string $postContent,
		public ?int $blockIndex = null,
		public ?int $attachmentId = null,
		public string $imageFilename = '',
		public string $imageCaption = '',
		public string $surroundingText = ''
	) {
	}
}
