<?php
/**
 * Decoupled suggestion provider contract (ADR-003).
 *
 * @package WpPulse\Suggestions
 */

declare(strict_types=1);

namespace WpPulse\Suggestions;

use WpPulse\Domain\SuggestionSource;

defined( 'ABSPATH' ) || exit;

/**
 * Allows swapping or mocking WordPress 7.0 Core AI Client without vendor SDK coupling.
 */
interface SuggestionProviderInterface {
	/**
	 * Whether this provider can currently service requests.
	 *
	 * @return bool
	 */
	public function isAvailable(): bool;

	/**
	 * Returns the provenance source enum for this provider.
	 *
	 * @return SuggestionSource
	 */
	public function getSource(): SuggestionSource;

	/**
	 * Generates an editable draft suggestion. Must NEVER mutate post data.
	 *
	 * @param SuggestionRequest $request Contextual request DTO.
	 * @return SuggestionResult
	 */
	public function suggest( SuggestionRequest $request ): SuggestionResult;
}
