<?php
/**
 * Public API of Post Meta EAC for add-ons and other plugins.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stable entry point to the plugin's services.
 *
 * Rules of this API:
 *  - Call rspmeac_load_services() first (or hook 'rspmeac_loaded'), and
 *    check RSPMEAC_API_VERSION against the version your code needs.
 *  - Results are plain arrays or WP_Error objects; no objects of the plugin
 *    cross this boundary.
 *  - Nothing here checks capabilities or nonces: the caller (an admin page,
 *    a REST route, a WP-CLI command) decides who may run what, typically with
 *    current_user_can( rspmeac_get_capability() ).
 *  - Additive changes keep RSPMEAC_API_VERSION; a removed or changed method,
 *    array key or error code raises it.
 *
 * @since 2.0.0
 */
final class RSPMEAC_API {

	/**
	 * State of the overview index.
	 *
	 * @since 2.0.0
	 *
	 * @return array{has_data: bool, stamp: string, key_count: int, is_rebuilding: bool}
	 */
	public static function get_overview_status() {
		$rspmeac_overview = RSPMEAC_Overview::get();

		return array(
			'has_data'      => false !== $rspmeac_overview,
			'stamp'         => ( false !== $rspmeac_overview && isset( $rspmeac_overview['stamp'] ) ) ? (string) $rspmeac_overview['stamp'] : '',
			'key_count'     => false !== $rspmeac_overview ? count( $rspmeac_overview['meta_keys'] ) : 0,
			'is_rebuilding' => RSPMEAC_Overview::is_rebuilding(),
		);
	}

	/**
	 * Rebuild the overview index (an expensive scan of every post meta row).
	 *
	 * Also removes abandoned locks and expired operation checkpoints.
	 *
	 * @since 2.0.0
	 *
	 * @return array|WP_Error Overview status (see get_overview_status()), or
	 *                        WP_Error 'rspmeac_rebuild_running' when another rebuild runs.
	 */
	public static function rebuild_overview() {
		$rspmeac_result = RSPMEAC_Overview::rebuild();
		RSPMEAC_Lock::purge_expired();

		if ( false === $rspmeac_result ) {
			return new WP_Error(
				'rspmeac_rebuild_running',
				__( 'Reading the data is already running, or a previous reading was interrupted. Reload the page in a few minutes, or try again in 15 minutes.', 'post-meta-eac-rotistudio' )
			);
		}

		return self::get_overview_status();
	}

	/**
	 * Clear the overview index (the dashboard asks to read the data again).
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public static function reset_overview() {
		RSPMEAC_Overview::reset();
	}

	/**
	 * Query the overview index: search, filter, sort and page the meta keys.
	 *
	 * @since 2.0.0
	 *
	 * @param array $args See RSPMEAC_Meta_Query::query().
	 * @return array|WP_Error {
	 *     Result, or WP_Error: 'rspmeac_overview_missing' when the data was not read yet,
	 *     'rspmeac_busy' when another search in stored values kept the scan busy.
	 *
	 *     @type array[] $items    Rows of the page: { meta_key: string, exists: bool, source: string,
	 *                             post_types: string[], counts: array<string,int>, count: int,
	 *                             size_bytes: int, sample: string (at most 100 characters) }.
	 *     @type int     $total    Matching meta keys.
	 *     @type int     $pages    Number of pages.
	 *     @type int     $page     Current page.
	 *     @type int     $per_page Rows per page.
	 *     @type string  $stamp    Overview change stamp.
	 *     @type array   $facets   { sources: {values: string[], has_empty: bool},
	 *                             post_types: {values: string[], has_empty: bool} }.
	 * }
	 */
	public static function query_meta_keys( array $args ) {
		$rspmeac_overview = RSPMEAC_Overview::get();

		if ( false === $rspmeac_overview ) {
			return new WP_Error(
				'rspmeac_overview_missing',
				__( 'Post meta data is not loaded yet.', 'post-meta-eac-rotistudio' )
			);
		}

		$rspmeac_result = RSPMEAC_Meta_Query::query( $rspmeac_overview, $args );
		if ( is_wp_error( $rspmeac_result ) ) {
			return $rspmeac_result;
		}

		$rspmeac_result['items'] = RSPMEAC_Overview::rows_for_keys( $rspmeac_overview, $rspmeac_result['keys'] );
		unset( $rspmeac_result['keys'] );

		return $rspmeac_result;
	}

	/**
	 * Meta keys of the overview that contain a text (no database scan).
	 *
	 * @since 2.0.0
	 *
	 * @param string $search Text to look for (case-insensitive); empty lists the first keys.
	 * @param int    $limit  Maximum number of keys, 1 to 50.
	 * @return string[] Meta keys in natural order.
	 */
	public static function suggest_meta_keys( $search, $limit = 20 ) {
		$rspmeac_overview = RSPMEAC_Overview::get();

		if ( false === $rspmeac_overview ) {
			return array();
		}

		$rspmeac_limit  = min( 50, max( 1, (int) $limit ) );
		$rspmeac_search = (string) $search;
		$rspmeac_keys   = array();

		foreach ( RSPMEAC_Meta_Query::sort_select_options( $rspmeac_overview['meta_keys'] ) as $rspmeac_key ) {
			if ( RSPMEAC_Meta_Query::contains( (string) $rspmeac_key, $rspmeac_search ) ) {
				$rspmeac_keys[] = (string) $rspmeac_key;
				if ( count( $rspmeac_keys ) >= $rspmeac_limit ) {
					break;
				}
			}
		}

		return $rspmeac_keys;
	}

	/**
	 * Re-read the given meta keys from the database and update the index.
	 *
	 * @since 2.0.0
	 *
	 * @param string[] $meta_keys Meta keys (at most 500 are read).
	 * @return array[] Raw rows (see query_meta_keys() items); a key that no longer exists
	 *                 gives { meta_key, exists: false }.
	 */
	public static function refresh_meta_keys( array $meta_keys ) {
		return RSPMEAC_Overview::refresh_keys( array_slice( $meta_keys, 0, 500 ) );
	}

	/**
	 * Operation types.
	 *
	 * @since 2.0.0
	 *
	 * @return string[] delete, delete_value, overwrite, search_replace_value, search_replace_value_and_key.
	 */
	public static function get_operation_actions() {
		return RSPMEAC_Operation::actions();
	}

	/**
	 * Count the posts an operation would touch, per meta key.
	 *
	 * @since 2.0.0
	 *
	 * @param string   $action    Operation type.
	 * @param string[] $meta_keys Meta keys (at most 500 are counted).
	 * @return array|WP_Error totals: list of { meta_key, total }; total: int;
	 *                        WP_Error 'rspmeac_invalid_action'.
	 */
	public static function count_operation( $action, array $meta_keys ) {
		if ( ! in_array( $action, RSPMEAC_Operation::actions(), true ) ) {
			return new WP_Error( 'rspmeac_invalid_action', __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) );
		}

		return RSPMEAC_Operation::count( $action, $meta_keys );
	}

	/**
	 * Run one batch of an operation (or a dry run of one batch) and say where to continue.
	 *
	 * Drive it in a loop: pass the returned cursor (and for a dry run the
	 * returned completed) back while status is 'continue'. A real run is safe
	 * to retry with the same op_id after a lost response: processed rows are
	 * never replayed. A dry run writes nothing at all (no lock, no checkpoint,
	 * no hooks), so it is read-only and repeatable.
	 *
	 * No capability check (like the rest of this class). A caller acting for
	 * a user must check rspmeac_user_can_write_values() before a real run of
	 * overwrite or search & replace: those write values that can reach the
	 * front end unescaped.
	 *
	 * @since 2.0.0
	 *
	 * @param array $operation See RSPMEAC_Operation::run_batch().
	 * @param array $context   { actor: int } User id of the caller, 0 without a user; the current
	 *                         user when missing. Only the same actor can continue an operation.
	 * @return array|WP_Error {
	 *     Batch result.
	 *
	 *     @type string     $status    'continue' (run the next batch), 'done', or 'failed'
	 *                                 (some posts could not be updated; the operation stopped).
	 *     @type bool       $dry_run   Whether nothing was written.
	 *     @type string     $op_id     Operation id.
	 *     @type string     $meta_key  Meta key.
	 *     @type string     $action    Action type.
	 *     @type int        $cursor    Pass back as the next cursor.
	 *     @type bool       $has_more  True only with status 'continue'.
	 *     @type int        $total     Posts in scope.
	 *     @type int        $completed Posts walked so far; equals total when done.
	 *     @type array      $batch     { walked: int (posts), processed: int (posts done), changed: int (meta rows
	 *                                 changed, or that would change in a dry run), skipped: int (rows left
	 *                                 untouched: objects, unreadable data, key conflicts), failed_ids: int[] }.
	 *     @type array|null $row       Refreshed overview row (see query_meta_keys() items) when a
	 *                                 real run is done or failed; null otherwise.
	 *     @type array[]    $preview   Dry run: up to preview_limit examples
	 *                                 { post_id, meta_id, before: string, after: string|null }, cut to 100 characters.
	 * }
	 * WP_Error codes: rspmeac_invalid_meta_key, rspmeac_invalid_action, rspmeac_invalid_op_id,
	 * rspmeac_missing_search, rspmeac_invalid_value (bad input: stop); rspmeac_busy (data { retry_after }: wait and retry
	 * the same call); rspmeac_operation_conflict (another operation or user holds the key: stop);
	 * rspmeac_operation_mismatch (same op_id with other parameters: stop).
	 */
	public static function run_batch( array $operation, array $context = array() ) {
		return RSPMEAC_Operation::run_batch( $operation, $context );
	}

	/**
	 * Stop an operation after its current batch, so the meta key is free again at once.
	 *
	 * @since 2.0.0
	 *
	 * @param string $meta_key Meta key.
	 * @param string $op_id    Operation id.
	 * @param array  $context  { actor: int, force: bool } actor must be the actor that started the operation (the
	 *                         current user when missing); force stops any operation on the key (no capability
	 *                         check here: the plugin allows it for manage_options and WP-CLI only).
	 * @return true|WP_Error rspmeac_busy while a batch runs (retry), rspmeac_operation_conflict
	 *                       when the key belongs to another operation or user (without force).
	 */
	public static function cancel_operation( $meta_key, $op_id, array $context = array() ) {
		return RSPMEAC_Operation::cancel(
			$meta_key,
			(string) $op_id,
			array_key_exists( 'actor', $context ) ? (int) $context['actor'] : get_current_user_id(),
			! empty( $context['force'] )
		);
	}

	/**
	 * Plugin settings.
	 *
	 * @since 2.0.0
	 *
	 * @return array{process_speed: int, items_per_page: int, keep_data: bool, fluid_width: bool}
	 */
	public static function get_settings() {
		return RSPMEAC_Settings::get();
	}

	/**
	 * Update plugin settings; only known keys are read, invalid values fall back to the default.
	 *
	 * No capability check: the caller decides who may change the settings.
	 *
	 * @since 2.0.0
	 *
	 * @param array $changes Settings to change.
	 * @return array Settings after the update (see get_settings()).
	 */
	public static function update_settings( array $changes ) {
		return RSPMEAC_Settings::update( $changes );
	}

	/**
	 * Remove abandoned locks and expired operation checkpoints.
	 *
	 * @since 2.0.0
	 *
	 * @return int Number of rows removed.
	 */
	public static function purge_expired() {
		return RSPMEAC_Lock::purge_expired();
	}
}
