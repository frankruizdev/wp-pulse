<?php
/**
 * Strict allowlist of safe auto-fix operation slugs.
 *
 * @package WpPulse\Domain
 */

declare(strict_types=1);

namespace WpPulse\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Backed enum for allowlisted deterministic safe fixes.
 */
enum FixType: string {
	case AddLinkNoopener = 'add-link-noopener';
	case SetExcerpt      = 'set-excerpt';
	case SetImageAlt     = 'set-image-alt';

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
