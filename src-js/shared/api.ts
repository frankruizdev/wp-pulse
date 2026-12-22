import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { getWpPulseConfig } from './config';
import type {
	AuditReport,
	FixRequest,
	FixResponse,
	SiteSummaryQueryParams,
	SiteSummaryResponse,
	SuggestRequest,
	SuggestResponse,
	WpRestError,
} from './types';

const REST_PREFIX = '/wp-pulse/v1';

function buildHeaders(): Record<string, string> {
	const { nonce } = getWpPulseConfig();
	if ( nonce ) {
		return { 'X-WP-Nonce': nonce };
	}
	return {};
}

/**
 * Fetches the cached (or freshly computed) AuditReport for a post.
 * GET /wp-json/wp-pulse/v1/audit/{post_id}
 */
export async function fetchAuditReport( postId: number ): Promise<AuditReport> {
	return apiFetch<AuditReport>( {
		path: `${ REST_PREFIX }/audit/${ encodeURIComponent( String( postId ) ) }`,
		method: 'GET',
		headers: buildHeaders(),
	} );
}

/**
 * Forces a fresh audit run bypassing post-meta cache.
 * POST /wp-json/wp-pulse/v1/audit/{post_id}/run
 */
export async function runAudit( postId: number ): Promise<AuditReport> {
	return apiFetch<AuditReport>( {
		path: `${ REST_PREFIX }/audit/${ encodeURIComponent( String( postId ) ) }/run`,
		method: 'POST',
		data: {},
		headers: buildHeaders(),
	} );
}

/**
 * Applies a single allowlisted deterministic safe fix and returns the refreshed AuditReport.
 * POST /wp-json/wp-pulse/v1/audit/{post_id}/fix
 */
export async function applyFix(
	postId: number,
	request: FixRequest
): Promise<FixResponse> {
	return apiFetch<FixResponse>( {
		path: `${ REST_PREFIX }/audit/${ encodeURIComponent( String( postId ) ) }/fix`,
		method: 'POST',
		data: request,
		headers: buildHeaders(),
	} );
}

/**
 * Requests an editable draft suggestion (WP 7.0 Core AI Client or deterministic fallback).
 * Strictly read-only; never mutates post content.
 * POST /wp-json/wp-pulse/v1/audit/{post_id}/suggest
 */
export async function requestSuggestion(
	postId: number,
	request: SuggestRequest
): Promise<SuggestResponse> {
	return apiFetch<SuggestResponse>( {
		path: `${ REST_PREFIX }/audit/${ encodeURIComponent( String( postId ) ) }/suggest`,
		method: 'POST',
		data: request,
		headers: buildHeaders(),
	} );
}

/**
 * Fetches the bounded site-wide editorial health summary.
 * GET /wp-json/wp-pulse/v1/summary
 */
export async function fetchSiteSummary(
	params: SiteSummaryQueryParams = {}
): Promise<SiteSummaryResponse> {
	const query = new URLSearchParams();

	if ( typeof params.limit === 'number' ) {
		query.set( 'limit', String( params.limit ) );
	}
	if ( params.post_status ) {
		query.set( 'post_status', params.post_status );
	}
	if ( typeof params.worst_limit === 'number' ) {
		query.set( 'worst_limit', String( params.worst_limit ) );
	}
	if ( params.refresh ) {
		query.set( 'refresh', '1' );
	}

	const queryString = query.toString();
	const path = queryString
		? `${ REST_PREFIX }/summary?${ queryString }`
		: `${ REST_PREFIX }/summary`;

	return apiFetch<SiteSummaryResponse>( {
		path,
		method: 'GET',
		headers: buildHeaders(),
	} );
}

interface WpRestPostContentRecord {
	content?: {
		raw?: string;
	};
}

/**
 * Fetches the authoritative raw post_content from WordPress Core REST API
 * after a server-side content fix (such as add-link-noopener) so Gutenberg's
 * clean editor state stays synchronized with the database.
 */
export async function fetchPostRawContent(
	postId: number,
	restBase: string = 'posts'
): Promise<string | null> {
	const safeRestBase = restBase.replace( /[^a-zA-Z0-9_-]/g, '' ) || 'posts';
	const record = await apiFetch<WpRestPostContentRecord>( {
		path: `/wp/v2/${ safeRestBase }/${ encodeURIComponent( String( postId ) ) }?context=edit`,
		method: 'GET',
		headers: buildHeaders(),
	} );

	return typeof record?.content?.raw === 'string' ? record.content.raw : null;
}

/**
 * Extracts a safe, user-facing error message from a WP REST error without
 * exposing internal stack traces or unexpected objects.
 */
export function getApiErrorMessage( error: unknown, fallbackMessage: string ): string {
	if ( error && typeof error === 'object' ) {
		const restError = error as WpRestError;

		if ( restError.code === 'wp_pulse_rate_limited' ) {
			return __(
				'Too many suggestion requests. Please wait a moment and try again.',
				'wp-pulse'
			);
		}
		if ( restError.code === 'wp_pulse_forbidden' ) {
			return __(
				'You do not have permission to perform this action on this post.',
				'wp-pulse'
			);
		}
		if ( restError.code === 'rest_not_logged_in' ) {
			return __(
				'Your session has expired. Please refresh the page and sign in again.',
				'wp-pulse'
			);
		}
		if ( restError.code === 'wp_pulse_fix_target_not_found' ) {
			return __(
				'The target element could not be located in the saved post content. Save the post and re-scan.',
				'wp-pulse'
			);
		}
		if ( typeof restError.message === 'string' && restError.message.trim() !== '' ) {
			return restError.message.trim();
		}
	}

	return fallbackMessage;
}
