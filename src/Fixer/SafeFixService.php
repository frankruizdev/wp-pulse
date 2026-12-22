<?php
/**
 * Safe auto-fix orchestration service with wp_slash(), intact KSES, and re-entrancy guard.
 *
 * @package WpPulse\Fixer
 */

declare(strict_types=1);

namespace WpPulse\Fixer;

use WpPulse\Cache\AuditCache;
use WpPulse\Cache\LifecycleHooks;
use WpPulse\Domain\AuditContext;
use WpPulse\Domain\FixType;

defined( 'ABSPATH' ) || exit;

/**
 * Applies allowlisted deterministic fixes safely through wp_update_post()
 * so WordPress revisions and KSES capability boundaries remain intact.
 */
final class SafeFixService {
	/**
	 * Strict per-fix-type allowlist of accepted payload keys (SEC-08).
	 *
	 * @var array<string, list<string>>
	 */
	private const ALLOWED_PAYLOAD_KEYS = [
		'add-link-noopener' => [ 'target_href' ],
		'set-excerpt'       => [ 'excerpt' ],
		'set-image-alt'     => [ 'alt', 'block_index', 'attachment_id', 'image_index', 'image_src', 'sync_media_library' ],
	];

	/**
	 * Constructor.
	 *
	 * @param FixerRegistry  $registry       Allowlisted fixer registry.
	 * @param AuditCache     $auditCache     Audit cache & engine coordinator.
	 * @param LifecycleHooks $lifecycleHooks Re-entrancy guard holder.
	 */
	public function __construct(
		private readonly FixerRegistry $registry,
		private readonly AuditCache $auditCache,
		private readonly LifecycleHooks $lifecycleHooks
	) {
	}

	/**
	 * Executes an allowlisted fix against an already-authorized WP_Post and returns
	 * the API_CONTRACT.md Section 3.3 response shape.
	 *
	 * @param \WP_Post             $post         Authorized target post.
	 * @param string               $fixTypeSlug  Requested fix_type slug.
	 * @param array<string, mixed> $payload      Fix-specific parameters.
	 * @param string|null          $expectedHash Optional optimistic-concurrency content hash.
	 * @return array{
	 *     post_id: int,
	 *     fix_type: string,
	 *     changed: bool,
	 *     changes_applied: int,
	 *     summary: string,
	 *     report: array<string, mixed>
	 * }|\WP_Error
	 */
	public function apply(
		\WP_Post $post,
		string $fixTypeSlug,
		array $payload = [],
		?string $expectedHash = null
	): array|\WP_Error {
		$fixType = FixType::tryFrom( $fixTypeSlug );
		if ( null === $fixType ) {
			return new \WP_Error(
				'wp_pulse_invalid_fix_type',
				sprintf(
					/* translators: %s: comma-separated list of allowed fix types. */
					__( 'Unsupported fix_type. Allowed values: %s.', 'wp-pulse' ),
					implode( ', ', FixType::values() )
				),
				[ 'status' => 400 ]
			);
		}

		$fixer = $this->registry->get( $fixType );
		if ( null === $fixer ) {
			return new \WP_Error(
				'wp_pulse_invalid_fix_type',
				__( 'Requested fix handler is not registered.', 'wp-pulse' ),
				[ 'status' => 400 ]
			);
		}

		// SEC-08: Reject any unallowlisted keys in fix payload.
		$allowedKeys = self::ALLOWED_PAYLOAD_KEYS[ $fixType->value ] ?? [];
		foreach ( array_keys( $payload ) as $key ) {
			if ( ! is_string( $key ) || ! in_array( $key, $allowedKeys, true ) ) {
				return new \WP_Error(
					'rest_invalid_param',
					sprintf(
						/* translators: %1$s: unexpected parameter name, %2$s: fix_type slug. */
						__( 'Unexpected payload parameter "%1$s" for fix_type "%2$s".', 'wp-pulse' ),
						(string) $key,
						$fixType->value
					),
					[ 'status' => 400 ]
				);
			}
		}

		// Optional optimistic concurrency guard (THREAT_MODEL.md Section 4.2.4).
		if ( null !== $expectedHash && '' !== $expectedHash ) {
			$currentHash = AuditContext::computeContentHashForPost( $post );
			if ( ! hash_equals( $currentHash, $expectedHash ) ) {
				return new \WP_Error(
					'wp_pulse_conflict',
					__( 'The post was modified since the last audit. Please re-scan before applying this fix.', 'wp-pulse' ),
					[ 'status' => 409 ]
				);
			}
		}

		$result = $fixer->prepare( $post, $payload );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$postId = (int) $post->ID;

		if ( $result->changed ) {
			$updateData = [ 'ID' => $postId ];
			$hasPostCol = false;

			if ( null !== $result->updatedPostContent ) {
				// Always wp_slash() to prevent wp_update_post() from stripping backslashes in block JSON.
				$updateData['post_content'] = wp_slash( $result->updatedPostContent );
				$hasPostCol                 = true;
			}

			if ( null !== $result->updatedPostExcerpt ) {
				$updateData['post_excerpt'] = wp_slash( $result->updatedPostExcerpt );
				$hasPostCol                 = true;
			}

			if ( $hasPostCol ) {
				$this->lifecycleHooks->beginFix();
				try {
					// Never disable KSES; wp_update_post runs under the authenticated user's real capabilities.
					$updateOutcome = wp_update_post( $updateData, true );
				} finally {
					$this->lifecycleHooks->endFix();
				}

				if ( is_wp_error( $updateOutcome ) ) {
					return new \WP_Error(
						'wp_pulse_fix_failed',
						__( 'Unable to save the requested fix to the post.', 'wp-pulse' ),
						[ 'status' => 500 ]
					);
				}
			}

			if ( null !== $result->syncAttachmentId && null !== $result->syncAttachmentAlt ) {
				// Re-verify attachment capability defense-in-depth (TM-05).
				if ( current_user_can( 'edit_post', $result->syncAttachmentId ) ) {
					update_post_meta(
						$result->syncAttachmentId,
						'_wp_attachment_image_alt',
						wp_slash( $result->syncAttachmentAlt )
					);
				}
			}

			$this->auditCache->invalidatePost( $postId );
		}

		$refreshedPost = get_post( $postId );
		$targetPost    = $refreshedPost instanceof \WP_Post ? $refreshedPost : $post;
		$report        = $this->auditCache->getReport( $targetPost, force: true );

		/**
		 * Fires after a WP Pulse safe fix completes.
		 *
		 * @param FixResult $result     Fix execution summary.
		 * @param \WP_Post  $targetPost Updated post object.
		 * @param FixType   $fixType    Executed fix type.
		 */
		do_action( 'wp_pulse_after_fix', $result, $targetPost, $fixType );

		return [
			'post_id'         => $postId,
			'fix_type'        => $fixType->value,
			'changed'         => $result->changed,
			'changes_applied' => $result->changesApplied,
			'summary'         => $result->summary,
			'report'          => $report->toArray(),
		];
	}
}
