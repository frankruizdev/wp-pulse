<?php
/**
 * Heading hierarchy & document outline audit rule (WCAG 1.3.1 & 2.4.6).
 *
 * @package WpPulse\Engine\Rules
 */

declare(strict_types=1);

namespace WpPulse\Engine\Rules;

use WpPulse\Domain\AuditContext;
use WpPulse\Domain\AuditIssue;
use WpPulse\Domain\IssueSeverity;
use WpPulse\Domain\IssueTarget;
use WpPulse\Domain\RuleCategory;
use WpPulse\Engine\RuleInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Validates heading outline sequence starting from implicit theme post title H1.
 */
final class HeadingHierarchyRule implements RuleInterface {
	/**
	 * Rule slug.
	 */
	public const SLUG = 'heading-hierarchy';

	/**
	 * {@inheritDoc}
	 */
	public function getSlug(): string {
		return self::SLUG;
	}

	/**
	 * {@inheritDoc}
	 */
	public function getCategory(): RuleCategory {
		return RuleCategory::Accessibility;
	}

	/**
	 * {@inheritDoc}
	 */
	public function evaluate( AuditContext $context ): array {
		$issues        = [];
		$occurrence    = 0;
		$previousLevel = 1;
		$blockIndex    = 0;

		foreach ( $context->parsedBlocks as $block ) {
			if ( $this->isEmptyFreeformBlock( $block ) ) {
				continue;
			}

			$this->walkBlock( $block, $blockIndex, 1, $previousLevel, $issues, $occurrence );
			++$blockIndex;
		}

		return $issues;
	}

	/**
	 * Walks blocks recursively in document order.
	 *
	 * @param array<string, mixed> $block         Parsed block.
	 * @param int                  $topBlockIndex Zero-based top-level block index.
	 * @param int                  $depth         Current depth.
	 * @param int                  $previousLevel Previous valid heading level (starts at implicit 1).
	 * @param list<AuditIssue>     $issues        Accumulated issues.
	 * @param int                  $occurrence    Rule occurrence counter.
	 * @return void
	 */
	private function walkBlock(
		array $block,
		int $topBlockIndex,
		int $depth,
		int &$previousLevel,
		array &$issues,
		int &$occurrence
	): void {
		if ( $depth > AuditContext::MAX_BLOCK_DEPTH ) {
			return;
		}

		$blockName = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : null;
		if ( 'core/code' === $blockName || 'core/preformatted' === $blockName ) {
			return;
		}

		$innerHtml = isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ? $block['innerHTML'] : '';
		if ( '' !== $innerHtml ) {
			$this->scanHtml( $innerHtml, $topBlockIndex, $blockName, $previousLevel, $issues, $occurrence );
		}

		if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			foreach ( $block['innerBlocks'] as $innerBlock ) {
				if ( is_array( $innerBlock ) && ! $this->isEmptyFreeformBlock( $innerBlock ) ) {
					$this->walkBlock( $innerBlock, $topBlockIndex, $depth + 1, $previousLevel, $issues, $occurrence );
				}
			}
		}
	}

	/**
	 * Scans an HTML fragment for h1-h6 headings using WP_HTML_Tag_Processor.
	 *
	 * @param string           $html          HTML fragment.
	 * @param int              $topBlockIndex Top-level block index.
	 * @param string|null      $blockName     Current block name.
	 * @param int              $previousLevel Previous heading level.
	 * @param list<AuditIssue> $issues        Accumulated issues.
	 * @param int              $occurrence    Occurrence counter.
	 * @return void
	 */
	private function scanHtml(
		string $html,
		int $topBlockIndex,
		?string $blockName,
		int &$previousLevel,
		array &$issues,
		int &$occurrence
	): void {
		$processor     = new \WP_HTML_Tag_Processor( $html );
		$inCodeDepth   = 0;
		$openLevel     = null;
		$headingText   = '';
		$hasImgWithAlt = false;

		while ( $processor->next_token() ) {
			$tokenType = $processor->get_token_type();

			if ( '#text' === $tokenType ) {
				if ( 0 === $inCodeDepth && null !== $openLevel ) {
					$headingText .= $processor->get_modifiable_text();
				}
				continue;
			}

			if ( '#tag' !== $tokenType ) {
				continue;
			}

			$tagName = strtoupper( (string) $processor->get_tag() );

			if ( 'PRE' === $tagName || 'CODE' === $tagName ) {
				if ( $processor->is_tag_closer() ) {
					$inCodeDepth = max( 0, $inCodeDepth - 1 );
				} else {
					++$inCodeDepth;
				}
				continue;
			}

			if ( $inCodeDepth > 0 ) {
				continue;
			}

			if ( null !== $openLevel && 'IMG' === $tagName && ! $processor->is_tag_closer() ) {
				$alt = $processor->get_attribute( 'alt' );
				if ( is_string( $alt ) && '' !== trim( html_entity_decode( $alt, ENT_QUOTES, 'UTF-8' ) ) ) {
					$hasImgWithAlt = true;
				}
				continue;
			}

			if ( 1 === preg_match( '/^H([1-6])$/', $tagName, $matches ) ) {
				$level = (int) $matches[1];

				if ( $processor->is_tag_closer() ) {
					if ( $openLevel === $level ) {
						$this->evaluateHeading(
							$level,
							$headingText,
							$hasImgWithAlt,
							$topBlockIndex,
							$blockName,
							$previousLevel,
							$issues,
							$occurrence
						);
						$openLevel     = null;
						$headingText   = '';
						$hasImgWithAlt = false;
					}
				} else {
					if ( null !== $openLevel ) {
						$this->evaluateHeading(
							$openLevel,
							$headingText,
							$hasImgWithAlt,
							$topBlockIndex,
							$blockName,
							$previousLevel,
							$issues,
							$occurrence
						);
					}
					$openLevel     = $level;
					$headingText   = '';
					$hasImgWithAlt = false;
				}
			}
		}

		if ( null !== $openLevel ) {
			$this->evaluateHeading(
				$openLevel,
				$headingText,
				$hasImgWithAlt,
				$topBlockIndex,
				$blockName,
				$previousLevel,
				$issues,
				$occurrence
			);
		}
	}

	/**
	 * Applies the outline state machine to a single heading element.
	 *
	 * @param int              $level         Heading level (1-6).
	 * @param string           $rawText       Collected text inside heading.
	 * @param bool             $hasImgWithAlt Whether heading contains an image with non-empty alt.
	 * @param int              $topBlockIndex Top-level block index.
	 * @param string|null      $blockName     Current block name.
	 * @param int              $previousLevel Previous valid heading level.
	 * @param list<AuditIssue> $issues        Accumulated issues.
	 * @param int              $occurrence    Occurrence counter.
	 * @return void
	 */
	private function evaluateHeading(
		int $level,
		string $rawText,
		bool $hasImgWithAlt,
		int $topBlockIndex,
		?string $blockName,
		int &$previousLevel,
		array &$issues,
		int &$occurrence
	): void {
		$decoded    = html_entity_decode( $rawText, ENT_QUOTES, 'UTF-8' );
		$normalized = (string) preg_replace( '/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', $decoded );
		$selector   = 'h' . $level;
		$snippet    = sprintf( '<h%1$d>%2$s</h%1$d>', $level, mb_substr( $normalized, 0, 100, 'UTF-8' ) );
		$target     = new IssueTarget(
			blockIndex: $topBlockIndex,
			blockName: $blockName,
			selector: $selector,
			attachmentId: null,
			snippet: $snippet
		);

		// 1. Empty heading does not advance previousLevel.
		if ( '' === $normalized && ! $hasImgWithAlt ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'empty_heading', $topBlockIndex, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'empty_heading',
				category: RuleCategory::Accessibility,
				severity: IssueSeverity::Warning,
				penalty: 10,
				capGroup: null,
				message: sprintf(
					/* translators: %d: heading level 1-6. */
					__( 'Empty H%d heading found in post content.', 'wp-pulse' ),
					$level
				),
				recommendation: __( 'Remove empty heading blocks or add meaningful heading text so screen-reader navigation landmarks remain accurate.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: $target
			);
			return;
		}

		// 2. Body H1 check.
		if ( 1 === $level ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'h1_in_post_body', $topBlockIndex, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'h1_in_post_body',
				category: RuleCategory::Accessibility,
				severity: IssueSeverity::Warning,
				penalty: 15,
				capGroup: null,
				message: __( 'Post body contains an H1 heading, competing with the page title H1.', 'wp-pulse' ),
				recommendation: __( 'Change this heading to H2 (or a sub-level) so the post title remains the single top-level H1.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: $target
			);

			$previousLevel = 1;
			return;
		}

		// 3. Skipped heading level check.
		if ( $level > $previousLevel + 1 ) {
			$expected = $previousLevel + 1;
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'skipped_heading_level', $topBlockIndex, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'skipped_heading_level',
				category: RuleCategory::Accessibility,
				severity: IssueSeverity::Warning,
				penalty: 12,
				capGroup: null,
				message: sprintf(
					/* translators: %1$d: previous heading level, %2$d: current heading level. */
					__( 'Heading level skipped from H%1$d to H%2$d.', 'wp-pulse' ),
					$previousLevel,
					$level
				),
				recommendation: sprintf(
					/* translators: %d: expected heading level. */
					__( 'Change this heading to H%d to preserve a logical document outline.', 'wp-pulse' ),
					$expected
				),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: $target
			);
		}

		$previousLevel = $level;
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
