<?php
/**
 * Filtering, advanced search, sorting and paging of the meta key overview.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queries over the cached meta key overview.
 *
 * @internal Use RSPMEAC_API::query_meta_keys() from outside the plugin.
 */
final class RSPMEAC_Meta_Query {

	/**
	 * Sentinel value for filtering rows with an empty Source / Post Type value.
	 */
	const EMPTY_VALUE = 'rspmeac_empty';

	/**
	 * Allowed sort columns.
	 */
	const ORDERBY = array( 'meta_key', 'source', 'count', 'size' );

	/**
	 * Allowed advanced search scopes.
	 */
	const SEARCH_IN = array( 'all', 'meta_key', 'post_type', 'field_content' );

	/**
	 * Minimum length of a column text filter; shorter values are ignored.
	 */
	const FILTER_MIN_LENGTH = 2;

	/**
	 * Maximum length of the advanced search query.
	 */
	const SEARCH_MAX_LENGTH = 99;

	/**
	 * Seconds a search in stored values waits for another one to finish.
	 *
	 * @var float
	 */
	private static $field_search_wait = 10.0;

	/**
	 * Empty table filters.
	 *
	 * @return array{meta_key_search: string, post_type_search: string, source: string, post_type: string}
	 */
	public static function default_filters() {
		return array(
			'meta_key_search'  => '',
			'post_type_search' => '',
			'source'           => '',
			'post_type'        => '',
		);
	}

	/**
	 * Inactive advanced search.
	 *
	 * @return array{active: bool, query: string, in: string, meta_key: string, source: string}
	 */
	public static function default_search() {
		return array(
			'active'   => false,
			'query'    => '',
			'in'       => 'all',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Search field name, not a database query argument.
			'meta_key' => '',
			'source'   => '',
		);
	}

	/**
	 * Sort meta keys for the overview table before pagination.
	 *
	 * Tie-break is always meta key ascending so equal sources/counts/sizes stay stable.
	 *
	 * @param array  $meta_keys   List of meta keys.
	 * @param array  $post_counts Post counts keyed by meta key => post_type => count.
	 * @param string $orderby     Column: meta_key, source, count, or size.
	 * @param string $order       Direction: asc or desc.
	 * @param array  $sizes       Byte sizes keyed by meta key.
	 * @param array  $sources     Optional meta_key => plugin map (avoids per-compare lookups).
	 * @return array Sorted list of meta keys.
	 */
	public static function sort_keys( $meta_keys, $post_counts, $orderby, $order, $sizes = array(), $sources = array() ) {
		$rspmeac_keys = array_values( $meta_keys );
		$rspmeac_dir  = ( 'desc' === $order ) ? -1 : 1;

		usort(
			$rspmeac_keys,
			static function ( $rspmeac_a, $rspmeac_b ) use ( $orderby, $rspmeac_dir, $post_counts, $sizes, $sources ) {
				$rspmeac_cmp = 0;

				if ( 'source' === $orderby ) {
					$rspmeac_cmp = strcasecmp( RSPMEAC_Sources::from_map( $rspmeac_a, $sources ), RSPMEAC_Sources::from_map( $rspmeac_b, $sources ) );
				} elseif ( 'count' === $orderby ) {
					$rspmeac_count_a = isset( $post_counts[ $rspmeac_a ] ) ? array_sum( $post_counts[ $rspmeac_a ] ) : 0;
					$rspmeac_count_b = isset( $post_counts[ $rspmeac_b ] ) ? array_sum( $post_counts[ $rspmeac_b ] ) : 0;
					$rspmeac_cmp     = $rspmeac_count_a <=> $rspmeac_count_b;
				} elseif ( 'size' === $orderby ) {
					$rspmeac_size_a = isset( $sizes[ $rspmeac_a ] ) ? (int) $sizes[ $rspmeac_a ] : 0;
					$rspmeac_size_b = isset( $sizes[ $rspmeac_b ] ) ? (int) $sizes[ $rspmeac_b ] : 0;
					$rspmeac_cmp    = $rspmeac_size_a <=> $rspmeac_size_b;
				} else {
					$rspmeac_cmp = strcasecmp( $rspmeac_a, $rspmeac_b );
				}

				if ( 0 === $rspmeac_cmp ) {
					return strcasecmp( $rspmeac_a, $rspmeac_b );
				}

				return $rspmeac_cmp * $rspmeac_dir;
			}
		);

		return $rspmeac_keys;
	}

	/**
	 * Case-insensitive substring match helper (mbstring-safe when available).
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Needle.
	 * @return bool Whether needle is found in haystack.
	 */
	public static function contains( $haystack, $needle ) {
		if ( '' === $needle ) {
			return true;
		}

		if ( function_exists( 'mb_stripos' ) ) {
			return false !== mb_stripos( $haystack, $needle );
		}

		return false !== stripos( $haystack, $needle );
	}

	/**
	 * Filter meta keys by the active overview table filters.
	 *
	 * @param array $meta_keys  List of meta keys.
	 * @param array $post_types Post types keyed by meta key => list of types.
	 * @param array $filters    Filters, see default_filters().
	 * @param array $sources    Optional meta_key => plugin map.
	 * @return array Filtered meta keys.
	 */
	public static function filter_keys( $meta_keys, $post_types, $filters, $sources = array() ) {
		$rspmeac_filtered = array();
		foreach ( $meta_keys as $rspmeac_key ) {
			if ( '' !== $filters['meta_key_search'] && ! self::contains( $rspmeac_key, $filters['meta_key_search'] ) ) {
				continue;
			}

			$rspmeac_source = RSPMEAC_Sources::from_map( $rspmeac_key, $sources );
			if ( '' !== $filters['source'] ) {
				if ( self::EMPTY_VALUE === $filters['source'] ) {
					if ( '' !== $rspmeac_source ) {
						continue;
					}
				} elseif ( $rspmeac_source !== $filters['source'] ) {
					continue;
				}
			}

			$rspmeac_types = isset( $post_types[ $rspmeac_key ] ) ? $post_types[ $rspmeac_key ] : array();
			if ( '' !== $filters['post_type'] ) {
				if ( self::EMPTY_VALUE === $filters['post_type'] ) {
					if ( ! empty( $rspmeac_types ) ) {
						continue;
					}
				} elseif ( ! in_array( $filters['post_type'], $rspmeac_types, true ) ) {
					continue;
				}
			}

			if ( '' !== $filters['post_type_search'] ) {
				$rspmeac_type_hit = false;
				foreach ( $rspmeac_types as $rspmeac_type ) {
					if ( self::contains( $rspmeac_type, $filters['post_type_search'] ) ) {
						$rspmeac_type_hit = true;
						break;
					}
				}
				if ( ! $rspmeac_type_hit ) {
					continue;
				}
			}

			$rspmeac_filtered[] = $rspmeac_key;
		}

		return $rspmeac_filtered;
	}

	/**
	 * Sort select option values naturally (case-insensitive).
	 *
	 * The lists are not capped: every value must stay selectable.
	 *
	 * @param array $values Option values.
	 * @return string[] Sorted values.
	 */
	public static function sort_select_options( $values ) {
		$rspmeac_values = array_values( $values );
		natcasesort( $rspmeac_values );

		return array_values( $rspmeac_values );
	}

	/**
	 * Collect unique Source values for the filter select (ASC).
	 *
	 * @param array $meta_keys Meta keys to scan.
	 * @param array $sources   Optional meta_key => plugin map.
	 * @return array{values: string[], has_empty: bool}
	 */
	public static function source_options( $meta_keys, $sources = array() ) {
		$rspmeac_values    = array();
		$rspmeac_has_empty = false;

		foreach ( $meta_keys as $rspmeac_key ) {
			$rspmeac_source = RSPMEAC_Sources::from_map( $rspmeac_key, $sources );
			if ( '' === $rspmeac_source ) {
				$rspmeac_has_empty = true;
				continue;
			}
			$rspmeac_values[ $rspmeac_source ] = $rspmeac_source;
		}

		return array(
			'values'    => self::sort_select_options( $rspmeac_values ),
			'has_empty' => $rspmeac_has_empty,
		);
	}

	/**
	 * Collect unique Post Type values for the filter select (ASC).
	 *
	 * @param array $post_types Post types keyed by meta key => list of types.
	 * @return array{values: string[], has_empty: bool}
	 */
	public static function post_type_options( $post_types ) {
		$rspmeac_values    = array();
		$rspmeac_has_empty = false;

		foreach ( $post_types as $rspmeac_types ) {
			if ( empty( $rspmeac_types ) ) {
				$rspmeac_has_empty = true;
				continue;
			}
			foreach ( $rspmeac_types as $rspmeac_type ) {
				if ( '' === $rspmeac_type ) {
					$rspmeac_has_empty = true;
					continue;
				}
				$rspmeac_values[ $rspmeac_type ] = $rspmeac_type;
			}
		}

		return array(
			'values'    => self::sort_select_options( $rspmeac_values ),
			'has_empty' => $rspmeac_has_empty,
		);
	}

	/**
	 * Clean a raw advanced search input value.
	 *
	 * Strips tags and null bytes to block HTML/JS injection, but keeps quotes,
	 * braces and colons so serialized PHP fragments and meta keys stay
	 * searchable verbatim. Non-string input (for example an array from
	 * "name[]=") is rejected.
	 *
	 * @param mixed $raw Raw (slashed) request value.
	 * @return string Cleaned value, or empty string when invalid.
	 */
	public static function clean_search_input( $raw ) {
		if ( ! is_string( $raw ) ) {
			return '';
		}

		$rspmeac_value = wp_check_invalid_utf8( wp_unslash( $raw ) );
		$rspmeac_value = str_replace( "\0", '', $rspmeac_value );
		$rspmeac_value = wp_strip_all_tags( $rspmeac_value );

		return str_replace( array( '<', '>' ), '', $rspmeac_value );
	}

	/**
	 * Sanitize the advanced search query string.
	 *
	 * @param mixed $raw Raw input.
	 * @return string Sanitized query (max 99 characters).
	 */
	public static function sanitize_search_query( $raw ) {
		$rspmeac_value = self::clean_search_input( $raw );

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $rspmeac_value, 0, self::SEARCH_MAX_LENGTH );
		}

		return substr( $rspmeac_value, 0, self::SEARCH_MAX_LENGTH );
	}

	/**
	 * Find meta keys whose stored values contain the search needle.
	 *
	 * Uses a prepared LIKE query; the needle is never executed as code.
	 *
	 * The query scans every meta value, so only one runs at a time on a site
	 * (other searches wait a few seconds, then get null), and the last result
	 * of each user is cached for 10 minutes: one transient per user, so the
	 * options table does not grow with every distinct search. The cache entry
	 * holds the overview change stamp: every plugin operation and every
	 * rebuild changes it, so paging, sorting and filtering reuse the result,
	 * but data changed by the plugin is never served stale.
	 *
	 * @param string $search        Search needle.
	 * @param string $meta_key_only Optional exact meta key restriction.
	 * @param string $cache_stamp   Overview change stamp ('' disables the cache).
	 * @return string[]|null Matching meta keys, or null when another search kept the scan busy.
	 */
	public static function search_by_field_content( $search, $meta_key_only = '', $cache_stamp = '' ) {
		global $wpdb;

		if ( '' === $search ) {
			return array();
		}

		$rspmeac_cache_name = 'rspmeac_fcs_u' . get_current_user_id();
		$rspmeac_cache_hash = md5( wp_json_encode( array( $search, $meta_key_only, $cache_stamp ) ) );

		if ( '' !== $cache_stamp ) {
			$rspmeac_cached = get_transient( $rspmeac_cache_name );

			if ( is_array( $rspmeac_cached ) && isset( $rspmeac_cached['hash'], $rspmeac_cached['keys'] ) && $rspmeac_cached['hash'] === $rspmeac_cache_hash && is_array( $rspmeac_cached['keys'] ) ) {
				return $rspmeac_cached['keys'];
			}
		}

		$rspmeac_lock = RSPMEAC_Lock::acquire_wait( RSPMEAC_Lock::FIELD_SEARCH, self::$field_search_wait );
		if ( false === $rspmeac_lock ) {
			return null;
		}

		$rspmeac_like = '%' . $wpdb->esc_like( $search ) . '%';

		if ( '' !== $meta_key_only ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin search; overview already cached separately.
			$rspmeac_keys = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT MIN(pm.meta_key)
					FROM {$wpdb->postmeta} pm
					INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					WHERE pm.meta_value LIKE %s
					AND pm.meta_key = %s
					AND CAST(pm.meta_key AS BINARY) = %s
					AND p.post_status NOT IN ('trash', 'auto-draft')
					GROUP BY CAST(pm.meta_key AS BINARY)",
					$rspmeac_like,
					$meta_key_only,
					$meta_key_only
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin search across meta values; scoped to non-trash posts.
			$rspmeac_keys = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT MIN(pm.meta_key)
					FROM {$wpdb->postmeta} pm
					INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					WHERE pm.meta_value LIKE %s
					AND p.post_status NOT IN ('trash', 'auto-draft')
					GROUP BY CAST(pm.meta_key AS BINARY)",
					$rspmeac_like
				)
			);
		}

		RSPMEAC_Lock::release( RSPMEAC_Lock::FIELD_SEARCH, $rspmeac_lock );

		$rspmeac_keys = is_array( $rspmeac_keys ) ? $rspmeac_keys : array();

		if ( '' !== $cache_stamp ) {
			set_transient(
				$rspmeac_cache_name,
				array(
					'hash' => $rspmeac_cache_hash,
					'keys' => $rspmeac_keys,
				),
				10 * MINUTE_IN_SECONDS
			);
		}

		return $rspmeac_keys;
	}

	/**
	 * Apply the advanced search criteria to the meta key list.
	 *
	 * @param array  $meta_keys   Meta keys.
	 * @param array  $post_types  Post types keyed by meta key.
	 * @param array  $search      Search, see default_search().
	 * @param array  $sources     Optional meta_key => plugin map.
	 * @param string $cache_stamp Overview change stamp for the field content search cache.
	 * @return array|null Filtered meta keys, or null when the search in stored values was busy.
	 */
	public static function apply_advanced_search( $meta_keys, $post_types, $search, $sources = array(), $cache_stamp = '' ) {
		if ( empty( $search['active'] ) ) {
			return $meta_keys;
		}

		$rspmeac_keys = array_values( $meta_keys );

		if ( '' !== $search['meta_key'] ) {
			$rspmeac_keys = in_array( $search['meta_key'], $rspmeac_keys, true )
				? array( $search['meta_key'] )
				: array();
		}

		if ( '' !== $search['source'] ) {
			$rspmeac_source_filtered = array();
			foreach ( $rspmeac_keys as $rspmeac_key ) {
				$rspmeac_source = RSPMEAC_Sources::from_map( $rspmeac_key, $sources );
				if ( self::EMPTY_VALUE === $search['source'] ) {
					if ( '' === $rspmeac_source ) {
						$rspmeac_source_filtered[] = $rspmeac_key;
					}
				} elseif ( $rspmeac_source === $search['source'] ) {
					$rspmeac_source_filtered[] = $rspmeac_key;
				}
			}
			$rspmeac_keys = $rspmeac_source_filtered;
		}

		if ( '' === $search['query'] ) {
			return $rspmeac_keys;
		}

		$rspmeac_in         = $search['in'];
		$rspmeac_value_keys = array();

		if ( 'field_content' === $rspmeac_in || 'all' === $rspmeac_in ) {
			$rspmeac_found = self::search_by_field_content( $search['query'], $search['meta_key'], $cache_stamp );
			if ( null === $rspmeac_found ) {
				return null;
			}
			$rspmeac_value_keys = array_fill_keys( $rspmeac_found, true );
		}

		$rspmeac_matched = array();
		foreach ( $rspmeac_keys as $rspmeac_key ) {
			$rspmeac_hit = false;

			if ( 'meta_key' === $rspmeac_in || 'all' === $rspmeac_in ) {
				if ( self::contains( $rspmeac_key, $search['query'] ) ) {
					$rspmeac_hit = true;
				}
			}

			if ( ! $rspmeac_hit && ( 'post_type' === $rspmeac_in || 'all' === $rspmeac_in ) ) {
				$rspmeac_types = isset( $post_types[ $rspmeac_key ] ) ? $post_types[ $rspmeac_key ] : array();
				foreach ( $rspmeac_types as $rspmeac_type ) {
					if ( self::contains( $rspmeac_type, $search['query'] ) ) {
						$rspmeac_hit = true;
						break;
					}
				}
			}

			if ( ! $rspmeac_hit && ( 'field_content' === $rspmeac_in || 'all' === $rspmeac_in ) ) {
				if ( isset( $rspmeac_value_keys[ $rspmeac_key ] ) ) {
					$rspmeac_hit = true;
				}
			}

			if ( $rspmeac_hit ) {
				$rspmeac_matched[] = $rspmeac_key;
			}
		}

		return $rspmeac_matched;
	}

	/**
	 * Run a full table query over an overview: search, filters, sort, page.
	 *
	 * Facets (the Source and Post Type filter choices) are built from the full
	 * overview, so the choices stay stable while filtering.
	 *
	 * @param array $overview Overview from RSPMEAC_Overview::get().
	 * @param array $args {
	 *     Query arguments. String values are used as given (clean them first);
	 *     missing keys get their defaults.
	 *
	 *     @type array  $search   Advanced search, see default_search().
	 *     @type array  $filters  Column filters, see default_filters().
	 *     @type string $orderby  Sort column: meta_key, source, count or size. Default 'meta_key'.
	 *     @type string $order    'asc' or 'desc'. Default 'asc'.
	 *     @type int    $page     Requested page (clamped to the last page). Default 1.
	 *     @type int    $per_page Rows per page, at most 500. Default the setting.
	 * }
	 * @return array|WP_Error {keys: string[], total: int, pages: int, page: int, per_page: int, stamp: string, facets: array},
	 *                        or WP_Error 'rspmeac_busy' when another search in stored values kept the scan busy.
	 */
	public static function query( array $overview, array $args ) {
		$rspmeac_args = array_merge(
			array(
				'search'   => array(),
				'filters'  => array(),
				'orderby'  => 'meta_key',
				'order'    => 'asc',
				'page'     => 1,
				'per_page' => 0,
			),
			$args
		);

		// Missing search / filter keys get their defaults, unknown sort values the default sort.
		$rspmeac_args['search']  = array_merge( self::default_search(), is_array( $rspmeac_args['search'] ) ? $rspmeac_args['search'] : array() );
		$rspmeac_args['filters'] = array_merge( self::default_filters(), is_array( $rspmeac_args['filters'] ) ? $rspmeac_args['filters'] : array() );
		if ( ! in_array( $rspmeac_args['orderby'], self::ORDERBY, true ) ) {
			$rspmeac_args['orderby'] = 'meta_key';
		}
		if ( 'desc' !== $rspmeac_args['order'] ) {
			$rspmeac_args['order'] = 'asc';
		}

		$rspmeac_stamp   = isset( $overview['stamp'] ) ? (string) $overview['stamp'] : '';
		$rspmeac_sources = $overview['sources'];

		$rspmeac_facets = array(
			'sources'    => self::source_options( $overview['meta_keys'], $rspmeac_sources ),
			'post_types' => self::post_type_options( $overview['post_types'] ),
		);

		$rspmeac_keys = self::apply_advanced_search( $overview['meta_keys'], $overview['post_types'], $rspmeac_args['search'], $rspmeac_sources, $rspmeac_stamp );
		if ( null === $rspmeac_keys ) {
			return new WP_Error(
				'rspmeac_busy',
				__( 'Another search in stored values is running. Try again in a moment.', 'post-meta-eac-rotistudio' ),
				array( 'retry_after' => 5 )
			);
		}
		$rspmeac_keys = self::filter_keys( $rspmeac_keys, $overview['post_types'], $rspmeac_args['filters'], $rspmeac_sources );
		$rspmeac_keys = self::sort_keys( $rspmeac_keys, $overview['post_counts'], $rspmeac_args['orderby'], $rspmeac_args['order'], $overview['sizes'], $rspmeac_sources );

		$rspmeac_per_page = (int) $rspmeac_args['per_page'];
		if ( $rspmeac_per_page < 1 ) {
			$rspmeac_settings = RSPMEAC_Settings::get();
			$rspmeac_per_page = $rspmeac_settings['items_per_page'];
		}
		// Every row of a page costs one sample query.
		$rspmeac_per_page = min( $rspmeac_per_page, RSPMEAC_Settings::MAX_ITEMS_PER_PAGE );

		$rspmeac_total = count( $rspmeac_keys );
		$rspmeac_pages = max( 1, (int) ceil( $rspmeac_total / $rspmeac_per_page ) );

		// Keep the current page in range after a sort or items-per-page change.
		$rspmeac_page = min( max( 1, (int) $rspmeac_args['page'] ), $rspmeac_pages );

		return array(
			'keys'     => array_slice( $rspmeac_keys, ( $rspmeac_page - 1 ) * $rspmeac_per_page, $rspmeac_per_page ),
			'total'    => $rspmeac_total,
			'pages'    => $rspmeac_pages,
			'page'     => $rspmeac_page,
			'per_page' => $rspmeac_per_page,
			'stamp'    => $rspmeac_stamp,
			'facets'   => $rspmeac_facets,
		);
	}
}
