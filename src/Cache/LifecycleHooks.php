<?php
/**
 * Non-recursive WordPress post lifecycle hooks for cache invalidation (TM-13).
 *
 * @package WpPulse\Cache
 */

declare(strict_types=1);

namespace WpPulse\Cache;

use WpPulse\Security\PostAccessPolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Listens to WordPress post mutations strictly for lightweight cache invalidation.
 * Never calls wp_update_post() and provides a re-entrancy guard for SafeFixService.
 */
final class LifecycleHooks {
	/**
	 * Re-entrancy guard depth while SafeFixService is applying a post update.
	 *
	 * @var int
	 */
	private int $fixNestingDepth = 0;

	/**
	 * Constructor.
	 *
	 * @param AuditCache       $auditCache   Cache coordinator.
	 * @param PostAccessPolicy $accessPolicy Supported post type policy.
	 */
	public function __construct(
		private readonly AuditCache $auditCache,
		private readonly PostAccessPolicy $accessPolicy
	) {
	}

	/**
	 * Registers lightweight invalidation hooks with WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'save_post', [ $this, 'onSavePost' ], 10, 2 );
		add_action( 'deleted_post', [ $this, 'onDeleteOrTrash' ], 10, 1 );
		add_action( 'trashed_post', [ $this, 'onDeleteOrTrash' ], 10, 1 );
		add_action( 'untrashed_post', [ $this, 'onDeleteOrTrash' ], 10, 1 );
		add_action( 'transition_post_status', [ $this, 'onTransitionPostStatus' ], 10, 3 );
		add_action( 'added_post_meta', [ $this, 'onPostMetaChange' ], 10, 4 );
		add_action( 'updated_post_meta', [ $this, 'onPostMetaChange' ], 10, 4 );
		add_action( 'deleted_post_meta', [ $this, 'onPostMetaChange' ], 10, 4 );
	}

	/**
	 * Enters the re-entrancy guard before SafeFixService invokes wp_update_post().
	 *
	 * @return void
	 */
	public function beginFix(): void {
		++$this->fixNestingDepth;
	}

	/**
	 * Exits the re-entrancy guard inside a finally block.
	 *
	 * @return void
	 */
	public function endFix(): void {
		$this->fixNestingDepth = max( 0, $this->fixNestingDepth - 1 );
	}

	/**
	 * Whether a SafeFixService update is currently in flight.
	 *
	 * @return bool
	 */
	public function isApplyingFix(): bool {
		return $this->fixNestingDepth > 0;
	}

	/**
	 * Invalidates cache on save_post (skipping autosaves, revisions, unsupported types, and active fixes).
	 *
	 * @param int           $postId Post ID.
	 * @param \WP_Post|null $post   Post object if provided.
	 * @return void
	 */
	public function onSavePost( int $postId, ?\WP_Post $post = null ): void {
		if ( $this->isApplyingFix() ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $postId ) || wp_is_post_autosave( $postId ) ) {
			return;
		}

		$postObj = $post instanceof \WP_Post ? $post : get_post( $postId );
		if ( ! $postObj instanceof \WP_Post ) {
			return;
		}

		if ( ! $this->accessPolicy->isSupportedPostType( (string) $postObj->post_type ) ) {
			return;
		}

		$this->auditCache->invalidatePost( $postId );
	}

	/**
	 * Invalidates caches when a post is deleted, trashed, or untrashed.
	 *
	 * @param int $postId Post ID.
	 * @return void
	 */
	public function onDeleteOrTrash( int $postId ): void {
		if ( $this->isApplyingFix() ) {
			return;
		}

		$this->auditCache->invalidatePost( $postId );
	}

	/**
	 * Invalidates summary epoch when a supported post changes status.
	 *
	 * @param string        $newStatus New status.
	 * @param string        $oldStatus Previous status.
	 * @param \WP_Post|null $post      Post object.
	 * @return void
	 */
	public function onTransitionPostStatus( string $newStatus, string $oldStatus, ?\WP_Post $post = null ): void {
		if ( $this->isApplyingFix() || $newStatus === $oldStatus ) {
			return;
		}

		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( ! $this->accessPolicy->isSupportedPostType( (string) $post->post_type ) ) {
			return;
		}

		$this->auditCache->bumpSummaryEpoch();
	}

	/**
	 * Invalidates cached post report and summary epoch when featured image (_thumbnail_id) changes.
	 *
	 * @param mixed  $metaId    Meta ID (or array of IDs on deleted_post_meta).
	 * @param int    $objectId  Post ID.
	 * @param string $metaKey   Updated meta key.
	 * @param mixed  $metaValue Meta value.
	 * @return void
	 */
	public function onPostMetaChange( mixed $metaId, int $objectId, string $metaKey, mixed $metaValue = null ): void {
		unset( $metaId, $metaValue );

		if ( $this->isApplyingFix() || '_thumbnail_id' !== $metaKey ) {
			return;
		}

		$this->auditCache->invalidatePost( $objectId );
	}
}
