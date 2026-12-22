import { __, _n, sprintf } from '@wordpress/i18n';
import { clampScore, getScoreBand } from '../../shared/formatters';
import { ScoreRing } from '../../shared/ScoreRing';
import type { SiteSummaryResponse } from '../../shared/types';

export interface SummaryMetricsProps {
	summary: SiteSummaryResponse;
}

export function SummaryMetrics( { summary }: SummaryMetricsProps ) {
	const avgScore = clampScore( summary.average_score );
	const band = getScoreBand( avgScore );

	const publishedCount =
		typeof summary.published_count === 'number'
			? summary.published_count
			: summary.worst_posts.filter(
					( post ) => post.post_status === 'publish'
			  ).length;
	const draftCount =
		typeof summary.draft_count === 'number'
			? summary.draft_count
			: summary.worst_posts.filter(
					( post ) => post.post_status !== 'publish'
			  ).length;
	const criticalAffectedPosts =
		typeof summary.critical_posts_count === 'number'
			? summary.critical_posts_count
			: summary.worst_posts.filter(
					( post ) => post.issue_counts.critical > 0
			  ).length;
	const hasFullSampleHealthy =
		typeof summary.healthy_posts_count === 'number';
	const healthyPosts =
		typeof summary.healthy_posts_count === 'number'
			? summary.healthy_posts_count
			: summary.worst_posts.filter( ( post ) => post.score >= 80 ).length;
	const healthyDenominator = hasFullSampleHealthy
		? summary.posts_evaluated
		: summary.worst_posts.length;
	const healthyPercent =
		healthyDenominator > 0
			? Math.round( ( healthyPosts / healthyDenominator ) * 100 )
			: 0;

	return (
		<section
			className="wp-pulse-kpi-grid"
			aria-label={ __( 'Editorial health summary metrics', 'wp-pulse' ) }
		>
			<div className="wp-pulse-card wp-pulse-kpi-card wp-pulse-kpi-card--score">
				<ScoreRing
					score={ avgScore }
					size={ 52 }
					labelPrefix={ __( 'Average site health score', 'wp-pulse' ) }
				/>
				<div className="wp-pulse-kpi-card__content">
					<div className="wp-pulse-kpi-card__hero wp-pulse-tabular">
						<span>{ avgScore }</span>
						<span className="wp-pulse-kpi-card__suffix">/100</span>
					</div>
					<span
						className="wp-pulse-band-pill"
						style={ {
							backgroundColor: band.bgVar,
							color: band.textVar,
							borderColor: band.borderVar,
						} }
					>
						{ band.label }
					</span>
				</div>
			</div>

			<div className="wp-pulse-card wp-pulse-kpi-card">
				<div className="wp-pulse-kpi-card__hero wp-pulse-tabular">
					{ summary.posts_evaluated }
				</div>
				<div className="wp-pulse-kpi-card__label">
					{ __( 'Posts Audited', 'wp-pulse' ) }
				</div>
				<div className="wp-pulse-kpi-card__sub">
					{ sprintf(
						/* translators: 1: published count, 2: draft count */
						__( '%1$d Published · %2$d Drafts', 'wp-pulse' ),
						publishedCount,
						draftCount
					) }
				</div>
			</div>

			<div className="wp-pulse-card wp-pulse-kpi-card">
				<div
					className="wp-pulse-kpi-card__hero wp-pulse-tabular"
					style={ {
						color:
							summary.issue_totals.critical > 0
								? 'var(--wp-pulse-critical-text)'
								: 'var(--wp-pulse-healthy-text)',
					} }
				>
					{ summary.issue_totals.critical }
				</div>
				<div className="wp-pulse-kpi-card__label">
					{ __( 'Critical Issues', 'wp-pulse' ) }
				</div>
				<div className="wp-pulse-kpi-card__sub">
					{ summary.issue_totals.critical > 0
						? sprintf(
								/* translators: %d: number of posts with critical issues */
								_n(
									'Across %d post',
									'Across %d posts',
									criticalAffectedPosts,
									'wp-pulse'
								),
								criticalAffectedPosts
						  )
						: __( 'Zero critical blockers', 'wp-pulse' ) }
				</div>
			</div>

			<div className="wp-pulse-card wp-pulse-kpi-card">
				<div className="wp-pulse-kpi-card__hero wp-pulse-tabular">
					{ `${ healthyPercent }%` }
				</div>
				<div className="wp-pulse-kpi-card__label">
					{ __( 'Healthy Posts (80+)', 'wp-pulse' ) }
				</div>
				<div className="wp-pulse-kpi-card__sub">
					{ hasFullSampleHealthy
						? sprintf(
								/* translators: 1: healthy post count, 2: total audited posts */
								__( '%1$d of %2$d audited posts', 'wp-pulse' ),
								healthyPosts,
								summary.posts_evaluated
						  )
						: sprintf(
								/* translators: 1: healthy post count, 2: total posts shown */
								__( '%1$d of %2$d listed posts', 'wp-pulse' ),
								healthyPosts,
								summary.worst_posts.length
						  ) }
				</div>
			</div>
		</section>
	);
}
