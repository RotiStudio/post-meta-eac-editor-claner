<?php
/**
 * WordPress functions the main plugin file calls while it loads.
 *
 * Add the plugin's own load-time calls here; functions used inside hooks are
 * stubbed per test with Brain Monkey instead.
 *
 * @package PostMetaEAC_RotiStudio
 */

/**
 * Stub of plugin_dir_path().
 *
 * @param string $file Plugin file.
 * @return string Directory path with a trailing slash.
 */
function plugin_dir_path( $file ) {
	return dirname( $file ) . '/';
}

/**
 * Stub of plugin_dir_url().
 *
 * @param string $file Plugin file.
 * @return string Directory URL with a trailing slash.
 */
function plugin_dir_url( $file ) {
	return RSPMEAC_TESTS_PLUGIN_URL;
}

/**
 * Stub of plugin_basename().
 *
 * @param string $file Plugin file.
 * @return string Folder and file name.
 */
function plugin_basename( $file ) {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

/**
 * Stub of register_activation_hook().
 *
 * @param string   $file     Plugin file.
 * @param callable $callback Activation callback.
 * @return void
 */
function register_activation_hook( $file, $callback ) {
}

/**
 * Stub of register_deactivation_hook().
 *
 * @param string   $file     Plugin file.
 * @param callable $callback Deactivation callback.
 * @return void
 */
function register_deactivation_hook( $file, $callback ) {
}

/**
 * Stub of is_admin(): the tests run outside the admin, so the admin files are not loaded by the main file.
 *
 * @return bool
 */
function is_admin() {
	return false;
}

/**
 * Copy of core is_serialized() (PHP 7.4 compatible), used by the value walker.
 *
 * @param mixed $data   Value to check.
 * @param bool  $strict Whether to be strict about the end of the string.
 * @return bool
 */
function is_serialized( $data, $strict = true ) {
	if ( ! is_string( $data ) ) {
		return false;
	}
	$data = trim( $data );
	if ( 'N;' === $data ) {
		return true;
	}
	if ( strlen( $data ) < 4 ) {
		return false;
	}
	if ( ':' !== $data[1] ) {
		return false;
	}
	if ( $strict ) {
		$lastc = substr( $data, -1 );
		if ( ';' !== $lastc && '}' !== $lastc ) {
			return false;
		}
	} else {
		$semicolon = strpos( $data, ';' );
		$brace     = strpos( $data, '}' );
		if ( false === $semicolon && false === $brace ) {
			return false;
		}
		if ( false !== $semicolon && $semicolon < 3 ) {
			return false;
		}
		if ( false !== $brace && $brace < 4 ) {
			return false;
		}
	}
	$token = $data[0];
	switch ( $token ) {
		case 's':
			if ( $strict ) {
				if ( '"' !== substr( $data, -2, 1 ) ) {
					return false;
				}
			} elseif ( false === strpos( $data, '"' ) ) {
				return false;
			}
			// Or else fall through.
		case 'a':
		case 'O':
		case 'E':
			return (bool) preg_match( "/^{$token}:[0-9]+:/s", $data );
		case 'b':
		case 'i':
		case 'd':
			$end = $strict ? '$' : '';
			return (bool) preg_match( "/^{$token}:[0-9.E+-]+;$end/", $data );
	}
	return false;
}

/**
 * Stub of wp_unslash().
 *
 * @param mixed $value Value.
 * @return mixed
 */
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/**
 * Stub of wp_check_invalid_utf8(): invalid UTF-8 gives an empty string.
 *
 * @param string $text Text.
 * @return string
 */
function wp_check_invalid_utf8( $text ) {
	$text = (string) $text;

	return ( '' === $text || preg_match( '//u', $text ) ) ? $text : '';
}

/**
 * Copy of the core wp_strip_all_tags() logic.
 *
 * @param string $text Text.
 * @return string
 */
function wp_strip_all_tags( $text ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );

	return trim( strip_tags( $text ) );
}

/**
 * Stub of number_format_i18n() with English separators.
 *
 * @param float $number   Number.
 * @param int   $decimals Decimals.
 * @return string
 */
function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, (int) $decimals );
}
