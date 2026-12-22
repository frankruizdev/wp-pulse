<?php
/**
 * Read-only AI suggestion orchestrator with zero-trust output sanitization & safe fallback.
 *
 * @package WpPulse\Suggestions
 */

declare(strict_types=1);

namespace WpPulse\Suggestions;

use WpPulse\Domain\AuditContext;
use WpPulse\Domain\FixType;
use WpPulse\Domain\SuggestionSource;
use WpPulse\Domain\SuggestionType;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates SuggestionProviderInterface (WordPress 7.0 Core AI Client) and
 * DeterministicSuggestionProvider fallback. Strictly read-only — never mutates wp_posts.
 */
final class AiSuggestionService {
	/**
	 * Maximum sanitized character length for excerpt suggestions (TM-06).
	 */
	public const MAX_EXCERPT_CHARS = 160;

	/**
	 * Maximum sanitized character length for image alt suggestions (TM-06).
	 */
	public const MAX_IMAGE_ALT_CHARS = 125;

	/**
	 * Constructor.
	 *
	 * @param SuggestionProviderInterface     $primaryProvider  Primary AI provider (WpAiClientProvider).
	 * @param DeterministicSuggestionProvider $fallbackProvider Always-available deterministic fallback.
	 */
	public function __construct(
		private readonly SuggestionProviderInterface $primaryProvider,
		private readonly DeterministicSuggestionProvider $fallbackProvider
	) {
	}

	/**
	 * Builds a contextual SuggestionRequest from a WP_Post and generates a sanitized draft.
	 *
	 * @param \WP_Post             $post               Authorized post.
	 * @param string               $suggestionTypeSlug Allowlisted suggestion_type slug.
	 * @param array<string, mixed> $target             Optional target locator (required for set-image-alt).
	 * @return SuggestionResult|\WP_Error
	 */
	public function suggestForPost(
		\WP_Post $post,
		string $suggestionTypeSlug,
		array $target = []
	): SuggestionResult|\WP_Error {
		$suggestionType = SuggestionType::tryFrom( $suggestionTypeSlug );
		if ( null === $suggestionType ) {
			return new \WP_Error(
				'wp_pulse_invalid_suggestion_type',
				sprintf(
					/* translators: %s: allowed suggestion types. */
					__( 'Unsupported suggestion_type. Allowed values: %s.', 'wp-pulse' ),
					implode( ', ', SuggestionType::values() )
				),
				[ 'status' => 400 ]
			);
		}

		$blockIndex   = isset( $target['block_index'] ) && is_int( $target['block_index'] ) && $target['block_index'] >= 0
			? $target['block_index']
			: null;
		$attachmentId = isset( $target['attachment_id'] ) && is_int( $target['attachment_id'] ) && $target['attachment_id'] >= 1
			? $target['attachment_id']
			: null;

		$imageFilename   = '';
		$imageCaption    = '';
		$surroundingText = '';

		if ( SuggestionType::SetImageAlt === $suggestionType ) {
			if ( null === $blockIndex && null === $attachmentId ) {
				return new \WP_Error(
					'rest_invalid_param',
					__( 'target.block_index or target.attachment_id is required for set-image-alt suggestions.', 'wp-pulse' ),
					[ 'status' => 400 ]
				);
			}

			$extracted = $this->extractImageContext( (string) $post->post_content, $blockIndex, $attachmentId );
			if ( null === $extracted ) {
				return new \WP_Error(
					'wp_pulse_fix_target_not_found',
					__( 'The target image could not be located in the post content.', 'wp-pulse' ),
					[ 'status' => 422 ]
				);
			}

			$imageFilename   = $extracted['filename'];
			$imageCaption    = $extracted['caption'];
			$surroundingText = $extracted['surrounding'];
		}

		$request = new SuggestionRequest(
			postId: (int) $post->ID,
			suggestionType: $suggestionType,
			postTitle: (string) $post->post_title,
			postContent: (string) $post->post_content,
			blockIndex: $blockIndex,
			attachmentId: $attachmentId,
			imageFilename: $imageFilename,
			imageCaption: $imageCaption,
			surroundingText: $surroundingText
		);

		return $this->generate( $request );
	}

	/**
	 * Executes the primary provider with fail-closed deterministic fallback and zero-trust output sanitization.
	 *
	 * @param SuggestionRequest $request Contextual request DTO.
	 * @return SuggestionResult
	 */
	public function generate( SuggestionRequest $request ): SuggestionResult {
		$fallbackReason = null;

		if ( $this->primaryProvider->isAvailable() ) {
			try {
				$rawResult = $this->primaryProvider->suggest( $request );
				$sanitized = $this->sanitizeResult( $rawResult, $request );

				if ( null !== $sanitized ) {
					return $sanitized;
				}

				$fallbackReason = 'invalid_response';
			} catch ( \Throwable ) {
				$fallbackReason = $this->primaryProvider instanceof WpAiClientProvider
					? $this->primaryProvider->getLastFailureReason()
					: 'provider_error';
			}
		} else {
			$fallbackReason = $this->primaryProvider instanceof WpAiClientProvider
				? $this->primaryProvider->getLastFailureReason()
				: ( function_exists( 'wp_supports_ai' ) ? 'no_connector_configured' : 'ai_unsupported' );
		}

		/**
		 * Fires whenever WP Pulse falls back from the Core AI Client to deterministic extraction.
		 *
		 * @param string            $fallbackReason Sanitized reason code.
		 * @param SuggestionRequest $request        Suggestion request context.
		 */
		if ( function_exists( 'do_action' ) ) {
			do_action( 'wp_pulse_ai_fallback', $fallbackReason, $request );
		}

		$fallback = $this->fallbackProvider->suggestWithReason( $request, $fallbackReason );

		return $this->sanitizeResult( $fallback, $request ) ?? $fallback;
	}

	/**
	 * Independently validates and sanitizes ANY provider output (zero-trust boundary — TM-06 / SEC-T09).
	 *
	 * @param SuggestionResult  $result  Raw provider output.
	 * @param SuggestionRequest $request Original request.
	 * @return SuggestionResult|null Returns null if sanitized output is empty/unusable.
	 */
	private function sanitizeResult( SuggestionResult $result, SuggestionRequest $request ): ?SuggestionResult {
		$maxChars = SuggestionType::SetExcerpt === $request->suggestionType
			? self::MAX_EXCERPT_CHARS
			: self::MAX_IMAGE_ALT_CHARS;

		$cleanSuggestion = $this->sanitizeSuggestionText( $result->suggestion, $maxChars, $request->suggestionType );
		if ( '' === $cleanSuggestion ) {
			return null;
		}

		$cleanRationale = $this->sanitizePlainLine( $result->rationale, 240 );
		if ( '' === $cleanRationale ) {
			$cleanRationale = __( 'Draft suggestion ready for editorial review.', 'wp-pulse' );
		}

		$applyPayload = SuggestionType::SetExcerpt === $request->suggestionType
			? [
				'fix_type' => FixType::SetExcerpt->value,
				'payload'  => [
					'excerpt' => $cleanSuggestion,
				],
			]
			: [
				'fix_type' => FixType::SetImageAlt->value,
				'payload'  => $this->buildImageFixPayload( $cleanSuggestion, $request->blockIndex, $request->attachmentId ),
			];

		$fallbackReason = SuggestionSource::AiConnector === $result->source ? null : $result->fallbackReason;

		return new SuggestionResult(
			postId: $request->postId,
			suggestionType: $request->suggestionType,
			source: $result->source,
			fallbackReason: $fallbackReason,
			suggestion: $cleanSuggestion,
			rationale: $cleanRationale,
			applyFixPayload: $applyPayload
		);
	}

	/**
	 * Strips all HTML tags, markdown wrappers, control characters, and clamps length strictly.
	 *
	 * @param string         $raw  Raw model or fallback output.
	 * @param int            $max  Maximum allowed UTF-8 character length.
	 * @param SuggestionType $type Suggestion type.
	 * @return string
	 */
	private function sanitizeSuggestionText( string $raw, int $max, SuggestionType $type ): string {
		$clean = $this->sanitizePlainLine( $raw, $max * 2 );

		// Strip accidental wrapping quotes or markdown backticks from LLM responses.
		$clean = trim( $clean, " \t\n\r\0\x0B\"'`" );

		if ( SuggestionType::SetImageAlt === $type ) {
			$clean = (string) preg_replace( '/^(image|picture|photo|photograph|graphic)\s+of\s+/i', '', $clean );
			$clean = trim( $clean );
		}

		if ( mb_strlen( $clean, 'UTF-8' ) > $max ) {
			$clean = trim( mb_substr( $clean, 0, $max, 'UTF-8' ) );
		}

		return $clean;
	}

	/**
	 * Strips HTML tags, control characters, and collapses whitespace into a bounded plain string.
	 *
	 * @param string $raw Raw text.
	 * @param int    $max Max length.
	 * @return string
	 */
	private function sanitizePlainLine( string $raw, int $max ): string {
		$stripped = wp_strip_all_tags( $raw, true );
		$decoded  = html_entity_decode( $stripped, ENT_QUOTES, 'UTF-8' );
		$noCtrl   = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $decoded );
		$clean    = sanitize_text_field( $noCtrl );
		$collapse = (string) preg_replace( '/\s+/u', ' ', $clean );
		$trimmed  = trim( $collapse );

		if ( mb_strlen( $trimmed, 'UTF-8' ) > $max ) {
			$trimmed = trim( mb_substr( $trimmed, 0, $max, 'UTF-8' ) );
		}

		return $trimmed;
	}

	/**
	 * Builds the apply_fix_payload['payload'] for set-image-alt.
	 *
	 * @param string   $alt          Sanitized alt draft.
	 * @param int|null $blockIndex   Optional block index.
	 * @param int|null $attachmentId Optional attachment ID.
	 * @return array<string, mixed>
	 */
	private function buildImageFixPayload( string $alt, ?int $blockIndex, ?int $attachmentId ): array {
		$payload = [
			'alt' => $alt,
		];
		if ( null !== $blockIndex ) {
			$payload['block_index'] = $blockIndex;
		}
		if ( null !== $attachmentId ) {
			$payload['attachment_id'] = $attachmentId;
		}
		$payload['sync_media_library'] = false;

		return $payload;
	}

	/**
	 * Extracts image filename, caption, and nearest preceding heading/text from post content.
	 *
	 * Returns null when the referenced image does not exist inside the post content (SEC-01).
	 *
	 * @param string   $content      Raw post content.
	 * @param int|null $blockIndex   Target block index.
	 * @param int|null $attachmentId Target attachment ID.
	 * @return array{filename: string, caption: string, surrounding: string}|null
	 */
	private function extractImageContext( string $content, ?int $blockIndex, ?int $attachmentId ): ?array {
		$blocks           = function_exists( 'parse_blocks' ) ? parse_blocks( $content ) : [];
		$meaningfulBlocks = [];

		foreach ( $blocks as $block ) {
			$name = $block['blockName'] ?? null;
			$html = isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ? $block['innerHTML'] : '';
			if ( null === $name && '' === trim( $html ) ) {
				continue;
			}
			$meaningfulBlocks[] = $block;
		}

		$matchedIndex = null;
		$filename     = '';
		$caption      = '';

		foreach ( $meaningfulBlocks as $idx => $block ) {
			$html     = $this->flattenBlockHtml( $block, 1 );
			$attId    = isset( $block['attrs']['id'] ) && is_numeric( $block['attrs']['id'] ) ? (int) $block['attrs']['id'] : null;
			$isTarget = ( null !== $blockIndex && $idx === $blockIndex )
				|| ( null === $blockIndex && null !== $attachmentId && ( $attId === $attachmentId || str_contains( $html, 'wp-image-' . $attachmentId ) ) );

			if ( $isTarget ) {
				$processor  = new \WP_HTML_Tag_Processor( $html );
				$inCaption  = false;
				$captionBuf = '';
				$hasImgTag  = false;

				while ( $processor->next_token() ) {
					$tokType = $processor->get_token_type();
					if ( '#text' === $tokType && $inCaption ) {
						$captionBuf .= $processor->get_modifiable_text();
						continue;
					}
					if ( '#tag' !== $tokType ) {
						continue;
					}
					$tag = strtoupper( (string) $processor->get_tag() );
					if ( 'IMG' === $tag && ! $processor->is_tag_closer() ) {
						$hasImgTag = true;
						if ( '' === $filename ) {
							$src = $processor->get_attribute( 'src' );
							if ( is_string( $src ) && '' !== $src ) {
								$path     = (string) wp_parse_url( $src, PHP_URL_PATH );
								$filename = basename( $path );
							}
						}
					} elseif ( 'FIGCAPTION' === $tag ) {
						$inCaption = ! $processor->is_tag_closer();
					}
				}

				if ( $hasImgTag ) {
					$matchedIndex = $idx;
					$caption      = trim( html_entity_decode( $captionBuf, ENT_QUOTES, 'UTF-8' ) );
					break;
				}
			}
		}

		// SEC-01: Target image MUST exist inside this post's content before reading any attachment metadata.
		if ( null === $matchedIndex ) {
			return null;
		}

		if ( '' === $filename && null !== $attachmentId && current_user_can( 'read_post', $attachmentId ) ) {
			$attPost = get_post( $attachmentId );
			if ( $attPost instanceof \WP_Post && 'attachment' === $attPost->post_type ) {
				$filename = (string) $attPost->post_title;
			}
		}

		// Collect nearest preceding heading or adjacent paragraph for context.
		$surroundingParts = [];
		$startIndex       = max( 0, $matchedIndex - 3 );
		for ( $i = $matchedIndex - 1; $i >= $startIndex; --$i ) {
			$prevHtml = $this->flattenBlockHtml( $meaningfulBlocks[ $i ], 1 );
			$prevText = trim( wp_strip_all_tags( $prevHtml, true ) );
			if ( '' !== $prevText ) {
				array_unshift( $surroundingParts, $prevText );
				$prevName = $meaningfulBlocks[ $i ]['blockName'] ?? null;
				if ( 'core/heading' === $prevName ) {
					break;
				}
			}
		}

		return [
			'filename'    => $filename,
			'caption'     => $caption,
			'surrounding' => implode( ' ', $surroundingParts ),
		];
	}

	/**
	 * Concatenates a block's HTML and innerBlocks HTML safely within MAX_BLOCK_DEPTH.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @param int                  $depth Recursion depth.
	 * @return string
	 */
	private function flattenBlockHtml( array $block, int $depth ): string {
		if ( $depth > AuditContext::MAX_BLOCK_DEPTH ) {
			return '';
		}

		$out = isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ? $block['innerHTML'] : '';
		if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			foreach ( $block['innerBlocks'] as $inner ) {
				if ( is_array( $inner ) ) {
					$out .= ' ' . $this->flattenBlockHtml( $inner, $depth + 1 );
				}
			}
		}

		return $out;
	}
}
