<?php
/**
 * Immutable result of a safe fixer execution.
 *
 * @package WpPulse\Fixer
 */

declare(strict_types=1);

namespace WpPulse\Fixer;

defined( 'ABSPATH' ) || exit;

/**
 * Value object describing mutations produced by a FixerInterface implementation.
 */
final readonly class FixResult {
	/**
	 * Constructor.
	 *
	 * @param bool        $changed            Whether post fields changed.
	 * @param int         $changesApplied     Number of discrete fixes applied.
	 * @param string      $summary            Human-readable summary of the fix.
	 * @param string|null $updatedPostContent Updated post_content if modified.
	 * @param string|null $updatedPostExcerpt Updated post_excerpt if modified.
	 * @param int|null    $syncAttachmentId   Optional attachment ID to sync _wp_attachment_image_alt.
	 * @param string|null $syncAttachmentAlt  Sanitized alt text to sync if syncAttachmentId is set.
	 */
	public function __construct(
		public bool $changed,
		public int $changesApplied,
		public string $summary,
		public ?string $updatedPostContent = null,
		public ?string $updatedPostExcerpt = null,
		public ?int $syncAttachmentId = null,
		public ?string $syncAttachmentAlt = null
	) {
	}
}
