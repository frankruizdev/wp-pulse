<?php
/**
 * Safe auto-fixer setting <img> alt text strictly via WP_HTML_Tag_Processor.
 *
 * @package WpPulse\Fixer\Fixers
 */

declare(strict_types=1);

namespace WpPulse\Fixer\Fixers;

use WpPulse\Domain\AuditContext;
use WpPulse\Domain\FixType;
use WpPulse\Fixer\FixerInterface;
use WpPulse\Fixer\FixResult;

defined( 'ABSPATH' ) || exit;

/**
 * Updates an image's alt attribute inside post_content via WP_HTML_Tag_Processor
 * without re-serializing Gutenberg block JSON comments, and enforces separate
 * attachment edit_post authorization before optional Media Library meta sync (TM-05).
 */
final class SetImageAltFixer implements FixerInterface {
	/**
	 * Maximum sanitized alt text length (TM-03 & WCAG best practice).
	 */
	public const MAX_LENGTH = 125;

	/**
	 * {@inheritDoc}
	 */
	public function getFixType(): FixType {
		return FixType::SetImageAlt;
	}

	/**
	 * {@inheritDoc}
	 */
	public function prepare( \WP_Post $post, array $payload ): FixResult|\WP_Error {
		if ( ! isset( $payload['alt'] ) || ! is_string( $payload['alt'] ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'A non-empty alt string is required for set-image-alt.', 'wp-pulse' ),
				[ 'status' => 400 ]
			);
		}

		$sanitizedAlt = self::sanitizeAlt( $payload['alt'] );
		if ( '' === $sanitizedAlt ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'Alt text cannot be empty after HTML and control-character sanitization.', 'wp-pulse' ),
				[ 'status' => 400 ]
			);
		}

		$blockIndex   = isset( $payload['block_index'] ) && is_int( $payload['block_index'] ) && $payload['block_index'] >= 0
			? $payload['block_index']
			: null;
		$attachmentId = isset( $payload['attachment_id'] ) && is_int( $payload['attachment_id'] ) && $payload['attachment_id'] >= 1
			? $payload['attachment_id']
			: null;
		$imageIndex   = isset( $payload['image_index'] ) && is_int( $payload['image_index'] ) && $payload['image_index'] >= 0
			? $payload['image_index']
			: null;
		$imageSrc     = isset( $payload['image_src'] ) && is_string( $payload['image_src'] ) && '' !== trim( $payload['image_src'] )
			? trim( $payload['image_src'] )
			: null;
		$syncLibrary  = ! empty( $payload['sync_media_library'] ) && true === $payload['sync_media_library'];

		if ( null === $blockIndex && null === $attachmentId && null === $imageIndex && null === $imageSrc ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'At least one image locator (block_index, attachment_id, image_index, or image_src) is required.', 'wp-pulse' ),
				[ 'status' => 400 ]
			);
		}

		// TM-05 & SEC-07: Verify attachment post_type and enforce separate edit_post authorization before syncing Media Library meta.
		$syncAttachmentId = null;
		if ( $syncLibrary ) {
			if ( null === $attachmentId ) {
				return new \WP_Error(
					'rest_invalid_param',
					__( 'attachment_id is required when sync_media_library is true.', 'wp-pulse' ),
					[ 'status' => 400 ]
				);
			}

			if ( 'attachment' !== get_post_type( $attachmentId ) ) {
				return new \WP_Error(
					'rest_invalid_param',
					__( 'attachment_id must reference a valid Media Library attachment.', 'wp-pulse' ),
					[ 'status' => 400 ]
				);
			}

			if ( ! current_user_can( 'edit_post', $attachmentId ) ) {
				return new \WP_Error(
					'wp_pulse_forbidden',
					__( 'You do not have permission to edit the referenced Media Library attachment.', 'wp-pulse' ),
					[ 'status' => 403 ]
				);
			}

			$syncAttachmentId = $attachmentId;
		}

		$content           = (string) $post->post_content;
		$targetImgPosition = $this->resolveTargetImageOrdinal( $content, $blockIndex, $attachmentId, $imageIndex, $imageSrc );

		if ( null === $targetImgPosition ) {
			return new \WP_Error(
				'wp_pulse_fix_target_not_found',
				__( 'The target image could not be located in the post content.', 'wp-pulse' ),
				[ 'status' => 422 ]
			);
		}

		$processor = new \WP_HTML_Tag_Processor( $content );
		$ordinal   = 0;
		$updated   = false;
		$alreadyOk = false;

		while ( $processor->next_tag( [ 'tag_name' => 'IMG' ] ) ) {
			if ( $ordinal === $targetImgPosition ) {
				$currentAlt = $processor->get_attribute( 'alt' );
				if ( is_string( $currentAlt ) && $currentAlt === $sanitizedAlt ) {
					$alreadyOk = true;
				} else {
					$processor->set_attribute( 'alt', $sanitizedAlt );
					$updated = true;
				}
				break;
			}
			++$ordinal;
		}

		if ( ! $updated && ! $alreadyOk ) {
			return new \WP_Error(
				'wp_pulse_fix_target_not_found',
				__( 'The target image could not be updated in the post content.', 'wp-pulse' ),
				[ 'status' => 422 ]
			);
		}

		if ( $alreadyOk && null === $syncAttachmentId ) {
			return new FixResult(
				changed: false,
				changesApplied: 0,
				summary: __( 'Target image already has the specified alt text.', 'wp-pulse' )
			);
		}

		return new FixResult(
			changed: $updated || null !== $syncAttachmentId,
			changesApplied: 1,
			summary: __( 'Updated image alt text safely via WP_HTML_Tag_Processor.', 'wp-pulse' ),
			updatedPostContent: $updated ? $processor->get_updated_html() : null,
			syncAttachmentId: $syncAttachmentId,
			syncAttachmentAlt: null !== $syncAttachmentId ? $sanitizedAlt : null
		);
	}

	/**
	 * Strips HTML tags, ASCII control characters, collapses whitespace, and clamps <= 125 chars.
	 *
	 * @param string $raw Raw alt text input.
	 * @return string
	 */
	public static function sanitizeAlt( string $raw ): string {
		$stripped = wp_strip_all_tags( $raw, true );
		$noCtrl   = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $stripped );
		$collapse = (string) preg_replace( '/\s+/u', ' ', $noCtrl );
		$trimmed  = trim( $collapse );

		if ( mb_strlen( $trimmed, 'UTF-8' ) > self::MAX_LENGTH ) {
			$trimmed = trim( mb_substr( $trimmed, 0, self::MAX_LENGTH, 'UTF-8' ) );
		}

		return $trimmed;
	}

	/**
	 * Maps structural locators (block_index, attachment_id, image_index, image_src)
	 * to the 0-based document-order <img> tag ordinal so a single WP_HTML_Tag_Processor
	 * pass mutates post_content without touching Gutenberg block JSON comments.
	 *
	 * @param string      $content      Raw post_content.
	 * @param int|null    $blockIndex   Zero-based top-level block index.
	 * @param int|null    $attachmentId Attachment ID.
	 * @param int|null    $imageIndex   Zero-based document <img> ordinal.
	 * @param string|null $imageSrc     Exact image src string.
	 * @return int|null Zero-based <img> ordinal or null if not found.
	 */
	private function resolveTargetImageOrdinal(
		string $content,
		?int $blockIndex,
		?int $attachmentId,
		?int $imageIndex,
		?string $imageSrc
	): ?int {
		// 1. Direct document-order image_index or exact image_src scan.
		if ( null !== $imageIndex || null !== $imageSrc ) {
			$processor = new \WP_HTML_Tag_Processor( $content );
			$ordinal   = 0;

			while ( $processor->next_tag( [ 'tag_name' => 'IMG' ] ) ) {
				if ( null !== $imageIndex && $ordinal === $imageIndex ) {
					return $ordinal;
				}
				if ( null !== $imageSrc ) {
					$src = $processor->get_attribute( 'src' );
					if ( is_string( $src ) && trim( $src ) === $imageSrc ) {
						return $ordinal;
					}
				}
				++$ordinal;
			}
		}

		// 2. Map all <img> tags via parse_blocks() preserving top-level blockIndex & block attachment IDs.
		$blocks   = function_exists( 'parse_blocks' ) ? parse_blocks( $content ) : [];
		$records  = [];
		$ordinal  = 0;
		$topIndex = 0;

		foreach ( $blocks as $block ) {
			if ( $this->isEmptyFreeformBlock( $block ) ) {
				continue;
			}
			$this->collectImageRecords( $block, $topIndex, 1, $ordinal, $records );
			++$topIndex;
		}

		// Prefer exact match on both block_index and attachment_id when both supplied.
		if ( null !== $blockIndex && null !== $attachmentId ) {
			foreach ( $records as $record ) {
				if ( $record['blockIndex'] === $blockIndex && $record['attachmentId'] === $attachmentId ) {
					return $record['ordinal'];
				}
			}
		}

		// Next prefer block_index match.
		if ( null !== $blockIndex ) {
			foreach ( $records as $record ) {
				if ( $record['blockIndex'] === $blockIndex ) {
					return $record['ordinal'];
				}
			}
		}

		// Fallback to attachment_id match (via block attrs or wp-image-{id} class).
		if ( null !== $attachmentId ) {
			foreach ( $records as $record ) {
				if ( $record['attachmentId'] === $attachmentId ) {
					return $record['ordinal'];
				}
			}
		}

		return null;
	}

	/**
	 * Collects document-order image records across parsed blocks.
	 *
	 * @param array<string, mixed>                                             $block         Parsed block.
	 * @param int                                                              $topBlockIndex Top-level block index.
	 * @param int                                                              $depth         Recursion depth.
	 * @param int                                                              $ordinal       Running <img> ordinal.
	 * @param list<array{ordinal: int, blockIndex: int, attachmentId: int|null}> $records       Output records.
	 * @return void
	 */
	private function collectImageRecords(
		array $block,
		int $topBlockIndex,
		int $depth,
		int &$ordinal,
		array &$records
	): void {
		if ( $depth > AuditContext::MAX_BLOCK_DEPTH ) {
			return;
		}

		$blockName    = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : null;
		$innerHtml    = isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ? $block['innerHTML'] : '';
		$blockAttId   = null;
		if (
			'core/image' === $blockName
			&& isset( $block['attrs'] )
			&& is_array( $block['attrs'] )
			&& isset( $block['attrs']['id'] )
			&& is_numeric( $block['attrs']['id'] )
			&& (int) $block['attrs']['id'] > 0
		) {
			$blockAttId = (int) $block['attrs']['id'];
		}

		if ( '' !== $innerHtml ) {
			$processor = new \WP_HTML_Tag_Processor( $innerHtml );
			while ( $processor->next_tag( [ 'tag_name' => 'IMG' ] ) ) {
				$class = $processor->get_attribute( 'class' );
				$attId = $blockAttId;
				if ( null === $attId && is_string( $class ) && 1 === preg_match( '/\bwp-image-(\d+)\b/', $class, $m ) ) {
					$parsed = (int) $m[1];
					$attId  = $parsed > 0 ? $parsed : null;
				}
				$records[] = [
					'ordinal'      => $ordinal,
					'blockIndex'   => $topBlockIndex,
					'attachmentId' => $attId,
				];
				++$ordinal;
			}
		}

		if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			foreach ( $block['innerBlocks'] as $inner ) {
				if ( is_array( $inner ) && ! $this->isEmptyFreeformBlock( $inner ) ) {
					$this->collectImageRecords( $inner, $topBlockIndex, $depth + 1, $ordinal, $records );
				}
			}
		}
	}

	/**
	 * Checks whether a parsed block is an empty whitespace-only freeform block.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return bool
	 */
	private function isEmptyFreeformBlock( array $block ): bool {
		$blockName = $block['blockName'] ?? null;
		$innerHtml = isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ? $block['innerHTML'] : '';

		return null === $blockName && '' === trim( $innerHtml );
	}
}
