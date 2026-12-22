declare module '*.css' {
	const content: Record<string, string>;
	export default content;
}

declare module '@wordpress/element' {
	export {
		useState,
		useEffect,
		useCallback,
		useMemo,
		useRef,
		Fragment,
		createElement,
	} from 'react';
	export type {
		ReactNode,
		ReactElement,
		ChangeEvent,
		FormEvent,
		KeyboardEvent,
		MouseEvent,
		RefObject,
		CSSProperties,
		FC,
	} from 'react';
	export { createRoot } from 'react-dom/client';
}

declare module '@wordpress/components' {
	import type { ReactNode, MouseEventHandler, Ref } from 'react';

	export interface ButtonProps {
		children?: ReactNode;
		variant?: 'primary' | 'secondary' | 'tertiary' | 'link';
		size?: 'default' | 'compact' | 'small';
		isBusy?: boolean;
		disabled?: boolean;
		className?: string;
		label?: string;
		icon?: ReactNode;
		href?: string;
		target?: string;
		rel?: string;
		type?: 'button' | 'submit' | 'reset';
		'aria-label'?: string;
		'aria-expanded'?: boolean;
		'aria-controls'?: string;
		'aria-pressed'?: boolean;
		onClick?: MouseEventHandler<HTMLButtonElement>;
		ref?: Ref<HTMLButtonElement>;
	}

	export const Button: React.ForwardRefExoticComponent<
		ButtonProps & React.RefAttributes<HTMLButtonElement>
	>;

	export interface NoticeProps {
		children?: ReactNode;
		status?: 'warning' | 'success' | 'error' | 'info';
		isDismissible?: boolean;
		onRemove?: () => void;
		className?: string;
		politeness?: 'polite' | 'assertive';
	}

	export const Notice: React.FC<NoticeProps>;

	export interface SpinnerProps {
		className?: string;
	}

	export const Spinner: React.FC<SpinnerProps>;

	export interface TextareaControlProps {
		label: string;
		value: string;
		onChange: ( value: string ) => void;
		rows?: number;
		help?: string;
		readOnly?: boolean;
		disabled?: boolean;
		className?: string;
		placeholder?: string;
		__nextHasNoMarginBottom?: boolean;
	}

	export const TextareaControl: React.FC<TextareaControlProps>;

	export interface ToggleControlProps {
		label: string;
		checked: boolean;
		onChange: ( checked: boolean ) => void;
		help?: string;
		disabled?: boolean;
		__nextHasNoMarginBottom?: boolean;
	}

	export const ToggleControl: React.FC<ToggleControlProps>;

	export interface PanelBodyProps {
		title?: string;
		initialOpen?: boolean;
		children?: ReactNode;
		className?: string;
	}

	export const PanelBody: React.FC<PanelBodyProps>;
}

declare module '@wordpress/api-fetch' {
	export interface APIFetchOptions {
		path?: string;
		url?: string;
		method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
		data?: unknown;
		headers?: Record<string, string>;
		parse?: boolean;
		signal?: AbortSignal;
	}

	function apiFetch<T = unknown>( options: APIFetchOptions ): Promise<T>;
	export default apiFetch;
}

declare module '@wordpress/data' {
	export type StoreSelector = ( storeName: string ) => Record<string, unknown>;

	export function useSelect<T>(
		mapSelect: ( select: StoreSelector ) => T,
		deps?: readonly unknown[]
	): T;

	export function select( storeName: string ): Record<string, unknown> | undefined;

	export function dispatch( storeName: string ): Record<string, ( ...args: unknown[] ) => unknown> | undefined;
}

declare module '@wordpress/a11y' {
	export function speak( message: string, ariaLive?: 'polite' | 'assertive' ): void;
}

declare module '@wordpress/i18n' {
	export function __( text: string, domain?: string ): string;
	export function _n( single: string, plural: string, number: number, domain?: string ): string;
	export function sprintf( format: string, ...args: Array<string | number> ): string;
}

declare module '@wordpress/plugins' {
	import type { ComponentType, ReactNode } from 'react';

	export interface PluginSettings {
		render: ComponentType;
		icon?: ReactNode | ComponentType;
	}

	export function registerPlugin( name: string, settings: PluginSettings ): void;
}

declare module '@wordpress/editor' {
	import type { ReactNode } from 'react';

	export interface PluginSidebarProps {
		name: string;
		title: string;
		icon?: ReactNode;
		className?: string;
		children?: ReactNode;
	}

	export const PluginSidebar: React.FC<PluginSidebarProps>;

	export interface PluginSidebarMoreMenuItemProps {
		target: string;
		icon?: ReactNode;
		children?: ReactNode;
	}

	export const PluginSidebarMoreMenuItem: React.FC<PluginSidebarMoreMenuItemProps>;
}

declare module '@wordpress/block-editor' {
	import type { ReactNode, HTMLAttributes } from 'react';

	export function useBlockProps(
		props?: HTMLAttributes<HTMLElement>
	): HTMLAttributes<HTMLElement>;

	export interface InspectorControlsProps {
		children?: ReactNode;
	}

	export const InspectorControls: React.FC<InspectorControlsProps>;
}

declare module '@wordpress/blocks' {
	import type { ComponentType, ReactNode } from 'react';

	export interface BlockInstance {
		clientId: string;
		name: string;
		attributes: Record<string, unknown>;
		innerBlocks: BlockInstance[];
	}

	export interface BlockEditProps<T extends Record<string, unknown> = Record<string, unknown>> {
		attributes: T;
		setAttributes: ( attrs: Partial<T> ) => void;
		clientId: string;
		isSelected: boolean;
		context?: Record<string, unknown>;
	}

	export interface BlockConfiguration<T extends Record<string, unknown> = Record<string, unknown>> {
		title?: string;
		icon?: ReactNode | string;
		edit: ComponentType<BlockEditProps<T>>;
		save?: () => ReactNode;
	}

	export function registerBlockType<T extends Record<string, unknown> = Record<string, unknown>>(
		nameOrMetadata: string | Record<string, unknown>,
		settings: BlockConfiguration<T>
	): unknown;
}

declare module '@wordpress/interactivity' {
	export function store<T extends object>(
		namespace: string,
		storePart?: T
	): T;

	export function getContext<T extends object = Record<string, unknown>>(
		namespace?: string
	): T;

	export function getElement(): {
		ref: HTMLElement | null;
		attributes: Record<string, unknown>;
	};
}

export {};
