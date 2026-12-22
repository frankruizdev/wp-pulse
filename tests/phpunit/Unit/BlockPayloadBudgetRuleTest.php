<?php
/**
 * Unit tests for BlockPayloadBudgetRule covering LCP, CLS, depth bounds, and 512KB truncation.
 *
 * @package WpPulse\Tests\Unit
 */

declare(strict_types=1);

namespace WpPulse\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpPulse\Domain\AuditContext;
use WpPulse\Engine\Rules\BlockPayloadBudgetRule;

final class BlockPayloadBudgetRuleTest extends TestCase {
	private BlockPayloadBudgetRule $rule;

	protected function setUp(): void {
		$this->rule = new BlockPayloadBudgetRule();
	}

	public function testHeroFirstImageWithoutLazyAndNativeWpBelowFoldImagePass(): void {
		$content = '<!-- wp:image {"id":1} --><figure><img src="hero.jpg" alt="Hero" width="1200" height="675" /></figure><!-- /wp:image -->'
			. '<!-- wp:image {"id":42} --><figure><img class="wp-image-42" src="detail.jpg" alt="Detail" width="1200" height="800" /></figure><!-- /wp:image -->';

		$ctx = new AuditContext( 1, 'post', 'publish', 'Test', '', $content );

		$this->assertSame( [], $this->rule->evaluate( $ctx ) );
	}

	public function testFirstImageWithLazyLoadEmitsLcpInfo(): void {
		$content = '<!-- wp:image --><figure><img src="hero.jpg" alt="Hero" width="1200" height="675" loading="lazy" /></figure><!-- /wp:image -->';
		$ctx     = new AuditContext( 1, 'post', 'publish', 'Test', '', $content );
		$issues  = $this->rule->evaluate( $ctx );

		$this->assertCount( 1, $issues );
		$this->assertSame( 'first_image_lazy_loaded', $issues[0]->checkCode );
		$this->assertSame( 6, $issues[0]->penalty );
	}

	public function testOversized600KbPostAnd100LevelDeepNestingCompleteSafely(): void {
		// SEC-T15: 600KB post completes cleanly without OOM and emits budget warning.
		$oversized = '<p>' . str_repeat( 'a', 600 * 1024 ) . '</p>';
		$ctxLarge  = new AuditContext( 1, 'post', 'publish', 'Large Post', '', $oversized );
		$this->assertTrue( $ctxLarge->wasContentTruncated );

		$largeCodes = array_map( static fn ( $i ): string => $i->checkCode, $this->rule->evaluate( $ctxLarge ) );
		$this->assertContains( 'content_size_exceeded', $largeCodes );

		// SEC-T15: 100-level deep block tree bounded at MAX_BLOCK_DEPTH (50) without stack overflow.
		$nested = [
			'blockName'   => 'core/paragraph',
			'attrs'       => [],
			'innerBlocks' => [],
			'innerHTML'   => '<p>Deep leaf</p>',
		];
		for ( $i = 0; $i < 100; ++$i ) {
			$nested = [
				'blockName'   => 'core/group',
				'attrs'       => [],
				'innerBlocks' => [ $nested ],
				'innerHTML'   => '<div class="wp-block-group"></div>',
			];
		}

		$ctxDeep   = new AuditContext( 2, 'post', 'publish', 'Deep Post', '', '', parsedBlocks: [ $nested ] );
		$deepCodes = array_map( static fn ( $i ): string => $i->checkCode, $this->rule->evaluate( $ctxDeep ) );
		$this->assertContains( 'extreme_block_nesting', $deepCodes );
	}
}
