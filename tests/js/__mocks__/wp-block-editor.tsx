import type { ReactNode, HTMLAttributes } from 'react';

export function useBlockProps(
	props?: HTMLAttributes<HTMLElement>
): HTMLAttributes<HTMLElement> {
	return props ?? {};
}

export function InspectorControls( { children }: { children?: ReactNode } ) {
	return <div data-testid="inspector-controls">{ children }</div>;
}
