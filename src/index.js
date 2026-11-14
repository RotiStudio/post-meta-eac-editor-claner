/**
 * Entry point of the Post Meta EAC admin app.
 */

import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';
import App from './App';

domReady( () => {
	const root = document.getElementById( 'rspmeac-root' );

	if ( root ) {
		createRoot( root ).render( <App /> );
	}
} );
