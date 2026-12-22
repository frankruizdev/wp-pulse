export function __( text: string ): string {
	return text;
}

export function _n( single: string, plural: string, count: number ): string {
	return count === 1 ? single : plural;
}

export function sprintf(
	format: string,
	...args: Array<string | number>
): string {
	let sequentialIndex = 0;
	return format.replace( /%(?:(\d+)\$)?([sd])/g, ( _match, posIndex ) => {
		const idx = posIndex ? Number( posIndex ) - 1 : sequentialIndex++;
		const val = args[ idx ];
		return val !== undefined ? String( val ) : '';
	} );
}
