<?php
/**
 * Meta key to plugin (source) lookup.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the plugin that owns a meta key.
 *
 * @internal
 */
final class RSPMEAC_Sources {

	/**
	 * Reverse lookup maps, built once per request.
	 *
	 * @var array{exact: array<string,string>, prefix: array<string,string>}|null
	 */
	private static $map = null;

	/**
	 * Resolved sources of this request: meta key => plugin name.
	 *
	 * @var array<string, string>
	 */
	private static $resolved = array();

	/**
	 * Build reverse lookup maps for meta keys based on includes/data/meta-sources.php.
	 *
	 * Return value:
	 *  - 'exact'  : meta_key => plugin name
	 *  - 'prefix' : prefix   => plugin name (sorted from longest to shortest)
	 *
	 * @return array{exact: array<string,string>, prefix: array<string,string>}
	 */
	public static function get_map() {
		if ( null !== self::$map ) {
			return self::$map;
		}

		$rspmeac_sources = include RSPMEAC_PATH . 'includes/data/meta-sources.php';

		/**
		 * Filters the meta key source definitions.
		 *
		 * Applied once per request, at the first source lookup (on the plugin's
		 * admin screens and REST routes), so add the filter on 'init' or earlier.
		 *
		 * @since 2.0.0
		 *
		 * @param array $sources {
		 *     @type array $exact  Plugin name => list of exact meta keys.
		 *     @type array $prefix Plugin name => list of meta key prefixes.
		 * }
		 */
		$rspmeac_sources = apply_filters( 'rspmeac_meta_sources', $rspmeac_sources );
		$rspmeac_sources = is_array( $rspmeac_sources ) ? $rspmeac_sources : array();

		$rspmeac_exact_map  = array();
		$rspmeac_prefix_map = array();

		$rspmeac_exact_sources = isset( $rspmeac_sources['exact'] ) ? $rspmeac_sources['exact'] : array();
		foreach ( (array) $rspmeac_exact_sources as $rspmeac_plugin_name => $rspmeac_keys ) {
			foreach ( (array) $rspmeac_keys as $rspmeac_key ) {
				$rspmeac_exact_map[ (string) $rspmeac_key ] = (string) $rspmeac_plugin_name;
			}
		}

		$rspmeac_prefix_sources = isset( $rspmeac_sources['prefix'] ) ? $rspmeac_sources['prefix'] : array();
		foreach ( (array) $rspmeac_prefix_sources as $rspmeac_plugin_name => $rspmeac_prefixes ) {
			foreach ( (array) $rspmeac_prefixes as $rspmeac_prefix ) {
				$rspmeac_prefix_map[ (string) $rspmeac_prefix ] = (string) $rspmeac_plugin_name;
			}
		}

		// Match longest prefix first.
		uksort(
			$rspmeac_prefix_map,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);

		self::$map = array(
			'exact'  => $rspmeac_exact_map,
			'prefix' => $rspmeac_prefix_map,
		);

		return self::$map;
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
	public static function get_source( $key ) {
		$key = (string) $key;

		if ( array_key_exists( $key, self::$resolved ) ) {
			return self::$resolved[ $key ];
		}

		$rspmeac_map = self::get_map();

		if ( isset( $rspmeac_map['exact'][ $key ] ) ) {
			self::$resolved[ $key ] = $rspmeac_map['exact'][ $key ];
			return self::$resolved[ $key ];
		}

		foreach ( $rspmeac_map['prefix'] as $rspmeac_prefix => $rspmeac_plugin_name ) {
			if ( 0 === strpos( $key, (string) $rspmeac_prefix ) ) {
				self::$resolved[ $key ] = $rspmeac_plugin_name;
				return self::$resolved[ $key ];
			}
		}

		self::$resolved[ $key ] = '';
		return '';
	}

	/**
	 * Resolve sources for a list of meta keys in one pass.
	 *
	 * @param array $meta_keys Meta keys.
	 * @return array<string,string> meta_key => plugin name (empty string if unknown).
	 */
	public static function resolve( $meta_keys ) {
		$rspmeac_sources = array();

		foreach ( $meta_keys as $rspmeac_key ) {
			$rspmeac_sources[ $rspmeac_key ] = self::get_source( $rspmeac_key );
		}

		return $rspmeac_sources;
	}

	/**
	 * Source of a key from a precomputed map, or a fresh lookup.
	 *
	 * @param string $key     Meta key.
	 * @param array  $sources Optional meta_key => plugin map.
	 * @return string Plugin name, or empty string if unknown.
	 */
	public static function from_map( $key, $sources ) {
		return array_key_exists( $key, $sources ) ? $sources[ $key ] : self::get_source( $key );
	}
}
