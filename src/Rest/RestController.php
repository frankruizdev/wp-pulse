<?php
/**
 * WordPress REST API controller for /wp-json/wp-pulse/v1/*.
 *
 * @package WpPulse\Rest
 */

declare(strict_types=1);

namespace WpPulse\Rest;

use WpPulse\Cache\AuditCache;
use WpPulse\Domain\FixType;
use WpPulse\Domain\SuggestionType;
use WpPulse\Fixer\SafeFixService;
use WpPulse\Security\PostAccessPolicy;
use WpPulse\Suggestions\AiSuggestionService;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and handles all 5 WP Pulse REST routes with strict per-post authorization,
 * schema validation, and rate limiting.
 */
final class RestController extends \WP_REST_Controller {
	/**
	 * REST API namespace.
	 */
	public const REST_NAMESPACE = 'wp-pulse/v1';

	/**
	 * Constructor.
	 *
	 * @param PostAccessPolicy    $accessPolicy      Central authorization policy.
	 * @param AuditCache          $auditCache        Audit cache & summary service.
	 * @param SafeFixService      $fixService        Safe auto-fix service.
	 * @param AiSuggestionService $suggestionService AI/fallback suggestion service.
	 * @param RateLimiter         $rateLimiter       Per-user suggestion rate limiter.
	 */
	public function __construct(
		private readonly PostAccessPolicy $accessPolicy,
		private readonly AuditCache $auditCache,
		private readonly SafeFixService $fixService,
		private readonly AiSuggestionService $suggestionService,
		private readonly RateLimiter $rateLimiter
	) {
		$this->namespace = self::REST_NAMESPACE;
	}

	/**
	 * Registers all 5 routes on rest_api_init.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$postIdArg = [
			'post_id' => [
				'description'       => __( 'Positive integer ID of the post to audit.', 'wp-pulse' ),
				'type'              => 'integer',
				'required'          => true,
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
				'validate_callback' => static fn ( mixed $value ): bool => is_numeric( $value ) && (int) $value >= 1,
			],
		];

		// 1. GET /wp-json/wp-pulse/v1/audit/{post_id}
		register_rest_route(
			self::REST_NAMESPACE,
			'/audit/(?P<post_id>\d+)',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'getAudit' ],
					'permission_callback' => [ $this, 'checkPostPermission' ],
					'args'                => $postIdArg,
				],
			]
		);

		// 2. POST /wp-json/wp-pulse/v1/audit/{post_id}/run
		register_rest_route(
			self::REST_NAMESPACE,
			'/audit/(?P<post_id>\d+)/run',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'runAudit' ],
					'permission_callback' => [ $this, 'checkPostPermission' ],
					'args'                => $postIdArg,
				],
			]
		);

		// 3. POST /wp-json/wp-pulse/v1/audit/{post_id}/fix
		register_rest_route(
			self::REST_NAMESPACE,
			'/audit/(?P<post_id>\d+)/fix',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'applyFix' ],
					'permission_callback' => [ $this, 'checkPostPermission' ],
					'args'                => array_merge(
						$postIdArg,
						[
							'fix_type'      => [
								'description'       => __( 'Allowlisted safe fix slug.', 'wp-pulse' ),
								'type'              => 'string',
								'required'          => true,
								'sanitize_callback' => 'sanitize_key',
								'validate_callback' => static function ( mixed $value ): bool|\WP_Error {
									if ( ! is_string( $value ) || null === FixType::tryFrom( $value ) ) {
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
									return true;
								},
							],
							'payload'       => [
								'description'       => __( 'Fix-specific parameters.', 'wp-pulse' ),
								'type'              => 'object',
								'required'          => false,
								'default'           => [],
								'validate_callback' => static fn ( mixed $value ): bool => is_array( $value ) || null === $value,
							],
							'expected_hash' => [
								'description'       => __( 'Optional SHA-256 content hash for optimistic concurrency.', 'wp-pulse' ),
								'type'              => 'string',
								'required'          => false,
								'sanitize_callback' => 'sanitize_text_field',
							],
						]
					),
				],
			]
		);

		// 4. POST /wp-json/wp-pulse/v1/audit/{post_id}/suggest
		register_rest_route(
			self::REST_NAMESPACE,
			'/audit/(?P<post_id>\d+)/suggest',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'suggestDraft' ],
					'permission_callback' => [ $this, 'checkPostPermission' ],
					'args'                => array_merge(
						$postIdArg,
						[
							'suggestion_type' => [
								'description'       => __( 'Allowlisted suggestion type slug.', 'wp-pulse' ),
								'type'              => 'string',
								'required'          => true,
								'sanitize_callback' => 'sanitize_key',
								'validate_callback' => static function ( mixed $value ): bool|\WP_Error {
									if ( ! is_string( $value ) || null === SuggestionType::tryFrom( $value ) ) {
										return new \WP_Error(
											'wp_pulse_invalid_suggestion_type',
											sprintf(
												/* translators: %s: allowed suggestion types. */
												__( 'Unsupported suggestion_type. Allowed values: %s.', 'wp-pulse' ),
												implode( ', ', SuggestionType::values() )
											),
											[ 'status' => 400 ]
										);
									}
									return true;
								},
							],
							'target'          => [
								'description'       => __( 'Optional target locator for image alt suggestions.', 'wp-pulse' ),
								'type'              => 'object',
								'required'          => false,
								'default'           => [],
								'validate_callback' => static fn ( mixed $value ): bool => is_array( $value ) || null === $value,
							],
						]
					),
				],
			]
		);

		// 5. GET /wp-json/wp-pulse/v1/summary
		register_rest_route(
			self::REST_NAMESPACE,
			'/summary',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'getSummary' ],
					'permission_callback' => [ $this, 'checkSummaryPermission' ],
					'args'                => [
						'limit'       => [
							'description'       => __( 'Maximum number of recently modified posts to sample (clamped 1-100).', 'wp-pulse' ),
							'type'              => 'integer',
							'required'          => false,
							'default'           => 50,
							'sanitize_callback' => static fn ( mixed $v ): int => max( 1, min( AuditCache::MAX_SUMMARY_LIMIT, absint( $v ) ) ),
						],
						'per_page'    => [
							'description'       => __( 'Alias for limit (clamped 1-100).', 'wp-pulse' ),
							'type'              => 'integer',
							'required'          => false,
							'sanitize_callback' => static fn ( mixed $v ): int => max( 1, min( AuditCache::MAX_SUMMARY_LIMIT, absint( $v ) ) ),
						],
						'post_status' => [
							'description'       => __( 'Filter summary by post status.', 'wp-pulse' ),
							'type'              => 'string',
							'required'          => false,
							'default'           => 'any',
							'enum'              => [ 'any', 'publish', 'draft' ],
							'sanitize_callback' => 'sanitize_key',
						],
						'worst_limit' => [
							'description'       => __( 'Maximum number of worst-scoring posts returned (clamped 1-25).', 'wp-pulse' ),
							'type'              => 'integer',
							'required'          => false,
							'default'           => 10,
							'sanitize_callback' => static fn ( mixed $v ): int => max( 1, min( 25, absint( $v ) ) ),
						],
						'refresh'     => [
							'description'       => __( 'When true, bypasses the cached summary transient and recomputes.', 'wp-pulse' ),
							'type'              => 'boolean',
							'required'          => false,
							'default'           => false,
							'sanitize_callback' => static fn ( mixed $v ): bool => filter_var( $v, FILTER_VALIDATE_BOOLEAN ),
						],
					],
				],
			]
		);
	}

	/**
	 * Permission callback for all post-scoped routes. Enforces anti-enumeration ordering.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request Incoming REST request.
	 * @return true|\WP_Error
	 */
	public function checkPostPermission( \WP_REST_Request $request ): true|\WP_Error {
		$postId = (int) $request->get_param( 'post_id' );
		$access = $this->accessPolicy->checkPostAccess( $postId, true );

		if ( is_wp_error( $access ) ) {
			return $access;
		}

		return true;
	}

	/**
	 * Permission callback for GET /summary.
	 *
	 * @return true|\WP_Error
	 */
	public function checkSummaryPermission(): true|\WP_Error {
		return $this->accessPolicy->checkBaseAccess();
	}

	/**
	 * Handles GET /wp-json/wp-pulse/v1/audit/{post_id}.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function getAudit( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post = $this->accessPolicy->checkPostAccess( (int) $request->get_param( 'post_id' ), true );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$report = $this->auditCache->getReport( $post, force: false );

		return new \WP_REST_Response( $report->toArray(), 200 );
	}

	/**
	 * Handles POST /wp-json/wp-pulse/v1/audit/{post_id}/run.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function runAudit( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post = $this->accessPolicy->checkPostAccess( (int) $request->get_param( 'post_id' ), true );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$report = $this->auditCache->getReport( $post, force: true );

		return new \WP_REST_Response( $report->toArray(), 200 );
	}

	/**
	 * Handles POST /wp-json/wp-pulse/v1/audit/{post_id}/fix.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function applyFix( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post = $this->accessPolicy->checkPostAccess( (int) $request->get_param( 'post_id' ), true );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$fixType      = (string) $request->get_param( 'fix_type' );
		$rawPayload   = $request->get_param( 'payload' );
		$payload      = is_array( $rawPayload ) ? $rawPayload : [];
		$expectedHash = $request->get_param( 'expected_hash' );
		$hashString   = is_string( $expectedHash ) && '' !== $expectedHash ? $expectedHash : null;

		$result = $this->fixService->apply( $post, $fixType, $payload, $hashString );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * Handles POST /wp-json/wp-pulse/v1/audit/{post_id}/suggest.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function suggestDraft( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$post = $this->accessPolicy->checkPostAccess( (int) $request->get_param( 'post_id' ), true );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		// Enforce strict per-user rate limit (10/min, 50/hr) BEFORE invoking AI provider (TM-07).
		$rateLimit = $this->rateLimiter->attempt( get_current_user_id() );
		if ( ! $rateLimit->allowed ) {
			$response = new \WP_REST_Response(
				[
					'code'    => 'wp_pulse_rate_limited',
					'message' => __( 'Too many suggestion requests. Please wait before requesting another draft.', 'wp-pulse' ),
					'data'    => [
						'status'      => 429,
						'retry_after' => $rateLimit->retryAfter,
					],
				],
				429
			);
			$response->header( 'Retry-After', (string) $rateLimit->retryAfter );
			$response->header( 'X-RateLimit-Limit', (string) $rateLimit->limit );
			$response->header( 'X-RateLimit-Remaining', '0' );

			return $response;
		}

		$suggestionType = (string) $request->get_param( 'suggestion_type' );
		$rawTarget      = $request->get_param( 'target' );
		$target         = is_array( $rawTarget ) ? $rawTarget : [];

		$result = $this->suggestionService->suggestForPost( $post, $suggestionType, $target );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$response = new \WP_REST_Response( $result->toArray(), 200 );
		$response->header( 'X-RateLimit-Limit', (string) $rateLimit->limit );
		$response->header( 'X-RateLimit-Remaining', (string) $rateLimit->remaining );

		return $response;
	}

	/**
	 * Handles GET /wp-json/wp-pulse/v1/summary.
	 *
	 * @param \WP_REST_Request<array<string, mixed>> $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function getSummary( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$baseCheck = $this->accessPolicy->checkBaseAccess();
		if ( is_wp_error( $baseCheck ) ) {
			return $baseCheck;
		}

		$rawLimit = $request->get_param( 'limit' );
		$perPage  = $request->get_param( 'per_page' );

		if ( null !== $perPage && ( null === $rawLimit || ! $request->has_param( 'limit' ) ) ) {
			$limit = (int) $perPage;
		} else {
			$limit = is_numeric( $rawLimit ) ? (int) $rawLimit : 50;
		}
		$limit = max( 1, min( AuditCache::MAX_SUMMARY_LIMIT, $limit ) );

		$rawStatus  = $request->get_param( 'post_status' );
		$postStatus = is_string( $rawStatus ) && in_array( $rawStatus, [ 'any', 'publish', 'draft' ], true )
			? $rawStatus
			: 'any';

		$rawWorst     = $request->get_param( 'worst_limit' );
		$worstLimit   = is_numeric( $rawWorst ) ? max( 1, min( 25, (int) $rawWorst ) ) : 10;
		$forceRefresh = filter_var( $request->get_param( 'refresh' ), FILTER_VALIDATE_BOOLEAN );

		$summary = $this->auditCache->getSiteSummary( $limit, $postStatus, $worstLimit, $forceRefresh );

		return new \WP_REST_Response( $summary, 200 );
	}
}
