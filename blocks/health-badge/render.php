<?php
/**
 * Server-side render template for wp-pulse/health-badge.
 *
 * Enforces default-deny visibility (THREAT_MODEL.md TM-09) and emits
 * zero REST nonces, user IDs, or private metadata to public state.
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Block inner content.
 * @var WP_Block             $block      Block instance.
 *
 * @package WpPulse
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$wp_pulse_post_id = 0;
if ( isset( $block ) && $block instanceof WP_Block && isset( $block->context['postId'] ) && is_numeric( $block->context['postId'] ) ) {
	$wp_pulse_post_id = (int) $block->context['postId'];
} else {
	$wp_pulse_raw_id  = get_the_ID();
	$wp_pulse_post_id = is_int( $wp_pulse_raw_id ) ? $wp_pulse_raw_id : 0;
}

if ( $wp_pulse_post_id <= 0 ) {
	return;
}

// Default-deny visibility gate (THREAT_MODEL.md Section 4.5 / TM-09).
$wp_pulse_can_edit  = is_user_logged_in() && current_user_can( 'edit_post', $wp_pulse_post_id );
$wp_pulse_demo_mode = isset( $attributes['demoMode'] ) && true === $attributes['demoMode'];
$wp_pulse_is_public = 'publish' === get_post_status( $wp_pulse_post_id )
	&& ! post_password_required( $wp_pulse_post_id )
	&& is_post_publicly_viewable( $wp_pulse_post_id );

if ( ! $wp_pulse_can_edit && ! ( $wp_pulse_demo_mode && $wp_pulse_is_public ) ) {
	return;
}

$wp_pulse_raw_report = null;
if ( class_exists( '\WpPulse\Plugin' ) ) {
	$wp_pulse_raw_report = \WpPulse\Plugin::instance()->audit_post_for_block( $wp_pulse_post_id );
}

$wp_pulse_wrapper_attributes = get_block_wrapper_attributes(
	[
		'class'      => 'wp-pulse-badge-block',
		'aria-label' => __( 'Editorial health report', 'wp-pulse' ),
	]
);

if ( ! is_array( $wp_pulse_raw_report ) ) {
	?>
	<section <?php echo $wp_pulse_wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
		<div class="wp-pulse-pill wp-pulse-pill--unaudited">
			<span class="wp-pulse-pill__dot wp-pulse-pill__dot--neutral" aria-hidden="true"></span>
			<span class="wp-pulse-pill__brand"><?php echo esc_html__( 'WP Pulse', 'wp-pulse' ); ?></span>
			<span class="wp-pulse-pill__divider" aria-hidden="true"></span>
			<span class="wp-pulse-pill__summary"><?php echo esc_html__( 'Not yet audited', 'wp-pulse' ); ?></span>
		</div>
	</section>
	<?php
	return;
}

// Extract strictly minimized, sanitized scalar fields only (TM-09).
$wp_pulse_score = isset( $wp_pulse_raw_report['score'] ) && is_numeric( $wp_pulse_raw_report['score'] )
	? max( 0, min( 100, (int) $wp_pulse_raw_report['score'] ) )
	: 0;

$wp_pulse_band_key   = 'critical';
$wp_pulse_band_label = __( 'Action Required', 'wp-pulse' );
if ( $wp_pulse_score >= 80 ) {
	$wp_pulse_band_key   = 'healthy';
	$wp_pulse_band_label = __( 'Healthy', 'wp-pulse' );
} elseif ( $wp_pulse_score >= 50 ) {
	$wp_pulse_band_key   = 'warning';
	$wp_pulse_band_label = __( 'Needs Attention', 'wp-pulse' );
}

$wp_pulse_raw_cat_scores = isset( $wp_pulse_raw_report['category_scores'] ) && is_array( $wp_pulse_raw_report['category_scores'] )
	? $wp_pulse_raw_report['category_scores']
	: [];

$wp_pulse_category_scores = [
	'accessibility' => isset( $wp_pulse_raw_cat_scores['accessibility'] ) && is_numeric( $wp_pulse_raw_cat_scores['accessibility'] )
		? max( 0, min( 100, (int) $wp_pulse_raw_cat_scores['accessibility'] ) )
		: 100,
	'seo'           => isset( $wp_pulse_raw_cat_scores['seo'] ) && is_numeric( $wp_pulse_raw_cat_scores['seo'] )
		? max( 0, min( 100, (int) $wp_pulse_raw_cat_scores['seo'] ) )
		: 100,
	'performance'   => isset( $wp_pulse_raw_cat_scores['performance'] ) && is_numeric( $wp_pulse_raw_cat_scores['performance'] )
		? max( 0, min( 100, (int) $wp_pulse_raw_cat_scores['performance'] ) )
		: 100,
	'editorial'     => isset( $wp_pulse_raw_cat_scores['editorial'] ) && is_numeric( $wp_pulse_raw_cat_scores['editorial'] )
		? max( 0, min( 100, (int) $wp_pulse_raw_cat_scores['editorial'] ) )
		: 100,
];

$wp_pulse_category_labels = [
	'accessibility' => __( 'Accessibility', 'wp-pulse' ),
	'seo'           => __( 'SEO', 'wp-pulse' ),
	'performance'   => __( 'Performance', 'wp-pulse' ),
	'editorial'     => __( 'Editorial', 'wp-pulse' ),
];

$wp_pulse_category_short_labels = [
	'accessibility' => __( 'A11y', 'wp-pulse' ),
	'seo'           => __( 'SEO', 'wp-pulse' ),
	'performance'   => __( 'Perf', 'wp-pulse' ),
	'editorial'     => __( 'Editorial', 'wp-pulse' ),
];

$wp_pulse_severity_labels = [
	'critical' => __( 'Critical', 'wp-pulse' ),
	'warning'  => __( 'Warning', 'wp-pulse' ),
	'info'     => __( 'Info', 'wp-pulse' ),
];

$wp_pulse_raw_issues = isset( $wp_pulse_raw_report['issues'] ) && is_array( $wp_pulse_raw_report['issues'] )
	? $wp_pulse_raw_report['issues']
	: [];

/**
 * Sanitized public issues list for SSR rendering.
 *
 * @var list<array{id: string, category: 'accessibility'|'seo'|'performance'|'editorial', severity: 'critical'|'warning'|'info', message: string, recommendation: string}> $wp_pulse_issues
 */
$wp_pulse_issues = [];
$wp_pulse_counts = [
	'all'      => 0,
	'critical' => 0,
	'warning'  => 0,
	'info'     => 0,
];

foreach ( $wp_pulse_raw_issues as $wp_pulse_raw_issue ) {
	if ( ! is_array( $wp_pulse_raw_issue ) ) {
		continue;
	}

	$wp_pulse_raw_sev = isset( $wp_pulse_raw_issue['severity'] ) && is_string( $wp_pulse_raw_issue['severity'] )
		? $wp_pulse_raw_issue['severity']
		: 'info';
	$wp_pulse_sev     = 'info';
	if ( 'critical' === $wp_pulse_raw_sev ) {
		$wp_pulse_sev = 'critical';
	} elseif ( 'warning' === $wp_pulse_raw_sev ) {
		$wp_pulse_sev = 'warning';
	}

	$wp_pulse_raw_cat = isset( $wp_pulse_raw_issue['category'] ) && is_string( $wp_pulse_raw_issue['category'] )
		? $wp_pulse_raw_issue['category']
		: 'editorial';
	$wp_pulse_cat     = 'editorial';
	if ( 'accessibility' === $wp_pulse_raw_cat ) {
		$wp_pulse_cat = 'accessibility';
	} elseif ( 'seo' === $wp_pulse_raw_cat ) {
		$wp_pulse_cat = 'seo';
	} elseif ( 'performance' === $wp_pulse_raw_cat ) {
		$wp_pulse_cat = 'performance';
	}

	$wp_pulse_issues[] = [
		'id'             => isset( $wp_pulse_raw_issue['id'] ) && is_string( $wp_pulse_raw_issue['id'] ) ? $wp_pulse_raw_issue['id'] : '',
		'category'       => $wp_pulse_cat,
		'severity'       => $wp_pulse_sev,
		'message'        => isset( $wp_pulse_raw_issue['message'] ) && is_string( $wp_pulse_raw_issue['message'] ) ? $wp_pulse_raw_issue['message'] : '',
		'recommendation' => isset( $wp_pulse_raw_issue['recommendation'] ) && is_string( $wp_pulse_raw_issue['recommendation'] ) ? $wp_pulse_raw_issue['recommendation'] : '',
	];

	++$wp_pulse_counts['all'];
	++$wp_pulse_counts[ $wp_pulse_sev ];
}

$wp_pulse_summary_parts = [];
if ( $wp_pulse_counts['critical'] > 0 ) {
	$wp_pulse_summary_parts[] = sprintf(
		/* translators: %d: critical issue count */
		__( '%d Critical', 'wp-pulse' ),
		$wp_pulse_counts['critical']
	);
}
if ( $wp_pulse_counts['warning'] > 0 ) {
	$wp_pulse_summary_parts[] = sprintf(
		/* translators: %d: warning issue count */
		_n( '%d Warning', '%d Warnings', $wp_pulse_counts['warning'], 'wp-pulse' ),
		$wp_pulse_counts['warning']
	);
}
if ( $wp_pulse_counts['info'] > 0 ) {
	$wp_pulse_summary_parts[] = sprintf(
		/* translators: %d: info issue count */
		__( '%d Info', 'wp-pulse' ),
		$wp_pulse_counts['info']
	);
}

$wp_pulse_summary_text = empty( $wp_pulse_summary_parts )
	? __( 'All checks passed', 'wp-pulse' )
	: implode( ' · ', $wp_pulse_summary_parts );

$wp_pulse_is_open   = isset( $attributes['expandedByDefault'] ) && true === $attributes['expandedByDefault'];
$wp_pulse_drawer_id = wp_unique_id( 'wp-pulse-drawer-' );

// Compute edit link strictly for authorized editors; never expose in public Interactivity context.
$wp_pulse_edit_url = '';
if ( $wp_pulse_can_edit ) {
	$wp_pulse_raw_edit_url = get_edit_post_link( $wp_pulse_post_id, 'raw' );
	if ( is_string( $wp_pulse_raw_edit_url ) && '' !== $wp_pulse_raw_edit_url ) {
		$wp_pulse_edit_url = add_query_arg( 'wp_pulse_open', '1', $wp_pulse_raw_edit_url );
	}
}

$wp_pulse_interactivity_context = [
	'isOpen'         => $wp_pulse_is_open,
	'activeSeverity' => 'all',
	'counts'         => $wp_pulse_counts,
	'demoMode'       => $wp_pulse_demo_mode,
];

$wp_pulse_context_attr = wp_interactivity_data_wp_context( $wp_pulse_interactivity_context );

$wp_pulse_filter_options = [
	'all'      => __( 'All', 'wp-pulse' ),
	'critical' => __( 'Critical', 'wp-pulse' ),
	'warning'  => __( 'Warning', 'wp-pulse' ),
	'info'     => __( 'Info', 'wp-pulse' ),
];
?>
<section
	<?php echo $wp_pulse_wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>
	data-wp-interactive="wp-pulse/health-badge"
	<?php echo $wp_pulse_context_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by wp_interactivity_data_wp_context(). ?>
	data-wp-on--keydown="actions.handleKeydown"
>
	<button
		type="button"
		class="wp-pulse-pill"
		aria-controls="<?php echo esc_attr( $wp_pulse_drawer_id ); ?>"
		aria-expanded="<?php echo esc_attr( $wp_pulse_is_open ? 'true' : 'false' ); ?>"
		data-wp-on--click="actions.toggleDrawer"
		data-wp-bind--aria-expanded="context.isOpen"
	>
		<span class="wp-pulse-pill__main">
			<span
				class="wp-pulse-pill__dot wp-pulse-pill__dot--<?php echo esc_attr( $wp_pulse_band_key ); ?>"
				aria-hidden="true"
			></span>
			<span class="wp-pulse-pill__brand"><?php echo esc_html__( 'WP Pulse', 'wp-pulse' ); ?></span>
			<span class="wp-pulse-pill__divider" aria-hidden="true"></span>
			<span class="wp-pulse-pill__score wp-pulse-pill__score--<?php echo esc_attr( $wp_pulse_band_key ); ?>">
				<?php echo esc_html( sprintf( '%d/100', $wp_pulse_score ) ); ?>
				<span class="wp-pulse-sr-only">
					<?php echo esc_html( sprintf( ' %s', $wp_pulse_band_label ) ); ?>
				</span>
			</span>
		</span>
		<span class="wp-pulse-pill__summary"><?php echo esc_html( $wp_pulse_summary_text ); ?></span>
		<span class="wp-pulse-pill__chevron" aria-hidden="true">
			<svg viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
				<path d="M4.2 6.2 8 10l3.8-3.8" />
			</svg>
		</span>
	</button>

	<div
		id="<?php echo esc_attr( $wp_pulse_drawer_id ); ?>"
		class="wp-pulse-drawer<?php echo esc_attr( $wp_pulse_is_open ? ' is-open' : '' ); ?>"
		role="region"
		aria-label="<?php echo esc_attr__( 'Editorial audit issues', 'wp-pulse' ); ?>"
		<?php if ( ! $wp_pulse_is_open ) : ?>
			hidden
		<?php endif; ?>
		data-wp-bind--hidden="!context.isOpen"
		data-wp-class--is-open="context.isOpen"
	>
		<div class="wp-pulse-drawer__header">
			<h2 class="wp-pulse-drawer__title">
				<?php echo esc_html__( 'Editorial Health Breakdown', 'wp-pulse' ); ?>
			</h2>
			<div class="wp-pulse-drawer__badges">
				<?php if ( $wp_pulse_demo_mode ) : ?>
					<span class="wp-pulse-drawer__demo-pill">
						<?php echo esc_html__( 'Demo', 'wp-pulse' ); ?>
					</span>
				<?php endif; ?>
				<span class="wp-pulse-drawer__band wp-pulse-drawer__band--<?php echo esc_attr( $wp_pulse_band_key ); ?>">
					<?php echo esc_html( $wp_pulse_band_label ); ?>
				</span>
			</div>
		</div>

		<div class="wp-pulse-drawer__categories">
			<?php foreach ( $wp_pulse_category_scores as $wp_pulse_cat_key => $wp_pulse_cat_score ) : ?>
				<?php
				$wp_pulse_cat_band = 'critical';
				if ( $wp_pulse_cat_score >= 80 ) {
					$wp_pulse_cat_band = 'healthy';
				} elseif ( $wp_pulse_cat_score >= 50 ) {
					$wp_pulse_cat_band = 'warning';
				}
				?>
				<div class="wp-pulse-drawer__category-tile" title="<?php echo esc_attr( sprintf( '%s: %d/100', $wp_pulse_category_labels[ $wp_pulse_cat_key ], $wp_pulse_cat_score ) ); ?>">
					<span class="wp-pulse-drawer__category-name">
						<?php echo esc_html( $wp_pulse_category_short_labels[ $wp_pulse_cat_key ] ); ?>
					</span>
					<span class="wp-pulse-drawer__category-score wp-pulse-drawer__category-score--<?php echo esc_attr( $wp_pulse_cat_band ); ?>">
						<?php echo esc_html( (string) $wp_pulse_cat_score ); ?>
					</span>
				</div>
			<?php endforeach; ?>
		</div>

		<?php if ( 0 === $wp_pulse_counts['all'] ) : ?>
			<div class="wp-pulse-drawer__healthy">
				<svg viewBox="0 0 16 16" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
					<circle cx="8" cy="8" r="6.5" />
					<path d="M5.2 8.2 7.1 10.1 11 6" />
				</svg>
				<p class="wp-pulse-drawer__healthy-text">
					<?php echo esc_html__( 'All checks passed. No accessibility, SEO, performance, or editorial issues detected.', 'wp-pulse' ); ?>
				</p>
			</div>
		<?php else : ?>
			<div
				class="wp-pulse-drawer__filters"
				role="group"
				aria-label="<?php echo esc_attr__( 'Filter issues by severity', 'wp-pulse' ); ?>"
			>
				<?php foreach ( $wp_pulse_filter_options as $wp_pulse_sev_key => $wp_pulse_sev_label ) : ?>
					<?php
					$wp_pulse_btn_context_attr = wp_interactivity_data_wp_context(
						[ 'filterValue' => $wp_pulse_sev_key ]
					);
					$wp_pulse_is_default_btn   = 'all' === $wp_pulse_sev_key;
					?>
					<button
						type="button"
						class="wp-pulse-drawer__filter-pill<?php echo esc_attr( $wp_pulse_is_default_btn ? ' is-active' : '' ); ?>"
						aria-pressed="<?php echo esc_attr( $wp_pulse_is_default_btn ? 'true' : 'false' ); ?>"
						<?php echo $wp_pulse_btn_context_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by wp_interactivity_data_wp_context(). ?>
						data-wp-on--click="actions.setFilter"
						data-wp-bind--aria-pressed="state.isFilterActive"
						data-wp-class--is-active="state.isFilterActive"
					>
						<?php echo esc_html( sprintf( '%s (%d)', $wp_pulse_sev_label, $wp_pulse_counts[ $wp_pulse_sev_key ] ) ); ?>
					</button>
				<?php endforeach; ?>
			</div>

			<p
				class="wp-pulse-sr-only"
				aria-live="polite"
				data-wp-text="state.filterStatusText"
			></p>

			<ul class="wp-pulse-issue-list">
				<?php foreach ( $wp_pulse_issues as $wp_pulse_issue ) : ?>
					<?php
					$wp_pulse_item_context_attr = wp_interactivity_data_wp_context(
						[ 'itemSeverity' => $wp_pulse_issue['severity'] ]
					);
					?>
					<li
						class="wp-pulse-issue-item wp-pulse-issue-item--<?php echo esc_attr( $wp_pulse_issue['severity'] ); ?>"
						data-severity="<?php echo esc_attr( $wp_pulse_issue['severity'] ); ?>"
						<?php echo $wp_pulse_item_context_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by wp_interactivity_data_wp_context(). ?>
						data-wp-bind--hidden="!state.isIssueVisible"
					>
						<div class="wp-pulse-issue-item__meta">
							<span class="wp-pulse-issue-item__severity wp-pulse-issue-item__severity--<?php echo esc_attr( $wp_pulse_issue['severity'] ); ?>">
								<?php echo esc_html( $wp_pulse_severity_labels[ $wp_pulse_issue['severity'] ] ); ?>
							</span>
							<span class="wp-pulse-issue-item__category">
								<?php echo esc_html( $wp_pulse_category_labels[ $wp_pulse_issue['category'] ] ); ?>
							</span>
						</div>
						<p class="wp-pulse-issue-item__message">
							<?php echo esc_html( $wp_pulse_issue['message'] ); ?>
						</p>
						<?php if ( '' !== $wp_pulse_issue['recommendation'] ) : ?>
							<p class="wp-pulse-issue-item__recommendation">
								<?php echo esc_html( $wp_pulse_issue['recommendation'] ); ?>
							</p>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>

			<p
				class="wp-pulse-empty-filter"
				hidden
				data-wp-bind--hidden="state.hasVisibleIssues"
			>
				<?php echo esc_html__( 'No issues match this severity filter.', 'wp-pulse' ); ?>
			</p>
		<?php endif; ?>

		<div class="wp-pulse-drawer__footer">
			<?php if ( $wp_pulse_can_edit && '' !== $wp_pulse_edit_url ) : ?>
				<a
					href="<?php echo esc_url( $wp_pulse_edit_url ); ?>"
					class="wp-pulse-drawer__edit-link"
				>
					<?php echo esc_html__( 'Edit post in Gutenberg →', 'wp-pulse' ); ?>
				</a>
			<?php endif; ?>
			<button
				type="button"
				class="wp-pulse-drawer__close-btn"
				data-wp-on--click="actions.closeDrawer"
			>
				<?php echo esc_html__( 'Close', 'wp-pulse' ); ?>
			</button>
		</div>
	</div>
</section>
