import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { DashboardApp } from '../../src-js/admin/components/DashboardApp';
import type { SiteSummaryResponse } from '../../src-js/shared/types';
import apiFetch from './__mocks__/wp-api-fetch';

const sampleSummary: SiteSummaryResponse = {
	generated_at: '2026-04-15T14:20:00+00:00',
	cached: true,
	ai_connector_available: false,
	sample_limit: 50,
	posts_evaluated: 12,
	posts_unaudited: 0,
	healthy_posts_count: 9,
	published_count: 10,
	draft_count: 2,
	critical_posts_count: 2,
	average_score: 68.7,
	grade: 'needs-improvement',
	category_averages: {
		accessibility: 62.5,
		seo: 74.0,
		performance: 91.0,
		editorial: 77.0,
	},
	issue_totals: {
		critical: 2,
		warning: 6,
		info: 2,
		total: 10,
	},
	top_rules: [
		{
			rule: 'missing-image-alt',
			count: 3,
			severity: 'critical',
			critical_count: 2,
		},
		{
			rule: 'meta-completeness',
			count: 4,
			severity: 'warning',
			critical_count: 0,
		},
		{
			rule: 'link-hygiene',
			count: 3,
			severity: 'warning',
			critical_count: 0,
		},
	],
	worst_posts: [
		{
			post_id: 19,
			post_title: 'Launch Recap',
			post_type: 'post',
			post_status: 'draft',
			edit_url: 'https://example.com/wp-admin/post.php?post=19&action=edit',
			score: 42,
			grade: 'poor',
			issue_counts: { critical: 2, warning: 3, info: 0, total: 5 },
			audited_at: '2026-04-15T14:19:58+00:00',
			top_rule: 'missing-image-alt',
		},
		{
			post_id: 20,
			post_title: 'Enterprise Multisite Migration Guide',
			post_type: 'post',
			post_status: 'publish',
			edit_url: 'https://example.com/wp-admin/post.php?post=20&action=edit',
			score: 64,
			grade: 'needs-improvement',
			issue_counts: { critical: 1, warning: 2, info: 2, total: 5 },
			audited_at: '2026-04-15T14:18:00+00:00',
			top_rule: 'link-hygiene',
		},
		{
			post_id: 21,
			post_title: 'Shipping Accessible Block Themes',
			post_type: 'post',
			post_status: 'publish',
			edit_url: 'https://example.com/wp-admin/post.php?post=21&action=edit',
			score: 100,
			grade: 'good',
			issue_counts: { critical: 0, warning: 0, info: 0, total: 0 },
			audited_at: '2026-04-15T14:15:00+00:00',
		},
	],
};

describe( 'WP Admin DashboardApp', () => {
	beforeEach( () => {
		apiFetch.mockReset();
		window.wpPulseConfig = {
			restRoot: '/wp-json/wp-pulse/v1',
			nonce: 'admin-nonce',
			aiSupported: false,
			connectorsUrl: 'https://example.com/wp-admin/options-connectors.php',
			editPostBaseUrl: 'https://example.com/wp-admin/post.php',
			currentUserCanEditOthers: true,
			version: '1.0.0',
		};
	} );

	afterEach( () => {
		delete window.wpPulseConfig;
	} );

	test( 'renders KPI strip with full-sample counts, exact category critical_count, no duplicate .wrap, and Edit in Gutenberg links', async () => {
		apiFetch.mockResolvedValueOnce( sampleSummary );

		const { container } = render( <DashboardApp /> );

		await waitFor( () => {
			expect(
				screen.getByText( 'Category Health Breakdown' )
			).toBeInTheDocument();
		} );

		// QA-012: Inner root must not duplicate WP Admin's outer .wrap container.
		const dashboardRoot = container.querySelector( '.wp-pulse-dashboard' );
		expect( dashboardRoot ).not.toBeNull();
		expect( dashboardRoot ).not.toHaveClass( 'wrap' );

		// QA-010 / SEO #1: Uses exact critical_count (2) instead of total rule count (3),
		// and uses full-sample KPI counts (10 Published · 2 Drafts, 75% / 9 of 12 audited posts).
		expect( screen.getByText( '3 issues (2 critical)' ) ).toBeInTheDocument();
		expect( screen.getByText( '10 Published · 2 Drafts' ) ).toBeInTheDocument();
		expect( screen.getByText( '75%' ) ).toBeInTheDocument();
		expect( screen.getByText( '9 of 12 audited posts' ) ).toBeInTheDocument();

		expect( screen.getByText( 'Deterministic Mode' ) ).toBeInTheDocument();
		expect(
			screen.getByRole( 'link', { name: 'Configure Connectors' } )
		).toHaveAttribute(
			'href',
			'https://example.com/wp-admin/options-connectors.php'
		);

		const progressBars = screen.getAllByRole( 'progressbar' );
		expect( progressBars ).toHaveLength( 4 );
		expect( progressBars[ 0 ] ).toHaveAttribute( 'aria-valuenow', '63' );

		const editLinks = screen.getAllByRole( 'link', {
			name: 'Edit in Gutenberg',
		} );
		expect( editLinks ).toHaveLength( 3 );
		expect( editLinks[ 0 ] ).toHaveAttribute(
			'href',
			'https://example.com/wp-admin/post.php?post=19&action=edit&wp_pulse_open=1'
		);
	} );

	test( 'filters posts by score band and search input, and refreshes summary on click', async () => {
		apiFetch
			.mockResolvedValueOnce( sampleSummary )
			.mockResolvedValueOnce( {
				...sampleSummary,
				ai_connector_available: true,
			} );

		render( <DashboardApp /> );

		await waitFor( () => {
			expect( screen.getByText( 'Launch Recap' ) ).toBeInTheDocument();
		} );

		// Filter to Critical (<50) posts only.
		fireEvent.click(
			screen.getByRole( 'button', { name: 'Critical (<50) (1)' } )
		);
		expect( screen.getByText( 'Launch Recap' ) ).toBeInTheDocument();
		expect(
			screen.queryByText( 'Shipping Accessible Block Themes' )
		).not.toBeInTheDocument();

		// Search for non-matching term -> empty state -> reset filters.
		const searchInput = screen.getByRole( 'searchbox', {
			name: 'Filter posts by title',
		} );
		fireEvent.change( searchInput, { target: { value: 'nonexistent' } } );
		expect(
			screen.getByText( 'No posts match your current filters.' )
		).toBeInTheDocument();

		fireEvent.click( screen.getByRole( 'button', { name: 'Reset filters' } ) );
		expect(
			screen.getByText( 'Shipping Accessible Block Themes' )
		).toBeInTheDocument();

		// Manual Refresh triggers refresh=1 and updates AI status badge.
		fireEvent.click(
			screen.getByRole( 'button', { name: 'Refresh Summary' } )
		);
		await waitFor( () => {
			expect( screen.getByText( 'AI Connector Active' ) ).toBeInTheDocument();
		} );
		expect( apiFetch ).toHaveBeenLastCalledWith( {
			path: '/wp-pulse/v1/summary?limit=50&post_status=any&worst_limit=25&refresh=1',
			method: 'GET',
			headers: { 'X-WP-Nonce': 'admin-nonce' },
		} );
	} );

	test( 'shows error notice with Retry button when summary fetch fails', async () => {
		apiFetch.mockRejectedValueOnce( {
			code: 'wp_pulse_forbidden',
			message: 'Forbidden',
		} );

		render( <DashboardApp /> );

		await waitFor( () => {
			expect( screen.getByRole( 'alert' ) ).toHaveTextContent(
				/do not have permission/i
			);
		} );
		expect( screen.getByRole( 'button', { name: 'Retry' } ) ).toBeInTheDocument();
	} );
} );
