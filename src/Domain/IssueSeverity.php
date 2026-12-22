<?php
/**
 * Audit issue severity levels.
 *
 * @package WpPulse\Domain
 */

declare(strict_types=1);

namespace WpPulse\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Backed enum for issue severity levels.
 */
enum IssueSeverity: string {
	case Critical = 'critical';
	case Warning  = 'warning';
	case Info     = 'info';
}
