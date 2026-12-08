<?php
/**
 * Tests of the capability grant.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey\Functions;

/**
 * rspmeac_add_capabilities().
 */
final class CapabilityTest extends TestCase {

	/**
	 * Installs roles; returns the administrator mock.
	 *
	 * @param bool $editor_has_cap Whether the editor role has the capability.
	 * @return \Mockery\MockInterface
	 */
	private function roles( $editor_has_cap ) {
		$admin = \Mockery::mock();
		$admin->shouldReceive( 'has_cap' )->with( 'manage_post_meta_cleanup' )->andReturn( false );
		$editor = \Mockery::mock();
		$editor->shouldReceive( 'has_cap' )->with( 'manage_post_meta_cleanup' )->andReturn( $editor_has_cap );

		Functions\when( 'wp_roles' )->justReturn(
			(object) array(
				'role_objects' => array(
					'administrator' => $admin,
					'editor'        => $editor,
				),
			)
		);
		Functions\when( 'get_role' )->justReturn( $admin );

		return $admin;
	}

	public function test_administrators_get_the_capability_when_no_role_has_it() {
		$this->roles( false )->shouldReceive( 'add_cap' )->once()->with( 'manage_post_meta_cleanup' );

		rspmeac_add_capabilities();
	}

	/**
	 * Regression (audit L2): an update must not undo the owner's choice to
	 * give the tool to another role instead of the administrators.
	 */
	public function test_owner_choice_is_kept_when_another_role_has_it() {
		$this->roles( true )->shouldReceive( 'add_cap' )->never();

		rspmeac_add_capabilities();
	}
}
