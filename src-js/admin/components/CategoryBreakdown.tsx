import { __, _n, sprintf } from '@wordpress/i18n';
import {
	CATEGORY_LABELS,
	CATEGORY_ORDER,
	RULE_CATEGORY_MAP,
	clampScore,
	getScoreBand,
} from '../../shared/formatters';
import type { CategoryScores, RuleCategory, TopRuleStat } from '../../shared/types';

export interface CategoryBreakdownProps {
	categoryAverages: CategoryScores;
	topRules: TopRuleStat[];
}

interface CategoryIssueMeta {
	total: number;
	critical: number;
}

export function CategoryBreakdown( {
	categoryAverages,
	topRules,
}: CategoryBreakdownProps ) {
	const countsByCategory: Record<RuleCategory, CategoryIssueMeta> = {
		accessibility: { total: 0, critical: 0 },
		seo: { total: 0, critical: 0 },
		performance: { total: 0, critical: 0 },
		editorial: { total: 0, critical: 0 },
	};

	for ( const ruleStat of topRules ) {
		const category = RULE_CATEGORY_MAP[ ruleStat.rule ];
		if ( category ) {
			countsByCategory[ category ].total += ruleStat.count;
			if ( typeof ruleStat.critical_count === 'number' ) {
				countsByCategory[ category ].critical += ruleStat.critical_count;
			} else if ( ruleStat.severity === 'critical' ) {
				countsByCategory[ category ].critical += ruleStat.count;
			}
		}
	}

	return (
		<section
			className="wp-pulse-card wp-pulse-breakdown-card"
			aria-labelledby="wp-pulse-breakdown-heading"
		>
			<h2 id="wp-pulse-breakdown-heading" className="wp-pulse-card-title">
				{ __( 'Category Health Breakdown', 'wp-pulse' ) }
			</h2>
			<div className="wp-pulse-breakdown-rows">
				{ CATEGORY_ORDER.map( ( category ) => {
					const score = clampScore( categoryAverages[ category ] );
					const band = getScoreBand( score );
					const stats = countsByCategory[ category ];

					let issueSummaryText = __( 'No top issues', 'wp-pulse' );
					if ( stats.total > 0 ) {
						const baseText = sprintf(
							/* translators: %d: total issue count in category */
							_n( '%d issue', '%d issues', stats.total, 'wp-pulse' ),
							stats.total
						);
						issueSummaryText =
							stats.critical > 0
								? sprintf(
										/* translators: 1: total issues text, 2: critical count */
										__( '%1$s (%2$d critical)', 'wp-pulse' ),
										baseText,
										stats.critical
								  )
								: baseText;
					}

					return (
						<div key={ category } className="wp-pulse-breakdown-row">
							<span className="wp-pulse-breakdown-row__name">
								{ CATEGORY_LABELS[ category ] }
							</span>
							<div
								className="wp-pulse-breakdown-row__track"
								role="progressbar"
								aria-valuenow={ score }
								aria-valuemin={ 0 }
								aria-valuemax={ 100 }
								aria-label={ sprintf(
									/* translators: %s: category name */
									__( '%s average score', 'wp-pulse' ),
									CATEGORY_LABELS[ category ]
								) }
							>
								<div
									className="wp-pulse-breakdown-row__fill"
									style={ {
										width: `${ score }%`,
										backgroundColor: band.strokeVar,
									} }
								/>
							</div>
							<span className="wp-pulse-breakdown-row__score wp-pulse-tabular">
								{ `${ score } / 100` }
							</span>
							<span className="wp-pulse-breakdown-row__issues">
								{ issueSummaryText }
							</span>
						</div>
					);
				} ) }
			</div>
		</section>
	);
}
