import { __ } from '@wordpress/i18n';
import {
	CATEGORY_ORDER,
	CATEGORY_SHORT_LABELS,
	CATEGORY_LABELS,
	clampScore,
	getScoreBand,
} from '../../shared/formatters';
import type { CategoryScores } from '../../shared/types';

export interface CategorySubScoresProps {
	categoryScores: CategoryScores;
}

/**
 * 2x2 compact category sub-score strip designed for 248px inner sidebar width
 * per docs/DESIGN_SPEC.md Section 3.3B.
 */
export function CategorySubScores( { categoryScores }: CategorySubScoresProps ) {
	return (
		<div
			className="wp-pulse-subscores"
			aria-label={ __( 'Category health scores', 'wp-pulse' ) }
		>
			{ CATEGORY_ORDER.map( ( category ) => {
				const value = clampScore( categoryScores[ category ] );
				const band = getScoreBand( value );
				return (
					<div
						key={ category }
						className="wp-pulse-subscore-tile"
						title={ `${ CATEGORY_LABELS[ category ] }: ${ value } / 100` }
					>
						<div className="wp-pulse-subscore-tile__header">
							<span className="wp-pulse-subscore-tile__name">
								{ CATEGORY_SHORT_LABELS[ category ] }
							</span>
							<span className="wp-pulse-subscore-tile__value wp-pulse-tabular">
								{ value }
							</span>
						</div>
						<div className="wp-pulse-subscore-tile__track" aria-hidden="true">
							<div
								className="wp-pulse-subscore-tile__fill"
								style={ {
									width: `${ value }%`,
									backgroundColor: band.strokeVar,
								} }
							/>
						</div>
					</div>
				);
			} ) }
		</div>
	);
}
