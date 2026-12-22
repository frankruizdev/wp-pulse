<?php
/**
 * Immutable audit report output object.
 *
 * @package WpPulse\Domain
 */

declare(strict_types=1);

namespace WpPulse\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Represents a complete single-post audit report matching API_CONTRACT.md Section 2.2.
 */
final readonly class AuditReport {
	/**
	 * Constructor.
	 *
	 * @param int                                                                   $postId           Post ID.
	 * @param string                                                                $postTitle        Post title.
	 * @param string                                                                $postType         Post type slug.
	 * @param string                                                                $postStatus       Post status slug.
	 * @param string                                                                $schemaVersion    Ruleset & schema version.
	 * @param string                                                                $contentHash      64-char SHA-256 fingerprint.
	 * @param string                                                                $auditedAt        ISO 8601 UTC timestamp.
	 * @param bool                                                                  $cached           Whether served from cache.
	 * @param float                                                                 $engineDurationMs Wall-clock audit runtime in ms.
	 * @param int                                                                   $score            Overall score (0-100).
	 * @param HealthGrade                                                           $grade            Health grade band.
	 * @param array{accessibility: int, seo: int, performance: int, editorial: int} $categoryScores   Category sub-scores.
	 * @param array{critical: int, warning: int, info: int, total: int}             $issueCounts      Issue counts by severity.
	 * @param list<AuditIssue>                                                      $issues           Emitted audit issues.
	 */
	public function __construct(
		public int $postId,
		public string $postTitle,
		public string $postType,
		public string $postStatus,
		public string $schemaVersion,
		public string $contentHash,
		public string $auditedAt,
		public bool $cached,
		public float $engineDurationMs,
		public int $score,
		public HealthGrade $grade,
		public array $categoryScores,
		public array $issueCounts,
		public array $issues
	) {
	}

	/**
	 * Returns a copy of this report with the cached flag updated.
	 *
	 * @param bool $cached Whether report was served from cache.
	 * @return self
	 */
	public function withCached( bool $cached ): self {
		return new self(
			postId: $this->postId,
			postTitle: $this->postTitle,
			postType: $this->postType,
			postStatus: $this->postStatus,
			schemaVersion: $this->schemaVersion,
			contentHash: $this->contentHash,
			auditedAt: $this->auditedAt,
			cached: $cached,
			engineDurationMs: $this->engineDurationMs,
			score: $this->score,
			grade: $this->grade,
			categoryScores: $this->categoryScores,
			issueCounts: $this->issueCounts,
			issues: $this->issues
		);
	}

	/**
	 * Serializes the report into the strict API_CONTRACT.md Section 2.2 schema.
	 *
	 * @return array{
	 *     post_id: int,
	 *     post_title: string,
	 *     post_type: string,
	 *     post_status: string,
	 *     schema_version: string,
	 *     content_hash: string,
	 *     audited_at: string,
	 *     cached: bool,
	 *     engine_duration_ms: float,
	 *     score: int,
	 *     grade: string,
	 *     category_scores: array{accessibility: int, seo: int, performance: int, editorial: int},
	 *     issue_counts: array{critical: int, warning: int, info: int, total: int},
	 *     issues: list<array<string, mixed>>
	 * }
	 */
	public function toArray(): array {
		return [
			'post_id'            => $this->postId,
			'post_title'         => $this->postTitle,
			'post_type'          => $this->postType,
			'post_status'        => $this->postStatus,
			'schema_version'     => $this->schemaVersion,
			'content_hash'       => $this->contentHash,
			'audited_at'         => $this->auditedAt,
			'cached'             => $this->cached,
			'engine_duration_ms' => round( $this->engineDurationMs, 2 ),
			'score'              => $this->score,
			'grade'              => $this->grade->value,
			'category_scores'    => $this->categoryScores,
			'issue_counts'       => $this->issueCounts,
			'issues'             => array_map(
				static fn ( AuditIssue $issue ): array => $issue->toArray(),
				$this->issues
			),
		];
	}

	/**
	 * Rehydrates an AuditReport from a JSON-decoded associative array.
	 *
	 * @param array<string, mixed> $data   Decoded report payload.
	 * @param bool                 $cached Value to set on the cached flag.
	 * @return self|null Returns null if the cached structure is invalid or corrupt.
	 */
	public static function fromArray( array $data, bool $cached = true ): ?self {
		if (
			! isset(
				$data['post_id'],
				$data['post_title'],
				$data['post_type'],
				$data['post_status'],
				$data['schema_version'],
				$data['content_hash'],
				$data['audited_at'],
				$data['score'],
				$data['grade'],
				$data['category_scores'],
				$data['issue_counts'],
				$data['issues']
			)
			|| ! is_int( $data['post_id'] )
			|| ! is_string( $data['post_title'] )
			|| ! is_string( $data['post_type'] )
			|| ! is_string( $data['post_status'] )
			|| ! is_string( $data['schema_version'] )
			|| ! is_string( $data['content_hash'] )
			|| ! is_string( $data['audited_at'] )
			|| ! is_int( $data['score'] )
			|| ! is_string( $data['grade'] )
			|| ! is_array( $data['category_scores'] )
			|| ! is_array( $data['issue_counts'] )
			|| ! is_array( $data['issues'] )
		) {
			return null;
		}

		$grade = HealthGrade::tryFrom( $data['grade'] );
		if ( null === $grade ) {
			return null;
		}

		$catScores = $data['category_scores'];
		if (
			! isset( $catScores['accessibility'], $catScores['seo'], $catScores['performance'], $catScores['editorial'] )
			|| ! is_int( $catScores['accessibility'] )
			|| ! is_int( $catScores['seo'] )
			|| ! is_int( $catScores['performance'] )
			|| ! is_int( $catScores['editorial'] )
		) {
			return null;
		}

		$counts = $data['issue_counts'];
		if (
			! isset( $counts['critical'], $counts['warning'], $counts['info'], $counts['total'] )
			|| ! is_int( $counts['critical'] )
			|| ! is_int( $counts['warning'] )
			|| ! is_int( $counts['info'] )
			|| ! is_int( $counts['total'] )
		) {
			return null;
		}

		$issues = [];
		foreach ( $data['issues'] as $rawIssue ) {
			if ( ! is_array( $rawIssue ) ) {
				return null;
			}
			$issue = AuditIssue::fromArray( $rawIssue );
			if ( null === $issue ) {
				return null;
			}
			$issues[] = $issue;
		}

		$duration = isset( $data['engine_duration_ms'] ) && ( is_float( $data['engine_duration_ms'] ) || is_int( $data['engine_duration_ms'] ) )
			? (float) $data['engine_duration_ms']
			: 0.0;

		return new self(
			postId: $data['post_id'],
			postTitle: $data['post_title'],
			postType: $data['post_type'],
			postStatus: $data['post_status'],
			schemaVersion: $data['schema_version'],
			contentHash: $data['content_hash'],
			auditedAt: $data['audited_at'],
			cached: $cached,
			engineDurationMs: $duration,
			score: $data['score'],
			grade: $grade,
			categoryScores: [
				'accessibility' => $catScores['accessibility'],
				'seo'           => $catScores['seo'],
				'performance'   => $catScores['performance'],
				'editorial'     => $catScores['editorial'],
			],
			issueCounts: [
				'critical' => $counts['critical'],
				'warning'  => $counts['warning'],
				'info'     => $counts['info'],
				'total'    => $counts['total'],
			],
			issues: $issues
		);
	}
}
