<?php
/**
 * The cached meta key overview: rebuild, selective refresh and sample values.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta key overview index (keys, post types, counts, sizes, sources).
 *
 * @internal Use RSPMEAC_API from outside the plugin.
 */
final class RSPMEAC_Overview {

	/**
	 * Transient that stores the overview.
	 */
	const TRANSIENT = 'rspmeac_meta_overview';

	/**
	 * Whether a cached meta overview payload is complete and usable.
	 *
	 * @param mixed $overview Transient value.
	 * @return bool True when the overview can drive the dashboard table.
	 */
	public static function is_valid( $overview ) {
		return is_array( $overview )
			&& isset(
				$overview['meta_keys'],
				$overview['post_types'],
				$overview['post_counts'],
				$overview['sizes'],
				$overview['sources']
			)
			&& is_array( $overview['meta_keys'] )
			&& is_array( $overview['post_types'] )
			&& is_array( $overview['post_counts'] )
			&& is_array( $overview['sizes'] )
			&& is_array( $overview['sources'] );
	}

	/**
	 * Read the cached meta overview, or false when missing / incomplete.
	 *
	 * @return array|false Overview payload or false.
	 */
	public static function get() {
		$rspmeac_overview = get_transient( self::TRANSIENT );

		return self::is_valid( $rspmeac_overview ) ? $rspmeac_overview : false;
	}

	/**
	 * Store the meta overview with a fresh change stamp.
	 *
	 * The stamp changes on every save (full rebuild or selective refresh after
	 * an operation), so caches derived from the data, such as the field content
	 * search results, become invalid automatically.
	 *
	 * @param array $overview Overview payload.
	 * @return string The new stamp.
	 */
	public static function save( $overview ) {
		// Longer TTL: rebuild is explicit; use Refresh all data for a fresh scan.
		$overview['stamp'] = uniqid( '', true );
		set_transient( self::TRANSIENT, $overview, 12 * HOUR_IN_SECONDS );

		return $overview['stamp'];
	}

	/**
	 * Whether a meta key is in the cached overview.
	 *
	 * @param string $meta_key Meta key.
	 * @return bool
	 */
	public static function has_key( $meta_key ) {
		$rspmeac_overview = self::get();

		return false !== $rspmeac_overview && in_array( $meta_key, $rspmeac_overview['meta_keys'], true );
	}

	/**
	 * Clear the cached overview (the dashboard shows the Read data screen again).
	 *
	 * @return void
	 */
	public static function reset() {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * Whether an overview rebuild is running (its lock is held).
	 *
	 * @return bool
	 */
	public static function is_rebuilding() {
		return RSPMEAC_Lock::is_held( RSPMEAC_Lock::OVERVIEW );
	}

	/**
	 * Rebuild the full meta overview index and store it in a transient.
	 *
	 * This runs the expensive grouped postmeta scan. Call only from an explicit
	 * user action (Read data / Refresh all data), never on a cold page view.
	 *
	 * Only one rebuild runs at a time: when another request holds the rebuild
	 * lock, nothing is scanned (the dashboard shows the buttons disabled until
	 * the lock is released or abandoned).
	 *
	 * @return array|false Overview payload, or false when another rebuild is running.
	 */
	public static function rebuild() {
		global $wpdb;

		$rspmeac_lock_token = RSPMEAC_Lock::acquire( RSPMEAC_Lock::OVERVIEW );

		if ( false === $rspmeac_lock_token ) {
			return false;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			// Large WooCommerce catalogs can need several minutes for one scan.
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Optional raise for admin rebuild only.
			@set_time_limit( 300 );
		}

		// One grouped scan: per meta_key + post_type counts, and byte size that is
		// later summed per meta_key. COUNT(DISTINCT ...) counts posts, not rows.
		// Keys are grouped by their bytes: the column collation would merge
		// "_price", "_Price" and "_price " into one row, although they are
		// separate keys (MIN() returns the exact spelling of each group).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin overview rebuild; result cached in a transient.
		$rspmeac_type_rows = $wpdb->get_results(
			"SELECT MIN(pm.meta_key) AS meta_key, p.post_type,
				COUNT(DISTINCT CASE WHEN pm.meta_value != '' THEN pm.post_id END) AS cnt,
				SUM(LENGTH(pm.meta_key) + IFNULL(LENGTH(pm.meta_value), 0)) AS bytes
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.post_status NOT IN ('trash', 'auto-draft')
			GROUP BY CAST(pm.meta_key AS BINARY), p.post_type
			ORDER BY MIN(pm.meta_key) ASC, p.post_type ASC"
		);

		$rspmeac_overview = array(
			'meta_keys'   => array(),
			'post_types'  => array(),
			'post_counts' => array(),
			'sizes'       => array(),
			'sources'     => array(),
		);

		foreach ( (array) $rspmeac_type_rows as $rspmeac_row ) {
			if ( ! isset( $rspmeac_overview['post_types'][ $rspmeac_row->meta_key ] ) ) {
				$rspmeac_overview['meta_keys'][]                           = $rspmeac_row->meta_key;
				$rspmeac_overview['post_types'][ $rspmeac_row->meta_key ]  = array();
				$rspmeac_overview['post_counts'][ $rspmeac_row->meta_key ] = array();
				$rspmeac_overview['sizes'][ $rspmeac_row->meta_key ]       = 0;
			}
			$rspmeac_overview['post_types'][ $rspmeac_row->meta_key ][]                           = $rspmeac_row->post_type;
			$rspmeac_overview['post_counts'][ $rspmeac_row->meta_key ][ $rspmeac_row->post_type ] = (int) $rspmeac_row->cnt;
			$rspmeac_overview['sizes'][ $rspmeac_row->meta_key ]                                 += (int) $rspmeac_row->bytes;
		}

		$rspmeac_overview['sources'] = RSPMEAC_Sources::resolve( $rspmeac_overview['meta_keys'] );

		// A selective refresh that read the old overview must not save it back
		// over this one: both write under the same short lock.
		$rspmeac_write_token = RSPMEAC_Lock::acquire_wait( RSPMEAC_Lock::OVERVIEW_WRITE );
		try {
			$rspmeac_overview['stamp'] = self::save( $rspmeac_overview );
		} finally {
			if ( false !== $rspmeac_write_token ) {
				RSPMEAC_Lock::release( RSPMEAC_Lock::OVERVIEW_WRITE, $rspmeac_write_token );
			}
			RSPMEAC_Lock::release( RSPMEAC_Lock::OVERVIEW, $rspmeac_lock_token );
		}

		/**
		 * Fires after the overview index was rebuilt.
		 *
		 * @since 2.0.0
		 *
		 * @param string $stamp     Change stamp of the new overview.
		 * @param int    $key_count Number of meta keys.
		 */
		do_action( 'rspmeac_overview_rebuilt', $rspmeac_overview['stamp'], count( $rspmeac_overview['meta_keys'] ) );

		return $rspmeac_overview;
	}

	/**
	 * Truncate a sample meta value for the overview table display.
	 *
	 * @param string|null $sample Raw sample value.
	 * @return string Display string.
	 */
	public static function truncate_sample( $sample ) {
		if ( null === $sample || '' === $sample ) {
			return '';
		}

		if ( function_exists( 'mb_strimwidth' ) ) {
			return mb_strimwidth( $sample, 0, 100, '…' );
		}

		return ( strlen( $sample ) > 100 ) ? substr( $sample, 0, 100 ) . '…' : $sample;
	}

	/**
	 * Fetch one short sample value per meta key for the overview table.
	 *
	 * Uses LIMIT 1 per key instead of GROUP BY / MIN() over the full key set.
	 * On large WooCommerce catalogs the aggregate form can scan millions of
	 * postmeta rows; an indexed meta_key lookup that stops at the first hit
	 * stays near-constant cost per visible table row.
	 *
	 * @param array $meta_keys Meta keys to sample (current page / selection).
	 * @return array<string, string> Map of meta_key => raw sample (at most 400 characters).
	 */
	public static function get_samples( $meta_keys ) {
		global $wpdb;

		$rspmeac_samples = array();

		foreach ( (array) $meta_keys as $rspmeac_raw_key ) {
			$rspmeac_key = rspmeac_normalize_meta_key( $rspmeac_raw_key );
			if ( '' === $rspmeac_key ) {
				continue;
			}

			// LEFT() keeps huge LONGTEXT values out of PHP; JOIN + status filter
			// matches the count scope (no trash / auto-draft / orphan rows).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin sample preview; prepared LIMIT 1 on indexed meta_key.
			$rspmeac_value = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT LEFT(pm.meta_value, 400)
					FROM {$wpdb->postmeta} pm
					INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					WHERE pm.meta_key = %s
					AND CAST(pm.meta_key AS BINARY) = %s
					AND pm.meta_value != ''
					AND p.post_status NOT IN ('trash', 'auto-draft')
					LIMIT 1",
					$rspmeac_key,
					$rspmeac_key
				)
			);

			if ( null !== $rspmeac_value && '' !== $rspmeac_value ) {
				$rspmeac_samples[ $rspmeac_key ] = $rspmeac_value;
			}
		}

		return $rspmeac_samples;
	}

	/**
	 * Build a raw row for one meta key from overview fragments.
	 *
	 * @param string      $meta_key    Meta key.
	 * @param array       $post_types  Post types for the key.
	 * @param array       $post_counts Counts keyed by post type.
	 * @param int         $size_bytes  Byte size.
	 * @param string      $source      Source plugin label.
	 * @param string|null $sample      Optional raw sample value.
	 * @return array{meta_key: string, exists: bool, source: string, post_types: string[], counts: array<string,int>, count: int, size_bytes: int, sample: string}
	 */
	public static function build_row( $meta_key, $post_types, $post_counts, $size_bytes, $source, $sample = null ) {
		$rspmeac_types  = is_array( $post_types ) ? array_values( $post_types ) : array();
		$rspmeac_counts = is_array( $post_counts ) ? array_map( 'intval', $post_counts ) : array();

		return array(
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Row payload key, not a database query argument.
			'meta_key'   => $meta_key,
			'exists'     => true,
			'source'     => (string) $source,
			'post_types' => $rspmeac_types,
			'counts'     => $rspmeac_counts,
			'count'      => array_sum( $rspmeac_counts ),
			'size_bytes' => max( 0, (int) $size_bytes ),
			'sample'     => self::truncate_sample( $sample ),
		);
	}

	/**
	 * Raw rows of the given keys from a cached overview, with sample values.
	 *
	 * @param array    $overview Overview payload.
	 * @param string[] $keys     Meta keys (for example the current table page).
	 * @return array[] Raw rows, see build_row(), in the order of $keys.
	 */
	public static function rows_for_keys( array $overview, array $keys ) {
		$rspmeac_samples = empty( $keys ) ? array() : self::get_samples( $keys );
		$rspmeac_rows    = array();

		foreach ( $keys as $rspmeac_key ) {
			$rspmeac_rows[] = self::build_row(
				$rspmeac_key,
				isset( $overview['post_types'][ $rspmeac_key ] ) ? $overview['post_types'][ $rspmeac_key ] : array(),
				isset( $overview['post_counts'][ $rspmeac_key ] ) ? $overview['post_counts'][ $rspmeac_key ] : array(),
				isset( $overview['sizes'][ $rspmeac_key ] ) ? $overview['sizes'][ $rspmeac_key ] : 0,
				RSPMEAC_Sources::from_map( $rspmeac_key, $overview['sources'] ),
				isset( $rspmeac_samples[ $rspmeac_key ] ) ? $rspmeac_samples[ $rspmeac_key ] : null
			);
		}

		return $rspmeac_rows;
	}

	/**
	 * Refresh overview cache entries for selected meta keys only.
	 *
	 * Re-queries counts, sizes, post types, sources and sample values for the
	 * given keys, merges them into the cached overview when present, and returns
	 * raw rows for an in-place table update.
	 *
	 * @param array $meta_keys Meta keys to refresh.
	 * @return array[] Raw rows (see build_row()), one per unique valid key in input order;
	 *                 a key that no longer exists gives { meta_key, exists: false }.
	 */
	public static function refresh_keys( $meta_keys ) {
		global $wpdb;

		$rspmeac_keys = array();
		foreach ( (array) $meta_keys as $rspmeac_raw_key ) {
			$rspmeac_key = rspmeac_normalize_meta_key( $rspmeac_raw_key );
			if ( '' === $rspmeac_key ) {
				continue;
			}
			$rspmeac_keys[ $rspmeac_key ] = true;
		}
		$rspmeac_keys = array_keys( $rspmeac_keys );

		if ( empty( $rspmeac_keys ) ) {
			return array();
		}

		// array_keys() turns numeric-string keys into integers; meta keys are strings.
		$rspmeac_keys = array_map( 'strval', $rspmeac_keys );

		$rspmeac_placeholders = implode( ', ', array_fill( 0, count( $rspmeac_keys ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder count is built from array_fill(); every value is passed to prepare().
		$rspmeac_type_query = $wpdb->prepare(
			"SELECT MIN(pm.meta_key) AS meta_key, p.post_type,
				COUNT(DISTINCT CASE WHEN pm.meta_value != '' THEN pm.post_id END) AS cnt,
				SUM(LENGTH(pm.meta_key) + IFNULL(LENGTH(pm.meta_value), 0)) AS bytes
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key IN ( $rspmeac_placeholders )
			AND p.post_status NOT IN ('trash', 'auto-draft')
			GROUP BY CAST(pm.meta_key AS BINARY), p.post_type
			ORDER BY MIN(pm.meta_key) ASC, p.post_type ASC",
			$rspmeac_keys
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Admin selective refresh; query built with prepare() above.
		$rspmeac_type_rows = $wpdb->get_results( $rspmeac_type_query );
		$rspmeac_samples   = self::get_samples( $rspmeac_keys );

		$rspmeac_found_types  = array();
		$rspmeac_found_counts = array();
		$rspmeac_found_sizes  = array();

		// IN() matches case- and accent-insensitively: rows of other spellings
		// ("_Price" for "_price") are other keys, refreshed on their own.
		$rspmeac_wanted = array_fill_keys( $rspmeac_keys, true );

		foreach ( (array) $rspmeac_type_rows as $rspmeac_row ) {
			if ( ! isset( $rspmeac_wanted[ $rspmeac_row->meta_key ] ) ) {
				continue;
			}
			if ( ! isset( $rspmeac_found_types[ $rspmeac_row->meta_key ] ) ) {
				$rspmeac_found_types[ $rspmeac_row->meta_key ]  = array();
				$rspmeac_found_counts[ $rspmeac_row->meta_key ] = array();
				$rspmeac_found_sizes[ $rspmeac_row->meta_key ]  = 0;
			}
			$rspmeac_found_types[ $rspmeac_row->meta_key ][]                           = $rspmeac_row->post_type;
			$rspmeac_found_counts[ $rspmeac_row->meta_key ][ $rspmeac_row->post_type ] = (int) $rspmeac_row->cnt;
			$rspmeac_found_sizes[ $rspmeac_row->meta_key ]                            += (int) $rspmeac_row->bytes;
		}

		$rspmeac_sources = RSPMEAC_Sources::resolve( array_keys( $rspmeac_found_types ) );

		// Read-modify-write of the whole overview: two keys finishing at the
		// same time (two tabs, or the admin and an add-on) must not lose one
		// of the updates. When the lock stays busy, the update is still written.
		$rspmeac_write_token = RSPMEAC_Lock::acquire_wait( RSPMEAC_Lock::OVERVIEW_WRITE );
		try {
			RSPMEAC_Lock::forget_cached_option( '_transient_' . self::TRANSIENT );
			RSPMEAC_Lock::forget_cached_option( '_transient_timeout_' . self::TRANSIENT );
			$rspmeac_overview = self::get();

			if ( false !== $rspmeac_overview ) {
				// Drop the refreshed keys once, then re-add the ones that still exist.
				$rspmeac_overview['meta_keys'] = array_values( array_diff( $rspmeac_overview['meta_keys'], $rspmeac_keys ) );

				foreach ( $rspmeac_keys as $rspmeac_key ) {
					unset(
						$rspmeac_overview['post_types'][ $rspmeac_key ],
						$rspmeac_overview['post_counts'][ $rspmeac_key ],
						$rspmeac_overview['sizes'][ $rspmeac_key ],
						$rspmeac_overview['sources'][ $rspmeac_key ]
					);

					if ( ! isset( $rspmeac_found_types[ $rspmeac_key ] ) ) {
						continue;
					}

					$rspmeac_overview['meta_keys'][]                 = $rspmeac_key;
					$rspmeac_overview['post_types'][ $rspmeac_key ]  = $rspmeac_found_types[ $rspmeac_key ];
					$rspmeac_overview['post_counts'][ $rspmeac_key ] = $rspmeac_found_counts[ $rspmeac_key ];
					$rspmeac_overview['sizes'][ $rspmeac_key ]       = $rspmeac_found_sizes[ $rspmeac_key ];
					$rspmeac_overview['sources'][ $rspmeac_key ]     = $rspmeac_sources[ $rspmeac_key ];
				}

				sort( $rspmeac_overview['meta_keys'], SORT_STRING );
				self::save( $rspmeac_overview );
			}
		} finally {
			if ( false !== $rspmeac_write_token ) {
				RSPMEAC_Lock::release( RSPMEAC_Lock::OVERVIEW_WRITE, $rspmeac_write_token );
			}
		}

		$rspmeac_rows = array();
		foreach ( $rspmeac_keys as $rspmeac_key ) {
			if ( ! isset( $rspmeac_found_types[ $rspmeac_key ] ) ) {
				$rspmeac_rows[] = array(
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Row payload key, not a database query argument.
					'meta_key' => $rspmeac_key,
					'exists'   => false,
				);
				continue;
			}

			$rspmeac_rows[] = self::build_row(
				$rspmeac_key,
				$rspmeac_found_types[ $rspmeac_key ],
				$rspmeac_found_counts[ $rspmeac_key ],
				$rspmeac_found_sizes[ $rspmeac_key ],
				$rspmeac_sources[ $rspmeac_key ],
				isset( $rspmeac_samples[ $rspmeac_key ] ) ? $rspmeac_samples[ $rspmeac_key ] : null
			);
		}

		return $rspmeac_rows;
	}
}
