<?php
/**
 * Tests of the atomic option locks and the cleanup of expired rows.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Functions;
use RSPMEAC_Lock;

/**
 * RSPMEAC_Lock.
 */
final class LockTest extends TestCase {

	/**
	 * Fake database.
	 *
	 * @var \RotiStudio\PostMetaEacRotistudio\Tests\Stubs\Fake_Wpdb
	 */
	private $db;

	/**
	 * Installs the fake database and the token generator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->db = $this->fake_wpdb();
		Functions\when( 'wp_generate_password' )->justReturn( 'abcdefghijkl' );
	}

	public function test_a_free_lock_is_acquired_and_held() {
		$token = RSPMEAC_Lock::acquire( 'rspmeac_lock_op_x' );

		$this->assertIsString( $token );
		$this->assertSame( $token, $this->db->option_rows['rspmeac_lock_op_x'] );
		$this->assertTrue( RSPMEAC_Lock::is_held( 'rspmeac_lock_op_x' ) );
	}

	public function test_a_held_lock_cannot_be_acquired_again() {
		RSPMEAC_Lock::acquire( 'rspmeac_lock_op_x' );

		$this->assertFalse( RSPMEAC_Lock::acquire( 'rspmeac_lock_op_x' ) );
	}

	/**
	 * Lock ages and whether the lock can be taken over.
	 *
	 * @return array
	 */
	public function provide_lock_ages() {
		return array(
			'batch lock, 299 s old'    => array( 'rspmeac_lock_op_x', 299, false ),
			'batch lock, 301 s old'    => array( 'rspmeac_lock_op_x', 301, true ),
			'overview lock, 10 min'    => array( RSPMEAC_Lock::OVERVIEW, 600, false ),
			'overview lock, 16 min'    => array( RSPMEAC_Lock::OVERVIEW, 960, true ),
		);
	}

	/**
	 * Only an abandoned lock (older than its TTL) is taken over.
	 *
	 * @dataProvider provide_lock_ages
	 *
	 * @param string $name      Lock name.
	 * @param int    $age       Seconds since the lock was taken.
	 * @param bool   $takenover Whether a new request wins it.
	 */
	public function test_only_an_abandoned_lock_is_taken_over( $name, $age, $takenover ) {
		$this->db->option_rows[ $name ] = ( time() - $age ) . ':oldtoken0000';

		$token = RSPMEAC_Lock::acquire( $name );

		$this->assertSame( $takenover, false !== $token );
		$this->assertSame( $takenover ? $token : ( time() - $age ) . ':oldtoken0000', $this->db->option_rows[ $name ] );
	}

	public function test_release_with_another_token_keeps_the_lock() {
		$token = RSPMEAC_Lock::acquire( 'rspmeac_lock_op_x' );

		RSPMEAC_Lock::release( 'rspmeac_lock_op_x', 'other:token' );

		$this->assertSame( $token, $this->db->option_rows['rspmeac_lock_op_x'] );
	}

	public function test_release_with_the_own_token_frees_the_lock() {
		$token = RSPMEAC_Lock::acquire( 'rspmeac_lock_op_x' );

		RSPMEAC_Lock::release( 'rspmeac_lock_op_x', $token );

		$this->assertArrayNotHasKey( 'rspmeac_lock_op_x', $this->db->option_rows );
		$this->assertFalse( RSPMEAC_Lock::is_held( 'rspmeac_lock_op_x' ) );
	}

	public function test_release_all_frees_every_lock_still_held() {
		RSPMEAC_Lock::acquire( 'rspmeac_lock_op_a' );
		RSPMEAC_Lock::acquire( 'rspmeac_lock_op_b' );
		$this->db->option_rows['rspmeac_lock_op_other'] = time() . ':notmine00000';

		RSPMEAC_Lock::release_all();

		$this->assertSame( array( 'rspmeac_lock_op_other' ), array_keys( $this->db->option_rows ) );
	}

	public function test_purge_removes_only_abandoned_locks_and_expired_checkpoints() {
		$fresh_state   = serialize( array( 'expires' => time() + 60 ) );
		$expired_state = serialize( array( 'expires' => time() - 1 ) );

		$this->db->option_rows = array(
			'rspmeac_lock_op_fresh'  => time() . ':aaaaaaaaaaaa',
			'rspmeac_lock_op_old'    => ( time() - 400 ) . ':bbbbbbbbbbbb',
			'rspmeac_op_fresh'       => $fresh_state,
			'rspmeac_op_expired'     => $expired_state,
			'rspmeac_op_broken'      => 'not a checkpoint',
			'rspmeac_items_per_page' => '40',
		);
		Functions\when( 'delete_option' )->alias(
			function ( $name ) {
				unset( $this->db->option_rows[ $name ] );
				return true;
			}
		);

		$removed = RSPMEAC_Lock::purge_expired();

		$this->assertSame( 3, $removed );
		$this->assertSame( array( 'rspmeac_lock_op_fresh', 'rspmeac_op_fresh', 'rspmeac_items_per_page' ), array_keys( $this->db->option_rows ) );
	}

	public function test_batch_lock_name_hashes_the_meta_key() {
		$this->assertSame( 'rspmeac_lock_op_' . md5( 'a key' ), RSPMEAC_Lock::batch_lock_name( 'a key' ) );
	}

	public function test_renew_replaces_only_the_own_token() {
		$token = RSPMEAC_Lock::acquire( 'rspmeac_lock_op_x' );
		Functions\when( 'wp_generate_password' )->justReturn( 'renewedtoken' );

		$this->assertFalse( RSPMEAC_Lock::renew( 'rspmeac_lock_op_x', 'other:token' ) );
		$new = RSPMEAC_Lock::renew( 'rspmeac_lock_op_x', $token );

		$this->assertStringEndsWith( ':renewedtoken', $new );
		$this->assertSame( $new, $this->db->option_rows['rspmeac_lock_op_x'] );
	}

	public function test_overview_write_lock_is_abandoned_after_30_seconds() {
		$this->db->option_rows[ RSPMEAC_Lock::OVERVIEW_WRITE ] = ( time() - 31 ) . ':deadrequest0';

		$this->assertIsString( RSPMEAC_Lock::acquire( RSPMEAC_Lock::OVERVIEW_WRITE ) );
	}
}
