import { __, sprintf } from '@wordpress/i18n';
import { clampScore, getScoreBand } from './formatters';

export interface ScoreRingProps {
	score: number;
	size?: 64 | 52;
	labelPrefix?: string;
}

const RADIUS = 26;
const CIRCUMFERENCE = 2 * Math.PI * RADIUS; // ~163.36

/**
 * Circular SVG health score ring (64x64 for Gutenberg sidebar, 52x52 for Admin KPI)
 * matching docs/DESIGN_SPEC.md Section 3.3A.
 */
export function ScoreRing( {
	score,
	size = 64,
	labelPrefix = __( 'Editorial health score', 'wp-pulse' ),
}: ScoreRingProps ) {
	const safeScore = clampScore( score );
	const band = getScoreBand( safeScore );
	const dashOffset = CIRCUMFERENCE * ( 1 - safeScore / 100 );

	return (
		<div
			className={ `wp-pulse-score-ring wp-pulse-score-ring--${ size }` }
			style={ { width: `${ size }px`, height: `${ size }px` } }
		>
			<svg
				viewBox="0 0 64 64"
				width={ size }
				height={ size }
				aria-hidden="true"
				focusable="false"
			>
				<circle
					className="wp-pulse-score-ring__track"
					cx="32"
					cy="32"
					r={ RADIUS }
					fill="none"
					stroke="#e0e0e0"
					strokeWidth="6"
				/>
				<circle
					className="wp-pulse-score-ring__arc"
					cx="32"
					cy="32"
					r={ RADIUS }
					fill="none"
					stroke={ band.strokeVar }
					strokeWidth="6"
					strokeLinecap="round"
					strokeDasharray={ CIRCUMFERENCE.toFixed( 2 ) }
					strokeDashoffset={ dashOffset.toFixed( 2 ) }
					transform="rotate(-90 32 32)"
				/>
			</svg>
			<span className="wp-pulse-score-ring__value wp-pulse-tabular" aria-hidden="true">
				{ safeScore }
			</span>
			<span className="screen-reader-text">
				{ sprintf(
					/* translators: 1: label prefix, 2: numeric score out of 100, 3: band status label */
					__( '%1$s: %2$d out of 100, %3$s', 'wp-pulse' ),
					labelPrefix,
					safeScore,
					band.label
				) }
			</span>
		</div>
	);
}
