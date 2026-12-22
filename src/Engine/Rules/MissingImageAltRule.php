<?php
/**
 * Missing or low-quality image alt text audit rule (WCAG 1.1.1).
 *
 * @package WpPulse\Engine\Rules
 */

declare(strict_types=1);

namespace WpPulse\Engine\Rules;

use WpPulse\Domain\AuditContext;
use WpPulse\Domain\AuditIssue;
use WpPulse\Domain\FixType;
use WpPulse\Domain\IssueSeverity;
use WpPulse\Domain\IssueTarget;
use WpPulse\Domain\RuleCategory;
use WpPulse\Domain\SuggestionType;
use WpPulse\Engine\RuleInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Inspects rendered <img> elements across Gutenberg blocks and classic HTML for WCAG 1.1.1 compliance.
 */
final class MissingImageAltRule implements RuleInterface {
	/**
	 * Rule slug.
	 */
	public const SLUG = 'missing-image-alt';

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
		$issues     = [];
		$occurrence = 0;
		$blockIndex = 0;

		foreach ( $context->parsedBlocks as $block ) {
			if ( $this->isEmptyFreeformBlock( $block ) ) {
				continue;
			}

			$this->walkBlock( $block, $blockIndex, 1, $issues, $occurrence );
			++$blockIndex;
		}

		return $issues;
	}

	/**
	 * Recursively walks a block and its innerBlocks within MAX_BLOCK_DEPTH.
	 *
	 * @param array<string, mixed> $block         Parsed block array.
	 * @param int                  $topBlockIndex Zero-based top-level block index.
	 * @param int                  $depth         Current recursion depth.
	 * @param list<AuditIssue>     $issues        Accumulated issues (by reference).
	 * @param int                  $occurrence    Rule-scoped issue counter (by reference).
	 * @return void
	 */
	private function walkBlock(
		array $block,
		int $topBlockIndex,
		int $depth,
		array &$issues,
		int &$occurrence
	): void {
		if ( $depth > AuditContext::MAX_BLOCK_DEPTH ) {
			return;
		}

		$blockName = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : null;
		$innerHtml = isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ? $block['innerHTML'] : '';

		if ( '' !== $innerHtml && 'core/code' !== $blockName && 'core/preformatted' !== $blockName ) {
			$attachmentId = null;
			if (
				'core/image' === $blockName
				&& isset( $block['attrs'] )
				&& is_array( $block['attrs'] )
				&& isset( $block['attrs']['id'] )
				&& is_numeric( $block['attrs']['id'] )
				&& (int) $block['attrs']['id'] > 0
			) {
				$attachmentId = (int) $block['attrs']['id'];
			}

			$isCoverWithInnerText = 'core/cover' === $blockName && $this->hasNonEmptyInnerTextBlocks( $block );

			$this->scanHtml(
				$innerHtml,
				$topBlockIndex,
				$blockName,
				$attachmentId,
				$isCoverWithInnerText,
				$issues,
				$occurrence
			);
		}

		if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			foreach ( $block['innerBlocks'] as $innerBlock ) {
				if ( is_array( $innerBlock ) && ! $this->isEmptyFreeformBlock( $innerBlock ) ) {
					$this->walkBlock( $innerBlock, $topBlockIndex, $depth + 1, $issues, $occurrence );
				}
			}
		}
	}

	/**
	 * Scans an HTML fragment with WP_HTML_Tag_Processor while tracking enclosing <a> anchors.
	 *
	 * @param string           $html                 HTML fragment.
	 * @param int              $topBlockIndex        Top-level block index.
	 * @param string|null      $blockName            Current block name.
	 * @param int|null         $blockAttachmentId    Attachment ID from block attrs if present.
	 * @param bool             $isCoverWithInnerText Whether inside core/cover with visible inner text.
	 * @param list<AuditIssue> $issues               Accumulated issues.
	 * @param int              $occurrence           Occurrence counter.
	 * @return void
	 */
	private function scanHtml(
		string $html,
		int $topBlockIndex,
		?string $blockName,
		?int $blockAttachmentId,
		bool $isCoverWithInnerText,
		array &$issues,
		int &$occurrence
	): void {
		$processor = new \WP_HTML_Tag_Processor( $html );

		/** @var array{hasAccessibleLabel: bool, visibleText: string, images: list<array<string, mixed>>}|null $openAnchor */
		$openAnchor = null;

		while ( $processor->next_token() ) {
			$tokenType = $processor->get_token_type();

			if ( '#text' === $tokenType ) {
				if ( null !== $openAnchor ) {
					$openAnchor['visibleText'] .= $processor->get_modifiable_text();
				}
				continue;
			}

			if ( '#tag' !== $tokenType ) {
				continue;
			}

			$tagName = strtoupper( (string) $processor->get_tag() );

			if ( 'A' === $tagName ) {
				if ( $processor->is_tag_closer() ) {
					if ( null !== $openAnchor ) {
						$this->flushAnchorImages( $openAnchor, $issues, $occurrence );
						$openAnchor = null;
					}
				} else {
					if ( null !== $openAnchor ) {
						$this->flushAnchorImages( $openAnchor, $issues, $occurrence );
					}
					$ariaLabel      = $this->attrString( $processor->get_attribute( 'aria-label' ) );
					$ariaLabelledBy = $this->attrString( $processor->get_attribute( 'aria-labelledby' ) );
					$openAnchor     = [
						'hasAccessibleLabel' => ( '' !== trim( (string) $ariaLabel ) || '' !== trim( (string) $ariaLabelledBy ) ),
						'visibleText'        => '',
						'images'             => [],
					];
				}
				continue;
			}

			if ( 'IMG' === $tagName && ! $processor->is_tag_closer() ) {
				$rawAlt       = $processor->get_attribute( 'alt' );
				$src          = $this->attrString( $processor->get_attribute( 'src' ) ) ?? '';
				$role         = strtolower( trim( (string) $this->attrString( $processor->get_attribute( 'role' ) ) ) );
				$ariaHidden   = strtolower( trim( (string) $this->attrString( $processor->get_attribute( 'aria-hidden' ) ) ) );
				$className    = (string) $this->attrString( $processor->get_attribute( 'class' ) );
				$width        = $this->attrString( $processor->get_attribute( 'width' ) );
				$height       = $this->attrString( $processor->get_attribute( 'height' ) );
				$attachmentId = $blockAttachmentId ?? $this->extractAttachmentIdFromClass( $className );

				$imageRecord = [
					'rawAlt'               => $rawAlt,
					'src'                  => $src,
					'role'                 => $role,
					'ariaHidden'           => $ariaHidden,
					'className'            => $className,
					'width'                => $width,
					'height'               => $height,
					'topBlockIndex'        => $topBlockIndex,
					'blockName'            => $blockName,
					'attachmentId'         => $attachmentId,
					'isCoverWithInnerText' => $isCoverWithInnerText,
				];

				if ( null !== $openAnchor ) {
					$openAnchor['images'][] = $imageRecord;
				} else {
					$this->evaluateImage( $imageRecord, false, $issues, $occurrence );
				}
			}
		}

		if ( null !== $openAnchor ) {
			$this->flushAnchorImages( $openAnchor, $issues, $occurrence );
		}
	}

	/**
	 * Evaluates images queued inside an <a> anchor once the anchor text is fully known.
	 *
	 * @param array{hasAccessibleLabel: bool, visibleText: string, images: list<array<string, mixed>>} $anchor     Anchor frame.
	 * @param list<AuditIssue>                                                                         $issues     Accumulated issues.
	 * @param int                                                                                      $occurrence Occurrence counter.
	 * @return void
	 */
	private function flushAnchorImages( array $anchor, array &$issues, int &$occurrence ): void {
		$decodedText          = html_entity_decode( $anchor['visibleText'], ENT_QUOTES, 'UTF-8' );
		$normalizedText       = (string) preg_replace( '/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', $decodedText );
		$soleAccessibleInLink = ! $anchor['hasAccessibleLabel'] && '' === $normalizedText;

		foreach ( $anchor['images'] as $imageRecord ) {
			$this->evaluateImage( $imageRecord, $soleAccessibleInLink, $issues, $occurrence );
		}
	}

	/**
	 * Runs the mutually exclusive priority checks on a single image record.
	 *
	 * @param array<string, mixed> $img                  Extracted image properties.
	 * @param bool                 $soleAccessibleInLink Whether image is the sole accessible content of an <a> link.
	 * @param list<AuditIssue>     $issues               Accumulated issues.
	 * @param int                  $occurrence           Occurrence counter.
	 * @return void
	 */
	private function evaluateImage(
		array $img,
		bool $soleAccessibleInLink,
		array &$issues,
		int &$occurrence
	): void {
		$rawAlt        = $img['rawAlt'];
		$src           = is_string( $img['src'] ) ? $img['src'] : '';
		$role          = is_string( $img['role'] ) ? $img['role'] : '';
		$ariaHidden    = is_string( $img['ariaHidden'] ) ? $img['ariaHidden'] : '';
		$className     = is_string( $img['className'] ) ? $img['className'] : '';
		$width         = is_string( $img['width'] ) ? $img['width'] : null;
		$height        = is_string( $img['height'] ) ? $img['height'] : null;
		$topBlockIndex = is_int( $img['topBlockIndex'] ) ? $img['topBlockIndex'] : 0;
		$blockName     = is_string( $img['blockName'] ) ? $img['blockName'] : null;
		$attachmentId  = is_int( $img['attachmentId'] ) ? $img['attachmentId'] : null;
		$isCoverText   = (bool) ( $img['isCoverWithInnerText'] ?? false );

		$hasAltAttr = null !== $rawAlt;
		$altText    = is_string( $rawAlt ) ? $rawAlt : '';
		$trimmedAlt = trim( html_entity_decode( $altText, ENT_QUOTES, 'UTF-8' ) );

		$isTrackingPixel = null !== $width
			&& null !== $height
			&& is_numeric( $width )
			&& is_numeric( $height )
			&& (float) $width <= 1.0
			&& (float) $height <= 1.0;

		if ( ! $soleAccessibleInLink && $isTrackingPixel ) {
			return;
		}

		$hasDecorativeSignal = 'presentation' === $role
			|| 'none' === $role
			|| 'true' === $ariaHidden
			|| $this->hasCssClass( $className, 'is-decorative' )
			|| $this->hasCssClass( $className, 'wp-pulse-decorative' )
			|| ( $isCoverText && $this->hasCssClass( $className, 'wp-block-cover__image-background' ) );

		if ( ! $soleAccessibleInLink && $hasAltAttr && '' === $trimmedAlt && $hasDecorativeSignal ) {
			return;
		}

		$target = $this->buildTarget( $topBlockIndex, $blockName, $src, $attachmentId, $hasAltAttr ? $altText : null );

		// 1. Missing alt attribute completely.
		if ( ! $hasAltAttr ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'missing_alt_attribute', $topBlockIndex, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'missing_alt_attribute',
				category: RuleCategory::Accessibility,
				severity: IssueSeverity::Critical,
				penalty: 20,
				capGroup: null,
				message: sprintf(
					/* translators: %d: 1-based block number. */
					__( 'Image in block #%d is missing an alt attribute.', 'wp-pulse' ),
					$topBlockIndex + 1
				),
				recommendation: __( 'Add concise descriptive alt text (15–125 characters) explaining the image\'s purpose, or mark purely decorative images with alt="" and role="presentation".', 'wp-pulse' ),
				fixable: true,
				fixType: FixType::SetImageAlt,
				suggestible: true,
				suggestionType: SuggestionType::SetImageAlt,
				target: $target
			);
			return;
		}

		// 2. Linked image with empty alt and no visible anchor text/aria-label.
		if ( $soleAccessibleInLink && '' === $trimmedAlt ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'empty_alt_in_linked_image', $topBlockIndex, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'empty_alt_in_linked_image',
				category: RuleCategory::Accessibility,
				severity: IssueSeverity::Critical,
				penalty: 20,
				capGroup: null,
				message: sprintf(
					/* translators: %d: 1-based block number. */
					__( 'Linked image in block #%d has empty alt text and no accessible link label.', 'wp-pulse' ),
					$topBlockIndex + 1
				),
				recommendation: __( 'Provide alt text describing the link destination so screen-reader users know where the link leads (WCAG 1.1.1 & 2.4.4).', 'wp-pulse' ),
				fixable: true,
				fixType: FixType::SetImageAlt,
				suggestible: true,
				suggestionType: SuggestionType::SetImageAlt,
				target: $target
			);
			return;
		}

		// 3. Non-decorative content image with empty alt="".
		if ( '' === $trimmedAlt ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'empty_alt_on_content_image', $topBlockIndex, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'empty_alt_on_content_image',
				category: RuleCategory::Accessibility,
				severity: IssueSeverity::Critical,
				penalty: 18,
				capGroup: null,
				message: sprintf(
					/* translators: %d: 1-based block number. */
					__( 'Image in block #%d has empty alt text without decorative semantics.', 'wp-pulse' ),
					$topBlockIndex + 1
				),
				recommendation: __( 'Write descriptive alt text (<= 125 characters) for informative images, or explicitly mark decorative images with role="presentation" or aria-hidden="true".', 'wp-pulse' ),
				fixable: true,
				fixType: FixType::SetImageAlt,
				suggestible: true,
				suggestionType: SuggestionType::SetImageAlt,
				target: $target
			);
			return;
		}

		// 4. Filename or generic placeholder alt text.
		$lowerAlt = strtolower( $trimmedAlt );
		if (
			1 === preg_match( '/\.(jpe?g|png|gif|webp|avif|svg|bmp|tiff|heic)$/i', $lowerAlt )
			|| 1 === preg_match( '/^(img|dsc|pxl|mvimg|screenshot|screen[\s_-]?shot|photo|picture|image|untitled|dcim|whatsapp[\s_-]?image|capture)[\s_-]*\d*$/i', $lowerAlt )
			|| 1 === preg_match( '/^(image|photo|picture|graphic|icon|banner|logo|placeholder|untitled|alt|test|hero|thumbnail)$/i', $lowerAlt )
		) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'generic_or_filename_alt', $topBlockIndex, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'generic_or_filename_alt',
				category: RuleCategory::Accessibility,
				severity: IssueSeverity::Warning,
				penalty: 12,
				capGroup: null,
				message: sprintf(
					/* translators: %1$d: 1-based block number, %2$s: current alt value. */
					__( 'Image in block #%1$d uses generic or filename alt text ("%2$s").', 'wp-pulse' ),
					$topBlockIndex + 1,
					mb_substr( $trimmedAlt, 0, 50, 'UTF-8' )
				),
				recommendation: __( 'Replace filenames or placeholder words with concise alt text describing what the image conveys in context.', 'wp-pulse' ),
				fixable: true,
				fixType: FixType::SetImageAlt,
				suggestible: true,
				suggestionType: SuggestionType::SetImageAlt,
				target: $target
			);
			return;
		}

		// 5. Redundant "Image of ..." / "Photo of ..." prefix.
		if ( 1 === preg_match( '/^(image|picture|photo|photograph|graphic)\s+of\s+/i', $trimmedAlt ) ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'redundant_alt_prefix', $topBlockIndex, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'redundant_alt_prefix',
				category: RuleCategory::Accessibility,
				severity: IssueSeverity::Info,
				penalty: 4,
				capGroup: null,
				message: sprintf(
					/* translators: %d: 1-based block number. */
					__( 'Image alt text in block #%d begins with a redundant prefix like "Image of" or "Photo of".', 'wp-pulse' ),
					$topBlockIndex + 1
				),
				recommendation: __( 'Remove the leading "Image of" or "Photo of" phrase; screen readers already announce the element as an image.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: $target
			);
		}

		// 6. Excessive alt length (> 150 UTF-8 characters).
		if ( mb_strlen( $trimmedAlt, 'UTF-8' ) > 150 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'excessive_alt_length', $topBlockIndex, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'excessive_alt_length',
				category: RuleCategory::Accessibility,
				severity: IssueSeverity::Info,
				penalty: 4,
				capGroup: null,
				message: sprintf(
					/* translators: %1$d: 1-based block number, %2$d: current character count. */
					__( 'Image alt text in block #%1$d is %2$d characters long (recommended <= 150).', 'wp-pulse' ),
					$topBlockIndex + 1,
					mb_strlen( $trimmedAlt, 'UTF-8' )
				),
				recommendation: __( 'Keep alt text concise (<= 125–150 characters) and move extended descriptions into the image caption or surrounding text.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: $target
			);
		}
	}

	/**
	 * Builds a structured IssueTarget for an image finding.
	 *
	 * @param int         $topBlockIndex Top-level block index.
	 * @param string|null $blockName     Block name.
	 * @param string      $src           Image src attribute.
	 * @param int|null    $attachmentId  Attachment ID if known.
	 * @param string|null $alt           Existing alt value or null if absent.
	 * @return IssueTarget
	 */
	private function buildTarget(
		int $topBlockIndex,
		?string $blockName,
		string $src,
		?int $attachmentId,
		?string $alt
	): IssueTarget {
		$basename = '' !== $src ? basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) : '';
		$selector = '' !== $basename ? sprintf( "img[src*='%s']", str_replace( "'", '', $basename ) ) : 'img';

		$altSnippet = null === $alt ? '' : sprintf( ' alt="%s"', mb_substr( $alt, 0, 40, 'UTF-8' ) );
		$srcDisplay = '' !== $basename ? '.../' . $basename : $src;
		$snippet    = sprintf( '<img src="%s"%s />', $srcDisplay, $altSnippet );

		return new IssueTarget(
			blockIndex: $topBlockIndex,
			blockName: $blockName,
			selector: $selector,
			attachmentId: $attachmentId,
			snippet: $snippet
		);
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
	 * Checks whether a core/cover block contains any non-empty inner text blocks (bounded by MAX_BLOCK_DEPTH — SEC-03).
	 *
	 * @param array<string, mixed> $block Parsed cover block.
	 * @param int                  $depth Current recursion depth.
	 * @return bool
	 */
	private function hasNonEmptyInnerTextBlocks( array $block, int $depth = 1 ): bool {
		if ( $depth > AuditContext::MAX_BLOCK_DEPTH ) {
			return false;
		}

		if ( ! isset( $block['innerBlocks'] ) || ! is_array( $block['innerBlocks'] ) ) {
			return false;
		}

		foreach ( $block['innerBlocks'] as $inner ) {
			if ( ! is_array( $inner ) ) {
				continue;
			}
			$html = isset( $inner['innerHTML'] ) && is_string( $inner['innerHTML'] ) ? $inner['innerHTML'] : '';
			if ( '' !== trim( wp_strip_all_tags( $html ) ) ) {
				return true;
			}
			if ( $this->hasNonEmptyInnerTextBlocks( $inner, $depth + 1 ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Checks if a space-separated CSS class list contains a specific class token.
	 *
	 * @param string $classList Raw class attribute.
	 * @param string $needle    Class token.
	 * @return bool
	 */
	private function hasCssClass( string $classList, string $needle ): bool {
		if ( '' === $classList ) {
			return false;
		}

		$tokens = preg_split( '/\s+/', trim( $classList ) );
		if ( false === $tokens ) {
			return false;
		}

		return in_array( $needle, $tokens, true );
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
