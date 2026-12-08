<?php
/**
 * Safe unserialize and the serialization-aware search & replace walker.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search & replace inside meta values without breaking serialized data.
 *
 * @internal
 */
final class RSPMEAC_Value_Replacer {

	/**
	 * Maximum nesting depth processed by the walker.
	 */
	const MAX_DEPTH = 32;

	/**
	 * Maximum nodes visited during one walk.
	 */
	const MAX_NODES = 10000;

	/**
	 * Maximum bytes processed during one walk.
	 */
	const MAX_BYTES = 10485760;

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
	public static function unserialize( $raw ) {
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
	 * Apply search & replace on an unserialized value.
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
	 *  - the nesting depth, node or byte limit is exceeded.
	 *
	 * @param mixed  $value           Any value (string, array, scalar).
	 * @param string $search          Text to search for.
	 * @param string $replace         Replacement text.
	 * @param bool   $replace_in_keys When true, string array keys are replaced too.
	 * @return array{ok: bool, changed: bool, value: mixed} Result descriptor.
	 */
	public static function replace( $value, $search, $replace, $replace_in_keys ) {
		$rspmeac_context = array(
			'nodes' => 0,
			'bytes' => 0,
		);

		return self::walk( $value, $search, $replace, $replace_in_keys, 0, $rspmeac_context );
	}

	/**
	 * Recursive step of replace().
	 *
	 * @param mixed  $value           Any value (string, array, scalar).
	 * @param string $search          Text to search for.
	 * @param string $replace         Replacement text.
	 * @param bool   $replace_in_keys When true, string array keys are replaced too.
	 * @param int    $depth           Current recursion depth.
	 * @param array  $context         Walk context shared by reference across the
	 *                                whole recursion (nodes, bytes), so the node
	 *                                and byte limits apply to the entire value.
	 * @return array{ok: bool, changed: bool, value: mixed} Result descriptor.
	 */
	private static function walk( $value, $search, $replace, $replace_in_keys, $depth, &$context ) {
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
		if ( $context['nodes'] > self::MAX_NODES ) {
			return $rspmeac_skip_row;
		}

		// Depth guard against self-referencing (R:) serialized structures.
		if ( $depth > self::MAX_DEPTH ) {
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

				$rspmeac_child = self::walk( $rspmeac_v, $search, $replace, $replace_in_keys, $depth + 1, $context );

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
			if ( $context['bytes'] > self::MAX_BYTES ) {
				return $rspmeac_skip_row;
			}

			if ( is_serialized( $value ) ) {
				$rspmeac_inner = self::unserialize( $value );

				if ( ! $rspmeac_inner['ok'] ) {
					// Corrupt or unreadable serialized payload: leave it untouched.
					return $rspmeac_skip_row;
				}

				$rspmeac_child = self::walk( $rspmeac_inner['value'], $search, $replace, $replace_in_keys, $depth + 1, $context );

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
}
