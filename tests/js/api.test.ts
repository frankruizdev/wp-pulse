import {
	applyFix,
	fetchAuditReport,
	fetchSiteSummary,
	getApiErrorMessage,
	requestSuggestion,
	runAudit,
} from '../../src-js/shared/api';
import { buildEditPostUrl, getWpPulseConfig } from '../../src-js/shared/config';
import apiFetch from './__mocks__/wp-api-fetch';

describe( 'WP Pulse REST API client & config', () => {
	beforeEach( () => {
		apiFetch.mockReset();
		window.wpPulseConfig = {
			restRoot: '/wp-json/wp-pulse/v1',
			nonce: 'test-nonce-123',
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

	test( 'fetchAuditReport calls GET /wp-pulse/v1/audit/{post_id}', async () => {
		apiFetch.mockResolvedValueOnce( { post_id: 42, score: 88 } );
		const result = await fetchAuditReport( 42 );

		expect( result.score ).toBe( 88 );
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/wp-pulse/v1/audit/42',
			method: 'GET',
			headers: { 'X-WP-Nonce': 'test-nonce-123' },
		} );
	} );

	test( 'runAudit calls POST /wp-pulse/v1/audit/{post_id}/run', async () => {
		apiFetch.mockResolvedValueOnce( { post_id: 42, cached: false, score: 90 } );
		const result = await runAudit( 42 );

		expect( result.cached ).toBe( false );
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/wp-pulse/v1/audit/42/run',
			method: 'POST',
			data: {},
			headers: { 'X-WP-Nonce': 'test-nonce-123' },
		} );
	} );

	test( 'applyFix sends canonical kebab-case fix_type payloads', async () => {
		apiFetch.mockResolvedValueOnce( {
			post_id: 42,
			fix_type: 'add-link-noopener',
			changed: true,
		} );

		await applyFix( 42, {
			fix_type: 'add-link-noopener',
			payload: { target_href: 'https://developer.wordpress.org/' },
		} );

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/wp-pulse/v1/audit/42/fix',
			method: 'POST',
			data: {
				fix_type: 'add-link-noopener',
				payload: { target_href: 'https://developer.wordpress.org/' },
			},
			headers: { 'X-WP-Nonce': 'test-nonce-123' },
		} );
	} );

	test( 'requestSuggestion sends canonical kebab-case suggestion_type payloads', async () => {
		apiFetch.mockResolvedValueOnce( {
			post_id: 42,
			suggestion_type: 'set-image-alt',
			source: 'deterministic-fallback',
		} );

		await requestSuggestion( 42, {
			suggestion_type: 'set-image-alt',
			target: { block_index: 2, attachment_id: 108 },
		} );

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/wp-pulse/v1/audit/42/suggest',
			method: 'POST',
			data: {
				suggestion_type: 'set-image-alt',
				target: { block_index: 2, attachment_id: 108 },
			},
			headers: { 'X-WP-Nonce': 'test-nonce-123' },
		} );
	} );

	test( 'fetchSiteSummary builds bounded query string including refresh flag', async () => {
		apiFetch.mockResolvedValueOnce( { posts_evaluated: 10, average_score: 82 } );

		await fetchSiteSummary( {
			limit: 50,
			post_status: 'any',
			worst_limit: 25,
			refresh: true,
		} );

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/wp-pulse/v1/summary?limit=50&post_status=any&worst_limit=25&refresh=1',
			method: 'GET',
			headers: { 'X-WP-Nonce': 'test-nonce-123' },
		} );
	} );

	test( 'getApiErrorMessage maps known REST codes to safe user copy', () => {
		expect(
			getApiErrorMessage( { code: 'wp_pulse_rate_limited' }, 'Fallback' )
		).toMatch( /Too many suggestion requests/i );
		expect(
			getApiErrorMessage( { code: 'wp_pulse_forbidden' }, 'Fallback' )
		).toMatch( /do not have permission/i );
		expect( getApiErrorMessage( null, 'Generic error' ) ).toBe( 'Generic error' );
	} );

	test( 'getWpPulseConfig falls back safely and rejects javascript: URLs', () => {
		window.wpPulseConfig = {
			connectorsUrl: 'javascript:alert(1)',
		};

		const cfg = getWpPulseConfig();
		expect( cfg.connectorsUrl ).toBeNull();
		expect( cfg.restRoot ).toBe( '/wp-json/wp-pulse/v1' );
		expect( buildEditPostUrl( 'https://example.com/wp-admin/post.php?post=19&action=edit', 19 ) ).toBe(
			'https://example.com/wp-admin/post.php?post=19&action=edit&wp_pulse_open=1'
		);
	} );
} );
