<?php
/**
 * Normalized health grade bands.
 *
 * @package WpPulse\Domain
 */

declare(strict_types=1);

namespace WpPulse\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Backed enum for health score grade bands matching API_CONTRACT.md.
 */
enum HealthGrade: string {
	case Good             = 'good';
	case NeedsImprovement = 'needs-improvement';
	case Poor             = 'poor';

	/**
	 * Resolves the grade band for a numeric score (0-100) aligned with UI score bands:
	 * good >= 80, needs-improvement >= 50, poor < 50.
	 *
	 * @param float|int $score Overall or average score.
	 * @return self
	 */
	public static function fromScore( float|int $score ): self {
		if ( $score >= 80 ) {
			return self::Good;
		}

		if ( $score >= 50 ) {
			return self::NeedsImprovement;
		}

		return self::Poor;
	}
}
