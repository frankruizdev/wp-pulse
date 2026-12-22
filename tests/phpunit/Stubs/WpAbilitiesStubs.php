<?php
/**
 * Optional WordPress 6.9+ Abilities API function stubs loaded on demand by AbilitiesRegistrarTest.
 *
 * @package WpPulse\Tests\Stubs
 */

declare(strict_types=1);

use WpPulse\Tests\Stubs\TestState;

if ( ! function_exists( 'wp_register_ability_category' ) ) {
	/**
	 * @param string               $slug Category slug.
	 * @param array<string, mixed> $args Category args.
	 */
	function wp_register_ability_category( string $slug, array $args ): void {
		TestState::$abilityCategories[ $slug ] = $args;
	}
}

if ( ! function_exists( 'wp_register_ability' ) ) {
	/**
	 * @param string               $name Ability name.
	 * @param array<string, mixed> $args Ability args.
	 */
	function wp_register_ability( string $name, array $args ): void {
		TestState::$abilities[ $name ] = $args;
	}
}
