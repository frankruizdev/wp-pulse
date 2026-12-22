<?php
/**
 * Per-user fixed-window rate limiter for POST /audit/{post_id}/suggest (TM-07).
 *
 * @package WpPulse\Rest
 */

declare(strict_types=1);

namespace WpPulse\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Enforces both burst (10 req / 60s) and sustained (50 req / 3600s) per-user limits
 * using wp_cache_incr() when an external object cache is active, with transient fallback.
 */
final class RateLimiter {
	/**
	 * Burst limit per minute per user (THREAT_MODEL.md TM-07).
	 */
	public const MINUTE_LIMIT = 10;

	/**
	 * Burst window duration in seconds.
	 */
	public const MINUTE_WINDOW = 60;

	/**
	 * Sustained limit per hour per user (THREAT_MODEL.md TM-07).
	 */
	public const HOUR_LIMIT = 50;

	/**
	 * Sustained window duration in seconds.
	 */
	public const HOUR_WINDOW = 3600;

	/**
	 * Object cache group name.
	 */
	private const CACHE_GROUP = 'wp_pulse_ratelimit';

	/**
	 * Constructor.
	 *
	 * @param int $minuteLimit Optional override for tests (defaults to 10).
	 * @param int $hourLimit   Optional override for tests (defaults to 50).
	 */
	public function __construct(
		private readonly int $minuteLimit = self::MINUTE_LIMIT,
		private readonly int $hourLimit = self::HOUR_LIMIT
	) {
	}

	/**
	 * Attempts to consume one suggestion request token for the given user ID.
	 *
	 * @param int $userId Authenticated WordPress user ID.
	 * @return RateLimitResult
	 */
	public function attempt( int $userId ): RateLimitResult {
		$now       = time();
		$minuteKey = sprintf( 'wp_pulse_rl_suggest_m_%d', $userId );
		$hourKey   = sprintf( 'wp_pulse_rl_suggest_h_%d', $userId );

		$minuteState = $this->readWindow( $minuteKey, self::MINUTE_WINDOW, $now );
		if ( $minuteState['count'] >= $this->minuteLimit ) {
			return new RateLimitResult(
				allowed: false,
				retryAfter: max( 1, $minuteState['reset_at'] - $now ),
				limit: $this->minuteLimit,
				remaining: 0
			);
		}

		$hourState = $this->readWindow( $hourKey, self::HOUR_WINDOW, $now );
		if ( $hourState['count'] >= $this->hourLimit ) {
			return new RateLimitResult(
				allowed: false,
				retryAfter: max( 1, $hourState['reset_at'] - $now ),
				limit: $this->hourLimit,
				remaining: 0
			);
		}

		$newMinuteCount = $this->incrementWindow( $minuteKey, $minuteState, self::MINUTE_WINDOW, $now );
		if ( $newMinuteCount > $this->minuteLimit ) {
			return new RateLimitResult(
				allowed: false,
				retryAfter: max( 1, $minuteState['reset_at'] - $now ),
				limit: $this->minuteLimit,
				remaining: 0
			);
		}

		$newHourCount = $this->incrementWindow( $hourKey, $hourState, self::HOUR_WINDOW, $now );
		if ( $newHourCount > $this->hourLimit ) {
			return new RateLimitResult(
				allowed: false,
				retryAfter: max( 1, $hourState['reset_at'] - $now ),
				limit: $this->hourLimit,
				remaining: 0
			);
		}

		$remainingMinute = max( 0, $this->minuteLimit - $newMinuteCount );
		$remainingHour   = max( 0, $this->hourLimit - $newHourCount );

		return new RateLimitResult(
			allowed: true,
			retryAfter: 0,
			limit: $this->minuteLimit,
			remaining: min( $remainingMinute, $remainingHour )
		);
	}

	/**
	 * Reads current counter state for a fixed window without mutating it.
	 *
	 * @param string $key           Storage key.
	 * @param int    $windowSeconds Window duration in seconds.
	 * @param int    $now           Current Unix timestamp.
	 * @return array{count: int, reset_at: int}
	 */
	private function readWindow( string $key, int $windowSeconds, int $now ): array {
		if ( $this->useExternalObjectCache() ) {
			$count   = wp_cache_get( $key, self::CACHE_GROUP );
			$resetAt = wp_cache_get( $key . '_exp', self::CACHE_GROUP );

			if ( is_numeric( $count ) && is_numeric( $resetAt ) && (int) $resetAt > $now ) {
				return [
					'count'    => (int) $count,
					'reset_at' => (int) $resetAt,
				];
			}

			return [
				'count'    => 0,
				'reset_at' => $now + $windowSeconds,
			];
		}

		$raw = get_transient( $key );
		if ( is_array( $raw ) && isset( $raw['count'], $raw['reset_at'] ) && (int) $raw['reset_at'] > $now ) {
			return [
				'count'    => (int) $raw['count'],
				'reset_at' => (int) $raw['reset_at'],
			];
		}

		return [
			'count'    => 0,
			'reset_at' => $now + $windowSeconds,
		];
	}

	/**
	 * Increments the counter for a window atomically when external object cache is available,
	 * or persists via WordPress transients otherwise.
	 *
	 * @param string                           $key           Storage key.
	 * @param array{count: int, reset_at: int} $state         Previous read state.
	 * @param int                              $windowSeconds Window duration in seconds.
	 * @param int                              $now           Current Unix timestamp.
	 * @return int New count value.
	 */
	private function incrementWindow( string $key, array $state, int $windowSeconds, int $now ): int {
		$ttl = max( 1, $state['reset_at'] - $now );

		if ( $this->useExternalObjectCache() ) {
			if ( 0 === $state['count'] ) {
				$added = wp_cache_add( $key, 1, self::CACHE_GROUP, $windowSeconds );
				if ( $added ) {
					// SEC-06: Only set expiry timestamp when wp_cache_add() wins the window initialization race.
					wp_cache_set( $key . '_exp', $now + $windowSeconds, self::CACHE_GROUP, $windowSeconds );
					return 1;
				}
			}

			$incremented = wp_cache_incr( $key, 1, self::CACHE_GROUP );
			if ( false !== $incremented ) {
				return (int) $incremented;
			}

			$next = $state['count'] + 1;
			wp_cache_set( $key, $next, self::CACHE_GROUP, $ttl );
			return $next;
		}

		$next = $state['count'] + 1;
		set_transient(
			$key,
			[
				'count'    => $next,
				'reset_at' => $state['reset_at'],
			],
			$ttl
		);

		return $next;
	}

	/**
	 * Checks whether WordPress is backed by a persistent external object cache.
	 *
	 * @return bool
	 */
	private function useExternalObjectCache(): bool {
		return function_exists( 'wp_using_ext_object_cache' )
			&& (bool) wp_using_ext_object_cache()
			&& function_exists( 'wp_cache_incr' );
	}
}
