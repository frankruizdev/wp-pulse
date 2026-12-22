import fs from 'fs';
import path from 'path';

const ROOT_DIR = path.resolve( __dirname, '..', '..' );

function collectSourceFiles( dir: string, extensions: string[] ): string[] {
	const results: string[] = [];
	if ( ! fs.existsSync( dir ) ) {
		return results;
	}
	for ( const entry of fs.readdirSync( dir, { withFileTypes: true } ) ) {
		const fullPath = path.join( dir, entry.name );
		if ( entry.isDirectory() ) {
			results.push( ...collectSourceFiles( fullPath, extensions ) );
		} else if ( extensions.some( ( ext ) => entry.name.endsWith( ext ) ) ) {
			results.push( fullPath );
		}
	}
	return results;
}

describe( 'Frontend security invariants (THREAT_MODEL.md TM-09, TM-10, TM-16)', () => {
	test( 'zero occurrences of dangerouslySetInnerHTML or raw HTML DOM sinks in src-js and blocks', () => {
		const files = [
			...collectSourceFiles( path.join( ROOT_DIR, 'src-js' ), [
				'.ts',
				'.tsx',
				'.js',
				'.jsx',
			] ),
			...collectSourceFiles( path.join( ROOT_DIR, 'blocks' ), [
				'.ts',
				'.tsx',
				'.js',
				'.jsx',
			] ),
		];

		expect( files.length ).toBeGreaterThan( 0 );

		const forbiddenPatterns = [
			/dangerouslySetInnerHTML/,
			/\.innerHTML\b/,
			/\.outerHTML\b/,
			/insertAdjacentHTML\b/,
		];

		for ( const file of files ) {
			const content = fs.readFileSync( file, 'utf8' );
			for ( const pattern of forbiddenPatterns ) {
				expect( { file, match: pattern.test( content ) } ).toEqual( {
					file,
					match: false,
				} );
			}
		}
	} );

	test( 'blocks/health-badge/block.json defaults demoMode to false (TM-16)', () => {
		const blockJsonPath = path.join(
			ROOT_DIR,
			'blocks',
			'health-badge',
			'block.json'
		);
		const blockJson = JSON.parse( fs.readFileSync( blockJsonPath, 'utf8' ) ) as {
			attributes?: { demoMode?: { type?: string; default?: unknown } };
			supports?: { interactivity?: boolean };
		};

		expect( blockJson.attributes?.demoMode?.type ).toBe( 'boolean' );
		expect( blockJson.attributes?.demoMode?.default ).toBe( false );
		expect( blockJson.supports?.interactivity ).toBe( true );
	} );

	test( 'blocks/health-badge/render.php enforces default-deny gate and emits zero nonces (TM-09)', () => {
		const renderPhpPath = path.join(
			ROOT_DIR,
			'blocks',
			'health-badge',
			'render.php'
		);
		const renderPhp = fs.readFileSync( renderPhpPath, 'utf8' );

		expect( renderPhp ).toContain(
			"current_user_can( 'edit_post', $wp_pulse_post_id )"
		);
		expect( renderPhp ).toContain(
			'post_password_required( $wp_pulse_post_id )'
		);
		expect( renderPhp ).toContain(
			'is_post_publicly_viewable( $wp_pulse_post_id )'
		);
		expect( renderPhp ).toContain( 'wp_interactivity_data_wp_context' );
		expect( renderPhp ).toContain( 'data-wp-text="state.filterStatusText"' );
		expect( renderPhp ).not.toContain( 'wp_create_nonce' );
	} );
} );
