<?php
/**
 * Provenance source of an editorial suggestion.
 *
 * @package WpPulse\Domain
 */

declare(strict_types=1);

namespace WpPulse\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Backed enum for suggestion provenance.
 */
enum SuggestionSource: string {
	case AiConnector           = 'ai-connector';
	case DeterministicFallback = 'deterministic-fallback';
}
