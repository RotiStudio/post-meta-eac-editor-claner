/**
 * Post Meta EAC admin app: header menu, current tab, footer and the snackbar messages.
 */

import {
	useCallback,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { SnackbarList } from '@wordpress/components';
import { Header, Footer } from '../kit/js/components';
import { t, pageData } from './strings';
import SettingsPage from './pages/SettingsPage';
import HelpPage from './pages/HelpPage';
import { SnackbarContext } from './snackbar';
import { isDashboardStale } from './dashboard-state';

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
 * The Post Meta table tab while it is still rendered in PHP: the server-rendered table is moved into the app
 * (the element itself, so the listeners of its script stay attached).
 *
 * @return {Element} Container.
 */
function LegacyDashboard() {
	const container = useRef( null );

	useLayoutEffect( () => {
		const legacy = document.getElementById( 'rspmeac-legacy-dashboard' );
		if ( legacy && container.current ) {
			container.current.appendChild( legacy );
		}
	}, [] );

	return <div ref={ container } />;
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
			main.current.focus();
		}
		moved.current = true;
	}, [ tab ] );

	useEffect( () => {
		const onPop = () => {
			const next = currentTab();
			// The PHP table exists only when the page was loaded on its tab, and must be current.
			if ( 'dashboard' === next && ! canShowLegacyDashboard() ) {
				window.location.reload();
				return;
			}
			setTab( next );
		};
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
		// Pages of add-ons, and the PHP table when it is not on the page or out of date, load normally.
		if (
			! TABS.includes( id ) ||
			( 'dashboard' === id && ! canShowLegacyDashboard() )
		) {
			window.location.assign( item.href );
			return;
		}
		window.history.pushState( {}, '', item.href );
		setTab( id );
		window.scrollTo( 0, 0 );
	};

	return (
		<SnackbarContext.Provider value={ notify }>
			<Header
				name={ t( 'pluginName' ) }
				mark="RS"
				version={ pageData( 'versionLabel' ) }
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
					<LegacyDashboard />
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

/**
 * Whether the server-rendered table is on the page (moved into the app or still waiting) and still current.
 *
 * @return {boolean} True when it can be shown.
 */
function canShowLegacyDashboard() {
	return (
		null !== document.getElementById( 'rspmeac-legacy-dashboard' ) &&
		! isDashboardStale()
	);
}
