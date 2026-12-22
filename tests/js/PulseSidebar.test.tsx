import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { AuditReport, FixResponse, SuggestResponse } from '../../src-js/shared/types';
import { PulseSidebar } from '../../src-js/sidebar/components/PulseSidebar';
import { speak } from './__mocks__/wp-a11y';
import apiFetch from './__mocks__/wp-api-fetch';
import {
	__resetWordPressDataMocks,
	__setMockDispatchers,
	__setMockStores,
} from './__mocks__/wp-data';

const sampleReport: AuditReport = {
	post_id: 42,
	post_title: 'Launching Our New Design System',
	post_type: 'post',
	post_status: 'draft',
	schema_version: '1.0.0',
	content_hash: 'a'.repeat( 64 ),
	audited_at: '2026-04-15T14:22:10+00:00',
	cached: true,
	engine_duration_ms: 4.18,
	score: 72,
	grade: 'needs-improvement',
	category_scores: {
		accessibility: 65,
		seo: 80,
		performance: 90,
		editorial: 75,
	},
	issue_counts: {
		critical: 1,
		warning: 1,
		info: 0,
		total: 2,
	},
	issues: [
		{
			id: '9f1c2e7b4a10',
			rule: 'missing-image-alt',
			category: 'accessibility',
			severity: 'critical',
			message: 'Image in block #2 is missing descriptive alt text.',
			recommendation: 'Add concise alt text (<= 125 characters).',
			fixable: true,
			fix_type: 'set-image-alt',
			suggestible: true,
			suggestion_type: 'set-image-alt',
			target: {
				block_index: 1,
				block_name: 'core/image',
				selector: "img[src*='chart.png']",
				attachment_id: 108,
				snippet: '<img src="chart.png" alt="" />',
			},
		},
		{
			id: 'e104b9c23f6a',
			rule: 'link-hygiene',
			category: 'editorial',
			severity: 'warning',
			message: 'External link opens in a new tab without rel="noopener".',
			recommendation: 'Add rel="noopener noreferrer" to prevent tabnabbing.',
			fixable: true,
			fix_type: 'add-link-noopener',
			suggestible: false,
			suggestion_type: null,
			target: {
				block_index: 0,
				block_name: 'core/paragraph',
				selector: "a[href='https://developer.wordpress.org/']",
				attachment_id: null,
				snippet: null,
			},
		},
	],
};

describe( 'PulseSidebar', () => {
	const selectBlockMock = jest.fn();
	const updateBlockAttributesMock = jest.fn();
	const editPostMock = jest.fn();
	const invalidateResolutionMock = jest.fn();

	beforeEach( () => {
		apiFetch.mockReset();
		speak.mockReset();
		selectBlockMock.mockReset();
		updateBlockAttributesMock.mockReset();
		editPostMock.mockReset();
		invalidateResolutionMock.mockReset();
		__resetWordPressDataMocks();

		window.wpPulseConfig = {
			restRoot: '/wp-json/wp-pulse/v1',
			nonce: 'nonce-abc',
			aiSupported: false,
			connectorsUrl: 'https://example.com/wp-admin/options-connectors.php',
			editPostBaseUrl: 'https://example.com/wp-admin/post.php',
			currentUserCanEditOthers: true,
			version: '1.0.0',
		};

		__setMockStores( {
			'core/editor': {
				getCurrentPostId: () => 42,
				getCurrentPostType: () => 'post',
				isEditedPostDirty: () => false,
				isSavingPost: () => false,
				isAutosavingPost: () => false,
			},
			core: {
				getPostType: () => ( { rest_base: 'posts' } ),
			},
			'core/block-editor': {
				getBlocks: () => [
					{
						clientId: 'blk-para-0',
						name: 'core/paragraph',
						attributes: {},
						innerBlocks: [],
					},
					{
						clientId: 'blk-img-1',
						name: 'core/image',
						attributes: { id: 108 },
						innerBlocks: [],
					},
				],
			},
		} );

		__setMockDispatchers( {
			'core/block-editor': {
				selectBlock: selectBlockMock,
				updateBlockAttributes: updateBlockAttributesMock,
			},
			'core/editor': {
				editPost: editPostMock,
			},
			core: {
				invalidateResolution: invalidateResolutionMock,
			},
		} );
	} );

	afterEach( () => {
		delete window.wpPulseConfig;
	} );

	test( 'renders health score ring, category sub-scores, filter pills, and selects live block', async () => {
		apiFetch.mockResolvedValueOnce( sampleReport );

		render( <PulseSidebar /> );

		await waitFor( () => {
			expect(
				screen.getByText( /Editorial health score: 72 out of 100, Needs Attention/i )
			).toBeInTheDocument();
		} );

		expect( screen.getByRole( 'button', { name: 'All (2)' } ) ).toHaveAttribute(
			'aria-pressed',
			'true'
		);
		expect(
			screen.getByRole( 'button', { name: 'Accessibility (1)' } )
		).toBeInTheDocument();

		const selectBtn = screen.getByRole( 'button', {
			name: /Select block in editor/i,
		} );
		fireEvent.click( selectBtn );
		expect( selectBlockMock ).toHaveBeenCalledWith( 'blk-img-1' );
	} );

	test( 'renders Deterministic Fallback suggestion draft card and applies confirmed fix', async () => {
		const suggestResponse: SuggestResponse = {
			post_id: 42,
			suggestion_type: 'set-image-alt',
			source: 'deterministic-fallback',
			fallback_reason: 'no_connector_configured',
			suggestion: 'Architecture diagram of design tokens.',
			rationale: 'Derived from attachment filename.',
			character_count: 38,
			requires_confirmation: true,
			apply_fix_payload: {
				fix_type: 'set-image-alt',
				payload: {
					alt: 'Architecture diagram of design tokens.',
					block_index: 1,
					attachment_id: 108,
					sync_media_library: false,
				},
			},
		};

		const refreshedReport: AuditReport = {
			...sampleReport,
			score: 88,
			grade: 'good',
			issue_counts: { critical: 0, warning: 1, info: 0, total: 1 },
			issues: [ sampleReport.issues[ 1 ] ],
		};

		const fixResponse: FixResponse = {
			post_id: 42,
			fix_type: 'set-image-alt',
			changed: true,
			changes_applied: 1,
			summary: 'Updated image alt text.',
			report: refreshedReport,
		};

		apiFetch
			.mockResolvedValueOnce( sampleReport )
			.mockResolvedValueOnce( suggestResponse )
			.mockResolvedValueOnce( fixResponse );

		render( <PulseSidebar /> );

		await waitFor( () => {
			expect(
				screen.getByRole( 'button', { name: /Suggest Fix/i } )
			).toBeInTheDocument();
		} );

		fireEvent.click( screen.getByRole( 'button', { name: /Suggest Fix/i } ) );

		await waitFor( () => {
			expect( screen.getByText( 'Deterministic Fallback' ) ).toBeInTheDocument();
		} );

		const connectorsLink = screen.getByRole( 'link', {
			name: /Settings → Connectors/i,
		} );
		expect( connectorsLink ).toHaveAttribute(
			'href',
			'https://example.com/wp-admin/options-connectors.php'
		);

		const textarea = screen.getByLabelText( 'Draft alt text' );
		fireEvent.change( textarea, {
			target: { value: 'Refined design tokens architecture chart.' },
		} );
		expect( screen.getByText( '41 / 125' ) ).toBeInTheDocument();

		fireEvent.click( screen.getByRole( 'button', { name: 'Apply Fix' } ) );

		await waitFor( () => {
			expect(
				screen.getByText( /Fix applied\. Score updated to 88\./i )
			).toBeInTheDocument();
		} );

		expect( updateBlockAttributesMock ).toHaveBeenCalledWith( 'blk-img-1', {
			alt: 'Refined design tokens architecture chart.',
		} );
		expect( speak ).toHaveBeenCalledWith(
			expect.stringMatching( /Health score updated to 88 out of 100/i ),
			'polite'
		);
	} );

	test( 'renders distinct AI Connector badge when WP 7.0 AI Client responds', async () => {
		const aiSuggestResponse: SuggestResponse = {
			post_id: 42,
			suggestion_type: 'set-image-alt',
			source: 'ai-connector',
			fallback_reason: null,
			suggestion: 'Layered chart comparing primitive and semantic tokens.',
			rationale: 'Summarizes surrounding section.',
			character_count: 54,
			requires_confirmation: true,
			apply_fix_payload: {
				fix_type: 'set-image-alt',
				payload: {
					alt: 'Layered chart comparing primitive and semantic tokens.',
					block_index: 1,
					attachment_id: 108,
					sync_media_library: false,
				},
			},
		};

		apiFetch
			.mockResolvedValueOnce( sampleReport )
			.mockResolvedValueOnce( aiSuggestResponse );

		render( <PulseSidebar /> );

		await waitFor( () => {
			expect(
				screen.getByRole( 'button', { name: /Suggest Fix/i } )
			).toBeInTheDocument();
		} );

		fireEvent.click( screen.getByRole( 'button', { name: /Suggest Fix/i } ) );

		await waitFor( () => {
			expect( screen.getByText( 'AI Connector' ) ).toBeInTheDocument();
		} );
		expect(
			screen.queryByText( 'Deterministic Fallback' )
		).not.toBeInTheDocument();
	} );

	test( 'applies deterministic one-click add-link-noopener fix and syncs clean editor content', async () => {
		const updatedReport: AuditReport = {
			...sampleReport,
			score: 79,
			issues: [ sampleReport.issues[ 0 ] ],
			issue_counts: { critical: 1, warning: 0, info: 0, total: 1 },
		};

		const syncedHtml =
			'<!-- wp:paragraph --><p><a href="https://developer.wordpress.org/" target="_blank" rel="noopener noreferrer">Docs</a></p><!-- /wp:paragraph -->';

		apiFetch
			.mockResolvedValueOnce( sampleReport )
			.mockResolvedValueOnce( {
				post_id: 42,
				fix_type: 'add-link-noopener',
				changed: true,
				changes_applied: 1,
				summary: 'Added rel="noopener noreferrer".',
				report: updatedReport,
			} )
			.mockResolvedValueOnce( {
				content: { raw: syncedHtml },
			} );

		render( <PulseSidebar /> );

		await waitFor( () => {
			expect(
				screen.getByText( /External link opens in a new tab/i )
			).toBeInTheDocument();
		} );

		// Expand second card (collapsed by default).
		fireEvent.click(
			screen.getByRole( 'button', {
				name: /External link opens in a new tab/i,
			} )
		);

		fireEvent.click( screen.getByRole( 'button', { name: 'Apply Fix' } ) );

		await waitFor( () => {
			expect( editPostMock ).toHaveBeenCalledWith( {
				content: syncedHtml,
			} );
		} );

		expect( apiFetch ).toHaveBeenNthCalledWith( 2, {
			path: '/wp-pulse/v1/audit/42/fix',
			method: 'POST',
			data: {
				fix_type: 'add-link-noopener',
				payload: { target_href: 'https://developer.wordpress.org/' },
			},
			headers: { 'X-WP-Nonce': 'nonce-abc' },
		} );
		expect( invalidateResolutionMock ).toHaveBeenCalledWith(
			'getEntityRecord',
			[ 'postType', 'post', 42 ]
		);
	} );

	test( 'warns instead of overwriting unsaved editor edits after add-link-noopener fix', async () => {
		__setMockStores( {
			'core/editor': {
				getCurrentPostId: () => 42,
				getCurrentPostType: () => 'post',
				isEditedPostDirty: () => true,
				isSavingPost: () => false,
				isAutosavingPost: () => false,
			},
			core: {
				getPostType: () => ( { rest_base: 'posts' } ),
			},
			'core/block-editor': {
				getBlocks: () => [],
			},
		} );

		apiFetch
			.mockResolvedValueOnce( sampleReport )
			.mockResolvedValueOnce( {
				post_id: 42,
				fix_type: 'add-link-noopener',
				changed: true,
				changes_applied: 1,
				summary: 'Added rel="noopener noreferrer".',
				report: {
					...sampleReport,
					score: 79,
					issues: [ sampleReport.issues[ 0 ] ],
				},
			} );

		render( <PulseSidebar /> );

		await waitFor( () => {
			expect(
				screen.getByText( /External link opens in a new tab/i )
			).toBeInTheDocument();
		} );

		fireEvent.click(
			screen.getByRole( 'button', {
				name: /External link opens in a new tab/i,
			} )
		);
		fireEvent.click( screen.getByRole( 'button', { name: 'Apply Fix' } ) );

		await waitFor( () => {
			expect(
				screen.getByText( /unsaved local edits in the editor/i )
			).toBeInTheDocument();
		} );
		expect( editPostMock ).not.toHaveBeenCalled();
	} );

	test( 'renders 100% healthy empty state and escapes untrusted script strings safely', async () => {
		const healthyReport: AuditReport = {
			...sampleReport,
			score: 100,
			grade: 'good',
			category_scores: {
				accessibility: 100,
				seo: 100,
				performance: 100,
				editorial: 100,
			},
			issue_counts: { critical: 0, warning: 0, info: 0, total: 0 },
			issues: [],
		};

		apiFetch.mockResolvedValueOnce( healthyReport );
		const { unmount } = render( <PulseSidebar /> );

		await waitFor( () => {
			expect(
				screen.getByRole( 'heading', { name: 'All checks passed' } )
			).toBeInTheDocument();
		} );

		unmount();

		const xssReport: AuditReport = {
			...sampleReport,
			issues: [
				{
					...sampleReport.issues[ 0 ],
					message: '<script>alert(1)</script> Image missing alt',
				},
			],
		};
		apiFetch.mockResolvedValueOnce( xssReport );

		const { container } = render( <PulseSidebar /> );
		await waitFor( () => {
			expect(
				screen.getByText( '<script>alert(1)</script> Image missing alt' )
			).toBeInTheDocument();
		} );
		expect( container.querySelector( 'script' ) ).toBeNull();
	} );
} );
