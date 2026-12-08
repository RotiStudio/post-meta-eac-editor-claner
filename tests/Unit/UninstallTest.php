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
	 * Stubs the WordPress calls of uninstall.php and runs it.
	 *
	 * @param array $options   Options per site id: name => value.
	 * @param bool  $multisite Whether the install is a multisite.
	 * @return void
	 */
	private function run_uninstall( array $options, $multisite ) {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'post-meta-eac-rotistudio/post-meta-eac-rotistudio.php' );
		}

		$site        = 1;
		$db          = $this->fake_wpdb();
		$db->handler = static function () {
			return array( 'rspmeac_op_abc', '_transient_rspmeac_fcs_def' );
		};

		Functions\when( 'is_multisite' )->justReturn( $multisite );
		Functions\when( 'get_sites' )->justReturn( array_keys( $options ) );
		Functions\when( 'switch_to_blog' )->alias(
			static function ( $id ) use ( &$site ) {
				$site = $id;
			}
		);
		Functions\when( 'restore_current_blog' )->justReturn( true );
		Functions\when( 'get_option' )->alias(
			static function ( $name, $fallback = false ) use ( &$site, $options ) {
				return array_key_exists( $name, $options[ $site ] ) ? $options[ $site ][ $name ] : $fallback;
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
		$roles = array();
		foreach ( array( 'administrator' => true, 'editor' => true, 'subscriber' => false ) as $rspmeac_name => $rspmeac_has ) {
			$role = \Mockery::mock();
			$role->shouldReceive( 'has_cap' )->with( 'manage_post_meta_cleanup' )->andReturn( $rspmeac_has );
			$role->shouldReceive( 'remove_cap' )->with( 'manage_post_meta_cleanup' )->andReturnUsing(
				function () use ( &$site, $rspmeac_name ) {
					$this->deleted[] = $site . ':cap:' . $rspmeac_name;
				}
			);
			$roles[ $rspmeac_name ] = $role;
		}
		Functions\when( 'wp_roles' )->justReturn( (object) array( 'role_objects' => $roles ) );

		require RSPMEAC_TESTS_PLUGIN_DIR . 'uninstall.php';
	}

	/**
	 * What is always removed.
	 *
	 * @param int $site Site id.
	 * @return string[]
	 */
	private function temporary( $site ) {
		return array(
			$site . ':transient:rspmeac_meta_overview',
			$site . ':transient:rspmeac_meta_overview_lock',
			$site . ':rspmeac_op_abc',
			$site . ':_transient_rspmeac_fcs_def',
		);
	}

	public function test_keep_data_removes_only_temporary_data() {
		$this->run_uninstall( array( 1 => array( 'rspmeac_keep_data' => '1' ) ), false );

		$this->assertSame( $this->temporary( 1 ), $this->deleted );
	}

	public function test_keep_data_is_the_default() {
		$this->run_uninstall( array( 1 => array() ), false );

		$this->assertSame( $this->temporary( 1 ), $this->deleted );
	}

	public function test_everything_is_removed_when_keep_data_is_off() {
		$this->run_uninstall( array( 1 => array( 'rspmeac_keep_data' => '0' ) ), false );

		$this->assertSame(
			array_merge(
				$this->temporary( 1 ),
				array(
					'1:rspmeac_process_speed',
					'1:rspmeac_items_per_page',
					'1:rspmeac_keep_data',
					'1:rspmeac_fluid_width',
					'1:rspmeac_delete_data_on_uninstall',
					'1:rspmeac_caps_version',
					'1:user:wp_rspmeac_backup_notice_dismissed:all',
					'1:cap:administrator',
					'1:cap:editor',
				)
			),
			$this->deleted
		);
	}

	public function test_old_delete_setting_of_a_site_not_yet_updated_is_respected() {
		$this->run_uninstall( array( 1 => array( 'rspmeac_delete_data_on_uninstall' => '1' ) ), false );

		$this->assertContains( '1:rspmeac_process_speed', $this->deleted );
	}

	public function test_multisite_decides_per_site() {
		$this->run_uninstall(
			array(
				1 => array( 'rspmeac_keep_data' => '1' ),
				2 => array( 'rspmeac_keep_data' => '0' ),
			),
			true
		);

		$this->assertNotContains( '1:rspmeac_process_speed', $this->deleted );
		$this->assertContains( '2:rspmeac_process_speed', $this->deleted );
		$this->assertContains( '1:rspmeac_op_abc', $this->deleted );
	}
}
