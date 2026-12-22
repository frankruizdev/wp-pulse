<?php
/**
 * Link hygiene, security, and descriptive anchor text audit rule.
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
use WpPulse\Engine\RuleInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Inspects anchor tags for empty/placeholder hrefs, insecure external HTTP links,
 * missing rel="noopener" on target="_blank" links, and generic anchor text.
 */
final class LinkHygieneRule implements RuleInterface {
	/**
	 * Rule slug.
	 */
	public const SLUG = 'link-hygiene';

	/**
	 * Generic anchor text denylist per SEO_AUDIT_RULES_SPEC.md Section 3 (Rule 4).
	 *
	 * @var list<string>
	 */
	private const GENERIC_ANCHOR_DENYLIST = [
		'click here',
		'here',
		'read more',
		'learn more',
		'more',
		'more info',
		'this link',
		'link',
		'this page',
		'this post',
		'this article',
		'website',
		'go',
		'check it out',
		'see more',
		'view more',
		'download',
	];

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
		$issues     = [];
		$occurrence = 0;
		$blockIndex = 0;

		foreach ( $context->parsedBlocks as $block ) {
			if ( $this->isEmptyFreeformBlock( $block ) ) {
				continue;
			}

			$this->walkBlock( $block, $blockIndex, 1, $context->siteHost, $issues, $occurrence );
			++$blockIndex;
		}

		return $issues;
	}

	/**
	 * Recursively walks blocks skipping code blocks.
	 *
	 * @param array<string, mixed> $block         Parsed block.
	 * @param int                  $topBlockIndex Top-level block index.
	 * @param int                  $depth         Current depth.
	 * @param string               $siteHost      Normalized home_url host.
	 * @param list<AuditIssue>     $issues        Accumulated issues.
	 * @param int                  $occurrence    Rule occurrence counter.
	 * @return void
	 */
	private function walkBlock(
		array $block,
		int $topBlockIndex,
		int $depth,
		string $siteHost,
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
			$this->scanHtml( $innerHtml, $topBlockIndex, $blockName, $siteHost, $issues, $occurrence );
		}

		if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			foreach ( $block['innerBlocks'] as $innerBlock ) {
				if ( is_array( $innerBlock ) && ! $this->isEmptyFreeformBlock( $innerBlock ) ) {
					$this->walkBlock( $innerBlock, $topBlockIndex, $depth + 1, $siteHost, $issues, $occurrence );
				}
			}
		}
	}

	/**
	 * Scans an HTML fragment for <a> elements using WP_HTML_Tag_Processor.
	 *
	 * @param string           $html          HTML fragment.
	 * @param int              $topBlockIndex Top-level block index.
	 * @param string|null      $blockName     Current block name.
	 * @param string           $siteHost      Normalized site host.
	 * @param list<AuditIssue> $issues        Accumulated issues.
	 * @param int              $occurrence    Occurrence counter.
	 * @return void
	 */
	private function scanHtml(
		string $html,
		int $topBlockIndex,
		?string $blockName,
		string $siteHost,
		array &$issues,
		int &$occurrence
	): void {
		$processor   = new \WP_HTML_Tag_Processor( $html );
		$inCodeDepth = 0;

		/** @var array{href: string|null, target: string|null, rel: string|null, ariaLabel: string|null, text: string}|null $openAnchor */
		$openAnchor = null;

		while ( $processor->next_token() ) {
			$tokenType = $processor->get_token_type();

			if ( '#text' === $tokenType ) {
				if ( 0 === $inCodeDepth && null !== $openAnchor ) {
					$openAnchor['text'] .= $processor->get_modifiable_text();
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

			if ( 'A' === $tagName ) {
				if ( $processor->is_tag_closer() ) {
					if ( null !== $openAnchor ) {
						$this->evaluateAnchor( $openAnchor, $topBlockIndex, $blockName, $siteHost, $issues, $occurrence );
						$openAnchor = null;
					}
				} else {
					if ( null !== $openAnchor ) {
						$this->evaluateAnchor( $openAnchor, $topBlockIndex, $blockName, $siteHost, $issues, $occurrence );
					}
					$openAnchor = [
						'href'      => $this->attrString( $processor->get_attribute( 'href' ) ),
						'target'    => $this->attrString( $processor->get_attribute( 'target' ) ),
						'rel'       => $this->attrString( $processor->get_attribute( 'rel' ) ),
						'ariaLabel' => $this->attrString( $processor->get_attribute( 'aria-label' ) ),
						'text'      => '',
					];
				}
			}
		}

		if ( null !== $openAnchor ) {
			$this->evaluateAnchor( $openAnchor, $topBlockIndex, $blockName, $siteHost, $issues, $occurrence );
		}
	}

	/**
	 * Runs all four link hygiene sub-checks on a single anchor element.
	 *
	 * @param array{href: string|null, target: string|null, rel: string|null, ariaLabel: string|null, text: string} $anchor        Anchor data.
	 * @param int                                                                                                   $topBlockIndex Top-level block index.
	 * @param string|null                                                                                           $blockName     Current block name.
	 * @param string                                                                                                $siteHost      Normalized site host.
	 * @param list<AuditIssue>                                                                                      $issues        Accumulated issues.
	 * @param int                                                                                                   $occurrence    Occurrence counter.
	 * @return void
	 */
	private function evaluateAnchor(
		array $anchor,
		int $topBlockIndex,
		?string $blockName,
		string $siteHost,
		array &$issues,
		int &$occurrence
	): void {
		$href        = null !== $anchor['href'] ? trim( $anchor['href'] ) : null;
		$targetAttr  = null !== $anchor['target'] ? strtolower( trim( $anchor['target'] ) ) : '';
		$relAttr     = null !== $anchor['rel'] ? strtolower( trim( $anchor['rel'] ) ) : '';
		$ariaLabel   = null !== $anchor['ariaLabel'] ? $anchor['ariaLabel'] : '';
		$rawText     = trim( html_entity_decode( $anchor['text'], ENT_QUOTES, 'UTF-8' ) );
		$selector    = null !== $href && '' !== $href ? sprintf( "a[href='%s']", str_replace( "'", '', $href ) ) : 'a';
		$snippetHref = null !== $href ? sprintf( ' href="%s"', mb_substr( $href, 0, 70, 'UTF-8' ) ) : '';
		$snippetTgt  = '' !== $targetAttr ? sprintf( ' target="%s"', $targetAttr ) : '';
		$snippet     = sprintf( '<a%s%s>%s</a>', $snippetHref, $snippetTgt, mb_substr( $rawText, 0, 50, 'UTF-8' ) );

		$target = new IssueTarget(
			blockIndex: $topBlockIndex,
			blockName: $blockName,
			selector: $selector,
			attachmentId: null,
			snippet: $snippet
		);

		// 1. Empty, missing, bare "#", or javascript: href.
		if (
			null === $href
			|| '' === $href
			|| '#' === $href
			|| 1 === preg_match( '/^\s*javascript:/i', $href )
		) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'empty_or_placeholder_href', $topBlockIndex, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'empty_or_placeholder_href',
				category: RuleCategory::Editorial,
				severity: IssueSeverity::Warning,
				penalty: 15,
				capGroup: null,
				message: __( 'Link has an empty, placeholder ("#"), or javascript: href attribute.', 'wp-pulse' ),
				recommendation: __( 'Point the link to a valid destination URL or an in-page section anchor (e.g., #section-id), or remove the link.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: $target
			);
		}

		// 2. External insecure http:// link (exempting local dev hosts & non-HTTP schemes).
		if ( null !== $href && 1 === preg_match( '/^http:\/\//i', $href ) ) {
			$host = wp_parse_url( $href, PHP_URL_HOST );
			if ( is_string( $host ) && '' !== $host ) {
				$normalizedHost = AuditContext::normalizeHost( $host );
				$isInternal     = '' !== $siteHost && $normalizedHost === $siteHost;
				if ( ! $isInternal && ! $this->isLocalDevHost( $normalizedHost ) ) {
					$issues[] = new AuditIssue(
						id: AuditIssue::generateId( self::SLUG, 'insecure_http_link', $topBlockIndex, $occurrence++ ),
						rule: self::SLUG,
						checkCode: 'insecure_http_link',
						category: RuleCategory::Editorial,
						severity: IssueSeverity::Warning,
						penalty: 12,
						capGroup: null,
						message: sprintf(
							/* translators: %s: destination URL. */
							__( 'External link uses insecure http:// scheme (%s).', 'wp-pulse' ),
							mb_substr( $href, 0, 80, 'UTF-8' )
						),
						recommendation: __( 'Verify the destination supports HTTPS and upgrade the link to https://.', 'wp-pulse' ),
						fixable: false,
						fixType: null,
						suggestible: false,
						suggestionType: null,
						target: $target
					);
				}
			}
		}

		// 3. target="_blank" missing rel="noopener".
		if ( '_blank' === $targetAttr ) {
			$relTokens = '' !== $relAttr ? preg_split( '/\s+/', $relAttr ) : [];
			$relTokens = is_array( $relTokens ) ? $relTokens : [];

			if ( ! in_array( 'noopener', $relTokens, true ) ) {
				$issues[] = new AuditIssue(
					id: AuditIssue::generateId( self::SLUG, 'missing_noopener', $topBlockIndex, $occurrence++ ),
					rule: self::SLUG,
					checkCode: 'missing_noopener',
					category: RuleCategory::Editorial,
					severity: IssueSeverity::Warning,
					penalty: 10,
					capGroup: null,
					message: __( 'Link opens in a new tab (target="_blank") without rel="noopener".', 'wp-pulse' ),
					recommendation: __( 'Add rel="noopener noreferrer" to prevent reverse tabnabbing and opener context leakage.', 'wp-pulse' ),
					fixable: true,
					fixType: FixType::AddLinkNoopener,
					suggestible: false,
					suggestionType: null,
					target: $target
				);
			}
		}

		// 4. Generic anchor text (unless descriptive aria-label >= 8 chars is present).
		$normalizedAnchor = $this->normalizeAnchorText( $rawText );
		if ( '' !== $normalizedAnchor && in_array( $normalizedAnchor, self::GENERIC_ANCHOR_DENYLIST, true ) ) {
			$normalizedAriaLabel = $this->normalizeAnchorText( $ariaLabel );
			$hasDescriptiveAria  = mb_strlen( $normalizedAriaLabel, 'UTF-8' ) >= 8
				&& ! in_array( $normalizedAriaLabel, self::GENERIC_ANCHOR_DENYLIST, true );

			if ( ! $hasDescriptiveAria ) {
				$issues[] = new AuditIssue(
					id: AuditIssue::generateId( self::SLUG, 'generic_anchor_text', $topBlockIndex, $occurrence++ ),
					rule: self::SLUG,
					checkCode: 'generic_anchor_text',
					category: RuleCategory::Editorial,
					severity: IssueSeverity::Info,
					penalty: 8,
					capGroup: null,
					message: sprintf(
						/* translators: %s: generic anchor text. */
						__( 'Link uses generic anchor text ("%s").', 'wp-pulse' ),
						$rawText
					),
					recommendation: __( 'Use descriptive anchor text that explains the link destination out of context (WCAG 2.4.4 & Google SEO Starter Guide).', 'wp-pulse' ),
					fixable: false,
					fixType: null,
					suggestible: false,
					suggestionType: null,
					target: $target
				);
			}
		}
	}

	/**
	 * Normalizes anchor or aria-label text for exact denylist matching.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private function normalizeAnchorText( string $text ): string {
		$decoded    = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		$collapsed  = (string) preg_replace( '/\s+/u', ' ', $decoded );
		$lowercased = mb_strtolower( trim( $collapsed ), 'UTF-8' );
		$stripped   = (string) preg_replace( '/[.!:?\x{2026}\x{2192}\x{00BB}]+$/u', '', $lowercased );

		return trim( $stripped );
	}

	/**
	 * Checks whether a hostname is a local development host exempt from HTTPS enforcement.
	 *
	 * @param string $host Normalized lowercase hostname.
	 * @return bool
	 */
	private function isLocalDevHost( string $host ): bool {
		if ( 'localhost' === $host || '127.0.0.1' === $host ) {
			return true;
		}

		return str_ends_with( $host, '.local' )
			|| str_ends_with( $host, '.test' )
			|| str_ends_with( $host, '.example' );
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
