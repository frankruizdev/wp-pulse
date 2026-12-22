<?php
/**
 * Readability & structural scannability audit rule.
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
 * Checks for wall-of-text paragraphs (> 150 words) and missing/sparse subheadings in long-form posts.
 */
final class ReadabilityStructureRule implements RuleInterface {
	/**
	 * Rule slug.
	 */
	public const SLUG = 'readability-structure';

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
		return RuleCategory::Editorial;
	}

	/**
	 * {@inheritDoc}
	 */
	public function evaluate( AuditContext $context ): array {
		$issues          = [];
		$occurrence      = 0;
		$totalWords      = 0;
		$subheadingCount = 0;
		$blockIndex      = 0;

		foreach ( $context->parsedBlocks as $block ) {
			if ( $this->isEmptyFreeformBlock( $block ) ) {
				continue;
			}

			$this->walkBlock( $block, $blockIndex, 1, $totalWords, $subheadingCount, $issues, $occurrence );
			++$blockIndex;
		}

		// Subheadings sub-group (cap: 20).
		if ( $totalWords > 400 && 0 === $subheadingCount ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'missing_subheadings_long_post', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'missing_subheadings_long_post',
				category: RuleCategory::Editorial,
				severity: IssueSeverity::Warning,
				penalty: 20,
				capGroup: 'subheadings',
				message: sprintf(
					/* translators: %d: total post word count. */
					__( 'Long-form post (%d words) contains no H2–H6 subheadings.', 'wp-pulse' ),
					$totalWords
				),
				recommendation: __( 'Break long articles into scannable sections with descriptive H2 and H3 subheadings every 250–400 words.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'post_content' )
			);
		} elseif ( $totalWords > 900 && $subheadingCount > 0 && ( $totalWords / $subheadingCount ) > 450.0 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'sparse_subheadings_long_post', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'sparse_subheadings_long_post',
				category: RuleCategory::Editorial,
				severity: IssueSeverity::Info,
				penalty: 10,
				capGroup: 'subheadings',
				message: sprintf(
					/* translators: %1$d: total word count, %2$d: subheading count. */
					__( 'Subheadings are sparse (%1$d words across %2$d subheadings; > 450 words per section).', 'wp-pulse' ),
					$totalWords,
					$subheadingCount
				),
				recommendation: __( 'Add additional H2/H3 subheadings so readers can quickly scan major sections of the article.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'post_content' )
			);
		}

		return $issues;
	}

	/**
	 * Recursively walks blocks excluding code/preformatted blocks.
	 *
	 * @param array<string, mixed> $block           Parsed block.
	 * @param int                  $topBlockIndex   Top-level block index.
	 * @param int                  $depth           Current recursion depth.
	 * @param int                  $totalWords      Accumulated prose word count.
	 * @param int                  $subheadingCount Count of non-empty H2-H6 subheadings.
	 * @param list<AuditIssue>     $issues          Accumulated issues.
	 * @param int                  $occurrence      Rule occurrence counter.
	 * @return void
	 */
	private function walkBlock(
		array $block,
		int $topBlockIndex,
		int $depth,
		int &$totalWords,
		int &$subheadingCount,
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
			$this->scanHtml( $innerHtml, $topBlockIndex, $blockName, $totalWords, $subheadingCount, $issues, $occurrence );
		}

		if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			foreach ( $block['innerBlocks'] as $innerBlock ) {
				if ( is_array( $innerBlock ) && ! $this->isEmptyFreeformBlock( $innerBlock ) ) {
					$this->walkBlock( $innerBlock, $topBlockIndex, $depth + 1, $totalWords, $subheadingCount, $issues, $occurrence );
				}
			}
		}
	}

	/**
	 * Scans an HTML fragment for paragraphs, prose word counts, and H2-H6 subheadings.
	 *
	 * @param string           $html            HTML fragment.
	 * @param int              $topBlockIndex   Top-level block index.
	 * @param string|null      $blockName       Current block name.
	 * @param int              $totalWords      Accumulated word count.
	 * @param int              $subheadingCount Accumulated subheading count.
	 * @param list<AuditIssue> $issues          Accumulated issues.
	 * @param int              $occurrence      Occurrence counter.
	 * @return void
	 */
	private function scanHtml(
		string $html,
		int $topBlockIndex,
		?string $blockName,
		int &$totalWords,
		int &$subheadingCount,
		array &$issues,
		int &$occurrence
	): void {
		$processor         = new \WP_HTML_Tag_Processor( $html );
		$inCodeDepth       = 0;
		$inParagraph       = false;
		$paragraphText     = '';
		$openSubheadingTag = null;
		$subheadingText    = '';
		$proseBuffer       = '';

		while ( $processor->next_token() ) {
			$tokenType = $processor->get_token_type();

			if ( '#text' === $tokenType ) {
				if ( 0 === $inCodeDepth ) {
					$chunk        = $processor->get_modifiable_text();
					$proseBuffer .= $chunk;

					if ( $inParagraph ) {
						$paragraphText .= $chunk;
					}
					if ( null !== $openSubheadingTag ) {
						$subheadingText .= $chunk;
					}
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

			// Preserve word boundaries across block-level or separating tags.
			if ( in_array( $tagName, [ 'P', 'BR', 'LI', 'DIV', 'BLOCKQUOTE', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'TD', 'TH' ], true ) ) {
				$proseBuffer .= ' ';
				if ( $inParagraph && 'BR' === $tagName ) {
					$paragraphText .= ' ';
				}
			}

			if ( 'P' === $tagName ) {
				if ( $processor->is_tag_closer() ) {
					if ( $inParagraph ) {
						$this->evaluateParagraph( $paragraphText, $topBlockIndex, $blockName, $issues, $occurrence );
						$inParagraph   = false;
						$paragraphText = '';
					}
				} else {
					if ( $inParagraph ) {
						$this->evaluateParagraph( $paragraphText, $topBlockIndex, $blockName, $issues, $occurrence );
					}
					$inParagraph   = true;
					$paragraphText = '';
				}
				continue;
			}

			if ( in_array( $tagName, [ 'H2', 'H3', 'H4', 'H5', 'H6' ], true ) ) {
				if ( $processor->is_tag_closer() ) {
					if ( $openSubheadingTag === $tagName ) {
						if ( '' !== trim( html_entity_decode( $subheadingText, ENT_QUOTES, 'UTF-8' ) ) ) {
							++$subheadingCount;
						}
						$openSubheadingTag = null;
						$subheadingText    = '';
					}
				} else {
					$openSubheadingTag = $tagName;
					$subheadingText    = '';
				}
			}
		}

		if ( $inParagraph ) {
			$this->evaluateParagraph( $paragraphText, $topBlockIndex, $blockName, $issues, $occurrence );
		}

		if ( null !== $openSubheadingTag && '' !== trim( html_entity_decode( $subheadingText, ENT_QUOTES, 'UTF-8' ) ) ) {
			++$subheadingCount;
		}

		$totalWords += $this->countUnicodeWords( $proseBuffer );
	}

	/**
	 * Evaluates a single paragraph's word count against the 150-word wall-of-text threshold.
	 *
	 * @param string           $rawText       Paragraph text.
	 * @param int              $topBlockIndex Top-level block index.
	 * @param string|null      $blockName     Current block name.
	 * @param list<AuditIssue> $issues        Accumulated issues.
	 * @param int              $occurrence    Occurrence counter.
	 * @return void
	 */
	private function evaluateParagraph(
		string $rawText,
		int $topBlockIndex,
		?string $blockName,
		array &$issues,
		int &$occurrence
	): void {
		$wordCount = $this->countUnicodeWords( $rawText );
		if ( $wordCount <= 150 ) {
			return;
		}

		$cleanPreview = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $rawText, ENT_QUOTES, 'UTF-8' ) ) );

		$issues[] = new AuditIssue(
			id: AuditIssue::generateId( self::SLUG, 'wall_of_text_paragraph', $topBlockIndex, $occurrence++ ),
			rule: self::SLUG,
			checkCode: 'wall_of_text_paragraph',
			category: RuleCategory::Editorial,
			severity: IssueSeverity::Info,
			penalty: 10,
			capGroup: 'long_paragraphs',
			message: sprintf(
				/* translators: %1$d: 1-based block number, %2$d: paragraph word count. */
				__( 'Paragraph in block #%1$d is %2$d words long (recommended <= 150 words).', 'wp-pulse' ),
				$topBlockIndex + 1,
				$wordCount
			),
			recommendation: __( 'Split long paragraphs into shorter, focused blocks of 2–4 sentences to improve mobile readability and scannability.', 'wp-pulse' ),
			fixable: false,
			fixType: null,
			suggestible: false,
			suggestionType: null,
			target: new IssueTarget(
				blockIndex: $topBlockIndex,
				blockName: $blockName,
				selector: 'p',
				attachmentId: null,
				snippet: mb_substr( $cleanPreview, 0, 120, 'UTF-8' )
			)
		);
	}

	/**
	 * Deterministically counts words using Unicode whitespace splitting.
	 *
	 * @param string $text Raw text buffer.
	 * @return int
	 */
	private function countUnicodeWords( string $text ): int {
		$decoded = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$trimmed = trim( $decoded );
		if ( '' === $trimmed ) {
			return 0;
		}

		$words = preg_split( '/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY );

		return is_array( $words ) ? count( $words ) : 0;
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
