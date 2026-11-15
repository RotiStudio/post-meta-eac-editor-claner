<?php
/**
 * Tests of the settings sanitizers, reading and updating.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Functions;
use RSPMEAC_Settings;

/**
 * RSPMEAC_Settings.
 */
final class SettingsTest extends TestCase {

	/**
	 * Process speed inputs.
	 *
	 * @return array
	 */
	public function provide_process_speeds() {
		return array(
			'allowed 1'       => array( 1, 1 ),
			'allowed string'  => array( '500', 500 ),
			'not in the list' => array( 7, 50 ),
			'negative'        => array( -5, 5 ),
			'text'            => array( 'fast', 50 ),
			'array'           => array( array( 10 ), 50 ),
		);
	}

	/**
	 * Only the listed batch sizes are kept.
	 *
	 * @dataProvider provide_process_speeds
	 *
	 * @param mixed $input    Input.
	 * @param int   $expected Expected value.
	 */
	public function test_process_speed_is_sanitized( $input, $expected ) {
		$this->assertSame( $expected, RSPMEAC_Settings::sanitize_process_speed( $input ) );
	}

	/**
	 * Items-per-page inputs.
	 *
	 * @return array
	 */
	public function provide_items_per_page() {
		return array(
			'lower bound' => array( 10, 10 ),
			'upper bound' => array( '500', 500 ),
			'too small'   => array( 9, 40 ),
			'too large'   => array( 501, 40 ),
			'text'        => array( 'many', 40 ),
		);
	}

	/**
	 * Items per page stay between 10 and 500.
	 *
	 * @dataProvider provide_items_per_page
	 *
	 * @param mixed $input    Input.
	 * @param int   $expected Expected value.
	 */
	public function test_items_per_page_is_sanitized( $input, $expected ) {
		$this->assertSame( $expected, RSPMEAC_Settings::sanitize_items_per_page( $input ) );
	}

	public function test_keep_data_flag_is_one_or_zero() {
		$this->assertSame( 1, RSPMEAC_Settings::sanitize_keep_data( 'on' ) );
		$this->assertSame( 0, RSPMEAC_Settings::sanitize_keep_data( '' ) );
	}

	/**
	 * Old uninstall settings and the keep-data value they become.
	 *
	 * @return array
	 */
	public function provide_migrations() {
		return array(
			'delete was off (default)' => array( '0', 1 ),
			'delete was on'            => array( '1', 0 ),
		);
	}

	/**
	 * The old "delete data" option turns into the inverted "keep data" option.
	 *
	 * @dataProvider provide_migrations
	 *
	 * @param string $old  Old option value.
	 * @param int    $keep Expected keep-data value.
	 */
	public function test_old_uninstall_setting_is_migrated( $old, $keep ) {
		$this->set_options( array( 'rspmeac_delete_data_on_uninstall' => $old ) );
		Functions\expect( 'add_option' )->once()->with( 'rspmeac_keep_data', $keep, '', false );
		Functions\expect( 'delete_option' )->once()->with( 'rspmeac_delete_data_on_uninstall' );

		RSPMEAC_Settings::migrate_keep_data();
	}

	public function test_migration_does_nothing_without_the_old_option() {
		$this->set_options( array() );
		Functions\expect( 'add_option' )->never();
		Functions\expect( 'delete_option' )->never();

		RSPMEAC_Settings::migrate_keep_data();
	}

	public function test_corrupted_stored_settings_fall_back_to_the_defaults() {
		$this->set_options(
			array(
				'rspmeac_process_speed'  => 'broken',
				'rspmeac_items_per_page' => array( 'x' ),
				'rspmeac_keep_data'      => '0',
				'rspmeac_fluid_width'    => array( 'x' ),
			)
		);

		$this->assertSame(
			array(
				'process_speed'  => 50,
				'items_per_page' => 40,
				'keep_data'      => false,
				'fluid_width'    => true,
			),
			RSPMEAC_Settings::get()
		);
	}

	public function test_defaults_are_added_without_autoload() {
		$this->set_options( array() );
		Functions\expect( 'add_option' )->times( 4 )->with( \Mockery::type( 'string' ), \Mockery::any(), '', false );

		RSPMEAC_Settings::add_defaults();
	}

	public function test_defaults_never_replace_the_old_delete_choice() {
		// Activation of 2.0.0 or a save before the upgrade routine ran: the
		// old "delete data" choice becomes keep_data 0 before the default 1.
		$options = array( 'rspmeac_delete_data_on_uninstall' => '1' );
		Functions\when( 'get_option' )->alias(
			static function ( $name, $fallback = false ) use ( &$options ) {
				return array_key_exists( $name, $options ) ? $options[ $name ] : $fallback;
			}
		);
		Functions\when( 'add_option' )->alias(
			static function ( $name, $value ) use ( &$options ) {
				if ( ! array_key_exists( $name, $options ) ) {
					$options[ $name ] = $value;
				}
				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			static function ( $name ) use ( &$options ) {
				unset( $options[ $name ] );
				return true;
			}
		);

		RSPMEAC_Settings::add_defaults();

		$this->assertSame( 0, $options['rspmeac_keep_data'] );
		$this->assertArrayNotHasKey( 'rspmeac_delete_data_on_uninstall', $options );
	}

	/**
	 * Known keys only, sanitized, and always with autoload false: without it
	 * update_option() switches the row to "auto" (regression).
	 */
	public function test_update_writes_only_known_keys_with_sanitized_values() {
		Functions\when( 'add_option' )->justReturn( true );
		$this->set_options( array() );
		Functions\expect( 'update_option' )->once()->with( 'rspmeac_process_speed', 50, false );
		Functions\expect( 'update_option' )->once()->with( 'rspmeac_keep_data', 0, false );

		RSPMEAC_Settings::update(
			array(
				'process_speed' => 999,
				'keep_data'     => false,
				'unknown'       => 'x',
			)
		);
	}

	public function test_batch_size_is_capped_at_500() {
		$this->set_options( array( 'rspmeac_process_speed' => 5000 ) );

		$this->assertSame( 500, RSPMEAC_Settings::get_batch_size() );
	}

	public function test_settings_are_registered_with_their_sanitizers() {
		Functions\expect( 'register_setting' )->times( 4 )->with(
			RSPMEAC_Settings::GROUP,
			\Mockery::type( 'string' ),
			\Mockery::on(
				static function ( $args ) {
					return is_callable( $args['sanitize_callback'] ) && false === $args['show_in_rest'];
				}
			)
		);

		RSPMEAC_Settings::register();
	}
}
