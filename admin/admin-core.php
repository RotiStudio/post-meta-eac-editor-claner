<?php
/**
 * Admin menu registration, asset loading, AJAX handling and page rendering.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maximum nesting depth processed by the serialization-aware replace helper.
 */
define( 'RSPMEAC_MAX_REPLACE_DEPTH', 32 );

/**
 * Maximum nodes visited during one replace walk.
 */
define( 'RSPMEAC_MAX_REPLACE_NODES', 10000 );

/**
 * Maximum bytes processed during one replace walk.
 */
define( 'RSPMEAC_MAX_REPLACE_BYTES', 10485760 );

/**
 * Capability required to use the plugin.
 *
 * The plugin exposes and edits post meta of every post type, which can
 * include private or personal data. On sites with custom roles this may be
 * broader than what 'manage_options' should imply, so the capability can be
 * tightened via the filter.
 *
 * @return string Capability name.
 */
function rspmeac_get_capability() {
	/**
	 * Filters the capability required to view and use the plugin pages.
	 *
	 * @param string $capability Capability name. Default 'manage_post_meta_cleanup'.
	 */
	return apply_filters( 'rspmeac_capability', 'manage_post_meta_cleanup' );
}

/**
 * Normalize a meta key from request input for prepared SQL / meta API use.
 *
 * Preserves the key verbatim (no sanitize_text_field) so DB matches succeed,
 * but rejects invalid UTF-8 and strips null bytes.
 *
 * @param mixed $raw Raw input value.
 * @return string Normalized meta key, or empty string when invalid.
 */
function rspmeac_normalize_meta_key( $raw ) {
	if ( ! is_string( $raw ) ) {
		return '';
	}

	$rspmeac_key = wp_check_invalid_utf8( $raw );
	if ( ! is_string( $rspmeac_key ) ) {
		return '';
	}

	return str_replace( "\0", '', $rspmeac_key );
}

/**
 * Build reverse lookup maps for meta keys based on meta-sources.php.
 *
 * Return value:
 *  - 'exact'  : meta_key => plugin name
 *  - 'prefix' : prefix   => plugin name (sorted from longest to shortest)
 *
 * @return array{exact: array<string,string>, prefix: array<string,string>}
 */
function rspmeac_get_meta_source_map() {
	static $rspmeac_data = null;

	if ( null !== $rspmeac_data ) {
		return $rspmeac_data;
	}

	$rspmeac_sources = include RSPMEAC_PATH . 'admin/meta-sources.php';

	$rspmeac_exact_map  = array();
	$rspmeac_prefix_map = array();

	$rspmeac_exact_sources = isset( $rspmeac_sources['exact'] ) ? $rspmeac_sources['exact'] : $rspmeac_sources;
	foreach ( $rspmeac_exact_sources as $rspmeac_plugin_name => $rspmeac_keys ) {
		foreach ( $rspmeac_keys as $rspmeac_key ) {
			$rspmeac_exact_map[ $rspmeac_key ] = $rspmeac_plugin_name;
		}
	}

	$rspmeac_prefix_sources = isset( $rspmeac_sources['prefix'] ) ? $rspmeac_sources['prefix'] : array();
	foreach ( $rspmeac_prefix_sources as $rspmeac_plugin_name => $rspmeac_prefixes ) {
		foreach ( $rspmeac_prefixes as $rspmeac_prefix ) {
			$rspmeac_prefix_map[ $rspmeac_prefix ] = $rspmeac_plugin_name;
		}
	}

	// Match longest prefix first.
	uksort(
		$rspmeac_prefix_map,
		function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		}
	);

	$rspmeac_data = array(
		'exact'  => $rspmeac_exact_map,
		'prefix' => $rspmeac_prefix_map,
	);

	return $rspmeac_data;
}

/**
 * Find the source plugin for a meta key: first exact match, then prefix-based match.
 *
 * Results are memoized for the current request so each meta key is resolved
 * at most once (sort, filters and row rendering share the same map).
 *
 * @param string $key The meta key to search for.
 * @return string Plugin name, or empty string if unknown.
 */
function rspmeac_get_source_for_key( $key ) {
	static $rspmeac_resolved = array();

	if ( array_key_exists( $key, $rspmeac_resolved ) ) {
		return $rspmeac_resolved[ $key ];
	}

	$rspmeac_map = rspmeac_get_meta_source_map();

	if ( isset( $rspmeac_map['exact'][ $key ] ) ) {
		$rspmeac_resolved[ $key ] = $rspmeac_map['exact'][ $key ];
		return $rspmeac_resolved[ $key ];
	}

	foreach ( $rspmeac_map['prefix'] as $rspmeac_prefix => $rspmeac_plugin_name ) {
		if ( 0 === strpos( $key, $rspmeac_prefix ) ) {
			$rspmeac_resolved[ $key ] = $rspmeac_plugin_name;
			return $rspmeac_resolved[ $key ];
		}
	}

	$rspmeac_resolved[ $key ] = '';
	return '';
}

/**
 * Resolve and cache sources for a list of meta keys in one pass.
 *
 * @param array $meta_keys Meta keys.
 * @return array<string,string> meta_key => plugin name (empty string if unknown).
 */
function rspmeac_resolve_sources_for_keys( $meta_keys ) {
	$rspmeac_sources = array();

	foreach ( $meta_keys as $rspmeac_key ) {
		$rspmeac_sources[ $rspmeac_key ] = rspmeac_get_source_for_key( $rspmeac_key );
	}

	return $rspmeac_sources;
}

/**
 * Read and sanitize the overview table orderby / order query args.
 *
 * Default: meta key ascending (matches the SQL overview ORDER BY).
 *
 * @return array{0: string, 1: string} orderby and order (asc|desc).
 */
function rspmeac_get_table_order() {
	$rspmeac_allowed_orderby = array( 'meta_key', 'source', 'count', 'size' );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only table sort, no state change.
	$rspmeac_orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'meta_key';
	if ( ! in_array( $rspmeac_orderby, $rspmeac_allowed_orderby, true ) ) {
		$rspmeac_orderby = 'meta_key';
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only table sort, no state change.
	$rspmeac_order = isset( $_GET['order'] ) ? strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) : 'asc';
	if ( ! in_array( $rspmeac_order, array( 'asc', 'desc' ), true ) ) {
		$rspmeac_order = 'asc';
	}

	return array( $rspmeac_orderby, $rspmeac_order );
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
function rspmeac_sort_meta_keys( $meta_keys, $post_counts, $orderby, $order, $sizes = array(), $sources = array() ) {
	$rspmeac_keys = array_values( $meta_keys );
	$rspmeac_dir  = ( 'desc' === $order ) ? -1 : 1;

	usort(
		$rspmeac_keys,
		static function ( $rspmeac_a, $rspmeac_b ) use ( $orderby, $rspmeac_dir, $post_counts, $sizes, $sources ) {
			$rspmeac_cmp = 0;

			if ( 'source' === $orderby ) {
				$rspmeac_source_a = array_key_exists( $rspmeac_a, $sources )
					? $sources[ $rspmeac_a ]
					: rspmeac_get_source_for_key( $rspmeac_a );
				$rspmeac_source_b = array_key_exists( $rspmeac_b, $sources )
					? $sources[ $rspmeac_b ]
					: rspmeac_get_source_for_key( $rspmeac_b );
				$rspmeac_cmp      = strcasecmp( $rspmeac_source_a, $rspmeac_source_b );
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
 * Build the URL for a sortable column header click.
 *
 * First click on Count / Size prefers DESC (highest first); Meta Key and Source prefer ASC.
 * Clicking the active column toggles direction. Resets to page 1.
 *
 * @param string $column          Column slug: meta_key, source, count, or size.
 * @param string $current_orderby Active orderby.
 * @param string $current_order   Active order.
 * @return string URL.
 */
function rspmeac_get_sortable_header_url( $column, $current_orderby, $current_order ) {
	$rspmeac_defaults = array(
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sort column slug, not a database query argument.
		'meta_key' => 'asc',
		'source'   => 'asc',
		'count'    => 'desc',
		'size'     => 'desc',
	);

	if ( $column === $current_orderby ) {
		$rspmeac_next_order = ( 'asc' === $current_order ) ? 'desc' : 'asc';
	} else {
		$rspmeac_next_order = isset( $rspmeac_defaults[ $column ] ) ? $rspmeac_defaults[ $column ] : 'asc';
	}

	return remove_query_arg(
		'paged',
		add_query_arg(
			array(
				'orderby' => $column,
				'order'   => $rspmeac_next_order,
			)
		)
	);
}

/**
 * Format a byte size as megabytes for the overview table.
 *
 * The "MB" unit is never translated.
 *
 * @param int $bytes Size in bytes.
 * @return string Size with unit, e.g. "1.25 MB".
 */
function rspmeac_format_size_mb( $bytes ) {
	$rspmeac_bytes = max( 0, (int) $bytes );
	$rspmeac_mb    = $rspmeac_bytes / ( 1024 * 1024 );

	return number_format_i18n( $rspmeac_mb, 2 ) . ' MB';
}

/**
 * Sentinel value for filtering rows with an empty Source / Post Type value.
 *
 * @return string Sentinel slug.
 */
function rspmeac_get_empty_filter_sentinel() {
	return 'rspmeac_empty';
}

/**
 * Read and sanitize overview table filter query args.
 *
 * Text searches require at least 2 characters; shorter values are ignored.
 *
 * @return array{
 *     meta_key_search: string,
 *     post_type_search: string,
 *     source: string,
 *     post_type: string
 * }
 */
function rspmeac_get_table_filters() {
	$rspmeac_filters = array(
		'meta_key_search'  => '',
		'post_type_search' => '',
		'source'           => '',
		'post_type'        => '',
	);

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only GET table filters, no state change.
	if ( isset( $_GET['filter_meta_key'] ) ) {
		$rspmeac_value = sanitize_text_field( wp_unslash( $_GET['filter_meta_key'] ) );
		if ( strlen( $rspmeac_value ) >= 2 ) {
			$rspmeac_filters['meta_key_search'] = $rspmeac_value;
		}
	}

	if ( isset( $_GET['filter_post_type_s'] ) ) {
		$rspmeac_value = sanitize_text_field( wp_unslash( $_GET['filter_post_type_s'] ) );
		if ( strlen( $rspmeac_value ) >= 2 ) {
			$rspmeac_filters['post_type_search'] = $rspmeac_value;
		}
	}

	if ( isset( $_GET['filter_source'] ) ) {
		$rspmeac_value = sanitize_text_field( wp_unslash( $_GET['filter_source'] ) );
		if ( '' !== $rspmeac_value ) {
			$rspmeac_filters['source'] = $rspmeac_value;
		}
	}

	if ( isset( $_GET['filter_post_type'] ) ) {
		$rspmeac_value = sanitize_text_field( wp_unslash( $_GET['filter_post_type'] ) );
		if ( '' !== $rspmeac_value ) {
			$rspmeac_filters['post_type'] = $rspmeac_value;
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	return $rspmeac_filters;
}

/**
 * Case-insensitive substring match helper (mbstring-safe when available).
 *
 * @param string $haystack Haystack.
 * @param string $needle   Needle.
 * @return bool Whether needle is found in haystack.
 */
function rspmeac_stripos_contains( $haystack, $needle ) {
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
 * @param array $filters    Filters from rspmeac_get_table_filters().
 * @param array $sources    Optional meta_key => plugin map.
 * @return array Filtered meta keys.
 */
function rspmeac_filter_meta_keys( $meta_keys, $post_types, $filters, $sources = array() ) {
	$rspmeac_empty = rspmeac_get_empty_filter_sentinel();

	$rspmeac_filtered = array();
	foreach ( $meta_keys as $rspmeac_key ) {
		if ( '' !== $filters['meta_key_search'] && ! rspmeac_stripos_contains( $rspmeac_key, $filters['meta_key_search'] ) ) {
			continue;
		}

		$rspmeac_source = array_key_exists( $rspmeac_key, $sources )
			? $sources[ $rspmeac_key ]
			: rspmeac_get_source_for_key( $rspmeac_key );
		if ( '' !== $filters['source'] ) {
			if ( $rspmeac_empty === $filters['source'] ) {
				if ( '' !== $rspmeac_source ) {
					continue;
				}
			} elseif ( $rspmeac_source !== $filters['source'] ) {
				continue;
			}
		}

		$rspmeac_types = isset( $post_types[ $rspmeac_key ] ) ? $post_types[ $rspmeac_key ] : array();
		if ( '' !== $filters['post_type'] ) {
			if ( $rspmeac_empty === $filters['post_type'] ) {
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
				if ( rspmeac_stripos_contains( $rspmeac_type, $filters['post_type_search'] ) ) {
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
function rspmeac_sort_select_options( $values ) {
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
function rspmeac_get_filter_source_options( $meta_keys, $sources = array() ) {
	$rspmeac_values    = array();
	$rspmeac_has_empty = false;

	foreach ( $meta_keys as $rspmeac_key ) {
		$rspmeac_source = array_key_exists( $rspmeac_key, $sources )
			? $sources[ $rspmeac_key ]
			: rspmeac_get_source_for_key( $rspmeac_key );
		if ( '' === $rspmeac_source ) {
			$rspmeac_has_empty = true;
			continue;
		}
		$rspmeac_values[ $rspmeac_source ] = $rspmeac_source;
	}

	return array(
		'values'    => rspmeac_sort_select_options( $rspmeac_values ),
		'has_empty' => $rspmeac_has_empty,
	);
}

/**
 * Collect unique Post Type values for the filter select (ASC).
 *
 * @param array $post_types Post types keyed by meta key => list of types.
 * @return array{values: string[], has_empty: bool}
 */
function rspmeac_get_filter_post_type_options( $post_types ) {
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
		'values'    => rspmeac_sort_select_options( $rspmeac_values ),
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
function rspmeac_clean_search_input( $raw ) {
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
function rspmeac_sanitize_search_query( $raw ) {
	$rspmeac_value = rspmeac_clean_search_input( $raw );

	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $rspmeac_value, 0, 99 );
	}

	return substr( $rspmeac_value, 0, 99 );
}

/**
 * Meta key suggestions for the advanced search field (ASC).
 *
 * @param array $meta_keys Overview meta keys.
 * @return string[]
 */
function rspmeac_get_search_meta_key_options( $meta_keys ) {
	return rspmeac_sort_select_options( $meta_keys );
}

/**
 * Read advanced search query args from the request.
 *
 * @return array{
 *     active: bool,
 *     query: string,
 *     in: string,
 *     meta_key: string,
 *     source: string
 * }
 */
function rspmeac_get_advanced_search() {
	$rspmeac_allowed_in = array( 'all', 'meta_key', 'post_type', 'field_content' );
	$rspmeac_search     = array(
		'active'   => false,
		'query'    => '',
		'in'       => 'all',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Search form field name, not a database query argument.
		'meta_key' => '',
		'source'   => '',
	);

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only advanced search GET args, no state change.
	if ( isset( $_GET['rspmeac_s'] ) ) {
		// Custom sanitize allows serialized fragments; unslash happens inside the helper.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via rspmeac_sanitize_search_query().
		$rspmeac_search['query'] = rspmeac_sanitize_search_query( $_GET['rspmeac_s'] );
	}

	if ( isset( $_GET['rspmeac_s_in'] ) ) {
		$rspmeac_in = sanitize_key( wp_unslash( $_GET['rspmeac_s_in'] ) );
		if ( in_array( $rspmeac_in, $rspmeac_allowed_in, true ) ) {
			$rspmeac_search['in'] = $rspmeac_in;
		}
	}

	if ( isset( $_GET['rspmeac_s_key'] ) ) {
		// Meta key kept verbatim after UTF-8 / tag strip for exact matching; unslash happens inside the helper.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via rspmeac_clean_search_input().
		$rspmeac_key = rspmeac_clean_search_input( $_GET['rspmeac_s_key'] );
		if ( '' !== $rspmeac_key && 'all' !== strtolower( $rspmeac_key ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Assigning search filter value, not a database query argument.
			$rspmeac_search['meta_key'] = $rspmeac_key;
		}
	}

	if ( isset( $_GET['rspmeac_s_source'] ) ) {
		$rspmeac_source = sanitize_text_field( wp_unslash( $_GET['rspmeac_s_source'] ) );
		if ( '' !== $rspmeac_source && 'all' !== strtolower( $rspmeac_source ) ) {
			$rspmeac_search['source'] = $rspmeac_source;
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$rspmeac_search['active'] = (
		'' !== $rspmeac_search['query']
		|| '' !== $rspmeac_search['meta_key']
		|| '' !== $rspmeac_search['source']
	);

	return $rspmeac_search;
}

/**
 * Find meta keys whose stored values contain the search needle.
 *
 * Uses a prepared LIKE query; the needle is never executed as code.
 *
 * The query scans every meta value, so the result is cached for 10 minutes
 * per search. The cache key contains the overview change stamp: every plugin
 * operation and every rebuild changes it, so paging, sorting and filtering
 * reuse the result, but data changed by the plugin is never served stale.
 *
 * @param string $search        Search needle.
 * @param string $meta_key_only Optional exact meta key restriction.
 * @param string $cache_stamp   Overview change stamp ('' disables the cache).
 * @return string[] Matching meta keys.
 */
function rspmeac_search_meta_keys_by_field_content( $search, $meta_key_only = '', $cache_stamp = '' ) {
	global $wpdb;

	if ( '' === $search ) {
		return array();
	}

	$rspmeac_cache_name = '';
	if ( '' !== $cache_stamp ) {
		$rspmeac_cache_name = 'rspmeac_fcs_' . md5( wp_json_encode( array( $search, $meta_key_only, $cache_stamp ) ) );
		$rspmeac_cached     = get_transient( $rspmeac_cache_name );

		if ( is_array( $rspmeac_cached ) ) {
			return $rspmeac_cached;
		}
	}

	$rspmeac_like = '%' . $wpdb->esc_like( $search ) . '%';

	if ( '' !== $meta_key_only ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin search; overview already cached separately.
		$rspmeac_keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT pm.meta_key
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_value LIKE %s
				AND pm.meta_key = %s
				AND p.post_status NOT IN ('trash', 'auto-draft')",
				$rspmeac_like,
				$meta_key_only
			)
		);
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin search across meta values; scoped to non-trash posts.
		$rspmeac_keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT pm.meta_key
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_value LIKE %s
				AND p.post_status NOT IN ('trash', 'auto-draft')",
				$rspmeac_like
			)
		);
	}

	$rspmeac_keys = is_array( $rspmeac_keys ) ? $rspmeac_keys : array();

	if ( '' !== $rspmeac_cache_name ) {
		set_transient( $rspmeac_cache_name, $rspmeac_keys, 10 * MINUTE_IN_SECONDS );
	}

	return $rspmeac_keys;
}

/**
 * Apply the advanced search form criteria to the meta key list.
 *
 * @param array  $meta_keys   Meta keys.
 * @param array  $post_types  Post types keyed by meta key.
 * @param array  $search      From rspmeac_get_advanced_search().
 * @param array  $sources     Optional meta_key => plugin map.
 * @param string $cache_stamp Overview change stamp for the field content search cache.
 * @return array Filtered meta keys.
 */
function rspmeac_apply_advanced_search( $meta_keys, $post_types, $search, $sources = array(), $cache_stamp = '' ) {
	if ( empty( $search['active'] ) ) {
		return $meta_keys;
	}

	$rspmeac_empty = rspmeac_get_empty_filter_sentinel();
	$rspmeac_keys  = array_values( $meta_keys );

	if ( '' !== $search['meta_key'] ) {
		$rspmeac_keys = in_array( $search['meta_key'], $rspmeac_keys, true )
			? array( $search['meta_key'] )
			: array();
	}

	if ( '' !== $search['source'] ) {
		$rspmeac_source_filtered = array();
		foreach ( $rspmeac_keys as $rspmeac_key ) {
			$rspmeac_source = array_key_exists( $rspmeac_key, $sources )
				? $sources[ $rspmeac_key ]
				: rspmeac_get_source_for_key( $rspmeac_key );
			if ( $rspmeac_empty === $search['source'] ) {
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
		$rspmeac_value_keys = array_fill_keys(
			rspmeac_search_meta_keys_by_field_content( $search['query'], $search['meta_key'], $cache_stamp ),
			true
		);
	}

	$rspmeac_matched = array();
	foreach ( $rspmeac_keys as $rspmeac_key ) {
		$rspmeac_hit = false;

		if ( 'meta_key' === $rspmeac_in || 'all' === $rspmeac_in ) {
			if ( rspmeac_stripos_contains( $rspmeac_key, $search['query'] ) ) {
				$rspmeac_hit = true;
			}
		}

		if ( ! $rspmeac_hit && ( 'post_type' === $rspmeac_in || 'all' === $rspmeac_in ) ) {
			$rspmeac_types = isset( $post_types[ $rspmeac_key ] ) ? $post_types[ $rspmeac_key ] : array();
			foreach ( $rspmeac_types as $rspmeac_type ) {
				if ( rspmeac_stripos_contains( $rspmeac_type, $search['query'] ) ) {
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
 * Render the advanced search form markup (used inside the shared modal).
 *
 * @param array $search            Current search state.
 * @param array $meta_key_options  Meta key suggestions for the searchable field.
 * @param array $source_options    Source select options from rspmeac_get_filter_source_options().
 * @return void
 */
function rspmeac_render_advanced_search_form( $search, $meta_key_options, $source_options ) {
	$rspmeac_empty       = rspmeac_get_empty_filter_sentinel();
	$rspmeac_empty_label = __( 'No value', 'post-meta-eac-rotistudio' );
	$rspmeac_action      = admin_url( 'tools.php' );
	?>
	<form method="get" action="<?php echo esc_url( $rspmeac_action ); ?>" class="rspmeac-advanced-search-form" id="rspmeac-advanced-search-form">
		<input type="hidden" name="page" value="rspmeac-main" />
		<?php
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Preserve read-only sort / filter state in GET form.
		if ( ! empty( $_GET['orderby'] ) ) :
			?>
			<input type="hidden" name="orderby" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['orderby'] ) ) ); ?>" />
		<?php endif; ?>
		<?php if ( ! empty( $_GET['order'] ) ) : ?>
			<input type="hidden" name="order" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['order'] ) ) ); ?>" />
		<?php endif; ?>
		<?php
		$rspmeac_preserve_filters = array( 'filter_meta_key', 'filter_source', 'filter_post_type', 'filter_post_type_s' );
		foreach ( $rspmeac_preserve_filters as $rspmeac_preserve_key ) {
			if ( empty( $_GET[ $rspmeac_preserve_key ] ) ) {
				continue;
			}
			$rspmeac_preserve_value = sanitize_text_field( wp_unslash( $_GET[ $rspmeac_preserve_key ] ) );
			if ( '' === $rspmeac_preserve_value ) {
				continue;
			}
			printf(
				'<input type="hidden" name="%1$s" value="%2$s" />' . "\n",
				esc_attr( $rspmeac_preserve_key ),
				esc_attr( $rspmeac_preserve_value )
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		?>

		<div class="rspmeac-advanced-search-form__row">
			<p class="rspmeac-advanced-search-form__field">
				<label for="rspmeac_s_in"><?php esc_html_e( 'What do you want to search in?', 'post-meta-eac-rotistudio' ); ?></label>
				<select name="rspmeac_s_in" id="rspmeac_s_in">
					<option value="all" <?php selected( $search['in'], 'all' ); ?>><?php esc_html_e( 'All', 'post-meta-eac-rotistudio' ); ?></option>
					<option value="meta_key" <?php selected( $search['in'], 'meta_key' ); ?>><?php esc_html_e( 'Meta Key', 'post-meta-eac-rotistudio' ); ?></option>
					<option value="post_type" <?php selected( $search['in'], 'post_type' ); ?>><?php esc_html_e( 'Post Type', 'post-meta-eac-rotistudio' ); ?></option>
					<option value="field_content" <?php selected( $search['in'], 'field_content' ); ?>><?php esc_html_e( 'Field content', 'post-meta-eac-rotistudio' ); ?></option>
				</select>
			</p>

			<p class="rspmeac-advanced-search-form__field">
				<label for="rspmeac_s_key"><?php esc_html_e( 'Meta Key', 'post-meta-eac-rotistudio' ); ?></label>
				<?php
				// A searchable field instead of a select: sites can have thousands of
				// meta keys, and every one of them must stay selectable. Empty = all keys.
				?>
				<input
					type="search"
					name="rspmeac_s_key"
					id="rspmeac_s_key"
					list="rspmeac_s_key_list"
					aria-describedby="rspmeac_s_key_help"
					value="<?php echo esc_attr( $search['meta_key'] ); ?>"
					placeholder="<?php esc_attr_e( 'All', 'post-meta-eac-rotistudio' ); ?>"
					autocomplete="off"
				/>
				<datalist id="rspmeac_s_key_list">
					<?php foreach ( $meta_key_options as $rspmeac_key_option ) : ?>
						<option value="<?php echo esc_attr( $rspmeac_key_option ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
				<span class="description" id="rspmeac_s_key_help"><?php esc_html_e( 'Start typing and pick a key from the list; leave empty to search all keys.', 'post-meta-eac-rotistudio' ); ?></span>
			</p>

			<p class="rspmeac-advanced-search-form__field">
				<label for="rspmeac_s_source"><?php esc_html_e( 'Source', 'post-meta-eac-rotistudio' ); ?></label>
				<select name="rspmeac_s_source" id="rspmeac_s_source">
					<option value=""><?php esc_html_e( 'All', 'post-meta-eac-rotistudio' ); ?></option>
					<?php if ( ! empty( $source_options['has_empty'] ) ) : ?>
						<option value="<?php echo esc_attr( $rspmeac_empty ); ?>" <?php selected( $search['source'], $rspmeac_empty ); ?>>
							<?php echo esc_html( $rspmeac_empty_label ); ?>
						</option>
					<?php endif; ?>
					<?php foreach ( $source_options['values'] as $rspmeac_source_option ) : ?>
						<option value="<?php echo esc_attr( $rspmeac_source_option ); ?>" <?php selected( $search['source'], $rspmeac_source_option ); ?>>
							<?php echo esc_html( $rspmeac_source_option ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</p>

			<p class="rspmeac-advanced-search-form__field rspmeac-advanced-search-form__field--query">
				<label for="rspmeac_s"><?php esc_html_e( 'Search term', 'post-meta-eac-rotistudio' ); ?></label>
				<input
					type="search"
					name="rspmeac_s"
					id="rspmeac_s"
					value="<?php echo esc_attr( $search['query'] ); ?>"
					maxlength="99"
					autocomplete="off"
				/>
			</p>

			<p class="rspmeac-advanced-search-form__field rspmeac-advanced-search-form__field--submit">
				<label class="screen-reader-text" for="rspmeac_s_submit"><?php esc_html_e( 'Search', 'post-meta-eac-rotistudio' ); ?></label>
				<button type="submit" class="button button-primary" id="rspmeac_s_submit">
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
					<?php esc_html_e( 'Search', 'post-meta-eac-rotistudio' ); ?>
				</button>
			</p>
		</div>
	</form>
	<?php
}

/**
 * Render an overview table column header with optional sort and filters.
 *
 * @param array $args {
 *     Header arguments.
 *
 *     @type string $column           Column slug.
 *     @type string $label            Translated label.
 *     @type string $current_orderby  Active orderby.
 *     @type string $current_order    Active order.
 *     @type bool   $sortable         Whether sort icon is shown.
 *     @type bool   $filter_search    Whether a text search filter is shown.
 *     @type string $filter_search_name GET param name for text search.
 *     @type string $filter_search_value Current text search value.
 *     @type bool   $filter_select    Whether a select filter is shown.
 *     @type string $filter_select_name GET param name for select filter.
 *     @type string $filter_select_value Current select value.
 *     @type array  $filter_select_options From rspmeac_get_filter_*_options().
 * }
 * @return void
 */
function rspmeac_render_table_column_header( $args ) {
	$rspmeac_defaults = array(
		'column'                => '',
		'label'                 => '',
		'current_orderby'       => 'meta_key',
		'current_order'         => 'asc',
		'sortable'              => false,
		'filter_search'         => false,
		'filter_search_name'    => '',
		'filter_search_value'   => '',
		'filter_select'         => false,
		'filter_select_name'    => '',
		'filter_select_value'   => '',
		'filter_select_options' => array(
			'values'    => array(),
			'has_empty' => false,
		),
	);
	$args             = wp_parse_args( $args, $rspmeac_defaults );

	$rspmeac_classes = array( 'manage-column', 'rspmeac-table-column' );
	if ( $args['sortable'] ) {
		$rspmeac_classes[] = 'rspmeac-sortable-column';
	}
	if ( $args['filter_search'] || $args['filter_select'] ) {
		$rspmeac_classes[] = 'rspmeac-filterable-column';
	}

	$rspmeac_aria_sort = 'none';
	if ( $args['sortable'] && $args['column'] === $args['current_orderby'] ) {
		$rspmeac_classes[] = 'is-sorted';
		$rspmeac_classes[] = 'is-sorted-' . $args['current_order'];
		$rspmeac_aria_sort = ( 'asc' === $args['current_order'] ) ? 'ascending' : 'descending';
	}

	$rspmeac_empty_label = __( 'No value', 'post-meta-eac-rotistudio' );
	$rspmeac_empty       = rspmeac_get_empty_filter_sentinel();
	$rspmeac_search_open = ( $args['filter_search'] && '' !== $args['filter_search_value'] );
	$rspmeac_select_open = ( $args['filter_select'] && '' !== $args['filter_select_value'] );
	?>
	<th
		scope="col"
		class="<?php echo esc_attr( implode( ' ', $rspmeac_classes ) ); ?>"
		<?php echo $args['sortable'] ? 'aria-sort="' . esc_attr( $rspmeac_aria_sort ) . '"' : ''; ?>
	>
		<div class="rspmeac-table-column__top">
			<span class="rspmeac-sortable-column__label"><?php echo esc_html( $args['label'] ); ?></span>
			<?php if ( $args['filter_search'] ) : ?>
				<button
					type="button"
					class="rspmeac-column-filter-toggle<?php echo $rspmeac_search_open ? ' is-active' : ''; ?>"
					data-rspmeac-filter-panel="search"
					aria-expanded="<?php echo $rspmeac_search_open ? 'true' : 'false'; ?>"
				>
					<span class="screen-reader-text">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: column name */
								__( 'Search %s', 'post-meta-eac-rotistudio' ),
								$args['label']
							)
						);
						?>
					</span>
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
				</button>
			<?php endif; ?>
			<?php if ( $args['filter_select'] ) : ?>
				<button
					type="button"
					class="rspmeac-column-filter-toggle<?php echo $rspmeac_select_open ? ' is-active' : ''; ?>"
					data-rspmeac-filter-panel="select"
					aria-expanded="<?php echo $rspmeac_select_open ? 'true' : 'false'; ?>"
				>
					<span class="screen-reader-text">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: column name */
								__( 'Filter %s', 'post-meta-eac-rotistudio' ),
								$args['label']
							)
						);
						?>
					</span>
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
				</button>
			<?php endif; ?>
			<?php if ( $args['sortable'] ) : ?>
				<?php
				$rspmeac_sort_label = sprintf(
					/* translators: %s: column name */
					__( 'Sort by %s', 'post-meta-eac-rotistudio' ),
					$args['label']
				);
				?>
				<a
					class="rspmeac-sortable-column__link"
					href="<?php echo esc_url( rspmeac_get_sortable_header_url( $args['column'], $args['current_orderby'], $args['current_order'] ) ); ?>"
				>
					<span class="screen-reader-text"><?php echo esc_html( $rspmeac_sort_label ); ?></span>
					<span class="dashicons dashicons-sort" aria-hidden="true"></span>
				</a>
			<?php endif; ?>
		</div>

		<?php if ( $args['filter_search'] ) : ?>
			<div
				class="rspmeac-column-filter rspmeac-column-filter--search"
				data-rspmeac-filter-panel="search"
				<?php echo $rspmeac_search_open ? '' : 'hidden'; ?>
			>
				<label class="screen-reader-text" for="rspmeac-filter-<?php echo esc_attr( $args['filter_search_name'] ); ?>">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: column name */
							__( 'Search %s', 'post-meta-eac-rotistudio' ),
							$args['label']
						)
					);
					?>
				</label>
				<div class="rspmeac-column-filter__search-wrap">
					<input
						type="search"
						id="rspmeac-filter-<?php echo esc_attr( $args['filter_search_name'] ); ?>"
						class="rspmeac-column-filter-input"
						name="<?php echo esc_attr( $args['filter_search_name'] ); ?>"
						value="<?php echo esc_attr( $args['filter_search_value'] ); ?>"
						minlength="2"
						autocomplete="off"
					/>
					<button type="button" class="rspmeac-column-filter-search-submit" aria-label="<?php esc_attr_e( 'Search', 'post-meta-eac-rotistudio' ); ?>">
						<span class="dashicons dashicons-search" aria-hidden="true"></span>
					</button>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $args['filter_select'] ) : ?>
			<div
				class="rspmeac-column-filter rspmeac-column-filter--select"
				data-rspmeac-filter-panel="select"
				<?php echo $rspmeac_select_open ? '' : 'hidden'; ?>
			>
				<label class="screen-reader-text" for="rspmeac-filter-<?php echo esc_attr( $args['filter_select_name'] ); ?>">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: column name */
							__( 'Filter %s', 'post-meta-eac-rotistudio' ),
							$args['label']
						)
					);
					?>
				</label>
				<select
					id="rspmeac-filter-<?php echo esc_attr( $args['filter_select_name'] ); ?>"
					class="rspmeac-column-filter-select"
					name="<?php echo esc_attr( $args['filter_select_name'] ); ?>"
				>
					<option value=""><?php esc_html_e( 'All', 'post-meta-eac-rotistudio' ); ?></option>
					<?php if ( ! empty( $args['filter_select_options']['has_empty'] ) ) : ?>
						<option value="<?php echo esc_attr( $rspmeac_empty ); ?>" <?php selected( $args['filter_select_value'], $rspmeac_empty ); ?>>
							<?php echo esc_html( $rspmeac_empty_label ); ?>
						</option>
					<?php endif; ?>
					<?php foreach ( $args['filter_select_options']['values'] as $rspmeac_option ) : ?>
						<option value="<?php echo esc_attr( $rspmeac_option ); ?>" <?php selected( $args['filter_select_value'], $rspmeac_option ); ?>>
							<?php echo esc_html( $rspmeac_option ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>
	</th>
	<?php
}

/**
 * Register admin menu item under Tools menu, and hidden Help and Settings pages.
 *
 * @return void
 */
function rspmeac_register_admin_menu() {
	add_management_page(
		__( 'Post Meta EAC', 'post-meta-eac-rotistudio' ),
		__( 'Post Meta EAC', 'post-meta-eac-rotistudio' ),
		rspmeac_get_capability(),
		'rspmeac-main',
		'rspmeac_render_dashboard_page'
	);

	add_submenu_page(
		'',
		__( 'Settings', 'post-meta-eac-rotistudio' ),
		__( 'Settings', 'post-meta-eac-rotistudio' ),
		rspmeac_get_capability(),
		'rspmeac-settings',
		'rspmeac_render_settings_page'
	);

	add_submenu_page(
		'',
		__( 'Help', 'post-meta-eac-rotistudio' ),
		__( 'Help', 'post-meta-eac-rotistudio' ),
		rspmeac_get_capability(),
		'rspmeac-help',
		'rspmeac_render_help_page'
	);
}
add_action( 'admin_menu', 'rspmeac_register_admin_menu', 10 );

/**
 * Sanitize the process speed option.
 *
 * @param mixed $value Submitted value.
 * @return int
 */
function rspmeac_sanitize_process_speed( $value ) {
	$rspmeac_value   = absint( $value );
	$rspmeac_allowed = array( 1, 5, 10, 20, 50, 100, 500 );

	if ( ! in_array( $rspmeac_value, $rspmeac_allowed, true ) ) {
		return 50;
	}

	return $rspmeac_value;
}

/**
 * Sanitize the items-per-page option.
 *
 * @param mixed $value Submitted value.
 * @return int
 */
function rspmeac_sanitize_items_per_page( $value ) {
	$rspmeac_value = absint( $value );

	if ( $rspmeac_value < 10 || $rspmeac_value > 500 ) {
		return 40;
	}

	return $rspmeac_value;
}

/**
 * Sanitize the uninstall checkbox option.
 *
 * @param mixed $value Submitted value.
 * @return int 1 or 0.
 */
function rspmeac_sanitize_delete_on_uninstall( $value ) {
	return ! empty( $value ) ? 1 : 0;
}

/**
 * Register plugin settings via the WordPress Settings API.
 *
 * The options are created without autoload by rspmeac_add_default_options(),
 * so options.php only updates existing rows and keeps that flag.
 *
 * @return void
 */
function rspmeac_register_settings() {
	register_setting(
		'rspmeac_settings_group',
		'rspmeac_process_speed',
		array(
			'type'              => 'integer',
			'sanitize_callback' => 'rspmeac_sanitize_process_speed',
			'default'           => 50,
			'show_in_rest'      => false,
		)
	);

	register_setting(
		'rspmeac_settings_group',
		'rspmeac_items_per_page',
		array(
			'type'              => 'integer',
			'sanitize_callback' => 'rspmeac_sanitize_items_per_page',
			'default'           => 40,
			'show_in_rest'      => false,
		)
	);

	register_setting(
		'rspmeac_settings_group',
		'rspmeac_delete_data_on_uninstall',
		array(
			'type'              => 'integer',
			'sanitize_callback' => 'rspmeac_sanitize_delete_on_uninstall',
			'default'           => 0,
			'show_in_rest'      => false,
		)
	);
}
add_action( 'admin_init', 'rspmeac_register_settings', 10 );

// Saving the settings group through options.php requires the plugin
// capability instead of the core default 'manage_options'.
add_filter( 'option_page_capability_rspmeac_settings_group', 'rspmeac_get_capability', 10 );

// Make sure the option rows exist (without autoload) before the settings
// form can be saved, also on sites where the plugin was never activated
// directly (for example network activation).
add_action( 'load-admin_page_rspmeac-settings', 'rspmeac_add_default_options', 10 );

/**
 * Set admin page title for hidden submenu pages (parent '') so core admin-header does not pass null to strip_tags().
 *
 * @return void
 */
function rspmeac_set_hidden_admin_page_title() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Title only, page context.
	$rspmeac_page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	$rspmeac_titles = array(
		'rspmeac-settings' => __( 'Settings', 'post-meta-eac-rotistudio' ),
		'rspmeac-help'     => __( 'Help', 'post-meta-eac-rotistudio' ),
	);
	if ( isset( $rspmeac_titles[ $rspmeac_page ] ) ) {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core reads $title in admin-header.php; hidden pages (parent '') never set it.
		$GLOBALS['title'] = $rspmeac_titles[ $rspmeac_page ];
	}
}
add_action( 'load-admin_page_rspmeac-settings', 'rspmeac_set_hidden_admin_page_title', 10 );
add_action( 'load-admin_page_rspmeac-help', 'rspmeac_set_hidden_admin_page_title', 10 );

/**
 * Load admin CSS and JS only on plugin pages.
 *
 * Translated strings, nonces and settings are handed to the script as an
 * inline object printed right before it, so the script loads in the header.
 *
 * @param string $hook_suffix The current admin page hook suffix.
 * @return void
 */
function rspmeac_enqueue_admin_assets( $hook_suffix ) {
	$rspmeac_plugin_pages = array(
		'tools_page_rspmeac-main',
		'admin_page_rspmeac-settings',
		'admin_page_rspmeac-help',
	);

	if ( ! in_array( $hook_suffix, $rspmeac_plugin_pages, true ) ) {
		return;
	}

	wp_enqueue_style(
		'rspmeac-admin-style',
		RSPMEAC_URL . 'admin/css/admin-style.css',
		array(),
		filemtime( RSPMEAC_PATH . 'admin/css/admin-style.css' )
	);

	wp_enqueue_script(
		'rspmeac-admin-script',
		RSPMEAC_URL . 'admin/js/admin-script.js',
		array( 'jquery' ),
		filemtime( RSPMEAC_PATH . 'admin/js/admin-script.js' ),
		false
	);

	$rspmeac_script_data = array(
		'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
		'nonces'          => array(
			'process' => wp_create_nonce( 'rspmeac_process_meta' ),
			'refresh' => wp_create_nonce( 'rspmeac_refresh_meta_overview' ),
			'count'   => wp_create_nonce( 'rspmeac_count_meta_operations' ),
		),
		'i18n'            => array(
			/* translators: 1: percentage, 2: completed items, 3: total items. */
			'processingProgress'              => __( 'Processing: %1$d%% (%2$s / %3$s)', 'post-meta-eac-rotistudio' ),
			'done'                            => __( 'Done!', 'post-meta-eac-rotistudio' ),
			/* translators: %d: number of skipped rows. */
			'doneSkipped'                     => __( 'Done! Skipped rows: %d (objects, unreadable serialized data and key conflicts are left untouched).', 'post-meta-eac-rotistudio' ),
			'error'                           => __( 'An error occurred.', 'post-meta-eac-rotistudio' ),
			'retrying'                        => __( 'Connection problem, retrying…', 'post-meta-eac-rotistudio' ),
			'busyGiveUp'                      => __( 'Another batch is still running on this meta key. Please wait a few minutes, refresh the page and try again.', 'post-meta-eac-rotistudio' ),
			'confirmDelete'                   => __( 'Are you sure you want to delete this meta key and all its values for all posts? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
			'confirmDeleteValue'              => __( 'Are you sure you want to clear the values of this meta key for all posts? The key itself will remain. Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
			/* translators: %d: number of selected items. */
			'confirmBulk'                     => __( 'Are you sure you want to perform this action on %d selected items?', 'post-meta-eac-rotistudio' ),
			'selectAction'                    => __( 'Please select an action.', 'post-meta-eac-rotistudio' ),
			'confirmOverwrite'                => __( 'Are you sure you want to overwrite and replace the full post meta field content? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
			'confirmSearchReplaceValue'       => __( 'Are you sure you want to perform search & replace on all values (values only) for this meta key? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
			'confirmSearchReplaceValueAndKey' => __( 'Are you sure you want to perform search & replace on all values and keys (name and value) for this meta key? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
			'confirmResetOverview'            => __( 'Clear the cached post meta index and return to the Read data screen?', 'post-meta-eac-rotistudio' ),
			'readingData'                     => __( 'Reading data… Please wait, this may take several minutes on large sites.', 'post-meta-eac-rotistudio' ),
		),
		'filterMinLength' => 2,
	);

	wp_add_inline_script(
		'rspmeac-admin-script',
		'var rspmeacData = ' . wp_json_encode( $rspmeac_script_data ) . ';',
		'before'
	);
}
add_action( 'admin_enqueue_scripts', 'rspmeac_enqueue_admin_assets', 10 );

/**
 * Define admin header navigation links.
 *
 * @return array Slug => label pairs.
 */
function rspmeac_get_admin_nav_links() {
	return array(
		'rspmeac-main'     => __( 'Post Meta table', 'post-meta-eac-rotistudio' ),
		'rspmeac-settings' => __( 'Settings', 'post-meta-eac-rotistudio' ),
		'rspmeac-help'     => __( 'Help', 'post-meta-eac-rotistudio' ),
	);
}

/**
 * Build the canonical admin URL for a plugin page.
 *
 * The main page is registered under Tools, so its canonical URL uses
 * tools.php (this also keeps the Tools menu highlighted). The hidden
 * Settings and Help pages are only reachable via admin.php.
 *
 * @param string $slug Page slug.
 * @return string Admin URL for the page.
 */
function rspmeac_get_admin_page_url( $slug ) {
	$parent = ( 'rspmeac-main' === $slug ) ? 'tools.php' : 'admin.php';

	return admin_url( $parent . '?page=' . $slug );
}

/**
 * Determine the current admin page slug.
 *
 * @return string The current page slug.
 */
function rspmeac_get_current_page_slug() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Page identification, no state change.
	return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
}

/**
 * Render admin page wrapper with unified header.
 *
 * @param string $page_file The page file name to load (e.g. 'page-dashboard.php').
 * @return void
 */
function rspmeac_render_admin_wrapper( $page_file ) {
	$rspmeac_nav_links          = rspmeac_get_admin_nav_links();
	$rspmeac_current_slug       = rspmeac_get_current_page_slug();
	$rspmeac_admin_screen_title = get_admin_page_title();
	?>
	<h1 class="rspmeac-screen-title"><?php esc_html_e( 'Post Meta EAC', 'post-meta-eac-rotistudio' ); ?></h1>
	<div class="wrap rspmeac-admin-wrap">
		<h2 class="rspmeac-hidden-title"><?php echo esc_html( is_string( $rspmeac_admin_screen_title ) ? $rspmeac_admin_screen_title : '' ); ?></h2>

		<div class="rspmeac-admin-header">
			<h1 class="rspmeac-admin-title"><?php esc_html_e( 'Post Meta Editor and Cleaner by RotiStudio', 'post-meta-eac-rotistudio' ); ?></h1>

			<nav class="rspmeac-admin-nav">
				<?php
				foreach ( $rspmeac_nav_links as $rspmeac_slug => $rspmeac_label ) {
					$rspmeac_url          = rspmeac_get_admin_page_url( $rspmeac_slug );
					$rspmeac_active_class = ( $rspmeac_current_slug === $rspmeac_slug ) ? ' rspmeac-admin-nav-active' : '';

					printf(
						'<a href="%s" class="rspmeac-admin-nav-link%s">%s</a>',
						esc_url( $rspmeac_url ),
						esc_attr( $rspmeac_active_class ),
						esc_html( $rspmeac_label )
					);
				}
				?>
			</nav>
		</div>

		<div class="rspmeac-admin-content">
			<?php
			require RSPMEAC_PATH . 'admin/' . $page_file;
			?>
		</div>

		<div class="rspmeac-admin-footer">
			<?php
			printf(
				'%s - %s - by RotiStudio.com - <a href="%s" target="_blank" rel="noopener">%s</a>',
				esc_html__( 'Post Meta Editor and Cleaner by RotiStudio', 'post-meta-eac-rotistudio' ),
				esc_html( RSPMEAC_VERSION ),
				esc_url( RSPMEAC_PLUGIN_URI ),
				esc_html( RSPMEAC_PLUGIN_URI )
			);
			?>
		</div>
	</div>
	<?php
}

/**
 * Render the pagination controls of the overview table.
 *
 * Shared by the top and bottom table navigation, so the markup exists only
 * once. Only the top instance renders the 'table-paging' id to avoid
 * duplicated ids in the document.
 *
 * @param int    $current_page Current page number.
 * @param int    $total_pages  Total number of pages.
 * @param int    $total_items  Total number of meta keys.
 * @param string $which        Position: 'top' or 'bottom'.
 * @return void
 */
function rspmeac_render_pagination( $current_page, $total_pages, $total_items, $which ) {
	if ( $total_pages <= 1 ) {
		return;
	}
	?>
	<div class="tablenav-pages">
		<span class="displaying-num">
			<?php
			printf(
				/* translators: %s: number of items */
				esc_html( _n( '%s item', '%s items', $total_items, 'post-meta-eac-rotistudio' ) ),
				'<span class="total-items">' . esc_html( number_format_i18n( $total_items ) ) . '</span>'
			);
			?>
		</span>
		<span class="pagination-links">
			<?php
			// First/Previous.
			if ( $current_page > 1 ) {
				printf(
					'<a class="first-page button" href="%s"><span class="screen-reader-text">%s</span><span aria-hidden="true">%s</span></a>',
					esc_url( add_query_arg( 'paged', 1 ) ),
					esc_html__( 'First page', 'post-meta-eac-rotistudio' ),
					'«'
				);
				printf(
					'<a class="prev-page button" href="%s"><span class="screen-reader-text">%s</span><span aria-hidden="true">%s</span></a>',
					esc_url( add_query_arg( 'paged', max( 1, $current_page - 1 ) ) ),
					esc_html__( 'Previous page', 'post-meta-eac-rotistudio' ),
					'‹'
				);
			} else {
				echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">«</span>';
				echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">‹</span>';
			}

			// Current page info.
			echo '<span class="screen-reader-text">' . esc_html__( 'Current Page', 'post-meta-eac-rotistudio' ) . '</span>';
			printf(
				'<span %s class="paging-input">',
				( 'top' === $which ) ? 'id="table-paging"' : ''
			);
			$rspmeac_paging_text = sprintf(
				/* translators: 1: current page number, 2: total pages. */
				__( '%1$s of %2$s', 'post-meta-eac-rotistudio' ),
				number_format_i18n( $current_page ),
				number_format_i18n( $total_pages )
			);
			echo '<span class="tablenav-paging-text">' . esc_html( $rspmeac_paging_text ) . '</span>';
			echo '</span>';

			// Next/Last.
			if ( $current_page < $total_pages ) {
				printf(
					'<a class="next-page button" href="%s"><span class="screen-reader-text">%s</span><span aria-hidden="true">%s</span></a>',
					esc_url( add_query_arg( 'paged', min( $total_pages, $current_page + 1 ) ) ),
					esc_html__( 'Next page', 'post-meta-eac-rotistudio' ),
					'›'
				);
				printf(
					'<a class="last-page button" href="%s"><span class="screen-reader-text">%s</span><span aria-hidden="true">%s</span></a>',
					esc_url( add_query_arg( 'paged', $total_pages ) ),
					esc_html__( 'Last page', 'post-meta-eac-rotistudio' ),
					'»'
				);
			} else {
				echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">›</span>';
				echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">»</span>';
			}
			?>
		</span>
	</div>
	<?php
}

/**
 * Option name of the overview rebuild lock.
 */
define( 'RSPMEAC_OVERVIEW_LOCK', 'rspmeac_lock_overview' );

/**
 * Seconds after which a batch lock counts as abandoned (the request that held it died).
 */
define( 'RSPMEAC_LOCK_TTL', 5 * MINUTE_IN_SECONDS );

/**
 * Seconds after which the overview rebuild lock counts as abandoned.
 *
 * Longer than the batch lock: on Linux the PHP time limit does not count the
 * time spent waiting for the database, so a scan of a large catalog can run
 * past 5 minutes of wall-clock time while it is still alive.
 */
define( 'RSPMEAC_OVERVIEW_LOCK_TTL', 15 * MINUTE_IN_SECONDS );

/**
 * Abandon timeout of a lock.
 *
 * @param string $name Lock option name.
 * @return int Seconds.
 */
function rspmeac_get_lock_ttl( $name ) {
	return ( RSPMEAC_OVERVIEW_LOCK === $name ) ? RSPMEAC_OVERVIEW_LOCK_TTL : RSPMEAC_LOCK_TTL;
}

/**
 * Read the raw value of a lock row, bypassing the options cache.
 *
 * @param string $name Lock option name.
 * @return string|null Lock token, or null when there is no lock.
 */
function rspmeac_get_lock_token( $name ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock rows must be read from the database, never from a cache.
	return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
}

/**
 * Whether a lock token is still fresh (its request may still be running).
 *
 * @param string|null $token Lock token ("<timestamp>:<random>").
 * @param int         $ttl   Abandon timeout in seconds.
 * @return bool True when the lock is held and not abandoned.
 */
function rspmeac_is_lock_token_fresh( $token, $ttl ) {
	return null !== $token && (int) $token > time() - $ttl;
}

/**
 * Whether a lock is currently held by a running request.
 *
 * @param string $name Lock option name.
 * @return bool
 */
function rspmeac_is_lock_held( $name ) {
	return rspmeac_is_lock_token_fresh( rspmeac_get_lock_token( $name ), rspmeac_get_lock_ttl( $name ) );
}

/**
 * Acquire a lock atomically.
 *
 * Same pattern as WordPress core (WP_Upgrader::create_lock()): an
 * INSERT IGNORE into the options table succeeds for exactly one request,
 * even when several arrive at the same moment. The Options API cannot do
 * this, because add_option() runs INSERT ... ON DUPLICATE KEY UPDATE. An
 * abandoned lock (older than rspmeac_get_lock_ttl()) is taken over with a
 * delete that only matches the old token, so only one request can win it.
 *
 * Release it with rspmeac_release_lock() as soon as the work is done. A
 * shutdown callback releases it anyway when the request ends (fatal error,
 * wp_send_json_*() / exit); a second release is harmless.
 *
 * @param string $name Lock option name.
 * @return string|false Lock token when this request now holds the lock, false otherwise.
 */
function rspmeac_acquire_lock( $name ) {
	global $wpdb;

	$rspmeac_token  = time() . ':' . wp_generate_password( 12, false );
	$rspmeac_insert = $wpdb->prepare(
		"INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )",
		$name,
		$rspmeac_token
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Atomic lock (core WP_Upgrader pattern); query prepared above.
	$rspmeac_acquired = ( 1 === (int) $wpdb->query( $rspmeac_insert ) );

	if ( ! $rspmeac_acquired ) {
		$rspmeac_held = rspmeac_get_lock_token( $name );

		if ( rspmeac_is_lock_token_fresh( $rspmeac_held, rspmeac_get_lock_ttl( $name ) ) ) {
			return false;
		}

		if ( null !== $rspmeac_held ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Takes over an abandoned lock; matches the old token only.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $rspmeac_held ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Atomic lock (core WP_Upgrader pattern); query prepared above.
		$rspmeac_acquired = ( 1 === (int) $wpdb->query( $rspmeac_insert ) );
	}

	if ( ! $rspmeac_acquired ) {
		return false;
	}

	register_shutdown_function( 'rspmeac_release_lock', $name, $rspmeac_token );

	return $rspmeac_token;
}

/**
 * Release a lock, but only when it still carries the given token.
 *
 * @param string $name  Lock option name.
 * @param string $token Token written by rspmeac_acquire_lock().
 * @return void
 */
function rspmeac_release_lock( $name, $token ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the own lock row only.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $token ) );
}

/**
 * Delete abandoned lock rows and expired operation checkpoints.
 *
 * Operations that were never finished (tab closed, retries used up) leave
 * their rspmeac_op_* checkpoint behind; it is harmless after it expires,
 * but would stay in wp_options forever without this cleanup.
 *
 * @return void
 */
function rspmeac_purge_expired_locks() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prefix lookup has no core API; option_name is indexed.
	$rspmeac_rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'rspmeac_op_' ) . '%',
			$wpdb->esc_like( 'rspmeac_lock_' ) . '%'
		)
	);

	foreach ( (array) $rspmeac_rows as $rspmeac_row ) {
		if ( 0 === strpos( $rspmeac_row->option_name, 'rspmeac_lock_' ) ) {
			if ( ! rspmeac_is_lock_token_fresh( $rspmeac_row->option_value, rspmeac_get_lock_ttl( $rspmeac_row->option_name ) ) ) {
				rspmeac_release_lock( $rspmeac_row->option_name, $rspmeac_row->option_value );
			}
			continue;
		}

		$rspmeac_state = rspmeac_unserialize_meta_value( $rspmeac_row->option_value );
		$rspmeac_state = $rspmeac_state['value'];
		if ( ! is_array( $rspmeac_state ) || ! isset( $rspmeac_state['expires'] ) || (int) $rspmeac_state['expires'] < time() ) {
			delete_option( $rspmeac_row->option_name );
		}
	}
}

/**
 * Whether a cached meta overview payload is complete and usable.
 *
 * @param mixed $overview Transient value.
 * @return bool True when the overview can drive the dashboard table.
 */
function rspmeac_is_meta_overview_valid( $overview ) {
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
function rspmeac_get_meta_overview_cache() {
	$rspmeac_overview = get_transient( 'rspmeac_meta_overview' );

	return rspmeac_is_meta_overview_valid( $rspmeac_overview ) ? $rspmeac_overview : false;
}

/**
 * Store the meta overview with a fresh change stamp.
 *
 * The stamp changes on every save (full rebuild or selective refresh after
 * an operation), so caches derived from the data, such as the field content
 * search results, become invalid automatically.
 *
 * @param array $overview Overview payload.
 * @return void
 */
function rspmeac_save_meta_overview_cache( $overview ) {
	// Longer TTL: rebuild is explicit; use Refresh all data for a fresh scan.
	$overview['stamp'] = uniqid( '', true );
	set_transient( 'rspmeac_meta_overview', $overview, 12 * HOUR_IN_SECONDS );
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
function rspmeac_rebuild_meta_overview() {
	global $wpdb;

	$rspmeac_lock_token = rspmeac_acquire_lock( RSPMEAC_OVERVIEW_LOCK );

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
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin overview rebuild; result cached in a transient.
	$rspmeac_type_rows = $wpdb->get_results(
		"SELECT pm.meta_key, p.post_type,
			COUNT(DISTINCT CASE WHEN pm.meta_value != '' THEN pm.post_id END) AS cnt,
			SUM(LENGTH(pm.meta_key) + IFNULL(LENGTH(pm.meta_value), 0)) AS bytes
		FROM {$wpdb->postmeta} pm
		INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		WHERE p.post_status NOT IN ('trash', 'auto-draft')
		GROUP BY pm.meta_key, p.post_type
		ORDER BY pm.meta_key ASC, p.post_type ASC"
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

	$rspmeac_overview['sources'] = rspmeac_resolve_sources_for_keys( $rspmeac_overview['meta_keys'] );

	rspmeac_save_meta_overview_cache( $rspmeac_overview );
	rspmeac_release_lock( RSPMEAC_OVERVIEW_LOCK, $rspmeac_lock_token );

	return $rspmeac_overview;
}

/**
 * Handle explicit overview build / full refresh before any dashboard output.
 *
 * Cold page views no longer run the expensive scan. The user must click
 * "Read data" (or "Refresh all data") so the wait is intentional.
 *
 * @return void
 */
function rspmeac_handle_overview_build() {
	$rspmeac_is_build   = isset( $_GET['rspmeac_build'], $_GET['_wpnonce'] );
	$rspmeac_is_refresh = isset( $_GET['rspmeac_refresh'], $_GET['_wpnonce'] );

	if ( ! $rspmeac_is_build && ! $rspmeac_is_refresh ) {
		return;
	}

	if ( ! current_user_can( rspmeac_get_capability() ) ) {
		return;
	}

	$rspmeac_nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) );

	if ( $rspmeac_is_build && ! wp_verify_nonce( $rspmeac_nonce, 'rspmeac_build' ) ) {
		return;
	}

	if ( $rspmeac_is_refresh && ! wp_verify_nonce( $rspmeac_nonce, 'rspmeac_refresh' ) ) {
		return;
	}

	// A full refresh simply overwrites the cache when the scan finishes, so
	// the current table stays usable if another rebuild is already running.
	rspmeac_rebuild_meta_overview();
	rspmeac_purge_expired_locks();

	wp_safe_redirect(
		remove_query_arg(
			array(
				'rspmeac_build',
				'rspmeac_refresh',
				'_wpnonce',
			)
		)
	);
	exit;
}
add_action( 'load-tools_page_rspmeac-main', 'rspmeac_handle_overview_build', 10 );

/**
 * Render the Read data / Refresh all data button of the overview.
 *
 * While another overview rebuild holds the lock (it is running, or it was
 * interrupted less than 15 minutes ago), the button is disabled and explains
 * why on hover and focus, so nobody waits minutes for a scan that would be
 * skipped.
 *
 * @param string $action  Query arg and nonce action: 'rspmeac_build' or 'rspmeac_refresh'.
 * @param string $label   Button label (already translated).
 * @param string $icon    Dashicon slug without the "dashicons-" prefix.
 * @param string $classes Extra button classes.
 * @return void
 */
function rspmeac_render_overview_button( $action, $label, $icon, $classes = '' ) {
	$rspmeac_classes = trim( 'button ' . $classes );

	if ( rspmeac_is_lock_held( RSPMEAC_OVERVIEW_LOCK ) ) {
		$rspmeac_help    = __( 'Reading the data is already running, or a previous reading was interrupted. Reload the page in a few minutes, or try again in 15 minutes.', 'post-meta-eac-rotistudio' );
		$rspmeac_help_id = $action . '-locked-help';
		?>
		<span
			class="<?php echo esc_attr( $rspmeac_classes . ' disabled rspmeac-button-locked' ); ?>"
			aria-disabled="true"
			tabindex="0"
			title="<?php echo esc_attr( $rspmeac_help ); ?>"
			aria-describedby="<?php echo esc_attr( $rspmeac_help_id ); ?>"
		>
			<span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
			<?php echo esc_html( $label ); ?>
		</span>
		<span class="screen-reader-text" id="<?php echo esc_attr( $rspmeac_help_id ); ?>"><?php echo esc_html( $rspmeac_help ); ?></span>
		<?php
		return;
	}
	?>
	<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( $action, '1' ), $action ) ); ?>" class="<?php echo esc_attr( $rspmeac_classes ); ?>">
		<span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
		<?php echo esc_html( $label ); ?>
	</a>
	<?php
}

/**
 * Clear the cached post meta overview from Settings (first-launch state again).
 *
 * Does not run the expensive scan - the dashboard shows the Read data CTA.
 *
 * @return void
 */
function rspmeac_handle_overview_reset() {
	if ( ! current_user_can( rspmeac_get_capability() ) ) {
		wp_die( esc_html__( 'Unauthorized', 'post-meta-eac-rotistudio' ) );
	}

	check_admin_referer( 'rspmeac_reset_overview' );

	delete_transient( 'rspmeac_meta_overview' );

	wp_safe_redirect( rspmeac_get_admin_page_url( 'rspmeac-main' ) );
	exit;
}
add_action( 'admin_post_rspmeac_reset_overview', 'rspmeac_handle_overview_reset', 10 );

/**
 * Truncate a sample meta value for the overview table display.
 *
 * @param string|null $sample Raw sample value.
 * @return string Display string.
 */
function rspmeac_truncate_sample_value( $sample ) {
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
 * @return array<string, string> Map of meta_key => truncated raw sample.
 */
function rspmeac_get_sample_values_for_keys( $meta_keys ) {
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
				AND pm.meta_value != ''
				AND p.post_status NOT IN ('trash', 'auto-draft')
				LIMIT 1",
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
 * Build a table-row payload for one meta key from overview fragments.
 *
 * @param string               $meta_key    Meta key.
 * @param array<string, mixed> $post_types  Post types for the key.
 * @param array<string, int>   $post_counts Counts keyed by post type.
 * @param int                  $size_bytes  Byte size.
 * @param string               $source      Source plugin label.
 * @param string|null          $sample      Optional sample value.
 * @return array<string, mixed> Row payload for the admin JS.
 */
function rspmeac_build_overview_row_payload( $meta_key, $post_types, $post_counts, $size_bytes, $source, $sample = null ) {
	$rspmeac_types   = is_array( $post_types ) ? array_values( $post_types ) : array();
	$rspmeac_counts  = is_array( $post_counts ) ? $post_counts : array();
	$rspmeac_total   = array_sum( array_map( 'intval', $rspmeac_counts ) );
	$rspmeac_details = array();

	foreach ( $rspmeac_types as $rspmeac_post_type ) {
		$rspmeac_c         = isset( $rspmeac_counts[ $rspmeac_post_type ] ) ? (int) $rspmeac_counts[ $rspmeac_post_type ] : 0;
		$rspmeac_details[] = $rspmeac_post_type . ': ' . number_format_i18n( $rspmeac_c );
	}

	return array(
		'exists'        => true,
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- JSON/API payload key, not a database query argument.
		'meta_key'      => $meta_key,
		'source'        => (string) $source,
		'post_types'    => implode( ', ', $rspmeac_types ),
		'count'         => number_format_i18n( $rspmeac_total ),
		'count_details' => ( count( $rspmeac_types ) > 1 ) ? implode( ', ', $rspmeac_details ) : '',
		'size'          => rspmeac_format_size_mb( (int) $size_bytes ),
		'sample'        => rspmeac_truncate_sample_value( $sample ),
	);
}

/**
 * Refresh overview cache entries for selected meta keys only.
 *
 * Re-queries counts, sizes, post types, sources and sample values for the
 * given keys, merges them into the cached overview when present, and returns
 * row payloads for an in-place admin table update.
 *
 * @param array $meta_keys Meta keys to refresh.
 * @return array<string, array<string, mixed>> Map of meta_key => row payload.
 */
function rspmeac_refresh_overview_for_keys( $meta_keys ) {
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

	$rspmeac_placeholders = implode( ', ', array_fill( 0, count( $rspmeac_keys ), '%s' ) );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN() placeholder count is built from array_fill(); every value is passed to prepare().
	$rspmeac_type_query = $wpdb->prepare(
		"SELECT pm.meta_key, p.post_type,
			COUNT(DISTINCT CASE WHEN pm.meta_value != '' THEN pm.post_id END) AS cnt,
			SUM(LENGTH(pm.meta_key) + IFNULL(LENGTH(pm.meta_value), 0)) AS bytes
		FROM {$wpdb->postmeta} pm
		INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		WHERE pm.meta_key IN ( $rspmeac_placeholders )
		AND p.post_status NOT IN ('trash', 'auto-draft')
		GROUP BY pm.meta_key, p.post_type
		ORDER BY pm.meta_key ASC, p.post_type ASC",
		$rspmeac_keys
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Admin selective refresh; query built with prepare() above.
	$rspmeac_type_rows = $wpdb->get_results( $rspmeac_type_query );
	$rspmeac_samples   = rspmeac_get_sample_values_for_keys( $rspmeac_keys );

	$rspmeac_found_types  = array();
	$rspmeac_found_counts = array();
	$rspmeac_found_sizes  = array();

	foreach ( $rspmeac_type_rows as $rspmeac_row ) {
		if ( ! isset( $rspmeac_found_types[ $rspmeac_row->meta_key ] ) ) {
			$rspmeac_found_types[ $rspmeac_row->meta_key ]  = array();
			$rspmeac_found_counts[ $rspmeac_row->meta_key ] = array();
			$rspmeac_found_sizes[ $rspmeac_row->meta_key ]  = 0;
		}
		$rspmeac_found_types[ $rspmeac_row->meta_key ][]                           = $rspmeac_row->post_type;
		$rspmeac_found_counts[ $rspmeac_row->meta_key ][ $rspmeac_row->post_type ] = (int) $rspmeac_row->cnt;
		$rspmeac_found_sizes[ $rspmeac_row->meta_key ]                            += (int) $rspmeac_row->bytes;
	}

	$rspmeac_sources = rspmeac_resolve_sources_for_keys( array_keys( $rspmeac_found_types ) );

	$rspmeac_overview = rspmeac_get_meta_overview_cache();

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
		rspmeac_save_meta_overview_cache( $rspmeac_overview );
	}

	$rspmeac_rows = array();
	foreach ( $rspmeac_keys as $rspmeac_key ) {
		if ( ! isset( $rspmeac_found_types[ $rspmeac_key ] ) ) {
			$rspmeac_rows[ $rspmeac_key ] = array(
				'exists'   => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- JSON/API payload key, not a database query argument.
				'meta_key' => $rspmeac_key,
			);
			continue;
		}

		$rspmeac_rows[ $rspmeac_key ] = rspmeac_build_overview_row_payload(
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

/**
 * AJAX handler: refresh overview data for selected meta keys only.
 *
 * @return void
 */
function rspmeac_ajax_refresh_meta_overview() {
	check_ajax_referer( 'rspmeac_refresh_meta_overview', 'nonce' );

	if ( ! current_user_can( rspmeac_get_capability() ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized', 'post-meta-eac-rotistudio' ) ) );
	}

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Meta keys preserved verbatim via rspmeac_normalize_meta_key(); queried via prepared SQL.
	$rspmeac_raw_keys = isset( $_POST['meta_keys'] ) ? wp_unslash( $_POST['meta_keys'] ) : array();
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	if ( ! is_array( $rspmeac_raw_keys ) || empty( $rspmeac_raw_keys ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) ) );
	}

	// Cap batch size to limit expensive selective scans from a single request.
	$rspmeac_raw_keys = array_slice( $rspmeac_raw_keys, 0, 500 );

	$rspmeac_rows = rspmeac_refresh_overview_for_keys( $rspmeac_raw_keys );

	wp_send_json_success(
		array(
			'rows'  => $rspmeac_rows,
			'total' => count( $rspmeac_rows ),
		)
	);
}
add_action( 'wp_ajax_rspmeac_refresh_meta_overview', 'rspmeac_ajax_refresh_meta_overview', 10 );

/**
 * Unserialize a raw meta value without instantiating objects.
 *
 * Same result as maybe_unserialize() for plain and serialized scalar/array
 * data, but objects come back as __PHP_Incomplete_Class (no __wakeup() or
 * __destruct() code runs), and the replace walker then skips the row.
 *
 * @param string $raw Raw meta_value from the database.
 * @return array{ok: bool, value: mixed} ok is false when the serialized payload is unreadable.
 */
function rspmeac_unserialize_meta_value( $raw ) {
	if ( ! is_serialized( $raw ) ) {
		return array(
			'ok'    => true,
			'value' => $raw,
		);
	}

	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- Object instantiation blocked; failure handled explicitly.
	$rspmeac_value = @unserialize( trim( $raw ), array( 'allowed_classes' => false ) );

	return array(
		'ok'    => ( false !== $rspmeac_value || 'b:0;' === trim( $raw ) ),
		'value' => $rspmeac_value,
	);
}

/**
 * Recursively apply search & replace on an unserialized value.
 *
 * Serialization-aware: strings that themselves contain serialized data
 * (double-serialized meta) are unserialized without object instantiation,
 * processed recursively and re-serialized, so the s:N byte-length prefixes
 * stay valid. A plain str_replace() on such strings would corrupt them.
 *
 * The whole row is left untouched ('ok' => false) when:
 *  - an object (including __PHP_Incomplete_Class) is found anywhere,
 *  - an embedded serialized string cannot be unserialized,
 *  - a key rename would collide with another key (data would be lost),
 *  - the nesting depth limit is exceeded (self-referencing structures).
 *
 * @param mixed  $value           Any value (string, array, scalar).
 * @param string $search          Text to search for.
 * @param string $replace         Replacement text.
 * @param bool   $replace_in_keys When true, string array keys are replaced too.
 * @param int    $depth           Current recursion depth (internal).
 * @param array  $context         Walk context shared by reference across the
 *                                whole recursion (nodes, bytes), so the node
 *                                and byte limits apply to the entire value.
 * @return array{ok: bool, changed: bool, value: mixed} Result descriptor.
 */
function rspmeac_replace_in_value( $value, $search, $replace, $replace_in_keys, $depth = 0, &$context = null ) {
	if ( null === $context ) {
		$context = array(
			'nodes' => 0,
			'bytes' => 0,
		);
	}

	$rspmeac_unchanged = array(
		'ok'      => true,
		'changed' => false,
		'value'   => $value,
	);
	$rspmeac_skip_row  = array(
		'ok'      => false,
		'changed' => false,
		'value'   => $value,
	);

	++$context['nodes'];
	if ( $context['nodes'] > RSPMEAC_MAX_REPLACE_NODES ) {
		return $rspmeac_skip_row;
	}

	// Depth guard against self-referencing (R:) serialized structures.
	if ( $depth > RSPMEAC_MAX_REPLACE_DEPTH ) {
		return $rspmeac_skip_row;
	}

	// Objects are never rewritten via string replacement; skip the row so it
	// is reported instead of silently half-processed.
	if ( is_object( $value ) ) {
		return $rspmeac_skip_row;
	}

	if ( is_array( $value ) ) {
		if ( $replace_in_keys ) {
			$rspmeac_seen_keys = array();
			foreach ( $value as $rspmeac_k => $rspmeac_unused ) {
				unset( $rspmeac_unused );
				$rspmeac_new_key = is_string( $rspmeac_k ) ? str_replace( $search, $replace, $rspmeac_k ) : $rspmeac_k;
				$rspmeac_norm    = is_int( $rspmeac_new_key ) ? 'i:' . $rspmeac_new_key : ( is_string( $rspmeac_new_key ) && is_numeric( $rspmeac_new_key ) ? 'i:' . (int) $rspmeac_new_key : 's:' . (string) $rspmeac_new_key );

				if ( isset( $rspmeac_seen_keys[ $rspmeac_norm ] ) ) {
					return $rspmeac_skip_row;
				}

				$rspmeac_seen_keys[ $rspmeac_norm ] = true;
			}
		}

		$rspmeac_result  = array();
		$rspmeac_changed = false;

		foreach ( $value as $rspmeac_k => $rspmeac_v ) {
			$rspmeac_new_key = $rspmeac_k;

			if ( $replace_in_keys && is_string( $rspmeac_k ) ) {
				$rspmeac_new_key = str_replace( $search, $replace, $rspmeac_k );
			}

			// PHP casts numeric-string keys to integers, so a renamed key can
			// silently collide with an existing key and drop its data. Abort
			// the whole row instead of losing entries.
			if ( array_key_exists( $rspmeac_new_key, $rspmeac_result ) ) {
				return $rspmeac_skip_row;
			}

			$rspmeac_child = rspmeac_replace_in_value( $rspmeac_v, $search, $replace, $replace_in_keys, $depth + 1, $context );

			if ( ! $rspmeac_child['ok'] ) {
				return $rspmeac_skip_row;
			}

			if ( $rspmeac_child['changed'] || $rspmeac_new_key !== $rspmeac_k ) {
				$rspmeac_changed = true;
			}

			$rspmeac_result[ $rspmeac_new_key ] = $rspmeac_child['value'];
		}

		return array(
			'ok'      => true,
			'changed' => $rspmeac_changed,
			'value'   => $rspmeac_changed ? $rspmeac_result : $value,
		);
	}

	if ( is_string( $value ) ) {
		$context['bytes'] += strlen( $value );
		if ( $context['bytes'] > RSPMEAC_MAX_REPLACE_BYTES ) {
			return $rspmeac_skip_row;
		}

		if ( is_serialized( $value ) ) {
			$rspmeac_inner = rspmeac_unserialize_meta_value( $value );

			if ( ! $rspmeac_inner['ok'] ) {
				// Corrupt or unreadable serialized payload: leave it untouched.
				return $rspmeac_skip_row;
			}

			$rspmeac_child = rspmeac_replace_in_value( $rspmeac_inner['value'], $search, $replace, $replace_in_keys, $depth + 1, $context );

			if ( ! $rspmeac_child['ok'] ) {
				return $rspmeac_skip_row;
			}

			if ( ! $rspmeac_child['changed'] ) {
				return $rspmeac_unchanged;
			}

			return array(
				'ok'      => true,
				'changed' => true,
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Data was stored serialized inside a string; the format must be preserved.
				'value'   => serialize( $rspmeac_child['value'] ),
			);
		}

		$rspmeac_new = str_replace( $search, $replace, $value );

		return array(
			'ok'      => true,
			'changed' => $rspmeac_new !== $value,
			'value'   => $rspmeac_new,
		);
	}

	// Other scalars and null are never string-replaced.
	return $rspmeac_unchanged;
}

/**
 * Build the operation lock/checkpoint option name for a meta key.
 *
 * @param string $meta_key Meta key being processed.
 * @return string Option name.
 */
function rspmeac_get_operation_lock_name( $meta_key ) {
	return 'rspmeac_op_' . md5( $meta_key );
}

/**
 * Meta operations accepted by the AJAX handlers.
 *
 * @return string[] Action types.
 */
function rspmeac_get_allowed_actions() {
	return array( 'delete', 'delete_value', 'overwrite', 'search_replace_value', 'search_replace_value_and_key' );
}

/**
 * Store the lock / checkpoint record of a running operation.
 *
 * The record is a non-autoloaded option that expires 5 minutes after the
 * last batch, so an abandoned operation does not block the meta key forever.
 *
 * @param string $lock_name   Option name from rspmeac_get_operation_lock_name().
 * @param string $op_id       Operation id sent by the browser.
 * @param int    $user_id     Owning user id.
 * @param string $fingerprint Hash of the operation parameters.
 * @param int    $cursor      Last completed post id (keyset cursor).
 * @param int    $total       Total number of affected posts.
 * @param int    $completed   Number of posts walked so far.
 * @return void
 */
function rspmeac_save_operation_state( $lock_name, $op_id, $user_id, $fingerprint, $cursor, $total, $completed ) {
	update_option(
		$lock_name,
		array(
			'op_id'       => $op_id,
			'user_id'     => $user_id,
			'fingerprint' => $fingerprint,
			'cursor'      => $cursor,
			'total'       => $total,
			'completed'   => $completed,
			'expires'     => time() + 5 * MINUTE_IN_SECONDS,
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
function rspmeac_count_posts_for_meta_operation( $meta_key, $action_type ) {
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
 * AJAX handler: batched post meta delete / edit operations.
 *
 * Concurrency and resume safety:
 *  - A per-meta-key lock record (non-autoloaded option) rejects a second
 *    operation started from another tab or by another admin while one is
 *    still running.
 *  - The lock stores the owning user_id so another capable user cannot
 *    continue or hijack an in-flight checkpoint via a guessed op_id.
 *  - The lock record stores the last completed keyset cursor. A retried
 *    batch (lost response, network error) can never step backwards, so
 *    already processed rows are not replayed - this keeps non-idempotent
 *    actions such as search & replace safe to retry.
 *
 * @return void
 */
function rspmeac_ajax_process_meta() {
	// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin batch operation, meta_key required, wp_postmeta has native index.
	check_ajax_referer( 'rspmeac_process_meta', 'nonce' );

	if ( ! current_user_can( rspmeac_get_capability() ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized', 'post-meta-eac-rotistudio' ) ) );
	}

	// Meta keys and values must be preserved verbatim (HTML, percent-encoded
	// sequences, backslashes…), otherwise the sanitized string no longer
	// matches the data stored in the database. They are validated as UTF-8
	// only and used exclusively through $wpdb->prepare() and the meta API,
	// both of which are injection-safe. Output is escaped elsewhere.
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$rspmeac_meta_key      = isset( $_POST['meta_key'] ) ? rspmeac_normalize_meta_key( wp_unslash( $_POST['meta_key'] ) ) : '';
	$rspmeac_action_type   = isset( $_POST['action_type'] ) ? sanitize_text_field( wp_unslash( $_POST['action_type'] ) ) : '';
	$rspmeac_cursor        = isset( $_POST['cursor'] ) ? absint( $_POST['cursor'] ) : 0;
	$rspmeac_op_id         = isset( $_POST['op_id'] ) ? sanitize_key( wp_unslash( $_POST['op_id'] ) ) : '';
	$rspmeac_new_value     = isset( $_POST['new_value'] ) && is_string( $_POST['new_value'] ) ? wp_check_invalid_utf8( wp_unslash( $_POST['new_value'] ) ) : '';
	$rspmeac_search_value  = isset( $_POST['search_value'] ) && is_string( $_POST['search_value'] ) ? wp_check_invalid_utf8( wp_unslash( $_POST['search_value'] ) ) : '';
	$rspmeac_replace_value = isset( $_POST['replace_value'] ) && is_string( $_POST['replace_value'] ) ? wp_check_invalid_utf8( wp_unslash( $_POST['replace_value'] ) ) : '';
	$rspmeac_new_value     = is_string( $rspmeac_new_value ) ? str_replace( "\0", '', $rspmeac_new_value ) : '';
	$rspmeac_search_value  = is_string( $rspmeac_search_value ) ? str_replace( "\0", '', $rspmeac_search_value ) : '';
	$rspmeac_replace_value = is_string( $rspmeac_replace_value ) ? str_replace( "\0", '', $rspmeac_replace_value ) : '';
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	if ( '' === $rspmeac_meta_key || strlen( $rspmeac_op_id ) < 8 || ! in_array( $rspmeac_action_type, rspmeac_get_allowed_actions(), true ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) ) );
	}

	$rspmeac_is_search_replace = in_array( $rspmeac_action_type, array( 'search_replace_value', 'search_replace_value_and_key' ), true );
	if ( $rspmeac_is_search_replace && '' === $rspmeac_search_value ) {
		wp_send_json_error( array( 'message' => __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) ) );
	}

	// One batch per meta key at a time, atomically: concurrent operations
	// started at the same moment, and a retried batch whose first attempt is
	// still running, cannot both pass the checkpoint checks below. The browser
	// waits and retries a busy key. Released automatically when the request ends.
	$rspmeac_batch_lock  = 'rspmeac_lock_op_' . md5( $rspmeac_meta_key );
	$rspmeac_batch_token = rspmeac_acquire_lock( $rspmeac_batch_lock );

	if ( false === $rspmeac_batch_token ) {
		wp_send_json_error(
			array(
				'message' => __( 'This meta key is busy with another batch. Waiting…', 'post-meta-eac-rotistudio' ),
				'busy'    => true,
			)
		);
	}

	// Server-side operation lock and checkpoint.
	$rspmeac_lock_name   = rspmeac_get_operation_lock_name( $rspmeac_meta_key );
	$rspmeac_now         = time();
	$rspmeac_user_id     = get_current_user_id();
	$rspmeac_fingerprint = md5( wp_json_encode( array( $rspmeac_action_type, $rspmeac_new_value, $rspmeac_search_value, $rspmeac_replace_value ) ) );
	$rspmeac_state       = get_option( $rspmeac_lock_name, false );

	if ( is_array( $rspmeac_state ) && isset( $rspmeac_state['op_id'], $rspmeac_state['expires'] ) && $rspmeac_state['expires'] > $rspmeac_now ) {
		$rspmeac_lock_user = isset( $rspmeac_state['user_id'] ) ? (int) $rspmeac_state['user_id'] : 0;

		// Another admin (or a stolen op_id) must not continue or hijack this lock.
		if ( $rspmeac_lock_user > 0 && $rspmeac_lock_user !== $rspmeac_user_id ) {
			wp_send_json_error( array( 'message' => __( 'Another operation is already running on this meta key. Please wait until it finishes, then refresh the page.', 'post-meta-eac-rotistudio' ) ) );
		}

		if ( $rspmeac_state['op_id'] !== $rspmeac_op_id ) {
			wp_send_json_error( array( 'message' => __( 'Another operation is already running on this meta key. Please wait until it finishes, then refresh the page.', 'post-meta-eac-rotistudio' ) ) );
		}

		// Same op_id with altered parameters would bypass the checkpoint - reject.
		if ( isset( $rspmeac_state['fingerprint'] ) && $rspmeac_state['fingerprint'] !== $rspmeac_fingerprint ) {
			wp_send_json_error( array( 'message' => __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) ) );
		}

		if ( isset( $rspmeac_state['cursor'] ) ) {
			// Retried batch after a lost response: resume from the stored
			// checkpoint instead of replaying already processed rows.
			$rspmeac_cursor = max( $rspmeac_cursor, (int) $rspmeac_state['cursor'] );
		}
	}

	$rspmeac_total     = ( is_array( $rspmeac_state ) && isset( $rspmeac_state['op_id'], $rspmeac_state['total'] ) && $rspmeac_state['op_id'] === $rspmeac_op_id )
		? absint( $rspmeac_state['total'] )
		: rspmeac_count_posts_for_meta_operation( $rspmeac_meta_key, $rspmeac_action_type );
	$rspmeac_completed = ( is_array( $rspmeac_state ) && isset( $rspmeac_state['op_id'], $rspmeac_state['completed'] ) && $rspmeac_state['op_id'] === $rspmeac_op_id )
		? absint( $rspmeac_state['completed'] )
		: 0;

	rspmeac_save_operation_state( $rspmeac_lock_name, $rspmeac_op_id, $rspmeac_user_id, $rspmeac_fingerprint, $rspmeac_cursor, $rspmeac_total, $rspmeac_completed );

	global $wpdb;

	$rspmeac_limit = absint( get_option( 'rspmeac_process_speed', 50 ) );
	if ( 0 === $rspmeac_limit ) {
		$rspmeac_limit = 50;
	}
	$rspmeac_limit = min( $rspmeac_limit, 500 );

	$rspmeac_sql = "SELECT DISTINCT pm.post_id
		FROM {$wpdb->postmeta} pm
		INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		WHERE pm.meta_key = %s
		AND pm.post_id > %d
		AND p.post_status NOT IN ('trash', 'auto-draft')";

	// Only select rows that still need clearing, so already processed posts
	// do not match again.
	if ( 'delete_value' === $rspmeac_action_type ) {
		$rspmeac_sql .= " AND pm.meta_value != ''";
	}

	// Keyset pagination: constant cost per batch even on huge tables, and
	// stable for destructive actions too (post ids only ever increase),
	// unlike LIMIT/OFFSET which degrades quadratically and shifts.
	$rspmeac_sql .= ' ORDER BY pm.post_id ASC LIMIT %d';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin operation; $rspmeac_sql contains static fragments only, values go through prepare(); wp_postmeta has a native meta_key index.
	$rspmeac_posts_with_meta = $wpdb->get_col( $wpdb->prepare( $rspmeac_sql, $rspmeac_meta_key, $rspmeac_cursor, $rspmeac_limit ) );

	// Prefetch every affected meta row of the batch in one query instead of
	// one query per post (N+1). Needed by the per-row actions only.
	$rspmeac_rows_by_post = array();
	if ( ! empty( $rspmeac_posts_with_meta ) && ( 'delete_value' === $rspmeac_action_type || $rspmeac_is_search_replace ) ) {
		$rspmeac_placeholders = implode( ', ', array_fill( 0, count( $rspmeac_posts_with_meta ), '%d' ) );
		$rspmeac_batch_sql    = "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ( $rspmeac_placeholders )";

		if ( 'delete_value' === $rspmeac_action_type ) {
			$rspmeac_batch_sql .= " AND meta_value != ''";
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, PluginCheck.Security.DirectDB.UnescapedDBParameter -- meta_id is required for per-row updates; placeholder count is dynamic but built from array_fill(); values go through prepare().
		$rspmeac_batch_rows = $wpdb->get_results( $wpdb->prepare( $rspmeac_batch_sql, array_merge( array( $rspmeac_meta_key ), $rspmeac_posts_with_meta ) ) );

		foreach ( $rspmeac_batch_rows as $rspmeac_batch_row ) {
			$rspmeac_rows_by_post[ (int) $rspmeac_batch_row->post_id ][] = $rspmeac_batch_row;
		}
	}

	// The delete_metadata() / update_metadata() low-level functions are used
	// instead of the *_post_meta() wrappers, because the wrappers silently
	// redirect revision IDs to the parent post (wp_is_post_revision), so meta
	// rows stored on revisions (e.g. Elementor copies its meta onto every
	// revision) could never be deleted or edited.
	$rspmeac_processed_count = 0;
	$rspmeac_skipped_count   = 0;
	$rspmeac_failed_ids      = array();
	$rspmeac_last_post_id    = $rspmeac_cursor;

	foreach ( $rspmeac_posts_with_meta as $rspmeac_post_id ) {
		$rspmeac_post_id      = (int) $rspmeac_post_id;
		$rspmeac_last_post_id = $rspmeac_post_id;
		$rspmeac_post_ok      = true;

		if ( 'delete' === $rspmeac_action_type ) {
			$rspmeac_deleted = delete_metadata( 'post', $rspmeac_post_id, wp_slash( $rspmeac_meta_key ) );

			// A false return only means failure when the rows still exist -
			// a filter or a concurrent change may have removed them already.
			if ( ! $rspmeac_deleted && metadata_exists( 'post', $rspmeac_post_id, $rspmeac_meta_key ) ) {
				$rspmeac_post_ok = false;
			}
		} elseif ( 'delete_value' === $rspmeac_action_type ) {
			$rspmeac_rows = isset( $rspmeac_rows_by_post[ $rspmeac_post_id ] ) ? $rspmeac_rows_by_post[ $rspmeac_post_id ] : array();

			// Clearing row by row (by meta_id) keeps the row count intact for
			// posts storing multiple values under the same key, instead of
			// collapsing them into a single empty row.
			foreach ( $rspmeac_rows as $rspmeac_row ) {
				if ( ! update_metadata_by_mid( 'post', (int) $rspmeac_row->meta_id, '' ) ) {
					$rspmeac_post_ok = false;
				}
			}
		} elseif ( 'overwrite' === $rspmeac_action_type ) {
			// The meta API expects slashed input; without wp_slash() any
			// legitimate backslash in the value would be stripped on save.
			$rspmeac_updated = update_metadata( 'post', $rspmeac_post_id, wp_slash( $rspmeac_meta_key ), wp_slash( $rspmeac_new_value ) );

			if ( ! $rspmeac_updated ) {
				// update_metadata() also returns false when the stored value
				// already equals the new value - verify before flagging failure.
				$rspmeac_current = get_metadata( 'post', $rspmeac_post_id, $rspmeac_meta_key, false );

				foreach ( (array) $rspmeac_current as $rspmeac_current_value ) {
					if ( ! is_scalar( $rspmeac_current_value ) || (string) $rspmeac_current_value !== $rspmeac_new_value ) {
						$rspmeac_post_ok = false;
						break;
					}
				}
			}
		} elseif ( $rspmeac_is_search_replace ) {
			$rspmeac_rows = isset( $rspmeac_rows_by_post[ $rspmeac_post_id ] ) ? $rspmeac_rows_by_post[ $rspmeac_post_id ] : array();

			foreach ( $rspmeac_rows as $rspmeac_row ) {
				// Raw DB value: one unserialize layer here (without object
				// instantiation); nested serialized strings are handled
				// inside the replace helper.
				$rspmeac_value = rspmeac_unserialize_meta_value( $rspmeac_row->meta_value );

				if ( ! $rspmeac_value['ok'] ) {
					++$rspmeac_skipped_count;
					continue;
				}

				$rspmeac_result = rspmeac_replace_in_value( $rspmeac_value['value'], $rspmeac_search_value, $rspmeac_replace_value, ( 'search_replace_value_and_key' === $rspmeac_action_type ) );

				if ( ! $rspmeac_result['ok'] ) {
					++$rspmeac_skipped_count;
					continue;
				}

				if ( ! $rspmeac_result['changed'] ) {
					continue;
				}

				if ( ! update_metadata_by_mid( 'post', (int) $rspmeac_row->meta_id, $rspmeac_result['value'] ) ) {
					$rspmeac_post_ok = false;
				}
			}
		}

		if ( $rspmeac_post_ok ) {
			++$rspmeac_processed_count;
		} else {
			$rspmeac_failed_ids[] = $rspmeac_post_id;
		}
	}

	$rspmeac_has_more = count( $rspmeac_posts_with_meta ) === $rspmeac_limit;

	// Posts walked in this batch (including skipped) drive the progress bar.
	$rspmeac_batch_count = count( $rspmeac_posts_with_meta );
	$rspmeac_completed   = min( $rspmeac_total, $rspmeac_completed + $rspmeac_batch_count );

	if ( $rspmeac_has_more && empty( $rspmeac_failed_ids ) ) {
		// Persist the checkpoint for the next batch (and for safe retries).
		rspmeac_save_operation_state( $rspmeac_lock_name, $rspmeac_op_id, $rspmeac_user_id, $rspmeac_fingerprint, $rspmeac_last_post_id, $rspmeac_total, $rspmeac_completed );
	} else {
		delete_option( $rspmeac_lock_name );
	}

	// Keep the overview index in sync for the affected key only - a full
	// transient wipe would force another multi-minute site-wide scan. Always
	// refresh when the operation ends: the last batch can be empty when the
	// post count is an exact multiple of the batch size. The refreshed row is
	// sent back, so the browser updates the table without another scan.
	$rspmeac_final_row = null;
	if ( ! $rspmeac_has_more || ! empty( $rspmeac_failed_ids ) ) {
		$rspmeac_refreshed = rspmeac_refresh_overview_for_keys( array( $rspmeac_meta_key ) );
		$rspmeac_final_row = isset( $rspmeac_refreshed[ $rspmeac_meta_key ] ) ? $rspmeac_refreshed[ $rspmeac_meta_key ] : null;
		rspmeac_purge_expired_locks();
	}

	// Release before the response is sent, so the next batch never finds the
	// key busy just because the shutdown callback has not run yet.
	rspmeac_release_lock( $rspmeac_batch_lock, $rspmeac_batch_token );

	if ( ! empty( $rspmeac_failed_ids ) ) {
		wp_send_json_error(
			array(
				'message'   => sprintf(
					/* translators: %s: comma-separated list of post IDs. */
					__( 'Some items could not be updated (post IDs: %s). The operation has been stopped, no further batches will run.', 'post-meta-eac-rotistudio' ),
					implode( ', ', array_slice( $rspmeac_failed_ids, 0, 20 ) )
				),
				'failed'    => $rspmeac_failed_ids,
				'processed' => $rspmeac_processed_count,
				'total'     => $rspmeac_total,
				'completed' => $rspmeac_completed,
				'row'       => $rspmeac_final_row,
			)
		);
	}

	$rspmeac_response_data = array(
		'processed'   => $rspmeac_processed_count,
		'skipped'     => $rspmeac_skipped_count,
		'has_more'    => $rspmeac_has_more,
		'next_cursor' => $rspmeac_last_post_id,
		'meta_key'    => $rspmeac_meta_key,
		'action'      => $rspmeac_action_type,
		'total'       => $rspmeac_total,
		'completed'   => $rspmeac_has_more ? $rspmeac_completed : $rspmeac_total,
		'row'         => $rspmeac_final_row,
	);

	wp_send_json_success( $rspmeac_response_data );
}
add_action( 'wp_ajax_rspmeac_process_meta', 'rspmeac_ajax_process_meta', 10 );

/**
 * AJAX handler: count posts affected by an operation for one or more meta keys.
 *
 * Used by bulk actions to build an overall progress denominator before batches run.
 *
 * @return void
 */
function rspmeac_ajax_count_meta_operations() {
	check_ajax_referer( 'rspmeac_count_meta_operations', 'nonce' );

	if ( ! current_user_can( rspmeac_get_capability() ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized', 'post-meta-eac-rotistudio' ) ) );
	}

	$rspmeac_action_type = isset( $_POST['action_type'] ) ? sanitize_text_field( wp_unslash( $_POST['action_type'] ) ) : '';

	if ( ! in_array( $rspmeac_action_type, rspmeac_get_allowed_actions(), true ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) ) );
	}

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Meta keys preserved verbatim via rspmeac_normalize_meta_key(); counted via prepared SQL.
	$rspmeac_raw_keys = isset( $_POST['meta_keys'] ) ? wp_unslash( $_POST['meta_keys'] ) : array();
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	if ( ! is_array( $rspmeac_raw_keys ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) ) );
	}

	$rspmeac_raw_keys = array_slice( $rspmeac_raw_keys, 0, 500 );
	$rspmeac_totals   = array();
	$rspmeac_sum      = 0;

	foreach ( $rspmeac_raw_keys as $rspmeac_raw_key ) {
		$rspmeac_key = rspmeac_normalize_meta_key( $rspmeac_raw_key );
		if ( '' === $rspmeac_key ) {
			continue;
		}
		$rspmeac_count                  = rspmeac_count_posts_for_meta_operation( $rspmeac_key, $rspmeac_action_type );
		$rspmeac_totals[ $rspmeac_key ] = $rspmeac_count;
		$rspmeac_sum                   += $rspmeac_count;
	}

	wp_send_json_success(
		array(
			'totals' => $rspmeac_totals,
			'total'  => $rspmeac_sum,
		)
	);
}
add_action( 'wp_ajax_rspmeac_count_meta_operations', 'rspmeac_ajax_count_meta_operations', 10 );

/**
 * Render dashboard (main) page.
 *
 * @return void
 */
function rspmeac_render_dashboard_page() {
	rspmeac_render_admin_wrapper( 'page-dashboard.php' );
}

/**
 * Render settings page.
 *
 * @return void
 */
function rspmeac_render_settings_page() {
	rspmeac_render_admin_wrapper( 'page-settings.php' );
}

/**
 * Render help page.
 *
 * @return void
 */
function rspmeac_render_help_page() {
	rspmeac_render_admin_wrapper( 'page-help.php' );
}

/**
 * Add a Settings link to the plugin's action links on the Plugins list page.
 *
 * @param array $links Existing action links.
 * @return array Modified action links.
 */
function rspmeac_plugin_action_links( $links ) {
	$rspmeac_custom_links = array(
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( rspmeac_get_admin_page_url( 'rspmeac-main' ) ),
			esc_html__( 'Post Meta list', 'post-meta-eac-rotistudio' )
		),
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( rspmeac_get_admin_page_url( 'rspmeac-settings' ) ),
			esc_html__( 'Settings', 'post-meta-eac-rotistudio' )
		),
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( rspmeac_get_admin_page_url( 'rspmeac-help' ) ),
			esc_html__( 'Help', 'post-meta-eac-rotistudio' )
		),
	);

	return array_merge( $rspmeac_custom_links, $links );
}
add_filter( 'plugin_action_links_' . plugin_basename( RSPMEAC_PATH . 'post-meta-eac-rotistudio.php' ), 'rspmeac_plugin_action_links', 10 );
