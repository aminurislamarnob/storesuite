<?php
/**
 * Employee Manager Roles tests: custom role saves only create new roles or
 * change existing custom ones, and a role in use cannot be deleted.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EmployeeManager;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\EmployeeManager;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles;
use WP_UnitTestCase;

/**
 * Tests for PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles.
 */
class RolesTest extends WP_UnitTestCase {

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Start from the roles in the database, plus the predefined staff roles.
	 */
	public function set_up() {
		parent::set_up();
		wp_roles()->for_site();
		Roles::install();
	}

	/**
	 * Forget roles the rolled-back test added.
	 */
	public function tear_down() {
		parent::tear_down();
		wp_roles()->for_site();
	}

	public function test_a_save_with_a_slug_only_reaches_existing_custom_roles() {
		foreach ( array( 'administrator', 'storesuite_shop_manager', 'storesuite_custom_missing' ) as $slug ) {
			$result = Roles::save_custom_role( 'Hijacked', array(), $slug );

			$this->assertWPError( $result, $slug );
			$this->assertSame( 'storesuite_not_custom', $result->get_error_code() );
		}

		$this->assertTrue( get_role( 'administrator' )->has_cap( 'manage_options' ) );
		$this->assertSame( 'Shop Manager', wp_roles()->roles['storesuite_shop_manager']['name'] );
		$this->assertNull( get_role( 'storesuite_custom_missing' ) );
	}

	public function test_a_new_role_needs_an_unused_name_made_of_letters_or_numbers() {
		$this->assertSame( 'storesuite_custom_packers', Roles::save_custom_role( 'Packers', array( 'orders' => array( 'view' ) ) ) );

		$this->assertSame( 'storesuite_role_exists', Roles::save_custom_role( 'Packers', array() )->get_error_code() );
		$this->assertSame( 'storesuite_invalid_role', Roles::save_custom_role( '!!!', array() )->get_error_code() );
		$this->assertSame( 'storesuite_invalid_role', Roles::save_custom_role( '', array() )->get_error_code() );
	}

	public function test_a_role_on_the_team_cannot_be_deleted() {
		Roles::save_custom_role( 'Packers', array( 'orders' => array( 'view' ) ) );
		$user_id = EmployeeManager::create(
			array(
				'email' => 'packer@example.test',
				'role'  => 'storesuite_custom_packers',
			)
		);

		$this->assertSame( 'storesuite_role_in_use', Roles::delete_custom_role( 'storesuite_custom_packers' )->get_error_code() );

		EmployeeManager::delete( $user_id );
		$this->assertTrue( Roles::delete_custom_role( 'storesuite_custom_packers' ) );
		$this->assertNull( get_role( 'storesuite_custom_packers' ) );
	}

	public function test_removing_every_role_leaves_no_trace() {
		Roles::install();
		Roles::save_custom_role( 'Packers', array( 'orders' => array( 'view' ) ) );
		$this->assertNotFalse( get_option( Roles::VERSION_OPTION ) );

		Roles::remove_all();

		$this->assertNull( get_role( 'storesuite_read_only' ) );
		$this->assertNull( get_role( 'storesuite_custom_packers' ) );
		$this->assertFalse( get_option( Roles::VERSION_OPTION ), 'The definition version goes with the roles.' );
	}
}
