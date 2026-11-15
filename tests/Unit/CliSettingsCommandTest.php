<?php
/**
 * Tests of the WP-CLI settings commands.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Functions;
use RSPMEAC_CLI_Settings_Command;
use RSPMEAC_Test_CLI_Error;
use WP_CLI;

require_once dirname( __DIR__ ) . '/Stubs/class-wp-cli.php';
require_once RSPMEAC_TESTS_PLUGIN_DIR . 'includes/cli/class-rspmeac-cli-settings-command.php';

/**
 * RSPMEAC_CLI_Settings_Command.
 */
final class CliSettingsCommandTest extends TestCase {

	/**
	 * Clears the recorded output.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		WP_CLI::$output = array();
	}

	/**
	 * Wrong inputs and the error each one gives.
	 *
	 * @return array
	 */
	public function provide_wrong_values() {
		return array(
			'unknown setting'        => array( array( 'speed', '10' ), 'Unknown setting "speed". Use: process_speed, items_per_page, fluid_width, keep_data.' ),
			'speed not in the list'  => array( array( 'process_speed', '7' ), '"process_speed" must be one of: 1, 5, 10, 20, 50, 100, 500.' ),
			'speed as text'          => array( array( 'process_speed', 'fast' ), '"process_speed" must be one of: 1, 5, 10, 20, 50, 100, 500.' ),
			'items per page too low' => array( array( 'items_per_page', '9' ), '"items_per_page" must be a whole number from 10 to 500.' ),
			'items per page decimal' => array( array( 'items_per_page', '20.5' ), '"items_per_page" must be a whole number from 10 to 500.' ),
			'wrong boolean'          => array( array( 'keep_data', 'maybe' ), '"keep_data" must be true or false (on / off, yes / no, 1 / 0).' ),
			'empty boolean'          => array( array( 'fluid_width', '' ), '"fluid_width" must be true or false (on / off, yes / no, 1 / 0).' ),
		);
	}

	/**
	 * A wrong name or value stops before anything is read or saved.
	 *
	 * @dataProvider provide_wrong_values
	 *
	 * @param array  $args    Positional arguments.
	 * @param string $message Expected error.
	 */
	public function test_wrong_value_saves_nothing( $args, $message ) {
		Functions\expect( 'update_option' )->never();
		Functions\expect( 'get_option' )->never();

		$this->expectException( RSPMEAC_Test_CLI_Error::class );
		$this->expectExceptionMessage( $message );

		( new RSPMEAC_CLI_Settings_Command() )->set( $args, array() );
	}

	public function test_valid_value_is_saved_without_autoload() {
		$this->set_options( array( 'rspmeac_keep_data' => 1 ) );
		Functions\when( 'add_option' )->justReturn( true );
		Functions\expect( 'update_option' )->once()->with( 'rspmeac_keep_data', 0, false )->andReturnUsing(
			function () {
				$this->set_options( array( 'rspmeac_keep_data' => 0 ) );
				return true;
			}
		);

		( new RSPMEAC_CLI_Settings_Command() )->set( array( 'keep_data', 'off' ), array() );

		$this->assertSame( array( 'Success: Updated "keep_data" to false.' ), WP_CLI::$output );
	}

	public function test_unchanged_value_is_not_written() {
		$this->set_options( array( 'rspmeac_process_speed' => 100 ) );
		Functions\expect( 'update_option' )->never();

		( new RSPMEAC_CLI_Settings_Command() )->set( array( 'process_speed', '100' ), array() );

		$this->assertSame( array( 'Success: "process_speed" is already 100.' ), WP_CLI::$output );
	}

	public function test_get_prints_json_types() {
		$this->set_options( array() );

		( new RSPMEAC_CLI_Settings_Command() )->get( array( 'keep_data' ), array( 'format' => 'json' ) );
		( new RSPMEAC_CLI_Settings_Command() )->get( array( 'items_per_page' ), array() );

		$this->assertSame( array( 'true', '40' ), WP_CLI::$output );
	}
}
