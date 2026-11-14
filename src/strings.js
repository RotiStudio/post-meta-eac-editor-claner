/**
 * Access to the strings and data printed by PHP (translated there; JavaScript never translates).
 */

const strings = window.rspmeacI18n || {};
const data = window.rspmeacApp || {};

/**
 * Returns a translated string by key. A missing key returns the key itself, so it shows up during development.
 *
 * @param {string} key String key.
 * @return {string} Translated string.
 */
export function t( key ) {
	return Object.prototype.hasOwnProperty.call( strings, key )
		? strings[ key ]
		: key;
}

/**
 * Returns a value of the page data object.
 *
 * @param {string} key Data key.
 * @return {string|number|boolean|Object|Array} Value.
 */
export function pageData( key ) {
	return data[ key ];
}

/**
 * Fills the numbered (`%1$s`) or plain (`%s`) placeholders of a translated string.
 *
 * @param {string}             text   Text with placeholders.
 * @param {...(string|number)} values Values, in placeholder order.
 * @return {string} Text.
 */
export function fill( text, ...values ) {
	let next = 0;

	return String( text ).replace(
		/%%|%(?:(\d+)\$)?s/g,
		( match, position ) => {
			if ( '%%' === match ) {
				return '%';
			}
			const index = position ? Number( position ) - 1 : next++;

			return index < values.length ? String( values[ index ] ) : match;
		}
	);
}

let numberFormat = null;

/**
 * Formats a whole number for the user's language (thousands separators).
 *
 * @param {number} value Number.
 * @return {string} Formatted number.
 */
export function formatNumber( value ) {
	if ( ! numberFormat ) {
		try {
			numberFormat = new Intl.NumberFormat( data.locale || undefined );
		} catch {
			numberFormat = new Intl.NumberFormat();
		}
	}

	return numberFormat.format( value );
}
