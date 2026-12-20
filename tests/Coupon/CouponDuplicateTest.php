<?php
/**
 * Duplicate coupon tests: the "Duplicate" row action makes a draft copy with
 * every setting, a code of its own and no usage.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Coupon;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Sends the request as staff with the Employee Manager's capability grants
 * on, as on a live site.
 */
class CouponDuplicateTest extends StoreSuiteAjaxTestCase {

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Turn on the grants and create the dashboard page the edit address is on.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
		$this->create_dashboard_page();
	}

	/**
	 * Send the duplicate request the way the row action does.
	 *
	 * @param int $coupon_id Coupon to copy.
	 * @return array Decoded response.
	 */
	private function duplicate( $coupon_id ) {
		return $this->do_ajax( 'storesuite_duplicate_coupon', array( 'id' => $coupon_id ), '_storesuite_duplicate_coupon_', 'storesuite_duplicate_coupon_nonce' );
	}

	/**
	 * A saved coupon.
	 *
	 * @param string $code   Coupon code.
	 * @param string $status Post status.
	 * @return \WC_Coupon
	 */
	private function coupon( $code, $status = 'publish' ) {
		$coupon = new \WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_amount( 10 );
		$coupon->set_status( $status );
		$coupon->save();

		return $coupon;
	}

	public function test_staff_with_create_get_a_draft_copy_with_every_setting() {
		$settings = array(
			'amount'                      => '15.5',
			'discount_type'               => 'percent',
			'description'                 => 'Spring campaign',
			'individual_use'              => true,
			'product_ids'                 => array( 11, 12 ),
			'excluded_product_ids'        => array( 13 ),
			'usage_limit'                 => 50,
			'usage_limit_per_user'        => 2,
			'limit_usage_to_x_items'      => 3,
			'free_shipping'               => true,
			'product_categories'          => array( 21 ),
			'excluded_product_categories' => array( 22, 23 ),
			'exclude_sale_items'          => true,
			'minimum_amount'              => '20',
			'maximum_amount'              => '200',
			'email_restrictions'          => array( 'vip@example.org', '*@example.com' ),
		);
		$source   = $this->coupon( 'spring10' );
		$source->set_props( $settings );
		$source->set_date_expires( '2031-05-01' );
		$source->update_meta_data( 'campaign', 'Spring' );
		$source->save();
		$this->sign_in_as_staff( 'coupons.view', 'coupons.create' );

		$response = $this->duplicate( $source->get_id() );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$copy = new \WC_Coupon( $response['data']['id'] );
		$this->assertNotSame( $source->get_id(), $copy->get_id() );
		$this->assertSame( 'spring10-copy', $copy->get_code() );
		$this->assertSame( 'draft', $copy->get_status() );
		foreach ( $settings as $name => $value ) {
			$this->assertEquals( $value, $copy->{"get_$name"}( 'edit' ), $name );
		}
		$this->assertSame( '2031-05-01', $copy->get_date_expires()->date( 'Y-m-d' ) );
		$this->assertSame( 'Spring', $copy->get_meta( 'campaign' ) );
		$this->assertSame( storesuite_get_navigation_url( 'edit-coupon' ) . $copy->get_id(), $response['data']['edit_url'] );

		$this->assertSame( 'spring10', ( new \WC_Coupon( $source->get_id() ) )->get_code(), 'The original is left alone.' );
		$this->assertSame( 'publish', get_post_status( $source->get_id() ) );
	}

	public function test_the_copy_starts_without_any_usage() {
		$source = $this->coupon( 'spring10' );
		$source->set_usage_limit( 3 );
		$source->set_usage_limit_per_user( 2 );
		$source->save();
		$source->increase_usage_count( 'ada@example.org' );
		// A checkout in progress: WooCommerce holds a use for the customer.
		$store = $source->get_data_store();
		$store->check_and_hold_coupon( $source );
		$store->check_and_hold_coupon_for_user( $source, array( 'bob@example.org' ), 'bob@example.org' );
		$this->sign_in_as_staff( 'coupons.view', 'coupons.create' );

		$response = $this->duplicate( $source->get_id() );

		$copy = new \WC_Coupon( $response['data']['id'] );
		$this->assertSame( 0, $copy->get_usage_count() );
		$this->assertSame( array(), $copy->get_used_by() );
		$this->assertSame( 0, (int) $store->get_tentative_usage_count( $copy->get_id() ), 'Held uses stay with the original.' );
		$this->assertSame( 0, (int) $store->get_usage_by_email( $copy, 'bob@example.org' ) );
		$this->assertSame( 3, $copy->get_usage_limit() );

		$original = new \WC_Coupon( $source->get_id() );
		$this->assertSame( 1, $original->get_usage_count() );
		$this->assertSame( array( 'ada@example.org' ), $original->get_used_by() );
		$this->assertSame( 1, (int) $store->get_tentative_usage_count( $original->get_id() ) );
	}

	public function test_a_taken_code_is_numbered() {
		$source = $this->coupon( 'spring10' );
		$this->sign_in_as_staff( 'coupons.view', 'coupons.create' );
		$code = function () use ( $source ) {
			return ( new \WC_Coupon( $this->duplicate( $source->get_id() )['data']['id'] ) )->get_code();
		};

		$this->assertSame( 'spring10-copy', $code() );
		$this->assertSame( 'spring10-copy-2', $code(), 'The first copy is a draft, and its code is still taken.' );
		$this->coupon( 'spring10-copy-3', 'private' );
		$this->coupon( 'spring10-copy-4', 'pending' );
		$this->coupon( 'spring10-copy-5' );
		$this->assertSame( 'spring10-copy-6', $code() );
	}

	public function test_a_code_in_the_trash_is_free() {
		$source = $this->coupon( 'spring10' );
		wp_trash_post( $this->coupon( 'spring10-copy' )->get_id() );
		$this->sign_in_as_staff( 'coupons.view', 'coupons.create' );

		$response = $this->duplicate( $source->get_id() );

		$this->assertSame( 'spring10-copy', ( new \WC_Coupon( $response['data']['id'] ) )->get_code() );
	}

	public function test_the_copy_is_announced_with_its_own_and_the_source_id() {
		$source = $this->coupon( 'spring10' );
		$this->sign_in_as_staff( 'coupons.view', 'coupons.create' );
		$announced = array();
		add_action(
			'storesuite_coupon_duplicated',
			static function ( $new_id, $source_id ) use ( &$announced ) {
				$announced[] = array( $new_id, $source_id );
			},
			10,
			2
		);

		$copy_id = $this->duplicate( $source->get_id() )['data']['id'];

		$this->assertSame( array( array( $copy_id, $source->get_id() ) ), $announced );
	}

	public function test_the_response_says_whether_the_user_may_open_the_copy() {
		$source = $this->coupon( 'spring10' )->get_id();

		$this->sign_in_as_staff( 'coupons.view', 'coupons.create' );
		$this->assertFalse( $this->duplicate( $source )['data']['can_edit'], 'The edit page needs Coupons edit.' );

		$this->sign_in_as_staff( 'coupons.view', 'coupons.create', 'coupons.edit' );
		$this->assertTrue( $this->duplicate( $source )['data']['can_edit'] );
	}

	public function test_only_a_coupon_outside_the_trash_is_duplicated() {
		$trashed = $this->coupon( 'old5' )->get_id();
		wp_trash_post( $trashed );
		$product = self::factory()->product->create()->get_id();
		$this->sign_in_as_staff( 'coupons.view', 'coupons.create' );

		foreach ( array( $trashed, $product, 999999, 0 ) as $id ) {
			$response = $this->duplicate( $id );

			$this->assertFalse( $response['success'] );
			$this->assertSame( 'Coupon not found', $response['data']['error'] );
		}
		$this->assertSame( 0, did_action( 'storesuite_coupon_duplicated' ) );
	}

	public function test_a_copy_that_could_not_be_saved_is_reported() {
		$source = $this->coupon( 'spring10' )->get_id();
		$this->sign_in_as_staff( 'coupons.view', 'coupons.create' );
		add_filter(
			'woocommerce_new_coupon_data',
			static function () {
				throw new \Exception( 'Coupons are locked.' );
			}
		);

		$response = $this->duplicate( $source );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'Coupons are locked.', $response['data']['error'] );
	}
}
