<?php
/**
 * Meta operations (delete, overwrite, search & replace): the batch engine, checkpoints and counts.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Batched meta operations.
 *
 * @internal Use RSPMEAC_API from outside the plugin.
 */
final class RSPMEAC_Operation {

	/**
	 * Seconds a checkpoint stays valid after the last batch.
	 */
	const CHECKPOINT_TTL = 300;

	/**
	 * Seconds a caller should wait before retrying a busy meta key.
	 */
	const RETRY_AFTER = 5;

	/**
	 * Largest batch a caller may ask for (WP-CLI, which has no request time limit).
	 * The admin screen always uses the process speed setting (at most 500).
	 */
	const MAX_BATCH_SIZE = 5000;

	/**
	 * Default and maximum number of before / after examples of a dry run.
	 */
	const PREVIEW_DEFAULT = 5;

	/**
	 * Maximum number of before / after examples of a dry run.
	 */
	const PREVIEW_MAX = 20;

	/**
	 * Characters of a value shown in a dry-run example.
	 */
	const PREVIEW_LENGTH = 100;

	/**
	 * Bytes of meta values one search & replace batch loads at most (at least one post is always processed).
	 */
	const BATCH_BYTES = 33554432;

	/**
	 * Seconds between two renewals of the batch lock and the checkpoint during a long batch.
	 */
	const RENEW_INTERVAL = 60;

	/**
	 * Meta operations accepted by the plugin.
	 *
	 * @return string[] Action types.
	 */
	public static function actions() {
		return array( 'delete', 'delete_value', 'overwrite', 'search_replace_value', 'search_replace_value_and_key' );
	}

	/**
	 * Whether an action is a search & replace action.
	 *
	 * @param string $action Action type.
	 * @return bool
	 */
	public static function is_search_replace( $action ) {
		return in_array( $action, array( 'search_replace_value', 'search_replace_value_and_key' ), true );
	}

	/**
	 * Whether an action writes new values (overwrite, search & replace), as
	 * opposed to deleting them.
	 *
	 * @param string $action Action type.
	 * @return bool
	 */
	public static function writes_values( $action ) {
		return 'overwrite' === $action || self::is_search_replace( $action );
	}

	/**
	 * Option name of the checkpoint of a meta key.
	 *
	 * @param string $meta_key Meta key being processed.
	 * @return string Option name.
	 */
	public static function checkpoint_name( $meta_key ) {
		return 'rspmeac_op_' . md5( $meta_key );
	}

	/**
	 * Store the checkpoint record of a running operation.
	 *
	 * The record is a non-autoloaded option that expires 5 minutes after the
	 * last batch, so an abandoned operation does not block the meta key forever.
	 *
	 * @param string $name        Option name from checkpoint_name().
	 * @param string $op_id       Operation id.
	 * @param int    $user_id     Owning user id.
	 * @param string $fingerprint Hash of the operation parameters.
	 * @param int    $cursor      Last completed post id (keyset cursor).
	 * @param int    $total       Total number of affected posts.
	 * @param int    $completed   Number of posts walked so far.
	 * @return void
	 */
	public static function save_checkpoint( $name, $op_id, $user_id, $fingerprint, $cursor, $total, $completed ) {
		update_option(
			$name,
			array(
				'op_id'       => $op_id,
				'user_id'     => $user_id,
				'fingerprint' => $fingerprint,
				'cursor'      => $cursor,
				'total'       => $total,
				'completed'   => $completed,
				'expires'     => time() + self::CHECKPOINT_TTL,
			),
			false
		);
	}

	/**
	 * Store the result of the last batch of an operation in place of its checkpoint.
	 *
	 * A retried last batch (the response was lost after the server finished)
	 * gets this result back instead of running again, which would apply a
	 * non-idempotent search & replace twice. The record does not reserve the
	 * meta key: another operation may start at once and replaces it. It
	 * expires like a checkpoint.
	 *
	 * @param string $name        Option name from checkpoint_name().
	 * @param string $op_id       Operation id.
	 * @param int    $user_id     Owning user id.
	 * @param string $fingerprint Hash of the operation parameters.
	 * @param array  $result      Batch result.
	 * @return void
	 */
	public static function save_finished( $name, $op_id, $user_id, $fingerprint, array $result ) {
		update_option(
			$name,
			array(
				'op_id'       => $op_id,
				'user_id'     => $user_id,
				'fingerprint' => $fingerprint,
				'finished'    => true,
				'result'      => $result,
				'expires'     => time() + self::CHECKPOINT_TTL,
			),
			false
		);
	}

	/**
	 * Whether a stored checkpoint record reserves its meta key.
	 *
	 * @param mixed $state Stored record (get_option() value).
	 * @param int   $now   Current timestamp.
	 * @return bool True for a running operation that has not expired; false for none,
	 *              a broken or expired record, and the record of a finished operation.
	 */
	public static function is_live( $state, $now ) {
		return is_array( $state ) && isset( $state['op_id'], $state['expires'] ) && (int) $state['expires'] > $now && empty( $state['finished'] );
	}

	/**
	 * Whether a meta row still exists.
	 *
	 * @param int $meta_id Meta id.
	 * @return bool
	 */
	private static function row_exists( $meta_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh check after a failed write; primary key lookup.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_id = %d", $meta_id ) );
	}

	/**
	 * Whether a meta row holds exactly the given database value.
	 *
	 * @param int    $meta_id  Meta id.
	 * @param string $db_value Value as stored (serialized when needed).
	 * @return bool
	 */
	private static function row_has_value( $meta_id, $db_value ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh check after a failed write; primary key lookup.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_id = %d AND CAST( meta_value AS BINARY ) = %s", $meta_id, $db_value ) );
	}

	/**
	 * Count distinct posts affected by a meta operation (same scope as batch queries).
	 *
	 * @param string $meta_key    Meta key.
	 * @param string $action_type Operation type.
	 * @return int Post count.
	 */
	public static function count_posts( $meta_key, $action_type ) {
		global $wpdb;

		$rspmeac_sql = "SELECT COUNT(DISTINCT pm.post_id)
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = %s
			AND CAST( pm.meta_key AS BINARY ) = %s
			AND p.post_status NOT IN ('trash', 'auto-draft')";

		if ( 'delete_value' === $action_type ) {
			$rspmeac_sql .= " AND pm.meta_value != ''";
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin progress total; static SQL + prepare().
		$rspmeac_count = $wpdb->get_var( $wpdb->prepare( $rspmeac_sql, $meta_key, $meta_key ) );

		return absint( $rspmeac_count );
	}

	/**
	 * Count affected posts for several meta keys.
	 *
	 * @param string $action_type Operation type.
	 * @param array  $meta_keys   Meta keys (at most 500 are counted).
	 * @return array{totals: array[], total: int} totals: list of { meta_key, total }.
	 */
	public static function count( $action_type, array $meta_keys ) {
		$rspmeac_totals = array();
		$rspmeac_sum    = 0;
		$rspmeac_seen   = array();

		foreach ( array_slice( $meta_keys, 0, 500 ) as $rspmeac_raw_key ) {
			$rspmeac_key = rspmeac_normalize_meta_key( $rspmeac_raw_key );
			if ( '' === $rspmeac_key || isset( $rspmeac_seen[ $rspmeac_key ] ) ) {
				continue;
			}
			$rspmeac_seen[ $rspmeac_key ] = true;

			$rspmeac_count    = self::count_posts( $rspmeac_key, $action_type );
			$rspmeac_totals[] = array(
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Result key, not a database query argument.
				'meta_key' => $rspmeac_key,
				'total'    => $rspmeac_count,
			);
			$rspmeac_sum     += $rspmeac_count;
		}

		return array(
			'totals' => $rspmeac_totals,
			'total'  => $rspmeac_sum,
		);
	}

	/**
	 * Clean a free-text operation value (new value, search, replace).
	 *
	 * Values are kept verbatim (HTML, backslashes, percent signs), because
	 * they must match or reproduce the stored data; null bytes are removed.
	 * They are used through prepare() and the meta API only, never printed.
	 * An unusable value is rejected instead of being turned into an empty
	 * string, which would blank or erase data.
	 *
	 * @param mixed $value Raw, unslashed value.
	 * @return string|null Cleaned value, or null for a non-scalar value or invalid UTF-8.
	 */
	public static function clean_value( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}

		if ( ! is_string( $value ) ) {
			return null;
		}

		if ( '' !== $value && '' === wp_check_invalid_utf8( $value ) ) {
			return null;
		}

		return str_replace( "\0", '', $value );
	}

	/**
	 * Validate an operation and fill in its defaults.
	 *
	 * @param array $operation Operation, see run_batch().
	 * @return array|WP_Error Normalized operation.
	 */
	public static function normalize( array $operation ) {
		$rspmeac_op = array(
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Operation field, not a database query argument.
			'meta_key'      => isset( $operation['meta_key'] ) ? rspmeac_normalize_meta_key( $operation['meta_key'] ) : '',
			'action'        => isset( $operation['action'] ) && is_string( $operation['action'] ) ? $operation['action'] : '',
			'op_id'         => isset( $operation['op_id'] ) && is_string( $operation['op_id'] ) ? $operation['op_id'] : '',
			'cursor'        => isset( $operation['cursor'] ) && is_scalar( $operation['cursor'] ) ? absint( $operation['cursor'] ) : 0,
			'completed'     => isset( $operation['completed'] ) && is_scalar( $operation['completed'] ) ? absint( $operation['completed'] ) : 0,
			'new_value'     => isset( $operation['new_value'] ) ? self::clean_value( $operation['new_value'] ) : '',
			'search'        => isset( $operation['search'] ) ? self::clean_value( $operation['search'] ) : '',
			'replace'       => isset( $operation['replace'] ) ? self::clean_value( $operation['replace'] ) : '',
			'dry_run'       => ! empty( $operation['dry_run'] ),
			'batch_size'    => isset( $operation['batch_size'] ) && is_scalar( $operation['batch_size'] ) ? absint( $operation['batch_size'] ) : 0,
			'preview_limit' => isset( $operation['preview_limit'] ) && is_scalar( $operation['preview_limit'] ) ? absint( $operation['preview_limit'] ) : self::PREVIEW_DEFAULT,
		);

		if ( '' === $rspmeac_op['meta_key'] ) {
			return new WP_Error( 'rspmeac_invalid_meta_key', __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) );
		}

		if ( ! in_array( $rspmeac_op['action'], self::actions(), true ) ) {
			return new WP_Error( 'rspmeac_invalid_action', __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) );
		}

		if ( ! $rspmeac_op['dry_run'] && ! preg_match( '/^[a-z0-9_-]{8,64}\z/', $rspmeac_op['op_id'] ) ) {
			return new WP_Error( 'rspmeac_invalid_op_id', __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) );
		}

		if ( null === $rspmeac_op['new_value'] || null === $rspmeac_op['search'] || null === $rspmeac_op['replace'] ) {
			return new WP_Error( 'rspmeac_invalid_value', __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) );
		}

		if ( self::is_search_replace( $rspmeac_op['action'] ) && '' === $rspmeac_op['search'] ) {
			return new WP_Error( 'rspmeac_missing_search', __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) );
		}

		$rspmeac_op['batch_size']    = 0 === $rspmeac_op['batch_size'] ? RSPMEAC_Settings::get_batch_size() : min( self::MAX_BATCH_SIZE, $rspmeac_op['batch_size'] );
		$rspmeac_op['preview_limit'] = min( self::PREVIEW_MAX, $rspmeac_op['preview_limit'] );

		return $rspmeac_op;
	}

	/**
	 * Fingerprint of the parameters that define what an operation changes.
	 *
	 * @param array $operation Normalized operation.
	 * @return string
	 */
	public static function fingerprint( array $operation ) {
		return md5( wp_json_encode( array( $operation['action'], $operation['new_value'], $operation['search'], $operation['replace'] ) ) );
	}

	/**
	 * Decide how a real batch starts from the stored checkpoint.
	 *
	 * Pure: reads nothing and writes nothing.
	 *
	 *  - The record of this finished operation (same actor, op_id and
	 *    parameters): replay its result, nothing runs again.
	 *  - No live checkpoint (none, broken, expired, or the record of another
	 *    finished operation): start fresh.
	 *  - Live checkpoint of another actor or another op_id: conflict, the key
	 *    is in use. The actor comparison is strict, so a caller without a
	 *    user (actor 0, for example WP-CLI) never continues a browser run,
	 *    and the other way round.
	 *  - Same actor and op_id but other parameters: mismatch (a changed
	 *    request must not reuse the checkpoint).
	 *  - Otherwise resume: the cursor never steps back, so a retried batch
	 *    after a lost response does not replay processed rows.
	 *
	 * @param mixed  $state       Stored checkpoint (get_option() value).
	 * @param array  $operation   Normalized operation.
	 * @param int    $actor       User id of the caller (0 without a user).
	 * @param string $fingerprint Fingerprint of the operation.
	 * @param int    $now         Current timestamp.
	 * @return array|WP_Error { cursor: int, total: int|null (null: count it), completed: int, replay: array|null }.
	 */
	public static function resolve_checkpoint( $state, array $operation, $actor, $fingerprint, $now ) {
		$rspmeac_owner = is_array( $state ) && isset( $state['user_id'] ) ? (int) $state['user_id'] : 0;

		if ( ! self::is_live( $state, $now ) ) {
			$rspmeac_replay = is_array( $state )
				&& ! empty( $state['finished'] )
				&& isset( $state['op_id'], $state['expires'], $state['fingerprint'], $state['result'] )
				&& (int) $state['expires'] > $now
				&& is_array( $state['result'] )
				&& $rspmeac_owner === (int) $actor
				&& $state['op_id'] === $operation['op_id']
				&& $state['fingerprint'] === $fingerprint;

			return array(
				'cursor'    => $operation['cursor'],
				'total'     => null,
				'completed' => 0,
				'replay'    => $rspmeac_replay ? $state['result'] : null,
			);
		}

		if ( $rspmeac_owner !== (int) $actor || $state['op_id'] !== $operation['op_id'] ) {
			return new WP_Error(
				'rspmeac_operation_conflict',
				__( 'Another operation is already running on this meta key. Please wait until it finishes, then refresh the page.', 'post-meta-eac-rotistudio' )
			);
		}

		if ( isset( $state['fingerprint'] ) && $state['fingerprint'] !== $fingerprint ) {
			return new WP_Error( 'rspmeac_operation_mismatch', __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) );
		}

		return array(
			'cursor'    => isset( $state['cursor'] ) ? max( $operation['cursor'], (int) $state['cursor'] ) : $operation['cursor'],
			'total'     => isset( $state['total'] ) ? absint( $state['total'] ) : null,
			'completed' => isset( $state['completed'] ) ? absint( $state['completed'] ) : 0,
			'replay'    => null,
		);
	}

	/**
	 * Post ids of the next batch (keyset paging after the cursor).
	 *
	 * Keyset pagination: constant cost per batch even on huge tables, and
	 * stable for destructive actions too (post ids only ever increase),
	 * unlike LIMIT/OFFSET which degrades quadratically and shifts.
	 *
	 * @param string $meta_key Meta key.
	 * @param string $action   Action type.
	 * @param int    $cursor   Last processed post id.
	 * @param int    $limit    Batch size.
	 * @return int[] Post ids.
	 */
	public static function select_post_ids( $meta_key, $action, $cursor, $limit ) {
		global $wpdb;

		$rspmeac_sql = "SELECT DISTINCT pm.post_id
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = %s
			AND CAST( pm.meta_key AS BINARY ) = %s
			AND pm.post_id > %d
			AND p.post_status NOT IN ('trash', 'auto-draft')";

		// Only select rows that still need clearing, so already processed posts
		// do not match again.
		if ( 'delete_value' === $action ) {
			$rspmeac_sql .= " AND pm.meta_value != ''";
		}

		$rspmeac_sql .= ' ORDER BY pm.post_id ASC LIMIT %d';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin operation; $rspmeac_sql contains static fragments only, values go through prepare(); wp_postmeta has a native meta_key index.
		$rspmeac_ids = $wpdb->get_col( $wpdb->prepare( $rspmeac_sql, $meta_key, $meta_key, $cursor, $limit ) );

		return array_map( 'intval', (array) $rspmeac_ids );
	}

	/**
	 * Meta rows of a batch, grouped by post id (one query instead of N+1).
	 *
	 * Only search & replace needs the full values. The other actions load
	 * the first characters (for the dry-run examples) and, for overwrite, an
	 * "already equal" flag computed by the database, so deleting or
	 * overwriting huge values never pulls them into PHP. A search & replace
	 * value above the walker's byte limit is not loaded either (the row is
	 * skipped).
	 *
	 * @param array $operation Normalized operation.
	 * @param int[] $post_ids  Post ids of the batch.
	 * @return array<int, object[]> post_id => rows { meta_id, post_id, meta_value, is_same? }.
	 */
	public static function fetch_rows( array $operation, array $post_ids ) {
		global $wpdb;

		if ( empty( $post_ids ) ) {
			return array();
		}

		$rspmeac_action       = $operation['action'];
		$rspmeac_placeholders = implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) );
		$rspmeac_args         = array();

		if ( self::is_search_replace( $rspmeac_action ) ) {
			$rspmeac_columns = 'meta_id, post_id, IF( LENGTH( meta_value ) > ' . (int) RSPMEAC_Value_Replacer::MAX_BYTES . ', NULL, meta_value ) AS meta_value';
		} elseif ( 'overwrite' === $rspmeac_action ) {
			// The meta API stores maybe_serialize( value ); compare with that.
			$rspmeac_columns = 'meta_id, post_id, LEFT( meta_value, ' . ( self::PREVIEW_LENGTH + 1 ) . ' ) AS meta_value, ( CAST( meta_value AS BINARY ) = %s ) AS is_same';
			$rspmeac_args[]  = maybe_serialize( $operation['new_value'] );
		} else {
			$rspmeac_columns = 'meta_id, post_id, LEFT( meta_value, ' . ( self::PREVIEW_LENGTH + 1 ) . ' ) AS meta_value';
		}

		$rspmeac_sql = "SELECT $rspmeac_columns FROM {$wpdb->postmeta} WHERE meta_key = %s AND CAST( meta_key AS BINARY ) = %s AND post_id IN ( $rspmeac_placeholders )";

		if ( 'delete_value' === $rspmeac_action ) {
			$rspmeac_sql .= " AND meta_value != ''";
		}

		$rspmeac_sql .= ' ORDER BY post_id ASC, meta_id ASC';
		$rspmeac_args = array_merge( $rspmeac_args, array( $operation['meta_key'], $operation['meta_key'] ), $post_ids );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, PluginCheck.Security.DirectDB.UnescapedDBParameter -- meta_id is required for per-row updates; columns and placeholder count are built from constants and array_fill(); values go through prepare().
		$rspmeac_rows = $wpdb->get_results( $wpdb->prepare( $rspmeac_sql, $rspmeac_args ) );

		$rspmeac_by_post = array();
		foreach ( (array) $rspmeac_rows as $rspmeac_row ) {
			$rspmeac_by_post[ (int) $rspmeac_row->post_id ][] = $rspmeac_row;
		}

		return $rspmeac_by_post;
	}

	/**
	 * Shorten a search & replace batch so its values stay within BATCH_BYTES.
	 *
	 * @param string $meta_key Meta key.
	 * @param int[]  $post_ids Post ids of the batch, ascending.
	 * @return array{0: int[], 1: bool} Post ids to process, and whether the batch was shortened.
	 */
	public static function limit_by_bytes( $meta_key, array $post_ids ) {
		global $wpdb;

		if ( count( $post_ids ) < 2 ) {
			return array( $post_ids, false );
		}

		$rspmeac_placeholders = implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Placeholder count is built from array_fill(); values go through prepare().
		$rspmeac_sql = $wpdb->prepare(
			"SELECT post_id, SUM( LENGTH( meta_value ) ) AS bytes FROM {$wpdb->postmeta} WHERE meta_key = %s AND CAST( meta_key AS BINARY ) = %s AND post_id IN ( $rspmeac_placeholders ) GROUP BY post_id",
			array_merge( array( $meta_key, $meta_key ), $post_ids )
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Size check of the batch; prepared above.
		$rspmeac_rows  = $wpdb->get_results( $rspmeac_sql );
		$rspmeac_sizes = array();
		foreach ( (array) $rspmeac_rows as $rspmeac_row ) {
			$rspmeac_sizes[ (int) $rspmeac_row->post_id ] = (int) $rspmeac_row->bytes;
		}

		$rspmeac_kept  = array();
		$rspmeac_bytes = 0;
		foreach ( $post_ids as $rspmeac_post_id ) {
			$rspmeac_size = isset( $rspmeac_sizes[ $rspmeac_post_id ] ) ? $rspmeac_sizes[ $rspmeac_post_id ] : 0;
			if ( ! empty( $rspmeac_kept ) && $rspmeac_bytes + $rspmeac_size > self::BATCH_BYTES ) {
				return array( $rspmeac_kept, true );
			}
			$rspmeac_kept[] = $rspmeac_post_id;
			$rspmeac_bytes += $rspmeac_size;
		}

		return array( $rspmeac_kept, false );
	}

	/**
	 * Post ids of the next batch, shortened for search & replace when the values are large.
	 *
	 * @param array $operation Normalized operation.
	 * @param int   $cursor    Last processed post id.
	 * @return array{0: int[], 1: bool} Post ids, and whether more posts may follow.
	 */
	private static function next_batch( array $operation, $cursor ) {
		$rspmeac_ids       = self::select_post_ids( $operation['meta_key'], $operation['action'], $cursor, $operation['batch_size'] );
		$rspmeac_has_more  = count( $rspmeac_ids ) === $operation['batch_size'];
		$rspmeac_shortened = false;

		if ( self::is_search_replace( $operation['action'] ) ) {
			list( $rspmeac_ids, $rspmeac_shortened ) = self::limit_by_bytes( $operation['meta_key'], $rspmeac_ids );
		}

		return array( $rspmeac_ids, $rspmeac_has_more || $rspmeac_shortened );
	}

	/**
	 * Plan what an operation does to each meta row.
	 *
	 * Pure: no database access. The result says per row whether it would
	 * change ('change'), stay as it is ('noop') or be left untouched because
	 * it cannot be processed safely ('skip': objects, unreadable serialized
	 * data, key conflicts, limits of the replace walker).
	 *
	 * @param object[] $rows      Rows { meta_id, post_id, meta_value }.
	 * @param array    $operation Normalized operation.
	 * @return array[] One entry per row: { post_id, meta_id, status, before, after }.
	 *                 'after' is the new database value (null when the row is deleted);
	 *                 for search & replace it is the unserialized value given to the meta API.
	 */
	public static function plan_rows( array $rows, array $operation ) {
		$rspmeac_plan = array();

		foreach ( $rows as $rspmeac_row ) {
			$rspmeac_entry = array(
				'post_id' => (int) $rspmeac_row->post_id,
				'meta_id' => (int) $rspmeac_row->meta_id,
				'status'  => 'change',
				'before'  => null === $rspmeac_row->meta_value ? '' : (string) $rspmeac_row->meta_value,
				'after'   => null,
			);

			switch ( $operation['action'] ) {
				case 'delete':
					break;

				case 'delete_value':
					$rspmeac_entry['after'] = '';
					if ( '' === $rspmeac_entry['before'] ) {
						$rspmeac_entry['status'] = 'noop';
					}
					break;

				case 'overwrite':
					$rspmeac_entry['after'] = $operation['new_value'];
					$rspmeac_same           = isset( $rspmeac_row->is_same ) ? (bool) (int) $rspmeac_row->is_same : ( maybe_serialize( $operation['new_value'] ) === $rspmeac_entry['before'] );
					if ( $rspmeac_same ) {
						$rspmeac_entry['status'] = 'noop';
					}
					break;

				default:
					// A value above the walker's byte limit was not loaded.
					if ( null === $rspmeac_row->meta_value ) {
						$rspmeac_entry['status'] = 'skip';
						break;
					}

					// Raw DB value: one unserialize layer here (without object
					// instantiation); nested serialized strings are handled
					// inside the replace walker.
					$rspmeac_value = RSPMEAC_Value_Replacer::unserialize( $rspmeac_entry['before'] );

					if ( ! $rspmeac_value['ok'] ) {
						$rspmeac_entry['status'] = 'skip';
						break;
					}

					$rspmeac_result = RSPMEAC_Value_Replacer::replace( $rspmeac_value['value'], $operation['search'], $operation['replace'], ( 'search_replace_value_and_key' === $operation['action'] ) );

					if ( ! $rspmeac_result['ok'] ) {
						$rspmeac_entry['status'] = 'skip';
					} elseif ( ! $rspmeac_result['changed'] ) {
						$rspmeac_entry['status'] = 'noop';
					} else {
						$rspmeac_entry['after'] = $rspmeac_result['value'];
					}
					break;
			}

			$rspmeac_plan[] = $rspmeac_entry;
		}

		return $rspmeac_plan;
	}

	/**
	 * Run one batch of an operation, or a dry run of one batch.
	 *
	 * @param array $operation {
	 *     Operation.
	 *
	 *     @type string $meta_key      Meta key (verbatim). Required.
	 *     @type string $action        One of actions(). Required.
	 *     @type string $op_id         Operation id, 8-64 characters a-z, 0-9, _ and -. Required for a real run.
	 *     @type int    $cursor        Last processed post id. Default 0.
	 *     @type string $new_value     New value (overwrite), unslashed.
	 *     @type string $search        Text to find (search & replace), unslashed, not empty.
	 *     @type string $replace       Replacement text, unslashed.
	 *     @type bool   $dry_run       Report what would change and write nothing. Default false.
	 *     @type int    $batch_size    Posts per batch, 1-5000 (MAX_BATCH_SIZE). Default the setting.
	 *     @type int    $preview_limit Dry run: number of examples, at most 20. Default 5.
	 *     @type int    $completed     Dry run: posts walked by the previous batches. Default 0.
	 * }
	 * @param array $context {
	 *     Caller context.
	 *
	 *     @type int $actor User id of the caller; 0 when there is none.
	 * }
	 * @return array|WP_Error See RSPMEAC_API::run_batch().
	 */
	public static function run_batch( array $operation, array $context = array() ) {
		$rspmeac_op = self::normalize( $operation );

		if ( is_wp_error( $rspmeac_op ) ) {
			return $rspmeac_op;
		}

		if ( $rspmeac_op['dry_run'] ) {
			return self::run_dry( $rspmeac_op );
		}

		return self::run_real( $rspmeac_op, self::actor( $context ) );
	}

	/**
	 * The caller of an operation: context actor, or the current user when it is missing.
	 *
	 * @param array $context Caller context.
	 * @return int User id (0 without a user).
	 */
	private static function actor( array $context ) {
		return array_key_exists( 'actor', $context ) ? (int) $context['actor'] : get_current_user_id();
	}

	/**
	 * Read a checkpoint straight from the database.
	 *
	 * A long-running process (WP-CLI, a queue worker) may hold an old copy of
	 * the option, or remember that it did not exist; a checkpoint written by
	 * another request in the meantime must not be overwritten.
	 *
	 * @param string $name Option name.
	 * @return mixed Checkpoint array, or false when there is none.
	 */
	private static function read_checkpoint( $name ) {
		RSPMEAC_Lock::forget_cached_option( $name );

		return get_option( $name, false );
	}

	/**
	 * Dry run of one batch: the same selection and plan as a real run, no writes at all.
	 *
	 * No lock, no checkpoint, no overview refresh, no purge, no action hook.
	 *
	 * @param array $operation Normalized operation.
	 * @return array Batch result.
	 */
	private static function run_dry( array $operation ) {
		$rspmeac_total                               = self::count_posts( $operation['meta_key'], $operation['action'] );
		list( $rspmeac_post_ids, $rspmeac_has_more ) = self::next_batch( $operation, $operation['cursor'] );

		$rspmeac_rows = self::fetch_rows( $operation, $rspmeac_post_ids );

		// Planned post by post and dropped at once: only the counts and the
		// few previewed entries are kept, not every before / after value.
		$rspmeac_counts  = array(
			'change' => 0,
			'skip'   => 0,
		);
		$rspmeac_preview = array();

		foreach ( array_keys( $rspmeac_rows ) as $rspmeac_post_id ) {
			foreach ( self::plan_rows( $rspmeac_rows[ $rspmeac_post_id ], $operation ) as $rspmeac_entry ) {
				if ( 'noop' === $rspmeac_entry['status'] ) {
					continue;
				}
				++$rspmeac_counts[ $rspmeac_entry['status'] ];
				if ( 'change' === $rspmeac_entry['status'] && count( $rspmeac_preview ) < $operation['preview_limit'] ) {
					$rspmeac_preview[] = array(
						'post_id' => $rspmeac_entry['post_id'],
						'meta_id' => $rspmeac_entry['meta_id'],
						'before'  => self::preview_text( $rspmeac_entry['before'] ),
						'after'   => null === $rspmeac_entry['after'] ? null : self::preview_text( maybe_serialize( $rspmeac_entry['after'] ) ),
					);
				}
			}
			unset( $rspmeac_rows[ $rspmeac_post_id ] );
		}

		$rspmeac_walked = count( $rspmeac_post_ids );

		return array(
			'status'    => $rspmeac_has_more ? 'continue' : 'done',
			'dry_run'   => true,
			'op_id'     => $operation['op_id'],
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Result field, not a database query argument.
			'meta_key'  => $operation['meta_key'],
			'action'    => $operation['action'],
			'cursor'    => $rspmeac_walked > 0 ? end( $rspmeac_post_ids ) : $operation['cursor'],
			'has_more'  => $rspmeac_has_more,
			'total'     => $rspmeac_total,
			'completed' => $rspmeac_has_more ? min( $rspmeac_total, $operation['completed'] + $rspmeac_walked ) : $rspmeac_total,
			'batch'     => array(
				'walked'     => $rspmeac_walked,
				'processed'  => $rspmeac_walked,
				'changed'    => $rspmeac_counts['change'],
				'skipped'    => $rspmeac_counts['skip'],
				'failed_ids' => array(),
			),
			'row'       => null,
			'preview'   => $rspmeac_preview,
		);
	}

	/**
	 * Shorten a value for a dry-run example.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function preview_text( $value ) {
		$rspmeac_text = is_scalar( $value ) ? (string) $value : '';

		if ( function_exists( 'mb_strimwidth' ) ) {
			return mb_strimwidth( $rspmeac_text, 0, self::PREVIEW_LENGTH, '…' );
		}

		return ( strlen( $rspmeac_text ) > self::PREVIEW_LENGTH ) ? substr( $rspmeac_text, 0, self::PREVIEW_LENGTH ) . '…' : $rspmeac_text;
	}

	/**
	 * Real run of one batch.
	 *
	 * Concurrency and resume safety:
	 *  - One batch per meta key at a time (atomic batch lock): concurrent
	 *    operations started at the same moment, and a retried batch whose
	 *    first attempt is still running, cannot both pass the checkpoint
	 *    checks. The caller waits and retries a busy key.
	 *  - The checkpoint stores the owner and the operation id, so another
	 *    user cannot continue or hijack an operation via a guessed op_id.
	 *  - The checkpoint stores the last completed keyset cursor, so a retried
	 *    batch never replays processed rows; this keeps non-idempotent
	 *    actions such as search & replace safe to retry. Search & replace
	 *    stores it after every changed post, so a batch that dies midway is
	 *    resumed after the last written post.
	 *  - The last batch leaves its result behind (save_finished()): a retry
	 *    after a lost final response gets that result instead of a new run.
	 *
	 * @param array $operation Normalized operation.
	 * @param int   $actor     User id of the caller.
	 * @return array|WP_Error Batch result.
	 */
	private static function run_real( array $operation, $actor ) {
		$rspmeac_lock_name  = RSPMEAC_Lock::batch_lock_name( $operation['meta_key'] );
		$rspmeac_lock_token = RSPMEAC_Lock::acquire( $rspmeac_lock_name );

		if ( false === $rspmeac_lock_token ) {
			return new WP_Error(
				'rspmeac_busy',
				__( 'This meta key is busy with another batch. Waiting…', 'post-meta-eac-rotistudio' ),
				array( 'retry_after' => self::RETRY_AFTER )
			);
		}

		$rspmeac_lock = array(
			'name'  => $rspmeac_lock_name,
			'token' => $rspmeac_lock_token,
		);

		$rspmeac_replayed = false;

		try {
			$rspmeac_result = self::run_locked( $operation, $actor, $rspmeac_lock, $rspmeac_replayed );
		} finally {
			// Released before the response is sent, so the next batch never
			// finds the key busy just because the shutdown callback has not run yet.
			RSPMEAC_Lock::release( $rspmeac_lock['name'], $rspmeac_lock['token'] );
		}

		if ( ! is_wp_error( $rspmeac_result ) && ! $rspmeac_replayed ) {
			/**
			 * Fires after a real batch of an operation has run (never for a dry run).
			 *
			 * @since 2.0.0
			 *
			 * @param array $result    Batch result, see RSPMEAC_API::run_batch().
			 * @param array $operation Normalized operation. Includes the new value and the search
			 *                         and replace texts, which can be sensitive: do not log them.
			 * @param array $context   { actor: int }.
			 */
			do_action( 'rspmeac_operation_batch_completed', $rspmeac_result, $operation, array( 'actor' => $actor ) );
		}

		return $rspmeac_result;
	}

	/**
	 * Body of a real batch, run while the batch lock is held.
	 *
	 * A batch that runs longer than RENEW_INTERVAL renews the batch lock and
	 * stores its progress, so the lock is never taken over as abandoned while
	 * the batch is still alive. If the renewal fails, the batch stops after
	 * the current post and reports 'continue'.
	 *
	 * @param array $operation Normalized operation.
	 * @param int   $actor     User id of the caller.
	 * @param array $lock      { name, token } of the held batch lock; the token is updated on renewal.
	 * @param bool  $replayed  Set to true when the stored result of the finished operation is returned.
	 * @return array|WP_Error Batch result.
	 */
	private static function run_locked( array $operation, $actor, array &$lock, &$replayed ) {
		$rspmeac_meta_key    = $operation['meta_key'];
		$rspmeac_action      = $operation['action'];
		$rspmeac_checkpoint  = self::checkpoint_name( $rspmeac_meta_key );
		$rspmeac_fingerprint = self::fingerprint( $operation );
		$rspmeac_start       = self::resolve_checkpoint( self::read_checkpoint( $rspmeac_checkpoint ), $operation, $actor, $rspmeac_fingerprint, time() );

		if ( is_wp_error( $rspmeac_start ) ) {
			return $rspmeac_start;
		}

		if ( null !== $rspmeac_start['replay'] ) {
			$replayed = true;

			return $rspmeac_start['replay'];
		}

		$rspmeac_cursor    = $rspmeac_start['cursor'];
		$rspmeac_total     = null === $rspmeac_start['total'] ? self::count_posts( $rspmeac_meta_key, $rspmeac_action ) : $rspmeac_start['total'];
		$rspmeac_completed = $rspmeac_start['completed'];

		self::save_checkpoint( $rspmeac_checkpoint, $operation['op_id'], $actor, $rspmeac_fingerprint, $rspmeac_cursor, $rspmeac_total, $rspmeac_completed );

		list( $rspmeac_post_ids, $rspmeac_has_more ) = self::next_batch( $operation, $rspmeac_cursor );

		// The rows of the batch (one query, not N+1): the row-level actions
		// write them by meta_id, and every action reports changed rows.
		$rspmeac_rows_by_post = self::fetch_rows( $operation, $rspmeac_post_ids );

		// Every action writes row by row through the meta id: the *_post_meta()
		// wrappers redirect revision IDs to the parent post (wp_is_post_revision),
		// and the key-based meta API matches meta keys case- and
		// accent-insensitively (the column collation), so it would also change
		// variants such as "_Price" that are separate keys in the table.
		$rspmeac_processed = 0;
		$rspmeac_changed   = 0;
		$rspmeac_skipped   = 0;
		$rspmeac_failed    = array();
		$rspmeac_last_id   = $rspmeac_cursor;
		$rspmeac_walked    = 0;
		$rspmeac_renewed   = time();

		foreach ( $rspmeac_post_ids as $rspmeac_post_id ) {
			if ( time() - $rspmeac_renewed >= self::RENEW_INTERVAL ) {
				$rspmeac_new_token = RSPMEAC_Lock::renew( $lock['name'], $lock['token'] );
				if ( false === $rspmeac_new_token ) {
					// The lock is no longer ours: stop before the next post.
					$rspmeac_has_more = true;
					break;
				}
				$lock['token']   = $rspmeac_new_token;
				$rspmeac_renewed = time();
				self::save_checkpoint( $rspmeac_checkpoint, $operation['op_id'], $actor, $rspmeac_fingerprint, $rspmeac_last_id, $rspmeac_total, min( $rspmeac_total, $rspmeac_completed + $rspmeac_walked ) );
			}

			++$rspmeac_walked;
			$rspmeac_last_id = $rspmeac_post_id;
			$rspmeac_post_ok = true;
			$rspmeac_plan    = self::plan_rows( isset( $rspmeac_rows_by_post[ $rspmeac_post_id ] ) ? $rspmeac_rows_by_post[ $rspmeac_post_id ] : array(), $operation );
			$rspmeac_changes = count( array_keys( array_column( $rspmeac_plan, 'status' ), 'change', true ) );

			foreach ( $rspmeac_plan as $rspmeac_entry ) {
				if ( 'skip' === $rspmeac_entry['status'] ) {
					++$rspmeac_skipped;
					continue;
				}

				if ( 'noop' === $rspmeac_entry['status'] ) {
					continue;
				}

				if ( 'delete' === $rspmeac_action ) {
					// A false return only means failure when the row still exists -
					// a filter or a concurrent change may have removed it already.
					if ( delete_metadata_by_mid( 'post', $rspmeac_entry['meta_id'] ) ) {
						++$rspmeac_changed;
					} elseif ( self::row_exists( $rspmeac_entry['meta_id'] ) ) {
						$rspmeac_post_ok = false;
					}
					continue;
				}

				if ( update_metadata_by_mid( 'post', $rspmeac_entry['meta_id'], $rspmeac_entry['after'] ) ) {
					++$rspmeac_changed;
				} elseif ( 'overwrite' !== $rspmeac_action || ! self::row_has_value( $rspmeac_entry['meta_id'], maybe_serialize( $rspmeac_entry['after'] ) ) ) {
					// For overwrite, false also means the row already holds the
					// new value (a concurrent change); anything else is a failure.
					$rspmeac_post_ok = false;
				}
			}

			// Search & replace is not idempotent: remember every written post,
			// so a batch that dies midway is never applied twice on retry.
			if ( $rspmeac_post_ok && self::is_search_replace( $rspmeac_action ) && $rspmeac_changes > 0 ) {
				self::save_checkpoint( $rspmeac_checkpoint, $operation['op_id'], $actor, $rspmeac_fingerprint, $rspmeac_post_id, $rspmeac_total, min( $rspmeac_total, $rspmeac_completed + $rspmeac_walked ) );
			}

			if ( $rspmeac_post_ok ) {
				++$rspmeac_processed;
			} else {
				$rspmeac_failed[] = $rspmeac_post_id;
			}
		}

		$rspmeac_completed = min( $rspmeac_total, $rspmeac_completed + $rspmeac_walked );

		$rspmeac_ends = ! $rspmeac_has_more || ! empty( $rspmeac_failed );

		if ( ! $rspmeac_ends ) {
			// Persist the checkpoint for the next batch (and for safe retries).
			self::save_checkpoint( $rspmeac_checkpoint, $operation['op_id'], $actor, $rspmeac_fingerprint, $rspmeac_last_id, $rspmeac_total, $rspmeac_completed );
		}

		// Keep the overview index in sync for the affected key only - a full
		// rebuild would force another multi-minute site-wide scan. Always
		// refresh when the operation ends: the last batch can be empty when the
		// post count is an exact multiple of the batch size. The refreshed row is
		// returned, so the caller updates its table without another request.
		$rspmeac_row = null;
		if ( $rspmeac_ends ) {
			$rspmeac_rows = RSPMEAC_Overview::refresh_keys( array( $rspmeac_meta_key ) );
			$rspmeac_row  = isset( $rspmeac_rows[0] ) ? $rspmeac_rows[0] : null;
			RSPMEAC_Lock::purge_expired();
		}

		if ( ! empty( $rspmeac_failed ) ) {
			$rspmeac_status = 'failed';
		} else {
			$rspmeac_status = $rspmeac_has_more ? 'continue' : 'done';
		}

		$rspmeac_result = array(
			'status'    => $rspmeac_status,
			'dry_run'   => false,
			'op_id'     => $operation['op_id'],
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Result field, not a database query argument.
			'meta_key'  => $rspmeac_meta_key,
			'action'    => $rspmeac_action,
			'cursor'    => $rspmeac_last_id,
			'has_more'  => 'continue' === $rspmeac_status,
			'total'     => $rspmeac_total,
			'completed' => 'done' === $rspmeac_status ? $rspmeac_total : $rspmeac_completed,
			'batch'     => array(
				'walked'     => $rspmeac_walked,
				'processed'  => $rspmeac_processed,
				'changed'    => $rspmeac_changed,
				'skipped'    => $rspmeac_skipped,
				'failed_ids' => $rspmeac_failed,
			),
			'row'       => $rspmeac_row,
			'preview'   => array(),
		);

		if ( $rspmeac_ends ) {
			self::save_finished( $rspmeac_checkpoint, $operation['op_id'], $actor, $rspmeac_fingerprint, $rspmeac_result );
		}

		return $rspmeac_result;
	}

	/**
	 * Stop an operation after its current batch: delete its checkpoint.
	 *
	 * Without this, the meta key stays reserved for the stopped operation
	 * until its checkpoint expires (5 minutes after the last batch).
	 *
	 * With $force the checkpoint is removed whoever owns it: a user could
	 * otherwise keep a meta key reserved with harmless batches forever. The
	 * caller decides who may force (the REST route: manage_options; WP-CLI).
	 * The other operation stops at its next batch with a conflict.
	 *
	 * @param string $meta_key Meta key.
	 * @param string $op_id    Operation id.
	 * @param int    $actor    User id of the caller.
	 * @param bool   $force    Remove the checkpoint of another operation or user too.
	 * @return true|WP_Error True when the checkpoint is gone (or there was none);
	 *                       'rspmeac_busy' while a batch runs, 'rspmeac_operation_conflict'
	 *                       when the checkpoint belongs to another operation or user (without $force).
	 */
	public static function cancel( $meta_key, $op_id, $actor, $force = false ) {
		$rspmeac_meta_key = rspmeac_normalize_meta_key( $meta_key );

		if ( '' === $rspmeac_meta_key ) {
			return new WP_Error( 'rspmeac_invalid_meta_key', __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) );
		}

		$rspmeac_lock_name  = RSPMEAC_Lock::batch_lock_name( $rspmeac_meta_key );
		$rspmeac_lock_token = RSPMEAC_Lock::acquire( $rspmeac_lock_name );

		if ( false === $rspmeac_lock_token ) {
			return new WP_Error(
				'rspmeac_busy',
				__( 'This meta key is busy with another batch. Waiting…', 'post-meta-eac-rotistudio' ),
				array( 'retry_after' => self::RETRY_AFTER )
			);
		}

		try {
			$rspmeac_name  = self::checkpoint_name( $rspmeac_meta_key );
			$rspmeac_state = self::read_checkpoint( $rspmeac_name );
			$rspmeac_live  = self::is_live( $rspmeac_state, time() );
			$rspmeac_owned = $rspmeac_live
				&& $rspmeac_state['op_id'] === $op_id
				&& ( isset( $rspmeac_state['user_id'] ) ? (int) $rspmeac_state['user_id'] : 0 ) === (int) $actor;

			if ( $rspmeac_live && ! $rspmeac_owned && ! $force ) {
				return new WP_Error(
					'rspmeac_operation_conflict',
					__( 'Another operation is already running on this meta key. Please wait until it finishes, then refresh the page.', 'post-meta-eac-rotistudio' )
				);
			}

			// Own checkpoint, or an expired / broken one: the key is free afterwards.
			if ( false !== $rspmeac_state ) {
				delete_option( $rspmeac_name );
			}
		} finally {
			RSPMEAC_Lock::release( $rspmeac_lock_name, $rspmeac_lock_token );
		}

		return true;
	}
}
