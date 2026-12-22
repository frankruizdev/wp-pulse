<?php
/**
 * Manual composition root & public plugin facade for WP Pulse.
 *
 * @package WpPulse
 */

declare(strict_types=1);

namespace WpPulse;

use WpPulse\Abilities\AbilitiesRegistrar;
use WpPulse\Admin\AdminDashboard;
use WpPulse\Admin\AssetLoader;
use WpPulse\Blocks\HealthBadgeBlock;
use WpPulse\Cache\AuditCache;
use WpPulse\Cache\LifecycleHooks;
use WpPulse\Cache\PostMetaAuditStore;
use WpPulse\Engine\AuditEngine;
use WpPulse\Engine\Rules\BlockPayloadBudgetRule;
use WpPulse\Engine\Rules\HeadingHierarchyRule;
use WpPulse\Engine\Rules\LinkHygieneRule;
use WpPulse\Engine\Rules\MetaCompletenessRule;
use WpPulse\Engine\Rules\MissingImageAltRule;
use WpPulse\Engine\Rules\ReadabilityStructureRule;
use WpPulse\Engine\ScoreCalculator;
use WpPulse\Fixer\FixerRegistry;
use WpPulse\Fixer\Fixers\AddLinkNoopenerFixer;
use WpPulse\Fixer\Fixers\SetExcerptFixer;
use WpPulse\Fixer\Fixers\SetImageAltFixer;
use WpPulse\Fixer\SafeFixService;
use WpPulse\Rest\RateLimiter;
use WpPulse\Rest\RestController;
use WpPulse\Security\PostAccessPolicy;
use WpPulse\Suggestions\AiSuggestionService;
use WpPulse\Suggestions\DeterministicSuggestionProvider;
use WpPulse\Suggestions\WpAiClientProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Single lightweight composition root wiring all domain services and WordPress adapters.
 */
final class Plugin {
	/**
	 * Plugin semantic version.
	 */
	public const VERSION = '1.0.0';

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Whether WordPress hooks have already been registered.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Centralized post and summary access control policy.
	 *
	 * @var PostAccessPolicy
	 */
	private readonly PostAccessPolicy $accessPolicy;

	/**
	 * Deterministic audit engine orchestrator.
	 *
	 * @var AuditEngine
	 */
	private readonly AuditEngine $auditEngine;

	/**
	 * Protected post-meta audit persistence store.
	 *
	 * @var PostMetaAuditStore
	 */
	private readonly PostMetaAuditStore $auditStore;

	/**
	 * Hash-validated audit cache and scoped summary service.
	 *
	 * @var AuditCache
	 */
	private readonly AuditCache $auditCache;

	/**
	 * Non-recursive post lifecycle invalidation hooks.
	 *
	 * @var LifecycleHooks
	 */
	private readonly LifecycleHooks $lifecycleHooks;

	/**
	 * Allowlisted deterministic auto-fix service.
	 *
	 * @var SafeFixService
	 */
	private readonly SafeFixService $fixService;

	/**
	 * Read-only AI / deterministic draft suggestion service.
	 *
	 * @var AiSuggestionService
	 */
	private readonly AiSuggestionService $suggestionService;

	/**
	 * Per-user fixed-window rate limiter for suggestions.
	 *
	 * @var RateLimiter
	 */
	private readonly RateLimiter $rateLimiter;

	/**
	 * REST API controller for /wp-json/wp-pulse/v1/*.
	 *
	 * @var RestController
	 */
	private readonly RestController $restController;

	/**
	 * WordPress Abilities API registrar.
	 *
	 * @var AbilitiesRegistrar
	 */
	private readonly AbilitiesRegistrar $abilitiesRegistrar;

	/**
	 * Scoped Gutenberg and WP Admin asset loader.
	 *
	 * @var AssetLoader
	 */
	private readonly AssetLoader $assetLoader;

	/**
	 * WP Admin editorial health dashboard controller.
	 *
	 * @var AdminDashboard
	 */
	private readonly AdminDashboard $adminDashboard;

	/**
	 * Interactivity API health badge block registrar.
	 *
	 * @var HealthBadgeBlock
	 */
	private readonly HealthBadgeBlock $healthBadgeBlock;

	/**
	 * Private constructor — wires all collaborators explicitly without reflection DI overhead.
	 */
	private function __construct() {
		$pluginDir = defined( 'WP_PULSE_PLUGIN_DIR' ) ? (string) WP_PULSE_PLUGIN_DIR : dirname( __DIR__ );
		$pluginUrl = defined( 'WP_PULSE_PLUGIN_URL' ) ? (string) WP_PULSE_PLUGIN_URL : '';

		$this->accessPolicy = new PostAccessPolicy();

		$this->auditEngine = new AuditEngine(
			[
				new MissingImageAltRule(),
				new HeadingHierarchyRule(),
				new MetaCompletenessRule(),
				new LinkHygieneRule(),
				new BlockPayloadBudgetRule(),
				new ReadabilityStructureRule(),
			],
			new ScoreCalculator()
		);

		$this->auditStore     = new PostMetaAuditStore( $this->accessPolicy );
		$this->auditCache     = new AuditCache( $this->auditEngine, $this->auditStore, $this->accessPolicy );
		$this->lifecycleHooks = new LifecycleHooks( $this->auditCache, $this->accessPolicy );

		$fixerRegistry = new FixerRegistry(
			[
				new AddLinkNoopenerFixer(),
				new SetExcerptFixer(),
				new SetImageAltFixer(),
			]
		);

		$this->fixService = new SafeFixService(
			$fixerRegistry,
			$this->auditCache,
			$this->lifecycleHooks
		);

		$this->suggestionService = new AiSuggestionService(
			new WpAiClientProvider(),
			new DeterministicSuggestionProvider()
		);

		$this->rateLimiter = new RateLimiter();

		$this->restController = new RestController(
			$this->accessPolicy,
			$this->auditCache,
			$this->fixService,
			$this->suggestionService,
			$this->rateLimiter
		);

		$this->abilitiesRegistrar = new AbilitiesRegistrar(
			$this->accessPolicy,
			$this->auditCache,
			$this->fixService
		);

		$this->assetLoader      = new AssetLoader( $this->accessPolicy, $pluginDir, $pluginUrl );
		$this->adminDashboard   = new AdminDashboard( $this->auditCache, $this->assetLoader );
		$this->healthBadgeBlock = new HealthBadgeBlock( $pluginDir );
	}

	/**
	 * Returns the singleton Plugin instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Resets the singleton instance (for isolated PHPUnit integration tests).
	 *
	 * @return void
	 */
	public static function resetInstance(): void {
		self::$instance = null;
	}

	/**
	 * Wires all WordPress hooks once per request lifecycle.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', [ $this->auditStore, 'registerMeta' ] );
		add_action( 'rest_api_init', [ $this->restController, 'register_routes' ] );

		$this->lifecycleHooks->register();
		$this->abilitiesRegistrar->register();
		$this->assetLoader->register();
		$this->adminDashboard->register();
		$this->healthBadgeBlock->register();
	}

	/**
	 * Public facade consumed by blocks/health-badge/render.php to retrieve a serialized
	 * AuditReport array matching docs/API_CONTRACT.md Section 2.2.
	 *
	 * Callers (render.php) MUST apply their default-deny visibility gate before invoking this method.
	 *
	 * @param int $post_id Target post ID.
	 * @return array<string, mixed>|null Serialized AuditReport array or null if post is missing/unsupported.
	 */
	public function audit_post_for_block( int $post_id ): ?array {
		if ( $post_id < 1 ) {
			return null;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return null;
		}

		if ( ! $this->accessPolicy->isSupportedPostType( (string) $post->post_type ) ) {
			return null;
		}

		if ( 'trash' === $post->post_status ) {
			return null;
		}

		return $this->auditCache->getReport( $post, force: false )->toArray();
	}

	/**
	 * Returns the wired AuditEngine instance.
	 *
	 * @return AuditEngine
	 */
	public function getAuditEngine(): AuditEngine {
		return $this->auditEngine;
	}

	/**
	 * Returns the wired AuditCache instance.
	 *
	 * @return AuditCache
	 */
	public function getAuditCache(): AuditCache {
		return $this->auditCache;
	}

	/**
	 * Returns the wired SafeFixService instance.
	 *
	 * @return SafeFixService
	 */
	public function getFixService(): SafeFixService {
		return $this->fixService;
	}

	/**
	 * Returns the wired AiSuggestionService instance.
	 *
	 * @return AiSuggestionService
	 */
	public function getSuggestionService(): AiSuggestionService {
		return $this->suggestionService;
	}

	/**
	 * Returns the wired RestController instance.
	 *
	 * @return RestController
	 */
	public function getRestController(): RestController {
		return $this->restController;
	}

	/**
	 * Returns the wired AbilitiesRegistrar instance.
	 *
	 * @return AbilitiesRegistrar
	 */
	public function getAbilitiesRegistrar(): AbilitiesRegistrar {
		return $this->abilitiesRegistrar;
	}
}
