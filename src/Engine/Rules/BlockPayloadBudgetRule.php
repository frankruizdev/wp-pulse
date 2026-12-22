<?php
/**
 * Block payload budget & Core Web Vitals performance audit rule.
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
 * Evaluates block count, nesting depth, content size cap, image CLS/LCP attributes,
 * iframe lazy loading, and heavy embed volume.
 */
final class BlockPayloadBudgetRule implements RuleInterface {
	/**
	 * Rule slug.
	 */
	public const SLUG = 'block-payload-budget';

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
		return RuleCategory::Performance;
	}

	/**
	 * {@inheritDoc}
	 */
	public function evaluate( AuditContext $context ): array {
		$issues          = [];
		$occurrence      = 0;
		$totalBlocks     = 0;
		$maxDepth        = 0;
		$depthCapReached = false;
		$imageIndex      = 0;
		$heavyEmbedCount = 0;
		$topBlockIndex   = 0;

		if ( $context->wasContentTruncated ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'content_size_exceeded', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'content_size_exceeded',
				category: RuleCategory::Performance,
				severity: IssueSeverity::Warning,
				penalty: 20,
				capGroup: 'block_count',
				message: __( 'Post markup exceeds the 512 KB audit payload budget and was truncated during inspection.', 'wp-pulse' ),
				recommendation: __( 'Split very large posts into smaller pages or remove bloated inline markup/SVG payloads to protect rendering performance.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'post_content' )
			);
		}

		foreach ( $context->parsedBlocks as $block ) {
			if ( $this->isEmptyFreeformBlock( $block ) ) {
				continue;
			}

			$this->walkBlock(
				$block,
				$topBlockIndex,
				1,
				$totalBlocks,
				$maxDepth,
				$depthCapReached,
				$imageIndex,
				$heavyEmbedCount,
				$issues,
				$occurrence
			);
			++$topBlockIndex;
		}

		// Sub-group 1: block_count (cap: 30).
		if ( $totalBlocks > 100 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'excessive_block_count', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'excessive_block_count',
				category: RuleCategory::Performance,
				severity: IssueSeverity::Warning,
				penalty: 30,
				capGroup: 'block_count',
				message: sprintf(
					/* translators: %d: total recursive block count. */
					__( 'Post contains %d blocks (exceeds 100-block DOM budget).', 'wp-pulse' ),
					$totalBlocks
				),
				recommendation: __( 'Consolidate fragmented blocks or split long multi-part content to reduce DOM size and Interaction to Next Paint (INP) latency.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'post_content' )
			);
		} elseif ( $totalBlocks >= 61 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'high_block_count', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'high_block_count',
				category: RuleCategory::Performance,
				severity: IssueSeverity::Info,
				penalty: 15,
				capGroup: 'block_count',
				message: sprintf(
					/* translators: %d: total recursive block count. */
					__( 'Post contains %d blocks (recommended <= 60 for lean DOM rendering).', 'wp-pulse' ),
					$totalBlocks
				),
				recommendation: __( 'Simplify unnecessary wrapper blocks where possible to keep editor and frontend DOM rendering fast.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'post_content' )
			);
		}

		// Sub-group 2: nesting_depth (cap: 30).
		if ( $depthCapReached || $maxDepth >= 8 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'extreme_block_nesting', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'extreme_block_nesting',
				category: RuleCategory::Performance,
				severity: IssueSeverity::Warning,
				penalty: 30,
				capGroup: 'nesting_depth',
				message: sprintf(
					/* translators: %d: maximum block nesting depth. */
					__( 'Block nesting depth reaches %d levels (recommended <= 5).', 'wp-pulse' ),
					$maxDepth
				),
				recommendation: __( 'Flatten deeply nested Group, Row, and Column containers to prevent layout thrashing and improve Core Web Vitals INP.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'post_content' )
			);
		} elseif ( $maxDepth >= 6 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'deep_block_nesting', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'deep_block_nesting',
				category: RuleCategory::Performance,
				severity: IssueSeverity::Warning,
				penalty: 20,
				capGroup: 'nesting_depth',
				message: sprintf(
					/* translators: %d: maximum block nesting depth. */
					__( 'Block nesting depth is %d levels (recommended <= 5).', 'wp-pulse' ),
					$maxDepth
				),
				recommendation: __( 'Remove redundant wrapper Group/Column blocks to keep DOM depth shallow and maintainable.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'post_content' )
			);
		}

		// Sub-group 3: excessive heavy embeds (cap: 40).
		if ( $heavyEmbedCount > 3 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'excessive_heavy_embeds', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'excessive_heavy_embeds',
				category: RuleCategory::Performance,
				severity: IssueSeverity::Warning,
				penalty: 15,
				capGroup: 'media_embeds',
				message: sprintf(
					/* translators: %d: count of heavy embeds/videos/iframes. */
					__( 'Post includes %d heavy embeds or videos (recommended <= 3).', 'wp-pulse' ),
					$heavyEmbedCount
				),
				recommendation: __( 'Limit third-party embeds and video players per post or replace secondary embeds with facade previews/links to protect LCP and INP.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'iframe, video' )
			);
		}

		return $issues;
	}

	/**
	 * Recursively traverses parsed blocks, counting depth, block total, media, and embeds.
	 *
	 * @param array<string, mixed> $block           Parsed block.
	 * @param int                  $topBlockIndex   Top-level block index.
	 * @param int                  $depth           Current tree depth (1-based).
	 * @param int                  $totalBlocks     Total non-empty blocks counter.
	 * @param int                  $maxDepth        Max observed block depth.
	 * @param bool                 $depthCapReached Whether traversal hit MAX_BLOCK_DEPTH.
	 * @param int                  $imageIndex      1-based image counter across post.
	 * @param int                  $heavyEmbedCount Heavy embed/video/iframe counter.
	 * @param list<AuditIssue>     $issues          Accumulated issues.
	 * @param int                  $occurrence      Rule occurrence counter.
	 * @return void
	 */
	private function walkBlock(
		array $block,
		int $topBlockIndex,
		int $depth,
		int &$totalBlocks,
		int &$maxDepth,
		bool &$depthCapReached,
		int &$imageIndex,
		int &$heavyEmbedCount,
		array &$issues,
		int &$occurrence
	): void {
		if ( $depth > AuditContext::MAX_BLOCK_DEPTH ) {
			$depthCapReached = true;
			return;
		}

		++$totalBlocks;
		if ( $depth > $maxDepth ) {
			$maxDepth = $depth;
		}

		$blockName = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : null;
		$innerHtml = isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ? $block['innerHTML'] : '';

		$isEmbedBlock = 'core/embed' === $blockName;
		$isVideoBlock = 'core/video' === $blockName;

		if ( $isEmbedBlock || $isVideoBlock ) {
			++$heavyEmbedCount;
		}

		if ( '' !== $innerHtml && 'core/code' !== $blockName && 'core/preformatted' !== $blockName ) {
			$this->scanMediaHtml(
				$innerHtml,
				$topBlockIndex,
				$blockName,
				$isEmbedBlock,
				$isVideoBlock,
				$imageIndex,
				$heavyEmbedCount,
				$issues,
				$occurrence
			);
		}

		if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			foreach ( $block['innerBlocks'] as $innerBlock ) {
				if ( is_array( $innerBlock ) && ! $this->isEmptyFreeformBlock( $innerBlock ) ) {
					$this->walkBlock(
						$innerBlock,
						$topBlockIndex,
						$depth + 1,
						$totalBlocks,
						$maxDepth,
						$depthCapReached,
						$imageIndex,
						$heavyEmbedCount,
						$issues,
						$occurrence
					);
				}
			}
		}
	}

	/**
	 * Scans block HTML for <img>, <iframe>, and <video> Core Web Vitals checks.
	 *
	 * @param string           $html            HTML fragment.
	 * @param int              $topBlockIndex   Top-level block index.
	 * @param string|null      $blockName       Current block name.
	 * @param bool             $isEmbedBlock    Whether inside core/embed.
	 * @param bool             $isVideoBlock    Whether inside core/video.
	 * @param int              $imageIndex      1-based image counter.
	 * @param int              $heavyEmbedCount Heavy embed counter.
	 * @param list<AuditIssue> $issues          Accumulated issues.
	 * @param int              $occurrence      Occurrence counter.
	 * @return void
	 */
	private function scanMediaHtml(
		string $html,
		int $topBlockIndex,
		?string $blockName,
		bool $isEmbedBlock,
		bool $isVideoBlock,
		int &$imageIndex,
		int &$heavyEmbedCount,
		array &$issues,
		int &$occurrence
	): void {
		$processor = new \WP_HTML_Tag_Processor( $html );

		while ( $processor->next_tag() ) {
			$tagName = strtoupper( (string) $processor->get_tag() );

			if ( 'IMG' === $tagName ) {
				++$imageIndex;
				$src     = (string) $this->attrString( $processor->get_attribute( 'src' ) );
				$width   = $this->attrString( $processor->get_attribute( 'width' ) );
				$height  = $this->attrString( $processor->get_attribute( 'height' ) );
				$loading = strtolower( trim( (string) $this->attrString( $processor->get_attribute( 'loading' ) ) ) );
				$class   = (string) $this->attrString( $processor->get_attribute( 'class' ) );

				$isPixel = null !== $width
					&& null !== $height
					&& is_numeric( $width )
					&& is_numeric( $height )
					&& (float) $width <= 1.0
					&& (float) $height <= 1.0;

				$path  = (string) wp_parse_url( $src, PHP_URL_PATH );
				$isSvg = str_ends_with( strtolower( $path ), '.svg' );

				$basename = '' !== $path ? basename( $path ) : '';
				$selector = '' !== $basename ? sprintf( "img[src*='%s']", str_replace( "'", '', $basename ) ) : 'img';
				$target   = new IssueTarget(
					blockIndex: $topBlockIndex,
					blockName: $blockName,
					selector: $selector,
					attachmentId: $this->extractAttachmentIdFromClass( $class ),
					snippet: sprintf( '<img src="%s" />', '' !== $basename ? '.../' . $basename : $src )
				);

				// CLS check: missing numeric width or height.
				if ( ! $isPixel && ! $isSvg ) {
					$hasValidWidth  = null !== $width && is_numeric( $width ) && (float) $width > 0;
					$hasValidHeight = null !== $height && is_numeric( $height ) && (float) $height > 0;

					if ( ! $hasValidWidth || ! $hasValidHeight ) {
						$issues[] = new AuditIssue(
							id: AuditIssue::generateId( self::SLUG, 'image_missing_dimensions', $topBlockIndex, $occurrence++ ),
							rule: self::SLUG,
							checkCode: 'image_missing_dimensions',
							category: RuleCategory::Performance,
							severity: IssueSeverity::Warning,
							penalty: 8,
							capGroup: 'media_embeds',
							message: sprintf(
								/* translators: %d: 1-based block number. */
								__( 'Image in block #%d is missing explicit width and height attributes (CLS hazard).', 'wp-pulse' ),
								$topBlockIndex + 1
							),
							recommendation: __( 'Include numeric width and height attributes (or insert via the WordPress Media Library) so browsers reserve layout space before the image loads.', 'wp-pulse' ),
							fixable: false,
							fixType: null,
							suggestible: false,
							suggestionType: null,
							target: $target
						);
					}
				}

				// LCP check: first image within first 2 top-level blocks should not be lazy-loaded.
				if ( 1 === $imageIndex && $topBlockIndex <= 1 && 'lazy' === $loading ) {
					$issues[] = new AuditIssue(
						id: AuditIssue::generateId( self::SLUG, 'first_image_lazy_loaded', $topBlockIndex, $occurrence++ ),
						rule: self::SLUG,
						checkCode: 'first_image_lazy_loaded',
						category: RuleCategory::Performance,
						severity: IssueSeverity::Info,
						penalty: 6,
						capGroup: 'media_embeds',
						message: __( 'Above-the-fold lead image has loading="lazy" set, which can delay Largest Contentful Paint (LCP).', 'wp-pulse' ),
						recommendation: __( 'Remove loading="lazy" from the opening hero image so the browser prioritizes fetching it immediately.', 'wp-pulse' ),
						fixable: false,
						fixType: null,
						suggestible: false,
						suggestionType: null,
						target: $target
					);
				}

				// Below-the-fold lazy loading check ($imageIndex >= 2).
				if ( $imageIndex >= 2 && ! $isPixel ) {
					$hasWpImageClass = 1 === preg_match( '/\bwp-image-\d+\b/', $class );
					if ( 'eager' === $loading || ( 'lazy' !== $loading && ! $hasWpImageClass ) ) {
						$issues[] = new AuditIssue(
							id: AuditIssue::generateId( self::SLUG, 'below_fold_image_not_lazy', $topBlockIndex, $occurrence++ ),
							rule: self::SLUG,
							checkCode: 'below_fold_image_not_lazy',
							category: RuleCategory::Performance,
							severity: IssueSeverity::Info,
							penalty: 6,
							capGroup: 'media_embeds',
							message: sprintf(
								/* translators: %d: 1-based block number. */
								__( 'Below-the-fold image in block #%d is not configured for lazy loading.', 'wp-pulse' ),
								$topBlockIndex + 1
							),
							recommendation: __( 'Add loading="lazy" (or insert through WordPress Media Library so Core manages lazy loading automatically) to avoid competing with LCP resources.', 'wp-pulse' ),
							fixable: false,
							fixType: null,
							suggestible: false,
							suggestionType: null,
							target: $target
						);
					}
				}

				continue;
			}

			if ( 'IFRAME' === $tagName ) {
				if ( ! $isEmbedBlock ) {
					++$heavyEmbedCount;
				}

				$loading = strtolower( trim( (string) $this->attrString( $processor->get_attribute( 'loading' ) ) ) );
				if ( 'lazy' !== $loading ) {
					$src      = (string) $this->attrString( $processor->get_attribute( 'src' ) );
					$issues[] = new AuditIssue(
						id: AuditIssue::generateId( self::SLUG, 'iframe_missing_lazy_loading', $topBlockIndex, $occurrence++ ),
						rule: self::SLUG,
						checkCode: 'iframe_missing_lazy_loading',
						category: RuleCategory::Performance,
						severity: IssueSeverity::Info,
						penalty: 8,
						capGroup: 'media_embeds',
						message: sprintf(
							/* translators: %d: 1-based block number. */
							__( 'Embedded iframe in block #%d is missing loading="lazy".', 'wp-pulse' ),
							$topBlockIndex + 1
						),
						recommendation: __( 'Add loading="lazy" to off-screen iframes to defer third-party script execution and protect initial page load.', 'wp-pulse' ),
						fixable: false,
						fixType: null,
						suggestible: false,
						suggestionType: null,
						target: new IssueTarget(
							blockIndex: $topBlockIndex,
							blockName: $blockName,
							selector: 'iframe',
							attachmentId: null,
							snippet: sprintf( '<iframe src="%s"></iframe>', mb_substr( $src, 0, 80, 'UTF-8' ) )
						)
					);
				}

				continue;
			}

			if ( 'VIDEO' === $tagName && ! $isVideoBlock ) {
				++$heavyEmbedCount;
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

	/**
	 * Extracts a WordPress attachment ID from a wp-image-{id} CSS class if present.
	 *
	 * @param string $classList Raw class attribute.
	 * @return int|null
	 */
	private function extractAttachmentIdFromClass( string $classList ): ?int {
		if ( 1 === preg_match( '/\bwp-image-(\d+)\b/', $classList, $matches ) ) {
			$id = (int) $matches[1];
			return $id > 0 ? $id : null;
		}

		return null;
	}

	/**
	 * Normalizes a WP_HTML_Tag_Processor attribute value to string or null.
	 *
	 * @param string|bool|null $value Raw attribute value.
	 * @return string|null
	 */
	private function attrString( string|bool|null $value ): ?string {
		if ( is_string( $value ) ) {
			return $value;
		}

		if ( true === $value ) {
			return '';
		}

		return null;
	}
}
