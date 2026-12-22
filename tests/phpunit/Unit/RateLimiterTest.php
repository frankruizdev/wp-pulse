<?php
/**
 * Unit tests for RateLimiter enforcing 10/min burst & 50/hr sustained per-user quotas (TM-07 / SEC-T11).
 *
 * @package WpPulse\Tests\Unit
 */

declare(strict_types=1);

namespace WpPulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpPulse\Rest\RateLimiter;
use WpPulse\Tests\Stubs\TestState;

final class RateLimiterTest extends TestCase {
	protected function setUp(): void {
		TestState::reset();
	}

	public function testBurstLimitAllows10RequestsAndBlocks11thWithRetryAfter(): void {
		$limiter = new RateLimiter();

		for ( $i = 1; $i <= 10; ++$i ) {
			$res = $limiter->attempt( 7 );
			$this->assertTrue( $res->allowed, "Request #{$i} should be allowed." );
			$this->assertSame( 10 - $i, $res->remaining );
		}

		$blocked = $limiter->attempt( 7 );
		$this->assertFalse( $blocked->allowed );
		$this->assertGreaterThan( 0, $blocked->retryAfter );
		$this->assertLessThanOrEqual( 60, $blocked->retryAfter );

		// Different user has an independent quota.
		$otherUser = $limiter->attempt( 8 );
		$this->assertTrue( $otherUser->allowed );
	}

	public function testExternalObjectCachePathEnforcesHourlyLimit(): void {
		TestState::$useExtObjectCache = true;
		$limiter                      = new RateLimiter( minuteLimit: 100, hourLimit: 3 );

		$this->assertTrue( $limiter->attempt( 5 )->allowed );
		$this->assertTrue( $limiter->attempt( 5 )->allowed );
		$this->assertTrue( $limiter->attempt( 5 )->allowed );

		$fourth = $limiter->attempt( 5 );
		$this->assertFalse( $fourth->allowed );
		$this->assertGreaterThan( 0, $fourth->retryAfter );
	}
}
