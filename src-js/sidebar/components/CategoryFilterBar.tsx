import { __, sprintf } from '@wordpress/i18n';
import { CATEGORY_LABELS, CATEGORY_ORDER } from '../../shared/formatters';
import type { AuditIssue, RuleCategory } from '../../shared/types';

export type CategoryFilterValue = 'all' | RuleCategory;

export interface CategoryFilterBarProps {
	issues: AuditIssue[];
	activeCategory: CategoryFilterValue;
	onSelectCategory: ( category: CategoryFilterValue, matchingCount: number ) => void;
}

export function CategoryFilterBar( {
	issues,
	activeCategory,
	onSelectCategory,
}: CategoryFilterBarProps ) {
	const counts: Record<CategoryFilterValue, number> = {
		all: issues.length,
		accessibility: 0,
		seo: 0,
		performance: 0,
		editorial: 0,
	};

	for ( const issue of issues ) {
		if ( issue.category in counts ) {
			counts[ issue.category ] += 1;
		}
	}

	const options: Array<{ key: CategoryFilterValue; label: string }> = [
		{ key: 'all', label: __( 'All', 'wp-pulse' ) },
		...CATEGORY_ORDER.map( ( category ) => ( {
			key: category as CategoryFilterValue,
			label: CATEGORY_LABELS[ category ],
		} ) ),
	];

	return (
		<div
			role="group"
			aria-label={ __( 'Filter issues by category', 'wp-pulse' ) }
			className="wp-pulse-filter-bar"
		>
			{ options.map( ( option ) => {
				const count = counts[ option.key ];
				const isActive = activeCategory === option.key;

				return (
					<button
						key={ option.key }
						type="button"
						className={ `wp-pulse-filter-pill${ isActive ? ' is-active' : '' }` }
						aria-pressed={ isActive }
						onClick={ () => onSelectCategory( option.key, count ) }
					>
						{ sprintf( '%1$s (%2$d)', option.label, count ) }
					</button>
				);
			} ) }
		</div>
	);
}
