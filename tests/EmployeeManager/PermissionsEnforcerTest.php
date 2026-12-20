<?php
/**
 * Employee Manager enforcement tests: the WooCommerce capabilities staff get
 * per held action, the media library grant, no owner capability, and
 * suspended staff.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EmployeeManager;

use PluginizeLab\StoreSuite\Module\Manager;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\EmployeeManager;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles;
use PluginizeLab\StoreSuite\Permission\Registry;
use WP_UnitTestCase;

/**
 * Tests for PermissionsEnforcer, through current_user_can() during simulated
 * dashboard AJAX requests.
 */
class PermissionsEnforcerTest extends WP_UnitTestCase {

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Register the enforcer and the staff roles; requests are AJAX.
	 */
	public function set_up() {
		parent::set_up();
		storesuite_tests_select_employee_manager();
		wp_roles()->for_site();
		Roles::install();
		( new PermissionsEnforcer() )->register();
		add_filter( 'wp_doing_ajax', '__return_true' );
	}

	/**
	 * Forget the request and the roles this test added.
	 */
	public function tear_down() {
		$_REQUEST = array();
		parent::tear_down();
		wp_roles()->for_site();
	}

	/**
	 * Sign in as a new employee holding the given permissions.
	 *
	 * @param array $permissions Area => actions.
	 * @return int User ID.
	 */
	private function sign_in_with( array $permissions ) {
		static $count = 0;
		++$count;

		Roles::save_custom_role( 'Role ' . $count, $permissions );
		$user_id = EmployeeManager::create(
			array(
				'email' => 'staff' . $count . '@example.test',
				'role'  => 'storesuite_custom_role_' . $count,
			)
		);
		wp_set_current_user( 0 );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Pretend the current request is the given AJAX action.
	 *
	 * @param string $action AJAX action.
	 * @return void
	 */
	private function during( $action ) {
		$_REQUEST['action'] = $action;
	}

	public function test_woocommerce_caps_follow_each_held_action() {
		$this->sign_in_with( array( 'products' => array( 'view' ) ) );
		$this->during( 'storesuite_load_variations' );

		$this->assertTrue( current_user_can( 'read_private_products' ) );
		$this->assertFalse( current_user_can( 'edit_products' ), 'View grants no editing.' );
		$this->assertFalse( current_user_can( 'delete_products' ) );

		$this->sign_in_with( array( 'products' => array( 'edit' ) ) );
		$this->assertTrue( current_user_can( 'edit_others_products' ) );
		$this->assertFalse( current_user_can( 'delete_products' ), 'Edit grants no deleting.' );

		$this->sign_in_with( array( 'orders' => array( 'delete' ) ) );
		$this->assertTrue( current_user_can( 'delete_shop_orders' ) );
		$this->assertFalse( current_user_can( 'edit_others_shop_orders' ) );
	}

	public function test_exporting_orders_lends_reading_them_and_no_more() {
		$this->sign_in_with( array( 'orders' => array( 'export' ) ) );

		foreach ( array( 'storesuite_order_export', 'storesuite_download_order_csv' ) as $action ) {
			$this->during( $action );
			$this->assertTrue( current_user_can( 'read_private_shop_orders' ), $action );
			$this->assertFalse( current_user_can( 'edit_shop_orders' ), $action );
		}
	}

	public function test_no_woocommerce_caps_outside_dashboard_requests() {
		$this->sign_in_with( array( 'products' => array( 'view', 'edit' ) ) );

		$this->during( 'heartbeat' );
		$this->assertFalse( current_user_can( 'edit_products' ), 'An AJAX action the dashboard does not map gets nothing.' );

		remove_filter( 'wp_doing_ajax', '__return_true' );
		$this->during( '' );
		$this->assertFalse( current_user_can( 'edit_products' ), 'Nor does a request off the dashboard.' );
	}

	public function test_staff_are_never_granted_manage_woocommerce() {
		// Actions other modules add to the map are scoped the same way.
		add_filter(
			'storesuite_ajax_capability_map',
			static function ( $map ) {
				$map['storesuite_module_action'] = 'categories';
				return $map;
			}
		);
		$this->sign_in_with( Registry::all() );

		foreach ( array_keys( PermissionsEnforcer::ajax_capability_map() ) as $action ) {
			$this->during( $action );
			$this->assertFalse( current_user_can( 'manage_woocommerce' ), $action );
		}
		$this->assertTrue( current_user_can( 'manage_product_terms' ), 'Staff still get the WooCommerce caps of what they hold.' );
	}

	public function test_the_media_library_opens_to_staff_who_add_or_edit_items_with_images() {
		foreach ( array( 'query-attachments', 'upload-attachment', 'get-attachment' ) as $action ) {
			$this->during( $action );

			$this->sign_in_with( array( 'brands' => array( 'create' ) ) );
			$this->assertTrue( current_user_can( 'upload_files' ), $action . ' with Brands create' );
			$this->assertFalse( current_user_can( 'manage_woocommerce' ), 'Media requests lend nothing else.' );

			$this->sign_in_with(
				array(
					'products' => array( 'view' ),
					'orders'   => array( 'view', 'edit' ),
				)
			);
			$this->assertFalse( current_user_can( 'upload_files' ), $action . ' without create or edit on an area with images' );
		}
	}

	public function test_staff_who_may_pick_images_get_through_to_the_media_uploader() {
		// WordPress's uploader posts to wp-admin/async-upload.php, where
		// WooCommerce keeps out accounts without edit_posts.
		$this->sign_in_with( array( 'products' => array( 'view', 'create' ) ) );
		$this->during( 'upload-attachment' );
		$this->assertFalse( apply_filters( 'woocommerce_prevent_admin_access', true ) );

		$this->during( 'heartbeat' );
		$this->assertTrue( apply_filters( 'woocommerce_prevent_admin_access', true ), 'Every other wp-admin request stays closed.' );

		$this->during( 'upload-attachment' );
		$this->sign_in_with( array( 'products' => array( 'view' ) ) );
		$this->assertTrue( apply_filters( 'woocommerce_prevent_admin_access', true ), 'Without create or edit on an area with images.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertTrue( apply_filters( 'woocommerce_prevent_admin_access', true ), 'Customers stay out.' );
	}

	public function test_a_capability_check_made_while_the_signed_in_user_is_worked_out_does_not_loop() {
		$staff_id = $this->sign_in_with( array( 'products' => array( 'view', 'edit' ) ) );
		$this->during( 'storesuite_edit_product_action' );

		// Sign-in code that checks a staff member's capabilities.
		$depth = 0;
		add_filter(
			'determine_current_user',
			function () use ( $staff_id, &$depth ) {
				if ( ++$depth > 5 ) {
					throw new \RuntimeException( 'Sign-in started again from a capability check.' );
				}
				user_can( $staff_id, 'edit_products' );
				--$depth;
				return $staff_id;
			}
		);
		$GLOBALS['current_user'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Signed-in user not yet known, as at the start of a request.

		$this->assertTrue( user_can( $staff_id, 'edit_products' ), 'Once signed in, the grants apply as before.' );
	}

	public function test_suspended_staff_are_refused_every_permission_and_grant() {
		$user_id = $this->sign_in_with( array( 'products' => array( 'view', 'edit' ) ) );
		$this->during( 'storesuite_edit_product_action' );
		$this->assertTrue( storesuite_current_user_can( 'products', 'edit' ) );

		EmployeeManager::set_status( $user_id, 'suspended' );
		wp_set_current_user( 0 );
		wp_set_current_user( $user_id );

		$this->assertFalse( storesuite_current_user_can( 'products', 'edit' ) );
		$this->assertFalse( storesuite_current_user_can( 'access_dashboard' ) );
		$this->assertFalse( current_user_can( 'manage_woocommerce' ) );
		$this->assertFalse( current_user_can( 'edit_products' ) );
	}

	public function test_switching_employee_manager_off_removes_staff_access_until_reenabled() {
		$staff_id = $this->sign_in_with( array( 'products' => array( 'view' ) ) );
		update_option( Manager::ACTIVE_OPTION, array( 'employee-manager' ) );
		$this->assertTrue( storesuite_current_user_can( 'access_dashboard' ) );

		update_option( Manager::ACTIVE_OPTION, array() );
		$this->assertFalse( storesuite_current_user_can( 'access_dashboard' ) );
		$this->assertFalse( storesuite_current_user_can( 'products' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertTrue( storesuite_current_user_can( 'access_dashboard' ) );

		wp_set_current_user( $staff_id );
		update_option( Manager::ACTIVE_OPTION, array( 'employee-manager' ) );
		$this->assertTrue( storesuite_current_user_can( 'products' ) );

		EmployeeManager::set_status( $staff_id, 'suspended' );
		update_option( Manager::ACTIVE_OPTION, array() );
		$this->assertFalse( storesuite_current_user_can( 'access_dashboard' ) );
		update_option( Manager::ACTIVE_OPTION, array( 'employee-manager' ) );
		$this->assertFalse( storesuite_current_user_can( 'access_dashboard' ) );
		$this->assertSame( 'suspended', EmployeeManager::get_record( $staff_id )['status'] );
	}

	public function test_store_owners_are_left_alone() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->during( 'storesuite_edit_product_action' );

		$this->assertTrue( storesuite_current_user_can( 'orders', 'refund' ) );
		$this->assertTrue( current_user_can( 'manage_woocommerce' ) );
	}
}
