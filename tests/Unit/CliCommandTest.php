<?php
/**
 * Tests of the WP-CLI command's input checks.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use RSPMEAC_CLI_Command;
use RSPMEAC_Test_CLI_Error;
use WP_CLI;

require_once dirname( __DIR__ ) . '/Stubs/class-wp-cli.php';
require_once RSPMEAC_TESTS_PLUGIN_DIR . 'includes/cli/class-rspmeac-cli-command.php';

/**
 * RSPMEAC_CLI_Command: wrong input stops the command before any read or write.
 *
 * No $wpdb is installed, so a command that got past its checks would fail
 * with a different error than the expected message.
 */
final class CliCommandTest extends TestCase {

	/**
	 * Clears the recorded output.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		WP_CLI::$output  = array();
		WP_CLI::$confirm = true;
	}

	/**
	 * Wrong inputs and the error each one gives.
	 *
	 * @return array
	 */
	public function provide_wrong_inputs() {
		return array(
			'no meta key'           => array( 'delete', array(), array( 'yes' => true ), 'Give at least one meta key.' ),
			'empty meta key'        => array( 'delete', array( '' ), array( 'yes' => true ), 'A meta key is empty or not valid UTF-8.' ),
			'invalid UTF-8 key'     => array( 'delete', array( "bad\xff" ), array( 'yes' => true ), 'A meta key is empty or not valid UTF-8.' ),
			'batch size too large'  => array( 'delete', array( '_a' ), array( 'batch-size' => '5001' ), '--batch-size must be a whole number from 1 to 5000.' ),
			'batch size zero'       => array( 'delete', array( '_a' ), array( 'batch-size' => '0' ), '--batch-size must be a whole number from 1 to 5000.' ),
			'batch size text'       => array( 'overwrite', array( '_a' ), array( 'value' => 'x', 'batch-size' => '10x' ), '--batch-size must be a whole number from 1 to 5000.' ),
			'wrong boolean'         => array( 'delete', array( '_a' ), array( 'dry-run' => 'maybe' ), '--dry-run takes no value, or yes / no.' ),
			'wrong value-only'      => array( 'delete', array( '_a' ), array( 'value-only' => 'perhaps' ), '--value-only takes no value, or yes / no.' ),
			'empty search'          => array( 'replace', array( '_a' ), array( 'search' => '', 'replace' => 'x' ), '--search cannot be empty.' ),
			'invalid UTF-8 value'   => array( 'overwrite', array( '_a' ), array( 'value' => "\xc3" ), '--value is not valid UTF-8 text.' ),
			'unknown list order'    => array( 'list_', array(), array( 'order' => 'up' ), '--order must be one of: asc, desc.' ),
			'unknown list field'    => array( 'list_', array(), array( 'fields' => 'meta_key,password' ), 'Unknown field in --fields. Use: meta_key, source, post_types, count, size_bytes, sample.' ),
			'list page size'        => array( 'list_', array(), array( 'per-page' => '501' ), '--per-page must be a whole number from 1 to 500.' ),
			'list search too long'  => array( 'list_', array(), array( 'search' => str_repeat( 'a', 100 ) ), '--search can be at most 99 characters long.' ),
			'unknown status format' => array( 'status', array(), array( 'format' => 'xml' ), '--format must be one of: table, json, yaml.' ),
		);
	}

	/**
	 * Every wrong input stops with its message, before the services are called.
	 *
	 * @dataProvider provide_wrong_inputs
	 *
	 * @param string $method     Command method.
	 * @param array  $args       Positional arguments.
	 * @param array  $assoc_args Associative arguments.
	 * @param string $message    Expected error.
	 */
	public function test_wrong_input_stops_before_any_work( $method, $args, $assoc_args, $message ) {
		$this->expectException( RSPMEAC_Test_CLI_Error::class );
		$this->expectExceptionMessage( $message );

		( new RSPMEAC_CLI_Command() )->$method( $args, $assoc_args );
	}

	public function test_refresh_takes_at_most_500_keys() {
		$keys = array();
		for ( $i = 0; $i < 501; $i++ ) {
			$keys[] = '_key_' . $i;
		}

		$this->expectException( RSPMEAC_Test_CLI_Error::class );
		$this->expectExceptionMessage( 'Refresh at most 500 meta keys at once.' );

		( new RSPMEAC_CLI_Command() )->refresh( $keys, array() );
	}

	public function test_declined_confirmation_stops_before_any_work() {
		WP_CLI::$confirm = false;

		$this->expectException( RSPMEAC_Test_CLI_Error::class );
		$this->expectExceptionMessage( 'declined' );

		( new RSPMEAC_CLI_Command() )->delete( array( '_a' ), array() );
	}

	public function test_declined_reset_keeps_the_index() {
		WP_CLI::$confirm = false;
		\Brain\Monkey\Functions\expect( 'delete_transient' )->never();

		$this->expectException( RSPMEAC_Test_CLI_Error::class );

		( new RSPMEAC_CLI_Command() )->reset( array(), array() );
	}

	public function test_reset_clears_the_index() {
		\Brain\Monkey\Functions\expect( 'delete_transient' )->once()->with( 'rspmeac_meta_overview' );

		( new RSPMEAC_CLI_Command() )->reset( array(), array( 'yes' => true ) );

		$this->assertSame( array( 'Success: The index is cleared. Run "wp postmeta-eac read" to read the data again.' ), WP_CLI::$output );
	}

	/**
	 * Regression (audit L7): an ESC sequence planted in a custom field must
	 * not reach the terminal.
	 */
	public function test_terminal_text_replaces_control_characters() {
		$this->assertSame( '?[31mred?? tab	ok é', RSPMEAC_CLI_Command::terminal_text( "\x1b[31mred\x07\xc2\x9b tab\tok é" ) );
	}

	public function test_declined_unlock_keeps_the_key() {
		WP_CLI::$confirm = false;

		$this->expectException( RSPMEAC_Test_CLI_Error::class );
		$this->expectExceptionMessage( 'declined' );

		( new RSPMEAC_CLI_Command() )->unlock( array( '_a' ), array() );
	}
}
