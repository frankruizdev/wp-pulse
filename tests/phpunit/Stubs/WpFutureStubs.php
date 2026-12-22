<?php
/**
 * PHPStan scan stubs for WordPress 7.0+ Core AI Client functions not yet in WP 6.9 stubs.
 *
 * Used strictly for static analysis (phpstan.neon.dist scanFiles); never loaded at runtime.
 *
 * @package WpPulse\Tests\Stubs
 */

declare(strict_types=1);

/**
 * Checks whether WordPress 7.0 Core AI Client has an active configured connector.
 *
 * @return bool
 */
function wp_supports_ai(): bool {
	return false;
}

/**
 * Creates a WordPress 7.0 Core AI Client prompt builder.
 *
 * @param string $prompt User prompt string.
 * @return mixed
 */
function wp_ai_client_prompt( string $prompt ): mixed {
	return null;
}
