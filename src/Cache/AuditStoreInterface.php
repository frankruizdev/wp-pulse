<?php
/**
 * Storage contract for persisted per-post audit snapshots (ADR-002).
 *
 * @package WpPulse\Cache
 */

declare(strict_types=1);

namespace WpPulse\Cache;

use WpPulse\Domain\AuditReport;

defined( 'ABSPATH' ) || exit;

/**
 * Abstraction seam allowing migration from wp_postmeta to a custom indexed table
 * without modifying AuditEngine, RestController, or AbilitiesRegistrar.
 */
interface AuditStoreInterface {
	/**
	 * Retrieves a stored audit report for the given post ID, or null if missing/corrupt.
	 *
	 * @param int $postId Post ID.
	 * @return AuditReport|null
	 */
	public function get( int $postId ): ?AuditReport;

	/**
	 * Persists an audit report for the given post ID.
	 *
	 * @param int         $postId Post ID.
	 * @param AuditReport $report Report to store.
	 * @return void
	 */
	public function save( int $postId, AuditReport $report ): void;

	/**
	 * Deletes any cached audit report for the given post ID.
	 *
	 * @param int $postId Post ID.
	 * @return void
	 */
	public function delete( int $postId ): void;
}
