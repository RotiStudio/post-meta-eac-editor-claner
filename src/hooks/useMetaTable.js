/**
 * State of the Post Meta table: query (page, sort, filters, search) in the URL, the loaded page, and row updates.
 */

import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { request } from '../api';

/**
 * URL parameters of the query (the names of the PHP table, so old bookmarks keep working).
 */
const PARAMS = {
	page: 'paged',
	orderby: 'orderby',
	order: 'order',
	filter_meta_key: 'filter_meta_key',
	filter_post_type_s: 'filter_post_type_s',
	filter_source: 'filter_source',
	filter_post_type: 'filter_post_type',
	search: 'rspmeac_s',
	search_in: 'rspmeac_s_in',
	search_key: 'rspmeac_s_key',
	search_source: 'rspmeac_s_source',
};

const ORDERBY = [ 'meta_key', 'source', 'count', 'size' ];
const SEARCH_IN = [ 'all', 'meta_key', 'post_type', 'field_content' ];

/**
 * Empty query.
 *
 * @return {Object} Query.
 */
export function defaultQuery() {
	return {
		page: 1,
		orderby: 'meta_key',
		order: 'asc',
		filter_meta_key: '',
		filter_post_type_s: '',
		filter_source: '',
		filter_post_type: '',
		search: '',
		search_in: 'all',
		search_key: '',
		search_source: '',
	};
}

/**
 * Query from the current URL.
 *
 * @return {Object} Query.
 */
function queryFromUrl() {
	const params = new URLSearchParams( window.location.search );
	const query = defaultQuery();

	Object.keys( PARAMS ).forEach( ( key ) => {
		const value = params.get( PARAMS[ key ] );
		if ( null !== value ) {
			query[ key ] = value;
		}
	} );

	query.page = Math.max( 1, parseInt( query.page, 10 ) || 1 );
	query.orderby = ORDERBY.includes( query.orderby )
		? query.orderby
		: 'meta_key';
	query.order = 'desc' === query.order ? 'desc' : 'asc';
	query.search_in = SEARCH_IN.includes( query.search_in )
		? query.search_in
		: 'all';
	if ( 'all' === query.search_key.toLowerCase() ) {
		query.search_key = '';
	}

	return query;
}

/**
 * Writes the query into the URL (without a new history entry).
 *
 * @param {Object} query Query.
 */
function writeUrl( query ) {
	const url = new URL( window.location.href );
	const empty = defaultQuery();

	// A search in the stored values can contain personal data or secrets: it stays
	// out of the address bar and the browser history.
	const isPrivate = [ 'all', 'field_content' ].includes( query.search_in );

	Object.keys( PARAMS ).forEach( ( key ) => {
		if (
			String( query[ key ] ) === String( empty[ key ] ) ||
			( 'search' === key && isPrivate )
		) {
			url.searchParams.delete( PARAMS[ key ] );
		} else {
			url.searchParams.set( PARAMS[ key ], query[ key ] );
		}
	} );

	window.history.replaceState( window.history.state, '', url );
}

/**
 * REST arguments of a query (empty values left out).
 *
 * @param {Object} query Query.
 * @return {Object} Arguments.
 */
function restArgs( query ) {
	const args = {};
	Object.keys( query ).forEach( ( key ) => {
		if ( '' !== query[ key ] ) {
			args[ key ] = query[ key ];
		}
	} );

	return args;
}

/**
 * The Post Meta table state.
 *
 * @param {boolean} enabled Whether the overview exists (nothing is loaded before).
 * @return {Object} State and actions.
 */
export default function useMetaTable( enabled ) {
	const [ query, setQuery ] = useState( queryFromUrl );
	const [ result, setResult ] = useState( null );
	const [ isLoading, setIsLoading ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ reloadKey, setReloadKey ] = useState( 0 );
	const latest = useRef( 0 );

	useEffect( () => {
		if ( ! enabled ) {
			return;
		}
		const id = ++latest.current;
		setIsLoading( true );
		writeUrl( query );

		// POST: a search text in stored values must not reach access logs.
		request( '/meta-keys', { method: 'POST', data: restArgs( query ) } )
			.then( ( response ) => {
				// An older answer that arrives late is ignored.
				if ( id !== latest.current ) {
					return;
				}
				setResult( response );
				setError( null );
				if ( response.page !== query.page ) {
					setQuery( ( current ) => ( {
						...current,
						page: response.page,
					} ) );
				}
			} )
			.catch( ( reason ) => {
				if ( id === latest.current ) {
					setError( reason );
				}
			} )
			.finally( () => {
				if ( id === latest.current ) {
					setIsLoading( false );
				}
			} );
	}, [ enabled, query, reloadKey ] );

	const update = useCallback( ( changes, keepPage = false ) => {
		setQuery( ( current ) => ( {
			...current,
			...changes,
			page: keepPage ? current.page : 1,
		} ) );
	}, [] );

	const setPage = useCallback(
		( page ) => setQuery( ( current ) => ( { ...current, page } ) ),
		[]
	);

	const reload = useCallback( () => setReloadKey( ( key ) => key + 1 ), [] );

	/**
	 * Replaces rows with refreshed ones; a row of a key that no longer exists is removed.
	 *
	 * @param {Array<Object>} rows Rows from the server.
	 */
	const patchRows = useCallback( ( rows ) => {
		setResult( ( current ) => {
			if ( ! current ) {
				return current;
			}
			let total = current.total;
			const byKey = new Map(
				rows.map( ( row ) => [ row.meta_key, row ] )
			);
			const items = [];
			current.items.forEach( ( item ) => {
				if ( ! byKey.has( item.meta_key ) ) {
					items.push( item );
					return;
				}
				const fresh = byKey.get( item.meta_key );
				if ( fresh.exists ) {
					items.push( fresh );
				} else {
					total -= 1;
				}
			} );

			return { ...current, items, total };
		} );
	}, [] );

	return {
		query,
		result,
		isLoading,
		error,
		update,
		setPage,
		reload,
		patchRows,
	};
}
