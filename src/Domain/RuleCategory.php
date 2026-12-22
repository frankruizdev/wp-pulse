<?php
/**
 * Audit rule scoring categories.
 *
 * @package WpPulse\Domain
 */

declare(strict_types=1);

namespace WpPulse\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Backed enum for primary audit scoring categories.
 */
enum RuleCategory: string {
	case Accessibility = 'accessibility';
	case Seo           = 'seo';
	case Performance   = 'performance';
	case Editorial     = 'editorial';
}
