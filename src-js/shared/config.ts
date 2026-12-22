import type { WpPulseRuntimeConfig } from './types';

const DEFAULT_CONFIG: WpPulseRuntimeConfig = {
	restRoot: '/wp-json/wp-pulse/v1',
	nonce: '',
	aiSupported: false,
	connectorsUrl: null,
	editPostBaseUrl: '/wp-admin/post.php',
	currentUserCanEditOthers: false,
	version: '1.0.0',
};

/**
 * Safely validates that a URL is either an http(s) URL or a relative path.
 * Blocks javascript: or data: URIs before rendering into href attributes.
 */
export function sanitizeNavigableUrl( url: string | null | undefined ): string | null {
	if ( typeof url !== 'string' ) {
		return null;
	}

	const trimmed = url.trim();
	if ( trimmed === '' ) {
		return null;
	}

	if ( trimmed.startsWith( '/' ) && ! trimmed.startsWith( '//' ) ) {
		return trimmed;
	}

	try {
		const parsed = new URL( trimmed );
		if ( parsed.protocol === 'http:' || parsed.protocol === 'https:' ) {
			return parsed.toString();
		}
	} catch {
		return null;
	}

	return null;
}

/**
 * Reads runtime configuration from window.wpPulseConfig with safe fallbacks.
 */
export function getWpPulseConfig(): WpPulseRuntimeConfig {
	const raw = typeof window !== 'undefined' ? window.wpPulseConfig : undefined;

	return {
		restRoot:
			typeof raw?.restRoot === 'string' && raw.restRoot.trim() !== ''
				? raw.restRoot.trim()
				: DEFAULT_CONFIG.restRoot,
		nonce: typeof raw?.nonce === 'string' ? raw.nonce : DEFAULT_CONFIG.nonce,
		aiSupported: Boolean( raw?.aiSupported ),
		connectorsUrl: sanitizeNavigableUrl( raw?.connectorsUrl ?? null ),
		editPostBaseUrl:
			sanitizeNavigableUrl( raw?.editPostBaseUrl ) ?? DEFAULT_CONFIG.editPostBaseUrl,
		currentUserCanEditOthers: Boolean( raw?.currentUserCanEditOthers ),
		version:
			typeof raw?.version === 'string' && raw.version.trim() !== ''
				? raw.version.trim()
				: DEFAULT_CONFIG.version,
	};
}

/**
 * Builds a Gutenberg edit link for a post and appends wp_pulse_open=1 so the
 * WP Pulse sidebar opens automatically on arrival.
 */
export function buildEditPostUrl( editUrl: string | null | undefined, postId: number ): string {
	const config = getWpPulseConfig();
	const candidate =
		sanitizeNavigableUrl( editUrl ) ??
		`${ config.editPostBaseUrl }?post=${ encodeURIComponent( String( postId ) ) }&action=edit`;

	try {
		const baseOrigin =
			typeof window !== 'undefined' && window.location?.origin
				? window.location.origin
				: 'http://localhost';
		const isRelative = candidate.startsWith( '/' );
		const parsed = new URL( candidate, baseOrigin );
		parsed.searchParams.set( 'wp_pulse_open', '1' );
		if ( isRelative ) {
			return `${ parsed.pathname }${ parsed.search }${ parsed.hash }`;
		}
		return parsed.toString();
	} catch {
		const separator = candidate.includes( '?' ) ? '&' : '?';
		return `${ candidate }${ separator }wp_pulse_open=1`;
	}
}
