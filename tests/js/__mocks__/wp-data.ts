type StoreMap = Record<string, Record<string, unknown>>;

let mockStores: StoreMap = {};
let mockDispatchers: Record<string, Record<string, jest.Mock>> = {};

export function __setMockStores( stores: StoreMap ): void {
	mockStores = stores;
}

export function __setMockDispatchers(
	dispatchers: Record<string, Record<string, jest.Mock>>
): void {
	mockDispatchers = dispatchers;
}

export function __resetWordPressDataMocks(): void {
	mockStores = {};
	mockDispatchers = {};
}

export function select( storeName: string ): Record<string, unknown> {
	return mockStores[ storeName ] ?? {};
}

export function useSelect<T>(
	mapSelect: ( selectFn: typeof select ) => T
): T {
	return mapSelect( select );
}

export function dispatch(
	storeName: string
): Record<string, jest.Mock> | undefined {
	return mockDispatchers[ storeName ];
}
