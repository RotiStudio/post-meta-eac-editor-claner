<?php
/**
 * Tests of uninstall.php.
 *
 * Each test runs in its own process, because uninstall.php declares a
 * function and runs top-level code.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Functions;

/**
 * Uninstall cleanup.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class UninstallTest extends TestCase {

	/**
	 * Options deleted so far.
	 *
	 * @var string[]
	 */
	private $deleted = array();

	/**
	 * Stubs the WordPress calls of uninstall.php.
	 *
	 * @param array $flags Uninstall flag per site id.
	 * @param bool  $multisite Whether the install is a multisite.
	 * @return void
	 */
	private function run_uninstall( array $flags, $multisite ) {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'post-meta-eac-rotistudio/post-meta-eac-rotistudio.php' );
		}

		$site        = 1;
		$db          = $this->fake_wpdb();
		$db->handler = static function () {
			return array( 'rspmeac_op_abc', '_transient_rspmeac_fcs_def' );
		};

		Functions\when( 'is_multisite' )->justReturn( $multisite );
		Functions\when( 'get_sites' )->justReturn( array_keys( $flags ) );
		Functions\when( 'switch_to_blog' )->alias(
			static function ( $id ) use ( &$site ) {
				$site = $id;
			}
		);
		Functions\when( 'restore_current_blog' )->justReturn( true );
		Functions\when( 'get_option' )->alias(
			static function ( $name, $fallback = false ) use ( &$site, $flags ) {
				return 'rspmeac_delete_data_on_uninstall' === $name ? $flags[ $site ] : $fallback;
			}
		);
		Functions\when( 'delete_option' )->alias(
			function ( $name ) use ( &$site ) {
				$this->deleted[] = $site . ':' . $name;
				return true;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			function ( $name ) use ( &$site ) {
				$this->deleted[] = $site . ':transient:' . $name;
				return true;
			}
		);
		Functions\when( 'delete_metadata' )->alias(
			function ( $type, $id, $key, $value, $all ) use ( &$site ) {
				$this->deleted[] = $site . ':' . $type . ':' . $key . ( $all ? ':all' : '' );
				return true;
			}
		);
		$role = \Mockery::mock();
		$role->shouldReceive( 'remove_cap' )->with( 'manage_post_meta_cleanup' );
		Functions\when( 'get_role' )->justReturn( $role );

		require RSPMEAC_TESTS_PLUGIN_DIR . 'uninstall.php';
	}

	public function test_nothing_is_deleted_when_the_flag_is_off() {
		$this->run_uninstall( array( 1 => 0 ), false );

		$this->assertSame( array(), $this->deleted );
	}

	public function test_everything_is_deleted_when_the_flag_is_on() {
		$this->run_uninstall( array( 1 => 1 ), false );

		$this->assertSame(
			array(
				'1:rspmeac_process_speed',
				'1:rspmeac_items_per_page',
				'1:rspmeac_delete_data_on_uninstall',
				'1:rspmeac_caps_version',
				'1:transient:rspmeac_meta_overview',
				'1:transient:rspmeac_meta_overview_lock',
				'1:rspmeac_op_abc',
				'1:_transient_rspmeac_fcs_def',
				'1:user:wp_rspmeac_backup_notice_dismissed:all',
			),
			$this->deleted
		);
	}

	public function test_multisite_cleans_only_the_sites_with_the_flag() {
		$this->run_uninstall(
			array(
				1 => 0,
				2 => 1,
			),
			true
		);

		$this->assertNotEmpty( $this->deleted );
		foreach ( $this->deleted as $entry ) {
			$this->assertStringStartsWith( '2:', $entry );
		}
	}
}
