/**
 * Tells the Post Meta table that its data changed on another tab (the index was cleared or the page size changed),
 * so it loads the data again when it is shown.
 */

const listeners = new Set();

/**
 * Announces that the table data changed.
 */
export function notifyDashboardChanged() {
	listeners.forEach( ( listener ) => listener() );
}

/**
 * Subscribes to the announcement.
 *
 * @param {() => void} listener Called on every announcement.
 * @return {() => void} Unsubscribe.
 */
export function onDashboardChanged( listener ) {
	listeners.add( listener );

	return () => listeners.delete( listener );
}
