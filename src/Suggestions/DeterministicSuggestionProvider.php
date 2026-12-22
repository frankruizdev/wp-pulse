<?php
/**
 * Zero-dependency deterministic suggestion provider (graceful fallback).
 *
 * @package WpPulse\Suggestions
 */

declare(strict_types=1);

namespace WpPulse\Suggestions;

use WpPulse\Domain\FixType;
use WpPulse\Domain\SuggestionSource;
use WpPulse\Domain\SuggestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Generates rule-compliant SEO excerpt and accessible image alt drafts deterministically
 * when WordPress 7.0 Core AI Client is unavailable, unconfigured, or errors out.
 */
final class DeterministicSuggestionProvider implements SuggestionProviderInterface {
	/**
	 * {@inheritDoc}
	 */
	public function isAvailable(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function getSource(): SuggestionSource {
		return SuggestionSource::DeterministicFallback;
	}

	/**
	 * {@inheritDoc}
	 */
	public function suggest( SuggestionRequest $request ): SuggestionResult {
		return $this->suggestWithReason( $request, 'no_connector_configured' );
	}

	/**
	 * Produces a deterministic fallback SuggestionResult annotated with an explicit fallback_reason.
	 *
	 * @param SuggestionRequest $request        Request DTO.
	 * @param string            $fallbackReason One of ai_unsupported, no_connector_configured, provider_error, invalid_response.
	 * @return SuggestionResult
	 */
	public function suggestWithReason( SuggestionRequest $request, string $fallbackReason ): SuggestionResult {
		if ( SuggestionType::SetExcerpt === $request->suggestionType ) {
			$draft     = $this->buildExcerptDraft( $request );
			$rationale = __( 'Extracted deterministically from the opening prose (connect an AI provider under Settings -> Connectors for AI-generated drafts).', 'wp-pulse' );

			return new SuggestionResult(
				postId: $request->postId,
				suggestionType: SuggestionType::SetExcerpt,
				source: SuggestionSource::DeterministicFallback,
				fallbackReason: $fallbackReason,
				suggestion: $draft,
				rationale: $rationale,
				applyFixPayload: [
					'fix_type' => FixType::SetExcerpt->value,
					'payload'  => [
						'excerpt' => $draft,
					],
				]
			);
		}

		$draft     = $this->buildImageAltDraft( $request );
		$rationale = __( 'Drafted deterministically from image caption, filename, and surrounding context (connect an AI provider under Settings -> Connectors for AI-generated drafts).', 'wp-pulse' );

		$payload = [
			'alt'                => $draft,
			'sync_media_library' => false,
		];
		if ( null !== $request->blockIndex ) {
			$payload['block_index'] = $request->blockIndex;
		}
		if ( null !== $request->attachmentId ) {
			$payload['attachment_id'] = $request->attachmentId;
		}

		return new SuggestionResult(
			postId: $request->postId,
			suggestionType: SuggestionType::SetImageAlt,
			source: SuggestionSource::DeterministicFallback,
			fallbackReason: $fallbackReason,
			suggestion: $draft,
			rationale: $rationale,
			applyFixPayload: [
				'fix_type' => FixType::SetImageAlt->value,
				'payload'  => $payload,
			]
		);
	}

	/**
	 * Extracts a 130-155 character plain-text excerpt cleanly at sentence or word boundary.
	 *
	 * @param SuggestionRequest $request Request DTO.
	 * @return string
	 */
	private function buildExcerptDraft( SuggestionRequest $request ): string {
		$cleanTitle = $this->cleanPlainText( $request->postTitle );
		$bodyRaw    = function_exists( 'strip_shortcodes' )
			? strip_shortcodes( $request->postContent )
			: $request->postContent;
		// Strip Gutenberg block comment delimiters before stripping tags.
		$bodyNoComments = (string) preg_replace( '/<!--.*?-->/s', ' ', $bodyRaw );
		$cleanBody      = $this->cleanPlainText( $bodyNoComments );

		$candidate = $cleanBody;
		if ( mb_strlen( $candidate, 'UTF-8' ) < 110 && '' !== $cleanTitle ) {
			$candidate = '' !== $candidate
				? $cleanTitle . ' — ' . $candidate
				: $cleanTitle . ' — Editorial summary and key takeaways for readers.';
		}

		if ( '' === $candidate ) {
			$candidate = 'Editorial overview summarizing the key insights and practical guidance covered in this post.';
		}

		return $this->truncateAtBoundary( $candidate, 130, 155 );
	}

	/**
	 * Builds a concise (<= 125 char) descriptive alt text draft from caption, filename, and context.
	 *
	 * @param SuggestionRequest $request Request DTO.
	 * @return string
	 */
	private function buildImageAltDraft( SuggestionRequest $request ): string {
		$caption = $this->stripRedundantPrefix( $this->cleanPlainText( $request->imageCaption ) );
		if ( mb_strlen( $caption, 'UTF-8' ) >= 10 && ! $this->isGenericTerm( $caption ) ) {
			return $this->truncateAtBoundary( $caption, 60, 125 );
		}

		$humanizedFile = $this->humanizeFilename( $request->imageFilename );
		$contextHint   = $this->cleanPlainText( $request->surroundingText );
		$cleanTitle    = $this->cleanPlainText( $request->postTitle );
		$anchorContext = '' !== $contextHint ? $contextHint : $cleanTitle;

		if ( '' !== $humanizedFile && ! $this->isGenericTerm( $humanizedFile ) ) {
			if ( mb_strlen( $humanizedFile, 'UTF-8' ) >= 18 || '' === $anchorContext ) {
				$draft = $humanizedFile;
			} else {
				$draft = sprintf( '%s illustrating %s', $humanizedFile, $this->truncateAtBoundary( $anchorContext, 40, 80 ) );
			}
		} elseif ( '' !== $anchorContext ) {
			$draft = sprintf( 'Editorial visual supporting %s', $this->truncateAtBoundary( $anchorContext, 40, 90 ) );
		} else {
			$draft = 'Editorial visual illustrating the main topic of this section';
		}

		$draft = $this->stripRedundantPrefix( $draft );

		return $this->truncateAtBoundary( $draft, 60, 125 );
	}

	/**
	 * Converts a raw image filename into readable descriptive words.
	 *
	 * @param string $filename Raw filename or URL path.
	 * @return string
	 */
	private function humanizeFilename( string $filename ): string {
		$clean = $this->cleanPlainText( $filename );
		if ( '' === $clean ) {
			return '';
		}

		$base = basename( $clean );
		// Strip file extension.
		$base = (string) preg_replace( '/\.[a-z0-9]{2,5}$/i', '', $base );
		// Strip WordPress dimension suffixes like -1024x768 or -scaled.
		$base = (string) preg_replace( '/(-\d+x\d+|-scaled|-e\d+)$/i', '', $base );
		// Strip common camera/OS prefixes.
		$base = (string) preg_replace( '/^(img|dsc|pxl|mvimg|dcim|screenshot|screen[\s_-]?shot|whatsapp[\s_-]?image|capture)[\s_-]*/i', '', $base );
		// Strip standalone numeric timestamps / version tags.
		$base = (string) preg_replace( '/\b(20\d{2}[-_]?\d{2}[-_]?\d{2}|\d{6,}|v\d+)\b/i', ' ', $base );
		// Replace separators with spaces.
		$base = (string) preg_replace( '/[-_]+/', ' ', $base );
		$base = trim( (string) preg_replace( '/\s+/u', ' ', $base ) );

		if ( '' === $base || 1 === preg_match( '/^\d+$/', $base ) ) {
			return '';
		}

		return ucfirst( strtolower( $base ) );
	}

	/**
	 * Strips redundant screen-reader prefixes like "Image of " or "Photo of ".
	 *
	 * @param string $text Candidate alt text.
	 * @return string
	 */
	private function stripRedundantPrefix( string $text ): string {
		$stripped = (string) preg_replace( '/^(image|picture|photo|photograph|graphic)\s+of\s+/i', '', trim( $text ) );
		$stripped = trim( $stripped );

		return '' !== $stripped ? ucfirst( $stripped ) : '';
	}

	/**
	 * Checks whether a candidate alt string is a generic placeholder.
	 *
	 * @param string $text Candidate text.
	 * @return bool
	 */
	private function isGenericTerm( string $text ): bool {
		$lower = strtolower( trim( $text ) );

		return 1 === preg_match( '/^(image|photo|picture|graphic|icon|banner|logo|placeholder|untitled|alt|test|hero|thumbnail)$/', $lower );
	}

	/**
	 * Truncates plain text cleanly at a sentence or word boundary without mid-word clipping.
	 *
	 * @param string $text      Input text.
	 * @param int    $preferred Preferred minimum boundary for sentence termination.
	 * @param int    $maxLength Hard maximum character length.
	 * @return string
	 */
	private function truncateAtBoundary( string $text, int $preferred, int $maxLength ): string {
		$trimmed = trim( $text );
		if ( mb_strlen( $trimmed, 'UTF-8' ) <= $maxLength ) {
			return $trimmed;
		}

		$slice = mb_substr( $trimmed, 0, $maxLength, 'UTF-8' );

		// Prefer ending at the last sentence terminator >= $preferred.
		$lastSentenceEnd = max(
			(int) mb_strrpos( $slice, '. ', 0, 'UTF-8' ),
			(int) mb_strrpos( $slice, '! ', 0, 'UTF-8' ),
			(int) mb_strrpos( $slice, '? ', 0, 'UTF-8' )
		);

		if ( $lastSentenceEnd >= $preferred - 1 ) {
			return trim( mb_substr( $slice, 0, $lastSentenceEnd + 1, 'UTF-8' ) );
		}

		// Otherwise trim cleanly at the last whitespace boundary.
		$lastSpace = mb_strrpos( $slice, ' ', 0, 'UTF-8' );
		if ( false !== $lastSpace && $lastSpace >= (int) ( $maxLength * 0.5 ) ) {
			$slice = mb_substr( $slice, 0, $lastSpace, 'UTF-8' );
		}

		$slice = rtrim( $slice, " \t\n\r\0\x0B,;:-" );
		if ( '' !== $slice && 1 !== preg_match( '/[.!?]$/', $slice ) && $maxLength >= 150 ) {
			if ( mb_strlen( $slice, 'UTF-8' ) < $maxLength ) {
				$slice .= '.';
			}
		}

		return $slice;
	}

	/**
	 * Strips HTML tags, entities, and control characters into single-line plain text.
	 *
	 * @param string $raw Raw input string.
	 * @return string
	 */
	private function cleanPlainText( string $raw ): string {
		$stripped = wp_strip_all_tags( $raw, true );
		$decoded  = html_entity_decode( $stripped, ENT_QUOTES, 'UTF-8' );
		$noCtrl   = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $decoded );
		$collapse = (string) preg_replace( '/\s+/u', ' ', $noCtrl );

		return trim( $collapse );
	}
}
