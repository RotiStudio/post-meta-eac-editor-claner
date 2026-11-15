<?php
/**
 * Plugin settings: defaults, sanitizers, registration, reading and updating.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin settings.
 *
 * @internal Use RSPMEAC_API::get_settings() / update_settings() from outside the plugin.
 */
final class RSPMEAC_Settings {

	/**
	 * Settings group of the settings form.
	 */
	const GROUP = 'rspmeac_settings_group';

	/**
	 * Allowed batch sizes (posts per batch).
	 */
	const PROCESS_SPEEDS = array( 1, 5, 10, 20, 50, 100, 500 );

	/**
	 * Default batch size.
	 */
	const DEFAULT_PROCESS_SPEED = 50;

	/**
	 * Default number of table rows per page.
	 */
	const DEFAULT_ITEMS_PER_PAGE = 40;

	/**
	 * Smallest allowed number of table rows per page.
	 */
	const MIN_ITEMS_PER_PAGE = 10;

	/**
	 * Largest allowed number of table rows per page.
	 */
	const MAX_ITEMS_PER_PAGE = 500;

	/**
	 * Sanitize the process speed option.
	 *
	 * @param mixed $value Submitted value.
	 * @return int
	 */
	public static function sanitize_process_speed( $value ) {
		// absint() turns an array into 1, which is an allowed batch size.
		$rspmeac_value = is_scalar( $value ) ? absint( $value ) : 0;

		if ( ! in_array( $rspmeac_value, self::PROCESS_SPEEDS, true ) ) {
			return self::DEFAULT_PROCESS_SPEED;
		}

		return $rspmeac_value;
	}

	/**
	 * Sanitize the items-per-page option.
	 *
	 * @param mixed $value Submitted value.
	 * @return int
	 */
	public static function sanitize_items_per_page( $value ) {
		$rspmeac_value = is_scalar( $value ) ? absint( $value ) : 0;

		if ( $rspmeac_value < self::MIN_ITEMS_PER_PAGE || $rspmeac_value > self::MAX_ITEMS_PER_PAGE ) {
			return self::DEFAULT_ITEMS_PER_PAGE;
		}

		return $rspmeac_value;
	}

	/**
	 * Sanitize the full-width option.
	 *
	 * @param mixed $value Submitted value.
	 * @return int 1 or 0.
	 */
	public static function sanitize_fluid_width( $value ) {
		return ! empty( $value ) ? 1 : 0;
	}

	/**
	 * Sanitize the keep-data option.
	 *
	 * @param mixed $value Submitted value.
	 * @return int 1 or 0.
	 */
	public static function sanitize_keep_data( $value ) {
		return ! empty( $value ) ? 1 : 0;
	}

	/**
	 * Move the uninstall setting of version 1.4.0 and older to the keep-data option.
	 *
	 * The old option asked to delete the data (off by default); the new one
	 * asks to keep it (on by default), so the value is inverted.
	 *
	 * @return void
	 */
	public static function migrate_keep_data() {
		$rspmeac_old = get_option( 'rspmeac_delete_data_on_uninstall', null );

		if ( null === $rspmeac_old ) {
			return;
		}

		if ( false === get_option( 'rspmeac_keep_data', false ) ) {
			add_option( 'rspmeac_keep_data', empty( $rspmeac_old ) ? 1 : 0, '', false );
		}
		delete_option( 'rspmeac_delete_data_on_uninstall' );
	}

	/**
	 * Register plugin settings via the WordPress Settings API.
	 *
	 * The registered sanitizers run on every update_option() of these
	 * options. The rows are created without autoload by add_defaults()
	 * (update() calls it first), so updates keep that flag.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			'rspmeac_process_speed',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_process_speed' ),
				'default'           => self::DEFAULT_PROCESS_SPEED,
				'show_in_rest'      => false,
			)
		);

		register_setting(
			self::GROUP,
			'rspmeac_items_per_page',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_items_per_page' ),
				'default'           => self::DEFAULT_ITEMS_PER_PAGE,
				'show_in_rest'      => false,
			)
		);

		register_setting(
			self::GROUP,
			'rspmeac_fluid_width',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_fluid_width' ),
				'default'           => 0,
				'show_in_rest'      => false,
			)
		);

		register_setting(
			self::GROUP,
			'rspmeac_keep_data',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_keep_data' ),
				'default'           => 1,
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Create the plugin options without autoload when they do not exist yet.
	 *
	 * The options are only read on the plugin's admin pages, so they stay off
	 * the front-end autoload list. add_option() does nothing for an existing
	 * option, and update_option() keeps the stored autoload flag.
	 *
	 * @return void
	 */
	public static function add_defaults() {
		// The uninstall choice of 1.4.0 is carried over first, so the default
		// below never replaces it (activation, upgrade and saves all come here).
		self::migrate_keep_data();

		add_option( 'rspmeac_process_speed', self::DEFAULT_PROCESS_SPEED, '', false );
		add_option( 'rspmeac_items_per_page', self::DEFAULT_ITEMS_PER_PAGE, '', false );
		add_option( 'rspmeac_keep_data', 1, '', false );
		add_option( 'rspmeac_fluid_width', 0, '', false );
	}

	/**
	 * Read the settings, sanitized.
	 *
	 * A stored value that is invalid falls back to the default.
	 *
	 * @return array{process_speed: int, items_per_page: int, keep_data: bool, fluid_width: bool}
	 */
	public static function get() {
		return array(
			'process_speed'  => self::sanitize_process_speed( get_option( 'rspmeac_process_speed', self::DEFAULT_PROCESS_SPEED ) ),
			'items_per_page' => self::sanitize_items_per_page( get_option( 'rspmeac_items_per_page', self::DEFAULT_ITEMS_PER_PAGE ) ),
			'keep_data'      => (bool) self::sanitize_keep_data( get_option( 'rspmeac_keep_data', 1 ) ),
			'fluid_width'    => (bool) self::sanitize_fluid_width( get_option( 'rspmeac_fluid_width', 0 ) ),
		);
	}

	/**
	 * Update the given settings. Unknown keys are ignored.
	 *
	 * The option rows are created first without autoload, and every write
	 * passes autoload false explicitly: without it, update_option() turns the
	 * row to "auto". The registered sanitizers run on save.
	 *
	 * @param array $changes Settings to change: process_speed, items_per_page, keep_data, fluid_width.
	 * @return array{process_speed: int, items_per_page: int, keep_data: bool, fluid_width: bool} Settings after the update.
	 */
	public static function update( array $changes ) {
		self::add_defaults();

		if ( array_key_exists( 'process_speed', $changes ) ) {
			update_option( 'rspmeac_process_speed', self::sanitize_process_speed( $changes['process_speed'] ), false );
		}

		if ( array_key_exists( 'items_per_page', $changes ) ) {
			update_option( 'rspmeac_items_per_page', self::sanitize_items_per_page( $changes['items_per_page'] ), false );
		}

		if ( array_key_exists( 'keep_data', $changes ) ) {
			update_option( 'rspmeac_keep_data', self::sanitize_keep_data( $changes['keep_data'] ), false );
		}

		if ( array_key_exists( 'fluid_width', $changes ) ) {
			update_option( 'rspmeac_fluid_width', self::sanitize_fluid_width( $changes['fluid_width'] ), false );
		}

		return self::get();
	}

	/**
	 * Batch size for operations: the setting, clamped to 1..500.
	 *
	 * @return int
	 */
	public static function get_batch_size() {
		$rspmeac_limit = absint( get_option( 'rspmeac_process_speed', self::DEFAULT_PROCESS_SPEED ) );
		if ( 0 === $rspmeac_limit ) {
			$rspmeac_limit = self::DEFAULT_PROCESS_SPEED;
		}

		return min( $rspmeac_limit, 500 );
	}
}
