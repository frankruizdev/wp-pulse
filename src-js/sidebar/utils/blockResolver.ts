import type { BlockInstance } from '@wordpress/blocks';
import type { IssueTarget } from '../../shared/types';

const MAX_BLOCK_DEPTH = 32;

function flattenBlocks( blocks: BlockInstance[], depth: number = 0 ): BlockInstance[] {
	if ( depth > MAX_BLOCK_DEPTH || ! Array.isArray( blocks ) ) {
		return [];
	}

	const result: BlockInstance[] = [];
	for ( const block of blocks ) {
		result.push( block );
		if ( Array.isArray( block.innerBlocks ) && block.innerBlocks.length > 0 ) {
			result.push( ...flattenBlocks( block.innerBlocks, depth + 1 ) );
		}
	}
	return result;
}

function extractImageFilenameHint( selector: string | null ): string | null {
	if ( ! selector ) {
		return null;
	}
	const match = selector.match( /src\*?=['"]([^'"]+)['"]/i );
	return match?.[ 1 ] ?? null;
}

/**
 * Resolves a backend structural IssueTarget (block_index, block_name, attachment_id, selector)
 * into a live Gutenberg block clientId for selectBlock() navigation.
 */
export function resolveBlockClientId(
	blocks: BlockInstance[],
	target: IssueTarget | null | undefined
): string | null {
	if ( ! target || ! Array.isArray( blocks ) || blocks.length === 0 ) {
		return null;
	}

	const { block_index: blockIndex, block_name: blockName, attachment_id: attachmentId, selector } =
		target;

	// 1. Direct top-level block_index lookup (primary happy path).
	if ( typeof blockIndex === 'number' && blockIndex >= 0 && blockIndex < blocks.length ) {
		const candidate = blocks[ blockIndex ];
		if ( candidate && ( ! blockName || candidate.name === blockName ) ) {
			return candidate.clientId;
		}
	}

	const flat = flattenBlocks( blocks );

	// 2. Match by attachment_id for media blocks (e.g., core/image, core/cover).
	if ( typeof attachmentId === 'number' && attachmentId > 0 ) {
		const mediaMatch = flat.find( ( block ) => {
			const attrId = block.attributes?.id;
			const idMatches =
				attrId === attachmentId || Number( attrId ) === attachmentId;
			if ( ! idMatches ) {
				return false;
			}
			return ! blockName || block.name === blockName;
		} );
		if ( mediaMatch ) {
			return mediaMatch.clientId;
		}
	}

	// 3. Match image URL hint inside selector against block attributes.url.
	const srcHint = extractImageFilenameHint( selector );
	if ( srcHint ) {
		const urlMatch = flat.find( ( block ) => {
			if ( blockName && block.name !== blockName ) {
				return false;
			}
			const url = block.attributes?.url;
			return typeof url === 'string' && url.includes( srcHint );
		} );
		if ( urlMatch ) {
			return urlMatch.clientId;
		}
	}

	// 4. Fallback to flattened index when block_name matches (handles nested blocks).
	if ( typeof blockIndex === 'number' && blockIndex >= 0 && blockIndex < flat.length ) {
		const flatCandidate = flat[ blockIndex ];
		if ( flatCandidate && ( ! blockName || flatCandidate.name === blockName ) ) {
			return flatCandidate.clientId;
		}
	}

	return null;
}

/**
 * Smoothly scrolls the selected block into view inside either the main document
 * or the modern WordPress editor-canvas iframe while respecting prefers-reduced-motion.
 */
export function scrollBlockIntoView( clientId: string ): void {
	if ( typeof document === 'undefined' || ! clientId ) {
		return;
	}

	const safeClientId = clientId.replace( /[^a-zA-Z0-9_-]/g, '' );
	if ( ! safeClientId ) {
		return;
	}

	const selector = `[data-block="${ safeClientId }"]`;
	const prefersReducedMotion =
		typeof window !== 'undefined' &&
		typeof window.matchMedia === 'function' &&
		window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	let blockEl: Element | null = document.querySelector( selector );

	if ( ! blockEl ) {
		const editorIframe = document.querySelector(
			'iframe[name="editor-canvas"]'
		) as HTMLIFrameElement | null;
		try {
			blockEl = editorIframe?.contentDocument?.querySelector( selector ) ?? null;
		} catch {
			blockEl = null;
		}
	}

	if ( blockEl && typeof blockEl.scrollIntoView === 'function' ) {
		blockEl.scrollIntoView( {
			behavior: prefersReducedMotion ? 'auto' : 'smooth',
			block: 'center',
		} );
	}
}
