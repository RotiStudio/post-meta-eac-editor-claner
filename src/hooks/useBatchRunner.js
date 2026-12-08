/**
 * Runs meta operations batch by batch through the REST routes: one operation at a time, key by key for bulk
 * actions, with retries for lost connections and busy keys, and a stop after the current batch.
 */

import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { request } from '../api';

const NETWORK_RETRIES = 3;
const NETWORK_DELAY = 2000;
const BUSY_RETRIES = 12;

/**
 * Waits.
 *
 * @param {number} ms Milliseconds.
 * @return {Promise} Resolves after the delay.
 */
function wait( ms ) {
	return new Promise( ( resolve ) => setTimeout( resolve, ms ) );
}

/**
 * Waits, but returns early when a stop is requested.
 *
 * @param {number}            ms   Milliseconds.
 * @param {{current:boolean}} stop Stop flag.
 * @return {Promise} Resolves after the delay or the stop.
 */
async function waitUnlessStopped( ms, stop ) {
	for ( let waited = 0; waited < ms && ! stop.current; waited += 250 ) {
		await wait( 250 );
	}
}

/**
 * New operation id (8-64 characters a-z and 0-9).
 *
 * @return {string} Id.
 */
function newOpId() {
	return (
		'op' +
		Date.now().toString( 36 ) +
		Math.random().toString( 36 ).slice( 2, 10 )
	);
}

/**
 * Whether a failed request should simply be repeated (no answer, or a server error).
 *
 * @param {Object} error Rejection value of apiFetch.
 * @return {boolean} True for network and 5xx errors.
 */
function isTransient( error ) {
	const status = error && error.data && error.data.status;

	return ! status || status >= 500 || 'fetch_error' === error.code;
}

/**
 * The batch runner.
 *
 * @param {Object}                callbacks
 * @param {(rows: Array) => void} callbacks.onRows Called with refreshed rows when a key is finished.
 * @return {Object} `{ state, run, stop, clear }`.
 */
export default function useBatchRunner( { onRows } ) {
	const [ state, setState ] = useState( { status: 'idle' } );
	const stopRequested = useRef( false );
	const running = useRef( false );

	// Leaving the page while an operation runs asks first.
	useEffect( () => {
		if ( 'running' !== state.status ) {
			return undefined;
		}
		const onBeforeUnload = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', onBeforeUnload );

		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ state.status ] );

	/**
	 * Runs one key to the end.
	 *
	 * @param {Object}                                     operation Operation fields (meta_key, action, values).
	 * @param {(completed: number, total: number) => void} progress  Called with the posts completed for this key.
	 * @return {Promise<Object>} `{ status: 'done'|'failed'|'stopped'|'error', skipped, failedIds, message, row }`.
	 */
	const runKey = async ( operation, progress ) => {
		const opId = newOpId();
		let cursor = 0;
		let skipped = 0;
		let networkTries = 0;
		let busyTries = 0;

		for (;;) {
			if ( stopRequested.current ) {
				await request( '/operations/cancel', {
					method: 'POST',
					data: { meta_key: operation.meta_key, op_id: opId },
				} ).catch( () => {} );

				return { status: 'stopped', skipped };
			}

			let result;
			try {
				result = await request( '/operations/batch', {
					method: 'POST',
					data: { ...operation, op_id: opId, cursor },
				} );
			} catch ( error ) {
				if ( error && 'rspmeac_busy' === error.code ) {
					if ( ++busyTries > BUSY_RETRIES ) {
						return { status: 'error', code: 'busy', skipped };
					}
					setState( ( current ) => ( {
						...current,
						waiting: 'busy',
					} ) );
					await waitUnlessStopped(
						1000 *
							( ( error.data && error.data.retry_after ) || 5 ),
						stopRequested
					);
					continue;
				}
				if (
					isTransient( error ) &&
					++networkTries <= NETWORK_RETRIES
				) {
					setState( ( current ) => ( {
						...current,
						waiting: 'network',
					} ) );
					await wait( NETWORK_DELAY );
					continue;
				}

				return {
					status: 'error',
					code: error && error.code,
					message: error && error.message,
					skipped,
				};
			}

			networkTries = 0;
			busyTries = 0;
			setState( ( current ) => ( { ...current, waiting: null } ) );
			skipped += result.batch.skipped;
			cursor = result.cursor;
			progress( result.completed, result.total );

			if ( 'continue' !== result.status ) {
				return {
					status: result.status,
					skipped,
					failedIds: result.batch.failed_ids,
					row: result.row,
				};
			}
		}
	};

	/**
	 * Runs an operation on one or more meta keys.
	 *
	 * @param {Object}        job
	 * @param {string}        job.action   Action type, or `refresh`.
	 * @param {Array<string>} job.metaKeys Meta keys.
	 * @param {Object}        [job.values] new_value, search, replace.
	 * @return {Promise<Object>} Final state.
	 */
	const run = useCallback(
		async ( { action, metaKeys, values = {} } ) => {
			if ( running.current ) {
				return null;
			}
			running.current = true;
			stopRequested.current = false;

			if ( 'refresh' === action ) {
				setState( { status: 'running', action, metaKey: '' } );
				try {
					const response = await request( '/meta-keys/refresh', {
						method: 'POST',
						data: { meta_keys: metaKeys },
					} );
					onRows( response.rows );
					const finished = { status: 'refreshed' };
					setState( finished );

					return finished;
				} catch ( error ) {
					const finished = {
						status: 'error',
						message: error && error.message,
					};
					setState( finished );

					return finished;
				} finally {
					running.current = false;
				}
			}

			// Totals first, so the bar shows the progress of the whole job. A Map,
			// because meta keys such as `constructor` must not hit Object properties.
			const totals = new Map();
			let grandTotal = 0;
			let doneBefore = 0;
			let skipped = 0;
			let finished = { status: 'done' };

			try {
				try {
					const counted = await request( '/operations/count', {
						method: 'POST',
						data: { action, meta_keys: metaKeys },
					} );
					counted.totals.forEach( ( entry ) => {
						totals.set( entry.meta_key, entry.total );
					} );
					grandTotal = counted.total;
				} catch {
					totals.clear();
				}

				for ( const metaKey of metaKeys ) {
					setState( {
						status: 'running',
						action,
						metaKey,
						completed: doneBefore,
						total: grandTotal,
						waiting: null,
					} );

					const outcome = await runKey(
						{ meta_key: metaKey, action, ...values },
						( completed, keyTotal ) => {
							if ( ! totals.has( metaKey ) ) {
								totals.set( metaKey, keyTotal );
								grandTotal += keyTotal;
							}
							setState( ( current ) => ( {
								...current,
								completed: Math.min(
									grandTotal,
									doneBefore + completed
								),
								total: grandTotal,
							} ) );
						}
					);

					doneBefore += totals.get( metaKey ) || 0;
					skipped += outcome.skipped || 0;
					if ( outcome.row ) {
						onRows( [ outcome.row ] );
					}

					if ( 'done' !== outcome.status ) {
						finished = { ...outcome, metaKey };
						break;
					}
				}
			} catch ( error ) {
				// An unexpected answer must not leave the runner locked.
				finished = {
					status: 'error',
					message: error && error.message,
				};
			} finally {
				running.current = false;
			}

			finished = { ...finished, skipped };
			setState( finished );

			return finished;
		},
		[ onRows ]
	);

	const stop = useCallback( () => {
		stopRequested.current = true;
		setState( ( current ) => ( { ...current, stopping: true } ) );
	}, [] );

	const clear = useCallback( () => setState( { status: 'idle' } ), [] );

	return { state, run, stop, clear };
}
