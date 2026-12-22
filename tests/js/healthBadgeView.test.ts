import {
	healthBadgeStoreConfig,
	type HealthBadgeContext,
} from '../../blocks/health-badge/view';
import {
	__getRegisteredStore,
	__setMockInteractivityContext,
	__setMockInteractivityElement,
} from './__mocks__/wp-interactivity';

describe( 'wp-pulse/health-badge Interactivity API store', () => {
	function createContext(
		overrides: Partial<HealthBadgeContext> = {}
	): HealthBadgeContext {
		return {
			isOpen: false,
			activeSeverity: 'all',
			counts: { all: 3, critical: 1, warning: 2, info: 0 },
			demoMode: true,
			...overrides,
		};
	}

	afterEach( () => {
		document.body.innerHTML = '';
		__setMockInteractivityElement( null );
	} );

	test( 'registers store under wp-pulse/health-badge namespace', () => {
		expect( __getRegisteredStore( 'wp-pulse/health-badge' ) ).toBe(
			healthBadgeStoreConfig
		);
	} );

	test( 'toggleDrawer flips context.isOpen', () => {
		const ctx = createContext( { isOpen: false } );
		__setMockInteractivityContext( ctx );

		healthBadgeStoreConfig.actions.toggleDrawer();
		expect( ctx.isOpen ).toBe( true );

		healthBadgeStoreConfig.actions.toggleDrawer();
		expect( ctx.isOpen ).toBe( false );
	} );

	test( 'setFilter updates activeSeverity and derived getters react accurately', () => {
		const ctx = createContext( { filterValue: 'critical', itemSeverity: 'critical' } );
		__setMockInteractivityContext( ctx );

		healthBadgeStoreConfig.actions.setFilter();
		expect( ctx.activeSeverity ).toBe( 'critical' );
		expect( healthBadgeStoreConfig.state.isFilterActive ).toBe( true );
		expect( healthBadgeStoreConfig.state.isIssueVisible ).toBe( true );
		expect( healthBadgeStoreConfig.state.hasVisibleIssues ).toBe( true );
		expect( healthBadgeStoreConfig.state.filterStatusText ).toBe(
			'Showing 1 critical issue.'
		);

		ctx.itemSeverity = 'warning';
		expect( healthBadgeStoreConfig.state.isIssueVisible ).toBe( false );

		ctx.filterValue = 'info';
		healthBadgeStoreConfig.actions.setFilter();
		expect( healthBadgeStoreConfig.state.hasVisibleIssues ).toBe( false );
		expect( healthBadgeStoreConfig.state.filterStatusText ).toBe(
			'No info issues found.'
		);
	} );

	test( 'Escape key and closeDrawer close drawer and return focus to toggle pill', () => {
		const section = document.createElement( 'section' );
		section.className = 'wp-block-wp-pulse-health-badge';
		const pill = document.createElement( 'button' );
		pill.className = 'wp-pulse-pill';
		const closeBtn = document.createElement( 'button' );
		closeBtn.className = 'wp-pulse-drawer__close-btn';
		section.appendChild( pill );
		section.appendChild( closeBtn );
		document.body.appendChild( section );

		const ctx = createContext( { isOpen: true } );
		__setMockInteractivityContext( ctx );
		__setMockInteractivityElement( closeBtn );

		const preventDefault = jest.fn();
		healthBadgeStoreConfig.actions.handleKeydown( {
			key: 'Escape',
			preventDefault,
		} as unknown as KeyboardEvent );

		expect( preventDefault ).toHaveBeenCalledTimes( 1 );
		expect( ctx.isOpen ).toBe( false );
		expect( pill.ownerDocument.activeElement ).toBe( pill );

		ctx.isOpen = true;
		closeBtn.focus();
		healthBadgeStoreConfig.actions.closeDrawer();
		expect( ctx.isOpen ).toBe( false );
		expect( pill.ownerDocument.activeElement ).toBe( pill );
	} );
} );
