<?php
/**
 * Hash-validated audit cache & permission-scoped epoch-keyed summary service.
 *
 * @package WpPulse\Cache
 */

declare(strict_types=1);

namespace WpPulse\Cache;

use WpPulse\Domain\AuditContext;
use WpPulse\Domain\AuditReport;
use WpPulse\Domain\HealthGrade;
use WpPulse\Engine\AuditEngine;
use WpPulse\Security\PostAccessPolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates per-post hash-keyed audit caching and bounded, permission-scoped site summaries.
 */
final class AuditCache {
	/**
	 * Option key storing the monotonic O(1) summary invalidation epoch counter.
	 */
	public const SUMMARY_EPOCH_OPTION = 'wp_pulse_summary_epoch';

	/**
	 * Default summary transient TTL in seconds (5 minutes).
	 */
	public const DEFAULT_SUMMARY_TTL = 300;

	/**
	 * Hard cap on fresh on-demand audits per cold-cache summary HTTP call.
	 */
	public const MAX_COMPUTE_PER_REQUEST = 25;

	/**
	 * Hard scale ceiling on posts inspected per summary request.
	 */
	public const MAX_SUMMARY_LIMIT = 100;

	/**
	 * Constructor.
	 *
	 * @param AuditEngine         $engine       Deterministic audit engine.
	 * @param AuditStoreInterface $store        Per-post report store.
	 * @param PostAccessPolicy    $accessPolicy Authorization & scoping policy.
	 */
	public function __construct(
		private readonly AuditEngine $engine,
		private readonly AuditStoreInterface $store,
		private readonly PostAccessPolicy $accessPolicy
	) {
	}

	/**
	 * Returns a cached or freshly computed AuditReport for a WP_Post.
	 *
	 * @param \WP_Post $post  Target post.
	 * @param bool     $force When true, bypasses cache and forces re-evaluation.
	 * @return AuditReport
	 */
	public function getReport( \WP_Post $post, bool $force = false ): AuditReport {
		$postId      = (int) $post->ID;
		$currentHash = AuditContext::computeContentHashForPost( $post );

		if ( ! $force ) {
			$stored = $this->store->get( $postId );
			if (
				null !== $stored
				&& $stored->contentHash === $currentHash
				&& AuditEngine::SCHEMA_VERSION === $stored->schemaVersion
			) {
				return $stored->withCached( true );
			}
		}

		$context = AuditContext::fromPost( $post );
		$report  = $this->engine->evaluate( $context );

		$this->store->save( $postId, $report );

		if ( $force ) {
			$this->bumpSummaryEpoch();
		}

		/**
		 * Fires after a fresh WP Pulse audit report is computed and persisted.
		 *
		 * @param AuditReport $report Fresh audit report.
		 * @param \WP_Post    $post   Audited post object.
		 */
		do_action( 'wp_pulse_after_audit', $report, $post );

		return $report->withCached( false );
	}

	/**
	 * Invalidates cached audit data for a single post and atomically invalidates all scoped summaries.
	 *
	 * @param int $postId Post ID.
	 * @return void
	 */
	public function invalidatePost( int $postId ): void {
		if ( $postId > 0 ) {
			$this->store->delete( $postId );
		}

		$this->bumpSummaryEpoch();
	}

	/**
	 * Increments the O(1) summary epoch option so all permission-scoped summary transients
	 * invalidate atomically without wildcard database scans.
	 *
	 * @return int New epoch value.
	 */
	public function bumpSummaryEpoch(): int {
		$next = $this->getSummaryEpoch() + 1;
		update_option( self::SUMMARY_EPOCH_OPTION, $next, false );

		return $next;
	}

	/**
	 * Returns the current summary invalidation epoch counter.
	 *
	 * @return int
	 */
	public function getSummaryEpoch(): int {
		$raw = get_option( self::SUMMARY_EPOCH_OPTION, 1 );

		return is_numeric( $raw ) && (int) $raw >= 1 ? (int) $raw : 1;
	}

	/**
	 * Returns a bounded, permission-scoped site-wide editorial health summary.
	 *
	 * @param int    $limit        Maximum posts to sample (clamped 1..100).
	 * @param string $postStatus   One of 'any', 'publish', or 'draft'.
	 * @param int    $worstLimit   Maximum entries in worst_posts (clamped 1..25).
	 * @param bool   $forceRefresh When true, bypasses the cached summary transient.
	 * @return array{
	 *     generated_at: string,
	 *     cached: bool,
	 *     ai_connector_available: bool,
	 *     sample_limit: int,
	 *     posts_evaluated: int,
	 *     posts_unaudited: int,
	 *     healthy_posts_count: int,
	 *     published_count: int,
	 *     draft_count: int,
	 *     critical_posts_count: int,
	 *     average_score: float,
	 *     grade: string,
	 *     category_averages: array{accessibility: float, seo: float, performance: float, editorial: float},
	 *     issue_totals: array{critical: int, warning: int, info: int, total: int},
	 *     top_rules: list<array{rule: string, count: int, critical_count: int, severity: string}>,
	 *     worst_posts: list<array{
	 *         post_id: int,
	 *         post_title: string,
	 *         post_type: string,
	 *         post_status: string,
	 *         edit_url: string,
	 *         score: int,
	 *         grade: string,
	 *         issue_counts: array{critical: int, warning: int, info: int, total: int},
	 *         audited_at: string
	 *     }>
	 * }
	 */
	public function getSiteSummary(
		int $limit = 50,
		string $postStatus = 'any',
		int $worstLimit = 10,
		bool $forceRefresh = false
	): array {
		$sampleLimit = max( 1, min( self::MAX_SUMMARY_LIMIT, $limit ) );
		$worstCap    = max( 1, min( 25, $worstLimit ) );
		$statusParam = in_array( $postStatus, [ 'any', 'publish', 'draft' ], true ) ? $postStatus : 'any';

		$scopeKey     = $this->accessPolicy->getSummaryScopeKey();
		$epoch        = $this->getSummaryEpoch();
		$transientKey = sprintf(
			'wp_pulse_sum_%d_%s_%s',
			$epoch,
			$scopeKey,
			substr( md5( "{$sampleLimit}:{$statusParam}:{$worstCap}" ), 0, 12 )
		);

		if ( ! $forceRefresh ) {
			$cachedRaw = get_transient( $transientKey );
			if ( is_string( $cachedRaw ) && '' !== $cachedRaw ) {
				$decoded = json_decode( $cachedRaw, true );
				if (
					is_array( $decoded )
					&& isset(
						$decoded['posts_evaluated'],
						$decoded['worst_posts'],
						$decoded['healthy_posts_count'],
						$decoded['published_count'],
						$decoded['draft_count'],
						$decoded['critical_posts_count']
					)
				) {
					$decoded['cached']                 = true;
					$decoded['ai_connector_available'] = $this->isAiConnectorAvailable();
					/** @var array{generated_at: string, cached: bool, ai_connector_available: bool, sample_limit: int, posts_evaluated: int, posts_unaudited: int, healthy_posts_count: int, published_count: int, draft_count: int, critical_posts_count: int, average_score: float, grade: string, category_averages: array{accessibility: float, seo: float, performance: float, editorial: float}, issue_totals: array{critical: int, warning: int, info: int, total: int}, top_rules: list<array{rule: string, count: int, critical_count: int, severity: string}>, worst_posts: list<array{post_id: int, post_title: string, post_type: string, post_status: string, edit_url: string, score: int, grade: string, issue_counts: array{critical: int, warning: int, info: int, total: int}, audited_at: string}>} $decoded */
					return $decoded;
				}
			}
		}

		$queryArgs = [
			'post_type'              => $this->accessPolicy->getSupportedPostTypes(),
			'post_status'            => $this->accessPolicy->getAllowedSummaryStatuses( $statusParam ),
			'posts_per_page'         => $sampleLimit,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => true,
		];

		if ( $this->accessPolicy->shouldRestrictSummaryToCurrentAuthor() ) {
			$queryArgs['author'] = get_current_user_id();
		}

		$query            = new \WP_Query( $queryArgs );
		$posts            = is_array( $query->posts ) ? $query->posts : [];
		$computedThisCall = 0;
		$unauditedCount   = 0;

		/** @var list<array{post: \WP_Post, report: AuditReport}> $evaluated */
		$evaluated = [];

		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			// Defense-in-depth post-filter capability check (TM-02).
			if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
				continue;
			}

			$currentHash = AuditContext::computeContentHashForPost( $post );
			$stored      = $this->store->get( (int) $post->ID );

			if (
				null !== $stored
				&& $stored->contentHash === $currentHash
				&& AuditEngine::SCHEMA_VERSION === $stored->schemaVersion
			) {
				$evaluated[] = [
					'post'   => $post,
					'report' => $stored,
				];
				continue;
			}

			if ( $computedThisCall >= self::MAX_COMPUTE_PER_REQUEST ) {
				++$unauditedCount;
				continue;
			}

			$fresh = $this->engine->evaluate( AuditContext::fromPost( $post ) );
			$this->store->save( (int) $post->ID, $fresh );
			++$computedThisCall;

			$evaluated[] = [
				'post'   => $post,
				'report' => $fresh,
			];
		}

		$postsEvaluated     = count( $evaluated );
		$scoreSum           = 0;
		$healthyPostsCount  = 0;
		$publishedCount     = 0;
		$draftCount         = 0;
		$criticalPostsCount = 0;
		$catSums            = [
			'accessibility' => 0,
			'seo'           => 0,
			'performance'   => 0,
			'editorial'     => 0,
		];
		$issueTotals        = [
			'critical' => 0,
			'warning'  => 0,
			'info'     => 0,
			'total'    => 0,
		];

		/** @var array<string, array{rule: string, count: int, critical_count: int, severity: string}> $ruleAgg */
		$ruleAgg = [];

		/** @var list<array{post_id: int, post_title: string, post_type: string, post_status: string, edit_url: string, score: int, grade: string, issue_counts: array{critical: int, warning: int, info: int, total: int}, audited_at: string}> $postRows */
		$postRows = [];

		foreach ( $evaluated as $entry ) {
			$post   = $entry['post'];
			$report = $entry['report'];

			$scoreSum                 += $report->score;
			$catSums['accessibility'] += $report->categoryScores['accessibility'];
			$catSums['seo']           += $report->categoryScores['seo'];
			$catSums['performance']   += $report->categoryScores['performance'];
			$catSums['editorial']     += $report->categoryScores['editorial'];

			if ( $report->score >= 80 ) {
				++$healthyPostsCount;
			}
			if ( 'publish' === $post->post_status ) {
				++$publishedCount;
			} elseif ( 'draft' === $post->post_status ) {
				++$draftCount;
			}
			if ( $report->issueCounts['critical'] > 0 ) {
				++$criticalPostsCount;
			}

			$issueTotals['critical'] += $report->issueCounts['critical'];
			$issueTotals['warning']  += $report->issueCounts['warning'];
			$issueTotals['info']     += $report->issueCounts['info'];
			$issueTotals['total']    += $report->issueCounts['total'];

			foreach ( $report->issues as $issue ) {
				$ruleSlug = $issue->rule;
				$sev      = $issue->severity->value;
				if ( ! isset( $ruleAgg[ $ruleSlug ] ) ) {
					$ruleAgg[ $ruleSlug ] = [
						'rule'           => $ruleSlug,
						'count'          => 0,
						'critical_count' => 0,
						'severity'       => $sev,
					];
				}
				++$ruleAgg[ $ruleSlug ]['count'];
				if ( 'critical' === $sev ) {
					++$ruleAgg[ $ruleSlug ]['critical_count'];
				}
				if ( $this->severityWeight( $sev ) > $this->severityWeight( $ruleAgg[ $ruleSlug ]['severity'] ) ) {
					$ruleAgg[ $ruleSlug ]['severity'] = $sev;
				}
			}

			$editLink = get_edit_post_link( (int) $post->ID, 'raw' );
			if ( ! is_string( $editLink ) || '' === $editLink ) {
				$editLink = admin_url( sprintf( 'post.php?post=%d&action=edit', (int) $post->ID ) );
			}

			$postRows[] = [
				'post_id'      => (int) $post->ID,
				'post_title'   => (string) $post->post_title,
				'post_type'    => (string) $post->post_type,
				'post_status'  => (string) $post->post_status,
				'edit_url'     => $editLink,
				'score'        => $report->score,
				'grade'        => $report->grade->value,
				'issue_counts' => $report->issueCounts,
				'audited_at'   => $report->auditedAt,
			];
		}

		$averageScore     = $postsEvaluated > 0 ? round( $scoreSum / $postsEvaluated, 1 ) : 0.0;
		$categoryAverages = [
			'accessibility' => $postsEvaluated > 0 ? round( $catSums['accessibility'] / $postsEvaluated, 1 ) : 0.0,
			'seo'           => $postsEvaluated > 0 ? round( $catSums['seo'] / $postsEvaluated, 1 ) : 0.0,
			'performance'   => $postsEvaluated > 0 ? round( $catSums['performance'] / $postsEvaluated, 1 ) : 0.0,
			'editorial'     => $postsEvaluated > 0 ? round( $catSums['editorial'] / $postsEvaluated, 1 ) : 0.0,
		];

		$topRules = array_values( $ruleAgg );
		usort(
			$topRules,
			function ( array $a, array $b ): int {
				$cmp = $b['count'] <=> $a['count'];
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				$cmp = $this->severityWeight( $b['severity'] ) <=> $this->severityWeight( $a['severity'] );
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				return strcmp( $a['rule'], $b['rule'] );
			}
		);
		$topRules = array_slice( $topRules, 0, 6 );

		usort(
			$postRows,
			static function ( array $a, array $b ): int {
				$cmp = $a['score'] <=> $b['score'];
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				$cmp = $b['issue_counts']['critical'] <=> $a['issue_counts']['critical'];
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				$cmp = $b['issue_counts']['total'] <=> $a['issue_counts']['total'];
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				return $a['post_id'] <=> $b['post_id'];
			}
		);
		$worstPosts = array_slice( $postRows, 0, $worstCap );

		$summary = [
			'generated_at'           => gmdate( 'c' ),
			'cached'                 => false,
			'ai_connector_available' => $this->isAiConnectorAvailable(),
			'sample_limit'           => $sampleLimit,
			'posts_evaluated'        => $postsEvaluated,
			'posts_unaudited'        => $unauditedCount,
			'healthy_posts_count'    => $healthyPostsCount,
			'published_count'        => $publishedCount,
			'draft_count'            => $draftCount,
			'critical_posts_count'   => $criticalPostsCount,
			'average_score'          => $averageScore,
			'grade'                  => HealthGrade::fromScore( $averageScore )->value,
			'category_averages'      => $categoryAverages,
			'issue_totals'           => $issueTotals,
			'top_rules'              => $topRules,
			'worst_posts'            => $worstPosts,
		];

		/**
		 * Filters the TTL (in seconds) of the permission-scoped site summary transient.
		 *
		 * @param int $ttl Default TTL in seconds.
		 */
		$ttl = (int) apply_filters( 'wp_pulse_summary_cache_ttl', self::DEFAULT_SUMMARY_TTL );
		$ttl = max( 10, $ttl );

		$encoded = wp_json_encode( $summary );
		if ( false !== $encoded ) {
			set_transient( $transientKey, $encoded, $ttl );
		}

		return $summary;
	}

	/**
	 * Checks whether WordPress 7.0 Core AI Client is available and configured.
	 *
	 * @return bool
	 */
	private function isAiConnectorAvailable(): bool {
		return function_exists( 'wp_supports_ai' ) && (bool) wp_supports_ai();
	}

	/**
	 * Maps severity string to sort priority weight.
	 *
	 * @param string $severity Severity slug.
	 * @return int
	 */
	private function severityWeight( string $severity ): int {
		return match ( $severity ) {
			'critical' => 3,
			'warning'  => 2,
			default    => 1,
		};
	}
}
