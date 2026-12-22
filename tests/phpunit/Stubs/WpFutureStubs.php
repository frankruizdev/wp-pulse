<?php
/**
 * PHPStan stubs for WordPress 6.9+ Abilities API and WordPress 7.0+ Core AI Client functions.
 *
 * Used strictly for static analysis (phpstan.neon.dist stubFiles); never loaded at runtime.
 *
 * @package WpPulse\Tests\Stubs
 */

declare(strict_types=1);

/**
 * Registers an ability category in WordPress 6.9+.
 *
 * @param string               $slug Category slug.
 * @param array<string, mixed> $args Category metadata.
 * @return mixed
 */
function wp_register_ability_category( string $slug, array $args ): mixed {}

/**
 * Registers an ability in WordPress 6.9+.
 *
 * @param string               $name Ability name (namespace/slug).
 * @param array<string, mixed> $args Ability definition.
 * @return mixed
 */
function wp_register_ability( string $name, array $args ): mixed {}

/**
 * Checks whether WordPress 7.0 Core AI Client has an active configured connector.
 *
 * @return bool
 */
function wp_supports_ai(): bool {}

/**
 * Creates a WordPress 7.0 Core AI Client prompt builder.
 *
 * @param string $prompt User prompt string.
 * @return mixed
 */
function wp_ai_client_prompt( string $prompt ): mixed {}
