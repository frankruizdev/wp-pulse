<?php
/**
 * Contract for allowlisted deterministic safe auto-fixers.
 *
 * @package WpPulse\Fixer
 */

declare(strict_types=1);

namespace WpPulse\Fixer;

use WpPulse\Domain\FixType;

defined( 'ABSPATH' ) || exit;

/**
 * Every safe fixer validates its payload and computes non-destructive updates without
 * directly writing to wp_posts (persistence is centralized in SafeFixService).
 */
interface FixerInterface {
	/**
	 * Returns the allowlisted FixType handled by this fixer.
	 *
	 * @return FixType
	 */
	public function getFixType(): FixType;

	/**
	 * Computes safe updates for the given post and validated payload.
	 *
	 * @param \WP_Post             $post    Target post object.
	 * @param array<string, mixed> $payload Fix-specific request payload.
	 * @return FixResult|\WP_Error
	 */
	public function prepare( \WP_Post $post, array $payload ): FixResult|\WP_Error;
}
