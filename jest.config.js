module.exports = {
	testEnvironment: 'jsdom',
	roots: [ '<rootDir>/tests/js' ],
	testMatch: [ '**/*.test.ts', '**/*.test.tsx' ],
	setupFilesAfterEnv: [ '<rootDir>/tests/js/setupTests.ts' ],
	transform: {
		'^.+\\.tsx?$': [
			'ts-jest',
			{
				tsconfig: '<rootDir>/tsconfig.json',
			},
		],
	},
	moduleNameMapper: {
		'\\.(css|scss|sass)$': '<rootDir>/tests/js/__mocks__/styleMock.js',
		'^@wordpress/element$': '<rootDir>/tests/js/__mocks__/wp-element.ts',
		'^@wordpress/components$': '<rootDir>/tests/js/__mocks__/wp-components.tsx',
		'^@wordpress/api-fetch$': '<rootDir>/tests/js/__mocks__/wp-api-fetch.ts',
		'^@wordpress/data$': '<rootDir>/tests/js/__mocks__/wp-data.ts',
		'^@wordpress/a11y$': '<rootDir>/tests/js/__mocks__/wp-a11y.ts',
		'^@wordpress/i18n$': '<rootDir>/tests/js/__mocks__/wp-i18n.ts',
		'^@wordpress/plugins$': '<rootDir>/tests/js/__mocks__/wp-plugins.ts',
		'^@wordpress/editor$': '<rootDir>/tests/js/__mocks__/wp-editor.tsx',
		'^@wordpress/block-editor$': '<rootDir>/tests/js/__mocks__/wp-block-editor.tsx',
		'^@wordpress/blocks$': '<rootDir>/tests/js/__mocks__/wp-blocks.ts',
		'^@wordpress/interactivity$': '<rootDir>/tests/js/__mocks__/wp-interactivity.ts',
	},
	collectCoverageFrom: [
		'src-js/**/*.{ts,tsx}',
		'blocks/health-badge/**/*.{ts,tsx}',
		'!src-js/types/**',
	],
};
