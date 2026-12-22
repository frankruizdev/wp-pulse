import { __, _n, sprintf } from '@wordpress/i18n';
import type { IssueCounts, IssueSeverity, RuleCategory } from './types';

export type ScoreBandKey = 'healthy' | 'warning' | 'critical';

export interface ScoreBandMeta {
	key: ScoreBandKey;
	label: string;
	strokeVar: string;
	textVar: string;
	bgVar: string;
	borderVar: string;
}

export const CATEGORY_ORDER: readonly RuleCategory[] = [
	'accessibility',
	'seo',
	'performance',
	'editorial',
] as const;

export const CATEGORY_LABELS: Record<RuleCategory, string> = {
	accessibility: __( 'Accessibility', 'wp-pulse' ),
	seo: __( 'SEO', 'wp-pulse' ),
	performance: __( 'Performance', 'wp-pulse' ),
	editorial: __( 'Editorial', 'wp-pulse' ),
};

export const CATEGORY_SHORT_LABELS: Record<RuleCategory, string> = {
	accessibility: __( 'A11y', 'wp-pulse' ),
	seo: __( 'SEO', 'wp-pulse' ),
	performance: __( 'Perf', 'wp-pulse' ),
	editorial: __( 'Editorial', 'wp-pulse' ),
};

export const RULE_CATEGORY_MAP: Record<string, RuleCategory> = {
	'missing-image-alt': 'accessibility',
	'heading-hierarchy': 'accessibility',
	'meta-completeness': 'seo',
	'block-payload-budget': 'performance',
	'link-hygiene': 'editorial',
	'readability-structure': 'editorial',
};

export const SEVERITY_LABELS: Record<IssueSeverity, string> = {
	critical: __( 'Critical', 'wp-pulse' ),
	warning: __( 'Warning', 'wp-pulse' ),
	info: __( 'Info', 'wp-pulse' ),
};

export function clampScore( score: number ): number {
	if ( ! Number.isFinite( score ) ) {
		return 0;
	}
	return Math.max( 0, Math.min( 100, Math.round( score ) ) );
}

/**
 * Maps numeric health score (0-100) to WCAG-verified visual band tokens
 * per docs/DESIGN_SPEC.md Section 2.2.
 */
export function getScoreBand( score: number ): ScoreBandMeta {
	const safe = clampScore( score );

	if ( safe >= 80 ) {
		return {
			key: 'healthy',
			label: __( 'Healthy', 'wp-pulse' ),
			strokeVar: 'var(--wp-pulse-healthy-stroke)',
			textVar: 'var(--wp-pulse-healthy-text)',
			bgVar: 'var(--wp-pulse-healthy-bg)',
			borderVar: 'var(--wp-pulse-healthy-border)',
		};
	}

	if ( safe >= 50 ) {
		return {
			key: 'warning',
			label: __( 'Needs Attention', 'wp-pulse' ),
			strokeVar: 'var(--wp-pulse-warning-stroke)',
			textVar: 'var(--wp-pulse-warning-text)',
			bgVar: 'var(--wp-pulse-warning-bg)',
			borderVar: 'var(--wp-pulse-warning-border)',
		};
	}

	return {
		key: 'critical',
		label: __( 'Action Required', 'wp-pulse' ),
		strokeVar: 'var(--wp-pulse-critical-stroke)',
		textVar: 'var(--wp-pulse-critical-text)',
		bgVar: 'var(--wp-pulse-critical-bg)',
		borderVar: 'var(--wp-pulse-critical-border)',
	};
}

export function formatIssueSummary( counts: IssueCounts ): string {
	const parts: string[] = [];

	if ( counts.critical > 0 ) {
		parts.push(
			sprintf(
				/* translators: %d: critical issue count */
				__( '%d Critical', 'wp-pulse' ),
				counts.critical
			)
		);
	}
	if ( counts.warning > 0 ) {
		parts.push(
			sprintf(
				/* translators: %d: warning issue count */
				_n( '%d Warning', '%d Warnings', counts.warning, 'wp-pulse' ),
				counts.warning
			)
		);
	}
	if ( counts.info > 0 ) {
		parts.push(
			sprintf(
				/* translators: %d: informational issue count */
				__( '%d Info', 'wp-pulse' ),
				counts.info
			)
		);
	}

	if ( parts.length === 0 ) {
		return __( 'All checks passed', 'wp-pulse' );
	}

	return parts.join( ' · ' );
}

export function formatRelativeTime( isoString: string, nowMs: number = Date.now() ): string {
	if ( ! isoString ) {
		return __( 'Just now', 'wp-pulse' );
	}

	const timestamp = Date.parse( isoString );
	if ( Number.isNaN( timestamp ) ) {
		return __( 'Recently', 'wp-pulse' );
	}

	const diffSeconds = Math.max( 0, Math.floor( ( nowMs - timestamp ) / 1000 ) );

	if ( diffSeconds < 45 ) {
		return __( 'Just now', 'wp-pulse' );
	}
	if ( diffSeconds < 3600 ) {
		const mins = Math.max( 1, Math.round( diffSeconds / 60 ) );
		return sprintf(
			/* translators: %d: minutes elapsed */
			__( '%dm ago', 'wp-pulse' ),
			mins
		);
	}
	if ( diffSeconds < 86400 ) {
		const hours = Math.max( 1, Math.round( diffSeconds / 3600 ) );
		return sprintf(
			/* translators: %d: hours elapsed */
			__( '%dh ago', 'wp-pulse' ),
			hours
		);
	}

	const days = Math.max( 1, Math.round( diffSeconds / 86400 ) );
	return sprintf(
		/* translators: %d: days elapsed */
		__( '%dd ago', 'wp-pulse' ),
		days
	);
}

/**
 * Extracts an explicit href target from a link selector like
 * `a[href='https://developer.wordpress.org/']` when present.
 */
export function extractTargetHrefFromSelector( selector: string | null ): string | undefined {
	if ( ! selector ) {
		return undefined;
	}

	const match = selector.match( /href=['"]([^'"]+)['"]/i );
	if ( ! match || ! match[ 1 ] ) {
		return undefined;
	}

	const candidate = match[ 1 ].trim();
	try {
		const parsed = new URL( candidate );
		if ( parsed.protocol === 'http:' || parsed.protocol === 'https:' ) {
			return parsed.toString();
		}
	} catch {
		return undefined;
	}

	return undefined;
}
