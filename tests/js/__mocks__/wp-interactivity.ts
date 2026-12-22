let currentContext: object = {};
let currentElementRef: HTMLElement | null = null;
const registeredStores: Record<string, unknown> = {};

export function __setMockInteractivityContext( ctx: object ): void {
	currentContext = ctx;
}

export function __setMockInteractivityElement( ref: HTMLElement | null ): void {
	currentElementRef = ref;
}

export function __getRegisteredStore( namespace: string ): unknown {
	return registeredStores[ namespace ];
}

export function store<T extends object>(
	namespace: string,
	storePart?: T
): T {
	registeredStores[ namespace ] = storePart;
	return ( storePart ?? {} ) as T;
}

export function getContext<T extends object = Record<string, unknown>>(): T {
	return currentContext as T;
}

export function getElement(): {
	ref: HTMLElement | null;
	attributes: Record<string, unknown>;
} {
	return {
		ref: currentElementRef,
		attributes: {},
	};
}
