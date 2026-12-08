/**
 * Post Meta EAC admin app: header menu, current tab, footer and the snackbar messages.
 */

import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { SnackbarList } from '@wordpress/components';
import { Header, Footer, safeUrl } from '../kit/js/components';
import { t, pageData } from './strings';
import SettingsPage from './pages/SettingsPage';
import HelpPage from './pages/HelpPage';
import DashboardPage from './pages/DashboardPage';
import { SnackbarContext } from './snackbar';

const TABS = pageData( 'tabs' ) || [ 'dashboard', 'settings', 'help' ];

/**
 * Reads the current tab from the `tab` query parameter.
 *
 * @return {string} Tab ID.
 */
function currentTab() {
	const tab = new URLSearchParams( window.location.search ).get( 'tab' );

	return tab && TABS.includes( tab ) ? tab : 'dashboard';
}

/**
 * The app.
 *
 * @return {Element} App.
 */
export default function App() {
	const [ tab, setTab ] = useState( currentTab );
	const [ snackbars, setSnackbars ] = useState( [] );
	const main = useRef( null );
	const moved = useRef( false );

	// After a tab change, move the focus to the new content (keyboard and screen reader users).
	useEffect( () => {
		if ( moved.current && main.current ) {
			main.current.focus( { preventScroll: true } );
		}
		moved.current = true;
	}, [ tab ] );

	useEffect( () => {
		const onPop = () => setTab( currentTab() );
		window.addEventListener( 'popstate', onPop );

		return () => window.removeEventListener( 'popstate', onPop );
	}, [] );

	const notify = useCallback( ( text ) => {
		setSnackbars( ( list ) => [
			...list,
			{ id: String( Date.now() ) + list.length, content: text },
		] );
	}, [] );

	const items = ( pageData( 'menuItems' ) || [] ).map( ( item ) => ( {
		...item,
		href: item.href,
	} ) );

	const navigate = ( id ) => {
		const item = items.find( ( entry ) => entry.id === id );
		if ( ! item ) {
			return;
		}
		// Pages of add-ons load normally.
		if ( ! TABS.includes( id ) ) {
			window.location.assign( safeUrl( item.href ) );
			return;
		}
		try {
			window.history.pushState( {}, '', item.href );
		} catch {
			window.location.assign( safeUrl( item.href ) );
			return;
		}
		setTab( id );
		window.scrollTo( 0, 0 );
	};

	return (
		<SnackbarContext.Provider value={ notify }>
			<Header
				name={ t( 'pluginName' ) }
				mark="RS"
				version={ pageData( 'versionLabel' ) }
				homeUrl={ items.length ? items[ 0 ].href : undefined }
				items={ items }
				current={ tab }
				menuLabel={ t( 'menuLabel' ) }
				onNavigate={ navigate }
			/>
			<main className="rsk-page" ref={ main } tabIndex={ -1 }>
				{ /* Every tab stays mounted, so unsaved fields survive a tab change. */ }
				<div hidden={ 'settings' !== tab }>
					<SettingsPage />
				</div>
				<div hidden={ 'help' !== tab }>
					<HelpPage />
				</div>
				<div hidden={ 'dashboard' !== tab }>
					<DashboardPage />
				</div>
			</main>
			<Footer
				text={ pageData( 'footerText' ) }
				linkLabel={ t( 'footerLink' ) }
				linkUrl={ pageData( 'pluginUri' ) }
			/>
			<div className="rspmeac-snackbars">
				<SnackbarList
					notices={ snackbars }
					onRemove={ ( id ) =>
						setSnackbars( ( list ) =>
							list.filter( ( notice ) => notice.id !== id )
						)
					}
				/>
			</div>
		</SnackbarContext.Provider>
	);
}
