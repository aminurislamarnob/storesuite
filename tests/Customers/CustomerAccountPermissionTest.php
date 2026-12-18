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
		$this->assertTrue( rest_do_request( $request )->get_data()['can_edit_login_email'] );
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

		wp_set_current_user( $this->shop_manager_id );
		$request->set_body_params( array( 'email' => 'new-account@example.test' ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'new-account@example.test', get_userdata( $this->customer_id )->user_email );
	}
}
