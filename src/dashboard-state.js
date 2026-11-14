/**
 * Whether the server-rendered Post Meta table on the page is out of date (the index was cleared or the page size
 * changed on another tab). Such a table is loaded again instead of being shown.
 */

let stale = false;

/**
 * Marks the server-rendered table as out of date.
 */
export function markDashboardStale() {
	stale = true;
}

/**
 * Whether the server-rendered table is out of date.
 *
 * @return {boolean} True when it must be loaded again.
 */
export function isDashboardStale() {
	return stale;
}
