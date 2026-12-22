import type { ReactNode } from 'react';

export function PluginSidebar( {
	children,
	title,
}: {
	children?: ReactNode;
	title: string;
} ) {
	return (
		<aside aria-label={ title }>
			{ children }
		</aside>
	);
}

export function PluginSidebarMoreMenuItem( {
	children,
}: {
	children?: ReactNode;
} ) {
	return <button type="button">{ children }</button>;
}
