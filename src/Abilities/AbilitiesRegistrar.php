<?php
/**
 * WordPress Abilities API (WP 6.9+ / 7.0+) registration with graceful runtime guards.
 *
 * @package WpPulse\Abilities
 */

declare(strict_types=1);

namespace WpPulse\Abilities;

use WpPulse\Cache\AuditCache;
use WpPulse\Domain\FixType;
use WpPulse\Fixer\SafeFixService;
use WpPulse\Security\PostAccessPolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Registers category `wp-pulse-audits` and three structured abilities delegating to
 * the exact same domain services and PostAccessPolicy as RestController.
 */
final class AbilitiesRegistrar {
	/**
	 * Abilities category slug.
	 */
	public const CATEGORY_SLUG = 'wp-pulse-audits';

	/**
	 * Constructor.
	 *
	 * @param PostAccessPolicy $accessPolicy Central authorization policy.
	 * @param AuditCache       $auditCache   Audit cache & summary service.
	 * @param SafeFixService   $fixService   Safe auto-fix service.
	 */
	public function __construct(
		private readonly PostAccessPolicy $accessPolicy,
		private readonly AuditCache $auditCache,
		private readonly SafeFixService $fixService
	) {
	}

	/**
	 * Hooks into Abilities API initialization actions without fataling on WP < 6.9.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_abilities_api_categories_init', [ $this, 'registerCategory' ] );
		add_action( 'wp_abilities_api_init', [ $this, 'registerAbilities' ] );
	}

	/**
	 * Registers the `wp-pulse-audits` ability category when supported.
	 *
	 * @return void
	 */
	public function registerCategory(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY_SLUG,
			[
				'label'       => __( 'WP Pulse Editorial Audits', 'wp-pulse' ),
				'description' => __( 'Inspect post accessibility, SEO, performance, and editorial quality, retrieve site-wide health rollups, and apply allowlisted safe fixes.', 'wp-pulse' ),
			]
		);
	}

	/**
	 * Registers all 3 WP Pulse abilities when wp_register_ability() is available.
	 *
	 * @return void
	 */
	public function registerAbilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$this->registerAuditPostAbility();
		$this->registerSiteHealthSummaryAbility();
		$this->registerApplySafeFixAbility();
	}

	/**
	 * Registers `wp-pulse/audit-post`.
	 *
	 * @return void
	 */
	private function registerAuditPostAbility(): void {
		wp_register_ability(
			'wp-pulse/audit-post',
			[
				'label'               => __( 'Audit WordPress Post', 'wp-pulse' ),
				'description'         => __( 'Runs or retrieves a deterministic WP Pulse editorial, accessibility, SEO, and performance audit report for a single post.', 'wp-pulse' ),
				'category'            => self::CATEGORY_SLUG,
				'input_schema'        => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'post_id' ],
					'properties'           => [
						'post_id'       => [
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'The ID of the WordPress post or page to audit.', 'wp-pulse' ),
						],
						'force_refresh' => [
							'type'        => 'boolean',
							'default'     => false,
							'description' => __( 'When true, bypasses the post-meta cache and forces fresh rule evaluation.', 'wp-pulse' ),
						],
					],
				],
				'output_schema'       => $this->getAuditReportSchema(),
				'permission_callback' => fn ( mixed $input = null ): bool => $this->canAccessPostAbility( $input ),
				'execute_callback'    => fn ( mixed $input ): array|\WP_Error => $this->executeAuditPost( $input ),
				'meta'                => [
					'show_in_rest' => true,
					'annotations'  => [
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					],
				],
			]
		);
	}

	/**
	 * Registers `wp-pulse/site-health-summary`.
	 *
	 * @return void
	 */
	private function registerSiteHealthSummaryAbility(): void {
		wp_register_ability(
			'wp-pulse/site-health-summary',
			[
				'label'               => __( 'Site Editorial Health Summary', 'wp-pulse' ),
				'description'         => __( 'Returns bounded site-wide editorial health averages, top failing rules, and lowest-scoring posts.', 'wp-pulse' ),
				'category'            => self::CATEGORY_SLUG,
				'input_schema'        => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => [
						'limit'       => [
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'default'     => 50,
							'description' => __( 'Maximum number of recently modified posts to include in the summary.', 'wp-pulse' ),
						],
						'post_status' => [
							'type'        => 'string',
							'enum'        => [ 'any', 'publish', 'draft' ],
							'default'     => 'any',
							'description' => __( 'Filter evaluated posts by status.', 'wp-pulse' ),
						],
						'worst_limit' => [
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 25,
							'default'     => 10,
							'description' => __( 'Maximum number of lowest-scoring posts to return.', 'wp-pulse' ),
						],
					],
				],
				'output_schema'       => $this->getSiteSummarySchema(),
				'permission_callback' => fn (): bool => true === $this->accessPolicy->checkBaseAccess(),
				'execute_callback'    => fn ( mixed $input = [] ): array|\WP_Error => $this->executeSiteHealthSummary( $input ),
				'meta'                => [
					'show_in_rest' => true,
					'annotations'  => [
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					],
				],
			]
		);
	}

	/**
	 * Registers `wp-pulse/apply-safe-fix`.
	 *
	 * @return void
	 */
	private function registerApplySafeFixAbility(): void {
		wp_register_ability(
			'wp-pulse/apply-safe-fix',
			[
				'label'               => __( 'Apply Safe Editorial Fix', 'wp-pulse' ),
				'description'         => __( 'Applies an allowlisted, non-destructive editorial fix (add-link-noopener, set-excerpt, or set-image-alt) to a post and returns the refreshed audit report.', 'wp-pulse' ),
				'category'            => self::CATEGORY_SLUG,
				'input_schema'        => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'post_id', 'fix_type' ],
					'properties'           => [
						'post_id'  => [
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'The ID of the post to update.', 'wp-pulse' ),
						],
						'fix_type' => [
							'type'        => 'string',
							'enum'        => FixType::values(),
							'description' => __( 'Strict allowlisted fix operation.', 'wp-pulse' ),
						],
						'payload'  => [
							'type'                 => 'object',
							'additionalProperties' => false,
							'description'          => __( 'Fix-specific parameters validated according to fix_type.', 'wp-pulse' ),
							'properties'           => [
								'target_href'        => [
									'type'   => 'string',
									'format' => 'uri',
								],
								'excerpt'            => [
									'type'      => 'string',
									'minLength' => 10,
									'maxLength' => 300,
								],
								'alt'                => [
									'type'      => 'string',
									'minLength' => 1,
									'maxLength' => 125,
								],
								'block_index'        => [
									'type'    => 'integer',
									'minimum' => 0,
								],
								'attachment_id'      => [
									'type'    => 'integer',
									'minimum' => 1,
								],
								'sync_media_library' => [
									'type'    => 'boolean',
									'default' => false,
								],
							],
						],
					],
				],
				'output_schema'       => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'post_id', 'fix_type', 'changed', 'changes_applied', 'summary', 'report' ],
					'properties'           => [
						'post_id'         => [
							'type'    => 'integer',
							'minimum' => 1,
						],
						'fix_type'        => [
							'type' => 'string',
							'enum' => FixType::values(),
						],
						'changed'         => [ 'type' => 'boolean' ],
						'changes_applied' => [
							'type'    => 'integer',
							'minimum' => 0,
						],
						'summary'         => [ 'type' => 'string' ],
						'report'          => $this->getAuditReportSchema(),
					],
				],
				'permission_callback' => fn ( mixed $input = null ): bool => $this->canAccessPostAbility( $input ),
				'execute_callback'    => fn ( mixed $input ): array|\WP_Error => $this->executeApplySafeFix( $input ),
				'meta'                => [
					'show_in_rest' => true,
					'annotations'  => [
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					],
				],
			]
		);
	}

	/**
	 * Discovery-safe permission callback for post-scoped abilities.
	 *
	 * During ability discovery, $input may be null or empty -> check baseline edit_posts.
	 * During execution, $input includes post_id -> enforce full PostAccessPolicy::checkPostAccess().
	 *
	 * @param mixed $input Optional input payload.
	 * @return bool
	 */
	private function canAccessPostAbility( mixed $input ): bool {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return false;
		}

		if ( is_array( $input ) && array_key_exists( 'post_id', $input ) ) {
			if ( ! is_int( $input['post_id'] ) && ! ( is_numeric( $input['post_id'] ) && (int) $input['post_id'] > 0 ) ) {
				return false;
			}
			$access = $this->accessPolicy->checkPostAccess( (int) $input['post_id'], true );

			return ! is_wp_error( $access );
		}

		return true;
	}

	/**
	 * Executes `wp-pulse/audit-post` with defense-in-depth per-post authorization.
	 *
	 * @param mixed $input Validated input array.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function executeAuditPost( mixed $input ): array|\WP_Error {
		if ( ! is_array( $input ) || ! isset( $input['post_id'] ) || ! is_numeric( $input['post_id'] ) ) {
			return new \WP_Error(
				'wp_pulse_invalid_input',
				__( 'A valid positive integer post_id is required.', 'wp-pulse' ),
				[ 'status' => 400 ]
			);
		}

		$postId       = (int) $input['post_id'];
		$forceRefresh = ! empty( $input['force_refresh'] ) && true === $input['force_refresh'];
		$post         = $this->accessPolicy->checkPostAccess( $postId, true );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		try {
			return $this->auditCache->getReport( $post, force: $forceRefresh )->toArray();
		} catch ( \Throwable ) {
			return new \WP_Error(
				'wp_pulse_audit_failed',
				__( 'Unable to compute the editorial audit report.', 'wp-pulse' ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Executes `wp-pulse/site-health-summary` with strict permission scoping.
	 *
	 * @param mixed $input Optional input array.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function executeSiteHealthSummary( mixed $input ): array|\WP_Error {
		$baseCheck = $this->accessPolicy->checkBaseAccess();
		if ( is_wp_error( $baseCheck ) ) {
			return $baseCheck;
		}

		$args       = is_array( $input ) ? $input : [];
		$limit      = isset( $args['limit'] ) && is_numeric( $args['limit'] ) ? (int) $args['limit'] : 50;
		$postStatus = isset( $args['post_status'] ) && is_string( $args['post_status'] ) ? $args['post_status'] : 'any';
		$worstLimit = isset( $args['worst_limit'] ) && is_numeric( $args['worst_limit'] ) ? (int) $args['worst_limit'] : 10;

		try {
			return $this->auditCache->getSiteSummary( $limit, $postStatus, $worstLimit );
		} catch ( \Throwable ) {
			return new \WP_Error(
				'wp_pulse_summary_failed',
				__( 'Unable to compute the site editorial health summary.', 'wp-pulse' ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Executes `wp-pulse/apply-safe-fix` with defense-in-depth per-post authorization.
	 *
	 * @param mixed $input Validated input array.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function executeApplySafeFix( mixed $input ): array|\WP_Error {
		if (
			! is_array( $input )
			|| ! isset( $input['post_id'], $input['fix_type'] )
			|| ! is_numeric( $input['post_id'] )
			|| ! is_string( $input['fix_type'] )
		) {
			return new \WP_Error(
				'wp_pulse_invalid_input',
				__( 'Both post_id and fix_type are required.', 'wp-pulse' ),
				[ 'status' => 400 ]
			);
		}

		$post = $this->accessPolicy->checkPostAccess( (int) $input['post_id'], true );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$payload = isset( $input['payload'] ) && is_array( $input['payload'] ) ? $input['payload'] : [];

		try {
			return $this->fixService->apply( $post, $input['fix_type'], $payload );
		} catch ( \Throwable ) {
			return new \WP_Error(
				'wp_pulse_fix_failed',
				__( 'Unable to apply the requested safe fix.', 'wp-pulse' ),
				[ 'status' => 500 ]
			);
		}
	}

	/**
	 * Returns the canonical AuditReport JSON Schema matching API_CONTRACT.md Section 2.2.
	 *
	 * @return array<string, mixed>
	 */
	private function getAuditReportSchema(): array {
		return [
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => [
				'post_id',
				'post_title',
				'post_type',
				'post_status',
				'schema_version',
				'content_hash',
				'audited_at',
				'cached',
				'engine_duration_ms',
				'score',
				'grade',
				'category_scores',
				'issue_counts',
				'issues',
			],
			'properties'           => [
				'post_id'            => [
					'type'    => 'integer',
					'minimum' => 1,
				],
				'post_title'         => [ 'type' => 'string' ],
				'post_type'          => [ 'type' => 'string' ],
				'post_status'        => [ 'type' => 'string' ],
				'schema_version'     => [ 'type' => 'string' ],
				'content_hash'       => [
					'type'      => 'string',
					'minLength' => 64,
					'maxLength' => 64,
				],
				'audited_at'         => [
					'type'   => 'string',
					'format' => 'date-time',
				],
				'cached'             => [ 'type' => 'boolean' ],
				'engine_duration_ms' => [
					'type'    => 'number',
					'minimum' => 0,
				],
				'score'              => [
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 100,
				],
				'grade'              => [
					'type' => 'string',
					'enum' => [ 'good', 'needs-improvement', 'poor' ],
				],
				'category_scores'    => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'accessibility', 'seo', 'performance', 'editorial' ],
					'properties'           => [
						'accessibility' => [
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 100,
						],
						'seo'           => [
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 100,
						],
						'performance'   => [
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 100,
						],
						'editorial'     => [
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 100,
						],
					],
				],
				'issue_counts'       => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'critical', 'warning', 'info', 'total' ],
					'properties'           => [
						'critical' => [
							'type'    => 'integer',
							'minimum' => 0,
						],
						'warning'  => [
							'type'    => 'integer',
							'minimum' => 0,
						],
						'info'     => [
							'type'    => 'integer',
							'minimum' => 0,
						],
						'total'    => [
							'type'    => 'integer',
							'minimum' => 0,
						],
					],
				],
				'issues'             => [
					'type'  => 'array',
					'items' => [
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => [
							'id',
							'rule',
							'category',
							'severity',
							'message',
							'recommendation',
							'fixable',
							'fix_type',
							'suggestible',
							'suggestion_type',
							'target',
						],
						'properties'           => [
							'id'              => [ 'type' => 'string' ],
							'rule'            => [ 'type' => 'string' ],
							'category'        => [
								'type' => 'string',
								'enum' => [ 'accessibility', 'seo', 'performance', 'editorial' ],
							],
							'severity'        => [
								'type' => 'string',
								'enum' => [ 'critical', 'warning', 'info' ],
							],
							'message'         => [ 'type' => 'string' ],
							'recommendation'  => [ 'type' => 'string' ],
							'fixable'         => [ 'type' => 'boolean' ],
							'fix_type'        => [
								'type' => [ 'string', 'null' ],
								'enum' => [ 'add-link-noopener', 'set-excerpt', 'set-image-alt', null ],
							],
							'suggestible'     => [ 'type' => 'boolean' ],
							'suggestion_type' => [
								'type' => [ 'string', 'null' ],
								'enum' => [ 'set-excerpt', 'set-image-alt', null ],
							],
							'target'          => [
								'type'                 => 'object',
								'additionalProperties' => false,
								'properties'           => [
									'block_index'   => [ 'type' => [ 'integer', 'null' ] ],
									'block_name'    => [ 'type' => [ 'string', 'null' ] ],
									'selector'      => [ 'type' => [ 'string', 'null' ] ],
									'attachment_id' => [ 'type' => [ 'integer', 'null' ] ],
									'snippet'       => [ 'type' => [ 'string', 'null' ] ],
								],
							],
						],
					],
				],
			],
		];
	}

	/**
	 * Returns the canonical SiteSummary JSON Schema matching API_CONTRACT.md Section 4.3.
	 *
	 * @return array<string, mixed>
	 */
	private function getSiteSummarySchema(): array {
		return [
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => [
				'generated_at',
				'cached',
				'ai_connector_available',
				'sample_limit',
				'posts_evaluated',
				'posts_unaudited',
				'healthy_posts_count',
				'published_count',
				'draft_count',
				'critical_posts_count',
				'average_score',
				'grade',
				'category_averages',
				'issue_totals',
				'top_rules',
				'worst_posts',
			],
			'properties'           => [
				'generated_at'           => [
					'type'   => 'string',
					'format' => 'date-time',
				],
				'cached'                 => [ 'type' => 'boolean' ],
				'ai_connector_available' => [ 'type' => 'boolean' ],
				'sample_limit'           => [
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 100,
				],
				'posts_evaluated'        => [
					'type'    => 'integer',
					'minimum' => 0,
				],
				'posts_unaudited'        => [
					'type'    => 'integer',
					'minimum' => 0,
				],
				'healthy_posts_count'    => [
					'type'    => 'integer',
					'minimum' => 0,
				],
				'published_count'        => [
					'type'    => 'integer',
					'minimum' => 0,
				],
				'draft_count'            => [
					'type'    => 'integer',
					'minimum' => 0,
				],
				'critical_posts_count'   => [
					'type'    => 'integer',
					'minimum' => 0,
				],
				'average_score'          => [
					'type'    => 'number',
					'minimum' => 0,
					'maximum' => 100,
				],
				'grade'                  => [
					'type' => 'string',
					'enum' => [ 'good', 'needs-improvement', 'poor' ],
				],
				'category_averages'      => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'accessibility', 'seo', 'performance', 'editorial' ],
					'properties'           => [
						'accessibility' => [
							'type'    => 'number',
							'minimum' => 0,
							'maximum' => 100,
						],
						'seo'           => [
							'type'    => 'number',
							'minimum' => 0,
							'maximum' => 100,
						],
						'performance'   => [
							'type'    => 'number',
							'minimum' => 0,
							'maximum' => 100,
						],
						'editorial'     => [
							'type'    => 'number',
							'minimum' => 0,
							'maximum' => 100,
						],
					],
				],
				'issue_totals'           => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => [ 'critical', 'warning', 'info', 'total' ],
					'properties'           => [
						'critical' => [
							'type'    => 'integer',
							'minimum' => 0,
						],
						'warning'  => [
							'type'    => 'integer',
							'minimum' => 0,
						],
						'info'     => [
							'type'    => 'integer',
							'minimum' => 0,
						],
						'total'    => [
							'type'    => 'integer',
							'minimum' => 0,
						],
					],
				],
				'top_rules'              => [
					'type'  => 'array',
					'items' => [
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => [ 'rule', 'count', 'critical_count', 'severity' ],
						'properties'           => [
							'rule'           => [ 'type' => 'string' ],
							'count'          => [
								'type'    => 'integer',
								'minimum' => 0,
							],
							'critical_count' => [
								'type'    => 'integer',
								'minimum' => 0,
							],
							'severity'       => [
								'type' => 'string',
								'enum' => [ 'critical', 'warning', 'info' ],
							],
						],
					],
				],
				'worst_posts'            => [
					'type'  => 'array',
					'items' => [
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => [ 'post_id', 'post_title', 'post_type', 'post_status', 'edit_url', 'score', 'grade', 'issue_counts', 'audited_at' ],
						'properties'           => [
							'post_id'      => [
								'type'    => 'integer',
								'minimum' => 1,
							],
							'post_title'   => [ 'type' => 'string' ],
							'post_type'    => [ 'type' => 'string' ],
							'post_status'  => [ 'type' => 'string' ],
							'edit_url'     => [
								'type'   => 'string',
								'format' => 'uri',
							],
							'score'        => [
								'type'    => 'integer',
								'minimum' => 0,
								'maximum' => 100,
							],
							'grade'        => [
								'type' => 'string',
								'enum' => [ 'good', 'needs-improvement', 'poor' ],
							],
							'issue_counts' => [
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => [ 'critical', 'warning', 'info', 'total' ],
								'properties'           => [
									'critical' => [
										'type'    => 'integer',
										'minimum' => 0,
									],
									'warning'  => [
										'type'    => 'integer',
										'minimum' => 0,
									],
									'info'     => [
										'type'    => 'integer',
										'minimum' => 0,
									],
									'total'    => [
										'type'    => 'integer',
										'minimum' => 0,
									],
								],
							],
							'audited_at'   => [
								'type'   => 'string',
								'format' => 'date-time',
							],
						],
					],
				],
			],
		];
	}
}
