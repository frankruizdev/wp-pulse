<?php
/**
 * Integration & Security Verification Matrix tests for RestController, SafeFixService,
 * AuditCache scoped transients, PostMetaAuditStore, and Plugin facade (SEC-T01..T17).
 *
 * @package WpPulse\Tests\Integration
 */

declare(strict_types=1);

namespace WpPulse\Tests\Integration;

use PHPUnit\Framework\TestCase;
use WpPulse\Cache\AuditCache;
use WpPulse\Cache\PostMetaAuditStore;
use WpPulse\Plugin;
use WpPulse\Tests\Stubs\TestState;

final class RestControllerSecurityTest extends TestCase {
	private Plugin $plugin;

	protected function setUp(): void {
		TestState::reset();
		Plugin::resetInstance();
		$this->plugin = Plugin::instance();
		$this->plugin->boot();
		do_action( 'init' );
		do_action( 'rest_api_init' );
	}

	public function testSecT01UnauthenticatedUsersBlockedWith401AndNoExistenceOracle(): void {
		TestState::seedPost( [ 'ID' => 10, 'post_author' => '1', 'post_status' => 'private' ] );
		TestState::logout();

		$controller = $this->plugin->getRestController();

		$reqPrivate = new \WP_REST_Request( 'GET', '/wp-pulse/v1/audit/10' );
		$reqPrivate->set_param( 'post_id', 10 );

		$reqMissing = new \WP_REST_Request( 'GET', '/wp-pulse/v1/audit/99999' );
		$reqMissing->set_param( 'post_id', 99999 );

		$resPrivate = $controller->checkPostPermission( $reqPrivate );
		$resMissing = $controller->checkPostPermission( $reqMissing );
		$resSummary = $controller->checkSummaryPermission();

		$this->assertInstanceOf( \WP_Error::class, $resPrivate );
		$this->assertInstanceOf( \WP_Error::class, $resMissing );
		$this->assertInstanceOf( \WP_Error::class, $resSummary );

		// Identical 401 code/status for private vs nonexistent IDs (no existence oracle).
		$this->assertSame( 'rest_not_logged_in', $resPrivate->get_error_code() );
		$this->assertSame( 'rest_not_logged_in', $resMissing->get_error_code() );
		$this->assertSame( 401, $resPrivate->get_error_data()['status'] );
		$this->assertSame( 401, $resMissing->get_error_data()['status'] );
		$this->assertSame( 401, $resSummary->get_error_data()['status'] );
	}

	public function testSecT02SubscriberRejectedWith403AcrossAllRoutes(): void {
		TestState::seedPost( [ 'ID' => 10, 'post_author' => '1', 'post_status' => 'publish' ] );
		TestState::setUser( 20, 'subscriber' );

		$controller = $this->plugin->getRestController();
		$req        = new \WP_REST_Request( 'GET', '/wp-pulse/v1/audit/10' );
		$req->set_param( 'post_id', 10 );

		$postPerm    = $controller->checkPostPermission( $req );
		$summaryPerm = $controller->checkSummaryPermission();

		$this->assertInstanceOf( \WP_Error::class, $postPerm );
		$this->assertInstanceOf( \WP_Error::class, $summaryPerm );
		$this->assertSame( 403, $postPerm->get_error_data()['status'] );
		$this->assertSame( 403, $summaryPerm->get_error_data()['status'] );
	}

	public function testSecT03ContributorBlockedOnOthersPostsAndAllowedOnOwnDraft(): void {
		TestState::setUser( 1, 'editor', false );
		TestState::setUser( 2, 'contributor', true );

		TestState::seedPost( [ 'ID' => 11, 'post_author' => '1', 'post_status' => 'draft' ] );
		TestState::seedPost( [ 'ID' => 12, 'post_author' => '1', 'post_status' => 'private' ] );
		TestState::seedPost( [ 'ID' => 13, 'post_author' => '2', 'post_status' => 'draft', 'post_title' => 'Contributor Own Draft Title' ] );

		$controller = $this->plugin->getRestController();

		foreach ( [ 11, 12 ] as $otherId ) {
			$req = new \WP_REST_Request( 'GET', "/wp-pulse/v1/audit/{$otherId}" );
			$req->set_param( 'post_id', $otherId );
			$perm = $controller->checkPostPermission( $req );
			$this->assertInstanceOf( \WP_Error::class, $perm );
			$this->assertSame( 403, $perm->get_error_data()['status'] );
		}

		$ownReq = new \WP_REST_Request( 'GET', '/wp-pulse/v1/audit/13' );
		$ownReq->set_param( 'post_id', 13 );
		$this->assertTrue( $controller->checkPostPermission( $ownReq ) );

		$resp = $controller->getAudit( $ownReq );
		$this->assertInstanceOf( \WP_REST_Response::class, $resp );
		$this->assertSame( 200, $resp->get_status() );
		$this->assertSame( 13, $resp->get_data()['post_id'] );
	}

	public function testSecT04ScopedSummaryTransientPreventsAdminToContributorLeakageAndInvalidatesByEpoch(): void {
		TestState::setUser( 1, 'administrator', true );
		TestState::setUser( 2, 'contributor', false );

		TestState::seedPost( [ 'ID' => 1, 'post_author' => '1', 'post_status' => 'private', 'post_title' => 'Secret Board Memo' ] );
		TestState::seedPost( [ 'ID' => 2, 'post_author' => '1', 'post_status' => 'draft', 'post_title' => 'Admin Unpublished Launch' ] );
		TestState::seedPost( [ 'ID' => 3, 'post_author' => '2', 'post_status' => 'draft', 'post_title' => 'Contributor Draft Article' ] );

		$controller = $this->plugin->getRestController();
		$req        = new \WP_REST_Request( 'GET', '/wp-pulse/v1/summary' );

		// Admin runs /summary first — primes 'all' scoped transient.
		$adminResp = $controller->getSummary( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $adminResp );
		$this->assertSame( 3, $adminResp->get_data()['posts_evaluated'] );

		// Contributor runs /summary next — MUST NOT receive Admin's cached transient (SEC-T04).
		TestState::setUser( 2, 'contributor', true );
		$contribResp = $controller->getSummary( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $contribResp );
		$contribData = $contribResp->get_data();

		$this->assertSame( 1, $contribData['posts_evaluated'] );
		$this->assertCount( 1, $contribData['worst_posts'] );
		$this->assertSame( 3, $contribData['worst_posts'][0]['post_id'] );

		// Second Contributor call hits Contributor's scoped transient cache.
		$contribCached = $controller->getSummary( $req );
		$this->assertTrue( $contribCached->get_data()['cached'] );

		// Saving a post increments epoch O(1) and invalidates cached summaries atomically.
		$epochBefore = $this->plugin->getAuditCache()->getSummaryEpoch();
		do_action( 'save_post', 3, get_post( 3 ), true );
		$this->assertSame( $epochBefore + 1, $this->plugin->getAuditCache()->getSummaryEpoch() );

		$contribFresh = $controller->getSummary( $req );
		$this->assertFalse( $contribFresh->get_data()['cached'] );
	}

	public function testSecT08AuthorCannotMutateAnotherUsersAttachmentMetaViaSetImageAlt(): void {
		TestState::setUser( 1, 'author', false );
		TestState::setUser( 2, 'author', true );

		// Attachment 50 belongs to Author 1; Post 20 belongs to Author 2.
		TestState::seedPost( [ 'ID' => 50, 'post_author' => '1', 'post_type' => 'attachment', 'post_status' => 'inherit' ] );
		update_post_meta( 50, '_wp_attachment_image_alt', 'Original Author 1 Alt' );

		TestState::seedPost(
			[
				'ID'           => 20,
				'post_author'  => '2',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:image {"id":50} --><figure><img src="https://example.com/a.jpg" alt="" class="wp-image-50" /></figure><!-- /wp:image -->',
			]
		);

		$controller = $this->plugin->getRestController();
		$req        = new \WP_REST_Request( 'POST', '/wp-pulse/v1/audit/20/fix' );
		$req->set_param( 'post_id', 20 );
		$req->set_param( 'fix_type', 'set-image-alt' );
		$req->set_param(
			'payload',
			[
				'alt'                => 'Attempted overwrite',
				'block_index'        => 0,
				'attachment_id'      => 50,
				'sync_media_library' => true,
			]
		);

		$result = $controller->applyFix( $req );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 403, $result->get_error_data()['status'] );
		$this->assertSame( 'Original Author 1 Alt', get_post_meta( 50, '_wp_attachment_image_alt', true ) );
	}

	public function testSecT11SuggestRateLimitReturns429WithRetryAfterHeaderOn11thRequest(): void {
		TestState::setUser( 1, 'administrator', true );
		TestState::seedPost(
			[
				'ID'           => 30,
				'post_author'  => '1',
				'post_title'   => 'Rate Limit Test Post Title',
				'post_content' => '<p>Detailed content about WordPress accessibility and editorial governance.</p>',
			]
		);

		$controller = $this->plugin->getRestController();
		$req        = new \WP_REST_Request( 'POST', '/wp-pulse/v1/audit/30/suggest' );
		$req->set_param( 'post_id', 30 );
		$req->set_param( 'suggestion_type', 'set-excerpt' );

		for ( $i = 1; $i <= 10; ++$i ) {
			$res = $controller->suggestDraft( $req );
			$this->assertInstanceOf( \WP_REST_Response::class, $res );
			$this->assertSame( 200, $res->get_status() );
		}

		$eleventh = $controller->suggestDraft( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $eleventh );
		$this->assertSame( 429, $eleventh->get_status() );
		$this->assertSame( 'wp_pulse_rate_limited', $eleventh->get_data()['code'] );
		$this->assertArrayHasKey( 'Retry-After', $eleventh->get_headers() );
		$this->assertGreaterThan( 0, (int) $eleventh->get_headers()['Retry-After'] );
	}

	public function testSecT15T16T17SummaryClampingNonRecursiveSavePostJsonOnlyMetaAndBlockFacade(): void {
		TestState::setUser( 1, 'administrator', true );
		TestState::seedPost(
			[
				'ID'           => 40,
				'post_author'  => '1',
				'post_title'   => 'Shipping Accessible Block Themes Today',
				'post_content' => '<!-- wp:paragraph --><p><a href="https://wordpress.org/" target="_blank">WordPress Handbook</a></p><!-- /wp:paragraph -->',
			]
		);

		$controller = $this->plugin->getRestController();

		// SEC-T15: per_page=9999 clamped to 100.
		$sumReq = new \WP_REST_Request( 'GET', '/wp-pulse/v1/summary' );
		$sumReq->set_param( 'per_page', 9999 );
		$sumResp = $controller->getSummary( $sumReq );
		$this->assertSame( AuditCache::MAX_SUMMARY_LIMIT, $sumResp->get_data()['sample_limit'] );

		// SEC-T16: POST /fix invokes save_post exactly once without recursion.
		$fixReq = new \WP_REST_Request( 'POST', '/wp-pulse/v1/audit/40/fix' );
		$fixReq->set_param( 'post_id', 40 );
		$fixReq->set_param( 'fix_type', 'add-link-noopener' );

		TestState::$savePostCount = 0;
		$fixResp                  = $controller->applyFix( $fixReq );
		$this->assertInstanceOf( \WP_REST_Response::class, $fixResp );
		$this->assertSame( 200, $fixResp->get_status() );
		$this->assertTrue( $fixResp->get_data()['changed'] );
		$this->assertSame( 1, TestState::$savePostCount );

		// SEC-T17: _wp_pulse_audit_cache stores JSON string (zero PHP object serialization) and show_in_rest => false.
		$rawMeta = get_post_meta( 40, PostMetaAuditStore::META_KEY, true );
		$this->assertIsString( $rawMeta );
		$this->assertStringNotContainsString( 'O:', $rawMeta );
		$this->assertIsArray( json_decode( $rawMeta, true ) );
		$this->assertArrayHasKey( 'post:' . PostMetaAuditStore::META_KEY, TestState::$registeredPostMeta );
		$this->assertFalse( TestState::$registeredPostMeta[ 'post:' . PostMetaAuditStore::META_KEY ]['show_in_rest'] );

		// Public facade audit_post_for_block() returns serialized AuditReport array.
		$blockReport = $this->plugin->audit_post_for_block( 40 );
		$this->assertIsArray( $blockReport );
		$this->assertSame( 40, $blockReport['post_id'] );
		$this->assertNull( $this->plugin->audit_post_for_block( 99999 ) );
	}

	public function testSec01ContributorCannotReadAdminsPrivateAttachmentTitleViaSuggest(): void {
		TestState::setUser( 1, 'administrator', false );
		TestState::setUser( 2, 'contributor', true );

		// Admin owns private attachment #99 with sensitive title.
		TestState::seedPost(
			[
				'ID'          => 99,
				'post_author' => '1',
				'post_type'   => 'attachment',
				'post_status' => 'private',
				'post_title'  => 'CONFIDENTIAL_Q4_LAYOFF_PLAN',
			]
		);

		// Contributor owns draft #100 with NO reference to attachment #99.
		TestState::seedPost(
			[
				'ID'           => 100,
				'post_author'  => '2',
				'post_status'  => 'draft',
				'post_title'   => 'Contributor Own Draft Title',
				'post_content' => '<!-- wp:paragraph --><p>Plain text draft without images.</p><!-- /wp:paragraph -->',
			]
		);

		$controller = $this->plugin->getRestController();
		$req        = new \WP_REST_Request( 'POST', '/wp-pulse/v1/audit/100/suggest' );
		$req->set_param( 'post_id', 100 );
		$req->set_param( 'suggestion_type', 'set-image-alt' );
		$req->set_param( 'target', [ 'attachment_id' => 99 ] );

		// Unreferenced attachment MUST fail with 422 wp_pulse_fix_target_not_found.
		$res = $controller->suggestDraft( $req );
		$this->assertInstanceOf( \WP_Error::class, $res );
		$this->assertSame( 'wp_pulse_fix_target_not_found', $res->get_error_code() );
		$this->assertSame( 422, $res->get_error_data()['status'] );

		// Even if Contributor manually embeds an empty-src img referencing attachment #99,
		// read_post gate prevents reading Admin's private attachment title.
		TestState::seedPost(
			[
				'ID'           => 101,
				'post_author'  => '2',
				'post_status'  => 'draft',
				'post_title'   => 'Contributor Draft With Image Ref',
				'post_content' => '<!-- wp:image {"id":99} --><figure><img src="" alt="" class="wp-image-99" /></figure><!-- /wp:image -->',
			]
		);

		$req2 = new \WP_REST_Request( 'POST', '/wp-pulse/v1/audit/101/suggest' );
		$req2->set_param( 'post_id', 101 );
		$req2->set_param( 'suggestion_type', 'set-image-alt' );
		$req2->set_param( 'target', [ 'block_index' => 0, 'attachment_id' => 99 ] );

		$res2 = $controller->suggestDraft( $req2 );
		$this->assertInstanceOf( \WP_REST_Response::class, $res2 );
		$this->assertStringNotContainsString( 'CONFIDENTIAL_Q4_LAYOFF_PLAN', (string) json_encode( $res2->get_data() ) );
	}

	public function testSec07AndSec08RejectNonAttachmentSyncAndUnexpectedPayloadKeys(): void {
		TestState::setUser( 1, 'administrator', true );
		TestState::seedPost(
			[
				'ID'           => 60,
				'post_author'  => '1',
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:image {"id":61} --><figure><img src="https://example.com/a.jpg" alt="" class="wp-image-61" /></figure><!-- /wp:image -->',
			]
		);
		// ID 61 is a regular post, NOT an attachment!
		TestState::seedPost( [ 'ID' => 61, 'post_author' => '1', 'post_type' => 'post', 'post_status' => 'publish' ] );

		$controller = $this->plugin->getRestController();

		// SEC-07: sync_media_library on non-attachment ID rejected with 400.
		$reqNonAtt = new \WP_REST_Request( 'POST', '/wp-pulse/v1/audit/60/fix' );
		$reqNonAtt->set_param( 'post_id', 60 );
		$reqNonAtt->set_param( 'fix_type', 'set-image-alt' );
		$reqNonAtt->set_param(
			'payload',
			[
				'alt'                => 'Valid descriptive alt',
				'block_index'        => 0,
				'attachment_id'      => 61,
				'sync_media_library' => true,
			]
		);
		$resNonAtt = $controller->applyFix( $reqNonAtt );
		$this->assertInstanceOf( \WP_Error::class, $resNonAtt );
		$this->assertSame( 400, $resNonAtt->get_error_data()['status'] );

		// SEC-08: Unexpected payload key rejected with 400.
		$reqExtra = new \WP_REST_Request( 'POST', '/wp-pulse/v1/audit/60/fix' );
		$reqExtra->set_param( 'post_id', 60 );
		$reqExtra->set_param( 'fix_type', 'set-excerpt' );
		$reqExtra->set_param(
			'payload',
			[
				'excerpt'      => 'A valid plain-text excerpt for editorial review.',
				'unexpected_x' => 'malicious',
			]
		);
		$resExtra = $controller->applyFix( $reqExtra );
		$this->assertInstanceOf( \WP_Error::class, $resExtra );
		$this->assertSame( 'rest_invalid_param', $resExtra->get_error_code() );
		$this->assertSame( 400, $resExtra->get_error_data()['status'] );
	}

	public function testSecT07ContributorFixKeepsKsesIntactAndStripsDisallowedMarkup(): void {
		TestState::setUser( 2, 'contributor', true );
		TestState::seedPost(
			[
				'ID'           => 70,
				'post_author'  => '2',
				'post_status'  => 'draft',
				'post_title'   => 'Contributor Post With Script Smuggling Test',
				'post_content' => '<p><a href="https://wordpress.org/" target="_blank">Docs</a></p><script>alert(1)</script>',
			]
		);

		$controller = $this->plugin->getRestController();
		$req        = new \WP_REST_Request( 'POST', '/wp-pulse/v1/audit/70/fix' );
		$req->set_param( 'post_id', 70 );
		$req->set_param( 'fix_type', 'add-link-noopener' );

		$res = $controller->applyFix( $req );
		$this->assertInstanceOf( \WP_REST_Response::class, $res );
		$this->assertSame( 200, $res->get_status() );
		$this->assertFalse( TestState::$ksesRemoved );

		// KSES remained active on wp_update_post for Contributor (lacking unfiltered_html).
		$updated = get_post( 70 );
		$this->assertInstanceOf( \WP_Post::class, $updated );
		$this->assertStringNotContainsString( '<script>', $updated->post_content );
		$this->assertStringContainsString( 'rel="noopener noreferrer"', $updated->post_content );
	}

	public function testQa006Qa010Seo03SummaryRefreshMetricsAndThumbnailMetaInvalidation(): void {
		TestState::setUser( 1, 'administrator', true );
		TestState::seedPost(
			[
				'ID'           => 80,
				'post_author'  => '1',
				'post_status'  => 'publish',
				'post_title'   => 'Shipping Accessible Block Themes Cleanly',
				'post_excerpt' => 'Learn how semantic heading outlines, descriptive image alt text, and lean Gutenberg block structures improve Core Web Vitals and WCAG 2.1 AA compliance.',
				'post_content' => '<p>Clean published article content.</p>',
			]
		);
		update_post_meta( 80, '_thumbnail_id', 500 );
		TestState::$attachmentImages[500] = [ 'https://example.com/hero.png', 1600, 900, false ];

		TestState::seedPost(
			[
				'ID'           => 81,
				'post_author'  => '1',
				'post_status'  => 'draft',
				'post_title'   => 'Short',
				'post_content' => '<img src="a.jpg">',
			]
		);

		$controller = $this->plugin->getRestController();

		// First call computes summary and primes cache.
		$req1 = new \WP_REST_Request( 'GET', '/wp-pulse/v1/summary' );
		$res1 = $controller->getSummary( $req1 );
		$data = $res1->get_data();

		$this->assertFalse( $data['cached'] );
		$this->assertSame( 2, $data['posts_evaluated'] );
		$this->assertSame( 1, $data['healthy_posts_count'] );
		$this->assertSame( 1, $data['published_count'] );
		$this->assertSame( 1, $data['draft_count'] );
		$this->assertSame( 1, $data['critical_posts_count'] );
		$this->assertNotEmpty( $data['top_rules'] );
		$this->assertArrayHasKey( 'critical_count', $data['top_rules'][0] );

		// Second call hits cache.
		$res2 = $controller->getSummary( $req1 );
		$this->assertTrue( $res2->get_data()['cached'] );

		// QA-006: ?refresh=1 bypasses transient cache.
		$reqRefresh = new \WP_REST_Request( 'GET', '/wp-pulse/v1/summary' );
		$reqRefresh->set_param( 'refresh', true );
		$resRefresh = $controller->getSummary( $reqRefresh );
		$this->assertFalse( $resRefresh->get_data()['cached'] );

		// SEO #3: Updating _thumbnail_id invalidates post audit cache & bumps summary epoch.
		$epochBefore = $this->plugin->getAuditCache()->getSummaryEpoch();
		update_post_meta( 81, '_thumbnail_id', 500 );
		$this->assertSame( $epochBefore + 1, $this->plugin->getAuditCache()->getSummaryEpoch() );
	}
}
