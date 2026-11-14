/**
 * ESLint: the default `@wordpress/scripts` config (WordPress rules). The `@wordpress` packages are provided by
 * WordPress at runtime (the build externalizes them), so they are treated as core modules, not npm dependencies.
 */
const wordpressConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...wordpressConfig,
	{
		settings: {
			'import/core-modules': [
				'@wordpress/api-fetch',
				'@wordpress/components',
				'@wordpress/compose',
				'@wordpress/dom-ready',
				'@wordpress/element',
				'@wordpress/url',
			],
		},
	},
];
