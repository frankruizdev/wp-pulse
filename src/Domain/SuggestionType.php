<?php
/**
 * Strict allowlist of AI / deterministic draft suggestion slugs.
 *
 * @package WpPulse\Domain
 */

declare(strict_types=1);

namespace WpPulse\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Backed enum for allowlisted draft suggestion types.
 */
enum SuggestionType: string {
	case SetExcerpt  = 'set-excerpt';
	case SetImageAlt = 'set-image-alt';

	/**
	 * Returns all allowlisted slug values.
	 *
	 * @return list<string>
	 */
	public static function values(): array {
		return array_map(
			static fn ( self $type ): string => $type->value,
			self::cases()
		);
	}
}
