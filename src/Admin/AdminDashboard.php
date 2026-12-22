<?php
/**
 * WP Admin Editorial Health Dashboard page with accessible SSR fallback.
 *
 * @package WpPulse\Admin
 */

declare(strict_types=1);

namespace WpPulse\Admin;

use WpPulse\Cache\AuditCache;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the top-level "WP Pulse" admin menu page and renders the React mount root
 * alongside an accessible, permission-scoped SSR fallback table.
 */
final class AdminDashboard {
	/**
	 * Top-level admin menu slug.
	 */
	public const MENU_SLUG = 'wp-pulse';

	/**
	 * Constructor.
	 *
	 * @param AuditCache  $auditCache  Permission-scoped site summary service.
	 * @param AssetLoader $assetLoader Asset availability checker.
	 */
	public function __construct(
		private readonly AuditCache $auditCache,
		private readonly AssetLoader $assetLoader
	) {
	}

	/**
	 * Hooks menu registration into admin_menu.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', [ $this, 'registerMenuPage' ] );
	}

	/**
	 * Registers the WP Pulse top-level admin page (requires edit_posts).
	 *
	 * @return void
	 */
	public function registerMenuPage(): void {
		add_menu_page(
			__( 'WP Pulse — Editorial Health', 'wp-pulse' ),
			__( 'WP Pulse', 'wp-pulse' ),
			'edit_posts',
			self::MENU_SLUG,
			[ $this, 'renderPage' ],
			'dashicons-heart',
			26
		);
	}

	/**
	 * Renders the WP Pulse admin dashboard mount point and accessible SSR fallback table.
	 *
	 * @return void
	 */
	public function renderPage(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to access this page.', 'wp-pulse' ),
				'',
				[ 'response' => 403 ]
			);
		}

		$summary       = $this->auditCache->getSiteSummary( 50, 'any', 10 );
		$isBundleBuilt = $this->assetLoader->isAdminBundleBuilt();

		echo '<div class="wrap wp-pulse-admin-wrap">';
		echo '<div id="wp-pulse-admin-root">';

		if ( $isBundleBuilt ) {
			echo '<noscript>';
			$this->renderSsrFallback( $summary );
			echo '</noscript>';
		} else {
			$this->renderSsrFallback( $summary );
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Renders an accessible, fully escaped WP Admin table fallback when JS is disabled or unbuilt.
	 *
	 * @param array<string, mixed> $summary Scoped summary payload from AuditCache::getSiteSummary().
	 * @return void
	 */
	private function renderSsrFallback( array $summary ): void {
		$averageScore   = isset( $summary['average_score'] ) && is_numeric( $summary['average_score'] ) ? (float) $summary['average_score'] : 0.0;
		$postsEvaluated = isset( $summary['posts_evaluated'] ) && is_int( $summary['posts_evaluated'] ) ? $summary['posts_evaluated'] : 0;
		$issueTotals    = isset( $summary['issue_totals'] ) && is_array( $summary['issue_totals'] ) ? $summary['issue_totals'] : [];
		$criticalTotal  = isset( $issueTotals['critical'] ) && is_int( $issueTotals['critical'] ) ? $issueTotals['critical'] : 0;
		$warningTotal   = isset( $issueTotals['warning'] ) && is_int( $issueTotals['warning'] ) ? $issueTotals['warning'] : 0;
		$worstPosts     = isset( $summary['worst_posts'] ) && is_array( $summary['worst_posts'] ) ? $summary['worst_posts'] : [];

		echo '<h1>' . esc_html__( 'WP Pulse — Editorial Health', 'wp-pulse' ) . '</h1>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: average score, 2: evaluated posts count, 3: critical count, 4: warning count. */
				__( 'Average Health Score: %1$s / 100 across %2$d evaluated posts (%3$d critical, %4$d warnings).', 'wp-pulse' ),
				number_format_i18n( $averageScore, 1 ),
				$postsEvaluated,
				$criticalTotal,
				$warningTotal
			)
		) . '</p>';

		echo '<table class="wp-list-table widefat fixed striped">';
		echo '<thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Post', 'wp-pulse' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Status', 'wp-pulse' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Health Score', 'wp-pulse' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Critical', 'wp-pulse' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Warnings', 'wp-pulse' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Action', 'wp-pulse' ) . '</th>';
		echo '</tr></thead>';
		echo '<tbody>';

		if ( [] === $worstPosts ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No editable posts found to audit yet.', 'wp-pulse' ) . '</td></tr>';
		} else {
			foreach ( $worstPosts as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$title    = isset( $row['post_title'] ) && is_string( $row['post_title'] ) && '' !== $row['post_title']
					? $row['post_title']
					: __( '(no title)', 'wp-pulse' );
				$status   = isset( $row['post_status'] ) && is_string( $row['post_status'] ) ? $row['post_status'] : '';
				$score    = isset( $row['score'] ) && is_int( $row['score'] ) ? $row['score'] : 0;
				$counts   = isset( $row['issue_counts'] ) && is_array( $row['issue_counts'] ) ? $row['issue_counts'] : [];
				$crit     = isset( $counts['critical'] ) && is_int( $counts['critical'] ) ? $counts['critical'] : 0;
				$warn     = isset( $counts['warning'] ) && is_int( $counts['warning'] ) ? $counts['warning'] : 0;
				$editUrl  = isset( $row['edit_url'] ) && is_string( $row['edit_url'] ) ? $row['edit_url'] : '';

				echo '<tr>';
				echo '<td><strong>' . esc_html( $title ) . '</strong></td>';
				echo '<td>' . esc_html( $status ) . '</td>';
				echo '<td>' . esc_html( sprintf( '%d / 100', $score ) ) . '</td>';
				echo '<td>' . esc_html( (string) $crit ) . '</td>';
				echo '<td>' . esc_html( (string) $warn ) . '</td>';
				echo '<td>';
				if ( '' !== $editUrl ) {
					echo '<a class="button button-small" href="' . esc_url( $editUrl ) . '">' . esc_html__( 'Edit & Audit', 'wp-pulse' ) . '</a>';
				}
				echo '</td>';
				echo '</tr>';
			}
		}

		echo '</tbody>';
		echo '</table>';
	}
}
