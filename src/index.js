/**
 * Entry point of the Post Meta EAC admin app.
 */

import domReady from '@wordpress/dom-ready';
import { createRoot } from '@wordpress/element';
import { setKitIcons } from '../kit/js/components';
import { pageData } from './strings';
import App from './App';

domReady( () => {
	setKitIcons( pageData( 'kitIcons' ) );
	const root = document.getElementById( 'rspmeac-root' );

	if ( root ) {
		createRoot( root ).render( <App /> );
	}
} );
