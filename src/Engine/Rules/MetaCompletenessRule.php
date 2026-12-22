<?php
/**
 * SEO metadata completeness audit rule (title, excerpt, featured image).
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
 * Audits title length, manual excerpt/meta description completeness, and featured image readiness.
 */
final class MetaCompletenessRule implements RuleInterface {
	/**
	 * Rule slug.
	 */
	public const SLUG = 'meta-completeness';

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
		return RuleCategory::Seo;
	}

	/**
	 * {@inheritDoc}
	 */
	public function evaluate( AuditContext $context ): array {
		$issues     = [];
		$occurrence = 0;

		// 1. Title sub-group (cap: 35).
		$normalizedTitle = trim( html_entity_decode( wp_strip_all_tags( $context->title ), ENT_QUOTES, 'UTF-8' ) );
		$titleLength     = mb_strlen( $normalizedTitle, 'UTF-8' );

		if ( 0 === $titleLength || 'auto draft' === strtolower( $normalizedTitle ) ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'missing_title', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'missing_title',
				category: RuleCategory::Seo,
				severity: IssueSeverity::Critical,
				penalty: 35,
				capGroup: 'title',
				message: __( 'Post title is missing or still set to "Auto Draft".', 'wp-pulse' ),
				recommendation: __( 'Add a clear, descriptive title between 25 and 65 characters summarizing the post topic.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'post_title' )
			);
		} elseif ( $titleLength < 25 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'title_too_short', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'title_too_short',
				category: RuleCategory::Seo,
				severity: IssueSeverity::Warning,
				penalty: 18,
				capGroup: 'title',
				message: sprintf(
					/* translators: %d: title character count. */
					__( 'Post title is too short (%d characters; recommended 25–65).', 'wp-pulse' ),
					$titleLength
				),
				recommendation: __( 'Expand the title to 25–65 characters so readers and search engines understand the specific topic.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'post_title', snippet: $normalizedTitle )
			);
		} elseif ( $titleLength > 65 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'title_too_long', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'title_too_long',
				category: RuleCategory::Seo,
				severity: IssueSeverity::Warning,
				penalty: 15,
				capGroup: 'title',
				message: sprintf(
					/* translators: %d: title character count. */
					__( 'Post title is %d characters long and may be truncated in search results (recommended 25–65).', 'wp-pulse' ),
					$titleLength
				),
				recommendation: __( 'Tighten the title to 65 characters or fewer so key terms remain visible in search snippets.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'post_title', snippet: $normalizedTitle )
			);
		}

		// 2. Excerpt / meta description sub-group (cap: 40).
		$normalizedExcerpt = trim( html_entity_decode( wp_strip_all_tags( $context->excerpt ), ENT_QUOTES, 'UTF-8' ) );
		$excerptLength     = mb_strlen( $normalizedExcerpt, 'UTF-8' );

		if ( 0 === $excerptLength ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'missing_excerpt', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'missing_excerpt',
				category: RuleCategory::Seo,
				severity: IssueSeverity::Warning,
				penalty: 30,
				capGroup: 'excerpt',
				message: __( 'Post excerpt is missing.', 'wp-pulse' ),
				recommendation: __( 'Write a 110–160 character manual excerpt summarizing the post for search snippets, RSS feeds, and social cards.', 'wp-pulse' ),
				fixable: true,
				fixType: FixType::SetExcerpt,
				suggestible: true,
				suggestionType: SuggestionType::SetExcerpt,
				target: new IssueTarget( selector: 'post_excerpt' )
			);
		} elseif ( $excerptLength < 110 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'excerpt_too_short', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'excerpt_too_short',
				category: RuleCategory::Seo,
				severity: IssueSeverity::Info,
				penalty: 12,
				capGroup: 'excerpt',
				message: sprintf(
					/* translators: %d: excerpt character count. */
					__( 'Post excerpt is short (%d characters; recommended 110–160).', 'wp-pulse' ),
					$excerptLength
				),
				recommendation: __( 'Expand the excerpt to 110–160 characters to make full use of search snippet and social preview space.', 'wp-pulse' ),
				fixable: true,
				fixType: FixType::SetExcerpt,
				suggestible: true,
				suggestionType: SuggestionType::SetExcerpt,
				target: new IssueTarget( selector: 'post_excerpt', snippet: $normalizedExcerpt )
			);
		} elseif ( $excerptLength > 160 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'excerpt_too_long', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'excerpt_too_long',
				category: RuleCategory::Seo,
				severity: IssueSeverity::Info,
				penalty: 10,
				capGroup: 'excerpt',
				message: sprintf(
					/* translators: %d: excerpt character count. */
					__( 'Post excerpt is %d characters long and may truncate in search results (recommended 110–160).', 'wp-pulse' ),
					$excerptLength
				),
				recommendation: __( 'Trim the excerpt to 110–160 characters so it ends cleanly without mid-sentence truncation.', 'wp-pulse' ),
				fixable: true,
				fixType: FixType::SetExcerpt,
				suggestible: true,
				suggestionType: SuggestionType::SetExcerpt,
				target: new IssueTarget( selector: 'post_excerpt', snippet: $normalizedExcerpt )
			);
		}

		// 3. Featured image sub-group (cap: 25).
		if ( ! $context->hasFeaturedImage ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'missing_featured_image', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'missing_featured_image',
				category: RuleCategory::Seo,
				severity: IssueSeverity::Warning,
				penalty: 25,
				capGroup: 'featured_image',
				message: __( 'Post is missing a featured image.', 'wp-pulse' ),
				recommendation: __( 'Assign a high-resolution featured image (>= 1200px wide) to improve Open Graph previews and Google Discover eligibility.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget( selector: 'featured_image' )
			);
		} elseif ( $context->featuredImageWidth > 0 && $context->featuredImageWidth < 1200 ) {
			$issues[] = new AuditIssue(
				id: AuditIssue::generateId( self::SLUG, 'featured_image_low_res', null, $occurrence++ ),
				rule: self::SLUG,
				checkCode: 'featured_image_low_res',
				category: RuleCategory::Seo,
				severity: IssueSeverity::Info,
				penalty: 8,
				capGroup: 'featured_image',
				message: sprintf(
					/* translators: %d: featured image width in pixels. */
					__( 'Featured image is %dpx wide (recommended >= 1200px for Google Discover and social cards).', 'wp-pulse' ),
					$context->featuredImageWidth
				),
				recommendation: __( 'Upload a featured image at least 1200px wide to meet Google Discover large-image preview guidelines.', 'wp-pulse' ),
				fixable: false,
				fixType: null,
				suggestible: false,
				suggestionType: null,
				target: new IssueTarget(
					selector: 'featured_image',
					attachmentId: $context->thumbnailId > 0 ? $context->thumbnailId : null
				)
			);
		}

		return $issues;
	}
}
