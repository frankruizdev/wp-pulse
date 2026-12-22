<?php
/**
 * Centralized post & summary authorization policy (single source of truth).
 *
 * @package WpPulse\Security
 */

declare(strict_types=1);

namespace WpPulse\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Enforces anti-enumeration, object-level edit_post checks, and permission-scoped summaries
 * consistently across REST, Abilities API, and WP Admin surfaces.
 */
final class PostAccessPolicy {
	/**
	 * Internal WordPress post types that are never auditable.
	 *
	 * @var list<string>
	 */
	private const EXCLUDED_POST_TYPES = [
		'revision',
		'nav_menu_item',
		'wp_navigation',
		'wp_global_styles',
		'wp_template_part',
		'oembed_cache',
		'user_request',
	];

	/**
	 * Returns the allowlist of auditable post types.
	 *
	 * @return list<string>
	 */
	public function getSupportedPostTypes(): array {
		/**
		 * Filters the list of post types audited by WP Pulse.
		 *
		 * @param list<string> $post_types Default auditable post types.
		 */
		$filtered = apply_filters( 'wp_pulse_supported_post_types', [ 'post', 'page' ] );

		if ( ! is_array( $filtered ) ) {
			return [ 'post', 'page' ];
		}

		$allowed = [];
		foreach ( $filtered as $type ) {
			if ( is_string( $type ) && '' !== $type && ! in_array( $type, self::EXCLUDED_POST_TYPES, true ) ) {
				$allowed[] = $type;
			}
		}

		$allowed = array_values( array_unique( $allowed ) );

		return [] !== $allowed ? $allowed : [ 'post', 'page' ];
	}

	/**
	 * Checks whether a post type is in the supported allowlist.
	 *
	 * @param string $postType Post type slug.
	 * @return bool
	 */
	public function isSupportedPostType( string $postType ): bool {
		return in_array( $postType, $this->getSupportedPostTypes(), true );
	}

	/**
	 * Enforces baseline authentication and edit_posts capability BEFORE reading any post.
	 *
	 * @return true|\WP_Error
	 */
	public function checkBaseAccess(): true|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error(
				'rest_not_logged_in',
				__( 'You must be logged in to access WP Pulse.', 'wp-pulse' ),
				[ 'status' => 401 ]
			);
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return new \WP_Error(
				'wp_pulse_forbidden',
				__( 'You do not have permission to access WP Pulse editorial audits.', 'wp-pulse' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * Enforces full per-post access control with anti-enumeration ordering.
	 *
	 * Order:
	 * 1. is_user_logged_in() -> 401 (before get_post)
	 * 2. current_user_can('edit_posts') -> 403 (before get_post)
	 * 3. get_post($postId) existence & trash check -> 404
	 * 4. supported post_type allowlist -> 400
	 * 5. current_user_can('edit_post', $postId) -> 403
	 *
	 * @param int  $postId            Target post ID.
	 * @param bool $requireNotTrashed Reject trashed posts with 404.
	 * @return \WP_Post|\WP_Error
	 */
	public function checkPostAccess( int $postId, bool $requireNotTrashed = true ): \WP_Post|\WP_Error {
		$baseCheck = $this->checkBaseAccess();
		if ( is_wp_error( $baseCheck ) ) {
			return $baseCheck;
		}

		if ( $postId < 1 ) {
			return new \WP_Error(
				'wp_pulse_post_not_found',
				__( 'The requested post could not be found.', 'wp-pulse' ),
				[ 'status' => 404 ]
			);
		}

		$post = get_post( $postId );
		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error(
				'wp_pulse_post_not_found',
				__( 'The requested post could not be found.', 'wp-pulse' ),
				[ 'status' => 404 ]
			);
		}

		if ( $requireNotTrashed && 'trash' === $post->post_status ) {
			return new \WP_Error(
				'wp_pulse_post_not_found',
				__( 'The requested post is in the trash and cannot be audited.', 'wp-pulse' ),
				[ 'status' => 404 ]
			);
		}

		if ( ! $this->isSupportedPostType( (string) $post->post_type ) ) {
			return new \WP_Error(
				'wp_pulse_unsupported_post_type',
				__( 'This post type is not supported by WP Pulse.', 'wp-pulse' ),
				[ 'status' => 400 ]
			);
		}

		if ( ! current_user_can( 'edit_post', $postId ) ) {
			return new \WP_Error(
				'wp_pulse_forbidden',
				__( 'You do not have permission to edit or audit this post.', 'wp-pulse' ),
				[ 'status' => 403 ]
			);
		}

		return $post;
	}

	/**
	 * Resolves the permission-scoped cache key segment for site summary queries (SEC-09).
	 *
	 * @return string One of 'all', 'pub_others', or 'user_{id}'.
	 */
	public function getSummaryScopeKey(): string {
		if (
			current_user_can( 'edit_others_posts' )
			&& current_user_can( 'edit_published_posts' )
			&& current_user_can( 'read_private_posts' )
			&& current_user_can( 'edit_private_posts' )
		) {
			return 'all';
		}

		if (
			current_user_can( 'edit_others_posts' )
			&& current_user_can( 'edit_published_posts' )
		) {
			return 'pub_others';
		}

		return 'user_' . get_current_user_id();
	}

	/**
	 * Resolves the allowed post_status list for a site summary query based on caller capabilities.
	 *
	 * @param string $requestedStatus One of 'any', 'publish', or 'draft'.
	 * @return list<string>
	 */
	public function getAllowedSummaryStatuses( string $requestedStatus = 'any' ): array {
		if ( 'publish' === $requestedStatus ) {
			return [ 'publish' ];
		}

		if ( 'draft' === $requestedStatus ) {
			return [ 'draft' ];
		}

		$statuses = [ 'publish', 'draft', 'pending', 'future' ];

		if ( current_user_can( 'read_private_posts' ) && current_user_can( 'edit_private_posts' ) ) {
			$statuses[] = 'private';
		}

		return $statuses;
	}

	/**
	 * Whether the current user's summary queries must be restricted to their own authored posts.
	 *
	 * @return bool
	 */
	public function shouldRestrictSummaryToCurrentAuthor(): bool {
		return ! current_user_can( 'edit_others_posts' );
	}
}
