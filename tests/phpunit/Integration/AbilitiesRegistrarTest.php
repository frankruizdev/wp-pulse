<?php
/**
 * Integration tests for WordPress Abilities API (WP 6.9+/7.0+) registration,
 * graceful WP < 6.9 guard, discovery vs execution permission callbacks, and MCP annotations (SEC-T12).
 *
 * @package WpPulse\Tests\Integration
 */

declare(strict_types=1);

namespace WpPulse\Tests\Integration;

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;
use WpPulse\Abilities\AbilitiesRegistrar;
use WpPulse\Plugin;
use WpPulse\Tests\Stubs\TestState;

final class AbilitiesRegistrarTest extends TestCase {
	protected function setUp(): void {
		TestState::reset();
		Plugin::resetInstance();
	}

	public function testGracefulNoOpWhenAbilitiesApiFunctionsAreAbsent(): void {
		$plugin    = Plugin::instance();
		$registrar = $plugin->getAbilitiesRegistrar();

		// Must not fatal when wp_register_ability_category / wp_register_ability are absent.
		$registrar->registerCategory();
		$registrar->registerAbilities();

		$this->assertSame( [], TestState::$abilityCategories );
		$this->assertSame( [], TestState::$abilities );
	}

	#[Depends( 'testGracefulNoOpWhenAbilitiesApiFunctionsAreAbsent' )]
	public function testRegistersCategoryAndThreeAbilitiesWithStrictSecurityBoundaries(): void {
		require_once __DIR__ . '/../Stubs/WpAbilitiesStubs.php';

		$plugin = Plugin::instance();
		$plugin->boot();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );

		$this->assertArrayHasKey( AbilitiesRegistrar::CATEGORY_SLUG, TestState::$abilityCategories );
		$this->assertArrayHasKey( 'wp-pulse/audit-post', TestState::$abilities );
		$this->assertArrayHasKey( 'wp-pulse/site-health-summary', TestState::$abilities );
		$this->assertArrayHasKey( 'wp-pulse/apply-safe-fix', TestState::$abilities );

		// Verify strict MCP readonly/destructive annotations (SEC-T12).
		$this->assertTrue( TestState::$abilities['wp-pulse/audit-post']['meta']['annotations']['readonly'] );
		$this->assertTrue( TestState::$abilities['wp-pulse/site-health-summary']['meta']['annotations']['readonly'] );
		$this->assertFalse( TestState::$abilities['wp-pulse/apply-safe-fix']['meta']['annotations']['readonly'] );
		$this->assertFalse( TestState::$abilities['wp-pulse/apply-safe-fix']['meta']['annotations']['destructive'] );

		// Seed Editor post #10 and Contributor draft #11.
		TestState::setUser( 1, 'editor', false );
		TestState::setUser( 2, 'contributor', true );
		TestState::seedPost( [ 'ID' => 10, 'post_author' => '1', 'post_status' => 'draft' ] );
		TestState::seedPost( [ 'ID' => 11, 'post_author' => '2', 'post_status' => 'draft', 'post_title' => 'Contributor Own Post Title Here' ] );

		$auditPerm = TestState::$abilities['wp-pulse/audit-post']['permission_callback'];
		$auditExec = TestState::$abilities['wp-pulse/audit-post']['execute_callback'];
		$fixPerm   = TestState::$abilities['wp-pulse/apply-safe-fix']['permission_callback'];
		$fixExec   = TestState::$abilities['wp-pulse/apply-safe-fix']['execute_callback'];

		// Discovery check (null input) allowed for Contributor (has edit_posts).
		$this->assertTrue( $auditPerm( null ) );
		$this->assertTrue( $fixPerm( null ) );

		// Execution check on Editor's post #10 DENIED for Contributor.
		$this->assertFalse( $auditPerm( [ 'post_id' => 10 ] ) );
		$this->assertFalse( $fixPerm( [ 'post_id' => 10 ] ) );

		// Defense-in-depth inside execute_callback returns clean WP_Error.
		$deniedAudit = $auditExec( [ 'post_id' => 10 ] );
		$this->assertInstanceOf( \WP_Error::class, $deniedAudit );
		$this->assertSame( 'wp_pulse_forbidden', $deniedAudit->get_error_code() );

		$deniedFix = $fixExec( [ 'post_id' => 10, 'fix_type' => 'add-link-noopener' ] );
		$this->assertInstanceOf( \WP_Error::class, $deniedFix );
		$this->assertSame( 'wp_pulse_forbidden', $deniedFix->get_error_code() );

		// Own draft #11 ALLOWED for Contributor.
		$this->assertTrue( $auditPerm( [ 'post_id' => 11 ] ) );
		$allowedAudit = $auditExec( [ 'post_id' => 11 ] );
		$this->assertIsArray( $allowedAudit );
		$this->assertSame( 11, $allowedAudit['post_id'] );

		// Unauthenticated user denied discovery & execution.
		TestState::logout();
		$this->assertFalse( $auditPerm( null ) );
		$this->assertFalse( $auditPerm( [ 'post_id' => 11 ] ) );
	}
}
