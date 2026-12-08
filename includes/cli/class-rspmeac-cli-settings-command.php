<?php
/**
 * WP-CLI commands: wp postmeta-eac settings.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows and changes the plugin settings (the Settings tab of the admin screen).
 *
 * ## EXAMPLES
 *
 *     # Show every setting.
 *     $ wp postmeta-eac settings list
 *
 *     # Process 100 posts per batch.
 *     $ wp postmeta-eac settings set process_speed 100
 *     Success: Updated "process_speed" to 100.
 */
class RSPMEAC_CLI_Settings_Command {

	/**
	 * Settings with their label on the Settings tab.
	 */
	const LABELS = array(
		'process_speed'  => 'Process speed',
		'items_per_page' => 'Items per page',
		'fluid_width'    => 'Full width',
		'keep_data'      => 'Keep settings and data when the plugin is deleted',
	);

	/**
	 * Lists the settings with their values and allowed values.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp postmeta-eac settings list
	 *     +----------------+-------+--------------------------------+---------------------------------------------------+
	 *     | name           | value | allowed                        | label                                             |
	 *     +----------------+-------+--------------------------------+---------------------------------------------------+
	 *     | process_speed  | 50    | 1, 5, 10, 20, 50, 100, 500     | Process speed                                     |
	 *     | items_per_page | 40    | 10-500                         | Items per page                                    |
	 *     | fluid_width    | false | true, false                    | Full width                                        |
	 *     | keep_data      | true  | true, false                    | Keep settings and data when the plugin is deleted |
	 *     +----------------+-------+--------------------------------+---------------------------------------------------+
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function list_( $args, $assoc_args ) {
		$rspmeac_format   = self::format( $assoc_args, array( 'table', 'csv', 'json', 'yaml' ), 'table' );
		$rspmeac_settings = RSPMEAC_API::get_settings();
		$rspmeac_items    = array();

		foreach ( self::LABELS as $rspmeac_name => $rspmeac_label ) {
			$rspmeac_value   = $rspmeac_settings[ $rspmeac_name ];
			$rspmeac_items[] = array(
				'name'    => $rspmeac_name,
				// Machine formats keep the types; the table shows true / false.
				'value'   => in_array( $rspmeac_format, array( 'json', 'yaml' ), true ) ? $rspmeac_value : self::text( $rspmeac_value ),
				'allowed' => self::allowed( $rspmeac_name ),
				'label'   => $rspmeac_label,
			);
		}

		WP_CLI\Utils\format_items( $rspmeac_format, $rspmeac_items, array( 'name', 'value', 'allowed', 'label' ) );
	}

	/**
	 * Prints the value of one setting.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : Setting name: process_speed, items_per_page, fluid_width or keep_data.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: plain
	 * options:
	 *   - plain
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp postmeta-eac settings get process_speed
	 *     50
	 *
	 *     $ wp postmeta-eac settings get keep_data --format=json
	 *     true
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function get( $args, $assoc_args ) {
		$rspmeac_format   = self::format( $assoc_args, array( 'plain', 'json' ), 'plain' );
		$rspmeac_name     = self::name( $args );
		$rspmeac_settings = RSPMEAC_API::get_settings();
		$rspmeac_value    = $rspmeac_settings[ $rspmeac_name ];

		WP_CLI::line( 'json' === $rspmeac_format ? wp_json_encode( $rspmeac_value ) : self::text( $rspmeac_value ) );
	}

	/**
	 * Changes one setting.
	 *
	 * The value is checked strictly: a value that is not allowed stops the
	 * command and nothing is saved.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : Setting name: process_speed, items_per_page, fluid_width or keep_data.
	 *
	 * <value>
	 * : New value. process_speed: 1, 5, 10, 20, 50, 100 or 500 (posts per
	 * batch). items_per_page: 10 to 500. fluid_width, keep_data: true / false
	 * (also on / off, yes / no, 1 / 0).
	 *
	 * ## EXAMPLES
	 *
	 *     # Process 100 posts per batch.
	 *     $ wp postmeta-eac settings set process_speed 100
	 *     Success: Updated "process_speed" to 100.
	 *
	 *     # Remove everything the plugin stored when it is deleted.
	 *     $ wp postmeta-eac settings set keep_data off
	 *     Success: Updated "keep_data" to false.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function set( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI calls every subcommand with both arguments.
		$rspmeac_name  = self::name( $args );
		$rspmeac_value = self::value( $rspmeac_name, isset( $args[1] ) ? (string) $args[1] : '' );
		$rspmeac_old   = RSPMEAC_API::get_settings();

		if ( $rspmeac_old[ $rspmeac_name ] === $rspmeac_value ) {
			WP_CLI::success( sprintf( '"%s" is already %s.', $rspmeac_name, self::text( $rspmeac_value ) ) );
			return;
		}

		$rspmeac_new = RSPMEAC_API::update_settings( array( $rspmeac_name => $rspmeac_value ) );

		if ( $rspmeac_new[ $rspmeac_name ] !== $rspmeac_value ) {
			WP_CLI::error( sprintf( '"%s" could not be saved.', $rspmeac_name ) );
		}

		WP_CLI::success( sprintf( 'Updated "%s" to %s.', $rspmeac_name, self::text( $rspmeac_value ) ) );
	}

	/**
	 * Setting name from the first positional argument, checked.
	 *
	 * @param array $args Positional arguments.
	 * @return string
	 */
	private static function name( $args ) {
		$rspmeac_name = isset( $args[0] ) ? (string) $args[0] : '';

		if ( ! isset( self::LABELS[ $rspmeac_name ] ) ) {
			WP_CLI::error( sprintf( 'Unknown setting "%s". Use: %s.', $rspmeac_name, implode( ', ', array_keys( self::LABELS ) ) ) );
		}

		return $rspmeac_name;
	}

	/**
	 * New value of a setting, checked strictly and typed like get_settings().
	 *
	 * @param string $name Setting name.
	 * @param string $raw  Value from the command line.
	 * @return int|bool
	 */
	private static function value( $name, $raw ) {
		if ( 'keep_data' === $name || 'fluid_width' === $name ) {
			$rspmeac_bool = filter_var( $raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			if ( null === $rspmeac_bool || '' === $raw ) {
				WP_CLI::error( sprintf( '"%s" must be true or false (on / off, yes / no, 1 / 0).', $name ) );
			}
			return $rspmeac_bool;
		}

		if ( 'items_per_page' === $name ) {
			$rspmeac_int = filter_var(
				$raw,
				FILTER_VALIDATE_INT,
				array(
					'options' => array(
						'min_range' => RSPMEAC_Settings::MIN_ITEMS_PER_PAGE,
						'max_range' => RSPMEAC_Settings::MAX_ITEMS_PER_PAGE,
					),
				)
			);
			if ( false === $rspmeac_int ) {
				WP_CLI::error( sprintf( '"items_per_page" must be a whole number from %d to %d.', RSPMEAC_Settings::MIN_ITEMS_PER_PAGE, RSPMEAC_Settings::MAX_ITEMS_PER_PAGE ) );
			}
			return $rspmeac_int;
		}

		$rspmeac_int = filter_var( $raw, FILTER_VALIDATE_INT );
		if ( false === $rspmeac_int || ! in_array( $rspmeac_int, RSPMEAC_Settings::PROCESS_SPEEDS, true ) ) {
			WP_CLI::error( sprintf( '"process_speed" must be one of: %s.', implode( ', ', RSPMEAC_Settings::PROCESS_SPEEDS ) ) );
		}

		return $rspmeac_int;
	}

	/**
	 * Allowed values of a setting, for the list.
	 *
	 * @param string $name Setting name.
	 * @return string
	 */
	private static function allowed( $name ) {
		if ( 'process_speed' === $name ) {
			return implode( ', ', RSPMEAC_Settings::PROCESS_SPEEDS );
		}

		if ( 'items_per_page' === $name ) {
			return RSPMEAC_Settings::MIN_ITEMS_PER_PAGE . '-' . RSPMEAC_Settings::MAX_ITEMS_PER_PAGE;
		}

		return 'true, false';
	}

	/**
	 * A value as text: true / false for the switches.
	 *
	 * @param int|bool $value Value.
	 * @return string
	 */
	private static function text( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		return (string) $value;
	}

	/**
	 * The --format option, checked.
	 *
	 * @param array  $assoc_args Associative arguments.
	 * @param array  $allowed    Allowed formats.
	 * @param string $fallback   Default format.
	 * @return string
	 */
	private static function format( $assoc_args, array $allowed, $fallback ) {
		$rspmeac_format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : $fallback;

		if ( ! is_string( $rspmeac_format ) || ! in_array( $rspmeac_format, $allowed, true ) ) {
			WP_CLI::error( sprintf( '--format must be one of: %s.', implode( ', ', $allowed ) ) );
		}

		return $rspmeac_format;
	}
}
