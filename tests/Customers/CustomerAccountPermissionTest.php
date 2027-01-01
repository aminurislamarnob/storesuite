<?php
/**
 * Customer account editing permission tests.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Customers;

use PluginizeLab\StoreSuite\Modules\Customers\Installer;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;
use WP_REST_Request;

/**
 * Test the customer profile and editable fields through their REST routes.
 */
class CustomerAccountPermissionTest extends StoreSuiteTestCase {

	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	public function set_up() {
		parent::set_up();
		( require STORESUITE_DIR . '/modules/customers/module.php' )->boot();
	}

	public function test_customer_profile_indicates_who_can_edit_the_login_email() {
		$request = new WP_REST_Request( 'GET', '/storesuite/v1/customers/r-' . $this->customer_id );

		$this->sign_in_as_staff( 'customers.view', 'customers.edit' );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertTrue( $response->get_data()['can_edit'] );
		$this->assertArrayHasKey( 'can_edit_login_email', $response->get_data() );
		$this->assertFalse( $response->get_data()['can_edit_login_email'] );

		wp_set_current_user( $this->shop_manager_id );
		$this->assertSame( ! is_multisite(), rest_do_request( $request )->get_data()['can_edit_login_email'] );
	}

	public function test_staff_can_update_contact_details_and_owners_can_update_the_login_email() {
		$original_email = get_userdata( $this->customer_id )->user_email;
		$this->sign_in_as_staff( 'customers.view', 'customers.edit' );
		$request = new WP_REST_Request( 'PUT', '/storesuite/v1/customers/r-' . $this->customer_id );
		$request->set_body_params(
			array(
				'first_name' => 'Sam',
				'email'      => $original_email,
				'billing'    => array( 'email' => 'billing@example.test', 'phone' => '5550100' ),
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$customer = new \WC_Customer( $this->customer_id );
		$this->assertSame( 'Sam', $customer->get_first_name() );
		$this->assertSame( 'billing@example.test', $customer->get_billing_email() );
		$this->assertSame( $original_email, $customer->get_email() );

		if ( is_multisite() ) {
			return; // See the multisite test below.
		}

		wp_set_current_user( $this->shop_manager_id );
		$request->set_body_params( array( 'email' => 'new-account@example.test' ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'new-account@example.test', get_userdata( $this->customer_id )->user_email );
	}

	/**
	 * @group ms-required
	 */
	public function test_on_multisite_site_owners_edit_their_own_customers_but_not_network_accounts() {
		$this->skipWithoutMultisite();
		$super_admin = self::factory()->user->create( array( 'role' => 'customer' ) );
		grant_super_admin( $super_admin );
		$other_site = self::factory()->blog->create();
		$shared     = self::factory()->user->create( array( 'role' => 'customer' ) );
		add_user_to_blog( $other_site, $shared, 'administrator' );

		$update = static function ( $user_id, array $fields ) {
			$request = new WP_REST_Request( 'PUT', '/storesuite/v1/customers/r-' . $user_id );
			$request->set_body_params( $fields );
			return rest_do_request( $request );
		};
		$profile = static function ( $user_id ) {
			return rest_do_request( new WP_REST_Request( 'GET', '/storesuite/v1/customers/r-' . $user_id ) )->get_data();
		};

		wp_set_current_user( $this->shop_manager_id );
		foreach ( array( $super_admin, $shared ) as $user_id ) {
			$email = get_userdata( $user_id )->user_email;
			$this->assertFalse( $profile( $user_id )['can_edit'] );
			$this->assertSame( 403, $update( $user_id, array( 'email' => 'changed@example.test' ) )->get_status() );
			$this->assertSame( 403, $update( $user_id, array( 'first_name' => 'Changed' ) )->get_status() );
			clean_user_cache( $user_id );
			$this->assertSame( $email, get_userdata( $user_id )->user_email );
		}

		$own = $profile( $this->customer_id );
		$this->assertTrue( $own['can_edit'] );
		$this->assertFalse( $own['can_edit_login_email'] );
		$email    = get_userdata( $this->customer_id )->user_email;
		$response = $update(
			$this->customer_id,
			array(
				'first_name' => 'Sam',
				'email'      => $email,
				'billing'    => array( 'phone' => '5550100' ),
			)
		);
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( '5550100', ( new \WC_Customer( $this->customer_id ) )->get_billing_phone() );
		$this->assertSame( 403, $update( $this->customer_id, array( 'email' => 'changed@example.test' ) )->get_status(), 'The login belongs to the network.' );

		$network_admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $network_admin );
		wp_set_current_user( $network_admin );
		$this->assertTrue( $profile( $this->customer_id )['can_edit_login_email'] );
		$this->assertSame( 200, $update( $this->customer_id, array( 'email' => 'changed@example.test' ) )->get_status() );
		$this->assertSame( 'changed@example.test', get_userdata( $this->customer_id )->user_email );
	}
}
