<?php
/**
 * Tests of the batch engine: validation, plan, checkpoints, real and dry runs.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use RSPMEAC_Lock;
use RSPMEAC_Operation;

/**
 * RSPMEAC_Operation.
 */
final class OperationTest extends TestCase {

	/**
	 * Fake database.
	 *
	 * @var \RotiStudio\PostMetaEacRotistudio\Tests\Stubs\Fake_Wpdb
	 */
	private $db;

	/**
	 * Installs a database with three posts (ids 11, 12, 13) holding the key 'k'.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->db          = $this->fake_wpdb();
		$this->db->handler = static function ( $method, $sql ) {
			if ( 'get_var' === $method && false !== strpos( $sql, 'COUNT(DISTINCT' ) ) {
				return '3';
			}
			if ( 'get_col' === $method ) {
				preg_match( '/post_id > (\d+).*LIMIT (\d+)/s', $sql, $m );
				$ids = array_values(
					array_filter(
						array( 11, 12, 13 ),
						static function ( $id ) use ( $m ) {
							return $id > (int) $m[1];
						}
					)
				);
				return array_slice( $ids, 0, (int) $m[2] );
			}
			if ( 'get_results' === $method && false !== strpos( $sql, 'SELECT meta_id' ) ) {
				$rows = array();
				foreach ( array( 11, 12, 13 ) as $id ) {
					if ( false !== strpos( $sql, (string) $id ) ) {
						$rows[] = (object) array(
							'meta_id'    => $id + 100,
							'post_id'    => $id,
							'meta_value' => 'hello ' . $id,
						);
					}
				}
				return $rows;
			}
			return array();
		};
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'maybe_serialize' )->alias(
			static function ( $value ) {
				return is_array( $value ) ? serialize( $value ) : $value;
			}
		);
	}

	/**
	 * A valid operation.
	 *
	 * @param array $changes Fields to change.
	 * @return array
	 */
	private function operation( array $changes = array() ) {
		return array_merge(
			array(
				'meta_key'   => 'k',
				'action'     => 'search_replace_value',
				'op_id'      => 'op12345678',
				'search'     => 'hello',
				'replace'    => 'bye',
				'batch_size' => 2,
			),
			$changes
		);
	}

	/**
	 * Invalid operations.
	 *
	 * @return array
	 */
	public function provide_invalid_operations() {
		return array(
			'empty meta key'          => array( array( 'meta_key' => '' ), 'rspmeac_invalid_meta_key' ),
			'longer than the column'  => array( array( 'meta_key' => str_repeat( 'k', 256 ) ), 'rspmeac_invalid_meta_key' ),
			'array meta key'          => array( array( 'meta_key' => array( 'k' ) ), 'rspmeac_invalid_meta_key' ),
			'unknown action'          => array( array( 'action' => 'drop' ), 'rspmeac_invalid_action' ),
			'short op id'             => array( array( 'op_id' => 'op1' ), 'rspmeac_invalid_op_id' ),
			'op id with bad chars'    => array( array( 'op_id' => 'op1234567<' ), 'rspmeac_invalid_op_id' ),
			'empty search'            => array( array( 'search' => '' ), 'rspmeac_missing_search' ),
			'array replace value'     => array( array( 'replace' => array( 'x' ) ), 'rspmeac_invalid_value' ),
			'invalid UTF-8 new value' => array( array( 'new_value' => "\xC3\x28" ), 'rspmeac_invalid_value' ),
		);
	}

	/**
	 * Bad input is rejected before anything is read or written.
	 *
	 * @dataProvider provide_invalid_operations
	 *
	 * @param array  $changes Fields that make it invalid.
	 * @param string $code    Expected error code.
	 */
	public function test_invalid_operations_are_rejected( $changes, $code ) {
		$result = RSPMEAC_Operation::run_batch( $this->operation( $changes ) );

		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( array(), $this->db->queries );
	}

	public function test_dry_run_needs_no_op_id_and_values_are_kept_verbatim() {
		$operation = RSPMEAC_Operation::normalize(
			$this->operation(
				array(
					'op_id'   => '',
					'dry_run' => true,
					'search'  => "a\\b <i>%s\0",
				)
			)
		);

		$this->assertSame( 'a\\b <i>%s', $operation['search'] );
	}

	/**
	 * Plan cases: action, stored value, expected status, expected new value.
	 *
	 * @return array
	 */
	public function provide_plans() {
		return array(
			'delete'                    => array( array( 'action' => 'delete' ), 'x', 'change', null ),
			'clear value'               => array( array( 'action' => 'delete_value' ), 'x', 'change', '' ),
			'overwrite same value'      => array(
				array(
					'action'    => 'overwrite',
					'new_value' => 'x',
				),
				'x',
				'noop',
				'x',
			),
			'overwrite other value'     => array(
				array(
					'action'    => 'overwrite',
					'new_value' => 'y',
				),
				'x',
				'change',
				'y',
			),
			'replace in text'           => array( array(), 'hello', 'change', 'bye' ),
			'replace without match'     => array( array(), 'other', 'noop', null ),
			'replace in serialized'     => array( array(), serialize( array( 'hello' ) ), 'change', array( 'bye' ) ),
			'replace in broken data'    => array( array(), 'a:1:{s:1:"a";s:9:"hello";}', 'skip', null ),
			'replace in an object'      => array( array(), 'O:8:"stdClass":1:{s:1:"a";s:5:"hello";}', 'skip', null ),
			'key mode renames keys'     => array( array( 'action' => 'search_replace_value_and_key' ), serialize( array( 'hello' => 1 ) ), 'change', array( 'bye' => 1 ) ),
		);
	}

	/**
	 * The plan says what each row would become, without touching the database.
	 *
	 * @dataProvider provide_plans
	 *
	 * @param array  $changes Operation fields.
	 * @param string $stored  Stored meta value.
	 * @param string $status  Expected status.
	 * @param mixed  $after   Expected new value.
	 */
	public function test_plan_rows( $changes, $stored, $status, $after ) {
		$operation = RSPMEAC_Operation::normalize( $this->operation( $changes ) );
		$plan      = RSPMEAC_Operation::plan_rows(
			array(
				(object) array(
					'meta_id'    => 5,
					'post_id'    => 1,
					'meta_value' => $stored,
				),
			),
			$operation
		);

		$this->assertSame( $status, $plan[0]['status'] );
		$this->assertSame( $after, $plan[0]['after'] );
		$this->assertSame( array(), $this->db->queries );
	}

	/**
	 * Stored checkpoints and how a batch starts.
	 *
	 * @return array
	 */
	public function provide_checkpoints() {
		$now   = 1000000;
		$state = array(
			'op_id'       => 'op12345678',
			'user_id'     => 7,
			'fingerprint' => 'fp',
			'cursor'      => 50,
			'total'       => 90,
			'completed'   => 40,
			'expires'     => $now + 100,
		);

		return array(
			'no checkpoint'          => array( false, 7, 'fp', 0, null ),
			'broken checkpoint'      => array( 'x', 7, 'fp', 0, null ),
			'expired checkpoint'     => array( array_merge( $state, array( 'expires' => $now - 1 ) ), 7, 'fp', 0, null ),
			'resume own operation'   => array( $state, 7, 'fp', 50, 90 ),
			'other user'             => array( $state, 8, 'fp', 'rspmeac_operation_conflict', null ),
			'caller without a user'  => array( $state, 0, 'fp', 'rspmeac_operation_conflict', null ),
			'other operation'        => array( array_merge( $state, array( 'op_id' => 'op99999999' ) ), 7, 'fp', 'rspmeac_operation_conflict', null ),
			'changed parameters'     => array( $state, 7, 'other', 'rspmeac_operation_mismatch', null ),
			'old browser-less owner' => array( array_merge( $state, array( 'user_id' => 0 ) ), 7, 'fp', 'rspmeac_operation_conflict', null ),
			'finished other op'      => array( array_merge( $state, array( 'op_id' => 'op99999999', 'finished' => true, 'result' => array() ) ), 7, 'fp', 0, null ),
			'finished, other user'   => array( array_merge( $state, array( 'finished' => true, 'result' => array() ) ), 8, 'fp', 0, null ),
		);
	}

	/**
	 * Only the same actor and operation continues; the cursor never steps back.
	 *
	 * @dataProvider provide_checkpoints
	 *
	 * @param mixed      $state       Stored checkpoint.
	 * @param int        $actor       Caller.
	 * @param string     $fingerprint Fingerprint of the request.
	 * @param int|string $expected    Expected cursor, or error code.
	 * @param int|null   $total       Expected total.
	 */
	public function test_resolve_checkpoint( $state, $actor, $fingerprint, $expected, $total ) {
		$operation = RSPMEAC_Operation::normalize( $this->operation() );
		$result    = RSPMEAC_Operation::resolve_checkpoint( $state, $operation, $actor, $fingerprint, 1000000 );

		if ( is_string( $expected ) ) {
			$this->assertSame( $expected, $result->get_error_code() );
			return;
		}

		$this->assertSame( $expected, $result['cursor'] );
		$this->assertSame( $total, $result['total'] );
		$this->assertNull( $result['replay'] );
	}

	public function test_finished_record_is_replayed_for_the_same_operation_only() {
		$operation = RSPMEAC_Operation::normalize( $this->operation() );
		$state     = array(
			'op_id'       => 'op12345678',
			'user_id'     => 7,
			'fingerprint' => 'fp',
			'finished'    => true,
			'result'      => array( 'status' => 'done' ),
			'expires'     => 1000100,
		);

		$same    = RSPMEAC_Operation::resolve_checkpoint( $state, $operation, 7, 'fp', 1000000 );
		$changed = RSPMEAC_Operation::resolve_checkpoint( $state, $operation, 7, 'other', 1000000 );
		$expired = RSPMEAC_Operation::resolve_checkpoint( $state, $operation, 7, 'fp', 1000200 );

		$this->assertSame( array( 'status' => 'done' ), $same['replay'] );
		$this->assertNull( $changed['replay'] );
		$this->assertNull( $expired['replay'] );
	}

	public function test_dry_run_writes_nothing_and_previews_changes() {
		Functions\expect( 'update_option' )->never();
		Functions\expect( 'delete_option' )->never();
		Functions\expect( 'set_transient' )->never();
		Functions\expect( 'update_metadata_by_mid' )->never();
		Functions\expect( 'delete_metadata' )->never();
		Functions\expect( 'update_metadata' )->never();
		Actions\expectDone( 'rspmeac_operation_batch_completed' )->never();

		$first  = RSPMEAC_Operation::run_batch( $this->operation( array( 'dry_run' => true ) ) );
		$second = RSPMEAC_Operation::run_batch(
			$this->operation(
				array(
					'dry_run'   => true,
					'cursor'    => $first['cursor'],
					'completed' => $first['completed'],
				)
			)
		);

		$this->assertSame( 'continue', $first['status'] );
		$this->assertSame( 2, $first['batch']['changed'] );
		$this->assertSame(
			array(
				'post_id' => 11,
				'meta_id' => 111,
				'before'  => 'hello 11',
				'after'   => 'bye 11',
			),
			$first['preview'][0]
		);
		$this->assertSame( 'done', $second['status'] );
		$this->assertSame( 3, $second['completed'] );
		$this->assertSame( array(), $this->db->option_rows );
		foreach ( $this->db->queries as $sql ) {
			$this->assertMatchesRegularExpression( '/^SELECT/', ltrim( $sql ) );
		}
	}

	public function test_busy_key_is_reported_with_a_retry_delay() {
		$this->db->option_rows[ RSPMEAC_Lock::batch_lock_name( 'k' ) ] = time() . ':otherrequest';

		$result = RSPMEAC_Operation::run_batch( $this->operation(), array( 'actor' => 7 ) );

		$this->assertSame( 'rspmeac_busy', $result->get_error_code() );
		$this->assertSame( array( 'retry_after' => 5 ), $result->get_error_data() );
	}

	/**
	 * Stubs the option and meta writes of a real run.
	 *
	 * @param array $options Stored options (by reference).
	 * @return void
	 */
	private function stub_writes( array &$options ) {
		Functions\when( 'get_option' )->alias(
			static function ( $name, $fallback = false ) use ( &$options ) {
				return array_key_exists( $name, $options ) ? $options[ $name ] : $fallback;
			}
		);
		Functions\when( 'update_option' )->alias(
			static function ( $name, $value ) use ( &$options ) {
				$options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			static function ( $name ) use ( &$options ) {
				unset( $options[ $name ] );
				return true;
			}
		);
	}

	public function test_real_run_continues_from_the_checkpoint_and_finishes() {
		$options = array();
		$this->stub_writes( $options );
		Functions\expect( 'update_metadata_by_mid' )->times( 3 )->andReturn( true );
		Actions\expectDone( 'rspmeac_operation_batch_completed' )->twice();

		$first = RSPMEAC_Operation::run_batch( $this->operation(), array( 'actor' => 7 ) );
		// A retry of the first batch (lost response) resumes from the checkpoint.
		$second = RSPMEAC_Operation::run_batch( $this->operation(), array( 'actor' => 7 ) );

		$this->assertSame( 'continue', $first['status'] );
		$this->assertSame( 12, $first['cursor'] );
		$this->assertSame( 'done', $second['status'] );
		$this->assertSame( 13, $second['cursor'] );
		$this->assertSame( 3, $second['completed'] );
		$record = $options[ RSPMEAC_Operation::checkpoint_name( 'k' ) ];
		$this->assertTrue( $record['finished'], 'The checkpoint becomes the record of the finished operation.' );
		$this->assertSame( $second, $record['result'] );
		$this->assertSame( array(), $this->db->option_rows, 'The batch lock is released.' );
	}

	/**
	 * Regression (audit M1): the response of the last batch is lost, the client
	 * retries it, and a replace such as example.com to www.example.com must not
	 * run a second time on the same rows.
	 */
	public function test_retried_last_batch_returns_the_stored_result() {
		$options = array();
		$this->stub_writes( $options );
		Functions\expect( 'update_metadata_by_mid' )->times( 3 )->andReturn( true );
		Actions\expectDone( 'rspmeac_operation_batch_completed' )->twice();

		RSPMEAC_Operation::run_batch( $this->operation(), array( 'actor' => 7 ) );
		$last  = RSPMEAC_Operation::run_batch( $this->operation( array( 'cursor' => 12 ) ), array( 'actor' => 7 ) );
		$retry = RSPMEAC_Operation::run_batch( $this->operation( array( 'cursor' => 12 ) ), array( 'actor' => 7 ) );

		$this->assertSame( 'done', $last['status'] );
		$this->assertSame( $last, $retry );
	}

	public function test_finished_operation_does_not_reserve_the_key() {
		$options = array(
			RSPMEAC_Operation::checkpoint_name( 'k' ) => array(
				'op_id'       => 'op99999999',
				'user_id'     => 8,
				'fingerprint' => 'fp',
				'finished'    => true,
				'result'      => array( 'status' => 'done' ),
				'expires'     => time() + 60,
			),
		);
		$this->stub_writes( $options );
		Functions\when( 'update_metadata_by_mid' )->justReturn( true );

		$result = RSPMEAC_Operation::run_batch( $this->operation(), array( 'actor' => 7 ) );

		$this->assertSame( 'continue', $result['status'] );
		$this->assertTrue( RSPMEAC_Operation::cancel( 'k', 'op12345678', 7 ) );
	}

	/**
	 * Regression (audit M1): a batch that dies midway is resumed after the
	 * last written post, so search & replace stores the cursor after every
	 * changed post.
	 */
	public function test_search_and_replace_stores_progress_after_every_changed_post() {
		$options = array();
		$cursors = array();
		$this->stub_writes( $options );
		Functions\when( 'update_option' )->alias(
			static function ( $name, $value ) use ( &$options, &$cursors ) {
				$options[ $name ] = $value;
				if ( isset( $value['cursor'] ) ) {
					$cursors[] = $value['cursor'];
				}
				return true;
			}
		);
		Functions\when( 'update_metadata_by_mid' )->justReturn( true );

		RSPMEAC_Operation::run_batch( $this->operation(), array( 'actor' => 7 ) );

		$this->assertSame( array( 0, 11, 12, 12 ), $cursors );
	}

	/**
	 * Delete and overwrite write by meta id: the key-based meta API would also
	 * change "_K" or "k " (the column collation ignores case and trailing spaces).
	 *
	 * @return array
	 */
	public function provide_row_actions() {
		return array(
			'delete'    => array( 'delete', 'delete_metadata_by_mid', array( 'post', 111 ) ),
			'overwrite' => array( 'overwrite', 'update_metadata_by_mid', array( 'post', 111, 'new' ) ),
		);
	}

	/**
	 * Regression (audit L1).
	 *
	 * @dataProvider provide_row_actions
	 *
	 * @param string $action   Action.
	 * @param string $function Meta function that must be used.
	 * @param array  $first    Arguments of its first call.
	 */
	public function test_row_actions_write_by_meta_id( $action, $function, $first ) {
		$options = array();
		$this->stub_writes( $options );
		$calls = array();
		Functions\when( $function )->alias(
			static function () use ( &$calls ) {
				$calls[] = func_get_args();
				return true;
			}
		);
		Functions\expect( 'delete_metadata' )->never();
		Functions\expect( 'update_metadata' )->never();

		$result = RSPMEAC_Operation::run_batch(
			$this->operation(
				array(
					'action'    => $action,
					'new_value' => 'new',
				)
			),
			array( 'actor' => 7 )
		);

		$this->assertSame( 2, $result['batch']['changed'] );
		$this->assertSame( $first, $calls[0] );
	}

	public function test_meta_key_queries_compare_the_exact_bytes() {
		RSPMEAC_Operation::run_batch( $this->operation( array( 'dry_run' => true ) ) );

		$meta_queries = array_filter(
			$this->db->queries,
			static function ( $sql ) {
				return false !== strpos( $sql, 'meta_key = ' );
			}
		);
		$this->assertNotEmpty( $meta_queries );
		foreach ( $meta_queries as $sql ) {
			$this->assertStringContainsString( 'CAST( ', $sql );
			$this->assertMatchesRegularExpression( '/CAST\( (pm\.)?meta_key AS BINARY \) = \'k\'/', $sql );
		}
	}

	public function test_failed_writes_stop_the_operation() {
		$options = array();
		$this->stub_writes( $options );
		Functions\when( 'update_metadata_by_mid' )->justReturn( false );

		$result = RSPMEAC_Operation::run_batch( $this->operation(), array( 'actor' => 7 ) );

		$this->assertSame( 'failed', $result['status'] );
		$this->assertFalse( $result['has_more'] );
		$this->assertSame( array( 11, 12 ), $result['batch']['failed_ids'] );
		$this->assertTrue( $options[ RSPMEAC_Operation::checkpoint_name( 'k' ) ]['finished'] );
	}

	public function test_cancel_frees_the_key_for_the_owner_only() {
		$options = array(
			RSPMEAC_Operation::checkpoint_name( 'k' ) => array(
				'op_id'   => 'op12345678',
				'user_id' => 7,
				'expires' => time() + 60,
			),
		);
		$this->stub_writes( $options );

		$this->assertSame( 'rspmeac_operation_conflict', RSPMEAC_Operation::cancel( 'k', 'op12345678', 8 )->get_error_code() );
		$this->assertTrue( RSPMEAC_Operation::cancel( 'k', 'op12345678', 7 ) );
		$this->assertSame( array(), $options );
		$this->assertSame( array(), $this->db->option_rows );
	}

	/**
	 * Regression (audit L5): a site administrator (or WP-CLI) can free a key
	 * that another user keeps reserved.
	 */
	public function test_forced_cancel_frees_a_key_of_another_user() {
		$options = array(
			RSPMEAC_Operation::checkpoint_name( 'k' ) => array(
				'op_id'   => 'op99999999',
				'user_id' => 8,
				'expires' => time() + 60,
			),
		);
		$this->stub_writes( $options );

		$this->assertTrue( RSPMEAC_Operation::cancel( 'k', 'release-key', 7, true ) );
		$this->assertSame( array(), $options );
	}

	public function test_numbers_are_accepted_as_text_values() {
		$operation = RSPMEAC_Operation::normalize(
			$this->operation(
				array(
					'action'    => 'overwrite',
					'new_value' => 5,
				)
			)
		);

		$this->assertSame( '5', $operation['new_value'] );
	}

	public function test_expired_checkpoint_of_another_user_does_not_block_cancel() {
		$options = array(
			RSPMEAC_Operation::checkpoint_name( 'k' ) => array(
				'op_id'   => 'op99999999',
				'user_id' => 8,
				'expires' => time() - 1,
			),
		);
		$this->stub_writes( $options );

		$this->assertTrue( RSPMEAC_Operation::cancel( 'k', 'op12345678', 7 ) );
		$this->assertSame( array(), $options );
	}

	public function test_large_values_shorten_a_search_and_replace_batch() {
		$this->db->handler = static function ( $method, $sql ) {
			if ( false !== strpos( $sql, 'SUM( LENGTH' ) ) {
				return array(
					(object) array(
						'post_id' => 11,
						'bytes'   => RSPMEAC_Operation::BATCH_BYTES - 10,
					),
					(object) array(
						'post_id' => 12,
						'bytes'   => 20,
					),
				);
			}
			return array();
		};

		$this->assertSame( array( array( 11 ), true ), RSPMEAC_Operation::limit_by_bytes( 'k', array( 11, 12, 13 ) ) );
	}

	public function test_a_single_huge_post_is_still_processed() {
		$this->db->handler = static function () {
			return array(
				(object) array(
					'post_id' => 11,
					'bytes'   => RSPMEAC_Operation::BATCH_BYTES * 2,
				),
			);
		};

		$this->assertSame( array( array( 11 ), true ), RSPMEAC_Operation::limit_by_bytes( 'k', array( 11, 12 ) ) );
	}

	public function test_too_large_value_is_skipped() {
		$operation = RSPMEAC_Operation::normalize( $this->operation() );
		$plan      = RSPMEAC_Operation::plan_rows(
			array(
				(object) array(
					'meta_id'    => 5,
					'post_id'    => 1,
					'meta_value' => null,
				),
			),
			$operation
		);

		$this->assertSame( 'skip', $plan[0]['status'] );
	}
}
