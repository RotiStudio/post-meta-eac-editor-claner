/**
 * Calls of the plugin's REST routes (rspmeac/v1). apiFetch sends the REST nonce of the session.
 */

import apiFetch from '@wordpress/api-fetch';

const BASE = '/rspmeac/v1';

/**
 * Calls a route of the plugin.
 *
 * @param {string} path    Route path after the namespace, for example `/settings`.
 * @param {Object} options apiFetch options (method, data).
 * @return {Promise<Object>} Response body.
 */
export function request( path, options = {} ) {
	return apiFetch( { path: BASE + path, ...options } );
}

/**
 * Error message of a failed request: the server's own message when there is one.
 *
 * @param {Object} error    Rejection value of apiFetch.
 * @param {string} fallback Message when the server gave none.
 * @return {string} Message.
 */
export function errorMessage( error, fallback ) {
	return error && 'string' === typeof error.message && '' !== error.message
		? error.message
		: fallback;
}
