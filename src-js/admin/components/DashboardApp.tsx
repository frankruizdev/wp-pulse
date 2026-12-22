import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { fetchSiteSummary, getApiErrorMessage } from '../../shared/api';
import { getWpPulseConfig } from '../../shared/config';
import { formatRelativeTime } from '../../shared/formatters';
import { GearIcon, SparklesIcon } from '../../shared/icons';
import type { SiteSummaryResponse } from '../../shared/types';
import { CategoryBreakdown } from './CategoryBreakdown';
import { SummaryMetrics } from './SummaryMetrics';
import { WorstPostsTable } from './WorstPostsTable';

export function DashboardApp() {
	const config = getWpPulseConfig();
	const [ summary, setSummary ] = useState<SiteSummaryResponse | null>( null );
	const [ isLoading, setIsLoading ] = useState<boolean>( true );
	const [ isRefreshing, setIsRefreshing ] = useState<boolean>( false );
	const [ errorMessage, setErrorMessage ] = useState<string | null>( null );
	const [ liveAnnouncement, setLiveAnnouncement ] = useState<string>( '' );

	const loadSummary = useCallback( async ( forceRefresh: boolean ) => {
		if ( forceRefresh ) {
			setIsRefreshing( true );
		} else {
			setIsLoading( true );
		}
		setErrorMessage( null );

		try {
			const data = await fetchSiteSummary( {
				limit: 50,
				post_status: 'any',
				worst_limit: 25,
				refresh: forceRefresh,
			} );
			setSummary( data );
			setLiveAnnouncement(
				sprintf(
					/* translators: 1: evaluated posts count, 2: average score */
					__(
						'Summary updated. %1$d posts audited with an average score of %2$d out of 100.',
						'wp-pulse'
					),
					data.posts_evaluated,
					Math.round( data.average_score )
				)
			);
		} catch ( err ) {
			setErrorMessage(
				getApiErrorMessage(
					err,
					__(
						'Unable to load editorial health summary. Please try again.',
						'wp-pulse'
					)
				)
			);
		} finally {
			setIsLoading( false );
			setIsRefreshing( false );
		}
	}, [] );

	useEffect( () => {
		void loadSummary( false );
	}, [ loadSummary ] );

	const aiActive = Boolean(
		summary?.ai_connector_available ?? config.aiSupported
	);

	return (
		<div className="wp-pulse-dashboard" aria-busy={ isLoading || isRefreshing }>
			<div
				className="screen-reader-text"
				role="status"
				aria-live="polite"
			>
				{ liveAnnouncement }
			</div>

			<header className="wp-pulse-dashboard__header">
				<div className="wp-pulse-dashboard__title-row">
					<h1 className="wp-heading-inline">
						{ __( 'WP Pulse', 'wp-pulse' ) }
					</h1>
					<button
						type="button"
						className="page-title-action"
						disabled={ isLoading || isRefreshing }
						onClick={ () => void loadSummary( true ) }
					>
						{ isRefreshing
							? __( 'Refreshing…', 'wp-pulse' )
							: __( 'Refresh Summary', 'wp-pulse' ) }
					</button>
				</div>

				<div className="wp-pulse-dashboard__ai-status">
					{ aiActive ? (
						<span className="wp-pulse-provenance-badge wp-pulse-provenance-badge--ai">
							<SparklesIcon size={ 12 } />
							<span>{ __( 'AI Connector Active', 'wp-pulse' ) }</span>
						</span>
					) : (
						<div className="wp-pulse-dashboard__ai-fallback">
							<span className="wp-pulse-provenance-badge wp-pulse-provenance-badge--fallback">
								<GearIcon size={ 12 } />
								<span>{ __( 'Deterministic Mode', 'wp-pulse' ) }</span>
							</span>
							{ config.connectorsUrl && (
								<a
									href={ config.connectorsUrl }
									className="wp-pulse-dashboard__connectors-link"
								>
									{ __( 'Configure Connectors', 'wp-pulse' ) }
								</a>
							) }
						</div>
					) }
				</div>
			</header>

			{ summary && (
				<p className="wp-pulse-dashboard__subtitle">
					{ sprintf(
						/* translators: 1: posts evaluated, 2: relative timestamp */
						__( 'Audited %1$d recent posts · Updated %2$s.', 'wp-pulse' ),
						summary.posts_evaluated,
						formatRelativeTime( summary.generated_at )
					) }
					{ ! config.currentUserCanEditOthers &&
						` ${ __( 'Showing posts you can edit.', 'wp-pulse' ) }` }
				</p>
			) }

			<hr className="wp-header-end" />

			{ errorMessage && (
				<div className="notice notice-error wp-pulse-dashboard__error" role="alert">
					<p>
						{ errorMessage }{ ' ' }
						<button
							type="button"
							className="button button-secondary button-small"
							onClick={ () => void loadSummary( true ) }
						>
							{ __( 'Retry', 'wp-pulse' ) }
						</button>
					</p>
				</div>
			) }

			{ isLoading && ! summary && (
				<div className="wp-pulse-dashboard__skeletons">
					<div className="wp-pulse-kpi-grid">
						<div className="wp-pulse-skeleton wp-pulse-skeleton--kpi" />
						<div className="wp-pulse-skeleton wp-pulse-skeleton--kpi" />
						<div className="wp-pulse-skeleton wp-pulse-skeleton--kpi" />
						<div className="wp-pulse-skeleton wp-pulse-skeleton--kpi" />
					</div>
					<div className="wp-pulse-skeleton wp-pulse-skeleton--panel" />
					<div className="wp-pulse-skeleton wp-pulse-skeleton--table" />
				</div>
			) }

			{ summary && summary.posts_evaluated === 0 && (
				<div className="wp-pulse-card wp-pulse-dashboard__empty">
					<h2>{ __( 'No posts available to audit yet.', 'wp-pulse' ) }</h2>
					<p>
						{ __(
							'Create and save a post or page to start tracking accessibility, SEO, performance, and editorial health.',
							'wp-pulse'
						) }
					</p>
					<a
						href={ `${ config.editPostBaseUrl.replace( /post\.php$/, 'post-new.php' ) }` }
						className="button button-primary"
					>
						{ __( 'Create New Post', 'wp-pulse' ) }
					</a>
				</div>
			) }

			{ summary && summary.posts_evaluated > 0 && (
				<>
					<SummaryMetrics summary={ summary } />
					<CategoryBreakdown
						categoryAverages={ summary.category_averages }
						topRules={ summary.top_rules }
					/>
					<WorstPostsTable
						posts={ summary.worst_posts }
						onFilterAnnouncement={ setLiveAnnouncement }
					/>
				</>
			) }
		</div>
	);
}
