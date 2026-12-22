<?php
/**
 * Immutable result of a per-user rate-limit check.
 *
 * @package WpPulse\Rest
 */

declare(strict_types=1);

namespace WpPulse\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Carries rate-limit allow/deny status and Retry-After metadata.
 */
final readonly class RateLimitResult {
	/**
	 * Constructor.
	 *
	 * @param bool $allowed    Whether the request is permitted.
	 * @param int  $retryAfter Seconds until the caller may retry (0 when allowed).
	 * @param int  $limit      Active window request limit.
	 * @param int  $remaining  Remaining requests in the tightest window.
	 */
	public function __construct(
		public bool $allowed,
		public int $retryAfter,
		public int $limit,
		public int $remaining
	) {
	}
}
