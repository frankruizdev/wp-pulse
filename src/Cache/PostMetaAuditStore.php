<?php
/**
 * Post-meta backed audit report store using JSON-only serialization (TM-14).
 *
 * @package WpPulse\Cache
 */

declare(strict_types=1);

namespace WpPulse\Cache;

use WpPulse\Domain\AuditReport;
use WpPulse\Security\PostAccessPolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Stores AuditReport payloads as JSON strings inside protected _wp_pulse_audit_cache post meta.
 * Never stores serialized PHP objects.
 */
final class PostMetaAuditStore implements AuditStoreInterface {
	/**
	 * Protected post meta key.
	 */
	public const META_KEY = '_wp_pulse_audit_cache';

	/**
	 * Constructor.
	 *
	 * @param PostAccessPolicy $accessPolicy Supported post type policy.
	 */
	public function __construct(
		private readonly PostAccessPolicy $accessPolicy
	) {
	}

	/**
	 * Registers the protected post meta key with show_in_rest => false and strict auth_callback.
	 *
	 * @return void
	 */
	public function registerMeta(): void {
		if ( ! function_exists( 'register_post_meta' ) ) {
			return;
		}

		foreach ( $this->accessPolicy->getSupportedPostTypes() as $postType ) {
			register_post_meta(
				$postType,
				self::META_KEY,
				[
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => false,
					'auth_callback' => static fn ( bool $allowed, string $metaKey, int $postId ): bool => current_user_can( 'edit_post', $postId ),
				]
			);
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function get( int $postId ): ?AuditReport {
		$raw = get_post_meta( $postId, self::META_KEY, true );

		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return null;
		}

		return AuditReport::fromArray( $decoded, cached: true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function save( int $postId, AuditReport $report ): void {
		$json = wp_json_encode( $report->toArray() );
		if ( false === $json ) {
			return;
		}

		// wp_slash protects JSON escape sequences from WordPress metadata unslashing.
		update_post_meta( $postId, self::META_KEY, wp_slash( $json ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function delete( int $postId ): void {
		delete_post_meta( $postId, self::META_KEY );
	}
}
