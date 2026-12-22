import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { buildEditPostUrl } from '../../shared/config';
import {
	clampScore,
	formatRelativeTime,
	getScoreBand,
} from '../../shared/formatters';
import {
	AlertTriangleIcon,
	CheckCircleIcon,
	CriticalCircleIcon,
} from '../../shared/icons';
import type { WorstPostSummary } from '../../shared/types';

export type ScoreBandFilter = 'all' | 'critical' | 'warning' | 'healthy';
export type StatusFilter = 'all' | 'publish' | 'draft';
export type SortOption = 'lowest' | 'critical' | 'highest' | 'recent';

export interface WorstPostsTableProps {
	posts: WorstPostSummary[];
	onFilterAnnouncement?: ( message: string ) => void;
}

function renderScoreIcon( score: number ) {
	const band = getScoreBand( score );
	if ( band.key === 'healthy' ) {
		return <CheckCircleIcon size={ 14 } style={ { color: band.strokeVar } } />;
	}
	if ( band.key === 'warning' ) {
		return <AlertTriangleIcon size={ 14 } style={ { color: band.strokeVar } } />;
	}
	return <CriticalCircleIcon size={ 14 } style={ { color: band.strokeVar } } />;
}

export function WorstPostsTable( {
	posts,
	onFilterAnnouncement,
}: WorstPostsTableProps ) {
	const [ scoreBand, setScoreBand ] = useState<ScoreBandFilter>( 'all' );
	const [ statusFilter, setStatusFilter ] = useState<StatusFilter>( 'all' );
	const [ searchQuery, setSearchQuery ] = useState<string>( '' );
	const [ sortBy, setSortBy ] = useState<SortOption>( 'lowest' );

	const bandCounts = useMemo( () => {
		const counts = { all: posts.length, critical: 0, warning: 0, healthy: 0 };
		for ( const post of posts ) {
			const band = getScoreBand( post.score ).key;
			counts[ band ] += 1;
		}
		return counts;
	}, [ posts ] );

	const filteredPosts = useMemo( () => {
		const normalizedQuery = searchQuery.trim().toLowerCase();

		const filtered = posts.filter( ( post ) => {
			if ( scoreBand !== 'all' && getScoreBand( post.score ).key !== scoreBand ) {
				return false;
			}
			if ( statusFilter === 'publish' && post.post_status !== 'publish' ) {
				return false;
			}
			if ( statusFilter === 'draft' && post.post_status === 'publish' ) {
				return false;
			}
			if (
				normalizedQuery !== '' &&
				! post.post_title.toLowerCase().includes( normalizedQuery )
			) {
				return false;
			}
			return true;
		} );

		return [ ...filtered ].sort( ( a, b ) => {
			if ( sortBy === 'highest' ) {
				return b.score - a.score;
			}
			if ( sortBy === 'critical' ) {
				if ( b.issue_counts.critical !== a.issue_counts.critical ) {
					return b.issue_counts.critical - a.issue_counts.critical;
				}
				return a.score - b.score;
			}
			if ( sortBy === 'recent' ) {
				return Date.parse( b.audited_at ) - Date.parse( a.audited_at );
			}
			return a.score - b.score;
		} );
	}, [ posts, scoreBand, statusFilter, searchQuery, sortBy ] );

	const handleBandChange = ( nextBand: ScoreBandFilter ) => {
		setScoreBand( nextBand );
		onFilterAnnouncement?.(
			sprintf(
				/* translators: 1: count, 2: filter name */
				_n(
					'Showing %1$d post in %2$s filter.',
					'Showing %1$d posts in %2$s filter.',
					bandCounts[ nextBand ],
					'wp-pulse'
				),
				bandCounts[ nextBand ],
				nextBand
			)
		);
	};

	const resetFilters = () => {
		setScoreBand( 'all' );
		setStatusFilter( 'all' );
		setSearchQuery( '' );
		setSortBy( 'lowest' );
		onFilterAnnouncement?.( __( 'Filters reset. Showing all posts.', 'wp-pulse' ) );
	};

	const allHealthy = posts.length > 0 && bandCounts.healthy === posts.length;

	const bandTabs: Array<{ key: ScoreBandFilter; label: string }> = [
		{
			key: 'all',
			label: sprintf(
				/* translators: %d: total post count */
				__( 'All (%d)', 'wp-pulse' ),
				bandCounts.all
			),
		},
		{
			key: 'critical',
			label: sprintf(
				/* translators: %d: critical post count */
				__( 'Critical (<50) (%d)', 'wp-pulse' ),
				bandCounts.critical
			),
		},
		{
			key: 'warning',
			label: sprintf(
				/* translators: %d: needs attention post count */
				__( 'Needs Attention (50–79) (%d)', 'wp-pulse' ),
				bandCounts.warning
			),
		},
		{
			key: 'healthy',
			label: sprintf(
				/* translators: %d: healthy post count */
				__( 'Healthy (80+) (%d)', 'wp-pulse' ),
				bandCounts.healthy
			),
		},
	];

	return (
		<section
			className="wp-pulse-card wp-pulse-posts-section"
			aria-labelledby="wp-pulse-posts-heading"
		>
			<div className="wp-pulse-posts-section__header">
				<h2 id="wp-pulse-posts-heading" className="wp-pulse-card-title">
					{ __( 'Posts Requiring Attention', 'wp-pulse' ) }
				</h2>
			</div>

			{ allHealthy && (
				<div className="notice notice-success inline wp-pulse-inline-notice">
					<p>
						{ __(
							'Great work! All audited posts score 80 or higher.',
							'wp-pulse'
						) }
					</p>
				</div>
			) }

			<div className="wp-pulse-table-toolbar">
				<div
					role="group"
					aria-label={ __( 'Filter posts by health score', 'wp-pulse' ) }
					className="wp-pulse-band-tabs"
				>
					{ bandTabs.map( ( tab ) => {
						const active = scoreBand === tab.key;
						return (
							<button
								key={ tab.key }
								type="button"
								className={ `wp-pulse-filter-pill${ active ? ' is-active' : '' }` }
								aria-pressed={ active }
								onClick={ () => handleBandChange( tab.key ) }
							>
								{ tab.label }
							</button>
						);
					} ) }
				</div>

				<div className="wp-pulse-table-controls">
					<select
						aria-label={ __( 'Filter posts by status', 'wp-pulse' ) }
						value={ statusFilter }
						onChange={ ( event ) =>
							setStatusFilter( event.target.value as StatusFilter )
						}
					>
						<option value="all">{ __( 'Status: All', 'wp-pulse' ) }</option>
						<option value="publish">{ __( 'Published', 'wp-pulse' ) }</option>
						<option value="draft">{ __( 'Draft / Pending', 'wp-pulse' ) }</option>
					</select>

					<input
						type="search"
						aria-label={ __( 'Filter posts by title', 'wp-pulse' ) }
						placeholder={ __( 'Search posts…', 'wp-pulse' ) }
						value={ searchQuery }
						onChange={ ( event ) => setSearchQuery( event.target.value ) }
					/>

					<select
						aria-label={ __( 'Sort posts', 'wp-pulse' ) }
						value={ sortBy }
						onChange={ ( event ) =>
							setSortBy( event.target.value as SortOption )
						}
					>
						<option value="lowest">
							{ __( 'Sort: Lowest score first', 'wp-pulse' ) }
						</option>
						<option value="critical">
							{ __( 'Sort: Most critical issues', 'wp-pulse' ) }
						</option>
						<option value="highest">
							{ __( 'Sort: Highest score first', 'wp-pulse' ) }
						</option>
						<option value="recent">
							{ __( 'Sort: Recently audited', 'wp-pulse' ) }
						</option>
					</select>
				</div>
			</div>

			<table className="wp-list-table widefat fixed striped wp-pulse-posts-table">
				<thead>
					<tr>
						<th scope="col" className="column-title">
							{ __( 'Post Title', 'wp-pulse' ) }
						</th>
						<th scope="col" className="column-score">
							{ __( 'Health Score', 'wp-pulse' ) }
						</th>
						<th scope="col" className="column-issues">
							{ __( 'Issues', 'wp-pulse' ) }
						</th>
						<th scope="col" className="column-audited">
							{ __( 'Last Audited', 'wp-pulse' ) }
						</th>
						<th scope="col" className="column-action">
							{ __( 'Action', 'wp-pulse' ) }
						</th>
					</tr>
				</thead>
				<tbody>
					{ filteredPosts.length === 0 ? (
						<tr>
							<td colSpan={ 5 } className="wp-pulse-table-empty">
								<span>
									{ __( 'No posts match your current filters.', 'wp-pulse' ) }
								</span>{ ' ' }
								<button
									type="button"
									className="button-link"
									onClick={ resetFilters }
								>
									{ __( 'Reset filters', 'wp-pulse' ) }
								</button>
							</td>
						</tr>
					) : (
						filteredPosts.map( ( post ) => {
							const score = clampScore( post.score );
							const band = getScoreBand( score );
							const editHref = buildEditPostUrl( post.edit_url, post.post_id );

							return (
								<tr key={ post.post_id }>
									<td
										className="column-title"
										data-colname={ __( 'Post Title', 'wp-pulse' ) }
									>
										<a
											href={ editHref }
											className="row-title wp-pulse-post-link"
										>
											{ post.post_title || __( '(Untitled)', 'wp-pulse' ) }
										</a>
										{ post.post_status !== 'publish' && (
											<span className="post-state">
												{ ` — ${ post.post_status }` }
											</span>
										) }
										<div className="wp-pulse-post-type-caption">
											{ post.post_type }
										</div>
									</td>

									<td
										className="column-score"
										data-colname={ __( 'Health Score', 'wp-pulse' ) }
									>
										<div
											className="wp-pulse-score-cell wp-pulse-tabular"
											style={ { color: band.textVar } }
										>
											{ renderScoreIcon( score ) }
											<span>{ `${ score } / 100` }</span>
										</div>
										<div
											className="wp-pulse-score-microbar"
											aria-hidden="true"
										>
											<div
												className="wp-pulse-score-microbar__fill"
												style={ {
													width: `${ score }%`,
													backgroundColor: band.strokeVar,
												} }
											/>
										</div>
									</td>

									<td
										className="column-issues"
										data-colname={ __( 'Issues', 'wp-pulse' ) }
									>
										<div className="wp-pulse-issue-chips">
											{ post.issue_counts.critical > 0 && (
												<span className="wp-pulse-severity-badge wp-pulse-severity-badge--critical">
													{ sprintf(
														/* translators: %d: critical issue count */
														__( '%d Critical', 'wp-pulse' ),
														post.issue_counts.critical
													) }
												</span>
											) }
											{ post.issue_counts.warning > 0 && (
												<span className="wp-pulse-severity-badge wp-pulse-severity-badge--warning">
													{ sprintf(
														/* translators: %d: warning issue count */
														__( '%d Warning', 'wp-pulse' ),
														post.issue_counts.warning
													) }
												</span>
											) }
											{ post.issue_counts.info > 0 && (
												<span className="wp-pulse-severity-badge wp-pulse-severity-badge--info">
													{ sprintf(
														/* translators: %d: info issue count */
														__( '%d Info', 'wp-pulse' ),
														post.issue_counts.info
													) }
												</span>
											) }
											{ post.issue_counts.total === 0 && (
												<span className="wp-pulse-severity-badge wp-pulse-severity-badge--healthy">
													{ __( 'Passed', 'wp-pulse' ) }
												</span>
											) }
										</div>
										{ post.top_rule && (
											<div className="wp-pulse-top-rule-slug">
												{ post.top_rule }
											</div>
										) }
									</td>

									<td
										className="column-audited"
										data-colname={ __( 'Last Audited', 'wp-pulse' ) }
									>
										<time
											dateTime={ post.audited_at }
											title={ post.audited_at }
										>
											{ formatRelativeTime( post.audited_at ) }
										</time>
									</td>

									<td
										className="column-action"
										data-colname={ __( 'Action', 'wp-pulse' ) }
									>
										<a
											href={ editHref }
											className="button button-secondary button-small wp-pulse-edit-btn"
										>
											{ __( 'Edit in Gutenberg', 'wp-pulse' ) }
										</a>
									</td>
								</tr>
							);
						} )
					) }
				</tbody>
			</table>
		</section>
	);
}
