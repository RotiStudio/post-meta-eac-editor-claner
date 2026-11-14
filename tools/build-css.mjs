/**
 * Minifies the plugin's own admin stylesheet into a `.min.css` next to it.
 * The readable `.css` file stays in the plugin (wordpress.org asks for human-readable source).
 * The kit stylesheets come already minified from RS Sitekit (bin/kit-sync).
 */

import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { transformSync } from 'esbuild';

const files = [ 'admin/css/post-meta-eac-rotistudio-admin.css' ];

for ( const file of files ) {
	if ( ! existsSync( file ) ) {
		continue;
	}
	const source = readFileSync( file, 'utf8' );
	const { code } = transformSync( source, {
		loader: 'css',
		minify: true,
		target: [ 'chrome100', 'firefox100', 'safari15' ],
	} );
	writeFileSync( file.replace( /\.css$/, '.min.css' ), code );
	console.log( 'Minified ' + file );
}
