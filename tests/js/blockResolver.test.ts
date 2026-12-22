import type { BlockInstance } from '@wordpress/blocks';
import { resolveBlockClientId } from '../../src-js/sidebar/utils/blockResolver';

describe( 'resolveBlockClientId', () => {
	const blocks: BlockInstance[] = [
		{
			clientId: 'blk-0',
			name: 'core/paragraph',
			attributes: {},
			innerBlocks: [],
		},
		{
			clientId: 'blk-1',
			name: 'core/group',
			attributes: {},
			innerBlocks: [
				{
					clientId: 'blk-1-0',
					name: 'core/image',
					attributes: {
						id: 108,
						url: 'https://example.com/wp-content/uploads/design-tokens-chart.png',
					},
					innerBlocks: [],
				},
			],
		},
		{
			clientId: 'blk-2',
			name: 'core/heading',
			attributes: { level: 4 },
			innerBlocks: [],
		},
	];

	test( 'resolves top-level block directly by block_index and block_name', () => {
		const clientId = resolveBlockClientId( blocks, {
			block_index: 2,
			block_name: 'core/heading',
			selector: 'h4',
			attachment_id: null,
			snippet: '<h4>Tokens</h4>',
		} );

		expect( clientId ).toBe( 'blk-2' );
	} );

	test( 'resolves nested core/image block by attachment_id when top-level index does not match', () => {
		const clientId = resolveBlockClientId( blocks, {
			block_index: 9,
			block_name: 'core/image',
			selector: "img[src*='design-tokens-chart.png']",
			attachment_id: 108,
			snippet: null,
		} );

		expect( clientId ).toBe( 'blk-1-0' );
	} );

	test( 'resolves nested image block by selector filename hint when attachment_id is absent', () => {
		const clientId = resolveBlockClientId( blocks, {
			block_index: 9,
			block_name: 'core/image',
			selector: "img[src*='design-tokens-chart.png']",
			attachment_id: null,
			snippet: null,
		} );

		expect( clientId ).toBe( 'blk-1-0' );
	} );

	test( 'returns null for post-level targets without block anchors', () => {
		const clientId = resolveBlockClientId( blocks, {
			block_index: null,
			block_name: null,
			selector: null,
			attachment_id: null,
			snippet: null,
		} );

		expect( clientId ).toBeNull();
	} );
} );
