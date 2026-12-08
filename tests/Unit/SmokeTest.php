<?php
/**
 * Smoke test of the test setup.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Functions;

/**
 * The plugin loads without WordPress and WordPress functions can be stubbed.
 */
final class SmokeTest extends TestCase {

	public function test_the_plugin_loads_without_wordpress() {
		$this->assertTrue( defined( 'RSPMEAC_VERSION' ) );
	}

	public function test_wordpress_functions_can_be_stubbed() {
		Functions\when( 'get_bloginfo' )->justReturn( 'Test site' );

		$this->assertSame( 'Test site', get_bloginfo( 'name' ) );
	}
}
