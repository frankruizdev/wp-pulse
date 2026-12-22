<?php
/**
 * Shared in-memory WordPress test harness state for lightweight PHPUnit execution.
 *
 * @package WpPulse\Tests\Stubs
 */

declare(strict_types=1);

namespace WpPulse\Tests\Stubs;

/**
 * Holds isolated state (posts, users, capabilities, meta, transients, options, hooks, abilities)
 * reset between test methods.
 */
final class TestState {
	/** @var array<int, \WP_Post> */
	public static array $posts = [];

	/** @var array<int, array<string, mixed>> */
	public static array $postMeta = [];

	/** @var array<string, array<string, mixed>> */
	public static array $registeredPostMeta = [];

	/** @var array<int, array{0: string, 1: int, 2: int, 3: bool}> */
	public static array $attachmentImages = [];

	/** @var array<string, mixed> */
	public static array $options = [];

	/** @var array<string, array{value: mixed, expires: int}> */
	public static array $transients = [];

	/** @var array<string, array<string, mixed>> */
	public static array $objectCache = [];

	/** @var bool */
	public static bool $useExtObjectCache = false;

	/** @var int */
	public static int $currentUserId = 0;

	/** @var array<int, string> User ID => role ('administrator'|'editor'|'author'|'contributor'|'subscriber') */
	public static array $userRoles = [];

	/** @var array<string, list<array{priority: int, callback: callable}>> */
	public static array $actions = [];

	/** @var array<string, list<array{priority: int, callback: callable}>> */
	public static array $filters = [];

	/** @var array<string, array<string, mixed>> */
	public static array $restRoutes = [];

	/** @var array<string, array<string, mixed>> */
	public static array $abilityCategories = [];

	/** @var array<string, array<string, mixed>> */
	public static array $abilities = [];

	/** @var string */
	public static string $homeUrl = 'https://pulse-demo.test';

	/** @var int */
	public static int $savePostCount = 0;

	/** @var int */
	public static int $updatePostCount = 0;

	/** @var array<string, array{src: string, deps: list<string>, ver: string|bool|null}> */
	public static array $enqueuedScripts = [];

	/** @var array<string, array{src: string, deps: list<string>, ver: string|bool|null}> */
	public static array $enqueuedStyles = [];

	/** @var array<string, list<string>> */
	public static array $inlineScripts = [];

	/** @var int */
	public static int $currentPostId = 0;

	/** @var bool */
	public static bool $ksesRemoved = false;

	/**
	 * Resets all in-memory WordPress test state cleanly.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$posts              = [];
		self::$postMeta           = [];
		self::$registeredPostMeta = [];
		self::$attachmentImages   = [];
		self::$options            = [];
		self::$transients         = [];
		self::$objectCache        = [];
		self::$useExtObjectCache  = false;
		self::$currentUserId      = 0;
		self::$userRoles          = [];
		self::$actions            = [];
		self::$filters            = [];
		self::$restRoutes         = [];
		self::$abilityCategories  = [];
		self::$abilities          = [];
		self::$homeUrl            = 'https://pulse-demo.test';
		self::$savePostCount      = 0;
		self::$updatePostCount    = 0;
		self::$enqueuedScripts    = [];
		self::$enqueuedStyles     = [];
		self::$inlineScripts      = [];
		self::$currentPostId      = 0;
		self::$ksesRemoved        = false;
	}

	/**
	 * Registers a user with a standard WordPress role and optionally switches to them.
	 *
	 * @param int    $userId User ID.
	 * @param string $role   WordPress role slug.
	 * @param bool   $login  Whether to set as current logged-in user.
	 * @return void
	 */
	public static function setUser( int $userId, string $role, bool $login = true ): void {
		self::$userRoles[ $userId ] = $role;
		if ( $login ) {
			self::$currentUserId = $userId;
		}
	}

	/**
	 * Logs out the current user.
	 *
	 * @return void
	 */
	public static function logout(): void {
		self::$currentUserId = 0;
	}

	/**
	 * Seeds a WP_Post into the in-memory store.
	 *
	 * @param array<string, mixed> $overrides Post fields.
	 * @return \WP_Post
	 */
	public static function seedPost( array $overrides ): \WP_Post {
		$id = isset( $overrides['ID'] ) ? (int) $overrides['ID'] : ( count( self::$posts ) + 1 );

		$post = new \WP_Post(
			array_merge(
				[
					'ID'            => $id,
					'post_author'   => '1',
					'post_title'    => 'Sample Post Title for Editorial Review',
					'post_excerpt'  => '',
					'post_content'  => '',
					'post_status'   => 'publish',
					'post_type'     => 'post',
					'post_password' => '',
					'post_modified' => gmdate( 'Y-m-d H:i:s' ),
				],
				$overrides
			)
		);

		self::$posts[ $id ] = $post;

		return $post;
	}
}
