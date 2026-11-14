<?php
/**
 * Tests of the meta key source lookup.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Filters;
use RSPMEAC_Sources;

/**
 * RSPMEAC_Sources.
 */
final class SourcesTest extends TestCase {

	public function test_exact_key_is_found() {
		$this->assertSame( 'Yoast SEO', RSPMEAC_Sources::get_source( '_yoast_wpseo_title' ) );
	}

	public function test_prefix_key_is_found() {
		$this->assertSame( 'WooCommerce', RSPMEAC_Sources::get_source( 'attribute_pa_color' ) );
	}

	public function test_unknown_key_has_no_source() {
		$this->assertSame( '', RSPMEAC_Sources::get_source( 'nobody_owns_this_key' ) );
	}

	public function test_the_longest_prefix_wins() {
		Filters\expectApplied( 'rspmeac_meta_sources' )->once()->andReturn(
			array(
				'prefix' => array(
					'Short' => array( 'abc_' ),
					'Long'  => array( 'abc_def_' ),
				),
			)
		);

		$this->assertSame( 'Long', RSPMEAC_Sources::get_source( 'abc_def_ghi' ) );
		$this->assertSame( 'Short', RSPMEAC_Sources::get_source( 'abc_xyz' ) );
	}

	public function test_an_invalid_filtered_value_gives_no_sources() {
		Filters\expectApplied( 'rspmeac_meta_sources' )->once()->andReturn( 'broken' );

		$this->assertSame( '', RSPMEAC_Sources::get_source( '_yoast_wpseo_title' ) );
	}

	public function test_bundled_definitions_are_complete() {
		$sources = include RSPMEAC_TESTS_PLUGIN_DIR . 'includes/data/meta-sources.php';

		$this->assertSame( array( 'prefix', 'exact' ), array_keys( $sources ) );
		foreach ( $sources as $section ) {
			foreach ( $section as $plugin => $keys ) {
				$this->assertIsString( $plugin );
				$this->assertNotEmpty( $keys );
				$this->assertContainsOnly( 'string', $keys );
			}
		}
	}

	public function test_resolve_maps_every_key() {
		$this->assertSame(
			array(
				'_yoast_wpseo_title' => 'Yoast SEO',
				'nobody'             => '',
			),
			RSPMEAC_Sources::resolve( array( '_yoast_wpseo_title', 'nobody' ) )
		);
	}
}
