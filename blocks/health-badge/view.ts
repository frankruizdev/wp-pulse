import { getContext, getElement, store } from '@wordpress/interactivity';

export type SeverityFilter = 'all' | 'critical' | 'warning' | 'info';

export interface HealthBadgeContext {
	isOpen: boolean;
	activeSeverity: SeverityFilter;
	counts: Record<SeverityFilter, number>;
	demoMode: boolean;
	filterValue?: SeverityFilter;
	itemSeverity?: Exclude<SeverityFilter, 'all'>;
}

const VALID_FILTERS: readonly SeverityFilter[] = [
	'all',
	'critical',
	'warning',
	'info',
];

function isValidFilter( value: unknown ): value is SeverityFilter {
	return (
		typeof value === 'string' &&
		( VALID_FILTERS as readonly string[] ).includes( value )
	);
}

function focusTriggerPill( elementRef: HTMLElement | null ): void {
	if ( ! elementRef ) {
		return;
	}
	const root = elementRef.closest( '.wp-block-wp-pulse-health-badge' );
	const trigger = root?.querySelector<HTMLButtonElement>( '.wp-pulse-pill' );
	trigger?.focus();
}

export const healthBadgeStoreConfig = {
	state: {
		get isFilterActive(): boolean {
			const context = getContext<HealthBadgeContext>();
			return context.activeSeverity === context.filterValue;
		},
		get isIssueVisible(): boolean {
			const context = getContext<HealthBadgeContext>();
			if ( context.activeSeverity === 'all' ) {
				return true;
			}
			return context.activeSeverity === context.itemSeverity;
		},
		get hasVisibleIssues(): boolean {
			const context = getContext<HealthBadgeContext>();
			const count = context.counts?.[ context.activeSeverity ] ?? 0;
			return count > 0;
		},
		get filterStatusText(): string {
			const context = getContext<HealthBadgeContext>();
			const severity = context.activeSeverity;
			const count = context.counts?.[ severity ] ?? 0;
			const noun = count === 1 ? 'issue' : 'issues';

			if ( severity === 'all' ) {
				return `Showing ${ count } total ${ noun }.`;
			}
			if ( count === 0 ) {
				return `No ${ severity } issues found.`;
			}
			return `Showing ${ count } ${ severity } ${ noun }.`;
		},
	},
	actions: {
		toggleDrawer(): void {
			const context = getContext<HealthBadgeContext>();
			context.isOpen = ! context.isOpen;
		},
		closeDrawer(): void {
			const context = getContext<HealthBadgeContext>();
			context.isOpen = false;
			const { ref } = getElement();
			focusTriggerPill( ref );
		},
		setFilter(): void {
			const context = getContext<HealthBadgeContext>();
			if ( isValidFilter( context.filterValue ) ) {
				context.activeSeverity = context.filterValue;
			}
		},
		handleKeydown( event: KeyboardEvent ): void {
			const context = getContext<HealthBadgeContext>();
			if ( event.key === 'Escape' && context.isOpen ) {
				event.preventDefault();
				context.isOpen = false;
				const { ref } = getElement();
				focusTriggerPill( ref );
			}
		},
	},
};

store( 'wp-pulse/health-badge', healthBadgeStoreConfig );
