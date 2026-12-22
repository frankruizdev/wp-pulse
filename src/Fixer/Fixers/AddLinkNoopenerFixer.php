<?php
/**
 * Safe auto-fixer adding rel="noopener noreferrer" to target="_blank" anchors.
 *
 * @package WpPulse\Fixer\Fixers
 */

declare(strict_types=1);

namespace WpPulse\Fixer\Fixers;

use WpPulse\Domain\FixType;
use WpPulse\Fixer\FixerInterface;
use WpPulse\Fixer\FixResult;

defined( 'ABSPATH' ) || exit;

/**
 * Uses WP_HTML_Tag_Processor exclusively so Gutenberg block comment JSON remains byte-for-byte intact.
 */
final class AddLinkNoopenerFixer implements FixerInterface {
	/**
	 * {@inheritDoc}
	 */
	public function getFixType(): FixType {
		return FixType::AddLinkNoopener;
	}

	/**
	 * {@inheritDoc}
	 */
	public function prepare( \WP_Post $post, array $payload ): FixResult|\WP_Error {
		$targetHref = null;
		if ( array_key_exists( 'target_href', $payload ) && null !== $payload['target_href'] ) {
			if ( ! is_string( $payload['target_href'] ) || '' === trim( $payload['target_href'] ) ) {
				return new \WP_Error(
					'rest_invalid_param',
					__( 'target_href must be a non-empty URL string when provided.', 'wp-pulse' ),
					[ 'status' => 400 ]
				);
			}
			$targetHref = trim( $payload['target_href'] );
		}

		$content          = (string) $post->post_content;
		$processor        = new \WP_HTML_Tag_Processor( $content );
		$matchedAnyTarget = false;
		$changesApplied   = 0;

		while ( $processor->next_tag( [ 'tag_name' => 'A' ] ) ) {
			$targetAttr = $processor->get_attribute( 'target' );
			if ( ! is_string( $targetAttr ) || '_blank' !== strtolower( trim( $targetAttr ) ) ) {
				continue;
			}

			if ( null !== $targetHref ) {
				$hrefAttr = $processor->get_attribute( 'href' );
				$hrefVal  = is_string( $hrefAttr ) ? trim( $hrefAttr ) : '';
				if ( $hrefVal !== $targetHref && html_entity_decode( $hrefVal, ENT_QUOTES, 'UTF-8' ) !== $targetHref ) {
					continue;
				}
			}

			$matchedAnyTarget = true;

			$relAttr   = $processor->get_attribute( 'rel' );
			$relString = is_string( $relAttr ) ? trim( $relAttr ) : '';
			$tokens    = '' !== $relString ? preg_split( '/\s+/', $relString ) : [];
			$tokens    = is_array( $tokens ) ? $tokens : [];

			$normalized = [];
			foreach ( $tokens as $token ) {
				$lower = strtolower( trim( $token ) );
				if ( '' !== $lower && ! in_array( $lower, $normalized, true ) ) {
					$normalized[] = $lower;
				}
			}

			$needsUpdate = false;
			if ( ! in_array( 'noopener', $normalized, true ) ) {
				$normalized[] = 'noopener';
				$needsUpdate  = true;
			}
			if ( ! in_array( 'noreferrer', $normalized, true ) ) {
				$normalized[] = 'noreferrer';
				$needsUpdate  = true;
			}

			if ( $needsUpdate ) {
				$processor->set_attribute( 'rel', implode( ' ', $normalized ) );
				++$changesApplied;
			}
		}

		if ( ! $matchedAnyTarget ) {
			return new \WP_Error(
				'wp_pulse_fix_target_not_found',
				__( 'No qualifying target="_blank" link was found in the post content.', 'wp-pulse' ),
				[ 'status' => 422 ]
			);
		}

		if ( 0 === $changesApplied ) {
			return new FixResult(
				changed: false,
				changesApplied: 0,
				summary: __( 'All matching target="_blank" links already include rel="noopener noreferrer".', 'wp-pulse' )
			);
		}

		return new FixResult(
			changed: true,
			changesApplied: $changesApplied,
			summary: sprintf(
				/* translators: %d: number of links updated. */
				_n(
					'Added rel="noopener noreferrer" to %d external link opening in a new tab.',
					'Added rel="noopener noreferrer" to %d external links opening in a new tab.',
					$changesApplied,
					'wp-pulse'
				),
				$changesApplied
			),
			updatedPostContent: $processor->get_updated_html()
		);
	}
}
