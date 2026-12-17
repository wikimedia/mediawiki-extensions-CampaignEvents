'use strict';

const { defineConfig, globalIgnores } = require( 'eslint/config' );
const wikimedia = require( 'eslint-config-wikimedia/flat' );

// Directories with their own config, which other configs don't apply to.
// These were directories with `"root": true` in .eslintrc.json.
const rootDirs = {
	resources: [ 'resources/**' ],
	apiTesting: [ 'tests/api-testing/**' ],
	jest: [ 'tests/jest/**' ],
	qunit: [ 'tests/qunit/**' ],
	selenium: [ 'tests/selenium/**' ]
};

module.exports = defineConfig( [
	globalIgnores( [
		// Build
		'vendor/',
		'coverage/',
		'tests/selenium/log/',

		// Language files written automatically by TranslateWiki
		'**/i18n/**/*.json',
		'!**/i18n/**/en.json',
		'!**/i18n/**/qqq.json'
	] ),

	// Gruntfile.js, Jest setup, etc.
	{
		ignores: Object.values( rootDirs ).flat(),
		extends: [ wikimedia( 'server' ) ]
	},

	// Code which runs in MediaWiki
	{
		files: rootDirs.resources,
		extends: [ wikimedia( 'client', 'jquery', 'mediawiki' ) ]
	},

	// API tests
	{
		files: rootDirs.apiTesting,
		extends: [ wikimedia( 'server', 'mocha' ) ],
		rules: {
			camelcase: 'off'
		}
	},

	// Jest tests
	{
		files: rootDirs.jest,
		extends: [ wikimedia( 'common', 'vue/common', 'jquery', 'mediawiki', 'language/es2022', 'jest' ) ],
		rules: {
			// Some tests assert in afterEach() hooks and in helper functions.
			'jest/expect-expect': 'off',
			'jest/no-standalone-expect': 'off'
		}
	},

	// QUnit tests
	{
		files: rootDirs.qunit,
		extends: [ wikimedia( 'mediawiki/qunit' ) ]
	},

	// Selenium tests
	{
		files: rootDirs.selenium,
		extends: [ wikimedia( 'selenium' ) ],
		languageOptions: {
			ecmaVersion: 2021,
			sourceType: 'module',
			globals: {
				mw: 'readonly'
			}
		}
	}
] );
