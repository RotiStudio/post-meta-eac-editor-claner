<?php
/**
 * Tests of the overview cache, rows and selective refresh.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Functions;
use RSPMEAC_Overview;
use RSPMEAC_Row_Formatter;

/**
 * RSPMEAC_Overview and RSPMEAC_Row_Formatter.
 */
final class OverviewTest extends TestCase {

	/**
	 * Overview payloads and whether they are usable.
	 *
	 * @return array
	 */
	public function provide_overviews() {
		$valid = array(
			'meta_keys'   => array(),
			'post_types'  => array(),
			'post_counts' => array(),
			'sizes'       => array(),
			'sources'     => array(),
		);

		return array(
			'complete'        => array( $valid, true ),
			'missing sources' => array( array_diff_key( $valid, array( 'sources' => 1 ) ), false ),
			'wrong type'      => array( array_merge( $valid, array( 'sizes' => 'x' ) ), false ),
			'not an array'    => array( false, false ),
		);
	}

	/**
	 * A corrupted cached overview is never used.
	 *
	 * @dataProvider provide_overviews
	 *
	 * @param mixed $overview Cached value.
	 * @param bool  $valid    Expected result.
	 */
	public function test_is_valid( $overview, $valid ) {
		$this->assertSame( $valid, RSPMEAC_Overview::is_valid( $overview ) );
	}

	public function test_save_adds_a_new_stamp() {
		Functions\expect( 'set_transient' )->once()->with(
			RSPMEAC_Overview::TRANSIENT,
			\Mockery::on(
				static function ( $value ) {
					return isset( $value['stamp'] ) && '' !== $value['stamp'];
				}
			),
			12 * HOUR_IN_SECONDS
		);

		RSPMEAC_Overview::save( array( 'meta_keys' => array() ) );
	}

	public function test_sample_is_cut_to_100_characters() {
		$this->assertSame( str_repeat( 'a', 99 ) . '…', RSPMEAC_Overview::truncate_sample( str_repeat( 'a', 150 ) ) );
		$this->assertSame( '', RSPMEAC_Overview::truncate_sample( null ) );
	}

	public function test_build_row_sums_the_counts() {
		$row = RSPMEAC_Overview::build_row( 'k', array( 'post', 'page' ), array( 'post' => '2', 'page' => 3 ), 2048, 'Src', 'v' );

		$this->assertSame(
			array(
				'meta_key'   => 'k',
				'exists'     => true,
				'source'     => 'Src',
				'post_types' => array( 'post', 'page' ),
				'counts'     => array(
					'post' => 2,
					'page' => 3,
				),
				'count'      => 5,
				'size_bytes' => 2048,
				'sample'     => 'v',
			),
			$row
		);
	}

	public function test_refresh_merges_rows_into_the_cache_and_reports_missing_keys() {
		$db          = $this->fake_wpdb();
		$db->handler = static function ( $method ) {
			if ( 'get_results' === $method ) {
				return array(
					(object) array(
						'meta_key'  => 'color',
						'post_type' => 'post',
						'cnt'       => '4',
						'bytes'     => '40',
					),
				);
			}
			return 'get_var' === $method ? 'blue' : null;
		};
		Functions\when( 'get_transient' )->justReturn(
			array(
				'meta_keys'   => array( 'gone', 'other' ),
				'post_types'  => array(
					'gone'  => array( 'post' ),
					'other' => array( 'page' ),
				),
				'post_counts' => array(
					'gone'  => array( 'post' => 1 ),
					'other' => array( 'page' => 1 ),
				),
				'sizes'       => array(
					'gone'  => 1,
					'other' => 1,
				),
				'sources'     => array(
					'gone'  => '',
					'other' => '',
				),
			)
		);
		$saved = null;
		Functions\when( 'set_transient' )->alias(
			static function ( $name, $value ) use ( &$saved ) {
				$saved = $value;
				return true;
			}
		);

		$rows = RSPMEAC_Overview::refresh_keys( array( 'color', 'gone', "bad\xC3\x28" ) );

		$this->assertSame( array( 'color', 'gone' ), array_column( $rows, 'meta_key' ) );
		$this->assertSame( 4, $rows[0]['count'] );
		$this->assertSame( 'blue', $rows[0]['sample'] );
		$this->assertFalse( $rows[1]['exists'] );
		$this->assertSame( array( 'color', 'other' ), $saved['meta_keys'] );
		$this->assertArrayNotHasKey( 'gone', $saved['post_types'] );
	}

	public function test_formatted_row_has_labels() {
		$row = RSPMEAC_Overview::build_row( 'k', array( 'post', 'page' ), array( 'post' => 1200, 'page' => 3 ), 1572864, '', 'v' );

		$this->assertSame(
			array(
				'exists'        => true,
				'meta_key'      => 'k',
				'source'        => '',
				'post_types'    => 'post, page',
				'count'         => '1,203',
				'count_details' => 'post: 1,200, page: 3',
				'size'          => '1.50 MB',
				'sample'        => 'v',
			),
			RSPMEAC_Row_Formatter::format_row( $row )
		);
	}

	public function test_formatted_missing_row_only_names_the_key() {
		$this->assertSame(
			array(
				'exists'   => false,
				'meta_key' => 'k',
			),
			RSPMEAC_Row_Formatter::format_row(
				array(
					'meta_key' => 'k',
					'exists'   => false,
				)
			)
		);
	}
}
