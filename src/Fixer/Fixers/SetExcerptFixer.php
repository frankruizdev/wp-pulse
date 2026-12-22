<?php
/**
 * Safe auto-fixer updating post_excerpt with strict plain-text sanitization.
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
 * Strips all HTML and control characters, clamps length <= 300 chars, and updates post_excerpt.
 */
final class SetExcerptFixer implements FixerInterface {
	/**
	 * Minimum allowed sanitized excerpt length.
	 */
	public const MIN_LENGTH = 10;

	/**
	 * Maximum allowed sanitized excerpt length.
	 */
	public const MAX_LENGTH = 300;

	/**
	 * {@inheritDoc}
	 */
	public function getFixType(): FixType {
		return FixType::SetExcerpt;
	}

	/**
	 * {@inheritDoc}
	 */
	public function prepare( \WP_Post $post, array $payload ): FixResult|\WP_Error {
		if ( ! isset( $payload['excerpt'] ) || ! is_string( $payload['excerpt'] ) ) {
			return new \WP_Error(
				'rest_invalid_param',
				__( 'A non-empty excerpt string is required for set-excerpt.', 'wp-pulse' ),
				[ 'status' => 400 ]
			);
		}

		$sanitized = self::sanitizeExcerpt( $payload['excerpt'] );
		$length    = mb_strlen( $sanitized, 'UTF-8' );

		if ( $length < self::MIN_LENGTH ) {
			return new \WP_Error(
				'rest_invalid_param',
				sprintf(
					/* translators: %d: minimum character count. */
					__( 'Sanitized excerpt must be at least %d characters long.', 'wp-pulse' ),
					self::MIN_LENGTH
				),
				[ 'status' => 400 ]
			);
		}

		if ( (string) $post->post_excerpt === $sanitized ) {
			return new FixResult(
				changed: false,
				changesApplied: 0,
				summary: __( 'Post excerpt already matches the provided text.', 'wp-pulse' )
			);
		}

		return new FixResult(
			changed: true,
			changesApplied: 1,
			summary: sprintf(
				/* translators: %d: excerpt character count. */
				__( 'Updated post excerpt (%d characters).', 'wp-pulse' ),
				$length
			),
			updatedPostExcerpt: $sanitized
		);
	}

	/**
	 * Strips all HTML tags, control characters, and normalizes/clamps excerpt text.
	 *
	 * @param string $raw Raw client or suggestion excerpt text.
	 * @return string
	 */
	public static function sanitizeExcerpt( string $raw ): string {
		$stripped = wp_strip_all_tags( $raw, true );
		$noCtrl   = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $stripped );
		$clean    = sanitize_textarea_field( $noCtrl );
		$collapse = (string) preg_replace( '/\s+/u', ' ', $clean );
		$trimmed  = trim( $collapse );

		if ( mb_strlen( $trimmed, 'UTF-8' ) > self::MAX_LENGTH ) {
			$trimmed = trim( mb_substr( $trimmed, 0, self::MAX_LENGTH, 'UTF-8' ) );
		}

		return $trimmed;
	}
}
