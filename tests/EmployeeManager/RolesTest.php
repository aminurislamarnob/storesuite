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
use PluginizeLab\StoreSuite\Permission\Registry;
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

	/**
	 * The Reviews actions a role's capabilities hold, in Registry order.
	 *
	 * @param string $slug Role slug.
	 * @return string[]
	 */
	private function review_actions( $slug ) {
		$actions = array();
		foreach ( Roles::held_permissions( $slug ) as $permission ) {
			if ( 'reviews' === $permission[0] ) {
				$actions[] = $permission[1];
			}
		}

		return array_values( array_intersect( Registry::ACTIONS, $actions ) );
	}

	public function test_ready_made_roles_start_with_their_review_permissions() {
		$this->assertSame( array( 'view', 'moderate', 'reply', 'delete' ), $this->review_actions( 'storesuite_shop_manager' ) );
		$this->assertSame( array( 'view', 'reply' ), $this->review_actions( 'storesuite_product_editor' ) );
		$this->assertSame( array( 'view' ), $this->review_actions( 'storesuite_read_only' ) );
		$this->assertSame( array(), $this->review_actions( 'storesuite_order_fulfiller' ) );

		foreach ( array_keys( Roles::predefined() ) as $slug ) {
			$this->assertFalse( get_role( $slug )->has_cap( 'storesuite_reviews_edit' ), $slug . ' may not edit customers\' reviews.' );
		}
	}

	public function test_shop_manager_and_read_only_start_with_history_view() {
		$with_history = array();
		foreach ( array_keys( Roles::predefined() ) as $slug ) {
			if ( in_array( array( 'history', 'view' ), Roles::held_permissions( $slug ), true ) ) {
				$with_history[] = $slug;
			}
		}

		$this->assertEqualsCanonicalizing( array( 'storesuite_shop_manager', 'storesuite_read_only' ), $with_history );
	}

	/**
	 * @dataProvider previous_role_definitions
	 */
	public function test_existing_sites_get_both_sets_of_permissions_on_the_next_boot( $version, $has_reviews, $has_export ) {
		$role = get_role( 'storesuite_shop_manager' );
		if ( ! $has_reviews ) {
			foreach ( array( 'view', 'moderate', 'reply', 'delete' ) as $action ) {
				$role->remove_cap( 'storesuite_reviews_' . $action );
			}
		}
		if ( ! $has_export ) {
			$role->remove_cap( 'storesuite_inventory_export' );
		}
		update_option( Roles::VERSION_OPTION, $version );

		Roles::maybe_upgrade();

		$this->assertSame( array( 'view', 'moderate', 'reply', 'delete' ), $this->review_actions( 'storesuite_shop_manager' ) );
		$this->assertTrue( get_role( 'storesuite_shop_manager' )->has_cap( 'storesuite_inventory_export' ) );
	}

	public static function previous_role_definitions() {
		return array(
			'before both changes'        => array( '2', false, false ),
			'with Product Reviews only' => array( '3', true, false ),
			'with Inventory export only' => array( '3', false, true ),
		);
	}

	public function test_only_the_ready_made_shop_manager_may_export_orders_also_after_an_update() {
		$this->assertTrue( Registry::offers( 'orders', 'export' ), 'The role editor offers it.' );

		get_role( 'storesuite_shop_manager' )->remove_cap( 'storesuite_orders_export' );
		update_option( Roles::VERSION_OPTION, '5' );
		Roles::maybe_upgrade();

		$this->assertTrue( get_role( 'storesuite_shop_manager' )->has_cap( 'storesuite_orders_export' ) );
		foreach ( array( 'storesuite_order_fulfiller', 'storesuite_read_only', 'storesuite_product_editor' ) as $slug ) {
			$this->assertFalse( get_role( $slug )->has_cap( 'storesuite_orders_export' ), $slug );
		}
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

	public function test_remove_all_falls_back_to_subscriber_when_customer_and_default_role_are_invalid() {
		Roles::install();
		$staff_id = self::factory()->user->create( array( 'role' => 'storesuite_read_only' ) );

		remove_role( 'customer' );
		update_option( 'default_role', 'storesuite_shop_manager' );

		Roles::remove_all();

		$user = get_userdata( $staff_id );
		$this->assertContains( 'subscriber', $user->roles );
		$this->assertNotContains( 'storesuite_shop_manager', $user->roles );
		$this->assertNull( get_role( 'storesuite_read_only' ) );
	}

	public function test_remove_all_rejects_unlisted_storesuite_prefixed_default_role() {
		Roles::install();
		add_role( 'storesuite_legacy_role', 'Legacy', array( 'read' => true ) );
		$staff_id = self::factory()->user->create( array( 'role' => 'storesuite_read_only' ) );

		remove_role( 'customer' );
		update_option( 'default_role', 'storesuite_legacy_role' );

		Roles::remove_all();
		remove_role( 'storesuite_legacy_role' );

		$user = get_userdata( $staff_id );
		$this->assertContains( 'subscriber', $user->roles );
		$this->assertNotContains( 'storesuite_legacy_role', $user->roles );
	}
}
