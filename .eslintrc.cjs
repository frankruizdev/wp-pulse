module.exports = {
	root: true,
	extends: [ 'plugin:@wordpress/eslint-plugin/recommended' ],
	env: {
		browser: true,
		es2022: true,
		jest: true,
		node: true,
	},
	rules: {
		'prettier/prettier': 'off',
		'import/no-unresolved': [
			'error',
			{
				ignore: [ '^@wordpress/' ],
			},
		],
		'import/no-extraneous-dependencies': 'off',
		'react/no-danger': 'error',
		'no-console': [ 'error', { allow: [ 'warn', 'error' ] } ],
		'@wordpress/no-unsafe-wp-apis': 'warn',
	},
	overrides: [
		{
			files: [ '**/*.ts', '**/*.tsx' ],
			rules: {
				'jsdoc/require-jsdoc': 'off',
				'jsdoc/require-param': 'off',
				'jsdoc/require-param-type': 'off',
				'jsdoc/require-returns': 'off',
				'jsdoc/require-returns-type': 'off',
				'jsdoc/check-tag-names': 'off',
				'no-undef': 'off',
			},
		},
		{
			files: [ 'tests/js/**/*' ],
			rules: {
				'no-console': 'off',
			},
		},
	],
};
