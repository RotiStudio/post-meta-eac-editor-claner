<?php
/**
 * Tests of the overview search, filters, sorting and paging.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Functions;
use RSPMEAC_Lock;
use RSPMEAC_Meta_Query;

/**
 * RSPMEAC_Meta_Query.
 */
final class MetaQueryTest extends TestCase {

	/**
	 * A small overview.
	 *
	 * @return array
	 */
	private function overview() {
		return array(
			'meta_keys'   => array( '_price', '_yoast_wpseo_title', 'color', 'Zeta' ),
			'post_types'  => array(
				'_price'             => array( 'product', 'product_variation' ),
				'_yoast_wpseo_title' => array( 'page', 'post' ),
				'color'              => array( 'post' ),
				'Zeta'               => array(),
			),
			'post_counts' => array(
				'_price'             => array(
					'product'           => 5,
					'product_variation' => 5,
				),
				'_yoast_wpseo_title' => array(
					'page' => 1,
					'post' => 2,
				),
				'color'              => array( 'post' => 10 ),
				'Zeta'               => array(),
			),
			'sizes'       => array(
				'_price'             => 300,
				'_yoast_wpseo_title' => 900,
				'color'              => 300,
				'Zeta'               => 0,
			),
			'sources'     => array(
				'_price'             => 'WooCommerce',
				'_yoast_wpseo_title' => 'Yoast SEO',
				'color'              => '',
				'Zeta'               => '',
			),
			'stamp'       => 'stamp1',
		);
	}

	/**
	 * Sort orders.
	 *
	 * @return array
	 */
	public function provide_sorts() {
		return array(
			'meta key asc, case-insensitive' => array( 'meta_key', 'asc', array( '_price', '_yoast_wpseo_title', 'color', 'Zeta' ) ),
			'count desc, tie by key'         => array( 'count', 'desc', array( '_price', 'color', '_yoast_wpseo_title', 'Zeta' ) ),
			'size asc, tie by key'           => array( 'size', 'asc', array( 'Zeta', '_price', 'color', '_yoast_wpseo_title' ) ),
			'source asc, empty first'        => array( 'source', 'asc', array( 'color', 'Zeta', '_price', '_yoast_wpseo_title' ) ),
		);
	}

	/**
	 * Sorting with a stable meta key tie-break.
	 *
	 * @dataProvider provide_sorts
	 *
	 * @param string $orderby  Column.
	 * @param string $order    Direction.
	 * @param array  $expected Expected keys.
	 */
	public function test_sort_keys( $orderby, $order, $expected ) {
		$overview = $this->overview();

		$this->assertSame(
			$expected,
			RSPMEAC_Meta_Query::sort_keys( $overview['meta_keys'], $overview['post_counts'], $orderby, $order, $overview['sizes'], $overview['sources'] )
		);
	}

	/**
	 * Column filters.
	 *
	 * @return array
	 */
	public function provide_filters() {
		return array(
			'meta key text'      => array( array( 'meta_key_search' => 'PRI' ), array( '_price' ) ),
			'post type text'     => array( array( 'post_type_search' => 'variation' ), array( '_price' ) ),
			'empty source'       => array( array( 'source' => RSPMEAC_Meta_Query::EMPTY_VALUE ), array( 'color', 'Zeta' ) ),
			'source and type'    => array(
				array(
					'source'    => 'Yoast SEO',
					'post_type' => 'page',
				),
				array( '_yoast_wpseo_title' ),
			),
			'empty post type'    => array( array( 'post_type' => RSPMEAC_Meta_Query::EMPTY_VALUE ), array( 'Zeta' ) ),
			'unknown post type'  => array( array( 'post_type' => 'nope' ), array() ),
		);
	}

	/**
	 * Every column filter narrows the list.
	 *
	 * @dataProvider provide_filters
	 *
	 * @param array $filters  Filters (missing ones are empty).
	 * @param array $expected Expected keys.
	 */
	public function test_filter_keys( $filters, $expected ) {
		$overview = $this->overview();
		$filters  = array_merge( RSPMEAC_Meta_Query::default_filters(), $filters );

		$this->assertSame( $expected, RSPMEAC_Meta_Query::filter_keys( $overview['meta_keys'], $overview['post_types'], $filters, $overview['sources'] ) );
	}

	public function test_facets_list_every_value_and_the_empty_choice() {
		$overview = $this->overview();

		$this->assertSame(
			array(
				'values'    => array( 'WooCommerce', 'Yoast SEO' ),
				'has_empty' => true,
			),
			RSPMEAC_Meta_Query::source_options( $overview['meta_keys'], $overview['sources'] )
		);
		$this->assertSame(
			array(
				'values'    => array( 'page', 'post', 'product', 'product_variation' ),
				'has_empty' => true,
			),
			RSPMEAC_Meta_Query::post_type_options( $overview['post_types'] )
		);
	}

	public function test_select_options_are_sorted_naturally_and_not_capped() {
		$values = array();
		for ( $i = 150; $i >= 1; $i-- ) {
			$values[] = 'key' . $i;
		}

		$sorted = RSPMEAC_Meta_Query::sort_select_options( $values );

		$this->assertCount( 150, $sorted );
		$this->assertSame( array( 'key1', 'key2', 'key3' ), array_slice( $sorted, 0, 3 ) );
	}

	/**
	 * Search input cleaning.
	 *
	 * @return array
	 */
	public function provide_search_inputs() {
		return array(
			'tags removed'            => array( 'a<b>c</b>', 'ac' ),
			'null byte removed'       => array( "x\0y", 'xy' ),
			'serialized kept'         => array( 'a:1:{s:1:"a";}', 'a:1:{s:1:"a";}' ),
			'array rejected'          => array( array( 'x' ), '' ),
			'slashes removed'         => array( 'ok\\"quote', 'ok"quote' ),
			'invalid UTF-8 rejected'  => array( "\xC3\x28", '' ),
			'script content removed'  => array( 'a<script>alert(1)</script>b', 'ab' ),
		);
	}

	/**
	 * Search input is cleaned but stays verbatim enough to match stored data.
	 *
	 * @dataProvider provide_search_inputs
	 *
	 * @param mixed  $raw      Raw input.
	 * @param string $expected Expected value.
	 */
	public function test_clean_search_input( $raw, $expected ) {
		$this->assertSame( $expected, RSPMEAC_Meta_Query::clean_search_input( $raw ) );
	}

	public function test_search_query_is_cut_to_99_characters() {
		$this->assertSame( str_repeat( 'é', 99 ), RSPMEAC_Meta_Query::sanitize_search_query( str_repeat( 'é', 150 ) ) );
	}

	public function test_advanced_search_by_meta_key_text_and_post_type() {
		$overview = $this->overview();
		$search   = array_merge(
			RSPMEAC_Meta_Query::default_search(),
			array(
				'active' => true,
				'query'  => 'page',
				'in'     => 'post_type',
			)
		);

		$this->assertSame( array( '_yoast_wpseo_title' ), RSPMEAC_Meta_Query::apply_advanced_search( $overview['meta_keys'], $overview['post_types'], $search, $overview['sources'] ) );
	}

	public function test_advanced_search_exact_meta_key_does_not_match_partly() {
		$overview = $this->overview();
		$search   = array_merge(
			RSPMEAC_Meta_Query::default_search(),
			array(
				'active'   => true,
				'meta_key' => '_pri',
			)
		);

		$this->assertSame( array(), RSPMEAC_Meta_Query::apply_advanced_search( $overview['meta_keys'], $overview['post_types'], $search, $overview['sources'] ) );
	}

	/**
	 * A search in stored values.
	 *
	 * @return array
	 */
	private function blue_search() {
		return array_merge(
			RSPMEAC_Meta_Query::default_search(),
			array(
				'active' => true,
				'query'  => 'blue',
				'in'     => 'field_content',
			)
		);
	}

	/**
	 * Regression (audit L4): one cache entry per user, not one per distinct
	 * search, so the options table does not grow with every search.
	 */
	public function test_field_content_search_is_cached_once_per_user() {
		$db          = $this->fake_wpdb();
		$db->handler = static function ( $method, $sql ) {
			return 'get_col' === $method && false !== strpos( $sql, "LIKE '%blue%'" ) ? array( 'color' ) : array();
		};
		Functions\when( 'get_current_user_id' )->justReturn( 7 );
		Functions\expect( 'get_transient' )->once()->with( 'rspmeac_fcs_u7' )->andReturn( false );
		Functions\expect( 'set_transient' )->once()->with(
			'rspmeac_fcs_u7',
			\Mockery::on(
				static function ( $value ) {
					return array( 'color' ) === $value['keys'] && 32 === strlen( $value['hash'] );
				}
			),
			600
		);
		$overview = $this->overview();

		$this->assertSame( array( 'color' ), RSPMEAC_Meta_Query::apply_advanced_search( $overview['meta_keys'], $overview['post_types'], $this->blue_search(), $overview['sources'], 'stamp1' ) );
		$this->assertSame( array(), $db->option_rows, 'The scan lock is released.' );
	}

	/**
	 * Regression (audit L4): parallel searches in stored values do not pile
	 * up full table scans; the later one gets a busy error.
	 */
	public function test_parallel_field_content_search_is_refused_while_one_runs() {
		$db = $this->fake_wpdb();
		$db->option_rows[ RSPMEAC_Lock::FIELD_SEARCH ] = time() . ':otherrequest';
		Functions\when( 'get_current_user_id' )->justReturn( 7 );
		Functions\when( 'get_transient' )->justReturn( false );
		$this->reset_static( 'RSPMEAC_Meta_Query', 'field_search_wait', 0.0 );
		Functions\when( 'get_option' )->justReturn( 40 );

		$result = RSPMEAC_Meta_Query::query( $this->overview(), array( 'search' => $this->blue_search() ) );

		$this->assertSame( 'rspmeac_busy', $result->get_error_code() );
		$this->assertFalse( strpos( implode( "\n", $db->queries ), 'LIKE' ), 'No scan ran.' );
	}

	public function test_inactive_search_returns_every_key() {
		$overview = $this->overview();

		$this->assertSame( $overview['meta_keys'], RSPMEAC_Meta_Query::apply_advanced_search( $overview['meta_keys'], $overview['post_types'], RSPMEAC_Meta_Query::default_search(), $overview['sources'] ) );
	}

	public function test_query_pages_and_clamps_the_page() {
		$result = RSPMEAC_Meta_Query::query(
			$this->overview(),
			array(
				'page'     => 99,
				'per_page' => 3,
			)
		);

		$this->assertSame( array( 'Zeta' ), $result['keys'] );
		$this->assertSame( 4, $result['total'] );
		$this->assertSame( 2, $result['pages'] );
		$this->assertSame( 2, $result['page'] );
		$this->assertSame( 'stamp1', $result['stamp'] );
	}

	public function test_query_facets_come_from_the_unfiltered_overview() {
		$result = RSPMEAC_Meta_Query::query(
			$this->overview(),
			array(
				'filters'  => array_merge( RSPMEAC_Meta_Query::default_filters(), array( 'meta_key_search' => 'price' ) ),
				'per_page' => 10,
			)
		);

		$this->assertSame( array( '_price' ), $result['keys'] );
		$this->assertSame( array( 'WooCommerce', 'Yoast SEO' ), $result['facets']['sources']['values'] );
	}

	public function test_query_uses_the_items_per_page_setting_by_default() {
		$this->set_options( array( 'rspmeac_items_per_page' => 10 ) );

		$this->assertSame( 10, RSPMEAC_Meta_Query::query( $this->overview(), array() )['per_page'] );
	}

	public function test_query_fills_partial_args_and_rejects_unknown_sort() {
		$result = RSPMEAC_Meta_Query::query(
			$this->overview(),
			array(
				'filters'  => array( 'source' => 'WooCommerce' ),
				'search'   => array( 'active' => false ),
				'orderby'  => 'meta_value',
				'order'    => 'sideways',
				'per_page' => 100000,
			)
		);

		$this->assertSame( array( '_price' ), $result['keys'] );
		$this->assertSame( 500, $result['per_page'] );
	}
}
