const path = require( 'path' );
const CopyWebpackPlugin = require( 'copy-webpack-plugin' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

const isCopyPlugin = ( plugin ) =>
	Boolean(
		plugin &&
			plugin.constructor &&
			plugin.constructor.name === 'CopyPlugin'
	);

const buildScriptConfig = ( baseConfig ) => ( {
	...baseConfig,
	entry: {
		'sidebar/index': path.resolve( __dirname, 'src-js/sidebar/index.tsx' ),
		'admin/index': path.resolve( __dirname, 'src-js/admin/index.tsx' ),
		'blocks/health-badge/index': path.resolve(
			__dirname,
			'blocks/health-badge/index.tsx'
		),
	},
	output: {
		...baseConfig.output,
		path: path.resolve( __dirname, 'build' ),
	},
	plugins: [
		...( baseConfig.plugins || [] ).filter(
			( plugin ) => ! isCopyPlugin( plugin )
		),
		new CopyWebpackPlugin( {
			patterns: [
				{
					from: path.resolve(
						__dirname,
						'blocks/health-badge/block.json'
					),
					to: path.resolve(
						__dirname,
						'build/blocks/health-badge/block.json'
					),
				},
				{
					from: path.resolve(
						__dirname,
						'blocks/health-badge/render.php'
					),
					to: path.resolve(
						__dirname,
						'build/blocks/health-badge/render.php'
					),
				},
			],
		} ),
	],
} );

const buildModuleConfig = ( baseConfig ) => ( {
	...baseConfig,
	entry: {
		'blocks/health-badge/view': path.resolve(
			__dirname,
			'blocks/health-badge/view.ts'
		),
	},
	output: {
		...baseConfig.output,
		path: path.resolve( __dirname, 'build' ),
	},
	plugins: [
		...( baseConfig.plugins || [] ).filter(
			( plugin ) => ! isCopyPlugin( plugin )
		),
	],
} );

if ( Array.isArray( defaultConfig ) ) {
	const [ scriptConfig, moduleConfig ] = defaultConfig;
	module.exports = [
		buildScriptConfig( scriptConfig ),
		buildModuleConfig( moduleConfig ),
	];
} else {
	module.exports = buildScriptConfig( defaultConfig );
}
