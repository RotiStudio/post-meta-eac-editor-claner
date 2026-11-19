/**
 * RS Sitekit shared React components.
 *
 * Part of the kit copied into every RotiStudio plugin. Components never translate text: every string arrives
 * through props, translated in PHP (see the coding standards rule). The markup is kept minimal: no wrapper
 * element unless the layout or accessibility needs it.
 */

import {
	createPortal,
	Fragment,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import {
	Button,
	ColorIndicator,
	ColorPicker,
	ComboboxControl,
	Dashicon,
	DropZone,
	Dropdown,
	FormFileUpload,
	FormTokenField,
	Modal,
	Notice,
	Spinner,
	TextControl,
	ToggleControl,
	Tooltip,
	VisuallyHidden,
} from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import apiFetch from '@wordpress/api-fetch';

/**
 * Returns a short random ID for ARIA references, stable for the component's life.
 *
 * @param {string} prefix ID prefix.
 * @return {string} ID.
 */
function useUniqueId( prefix ) {
	return useRef( prefix + '-' + Math.random().toString( 36 ).slice( 2, 8 ) )
		.current;
}

/**
 * SVG markup of the WordPress 7.2+ admin icons by Dashicon name, set by the plugin from
 * `<Prefix>_Kit::icons()` (empty before WordPress 7.2: the Dashicons stay).
 *
 * @type {Object<string, string>}
 */
let kitIcons = {};

/**
 * Sets the icons the kit draws instead of Dashicons (call once, before the app renders).
 *
 * @param {Object<string, string>} icons Dashicon name => SVG markup from WordPress core (`wp_get_icon()`).
 */
export function setKitIcons( icons ) {
	kitIcons = icons && 'object' === typeof icons ? icons : {};
}

/**
 * An icon by its Dashicon name: the WordPress 7.2+ admin icon when the plugin set one, otherwise the Dashicon.
 *
 * @param {Object} props
 * @param {string} props.icon           Dashicon name (without `dashicons-`), or a key the plugin set an SVG for.
 * @param {string} [props.fallbackIcon] Dashicon drawn when there is no SVG (before WordPress 7.2); default: `icon`.
 * @param {string} [props.className]    Extra class names.
 * @return {Element} Icon.
 */
export function KitIcon( { icon, fallbackIcon, className } ) {
	const svg = kitIcons[ icon ];

	if ( 'string' === typeof svg && svg.startsWith( '<svg' ) ) {
		return (
			<span
				className={
					'rsk-icon rsk-icon--' +
					icon +
					( className ? ' ' + className : '' )
				}
				aria-hidden="true"
				// The markup is WordPress core's own icon SVG (wp_get_icon()), printed by PHP.

				dangerouslySetInnerHTML={ { __html: svg } }
			/>
		);
	}

	return <Dashicon className={ className } icon={ fallbackIcon || icon } />;
}

/**
 * Returns the URL when it is safe for an href (http, https, mailto, relative or a fragment), otherwise `#`.
 * Every link the kit renders goes through it, so a `javascript:` URL from stored data can never run.
 *
 * @param {string} url URL from props.
 * @return {string} Safe URL.
 */
export function safeUrl( url ) {
	if ( 'string' !== typeof url || '' === url.trim() ) {
		return '#';
	}
	const value = url.trim();
	const scheme = /^([a-z][a-z0-9+.-]*):/i.exec( value );
	if ( ! scheme ) {
		return value;
	}

	return [ 'http', 'https', 'mailto' ].includes( scheme[ 1 ].toLowerCase() )
		? value
		: '#';
}

/** Length of the expand and collapse effect in milliseconds (the CSS uses the same value). */
const COLLAPSE_DURATION = 200;

/**
 * Whether the visitor asked for less motion.
 *
 * @return {boolean} True when motion is reduced.
 */
function prefersReducedMotion() {
	return Boolean(
		window.matchMedia &&
		window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
	);
}

/**
 * Keeps content mounted while it collapses, so it can expand and fade in, and collapse and fade out.
 *
 * @param {boolean} isOpen Whether the content should be open.
 * @return {{isRendered: boolean, isShown: boolean, isSettled: boolean}} Whether to render it, whether it is in
 *         the open state, and whether the opening has finished (then nothing is clipped, for example popovers).
 */
function useCollapse( isOpen ) {
	const [ isRendered, setIsRendered ] = useState( isOpen );
	const [ isShown, setIsShown ] = useState( isOpen );
	const [ isSettled, setIsSettled ] = useState( isOpen );

	useEffect( () => {
		if ( isOpen ) {
			setIsRendered( true );
			let inner = 0;
			let timer = 0;
			const outer = window.requestAnimationFrame( () => {
				inner = window.requestAnimationFrame( () => {
					setIsShown( true );
					timer = window.setTimeout(
						() => setIsSettled( true ),
						prefersReducedMotion() ? 0 : COLLAPSE_DURATION
					);
				} );
			} );
			return () => {
				window.cancelAnimationFrame( outer );
				window.cancelAnimationFrame( inner );
				window.clearTimeout( timer );
			};
		}
		setIsSettled( false );
		setIsShown( false );
		if ( prefersReducedMotion() ) {
			setIsRendered( false );
			return undefined;
		}
		const timer = window.setTimeout(
			() => setIsRendered( false ),
			COLLAPSE_DURATION
		);
		return () => window.clearTimeout( timer );
	}, [ isOpen ] );

	return { isRendered, isShown, isSettled };
}

/**
 * Content that expands and fades in when it opens, and collapses and fades out when it closes. Used by every
 * kit element that inserts extra content (ConditionalSection, Disclosure, the DataTable detail row).
 *
 * @param {Object}                    props
 * @param {boolean}                   props.isOpen      Whether the content is shown.
 * @param {string}                    [props.id]        ID of the outer element (for `aria-controls`).
 * @param {string}                    [props.className] Class of the content element (its padding, border, gap).
 * @param {boolean}                   [props.fade]      Fade as well as expand (default true).
 * @param {import('react').ReactNode} props.children    Content.
 * @return {Element|null} Collapsible content.
 */
export function Collapse( { isOpen, id, className, fade = true, children } ) {
	const { isRendered, isShown, isSettled } = useCollapse( isOpen );
	if ( ! isRendered ) {
		return null;
	}

	return (
		<div
			className={
				'rsk-collapse' +
				( fade ? ' rsk-collapse--fade' : '' ) +
				( isShown ? ' is-open' : '' ) +
				( isSettled ? ' is-settled' : '' )
			}
			id={ id }
			inert={ isOpen ? undefined : '' }
		>
			<div className="rsk-collapse__clip">
				<div className={ className }>{ children }</div>
			</div>
		</div>
	);
}

/* Layout ------------------------------------------------------------------------------------------------ */

/**
 * Plugin page header: brand gradient, plugin name, Pro badge, version and the page menu.
 *
 * @param {Object}               props
 * @param {string}               props.name         Plugin name.
 * @param {string}               [props.homeUrl]    URL of the plugin's main page: the name links to it.
 * @param {string}               props.mark         Short mark in the lime square (for example `RS`).
 * @param {string}               props.version      Version label.
 * @param {string}               [props.proLabel]   Pro badge text; omitted for the free version.
 * @param {Array}                props.items        Menu items: `{ id, label, href, isPro? }`.
 * @param {string}               props.current      ID of the current page.
 * @param {string}               props.menuLabel    Accessible name of the menu.
 * @param {(id: string) => void} [props.onNavigate] Called with the item ID; when given, links do not reload the page.
 * @return {Element} Header.
 */
export function Header( {
	name,
	homeUrl,
	mark,
	version,
	proLabel,
	items,
	current,
	menuLabel,
	onNavigate,
} ) {
	return (
		<header className="rsk-header">
			<div className="rsk-header__brand">
				<span className="rsk-header__mark" aria-hidden="true">
					{ mark }
				</span>
				{ homeUrl ? (
					<a className="rsk-header__name" href={ safeUrl( homeUrl ) }>
						{ name }
					</a>
				) : (
					<span className="rsk-header__name">{ name }</span>
				) }
				{ proLabel ? <ProBadge label={ proLabel } onDark /> : null }
				<span className="rsk-header__version">{ version }</span>
			</div>
			<nav className="rsk-header__nav" aria-label={ menuLabel }>
				{ items.map( ( item ) => (
					<a
						key={ item.id }
						href={ safeUrl( item.href ) }
						className={
							'rsk-header__link' +
							( item.id === current ? ' is-current' : '' ) +
							( item.isPro ? ' is-pro' : '' )
						}
						aria-current={
							item.id === current ? 'page' : undefined
						}
						onClick={ ( event ) => {
							if ( onNavigate ) {
								event.preventDefault();
								onNavigate( item.id );
							}
						} }
					>
						{ item.label }
					</a>
				) ) }
			</nav>
		</header>
	);
}

/**
 * Page footer: plugin name and version, and a link.
 *
 * @param {Object} props
 * @param {string} props.text        Footer text.
 * @param {string} [props.linkLabel] Link text.
 * @param {string} [props.linkUrl]   Link URL.
 * @return {Element} Footer.
 */
export function Footer( { text, linkLabel, linkUrl } ) {
	return (
		<footer className="rsk-footer">
			{ text }
			{ linkUrl ? (
				<a href={ safeUrl( linkUrl ) } target="_blank" rel="noreferrer">
					{ linkLabel }
				</a>
			) : null }
		</footer>
	);
}

/**
 * White card with an optional title (and badge) and description; the children follow directly.
 *
 * @param {Object}                    props
 * @param {string}                    [props.title]       Card title.
 * @param {import('react').ReactNode} [props.badge]       Element next to the title (for example a ProBadge).
 * @param {string}                    [props.description] Short description under the title.
 * @param {import('react').ReactNode} [props.aside]       Content at the right end of the title row (for example a count).
 * @param {string}                    [props.className]   Extra class names.
 * @param {import('react').ReactNode} props.children      Card content.
 * @return {Element} Card.
 */
export function Card( {
	title,
	badge,
	description,
	aside,
	className = '',
	children,
} ) {
	const heading = title ? (
		<h2 className="rsk-card__title">{ title }</h2>
	) : null;

	return (
		<section className={ ( 'rsk-card ' + className ).trim() }>
			{ badge || aside ? (
				<div className="rsk-card__head">
					{ heading }
					{ badge }
					{ aside ? (
						<div className="rsk-card__aside">{ aside }</div>
					) : null }
				</div>
			) : (
				heading
			) }
			{ description ? (
				<p className="rsk-card__description">{ description }</p>
			) : null }
			{ children }
		</section>
	);
}

/**
 * Vertical stack with the kit spacing (24px, or 12px when tight).
 *
 * @param {Object}                    props
 * @param {boolean}                   [props.tight]  12px gap instead of 24px.
 * @param {import('react').ReactNode} props.children Content.
 * @return {Element} Stack.
 */
export function Stack( { tight = false, children } ) {
	return (
		<div className={ 'rsk-stack' + ( tight ? ' rsk-stack--tight' : '' ) }>
			{ children }
		</div>
	);
}

/**
 * Responsive grid: `2`, `3`, `4`, `5` or `2-1` (two thirds and one third) columns; fewer columns on narrower
 * screens, one column on phones.
 *
 * @param {Object}                    props
 * @param {string}                    [props.columns] Column layout.
 * @param {import('react').ReactNode} props.children  Grid items.
 * @return {Element} Grid.
 */
export function Grid( { columns = '2', children } ) {
	return (
		<div className={ 'rsk-grid rsk-grid--' + columns }>{ children }</div>
	);
}

/**
 * Row of buttons that wraps on narrow screens.
 *
 * @param {Object}                    props
 * @param {boolean}                   [props.alignEnd] Align the buttons to the right (dialogs).
 * @param {import('react').ReactNode} props.children   Buttons.
 * @return {Element} Row.
 */
export function ButtonRow( { alignEnd = false, children } ) {
	return (
		<div
			className={
				'rsk-button-row' + ( alignEnd ? ' rsk-button-row--end' : '' )
			}
		>
			{ children }
		</div>
	);
}

/**
 * Settings section: a title, an optional description, then FieldRow elements.
 *
 * @param {Object}                    props
 * @param {string}                    props.title         Section title.
 * @param {string}                    [props.description] Description under the title.
 * @param {import('react').ReactNode} props.children      FieldRow elements.
 * @return {Element} Section.
 */
export function SettingsSection( { title, description, children } ) {
	return (
		<section className="rsk-settings">
			<h3 className="rsk-settings__title">{ title }</h3>
			{ description ? (
				<p className="rsk-settings__description">{ description }</p>
			) : null }
			{ children }
		</section>
	);
}

/**
 * Two-column settings row (like the WordPress form table): label on the left, control and description on the
 * right; stacked on phones. Give the control the same `id` and hide its own label (`hideLabelFromVision`).
 *
 * @param {Object}                    props
 * @param {string}                    props.label         Row label.
 * @param {string}                    [props.htmlFor]     ID of the control the label belongs to.
 * @param {import('react').ReactNode} [props.helpTip]     A HelpTip shown next to the label.
 * @param {string}                    [props.description] Description under the control.
 * @param {import('react').ReactNode} props.children      Control(s).
 * @return {Element} Row.
 */
export function FieldRow( { label, htmlFor, helpTip, description, children } ) {
	const LabelTag = htmlFor ? 'label' : 'span';
	const labelElement = (
		<LabelTag
			className={ helpTip ? undefined : 'rsk-field-row__label' }
			htmlFor={ htmlFor }
		>
			{ label }
		</LabelTag>
	);

	return (
		<div className="rsk-field-row">
			{ helpTip ? (
				<div className="rsk-field-row__label">
					{ labelElement }
					{ helpTip }
				</div>
			) : (
				labelElement
			) }
			<div className="rsk-field-row__control">
				{ children }
				{ description ? (
					<p className="rsk-help">{ description }</p>
				) : null }
			</div>
		</div>
	);
}

/**
 * Settings that appear when a checkbox, toggle, radio or select turns them on (indented under the controller).
 *
 * @param {Object}                    props
 * @param {boolean}                   props.isOpen   Whether the settings are shown.
 * @param {string}                    [props.id]     ID, so the controller can point to it with `aria-controls`.
 * @param {import('react').ReactNode} props.children Dependent settings.
 * @return {Element|null} Section.
 */
export function ConditionalSection( { isOpen, id, children } ) {
	return (
		<Collapse isOpen={ isOpen } id={ id } className="rsk-conditional">
			{ children }
		</Collapse>
	);
}

/* Badges, notes and small parts ------------------------------------------------------------------------- */

/**
 * Pro badge.
 *
 * @param {Object}  props
 * @param {string}  props.label    Badge text.
 * @param {boolean} [props.onDark] True on the dark header.
 * @return {Element} Badge.
 */
export function ProBadge( { label, onDark = false } ) {
	return (
		<span className={ 'rsk-pro-badge' + ( onDark ? ' is-on-dark' : '' ) }>
			{ label }
		</span>
	);
}

/**
 * Status badge. The text always names the state; color is never the only signal.
 *
 * @param {Object}                    props
 * @param {string}                    props.status   `success`, `info`, `warning`, `error` or `neutral`.
 * @param {import('react').ReactNode} props.children Badge text.
 * @return {Element} Badge.
 */
export function StatusBadge( { status = 'neutral', children } ) {
	return <span className={ 'rsk-badge is-' + status }>{ children }</span>;
}

/**
 * Short note under a field, without a box: a warning, a locked state (set in wp-config) or information.
 *
 * @param {Object}                    props
 * @param {string}                    [props.status] `warning` (default), `locked` or `info`.
 * @param {import('react').ReactNode} props.children Note text.
 * @return {Element} Note.
 */
export function FieldNote( { status = 'warning', children } ) {
	const icons = { warning: 'warning', locked: 'lock', info: 'info-outline' };

	return (
		<p className={ 'rsk-field-note is-' + status }>
			<KitIcon icon={ icons[ status ] || 'warning' } />
			{ children }
		</p>
	);
}

/**
 * Small help icon with a tooltip (and an optional link to the documentation).
 *
 * @param {Object} props
 * @param {string} props.text   Help text.
 * @param {string} props.label  Accessible name of the icon.
 * @param {string} [props.href] Documentation link; the icon becomes a link.
 * @return {Element} Help icon.
 */
export function HelpTip( { text, label, href } ) {
	return (
		<Tooltip text={ text }>
			<Button
				className="rsk-help-tip"
				size="small"
				icon={ <KitIcon icon="info-outline" /> }
				label={ label }
				href={ href ? safeUrl( href ) : undefined }
				target={ href ? '_blank' : undefined }
				rel={ href ? 'noreferrer' : undefined }
				showTooltip={ false }
			/>
		</Tooltip>
	);
}

/**
 * Label and value pairs (for example on the license card).
 *
 * @param {Object} props
 * @param {Array}  props.items Pairs: `{ label, value }`.
 * @return {Element} List.
 */
export function KeyValueList( { items } ) {
	return (
		<dl className="rsk-kv">
			{ items.map( ( item ) => (
				<Fragment key={ item.label }>
					<dt>{ item.label }</dt>
					<dd>{ item.value }</dd>
				</Fragment>
			) ) }
		</dl>
	);
}

/**
 * Progress bar with a label and the value as text.
 *
 * @param {Object}  props
 * @param {string}  props.label       What is in progress.
 * @param {number}  props.value       Current value.
 * @param {number}  [props.max]       Maximum (default 100).
 * @param {string}  props.valueText   Value as text, formatted in PHP (`60%`, or `34% (4,200 / 12,344)` for a batch).
 * @param {boolean} [props.isRunning] Shows a spinner while a job is running.
 * @return {Element} Progress.
 */
export function Progress( {
	label,
	value,
	max = 100,
	valueText,
	isRunning = false,
} ) {
	return (
		<div className="rsk-progress">
			<span className="rsk-progress__label">
				{ isRunning ? <Spinner /> : null }
				{ label }
			</span>
			<span className="rsk-progress__value">{ valueText }</span>
			<progress
				className="rsk-progress__bar"
				max={ max }
				value={ value }
				aria-label={ label }
			>
				{ valueText }
			</progress>
		</div>
	);
}

/**
 * Empty state: what is empty and what happens next, with one action.
 *
 * @param {Object}                    props
 * @param {string}                    props.text     Sentence.
 * @param {import('react').ReactNode} [props.action] Action element.
 * @return {Element} Empty state.
 */
export function EmptyState( { text, action } ) {
	return (
		<div className="rsk-empty">
			<p>{ text }</p>
			{ action }
		</div>
	);
}

/* Pro and license --------------------------------------------------------------------------------------- */

/**
 * Pro features shown in the free version: real controls, disabled, with no code behind them.
 *
 * @param {Object}                    props
 * @param {string}                    props.title     Panel title.
 * @param {string}                    props.proLabel  Pro badge text.
 * @param {string}                    props.note      Sentence under the controls.
 * @param {string}                    props.linkLabel Link text.
 * @param {string}                    props.linkUrl   Link to the Pro version.
 * @param {import('react').ReactNode} props.children  Disabled controls.
 * @return {Element} Panel.
 */
export function ProPanel( {
	title,
	proLabel,
	note,
	linkLabel,
	linkUrl,
	children,
} ) {
	return (
		<Card
			title={ title }
			badge={ <ProBadge label={ proLabel } /> }
			className="rsk-pro-panel"
		>
			<fieldset className="rsk-pro-panel__controls" disabled>
				{ children }
			</fieldset>
			<p className="rsk-pro-panel__note">
				{ note }{ ' ' }
				<a href={ safeUrl( linkUrl ) } target="_blank" rel="noreferrer">
					{ linkLabel }
				</a>
			</p>
		</Card>
	);
}

/**
 * Dismissible Pro offer card (free version, own plugin pages only).
 *
 * @param {Object}     props
 * @param {string}     props.title          Card title.
 * @param {string}     props.proLabel       Pro badge text.
 * @param {string[]}   props.features       Feature list.
 * @param {string}     props.buttonLabel    Button text.
 * @param {string}     props.buttonUrl      Link to the Pro version.
 * @param {string}     [props.dismissLabel] Accessible name of the close button; without it the card has none (for
 *                                          example next to the questions on the Help page).
 * @param {() => void} [props.onDismiss]    Called after the card is closed (store the choice).
 * @return {Element|null} Card, or nothing once dismissed.
 */
export function UpsellCard( {
	title,
	proLabel,
	features,
	buttonLabel,
	buttonUrl,
	dismissLabel,
	onDismiss,
} ) {
	const [ isVisible, setIsVisible ] = useState( true );

	if ( ! isVisible ) {
		return null;
	}

	return (
		<aside className="rsk-upsell">
			{ dismissLabel ? (
				<Button
					className="rsk-upsell__dismiss"
					icon={ <KitIcon icon="no-alt" /> }
					label={ dismissLabel }
					onClick={ () => {
						setIsVisible( false );
						if ( onDismiss ) {
							onDismiss();
						}
					} }
				/>
			) : null }
			<ProBadge label={ proLabel } />
			<h2 className="rsk-upsell__title">{ title }</h2>
			<ul className="rsk-upsell__list">
				{ features.map( ( feature ) => (
					<li key={ feature }>{ feature }</li>
				) ) }
			</ul>
			<Button
				variant="secondary"
				href={ safeUrl( buttonUrl ) }
				target="_blank"
				__next40pxDefaultSize
			>
				{ buttonLabel }
			</Button>
		</aside>
	);
}

/**
 * License state card for the Pro page.
 *
 * @param {Object}                    props
 * @param {string}                    props.status      Badge status.
 * @param {string}                    props.statusLabel Badge text.
 * @param {string}                    props.title       Card title.
 * @param {boolean}                   [props.isActive]  The active license: the one emphasised block of the page.
 * @param {import('react').ReactNode} props.children    Card content and actions.
 * @return {Element} Card.
 */
export function LicenseCard( {
	status,
	statusLabel,
	title,
	isActive = false,
	children,
} ) {
	return (
		<section className={ 'rsk-license' + ( isActive ? ' is-active' : '' ) }>
			<StatusBadge status={ status }>{ statusLabel }</StatusBadge>
			<h2 className="rsk-license__title">{ title }</h2>
			{ children }
		</section>
	);
}

/* Overview and help ------------------------------------------------------------------------------------- */

/**
 * Module card for an overview grid: the whole card is a link, with a status badge and a counter.
 *
 * @param {Object} props
 * @param {string} props.href        Link to the module settings.
 * @param {string} props.title       Module name.
 * @param {string} props.description One sentence about the module.
 * @param {string} props.status      Badge status.
 * @param {string} props.statusLabel Badge text.
 * @param {string} [props.counter]   Counter text, formatted in PHP (for example "6 / 6 features active").
 * @return {Element} Card.
 */
export function ModuleCard( {
	href,
	title,
	description,
	status,
	statusLabel,
	counter,
} ) {
	return (
		<a className="rsk-module" href={ safeUrl( href ) }>
			<span className="rsk-module__title">{ title }</span>
			<StatusBadge status={ status }>{ statusLabel }</StatusBadge>
			<span className="rsk-module__description">{ description }</span>
			{ counter ? (
				<span className="rsk-module__counter">{ counter }</span>
			) : null }
		</a>
	);
}

/**
 * Detail row of the DataTable: expands and fades in under its row, collapses and fades out when it closes.
 *
 * @param {Object}                          props
 * @param {boolean}                         props.isOpen      Whether the row is open.
 * @param {number}                          props.columnCount Number of table columns.
 * @param {() => import('react').ReactNode} props.render      Returns the content.
 * @return {Element|null} Row.
 */
function ExpandedRow( { isOpen, columnCount, render } ) {
	const { isRendered, isShown, isSettled } = useCollapse( isOpen );
	if ( ! isRendered ) {
		return null;
	}

	return (
		<tr className="rsk-table__expanded">
			<td colSpan={ columnCount }>
				<div
					className={
						'rsk-collapse rsk-collapse--fade' +
						( isShown ? ' is-open' : '' ) +
						( isSettled ? ' is-settled' : '' )
					}
					inert={ isOpen ? undefined : '' }
				>
					<div className="rsk-collapse__clip">
						<div className="rsk-table__expanded-content">
							{ render() }
						</div>
					</div>
				</div>
			</td>
		</tr>
	);
}

/**
 * Collapsible questions and answers (help pages). Answers sit directly in the details element.
 *
 * @param {Object} props
 * @param {Array}  props.items Items: `{ question, answer }`; an answer may be an element.
 * @return {Element} List.
 */
export function FaqList( { items } ) {
	return (
		<div className="rsk-faq">
			{ items.map( ( item ) => (
				<FaqItem key={ item.question } item={ item } />
			) ) }
		</div>
	);
}

/**
 * One question of the FaqList: a native details element whose answer expands and collapses (height only, no
 * fade). The summary click is handled so the answer can finish collapsing before the element closes.
 *
 * @param {Object} props
 * @param {Object} props.item `{ question, answer }`.
 * @return {Element} Question.
 */
function FaqItem( { item } ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const [ isExpanded, setIsExpanded ] = useState( false );
	const [ isSettled, setIsSettled ] = useState( false );
	const timer = useRef( 0 );

	useEffect( () => () => window.clearTimeout( timer.current ), [] );

	const toggle = ( event ) => {
		event.preventDefault();
		window.clearTimeout( timer.current );
		if ( ! isOpen ) {
			setIsOpen( true );
			window.requestAnimationFrame( () =>
				window.requestAnimationFrame( () => {
					setIsExpanded( true );
					timer.current = window.setTimeout(
						() => setIsSettled( true ),
						prefersReducedMotion() ? 0 : COLLAPSE_DURATION
					);
				} )
			);
			return;
		}
		setIsSettled( false );
		setIsExpanded( false );
		if ( prefersReducedMotion() ) {
			setIsOpen( false );
			return;
		}
		timer.current = window.setTimeout(
			() => setIsOpen( false ),
			COLLAPSE_DURATION
		);
	};

	return (
		<details className="rsk-faq__item" open={ isOpen }>
			<summary className="rsk-faq__question" onClick={ toggle }>
				{ item.question }
			</summary>
			<div
				className={
					'rsk-collapse rsk-faq__answer' +
					( isExpanded ? ' is-open' : '' ) +
					( isSettled ? ' is-settled' : '' )
				}
			>
				<div className="rsk-collapse__clip">
					<div className="rsk-faq__answer-content">
						{ item.answer }
					</div>
				</div>
			</div>
		</details>
	);
}

/**
 * Button that opens or closes a panel below it (for example an advanced search form).
 *
 * @param {Object}                    props
 * @param {string}                    props.label         Button text.
 * @param {boolean}                   [props.initialOpen] Open at first.
 * @param {import('react').ReactNode} props.children      Panel content.
 * @return {Element} Disclosure.
 */
export function Disclosure( { label, initialOpen = false, children } ) {
	const [ isOpen, setIsOpen ] = useState( initialOpen );
	const id = useUniqueId( 'rsk-disclosure' );

	return (
		<>
			<DisclosureToggle
				label={ label }
				isOpen={ isOpen }
				controls={ id }
				onToggle={ () => setIsOpen( ! isOpen ) }
			/>
			<DisclosurePanel id={ id } isOpen={ isOpen }>
				{ children }
			</DisclosurePanel>
		</>
	);
}

/**
 * The button of a Disclosure, for layouts where the button and the panel are apart (for example the button in a
 * toolbar, the panel under it). The parent keeps the open state.
 *
 * @param {Object}     props
 * @param {string}     props.label       Button text.
 * @param {boolean}    props.isOpen      Whether the panel is open.
 * @param {string}     props.controls    ID of the panel.
 * @param {() => void} props.onToggle    Called on a click.
 * @param {string}     [props.startIcon] Icon (Dashicon name) before the text, for example `search`.
 * @return {Element} Button.
 */
export function DisclosureToggle( {
	label,
	isOpen,
	controls,
	onToggle,
	startIcon,
} ) {
	return (
		<Button
			className="rsk-disclosure__toggle"
			variant="tertiary"
			icon={
				<KitIcon
					icon={ isOpen ? 'arrow-up-alt2' : 'arrow-down-alt2' }
				/>
			}
			iconPosition="right"
			aria-expanded={ isOpen }
			aria-controls={ controls }
			onClick={ onToggle }
			__next40pxDefaultSize
		>
			{ startIcon ? (
				<KitIcon
					icon={ startIcon }
					className="rsk-disclosure__start-icon"
				/>
			) : null }
			{ label }
		</Button>
	);
}

/**
 * The panel of a Disclosure (see DisclosureToggle).
 *
 * @param {Object}                    props
 * @param {string}                    props.id       Panel ID (the toggle's `controls`).
 * @param {boolean}                   props.isOpen   Whether the panel is open.
 * @param {import('react').ReactNode} props.children Panel content.
 * @return {Element} Panel.
 */
export function DisclosurePanel( { id, isOpen, children } ) {
	return (
		<Collapse isOpen={ isOpen } id={ id } className="rsk-disclosure__panel">
			{ children }
		</Collapse>
	);
}

/* Fields ------------------------------------------------------------------------------------------------ */

/**
 * Loading indicator inside a field box, at its right edge, while search results load. The WordPress components
 * have no slot for it, so it is rendered into the field box with a portal.
 *
 * @param {Object}  props
 * @param {Object}  props.wrapper       Ref of the element around the field.
 * @param {string}  props.boxSelector   Selector of the field box inside the wrapper.
 * @param {boolean} props.isLoading     Whether results are loading.
 * @param {string}  props.label         Text for screen readers.
 * @param {boolean} [props.besideClear] Leave room for the clear button of a combobox.
 * @return {Element|null} Indicator.
 */
function FieldSpinner( {
	wrapper,
	boxSelector,
	isLoading,
	label,
	besideClear = false,
} ) {
	const [ box, setBox ] = useState( null );

	useEffect( () => {
		setBox(
			wrapper.current
				? wrapper.current.querySelector( boxSelector )
				: null
		);
	}, [ wrapper, boxSelector ] );

	if ( ! isLoading || ! box ) {
		return null;
	}

	return createPortal(
		<span
			className={
				'rsk-async__spinner' + ( besideClear ? ' is-beside-clear' : '' )
			}
			role="status"
		>
			<Spinner />
			<VisuallyHidden>{ label }</VisuallyHidden>
		</span>,
		box
	);
}

/**
 * Searches while the user types, keeping only the answer of the latest search.
 *
 * @param {(text: string) => Promise<Array>} fetcher   Called with the search text; returns a promise.
 * @param {(results: Array) => void}         onResults Called with the results of the latest search.
 * @return {Array} `[ search( text ), isLoading ]`.
 */
function useLiveSearch( fetcher, onResults ) {
	const [ isLoading, setIsLoading ] = useState( false );
	const latest = useRef( 0 );

	const search = useDebounce( ( text ) => {
		const request = ++latest.current;
		setIsLoading( true );
		Promise.resolve( fetcher( text ) )
			.then(
				( results ) =>
					request === latest.current && onResults( results )
			)
			.catch( () => request === latest.current && onResults( [] ) )
			.finally(
				() => request === latest.current && setIsLoading( false )
			);
	}, 300 );

	return [ search, isLoading ];
}

/**
 * Searchable single choice that loads its options from the server while the user types (replaces Select2).
 *
 * @param {Object}                                   props
 * @param {string}                                   props.label        Field label.
 * @param {string}                                   [props.help]       Help text.
 * @param {string}                                   props.value        Selected option value.
 * @param {(value: string|null) => void}             props.onChange     Called with the new value (or null when cleared).
 * @param {(text: string) => Promise<Array<Object>>} props.fetchOptions Called with the search text; resolves to `[ { value, label } ]`.
 * @param {string}                                   props.loadingLabel Text for screen readers while searching.
 * @return {Element} Field.
 */
export function AsyncCombobox( {
	label,
	help,
	value,
	onChange,
	fetchOptions,
	loadingLabel,
} ) {
	const [ options, setOptions ] = useState( [] );
	const selected = useRef( null );
	const wrapper = useRef( null );
	const [ search, isLoading ] = useLiveSearch( fetchOptions, ( found ) => {
		const keep =
			selected.current &&
			! found.some(
				( option ) => option.value === selected.current.value
			);
		setOptions( keep ? [ selected.current, ...found ] : found );
	} );

	useEffect( () => {
		search( '' );
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps -- Load the first page once.

	return (
		<div className="rsk-async" ref={ wrapper }>
			<ComboboxControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ label }
				help={ help }
				value={ value }
				options={ options }
				onFilterValueChange={ search }
				onChange={ ( newValue ) => {
					selected.current =
						options.find(
							( option ) => option.value === newValue
						) || null;
					onChange( newValue );
				} }
			/>
			<FieldSpinner
				wrapper={ wrapper }
				boxSelector=".components-combobox-control__suggestions-container"
				isLoading={ isLoading }
				label={ loadingLabel }
				besideClear={ !! value }
			/>
		</div>
	);
}

/**
 * Several choices as tokens, with suggestions loaded from the server while the user types (replaces Select2
 * multiple). Only suggested values can be added.
 *
 * @param {Object}                                   props
 * @param {string}                                   props.label            Field label.
 * @param {string[]}                                 props.value            Selected values (their labels).
 * @param {(values: Array<string>) => void}          props.onChange         Called with the new list.
 * @param {(text: string) => Promise<Array<string>>} props.fetchSuggestions Called with the search text; resolves to a list of labels.
 * @param {string}                                   props.loadingLabel     Text for screen readers while searching.
 * @return {Element} Field.
 */
export function AsyncTokenField( {
	label,
	value,
	onChange,
	fetchSuggestions,
	loadingLabel,
} ) {
	const [ suggestions, setSuggestions ] = useState( [] );
	const wrapper = useRef( null );
	const [ search, isLoading ] = useLiveSearch(
		fetchSuggestions,
		setSuggestions
	);

	return (
		<div className="rsk-async" ref={ wrapper }>
			<FormTokenField
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ label }
				value={ value }
				suggestions={ suggestions }
				onInputChange={ search }
				onChange={ ( tokens ) =>
					onChange(
						tokens
							.map( ( token ) =>
								'string' === typeof token ? token : token.value
							)
							.filter(
								( token ) =>
									value.includes( token ) ||
									suggestions.includes( token )
							)
					)
				}
			/>
			<FieldSpinner
				wrapper={ wrapper }
				boxSelector=".components-form-token-field__input-container"
				isLoading={ isLoading }
				label={ loadingLabel }
			/>
		</div>
	);
}

/**
 * Color field: a swatch that opens a color picker, the hex value as text, and a button back to the default.
 *
 * @param {Object}                  props
 * @param {string}                  props.id           Text field ID.
 * @param {string}                  props.label        Field label.
 * @param {string}                  props.value        Hex color.
 * @param {(color: string) => void} props.onChange     Called with the new hex color.
 * @param {string}                  props.defaultValue Default hex color.
 * @param {string}                  props.defaultLabel Text of the reset button.
 * @param {string}                  props.pickerLabel  Accessible name of the swatch button.
 * @param {string}                  [props.help]       Help text.
 * @return {Element} Field.
 */
export function ColorField( {
	id,
	label,
	value,
	onChange,
	defaultValue,
	defaultLabel,
	pickerLabel,
	help,
} ) {
	return (
		<div className="rsk-color-field">
			<label className="rsk-color-field__label" htmlFor={ id }>
				{ label }
			</label>
			<div className="rsk-color-field__row">
				<Dropdown
					popoverProps={ {
						placement: 'bottom-start',
						className: 'rsk-portal',
					} }
					renderToggle={ ( { isOpen, onToggle } ) => (
						<Button
							className="rsk-color-field__swatch"
							label={ pickerLabel }
							aria-expanded={ isOpen }
							onClick={ onToggle }
							__next40pxDefaultSize
						>
							<ColorIndicator colorValue={ value } />
						</Button>
					) }
					renderContent={ () => (
						<ColorPicker
							color={ value }
							onChange={ onChange }
							enableAlpha={ false }
						/>
					) }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					id={ id }
					label={ label }
					hideLabelFromVision
					value={ value }
					onChange={ onChange }
					className="rsk-color-field__input"
				/>
				<Button
					variant="tertiary"
					disabled={ value === defaultValue }
					onClick={ () => onChange( defaultValue ) }
					__next40pxDefaultSize
				>
					{ defaultLabel }
				</Button>
			</div>
			{ help ? <p className="rsk-help">{ help }</p> : null }
		</div>
	);
}

/**
 * Text field with a fixed prefix (for example the site address before an editable path).
 *
 * @param {Object}                  props
 * @param {string}                  props.id       Input ID.
 * @param {string}                  props.label    Field label.
 * @param {string}                  props.prefix   Fixed text before the input.
 * @param {string}                  props.value    Value.
 * @param {(value: string) => void} props.onChange Called with the new value.
 * @param {string}                  [props.help]   Help text.
 * @return {Element} Field.
 */
export function PrefixedInput( { id, label, prefix, value, onChange, help } ) {
	return (
		<div className="rsk-prefixed">
			<label className="rsk-prefixed__label" htmlFor={ id }>
				{ label }
			</label>
			<div className="rsk-prefixed__box">
				<span className="rsk-prefixed__prefix" aria-hidden="true">
					{ prefix }
				</span>
				<input
					id={ id }
					type="text"
					className="rsk-prefixed__input"
					value={ value }
					onChange={ ( event ) => onChange( event.target.value ) }
					aria-describedby={ help ? id + '-help' : undefined }
				/>
			</div>
			{ help ? (
				<p className="rsk-help" id={ id + '-help' }>
					{ help }
				</p>
			) : null }
		</div>
	);
}

/**
 * One row of the Repeater: expands and fades in when it is added, collapses and fades out when it is removed.
 *
 * @param {Object}                    props
 * @param {boolean}                   props.isLeaving Whether the row is being removed.
 * @param {boolean}                   props.animateIn Whether the row was added after the first render.
 * @param {import('react').ReactNode} props.children  Fields and the remove button.
 * @return {Element} Row.
 */
function RepeaterRow( { isLeaving, animateIn, children } ) {
	const [ isShown, setIsShown ] = useState( ! animateIn );
	const [ isSettled, setIsSettled ] = useState( ! animateIn );

	useEffect( () => {
		if ( ! animateIn ) {
			return undefined;
		}
		let inner = 0;
		let timer = 0;
		const outer = window.requestAnimationFrame( () => {
			inner = window.requestAnimationFrame( () => {
				setIsShown( true );
				timer = window.setTimeout(
					() => setIsSettled( true ),
					prefersReducedMotion() ? 0 : COLLAPSE_DURATION
				);
			} );
		} );
		return () => {
			window.cancelAnimationFrame( outer );
			window.cancelAnimationFrame( inner );
			window.clearTimeout( timer );
		};
	}, [ animateIn ] );

	const isOpen = isShown && ! isLeaving;

	return (
		<li
			className={
				'rsk-repeater__item rsk-collapse rsk-collapse--fade' +
				( isOpen ? ' is-open' : '' ) +
				( isOpen && isSettled ? ' is-settled' : '' )
			}
			inert={ isLeaving ? '' : undefined }
		>
			<div className="rsk-collapse__clip">
				<div className="rsk-repeater__row">{ children }</div>
			</div>
		</li>
	);
}

/**
 * Repeating rows the user can add and remove (for example preload rules). Each row holds the fields of
 * `renderItem` (in columns that wrap on narrow screens) and the remove button on the right. New rows expand and
 * fade in, removed rows collapse and fade out.
 *
 * @param {Object}                                                                                        props
 * @param {Array}                                                                                         props.items       Rows (objects with an `id`).
 * @param {(items: Array<Object>) => void}                                                                props.onChange    Called with the new list.
 * @param {(item: Object, update: (changes: Object) => void, index: number) => import('react').ReactNode} props.renderItem  Renders the fields of a row: `( item, update( changes ), index ) => element`.
 * @param {() => Object}                                                                                  props.createItem  Returns a new empty row.
 * @param {string}                                                                                        props.addLabel    Add button text.
 * @param {(index: number) => string}                                                                     props.removeLabel Returns the remove button's accessible name for a row index.
 * @param {string}                                                                                        [props.emptyText] Shown when there are no rows.
 * @return {Element} Repeater.
 */
export function Repeater( {
	items,
	onChange,
	renderItem,
	createItem,
	addLabel,
	removeLabel,
	emptyText,
} ) {
	const initialIds = useRef( new Set( items.map( ( item ) => item.id ) ) );
	const [ leavingIds, setLeavingIds ] = useState( [] );
	const latestItems = useRef( items );
	const addButton = useRef();
	latestItems.current = items;

	const update = ( index ) => ( changes ) =>
		onChange(
			items.map( ( item, itemIndex ) =>
				itemIndex === index ? { ...item, ...changes } : item
			)
		);

	const remove = ( id ) => {
		setLeavingIds( ( current ) => [ ...current, id ] );
		window.setTimeout(
			() => {
				onChange(
					latestItems.current.filter( ( item ) => item.id !== id )
				);
				setLeavingIds( ( current ) =>
					current.filter( ( other ) => other !== id )
				);
				if ( addButton.current ) {
					addButton.current.focus();
				}
			},
			prefersReducedMotion() ? 0 : COLLAPSE_DURATION
		);
	};

	return (
		<div className="rsk-repeater">
			{ items.length ? (
				<ol className="rsk-repeater__list">
					{ items.map( ( item, index ) => (
						<RepeaterRow
							key={ item.id }
							isLeaving={ leavingIds.includes( item.id ) }
							animateIn={ ! initialIds.current.has( item.id ) }
						>
							<div className="rsk-repeater__fields">
								{ renderItem( item, update( index ), index ) }
							</div>
							<Button
								className="rsk-repeater__remove"
								icon={ <KitIcon icon="trash" /> }
								label={ removeLabel( index ) }
								isDestructive
								onClick={ () => remove( item.id ) }
								__next40pxDefaultSize
							/>
						</RepeaterRow>
					) ) }
				</ol>
			) : (
				<p className="rsk-muted">{ emptyText }</p>
			) }
			<Button
				ref={ addButton }
				variant="secondary"
				icon={ <KitIcon icon="plus-alt2" /> }
				onClick={ () => onChange( [ ...items, createItem() ] ) }
				__next40pxDefaultSize
			>
				{ addLabel }
			</Button>
		</div>
	);
}

/**
 * Classic WordPress editor (TinyMCE with the Visual and Code tabs) for rich text settings. The page loads the
 * editor scripts in PHP with RSPMEAC_Kit::enqueue_editor().
 *
 * The editor loads the value as HTML in a same-origin iframe: sanitize what the plugin stores with
 * `wp_kses_post()` when it is saved and escape it on output, like core does for post content.
 *
 * @param {Object}                 props
 * @param {string}                 props.id       Unique textarea ID.
 * @param {string}                 props.label    Field label.
 * @param {string}                 [props.help]   Help text.
 * @param {string}                 props.value    Initial HTML.
 * @param {(html: string) => void} props.onChange Called with the new HTML.
 * @param {number}                 [props.rows]   Height in text rows.
 * @return {Element} Editor field.
 */
export function ClassicEditor( {
	id,
	label,
	help,
	value,
	onChange,
	rows = 8,
} ) {
	const latestOnChange = useRef( onChange );
	latestOnChange.current = onChange;

	useEffect( () => {
		const api = window.wp && ( window.wp.editor || window.wp.oldEditor );
		if ( ! api || ! api.initialize ) {
			return undefined;
		}
		api.initialize( id, {
			tinymce: {
				wpautop: true,
				content_style:
					'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif;font-size:14px;line-height:1.5;color:#1e1e1e}',
				toolbar1:
					'formatselect,bold,italic,bullist,numlist,link,unlink,undo,redo',
				setup: ( editor ) => {
					editor.on( 'change keyup undo redo', () =>
						latestOnChange.current( editor.getContent() )
					);
				},
			},
			quicktags: { buttons: 'strong,em,link,ul,ol,li,code' },
			mediaButtons: false,
		} );
		const textarea = document.getElementById( id );
		const onInput = () => latestOnChange.current( textarea.value );
		textarea.addEventListener( 'input', onInput );

		return () => {
			textarea.removeEventListener( 'input', onInput );
			api.remove( id );
		};
	}, [ id ] );

	return (
		<div className="rsk-editor">
			<label className="rsk-editor__label" htmlFor={ id }>
				{ label }
			</label>
			<textarea
				id={ id }
				className="wp-editor-area"
				rows={ rows }
				defaultValue={ value }
				aria-describedby={ help ? id + '-help' : undefined }
			/>
			{ help ? (
				<p className="rsk-help" id={ id + '-help' }>
					{ help }
				</p>
			) : null }
		</div>
	);
}

/* Actions ----------------------------------------------------------------------------------------------- */

/**
 * Button that runs an action and reports its state in a live status line (running, done, failed).
 *
 * @param {Object}                props
 * @param {string}                props.label       Button text.
 * @param {string}                props.runningText Status while running (for example "Checking the connection…").
 * @param {() => Promise<Object>} props.onRun       Runs the action; resolves to `{ status: 'success'|'error', message }`.
 * @param {string}                [props.variant]   Button variant (default `secondary`).
 * @return {Element} Button with status.
 */
export function ActionButton( {
	label,
	runningText,
	onRun,
	variant = 'secondary',
} ) {
	const [ state, setState ] = useState( { status: 'idle', message: '' } );
	const isRunning = 'running' === state.status;
	const icons = { success: 'yes-alt', error: 'warning' };

	const run = () => {
		setState( { status: 'running', message: runningText } );
		Promise.resolve( onRun() )
			.then( setState )
			.catch( ( error ) =>
				setState( {
					status: 'error',
					message: error && error.message ? error.message : '',
				} )
			);
	};

	return (
		<div className="rsk-action">
			<Button
				variant={ variant }
				isBusy={ isRunning }
				disabled={ isRunning }
				onClick={ run }
				__next40pxDefaultSize
			>
				{ label }
			</Button>
			<span
				className={ 'rsk-action__status is-' + state.status }
				role="status"
			>
				{ isRunning ? <Spinner /> : null }
				{ icons[ state.status ] ? (
					<KitIcon icon={ icons[ state.status ] } />
				) : null }
				{ state.message }
			</span>
		</div>
	);
}

/**
 * Button that can be unavailable with a reason. While `disabledReason` is set, the button looks disabled but stays
 * focusable (`aria-disabled`, not `disabled`): clicks do nothing, and the reason shows in a tooltip on hover and
 * keyboard focus and is the button's description for screen readers. Works on every supported WordPress version
 * (no `accessibleWhenDisabled` needed). Every other prop goes to the WordPress Button.
 *
 * @param {Object}                    props
 * @param {string}                    [props.disabledReason] Why the button cannot be used now; empty: a normal button.
 * @param {string}                    [props.className]      Button class (for example `rsk-button-large`).
 * @param {(event: Event) => void}    [props.onClick]        Click handler, not called while unavailable.
 * @param {import('react').ReactNode} props.children         Button text.
 * @return {Element} Button.
 */
export function ButtonWithReason( {
	disabledReason,
	className,
	onClick,
	children,
	...buttonProps
} ) {
	const reasonId = useUniqueId( 'rsk-reason' );
	if ( ! disabledReason ) {
		return (
			<span className="rsk-reason-button">
				<Button
					{ ...buttonProps }
					className={ className }
					onClick={ onClick }
				>
					{ children }
				</Button>
			</span>
		);
	}

	return (
		<span className="rsk-reason-button">
			<Tooltip text={ disabledReason } placement="top-start">
				<Button
					{ ...buttonProps }
					className={
						( className ? className + ' ' : '' ) + 'is-unavailable'
					}
					aria-disabled="true"
					aria-describedby={ reasonId }
					onClick={ ( event ) => event.preventDefault() }
				>
					{ children }
				</Button>
			</Tooltip>
			<VisuallyHidden id={ reasonId }>{ disabledReason }</VisuallyHidden>
		</span>
	);
}

/**
 * Notice the user can dismiss only after reading a confirmation: the dismiss button opens a modal with an
 * informational text and one acknowledge button. After the acknowledgement the notice collapses and fades out, then
 * `onDismiss` runs (saving the choice is the plugin's job). Closing the modal any other way (Escape, the close
 * button, the overlay) keeps the notice.
 *
 * @param {Object}                    props
 * @param {string}                    [props.status='warning'] Notice status: success, info, warning, error.
 * @param {import('react').ReactNode} props.children           Notice content.
 * @param {string}                    props.dismissLabel       Accessible name of the dismiss button.
 * @param {string}                    props.modalTitle         Modal title.
 * @param {import('react').ReactNode} props.modalText          Modal text.
 * @param {string}                    props.acknowledgeLabel   Text of the acknowledge button.
 * @param {string}                    props.closeLabel         Accessible name of the modal's close button.
 * @param {() => void}                [props.onDismiss]        Called once the notice has closed.
 * @return {Element|null} Notice.
 */
export function DismissibleNotice( {
	status = 'warning',
	children,
	dismissLabel,
	modalTitle,
	modalText,
	acknowledgeLabel,
	closeLabel,
	onDismiss,
} ) {
	const [ isOpen, setIsOpen ] = useState( true );
	const [ isModalOpen, setIsModalOpen ] = useState( false );
	const dismissTimer = useRef();

	useEffect( () => () => window.clearTimeout( dismissTimer.current ), [] );

	const acknowledge = () => {
		setIsModalOpen( false );
		setIsOpen( false );
		dismissTimer.current = window.setTimeout(
			() => onDismiss && onDismiss(),
			prefersReducedMotion() ? 0 : COLLAPSE_DURATION
		);
	};

	return (
		<>
			<Collapse isOpen={ isOpen } className="rsk-dismissible-notice">
				<Notice status={ status } isDismissible={ false }>
					{ children }
				</Notice>
				<Button
					className="rsk-dismissible-notice__dismiss"
					size="small"
					icon={
						<svg
							xmlns="http://www.w3.org/2000/svg"
							viewBox="0 0 24 24"
							width="24"
							height="24"
							aria-hidden="true"
							focusable="false"
						>
							<path d="M12 13.06l3.712 3.713 1.061-1.06L13.061 12l3.712-3.712-1.06-1.06L12 10.938 8.288 7.227l-1.061 1.06L10.939 12l-3.712 3.712 1.06 1.061L12 13.061z" />
						</svg>
					}
					label={ dismissLabel }
					onClick={ () => setIsModalOpen( true ) }
				/>
			</Collapse>
			{ isModalOpen ? (
				<Modal
					title={ modalTitle }
					size="small"
					overlayClassName="rsk-portal"
					closeButtonLabel={ closeLabel }
					onRequestClose={ () => setIsModalOpen( false ) }
				>
					<Stack>
						<p>{ modalText }</p>
						<ButtonRow alignEnd>
							<Button
								variant="primary"
								onClick={ acknowledge }
								__next40pxDefaultSize
							>
								{ acknowledgeLabel }
							</Button>
						</ButtonRow>
					</Stack>
				</Modal>
			) : null }
		</>
	);
}

/* Required parts of every kit plugin -------------------------------------------------------------------- */

/**
 * The keep-data setting (Uninstall: plugin data). On by default: the settings and data stay when the plugin is
 * deleted. Turning it off asks first: a dialog explains what is deleted, and only its confirm button turns it off.
 *
 * @param {Object}                     props
 * @param {boolean}                    props.checked      Keep the data.
 * @param {(checked: boolean) => void} props.onChange     Called with the new value.
 * @param {string}                     props.label        Toggle label.
 * @param {string}                     [props.help]       Help text under the toggle while it is on.
 * @param {string}                     props.offWarning   Warning under the toggle while it is off.
 * @param {string}                     props.dialogTitle  Dialog title.
 * @param {string}                     props.dialogText   What happens when it is off and when it is on.
 * @param {string}                     props.confirmLabel Button that turns the setting off.
 * @param {string}                     props.cancelLabel  Button that keeps it on.
 * @return {Element} Toggle.
 */
export function KeepDataToggle( {
	checked,
	onChange,
	label,
	help,
	offWarning,
	dialogTitle,
	dialogText,
	confirmLabel,
	cancelLabel,
} ) {
	const [ isDialogOpen, setIsDialogOpen ] = useState( false );

	return (
		<>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ label }
				help={ checked ? help : undefined }
				checked={ checked }
				onChange={ ( next ) =>
					next ? onChange( true ) : setIsDialogOpen( true )
				}
			/>
			{ checked ? null : <FieldNote>{ offWarning }</FieldNote> }
			{ isDialogOpen ? (
				<Modal
					title={ dialogTitle }
					size="small"
					overlayClassName="rsk-portal"
					onRequestClose={ () => setIsDialogOpen( false ) }
				>
					<Stack>
						<p>{ dialogText }</p>
						<ButtonRow alignEnd>
							<Button
								variant="tertiary"
								onClick={ () => setIsDialogOpen( false ) }
								__next40pxDefaultSize
							>
								{ cancelLabel }
							</Button>
							<Button
								variant="primary"
								isDestructive
								onClick={ () => {
									setIsDialogOpen( false );
									onChange( false );
								} }
								__next40pxDefaultSize
							>
								{ confirmLabel }
							</Button>
						</ButtonRow>
					</Stack>
				</Modal>
			) : null }
		</>
	);
}

/**
 * The full-width setting: off by default (the plugin page is at most 1240px wide), on: the page fills the screen.
 * It sets the `rsk-app--fluid` class on the page root right away, easing the width change.
 *
 * Every plugin that uses the kit: save the value as a plugin option (`<prefix>_fluid_width`, so it is the same for
 * every user) and pass it to `RSPMEAC_Kit::render_root()` on **every** page of the plugin, so each page loads
 * in the right width.
 *
 * @param {Object}                     props
 * @param {boolean}                    props.checked  Full width.
 * @param {(checked: boolean) => void} props.onChange Called with the new value.
 * @param {string}                     props.label    Toggle label.
 * @param {string}                     [props.help]   Help text under the toggle.
 * @return {Element} Toggle.
 */
export function FluidWidthToggle( { checked, onChange, label, help } ) {
	const ref = useRef( null );

	useEffect( () => {
		const root = ref.current && ref.current.closest( '.rsk-app' );
		if ( root ) {
			root.classList.toggle( 'rsk-app--fluid', checked );
		}
	}, [ checked ] );

	const change = ( next ) => {
		const root = ref.current && ref.current.closest( '.rsk-app' );
		if ( root ) {
			root.classList.add( 'is-width-animated' );
		}
		onChange( next );
	};

	return (
		<div ref={ ref }>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ label }
				help={ help }
				checked={ checked }
				onChange={ change }
			/>
		</div>
	);
}

/**
 * Help page layout: the questions in a card on the left (two thirds), the Pro card (or other content) on the right
 * (one third), which stays in view while the page scrolls. On phones one column, the right column first.
 *
 * @param {Object}                    props
 * @param {string}                    props.title         Title of the questions card.
 * @param {string}                    [props.description] Description under the title.
 * @param {Array}                     props.items         Questions: `{ question, answer }` (see FaqList).
 * @param {import('react').ReactNode} [props.footer]      Under the questions, in the same card (for example SupportLinks).
 * @param {import('react').ReactNode} [props.aside]       Right column, for example an UpsellCard.
 * @return {Element} Layout.
 */
export function FaqLayout( { title, description, items, footer, aside } ) {
	return (
		<div className="rsk-grid rsk-grid--2-1">
			<Card title={ title } description={ description }>
				<FaqList items={ items } />
				{ footer ? (
					<div className="rsk-faq-layout__footer">{ footer }</div>
				) : null }
			</Card>
			{ aside ? (
				<div className="rsk-faq-layout__aside">{ aside }</div>
			) : null }
		</div>
	);
}

/**
 * Support links under the Help page questions: the official support (primary) and, for plugins on wordpress.org,
 * the plugin's support forum (tertiary). Both open in a new tab.
 *
 * @param {Object} props
 * @param {string} props.officialLabel Text of the official support button.
 * @param {string} props.officialUrl   Official support URL.
 * @param {string} [props.forumLabel]  Text of the forum button.
 * @param {string} [props.forumSlug]   The plugin's wordpress.org slug; without it (Pro plugins) there is no forum button.
 * @return {Element} Buttons.
 */
export function SupportLinks( {
	officialLabel,
	officialUrl,
	forumLabel,
	forumSlug,
} ) {
	return (
		<ButtonRow>
			<Button
				variant="primary"
				href={ safeUrl( officialUrl ) }
				target="_blank"
				__next40pxDefaultSize
			>
				{ officialLabel }
			</Button>
			{ forumSlug ? (
				<Button
					variant="tertiary"
					href={
						'https://wordpress.org/support/plugin/' +
						encodeURIComponent( forumSlug ) +
						'/'
					}
					target="_blank"
					__next40pxDefaultSize
				>
					{ forumLabel }
				</Button>
			) : null }
		</ButtonRow>
	);
}

/* Navigation -------------------------------------------------------------------------------------------- */

/**
 * Content of one tab: optional icon, the label, optional counter.
 *
 * @param {Object} props
 * @param {Object} props.tab Tab: `{ label, icon?, count? }`.
 * @return {Element} Content.
 */
function TabContent( { tab } ) {
	return (
		<>
			{ tab.icon ? (
				<KitIcon className="rsk-tabs__icon" icon={ tab.icon } />
			) : null }
			{ tab.label }
			{ undefined !== tab.count ? (
				<span className="rsk-tabs__count">{ tab.count }</span>
			) : null }
		</>
	);
}

/**
 * Accessible tabs (tablist with arrow-key navigation) in two styles: `folder` (default, tabs joined to a framed
 * panel) and `vertical` (side menu with icons for settings with many sections; up and down arrows).
 *
 * @param {Object}                                    props
 * @param {string}                                    props.label        Accessible name of the tab list.
 * @param {Array}                                     props.tabs         Tabs: `{ id, label, icon?, count? }` (icon: a Dashicon name).
 * @param {string}                                    [props.variant]    `folder` or `vertical`.
 * @param {string}                                    [props.initialTab] ID of the tab selected first.
 * @param {(ids: Array) => void}                      [props.onSelect]   Called with the selected tab ID.
 * @param {(id: string) => import('react').ReactNode} props.children     Called with the selected tab ID; returns the panel content.
 * @return {Element} Tabs.
 */
export function Tabs( {
	label,
	tabs,
	variant = 'folder',
	initialTab,
	onSelect,
	children,
} ) {
	const [ current, setCurrent ] = useState( initialTab || tabs[ 0 ].id );
	const base = useUniqueId( 'rsk-tabs' );
	const buttons = useRef( {} );
	const body = useRef();
	const previousHeight = useRef( 0 );
	const isVertical = 'vertical' === variant;

	// On a tab change the panel's height glides from the old content's height to the new one (the new content
	// fades in meanwhile); afterwards the height is free again, so the content can grow or shrink by itself.
	useLayoutEffect( () => {
		const element = body.current;
		const from = previousHeight.current;
		previousHeight.current = 0;
		if ( ! element || ! from || prefersReducedMotion() ) {
			return undefined;
		}
		const to = element.scrollHeight;
		if ( Math.abs( to - from ) < 2 ) {
			return undefined;
		}
		element.style.height = from + 'px';
		element.classList.add( 'is-resizing' );
		// Reading the height applies the start value before the target is set, so the change animates.
		element.getBoundingClientRect();
		element.style.height = to + 'px';
		const timer = window.setTimeout( () => {
			element.style.height = '';
			element.classList.remove( 'is-resizing' );
		}, COLLAPSE_DURATION );
		return () => {
			window.clearTimeout( timer );
			element.style.height = '';
			element.classList.remove( 'is-resizing' );
		};
	}, [ current ] );

	const select = ( id, focus = false ) => {
		if ( id !== current && body.current ) {
			previousHeight.current = body.current.offsetHeight;
		}
		setCurrent( id );
		if ( focus && buttons.current[ id ] ) {
			buttons.current[ id ].focus();
		}
		if ( onSelect ) {
			onSelect( id );
		}
	};

	const onKeyDown = ( event ) => {
		const index = tabs.findIndex( ( tab ) => tab.id === current );
		const moves = {
			[ isVertical ? 'ArrowDown' : 'ArrowRight' ]: 1,
			[ isVertical ? 'ArrowUp' : 'ArrowLeft' ]: -1,
			Home: -index,
			End: tabs.length - 1 - index,
		};
		if ( undefined === moves[ event.key ] ) {
			return;
		}
		event.preventDefault();
		select(
			tabs[ ( index + moves[ event.key ] + tabs.length ) % tabs.length ]
				.id,
			true
		);
	};

	return (
		<div className={ 'rsk-tabs is-' + variant }>
			<div
				className="rsk-tabs__list"
				role="tablist"
				aria-label={ label }
				aria-orientation={ isVertical ? 'vertical' : 'horizontal' }
			>
				{ tabs.map( ( tab ) => (
					<button
						key={ tab.id }
						ref={ ( element ) => {
							buttons.current[ tab.id ] = element;
						} }
						type="button"
						role="tab"
						id={ base + '-tab-' + tab.id }
						aria-controls={ base + '-panel' }
						aria-selected={ tab.id === current }
						tabIndex={ tab.id === current ? 0 : -1 }
						className={
							'rsk-tabs__tab' +
							( tab.id === current ? ' is-active' : '' )
						}
						onClick={ () => select( tab.id ) }
						onKeyDown={ onKeyDown }
					>
						<TabContent tab={ tab } />
					</button>
				) ) }
			</div>
			<div
				className="rsk-tabs__panel"
				role="tabpanel"
				id={ base + '-panel' }
				aria-labelledby={ base + '-tab-' + current }
				tabIndex={ 0 }
			>
				<div className="rsk-tabs__body" ref={ body }>
					{ /* The key remounts the content on a tab change, so its fade-in plays again. */ }
					<Fragment key={ current }>{ children( current ) }</Fragment>
				</div>
			</div>
		</div>
	);
}

/**
 * Tabs that are links (each tab is its own URL and page load), in the same styles as Tabs.
 *
 * @param {Object}                    props
 * @param {string}                    props.label      Accessible name of the navigation.
 * @param {Array}                     props.tabs       Tabs: `{ id, label, href, icon?, count? }`.
 * @param {string}                    props.current    ID of the current tab.
 * @param {string}                    [props.variant]  `folder` or `vertical`.
 * @param {import('react').ReactNode} [props.children] Content of the current tab.
 * @return {Element} Tabs.
 */
export function LinkTabs( {
	label,
	tabs,
	current,
	variant = 'folder',
	children,
} ) {
	return (
		<div className={ 'rsk-tabs is-' + variant }>
			<nav className="rsk-tabs__list" aria-label={ label }>
				{ tabs.map( ( tab ) => (
					<a
						key={ tab.id }
						href={ safeUrl( tab.href ) }
						className={
							'rsk-tabs__tab' +
							( tab.id === current ? ' is-active' : '' )
						}
						aria-current={ tab.id === current ? 'page' : undefined }
					>
						<TabContent tab={ tab } />
					</a>
				) ) }
			</nav>
			<div className="rsk-tabs__panel">{ children }</div>
		</div>
	);
}

/**
 * Page numbers to show: the first and last page, the current page with `siblings` pages on each side, and a gap
 * (`null`) where pages are left out. A gap of one page shows that page instead.
 *
 * @param {number} current  Current page.
 * @param {number} total    Number of pages.
 * @param {number} siblings Pages shown on each side of the current one.
 * @return {Array<number|null>} Pages and gaps.
 */
function pageWindow( current, total, siblings ) {
	const shown = [];
	let previous = 0;
	for ( let page = 1; page <= total; page++ ) {
		if (
			1 === page ||
			total === page ||
			Math.abs( page - current ) <= siblings
		) {
			if ( 2 === page - previous ) {
				shown.push( page - 1 );
			} else if ( page - previous > 2 ) {
				shown.push( null );
			}
			shown.push( page );
			previous = page;
		}
	}
	return shown;
}

/**
 * Pagination: previous and next buttons, a window of page numbers (first, last, current with its neighbors, gaps
 * as an ellipsis) and an optional "go to page" field for long lists.
 *
 * @param {Object}                   props
 * @param {number}                   props.current           Current page (from 1).
 * @param {number}                   props.total             Number of pages.
 * @param {(page: number) => void}   props.onChange          Called with the new page.
 * @param {string}                   props.label             Accessible name of the navigation.
 * @param {string}                   props.previousLabel     Previous button text.
 * @param {string}                   props.nextLabel         Next button text.
 * @param {number}                   [props.siblings=1]      Page numbers shown on each side of the current page.
 * @param {(page: number) => string} [props.pageLabel]       Returns the accessible name of a page button (for example "Page 3").
 * @param {string}                   [props.jumpLabel]       Label of the "go to page" field; the field is shown only with it.
 * @param {string}                   [props.jumpButtonLabel] Text of the button next to the field.
 * @return {Element|null} Pagination, nothing when there are no pages.
 */
export function Pagination( {
	current,
	total,
	onChange,
	label,
	previousLabel,
	nextLabel,
	siblings = 1,
	pageLabel,
	jumpLabel,
	jumpButtonLabel,
} ) {
	const jumpId = useUniqueId( 'rsk-page-jump' );
	const [ jumpValue, setJumpValue ] = useState( '' );
	if ( total < 1 ) {
		return null;
	}

	const goTo = ( page ) => {
		const target = Math.min( Math.max( 1, page ), total );
		if ( target !== current ) {
			onChange( target );
		}
	};

	return (
		<nav className="rsk-pagination" aria-label={ label }>
			<Button
				variant="tertiary"
				size="compact"
				icon={ <KitIcon icon="arrow-left-alt2" /> }
				label={ previousLabel }
				disabled={ current <= 1 }
				onClick={ () => goTo( current - 1 ) }
			/>
			{ pageWindow( current, total, siblings ).map( ( page, index ) =>
				null === page ? (
					<span
						key={ 'gap-' + index }
						className="rsk-pagination__gap"
						aria-hidden="true"
					>
						…
					</span>
				) : (
					<Button
						key={ page }
						variant={ page === current ? 'primary' : 'tertiary' }
						size="compact"
						aria-label={ pageLabel ? pageLabel( page ) : undefined }
						aria-current={ page === current ? 'page' : undefined }
						onClick={ () => goTo( page ) }
					>
						{ page }
					</Button>
				)
			) }
			<Button
				variant="tertiary"
				size="compact"
				icon={ <KitIcon icon="arrow-right-alt2" /> }
				label={ nextLabel }
				disabled={ current >= total }
				onClick={ () => goTo( current + 1 ) }
			/>
			{ jumpLabel ? (
				<form
					className="rsk-pagination__jump"
					onSubmit={ ( event ) => {
						event.preventDefault();
						const page = parseInt( jumpValue, 10 );
						if ( ! Number.isNaN( page ) ) {
							goTo( page );
							setJumpValue( '' );
						}
					} }
				>
					<label htmlFor={ jumpId }>{ jumpLabel }</label>
					<input
						id={ jumpId }
						className="rsk-pagination__input"
						type="number"
						inputMode="numeric"
						min="1"
						max={ total }
						placeholder={ String( current ) }
						value={ jumpValue }
						onChange={ ( event ) =>
							setJumpValue( event.target.value )
						}
					/>
					<Button variant="secondary" size="compact" type="submit">
						{ jumpButtonLabel }
					</Button>
				</form>
			) : null }
		</nav>
	);
}

/* Tables ------------------------------------------------------------------------------------------------ */

/**
 * Filter button in a column header with its popover. An active filter shows a filled filter icon with a dot (not
 * only a color change) and can have its own accessible name.
 *
 * @param {Object}                    props
 * @param {string}                    props.label    Accessible name of the button.
 * @param {boolean}                   props.isActive Whether the column is filtered.
 * @param {import('react').ReactNode} props.children Filter controls.
 * @return {Element} Filter.
 */
function ColumnFilter( { label, isActive, children } ) {
	return (
		<Dropdown
			className="rsk-table__filter"
			popoverProps={ {
				placement: 'bottom-start',
				className: 'rsk-portal',
			} }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<Button
					size="small"
					className={ isActive ? 'is-filtered' : undefined }
					icon={
						<>
							<KitIcon icon="filter" />
							{ isActive ? (
								<span
									className="rsk-table__filter-dot"
									aria-hidden="true"
								/>
							) : null }
						</>
					}
					label={ label }
					aria-expanded={ isOpen }
					onClick={ onToggle }
				/>
			) }
			renderContent={ () => (
				<div className="rsk-table__filter-content">{ children }</div>
			) }
		/>
	);
}

/**
 * Row actions under the first cell of a row, separated by bars like the WordPress list tables. An action with an
 * `href` is a link; one without is a button. A disabled action is a disabled button.
 *
 * @param {Object} props
 * @param {Array}  props.actions Actions: `{ label, href?, onClick?( row ), isDestructive?, disabled? }`.
 * @param {Object} props.row     The row.
 * @return {Element} Actions.
 */
function RowActions( { actions, row } ) {
	return (
		<span className="rsk-row-actions">
			{ actions.map( ( action ) => {
				const className = action.isDestructive
					? 'is-destructive'
					: undefined;
				if ( action.href && ! action.disabled ) {
					return (
						<a
							key={ action.label }
							href={ safeUrl( action.href ) }
							className={ className }
							onClick={ ( event ) => {
								if ( action.onClick ) {
									event.preventDefault();
									action.onClick( row );
								}
							} }
						>
							{ action.label }
						</a>
					);
				}
				return (
					<button
						key={ action.label }
						type="button"
						className={ className }
						disabled={ action.disabled }
						onClick={ () =>
							action.onClick && action.onClick( row )
						}
					>
						{ action.label }
					</button>
				);
			} ) }
		</span>
	);
}

/**
 * Icon buttons for an Actions column of a DataTable (put them in the column's `render`, and give the column the
 * `rsk-table__actions` class, so its cells have the padding that lines the buttons up). Each button's name is its
 * `label`: the accessible name and the tooltip on hover and keyboard focus.
 *
 * @param {Object}        props
 * @param {Array<Object>} props.actions Actions: `{ label, icon, fallbackIcon?, onClick?, href?, isDestructive?,
 *                                      disabled? }` (`icon`: a Dashicon name, for example `edit`, or a key the plugin
 *                                      set an SVG for with `fallbackIcon` as the Dashicon before WordPress 7.2; with
 *                                      `href` the action is a link that looks like the buttons).
 * @return {Element} Buttons.
 */
export function IconActions( { actions } ) {
	return (
		<span className="rsk-icon-actions">
			{ actions.map( ( action ) => (
				<Button
					key={ action.label }
					size="compact"
					icon={
						<KitIcon
							icon={ action.icon }
							fallbackIcon={ action.fallbackIcon }
						/>
					}
					label={ action.label }
					showTooltip
					isDestructive={ action.isDestructive }
					disabled={ action.disabled }
					href={ action.href ? safeUrl( action.href ) : undefined }
					onClick={ action.onClick }
				/>
			) ) }
		</span>
	);
}

/**
 * Data table: optional row selection, sortable and filterable columns, row actions under the first column,
 * striped rows, and an optional detail row under one row (inline edit).
 *
 * @param {Object}                                     props
 * @param {Array}                                      props.columns          Columns: `{ key, label, isNumeric?, isSortable?, className?, render?( row ),
 *                                                                            filter?, filterLabel?, isFiltered?, filterActiveLabel? }` (`filter`:
 *                                                                            controls shown in a popover; `isFiltered` marks the active filter,
 *                                                                            `filterActiveLabel` is the button's accessible name then).
 * @param {Array}                                      props.rows             Rows (objects with an `id`).
 * @param {Object}                                     [props.sort]           Current sort: `{ key, direction: 'ascending'|'descending' }`.
 * @param {(key: string) => void}                      [props.onSort]         Called with the column key.
 * @param {Array}                                      [props.selected]       Selected row IDs; omit to hide the checkboxes.
 * @param {(ids: Array) => void}                       [props.onSelect]       Called with the new list of selected IDs.
 * @param {string}                                     [props.selectAllLabel] Accessible name of the select-all checkbox.
 * @param {(row: Object) => string}                    [props.rowLabel]       Returns the accessible name of a row checkbox.
 * @param {(row: Object) => Array<Object>}             [props.rowActions]     Returns the actions of a row (see RowActions).
 * @param {string|number}                              [props.expandedRowId]  ID of the row whose detail row is open.
 * @param {(row: Object) => import('react').ReactNode} [props.renderExpanded] Returns the content of the open detail row.
 * @param {import('react').ReactNode}                  [props.emptyText]      Shown in one full-width row under the header when there are no rows
 *                                                                            (the header and its filters stay usable).
 * @param {boolean}                                    [props.isLoading]      Rows are being loaded: the table is busy, the current rows stay
 *                                                                            visible, dimmed, with a spinner and `loadingLabel`.
 * @param {string}                                     [props.loadingLabel]   Text of the loading indicator (also announced).
 * @param {boolean}                                    [props.isCompact]      Compact view: less padding, lower rows (long lists to scan).
 * @param {boolean}                                    [props.isMiddle]       Cell content vertically centred (tables without row actions under the
 *                                                                            first column, where rows do not grow on hover).
 * @return {Element} Table.
 */
export function DataTable( {
	columns,
	rows,
	sort,
	onSort,
	selected,
	onSelect,
	selectAllLabel,
	rowLabel,
	rowActions,
	expandedRowId,
	renderExpanded,
	emptyText,
	isLoading = false,
	loadingLabel,
	isCompact = false,
	isMiddle = false,
} ) {
	const selectable = Array.isArray( selected ) && onSelect;
	const allSelected =
		selectable && rows.length > 0 && selected.length === rows.length;
	const columnCount = columns.length + ( selectable ? 1 : 0 );
	const cellClass = ( column, isSorted = false ) =>
		[
			column.isNumeric ? 'rsk-table__num' : '',
			column.className || '',
			isSorted
				? 'sorted ' +
					( 'ascending' === sort.direction ? 'asc' : 'desc' )
				: '',
		]
			.filter( Boolean )
			.join( ' ' ) || undefined;

	return (
		<div
			className={ 'rsk-table-wrap' + ( isLoading ? ' is-loading' : '' ) }
		>
			<p className="rsk-table__status" role="status">
				{ isLoading ? (
					<>
						<Spinner />
						{ loadingLabel }
					</>
				) : null }
			</p>
			<table
				className={
					'rsk-table' +
					( isCompact ? ' rsk-table--compact' : '' ) +
					( isMiddle ? ' rsk-table--middle' : '' )
				}
				aria-busy={ isLoading || undefined }
			>
				<thead>
					<tr>
						{ selectable ? (
							<td className="rsk-table__check">
								<input
									type="checkbox"
									aria-label={ selectAllLabel }
									checked={ allSelected }
									ref={ ( input ) => {
										if ( input ) {
											input.indeterminate =
												selected.length > 0 &&
												! allSelected;
										}
									} }
									onChange={ ( event ) =>
										onSelect(
											event.target.checked
												? rows.map( ( row ) => row.id )
												: []
										)
									}
								/>
							</td>
						) : null }
						{ columns.map( ( column ) => {
							const isSorted =
								Boolean( sort ) && sort.key === column.key;
							return (
								<th
									key={ column.key }
									scope="col"
									className={ cellClass( column, isSorted ) }
									aria-sort={
										isSorted ? sort.direction : undefined
									}
								>
									{ column.isSortable && onSort ? (
										<button
											type="button"
											className={
												'rsk-table__sort' +
												( isSorted ? ' is-sorted' : '' )
											}
											onClick={ () =>
												onSort( column.key )
											}
										>
											{ column.label }
											<span
												className="sorting-indicators"
												aria-hidden="true"
											>
												<span className="sorting-indicator asc" />
												<span className="sorting-indicator desc" />
											</span>
										</button>
									) : (
										column.label
									) }
									{ column.filter ? (
										<ColumnFilter
											label={
												column.isFiltered &&
												column.filterActiveLabel
													? column.filterActiveLabel
													: column.filterLabel
											}
											isActive={ Boolean(
												column.isFiltered
											) }
										>
											{ column.filter }
										</ColumnFilter>
									) : null }
								</th>
							);
						} ) }
					</tr>
				</thead>
				<tbody>
					{ 0 === rows.length && ( emptyText || isLoading ) ? (
						<tr className="rsk-table__empty-row">
							<td colSpan={ columnCount }>
								{ isLoading ? null : emptyText }
							</td>
						</tr>
					) : null }
					{ rows.map( ( row ) => {
						const isSelected =
							selectable && selected.includes( row.id );
						const actions = rowActions ? rowActions( row ) : [];
						return (
							<Fragment key={ row.id }>
								<tr
									className={
										isSelected ? 'is-selected' : undefined
									}
								>
									{ selectable ? (
										<td className="rsk-table__check">
											<input
												type="checkbox"
												aria-label={
													rowLabel
														? rowLabel( row )
														: String( row.id )
												}
												checked={ isSelected }
												onChange={ ( event ) =>
													onSelect(
														event.target.checked
															? [
																	...selected,
																	row.id,
																]
															: selected.filter(
																	( id ) =>
																		id !==
																		row.id
																)
													)
												}
											/>
										</td>
									) : null }
									{ columns.map( ( column, index ) => (
										<td
											key={ column.key }
											className={ cellClass( column ) }
										>
											{ column.render
												? column.render( row )
												: row[ column.key ] }
											{ 0 === index && actions.length ? (
												<RowActions
													actions={ actions }
													row={ row }
												/>
											) : null }
										</td>
									) ) }
								</tr>
								{ renderExpanded ? (
									<ExpandedRow
										isOpen={ expandedRowId === row.id }
										columnCount={ columnCount }
										render={ () => renderExpanded( row ) }
									/>
								) : null }
							</Fragment>
						);
					} ) }
				</tbody>
			</table>
		</div>
	);
}

/**
 * Table of checkboxes: one row per item, one column per option (for example fonts x active / preload).
 *
 * @param {Object}                                  props
 * @param {string}                                  props.caption       Table caption (read by screen readers).
 * @param {string}                                  props.rowHeader     Header of the first column.
 * @param {Array}                                   props.rows          Rows: `{ id, label, extra? }` (`extra` is shown under the label).
 * @param {Array}                                   props.columns       Columns: `{ id, label }`.
 * @param {Object}                                  props.value         Checked options per row: `{ rowId: [ columnId, ... ] }`.
 * @param {(value: Object) => void}                 props.onChange      Called with the new value.
 * @param {(row: Object, column: Object) => string} props.checkboxLabel Returns the accessible name of a checkbox: `( row, column ) => string`.
 * @return {Element} Table.
 */
export function CheckboxMatrix( {
	caption,
	rowHeader,
	rows,
	columns,
	value,
	onChange,
	checkboxLabel,
} ) {
	const toggle = ( rowId, columnId, isOn ) => {
		const current = value[ rowId ] || [];
		onChange( {
			...value,
			[ rowId ]: isOn
				? [ ...current, columnId ]
				: current.filter( ( id ) => id !== columnId ),
		} );
	};

	return (
		<div className="rsk-table-wrap">
			<table className="rsk-table rsk-matrix">
				<caption className="screen-reader-text">{ caption }</caption>
				<thead>
					<tr>
						<th scope="col">{ rowHeader }</th>
						{ columns.map( ( column ) => (
							<th
								scope="col"
								key={ column.id }
								className="rsk-matrix__option"
							>
								{ column.label }
							</th>
						) ) }
					</tr>
				</thead>
				<tbody>
					{ rows.map( ( row ) => (
						<tr key={ row.id }>
							<th scope="row">
								{ row.label }
								{ row.extra ? (
									<span className="rsk-matrix__extra">
										{ row.extra }
									</span>
								) : null }
							</th>
							{ columns.map( ( column ) => (
								<td
									key={ column.id }
									className="rsk-matrix__option"
								>
									<input
										type="checkbox"
										aria-label={ checkboxLabel(
											row,
											column
										) }
										checked={ (
											value[ row.id ] || []
										).includes( column.id ) }
										onChange={ ( event ) =>
											toggle(
												row.id,
												column.id,
												event.target.checked
											)
										}
									/>
								</td>
							) ) }
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

/* Files and media ---------------------------------------------------------------------------------------- */

/**
 * Formats a file size in the page language (for example "12 kB" or "1.4 MB"), in 1024 steps like WordPress
 * (`size_format()`), so the limits match the ones PHP shows.
 *
 * @param {number} bytes Size in bytes.
 * @return {string} Size.
 */
function formatFileSize( bytes ) {
	const locale = document.documentElement.lang || undefined;
	const units = [ 'byte', 'kilobyte', 'megabyte', 'gigabyte' ];
	let size = bytes;
	let unit = 0;
	while ( size >= 1024 && unit < units.length - 1 ) {
		size /= 1024;
		unit++;
	}

	return new Intl.NumberFormat( locale, {
		style: 'unit',
		unit: units[ unit ],
		unitDisplay: 'short',
		maximumFractionDigits: unit > 1 ? 1 : 0,
	} ).format( size );
}

/**
 * Upload limits: `{ maxSize, types, minWidth, minHeight, maxWidth, maxHeight }`. Build them in PHP with
 * `<Prefix>_Kit::upload_limits()`: by default the hosting's upload limit and every file type WordPress allows; a
 * plugin narrows them per field (size, file types, image resolution).
 *
 * These checks run in the browser only, to tell the user early. WordPress still checks the hosting limit and the
 * allowed types on upload; a stricter rule that must hold needs the plugin's own upload route with
 * `<Prefix>_Kit::validate_upload()` (see the security rule).
 *
 * @typedef {Object} UploadLimits
 * @property {number}   [maxSize]   Size limit in bytes (0: none).
 * @property {string[]} [types]     Allowed extensions without the dot (empty: every type WordPress allows).
 * @property {number}   [minWidth]  Smallest image width in pixels (0: none).
 * @property {number}   [minHeight] Smallest image height in pixels (0: none).
 * @property {number}   [maxWidth]  Largest image width in pixels (0: none).
 * @property {number}   [maxHeight] Largest image height in pixels (0: none).
 */

/**
 * Normalizes the allowed extensions: lowercase, without the leading dot.
 *
 * @param {UploadLimits} limits Upload limits.
 * @return {string[]} Extensions.
 */
function allowedTypes( limits ) {
	return ( ( limits && limits.types ) || [] )
		.map( ( type ) =>
			String( type ).trim().toLowerCase().replace( /^\./, '' )
		)
		.filter( Boolean );
}

/**
 * Builds the `accept` attribute of the file input from the limits.
 *
 * @param {UploadLimits} limits Upload limits.
 * @return {string|undefined} For example `.jpg,.png`, or undefined when every type is allowed.
 */
function acceptAttribute( limits ) {
	const types = allowedTypes( limits );
	return types.length
		? types.map( ( type ) => '.' + type ).join( ',' )
		: undefined;
}

/**
 * Puts values into a message from PHP (`%s`, `%1$s`, `%2$s`); the message itself is already translated.
 *
 * @param {string}   message Message with placeholders.
 * @param {string[]} values  Values in placeholder order.
 * @return {string} Message.
 */
function fillMessage( message, values ) {
	let index = 0;
	return String( message || '' ).replace(
		/%(?:(\d+)\$)?s/g,
		( match, position ) => {
			const value = position
				? values[ Number( position ) - 1 ]
				: values[ index++ ];
			return undefined === value ? match : String( value );
		}
	);
}

/**
 * Reads the pixel size of an image file.
 *
 * @param {File} file Image file.
 * @return {Promise<{width: number, height: number}|null>} Size, or null when the browser cannot read it.
 */
function readImageSize( file ) {
	return new Promise( ( resolve ) => {
		if ( ! file.type || 0 !== file.type.indexOf( 'image/' ) ) {
			resolve( null );
			return;
		}
		const url = window.URL.createObjectURL( file );
		const image = new window.Image();
		image.onload = () => {
			window.URL.revokeObjectURL( url );
			resolve(
				image.naturalWidth
					? { width: image.naturalWidth, height: image.naturalHeight }
					: null
			);
		};
		image.onerror = () => {
			window.URL.revokeObjectURL( url );
			resolve( null );
		};
		image.src = url;
	} );
}

/**
 * Checks a chosen file against the upload limits.
 *
 * @param {File}         file   Chosen file.
 * @param {UploadLimits} limits Upload limits.
 * @param {Object}       errors Messages from PHP: `{ type, size, minDimensions, maxDimensions }`; `size` may
 *                              hold `%s` (the limit), the dimension messages `%1$s` and `%2$s` (width, height).
 * @return {Promise<string>} Error message, or an empty string when the file is allowed.
 */
export function checkUpload( file, limits, errors ) {
	const rules = limits || {};
	const types = allowedTypes( rules );
	const name = file.name.toLowerCase();
	const extension =
		-1 === name.lastIndexOf( '.' )
			? ''
			: name.slice( name.lastIndexOf( '.' ) + 1 );
	if ( types.length && ! types.includes( extension ) ) {
		return Promise.resolve( errors.type );
	}
	if ( rules.maxSize && file.size > rules.maxSize ) {
		return Promise.resolve(
			fillMessage( errors.size, [ formatFileSize( rules.maxSize ) ] )
		);
	}
	if (
		! rules.minWidth &&
		! rules.minHeight &&
		! rules.maxWidth &&
		! rules.maxHeight
	) {
		return Promise.resolve( '' );
	}

	return readImageSize( file ).then( ( size ) => {
		if ( ! size ) {
			return '';
		}
		const number = ( value ) =>
			new Intl.NumberFormat(
				document.documentElement.lang || undefined
			).format( value );
		if (
			( rules.minWidth && size.width < rules.minWidth ) ||
			( rules.minHeight && size.height < rules.minHeight )
		) {
			return fillMessage( errors.minDimensions, [
				number( rules.minWidth || 0 ),
				number( rules.minHeight || 0 ),
			] );
		}
		if (
			( rules.maxWidth && size.width > rules.maxWidth ) ||
			( rules.maxHeight && size.height > rules.maxHeight )
		) {
			return fillMessage( errors.maxDimensions, [
				number( rules.maxWidth || 0 ),
				number( rules.maxHeight || 0 ),
			] );
		}
		return '';
	} );
}

/**
 * Uploads a file to the WordPress Media Library through the REST API.
 *
 * @param {File} file File to upload.
 * @return {Promise<Object>} The new attachment: `{ id, url, filename }` (url: thumbnail when there is one).
 */
export function uploadToMediaLibrary( file ) {
	const body = new window.FormData();
	body.append( 'file', file, file.name );

	return apiFetch( { path: '/wp/v2/media', method: 'POST', body } ).then(
		( attachment ) => {
			const sizes =
				attachment.media_details && attachment.media_details.sizes;
			return {
				id: attachment.id,
				url:
					sizes && sizes.thumbnail
						? sizes.thumbnail.source_url
						: attachment.source_url,
				filename: file.name,
			};
		}
	);
}

/**
 * Simple file field: a button, then the chosen file with its size and a remove button. Checks the type and the
 * size; the parent decides what happens with the file (read it, upload it) and can show a busy state meanwhile.
 *
 * @param {Object}                    props
 * @param {string}                    props.label       Field label.
 * @param {string}                    props.buttonLabel Button text.
 * @param {UploadLimits}              [props.limits]    Upload limits (default: none in the browser).
 * @param {Object}                    props.errors      Messages: `{ type, size, minDimensions, maxDimensions }`.
 * @param {File|null}                 props.file        The chosen file.
 * @param {(file: File|null) => void} props.onChange    Called with the chosen file, or null when removed.
 * @param {boolean}                   [props.isBusy]    Shows the spinner and the busy text.
 * @param {string}                    [props.busyText]  Busy text (for example "Loading…").
 * @param {string}                    props.removeLabel Accessible name of the remove button.
 * @param {string}                    [props.help]      Help text.
 * @param {string}                    [props.message]   Result message from the parent (for example "3 settings read").
 * @return {Element} Field.
 */
export function FileField( {
	label,
	buttonLabel,
	limits,
	errors,
	file,
	onChange,
	isBusy = false,
	busyText,
	removeLabel,
	help,
	message,
} ) {
	const [ error, setError ] = useState( '' );

	return (
		<fieldset className="rsk-file">
			<legend className="rsk-file__label">{ label }</legend>
			{ file ? (
				<div className="rsk-file__chosen">
					<KitIcon icon="media-default" />
					<span className="rsk-file__name">{ file.name }</span>
					<span className="rsk-muted">
						{ formatFileSize( file.size ) }
					</span>
					<Button
						icon={ <KitIcon icon="trash" /> }
						label={ removeLabel }
						isDestructive
						size="small"
						onClick={ () => onChange( null ) }
					/>
				</div>
			) : (
				<FormFileUpload
					__next40pxDefaultSize
					variant="secondary"
					accept={ acceptAttribute( limits ) }
					onChange={ ( event ) => {
						const chosen = event.target.files[ 0 ];
						event.target.value = '';
						if ( ! chosen ) {
							return;
						}
						checkUpload( chosen, limits, errors ).then(
							( problem ) => {
								setError( problem );
								if ( ! problem ) {
									onChange( chosen );
								}
							}
						);
					} }
				>
					{ buttonLabel }
				</FormFileUpload>
			) }
			<span className="rsk-file__status" role="status">
				{ isBusy ? (
					<>
						<Spinner />
						{ busyText }
					</>
				) : (
					message
				) }
			</span>
			{ error ? (
				<p className="rsk-help rsk-help--error">{ error }</p>
			) : null }
			{ help ? <p className="rsk-help">{ help }</p> : null }
		</fieldset>
	);
}

/**
 * Upload of several files: drag and drop onto the area (WordPress DropZone) or choose them with the button. Each
 * file shows its own state: uploading (spinner), done, or failed with the reason.
 *
 * @param {Object}                          props
 * @param {string}                          props.label        Field label.
 * @param {string}                          props.instructions Text in the area (for example "Drag files here").
 * @param {string}                          props.buttonLabel  Button text.
 * @param {UploadLimits}                    [props.limits]     Upload limits per file.
 * @param {Object}                          props.errors       Messages: `{ type, size, minDimensions,
 *                                                             maxDimensions }`.
 * @param {(file: File) => Promise<Object>} props.onUpload     Uploads one file; rejects with an Error on failure.
 * @param {Object}                          props.statusLabels Texts: `{ uploading, done }`.
 * @param {string}                          [props.help]       Help text.
 * @return {Element} Upload area.
 */
export function DropZoneUpload( {
	label,
	instructions,
	buttonLabel,
	limits,
	errors,
	onUpload,
	statusLabels,
	help,
} ) {
	const [ files, setFiles ] = useState( [] );
	const nextId = useRef( 1 );

	const update = ( id, changes ) =>
		setFiles( ( current ) =>
			current.map( ( item ) =>
				item.id === id ? { ...item, ...changes } : item
			)
		);

	const add = ( chosen ) => {
		Array.from( chosen ).forEach( ( file ) => {
			const id = nextId.current++;
			setFiles( ( current ) => [
				...current,
				{
					id,
					name: file.name,
					size: file.size,
					status: 'uploading',
					message: '',
				},
			] );
			checkUpload( file, limits, errors ).then( ( problem ) => {
				if ( problem ) {
					update( id, { status: 'error', message: problem } );
					return;
				}
				Promise.resolve( onUpload( file ) )
					.then( () =>
						update( id, {
							status: 'done',
							message: statusLabels.done,
						} )
					)
					.catch( ( failure ) =>
						update( id, {
							status: 'error',
							message:
								failure && failure.message
									? failure.message
									: '',
						} )
					);
			} );
		} );
	};

	const icons = { done: 'yes-alt', error: 'warning' };

	return (
		<fieldset className="rsk-dropzone">
			<legend className="rsk-file__label">{ label }</legend>
			<div className="rsk-dropzone__area">
				<DropZone onFilesDrop={ add } />
				<KitIcon icon="upload" />
				<span>{ instructions }</span>
				<FormFileUpload
					__next40pxDefaultSize
					variant="secondary"
					accept={ acceptAttribute( limits ) }
					multiple
					onChange={ ( event ) => {
						add( event.target.files );
						event.target.value = '';
					} }
				>
					{ buttonLabel }
				</FormFileUpload>
			</div>
			{ help ? <p className="rsk-help">{ help }</p> : null }
			{ files.length ? (
				<ul className="rsk-dropzone__files">
					{ files.map( ( item ) => (
						<li key={ item.id } className={ 'is-' + item.status }>
							{ 'uploading' === item.status ? (
								<Spinner />
							) : (
								<KitIcon icon={ icons[ item.status ] } />
							) }
							<span className="rsk-file__name">
								{ item.name }
							</span>
							<span className="rsk-muted">
								{ formatFileSize( item.size ) }
							</span>
							<span
								className="rsk-dropzone__message"
								role="status"
							>
								{ 'uploading' === item.status
									? statusLabels.uploading
									: item.message }
							</span>
						</li>
					) ) }
				</ul>
			) : null }
		</fieldset>
	);
}

/**
 * Image or media file from the WordPress Media Library, with a preview, Replace and Remove; next to the library
 * button a simple upload from the computer. The page loads the media library in PHP with
 * RSPMEAC_Kit::enqueue_media().
 *
 * @param {Object}                          props
 * @param {string}                          props.label      Field label.
 * @param {Object|null}                     props.value      Chosen file: `{ id, url, filename }`.
 * @param {(value: Object|null) => void}    props.onChange   Called with the chosen file, or null when removed.
 * @param {string}                          [props.type]     Media type in the library (default `image`).
 * @param {Object}                          props.labels     Texts: `{ choose, frameTitle, frameButton, replace,
 *                                                           remove, upload, uploading, preview }`.
 * @param {UploadLimits}                    [props.limits]   Upload limits of the upload button.
 * @param {Object}                          props.errors     Messages: `{ type, size, minDimensions,
 *                                                           maxDimensions }`.
 * @param {(file: File) => Promise<Object>} [props.onUpload] Uploads a file (default: uploadToMediaLibrary).
 * @param {string}                          [props.help]     Help text.
 * @return {Element} Field.
 */
export function MediaField( {
	label,
	value,
	onChange,
	type = 'image',
	labels,
	limits,
	errors,
	onUpload = uploadToMediaLibrary,
	help,
} ) {
	const [ isUploading, setIsUploading ] = useState( false );
	const [ error, setError ] = useState( '' );

	const openLibrary = () => {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		const frame = window.wp.media( {
			title: labels.frameTitle,
			button: { text: labels.frameButton },
			library: { type },
			multiple: false,
		} );
		frame.on( 'select', () => {
			const attachment = frame
				.state()
				.get( 'selection' )
				.first()
				.toJSON();
			const sizes = attachment.sizes || {};
			onChange( {
				id: attachment.id,
				url: sizes.thumbnail ? sizes.thumbnail.url : attachment.url,
				filename: attachment.filename,
			} );
		} );
		frame.open();
	};

	const upload = ( event ) => {
		const file = event.target.files[ 0 ];
		event.target.value = '';
		if ( ! file ) {
			return;
		}
		setError( '' );
		setIsUploading( true );
		checkUpload( file, limits, errors )
			.then( ( problem ) => {
				if ( problem ) {
					setError( problem );
					return undefined;
				}
				return Promise.resolve( onUpload( file ) ).then( onChange );
			} )
			.catch( ( failure ) =>
				setError( failure && failure.message ? failure.message : '' )
			)
			.finally( () => setIsUploading( false ) );
	};

	return (
		<fieldset className="rsk-media">
			<legend className="rsk-file__label">{ label }</legend>
			{ value ? (
				<div className="rsk-media__chosen">
					{ 'image' === type ? (
						<img
							className="rsk-media__preview"
							src={ value.url }
							alt={ labels.preview }
						/>
					) : (
						<KitIcon icon="media-default" />
					) }
					<span className="rsk-file__name">{ value.filename }</span>
				</div>
			) : null }
			<ButtonRow>
				<Button
					variant="secondary"
					onClick={ openLibrary }
					__next40pxDefaultSize
				>
					{ value ? labels.replace : labels.choose }
				</Button>
				{ value ? (
					<Button
						variant="tertiary"
						isDestructive
						onClick={ () => onChange( null ) }
						__next40pxDefaultSize
					>
						{ labels.remove }
					</Button>
				) : (
					<FormFileUpload
						__next40pxDefaultSize
						variant="tertiary"
						accept={ acceptAttribute( limits ) }
						onChange={ upload }
					>
						{ labels.upload }
					</FormFileUpload>
				) }
				<span className="rsk-file__status" role="status">
					{ isUploading ? (
						<>
							<Spinner />
							{ labels.uploading }
						</>
					) : null }
				</span>
			</ButtonRow>
			{ error ? (
				<p className="rsk-help rsk-help--error">{ error }</p>
			) : null }
			{ help ? <p className="rsk-help">{ help }</p> : null }
		</fieldset>
	);
}

/**
 * Progress bar with the percentage inside (for special cases, for example a long import). The filled part shows
 * the percentage in white, the rest in dark text.
 *
 * @param {Object} props
 * @param {string} props.label Accessible name (what is in progress).
 * @param {number} props.value Current value.
 * @param {number} [props.max] Maximum (default 100).
 * @return {Element} Progress bar.
 */
export function ProgressBar( { label, value, max = 100 } ) {
	const percent = Math.max(
		0,
		Math.min( 100, Math.round( ( value / max ) * 100 ) )
	);
	const text = new Intl.NumberFormat(
		document.documentElement.lang || undefined,
		{
			style: 'percent',
		}
	).format( percent / 100 );

	return (
		<div
			className="rsk-progressbar"
			role="progressbar"
			aria-label={ label }
			aria-valuemin={ 0 }
			aria-valuemax={ 100 }
			aria-valuenow={ percent }
		>
			<span className="rsk-progressbar__text">{ text }</span>
			<span
				className="rsk-progressbar__fill"
				aria-hidden="true"
				style={ {
					clipPath: 'inset(0 ' + ( 100 - percent ) + '% 0 0)',
				} }
			>
				{ text }
			</span>
		</div>
	);
}
