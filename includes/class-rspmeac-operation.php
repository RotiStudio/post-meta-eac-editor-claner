<?php
/**
 * Meta operations (delete, overwrite, search & replace): checkpoints and counts.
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
			AND p.post_status NOT IN ('trash', 'auto-draft')";

		if ( 'delete_value' === $action_type ) {
			$rspmeac_sql .= " AND pm.meta_value != ''";
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin progress total; static SQL + prepare().
		$rspmeac_count = $wpdb->get_var( $wpdb->prepare( $rspmeac_sql, $meta_key ) );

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
}
