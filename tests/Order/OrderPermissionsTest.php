<?php
/**
 * Order permission tests: staff holding exactly the Orders action a request
 * needs get it done, without being lent `manage_woocommerce`.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Order;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;
use PluginizeLab\StoreSuite\Order\OrderPermissions;

/**
 * Runs the order requests as staff with the Employee Manager's capability
 * grants on, as on a live site.
 */
class OrderPermissionsTest extends StoreSuiteAjaxTestCase {

	/**
	 * Whether `manage_woocommerce` was held when an order was last saved.
	 *
	 * @var bool|null
	 */
	private $owner_cap_at_save;

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Turn on the grants and record the capability saves run with.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
		$this->create_dashboard_page();

		$this->owner_cap_at_save = null;
		$record                  = function () {
			$this->owner_cap_at_save = current_user_can( 'manage_woocommerce' );
		};
		// A new draft's first save is a new order to WooCommerce.
		add_action( 'woocommerce_new_order', $record );
		add_action( 'woocommerce_update_order', $record );
	}

	/**
	 * Clear the request and page state.
	 */
	public function tear_down() {
		$_GET                      = array();
		$GLOBALS['wp']->query_vars = array();
		storesuite_is_dashboard_page( true );
		parent::tear_down();
	}

	/**
	 * A new, never saved order, as the add-new-order page makes it.
	 *
	 * @return \WC_Order
	 */
	private function new_draft() {
		$order = new \WC_Order();
		$order->set_status( 'auto-draft' );
		$order->save();

		return $order;
	}

	/**
	 * A product to sell.
	 *
	 * @return int
	 */
	private function product_id() {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Blue Mug' );
		$product->set_regular_price( '12' );
		$product->save();

		return $product->get_id();
	}

	/**
	 * Add a product line through WooCommerce's own order request.
	 *
	 * @param int $order_id Order ID.
	 * @return array Response.
	 */
	private function add_item( $order_id ) {
		return $this->do_ajax(
			'woocommerce_add_order_item',
			array(
				'order_id' => $order_id,
				'data'     => array(
					array(
						'id'  => $this->product_id(),
						'qty' => 1,
					),
				),
			),
			'order-item'
		);
	}

	public function test_add_only_staff_build_and_save_a_new_order_but_not_change_a_saved_one() {
		$this->sign_in_as_staff( 'orders.view', 'orders.create' );
		$draft = $this->new_draft();

		$added = $this->add_item( $draft->get_id() );
		$this->assertTrue( $added['success'], wp_json_encode( $added ) );
		$this->assertCount( 1, wc_get_order( $draft->get_id() )->get_items() );

		$saved = $this->do_ajax(
			'storesuite_create_order',
			array(
				'order_id'     => $draft->get_id(),
				'order_status' => 'wc-pending',
				'context'      => 'add',
			),
			'order-item'
		);
		$this->assertTrue( $saved['success'], wp_json_encode( $saved ) );
		$this->assertSame( 'pending', wc_get_order( $draft->get_id() )->get_status() );
		$this->assertFalse( $this->owner_cap_at_save, 'Orders are no longer lent manage_woocommerce.' );
		$this->assertStringContainsString( 'order-details', $saved['data']['redirect_url'], 'Without edit, a new order opens on its details.' );

		$refused = $this->add_item( $draft->get_id() );
		$this->assertSame( 'storesuite_forbidden', $refused['data']['code'], 'Once saved, changing the order needs edit.' );
		$this->assertCount( 1, wc_get_order( $draft->get_id() )->get_items() );
	}

	public function test_the_order_fulfiller_saves_a_status_change() {
		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
		$order = wc_create_order();
		$order->set_status( 'processing' );
		$order->save();

		$response = $this->do_ajax(
			'storesuite_create_order',
			array(
				'order_id'     => $order->get_id(),
				'order_status' => 'wc-completed',
				'context'      => 'edit',
			),
			'order-item'
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 'completed', wc_get_order( $order->get_id() )->get_status() );
		$this->assertFalse( $this->owner_cap_at_save );
	}

	public function test_order_customer_lookup_uses_only_customer_accounts_for_staff() {
		$customer = self::factory()->user->create( array( 'role' => 'customer' ) );
		$manager  = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		$this->sign_in_as_staff( 'orders.edit' );

		$this->assertTrue( OrderPermissions::can_lookup_customer( $customer ) );
		$this->assertFalse( OrderPermissions::can_lookup_customer( $manager ) );

		wp_set_current_user( $manager );
		$this->assertTrue( OrderPermissions::can_lookup_customer( $manager ) );
	}

	public function test_staff_giving_an_order_to_a_non_customer_are_refused_in_the_standard_format() {
		$manager = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		$order   = wc_create_order();
		$order->set_status( 'processing' );
		$order->save();
		$request = array(
			'order_id'     => $order->get_id(),
			'customer_id'  => $manager,
			'order_status' => 'wc-completed',
			'context'      => 'edit',
		);

		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
		$refused = $this->do_ajax( 'storesuite_create_order', $request, 'order-item' );

		$this->assertFalse( $refused['success'] );
		$this->assertSame( 'storesuite_forbidden', $refused['data']['code'] );
		$this->assertSame( 'Select a customer account for this order.', $refused['data']['error'], 'The order form shows `error`.' );
		$this->assertSame( $refused['data']['error'], $refused['data']['message'] );
		$this->assertSame( 0, wc_get_order( $order->get_id() )->get_customer_id() );
		$this->assertSame( 'processing', wc_get_order( $order->get_id() )->get_status(), 'A refused save changes nothing.' );

		// An order a store owner already gave to that account can still be saved.
		$order->set_customer_id( $manager );
		$order->save();
		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
		$saved = $this->do_ajax( 'storesuite_create_order', $request, 'order-item' );

		$this->assertTrue( $saved['success'], wp_json_encode( $saved ) );
		$this->assertSame( $manager, wc_get_order( $order->get_id() )->get_customer_id() );
	}

	public function test_staff_coupon_requests_only_name_customers_they_may_pick() {
		$manager  = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		$customer = self::factory()->user->create( array( 'role' => 'customer' ) );
		$coupon   = new \WC_Coupon();
		$coupon->set_code( 'tenoff' );
		$coupon->set_amount( 10 );
		$coupon->save();
		$order = wc_create_order();
		$order->add_product( wc_get_product( $this->product_id() ) );
		$order->set_status( 'pending' );
		$order->save();
		$apply = function ( $code, $user_id ) use ( $order ) {
			$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
			return $this->do_ajax(
				'woocommerce_add_coupon_discount',
				array(
					'order_id' => $order->get_id(),
					'coupon'   => $code,
					'user_id'  => $user_id,
				),
				'order-item'
			);
		};

		$refused = $apply( 'no-such-coupon', $manager );
		$this->assertSame( 'storesuite_forbidden', $refused['data']['code'] ?? '' );
		$this->assertSame( 0, wc_get_order( $order->get_id() )->get_customer_id() );

		// The order form sends its customer field along: a guest, then a picked customer.
		$this->assertTrue( $apply( 'tenoff', '' )['success'] );
		$this->assertSame( array( 'tenoff' ), wc_get_order( $order->get_id() )->get_coupon_codes() );
		$saved = wc_get_order( $order->get_id() );
		$saved->remove_coupon( 'tenoff' );
		$this->assertTrue( $apply( 'tenoff', $customer )['success'] );
		$this->assertSame( $customer, wc_get_order( $order->get_id() )->get_customer_id() );

		// An account the store owner already gave the order to stays usable.
		$saved = wc_get_order( $order->get_id() );
		$saved->remove_coupon( 'tenoff' );
		$saved->set_customer_id( $manager );
		$saved->save();
		$this->assertTrue( $apply( 'tenoff', $manager )['success'] );
	}

	public function test_the_customer_refusal_comes_before_the_nonce_check() {
		$manager = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		$order   = wc_create_order();
		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );

		$refused = $this->do_ajax(
			'storesuite_create_order',
			array(
				'order_id'    => $order->get_id(),
				'customer_id' => $manager,
				'security'    => 'not-a-nonce',
			)
		);

		$this->assertSame( 'storesuite_forbidden', $refused['data']['code'] ?? '' );
	}

	public function test_view_only_staff_search_customers_for_the_orders_filter() {
		self::factory()->user->create(
			array(
				'role'       => 'customer',
				'user_login' => 'ada',
				'user_email' => 'ada@example.com',
				'first_name' => 'Ada',
			)
		);
		$this->sign_in_as_staff( 'orders.view' );
		$_GET['term'] = 'ada@example';

		$found = $this->do_ajax( 'woocommerce_json_search_customers', array(), 'search-customers' );

		$this->assertStringContainsString( 'ada@example.com', wp_json_encode( $found ) );

		$this->sign_in_as_staff( 'orders.view' );
		$details = $this->do_ajax( 'woocommerce_get_customer_details', array( 'user_id' => 1 ), 'get-customer-details' );
		$this->assertSame( 'storesuite_forbidden', $details['data']['code'], 'Copying a customer into an order needs add or edit.' );
	}

	public function test_the_add_order_page_creates_a_draft_only_for_staff_who_may_add() {
		$page_id = (int) storesuite_get_option_by_key( 'storesuite_dashboard_page_id' );
		$drafts  = static function () {
			return count(
				wc_get_orders(
					array(
						'status' => 'auto-draft',
						'limit'  => -1,
					)
				)
			);
		};
		$visit   = function () use ( $page_id ) {
			$this->go_to( get_permalink( $page_id ) );
			$GLOBALS['wp']->query_vars['add-new-order'] = '';
			storesuite_is_dashboard_page( true );
			pluginizelab_storesuite()->storesuite_create_new_order->maybe_create_empty_order();
		};
		$before  = $drafts();

		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
		$visit();
		$this->assertSame( $before, $drafts(), 'No draft without add.' );

		$this->sign_in_as_staff( 'orders.view', 'orders.create' );
		$visit();
		$this->assertSame( $before + 1, $drafts() );
	}

	public function test_refunds_need_refund_which_the_order_fulfiller_lacks() {
		$predefined = \PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles::predefined();
		$this->assertNotContains( 'refund', $predefined['storesuite_order_fulfiller']['permissions']['orders'] );
		$this->assertContains( 'refund', $predefined['storesuite_shop_manager']['permissions']['orders'] );

		$order = wc_create_order();
		$order->add_product( wc_get_product( $this->product_id() ), 1 );
		$order->calculate_totals();
		$order->set_status( 'processing' );
		$order->save();
		$refund = array(
			'order_id'               => $order->get_id(),
			'refund_amount'          => '5',
			'refunded_amount'        => '0',
			'refund_reason'          => 'Chipped',
			'line_item_qtys'         => '{}',
			'line_item_totals'       => '{}',
			'line_item_tax_totals'   => '{}',
			'api_refund'             => 'false',
			'restock_refunded_items' => 'false',
		);
		$shows_button = static function () use ( $order ) {
			return apply_filters( 'woocommerce_admin_order_should_render_refunds', true, $order->get_id(), $order );
		};

		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
		$this->assertFalse( $shows_button(), 'No Refund button without refund.' );
		$refused = $this->do_ajax( 'woocommerce_refund_line_items', $refund, 'order-item' );
		$this->assertSame( 'storesuite_forbidden', $refused['data']['code'] );
		$this->assertCount( 0, wc_get_order( $order->get_id() )->get_refunds() );

		$this->sign_in_as_staff( 'orders.view', 'orders.refund' );
		$this->assertTrue( $shows_button() );
		$issued = $this->do_ajax( 'woocommerce_refund_line_items', $refund, 'order-item' );
		$this->assertTrue( $issued['success'], wp_json_encode( $issued ) );
		$refunds = wc_get_order( $order->get_id() )->get_refunds();
		$this->assertCount( 1, $refunds );

		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
		$kept = $this->do_ajax( 'woocommerce_delete_refund', array( 'refund_id' => $refunds[0]->get_id() ), 'order-item' );
		$this->assertSame( 'storesuite_forbidden', $kept['data']['code'] );

		// WooCommerce ends a delete with an empty response.
		$this->sign_in_as_staff( 'orders.view', 'orders.refund' );
		$_POST = array(
			'security'  => wp_create_nonce( 'order-item' ),
			'refund_id' => $refunds[0]->get_id(),
		);
		$this->_last_response = '';
		try {
			$this->_handleAjax( 'woocommerce_delete_refund' );
		} catch ( \WPAjaxDieStopException $e ) {
			$this->assertSame( '', $e->getMessage() );
		}
		$this->assertStringNotContainsString( 'storesuite_forbidden', $this->_last_response );
		$this->assertCount( 0, wc_get_order( $order->get_id() )->get_refunds() );
	}
}
