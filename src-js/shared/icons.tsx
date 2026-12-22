import type { CSSProperties } from '@wordpress/element';

export interface IconProps {
	size?: number;
	className?: string;
	style?: CSSProperties;
}

/**
 * Custom WP Pulse brand mark (20x20, 1.5px stroke, currentColor)
 * per docs/DESIGN_SPEC.md Section 8.1.
 */
export function PulseIcon( { size = 20, className, style }: IconProps ) {
	return (
		<svg
			viewBox="0 0 20 20"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.5"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
			className={ className }
			style={ style }
		>
			<path d="M17.2 7A7.5 7.5 0 0 0 2.8 7" />
			<path d="M2.8 13a7.5 7.5 0 0 0 14.4 0" />
			<path d="M2 10h3.5l2-5 3 10 2-5H18" />
		</svg>
	);
}

export function CheckCircleIcon( { size = 16, className, style }: IconProps ) {
	return (
		<svg
			viewBox="0 0 16 16"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.5"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
			className={ className }
			style={ style }
		>
			<circle cx="8" cy="8" r="6.5" />
			<path d="M5.2 8.2 7.1 10.1 11 6" />
		</svg>
	);
}

export function AlertTriangleIcon( { size = 16, className, style }: IconProps ) {
	return (
		<svg
			viewBox="0 0 16 16"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.5"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
			className={ className }
			style={ style }
		>
			<path d="M7.15 2.4a1 1 0 0 1 1.7 0l5.4 9.2A1 1 0 0 1 13.4 13H2.6a1 1 0 0 1-.85-1.4l5.4-9.2Z" />
			<path d="M8 6v3" />
			<circle cx="8" cy="11" r="0.6" fill="currentColor" stroke="none" />
		</svg>
	);
}

export function CriticalCircleIcon( { size = 16, className, style }: IconProps ) {
	return (
		<svg
			viewBox="0 0 16 16"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.5"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
			className={ className }
			style={ style }
		>
			<circle cx="8" cy="8" r="6.5" />
			<path d="M8 4.8v3.7" />
			<circle cx="8" cy="11.2" r="0.65" fill="currentColor" stroke="none" />
		</svg>
	);
}

export function InfoCircleIcon( { size = 16, className, style }: IconProps ) {
	return (
		<svg
			viewBox="0 0 16 16"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.5"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
			className={ className }
			style={ style }
		>
			<circle cx="8" cy="8" r="6.5" />
			<path d="M8 7.3v3.9" />
			<circle cx="8" cy="4.9" r="0.65" fill="currentColor" stroke="none" />
		</svg>
	);
}

export function SparklesIcon( { size = 14, className, style }: IconProps ) {
	return (
		<svg
			viewBox="0 0 16 16"
			width={ size }
			height={ size }
			fill="currentColor"
			aria-hidden="true"
			focusable="false"
			className={ className }
			style={ style }
		>
			<path d="M7.5 1.5 9 5.5l4 1.5-4 1.5-1.5 4-1.5-4-4-1.5 4-1.5 1.5-4Zm5 8.5.75 1.75L15 12.5l-1.75.75L12.5 15l-.75-1.75L10 12.5l1.75-.75.75-1.75Z" />
		</svg>
	);
}

export function GearIcon( { size = 14, className, style }: IconProps ) {
	return (
		<svg
			viewBox="0 0 16 16"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.4"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
			className={ className }
			style={ style }
		>
			<circle cx="8" cy="8" r="2.2" />
			<path d="M13.2 8a5.3 5.3 0 0 0-.08-.9l1.38-1.08-1.2-2.08-1.64.5a5.1 5.1 0 0 0-1.56-.9L9.8 1.8H7.4l-.3 1.74a5.1 5.1 0 0 0-1.56.9l-1.64-.5-1.2 2.08L4.08 7.1a5.3 5.3 0 0 0 0 1.8L2.7 9.98l1.2 2.08 1.64-.5a5.1 5.1 0 0 0 1.56.9l.3 1.74h2.4l.3-1.74a5.1 5.1 0 0 0 1.56-.9l1.64.5 1.2-2.08-1.38-1.08c.05-.3.08-.6.08-.9Z" />
		</svg>
	);
}

export function RefreshIcon( { size = 14, className, style }: IconProps ) {
	return (
		<svg
			viewBox="0 0 16 16"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.5"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
			className={ className }
			style={ style }
		>
			<path d="M13.5 8a5.5 5.5 0 1 1-1.4-3.7" />
			<path d="M13.5 2.5v2.8h-2.8" />
		</svg>
	);
}

export function ChevronDownIcon( { size = 16, className, style }: IconProps ) {
	return (
		<svg
			viewBox="0 0 16 16"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.6"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
			className={ className }
			style={ style }
		>
			<path d="M4.2 6.2 8 10l3.8-3.8" />
		</svg>
	);
}

export function ChevronUpIcon( { size = 16, className, style }: IconProps ) {
	return (
		<svg
			viewBox="0 0 16 16"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.6"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
			className={ className }
			style={ style }
		>
			<path d="M4.2 9.8 8 6l3.8 3.8" />
		</svg>
	);
}

export function CrosshairIcon( { size = 14, className, style }: IconProps ) {
	return (
		<svg
			viewBox="0 0 16 16"
			width={ size }
			height={ size }
			fill="none"
			stroke="currentColor"
			strokeWidth="1.5"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
			className={ className }
			style={ style }
		>
			<circle cx="8" cy="8" r="4.5" />
			<path d="M8 1.5v2.2M8 12.3v2.2M1.5 8h2.2M12.3 8h2.2" />
		</svg>
	);
}
