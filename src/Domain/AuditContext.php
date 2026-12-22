<?php
/**
 * Immutable input snapshot for a single-post audit.
 *
 * @package WpPulse\Domain
 */

declare(strict_types=1);

namespace WpPulse\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Captures all post inputs parsed once per audit evaluation.
 */
final readonly class AuditContext {
	/**
	 * Calibrated ruleset & schema version baked into cache fingerprints.
	 */
	public const RULESET_VERSION = '1.0.0';

	/**
	 * Hard cap on post content bytes inspected by rules (512 KB — TM-12).
	 */
	public const MAX_CONTENT_BYTES = 524288;

	/**
	 * Hard cap on block-tree traversal depth (50 levels — TM-12).
	 */
	public const MAX_BLOCK_DEPTH = 50;

	/**
	 * Content analyzed by rules (truncated to MAX_CONTENT_BYTES if oversized).
	 *
	 * @var string
	 */
	public string $analyzedContent;

	/**
	 * Whether rawContent exceeded MAX_CONTENT_BYTES and was truncated for analysis.
	 *
	 * @var bool
	 */
	public bool $wasContentTruncated;

	/**
	 * Parsed Gutenberg blocks computed once from analyzedContent.
	 *
	 * @var list<array<string, mixed>>
	 */
	public array $parsedBlocks;

	/**
	 * Deterministic SHA-256 fingerprint of all audit inputs + RULESET_VERSION.
	 *
	 * @var string
	 */
	public string $contentHash;

	/**
	 * Constructor.
	 *
	 * @param int                             $postId             Target post ID.
	 * @param string                          $postType           Post type slug.
	 * @param string                          $postStatus         Post status slug.
	 * @param string                          $title              Raw post title.
	 * @param string                          $excerpt            Manual post excerpt / meta description.
	 * @param string                          $rawContent         Raw post_content markup.
	 * @param bool                            $hasFeaturedImage   Whether a featured image is attached.
	 * @param int                             $thumbnailId        Featured image attachment ID (0 if none).
	 * @param int                             $featuredImageWidth Featured image full width in px (0 if unknown).
	 * @param string                          $siteHost           Normalized host of home_url().
	 * @param list<array<string, mixed>>|null $parsedBlocks       Optional pre-parsed blocks for unit tests.
	 */
	public function __construct(
		public int $postId,
		public string $postType,
		public string $postStatus,
		public string $title,
		public string $excerpt,
		public string $rawContent,
		public bool $hasFeaturedImage = false,
		public int $thumbnailId = 0,
		public int $featuredImageWidth = 0,
		public string $siteHost = '',
		?array $parsedBlocks = null
	) {
		if ( strlen( $rawContent ) > self::MAX_CONTENT_BYTES ) {
			$this->analyzedContent     = substr( $rawContent, 0, self::MAX_CONTENT_BYTES );
			$this->wasContentTruncated = true;
		} else {
			$this->analyzedContent     = $rawContent;
			$this->wasContentTruncated = false;
		}

		if ( null !== $parsedBlocks ) {
			$this->parsedBlocks = $parsedBlocks;
		} elseif ( function_exists( 'parse_blocks' ) ) {
			/** @var list<array<string, mixed>> $blocks */
			$blocks             = array_values( parse_blocks( $this->analyzedContent ) );
			$this->parsedBlocks = $blocks;
		} else {
			$this->parsedBlocks = [];
		}

		$this->contentHash = self::computeHash(
			$this->title,
			$this->excerpt,
			$this->rawContent,
			$this->thumbnailId,
			$this->featuredImageWidth
		);
	}

	/**
	 * Constructs an AuditContext directly from a WordPress WP_Post object.
	 *
	 * @param \WP_Post $post Target post.
	 * @return self
	 */
	public static function fromPost( \WP_Post $post ): self {
		$thumbnailId        = (int) get_post_thumbnail_id( $post->ID );
		$hasFeaturedImage   = $thumbnailId > 0;
		$featuredImageWidth = 0;

		if ( $hasFeaturedImage ) {
			$imageSrc = wp_get_attachment_image_src( $thumbnailId, 'full' );
			if ( is_array( $imageSrc ) && isset( $imageSrc[1] ) ) {
				$featuredImageWidth = max( 0, (int) $imageSrc[1] );
			}
		}

		/**
		 * Filters the meta description / excerpt value inspected by MetaCompletenessRule.
		 *
		 * @param string   $excerpt Manual post excerpt.
		 * @param \WP_Post $post    Target post object.
		 */
		$filteredExcerpt = apply_filters( 'wp_pulse_meta_description_value', $post->post_excerpt, $post );
		$excerpt         = is_string( $filteredExcerpt ) ? $filteredExcerpt : $post->post_excerpt;

		$parsedHost = wp_parse_url( home_url(), PHP_URL_HOST );
		$siteHost   = is_string( $parsedHost ) ? self::normalizeHost( $parsedHost ) : '';

		return new self(
			postId: (int) $post->ID,
			postType: (string) $post->post_type,
			postStatus: (string) $post->post_status,
			title: (string) $post->post_title,
			excerpt: $excerpt,
			rawContent: (string) $post->post_content,
			hasFeaturedImage: $hasFeaturedImage,
			thumbnailId: $thumbnailId,
			featuredImageWidth: $featuredImageWidth,
			siteHost: $siteHost
		);
	}

	/**
	 * Computes the cache fingerprint for a WP_Post without invoking parse_blocks().
	 *
	 * @param \WP_Post $post Target post.
	 * @return string 64-char SHA-256 hex digest.
	 */
	public static function computeContentHashForPost( \WP_Post $post ): string {
		$thumbnailId        = (int) get_post_thumbnail_id( $post->ID );
		$featuredImageWidth = 0;

		if ( $thumbnailId > 0 ) {
			$imageSrc = wp_get_attachment_image_src( $thumbnailId, 'full' );
			if ( is_array( $imageSrc ) && isset( $imageSrc[1] ) ) {
				$featuredImageWidth = max( 0, (int) $imageSrc[1] );
			}
		}

		$filteredExcerpt = apply_filters( 'wp_pulse_meta_description_value', $post->post_excerpt, $post );
		$excerpt         = is_string( $filteredExcerpt ) ? $filteredExcerpt : $post->post_excerpt;

		return self::computeHash(
			(string) $post->post_title,
			$excerpt,
			(string) $post->post_content,
			$thumbnailId,
			$featuredImageWidth
		);
	}

	/**
	 * Computes the canonical SHA-256 fingerprint per SEO_AUDIT_RULES_SPEC.md Section 2.2.
	 *
	 * @param string $title              Post title.
	 * @param string $excerpt            Post excerpt.
	 * @param string $rawContent         Raw post content.
	 * @param int    $thumbnailId        Featured image ID.
	 * @param int    $featuredImageWidth Featured image width.
	 * @return string 64-char hex digest.
	 */
	public static function computeHash(
		string $title,
		string $excerpt,
		string $rawContent,
		int $thumbnailId,
		int $featuredImageWidth
	): string {
		$payload = wp_json_encode(
			[
				'ruleset_version' => self::RULESET_VERSION,
				'post_title'      => $title,
				'post_excerpt'    => $excerpt,
				'post_content'    => $rawContent,
				'thumbnail_id'    => $thumbnailId,
				'thumbnail_width' => $featuredImageWidth,
			]
		);

		return hash( 'sha256', false === $payload ? '' : $payload );
	}

	/**
	 * Normalizes a hostname for case-insensitive, www-agnostic comparison.
	 *
	 * @param string $host Raw hostname.
	 * @return string
	 */
	public static function normalizeHost( string $host ): string {
		$normalized = strtolower( trim( $host ) );
		if ( str_starts_with( $normalized, 'www.' ) ) {
			$normalized = substr( $normalized, 4 );
		}

		return $normalized;
	}
}
