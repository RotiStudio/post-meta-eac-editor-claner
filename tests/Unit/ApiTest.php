<?php
/**
 * Tests of the public API facade and the operation counts.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Functions;
use RSPMEAC_API;
use RSPMEAC_Lock;
use RSPMEAC_Operation;

/**
 * RSPMEAC_API and RSPMEAC_Operation counts.
 */
final class ApiTest extends TestCase {

	public function test_query_without_overview_is_an_error() {
		Functions\when( 'get_transient' )->justReturn( false );

		$result = RSPMEAC_API::query_meta_keys( array() );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'rspmeac_overview_missing', $result->get_error_code() );
	}

	public function test_rebuild_while_another_runs_is_an_error() {
		$db                                          = $this->fake_wpdb();
		$db->option_rows[ RSPMEAC_Lock::OVERVIEW ] = time() . ':running00000';
		Functions\when( 'wp_generate_password' )->justReturn( 'abcdefghijkl' );

		$result = RSPMEAC_API::rebuild_overview();

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'rspmeac_rebuild_running', $result->get_error_code() );
	}

	public function test_count_rejects_an_unknown_action() {
		$this->assertSame( 'rspmeac_invalid_action', RSPMEAC_API::count_operation( 'drop', array( 'k' ) )->get_error_code() );
	}

	public function test_count_skips_invalid_and_duplicate_keys() {
		$db          = $this->fake_wpdb();
		$db->handler = static function ( $method, $sql ) {
			return false !== strpos( $sql, "'a'" ) ? '3' : '4';
		};

		$this->assertSame(
			array(
				'totals' => array(
					array(
						'meta_key' => 'a',
						'total'    => 3,
					),
					array(
						'meta_key' => 'b',
						'total'    => 4,
					),
				),
				'total'  => 7,
			),
			RSPMEAC_API::count_operation( 'delete', array( 'a', 'b', 'a', array( 'x' ), "\xC3\x28" ) )
		);
	}

	public function test_value_only_delete_counts_only_non_empty_values() {
		$db          = $this->fake_wpdb();
		$queries     = array();
		$db->handler = static function ( $method, $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return '1';
		};

		RSPMEAC_Operation::count_posts( 'k', 'delete_value' );
		RSPMEAC_Operation::count_posts( 'k', 'delete' );

		$this->assertStringContainsString( "pm.meta_value != ''", $queries[0] );
		$this->assertStringNotContainsString( "pm.meta_value != ''", $queries[1] );
	}

	public function test_checkpoint_is_stored_without_autoload_and_expires() {
		Functions\expect( 'update_option' )->once()->with(
			'rspmeac_op_x',
			\Mockery::on(
				static function ( $state ) {
					return 'op12345678' === $state['op_id'] && $state['expires'] > time() && $state['expires'] <= time() + 300;
				}
			),
			false
		);

		RSPMEAC_Operation::save_checkpoint( 'rspmeac_op_x', 'op12345678', 1, 'f', 10, 20, 5 );
	}

	public function test_suggest_returns_matching_keys_in_natural_order() {
		Functions\when( 'get_transient' )->justReturn(
			array(
				'meta_keys'   => array( 'key10', 'key2', 'other', 'KEY1' ),
				'post_types'  => array(),
				'post_counts' => array(),
				'sizes'       => array(),
				'sources'     => array(),
			)
		);

		$this->assertSame( array( 'KEY1', 'key2' ), RSPMEAC_API::suggest_meta_keys( 'key', 2 ) );
	}
}
