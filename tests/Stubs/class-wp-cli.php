<?php
/**
 * Minimal WP-CLI stand-ins for the command tests.
 *
 * WP_CLI::error() throws, so a test can check that a command stops before
 * it reads or writes anything.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace {
	/**
	 * Thrown by the WP_CLI::error() stand-in.
	 */
	class RSPMEAC_Test_CLI_Error extends \Exception {}

	/**
	 * WP_CLI stand-in that records the output.
	 */
	class WP_CLI {

		/**
		 * Printed lines.
		 *
		 * @var string[]
		 */
		public static $output = array();

		/**
		 * Answer of confirm(): true goes on, false stops like a "no".
		 *
		 * @var bool
		 */
		public static $confirm = true;

		public static function error( $message ) {
			throw new RSPMEAC_Test_CLI_Error( $message );
		}

		public static function confirm( $question, $assoc_args = array() ) {
			if ( empty( $assoc_args['yes'] ) && ! self::$confirm ) {
				throw new RSPMEAC_Test_CLI_Error( 'declined' );
			}
		}

		public static function success( $message ) {
			self::$output[] = 'Success: ' . $message;
		}

		public static function line( $message = '' ) {
			self::$output[] = $message;
		}

		public static function log( $message ) {
			self::$output[] = $message;
		}

		public static function debug( $message, $group = false ) {}

		public static function warning( $message ) {
			self::$output[] = 'Warning: ' . $message;
		}
	}
}

namespace WP_CLI\Utils {
	function get_flag_value( $assoc_args, $flag, $default_value = null ) {
		return isset( $assoc_args[ $flag ] ) ? $assoc_args[ $flag ] : $default_value;
	}

	function format_items( $format, $items, $fields ) {
		\WP_CLI::$output[] = wp_json_encode( array( $format, $items, $fields ) );
	}
}
