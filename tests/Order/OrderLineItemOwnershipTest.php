<?php
/**
 * Order line item ownership guard tests (#341).
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Order;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Verifies that guarded WooCommerce order-item requests from staff accounts
 * accept only items that belong to the order named in the request.
 */
class OrderLineItemOwnershipTest extends StoreSuiteAjaxTestCase {

	/**
	 * Create the Employee Manager tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Register Employee Manager capability grants and fixtures.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
		$this->create_storesuite_users();
	}

	/**
	 * Create a product fixture.
	 *
	 * @param string $name  Product name.
	 * @param string $price Regular price.
	 * @return \WC_Product_Simple
	 */
	private function create_product( $name = 'Desk Lamp', $price = '20' ) {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( $price );
		$product->save();

		return $product;
	}

	/**
	 * Create an order with one product line item and one shipping item.
	 *
	 * @param string $status Order status ('processing' or 'auto-draft').
	 * @param string $price  Item unit price.
	 * @param int    $qty    Item quantity.
	 * @return array{order:\WC_Order,line_id:int,shipping_id:int}
	 */
	private function create_order_with_items( $status = 'processing', $price = '20', $qty = 2 ) {
		$product = $this->create_product( 'Item ' . $price, $price );

		$order = new \WC_Order();
		$order->set_status( $status );
		$order->save();

		$line_id = $order->add_product( $product, $qty );

		$shipping = new \WC_Order_Item_Shipping();
		$shipping->set_method_title( 'Flat Rate' );
		$shipping->set_method_id( 'flat_rate' );
		$shipping->set_total( '10' );
		$order->add_item( $shipping );

		$order->calculate_totals( false );
		$order->save();

		$reloaded       = wc_get_order( $order->get_id() );
		$shipping_items = array_values( $reloaded->get_items( 'shipping' ) );

		return array(
			'order'       => $reloaded,
			'line_id'     => (int) $line_id,
			'shipping_id' => (int) $shipping_items[0]->get_id(),
		);
	}

	/**
	 * Build a URL-encoded `items` payload as WooCommerce's order meta box sends.
	 *
	 * @param array<int,array{name:string,qty:int|string,total:string}> $lines    Line item ID => values.
	 * @param array<int,string>                                         $shipping Shipping item ID => cost.
	 * @return string
	 */
	private function encode_items_payload( array $lines, array $shipping = array() ) {
		$payload = array();

		foreach ( $lines as $item_id => $data ) {
			$payload['order_item_id'][]                  = $item_id;
			$payload['order_item_name'][ $item_id ]      = $data['name'];
			$payload['order_item_qty'][ $item_id ]       = (string) $data['qty'];
			$payload['order_item_tax_class'][ $item_id ] = '';
			$payload['line_subtotal'][ $item_id ]        = $data['total'];
			$payload['line_total'][ $item_id ]           = $data['total'];
		}

		foreach ( $shipping as $ship_id => $cost ) {
			$payload['shipping_method_id'][]                = $ship_id;
			$payload['shipping_method'][ $ship_id ]         = 'flat_rate';
			$payload['shipping_method_title'][ $ship_id ]   = 'Flat Rate';
			$payload['shipping_cost'][ $ship_id ]           = $cost;
		}

		return http_build_query( $payload, '', '&' );
	}

	public function test_create_only_staff_cannot_change_or_remove_items_of_a_saved_order() {
		$saved = $this->create_order_with_items( 'processing', '20', 2 );
		$draft = new \WC_Order();
		$draft->set_status( 'auto-draft' );
		$draft->save();

		$this->sign_in_as_staff( 'orders.view', 'orders.create' );

		$save_attempt = $this->do_ajax(
			'woocommerce_save_order_items',
			array(
				'order_id' => $draft->get_id(),
				'items'    => $this->encode_items_payload(
					array(
						$saved['line_id'] => array(
							'name'  => 'Altered Item',
							'qty'   => 9,
							'total' => '1',
						),
					),
					array(
						$saved['shipping_id'] => '0',
					)
				),
			),
			'order-item'
		);
		$this->assertSame( 'storesuite_forbidden', $save_attempt['data']['code'] ?? '' );

		$zero_qty_delete = $this->do_ajax(
			'woocommerce_save_order_items',
			array(
				'order_id' => $draft->get_id(),
				'items'    => $this->encode_items_payload(
					array(
						$saved['line_id'] => array(
							'name'  => 'Item 20',
							'qty'   => 0,
							'total' => '0',
						),
					)
				),
			),
			'order-item'
		);
		$this->assertSame( 'storesuite_forbidden', $zero_qty_delete['data']['code'] ?? '' );

		$tax_attempt = $this->do_ajax(
			'woocommerce_calc_line_taxes',
			array(
				'order_id' => $draft->get_id(),
				'items'    => $this->encode_items_payload(
					array(
						$saved['line_id'] => array(
							'name'  => 'Taxed Away',
							'qty'   => 0,
							'total' => '0',
						),
					)
				),
			),
			'calc-totals'
		);
		$this->assertSame( 'storesuite_forbidden', $tax_attempt['data']['code'] ?? '' );

		$remove_attempt = $this->do_ajax(
			'woocommerce_remove_order_item',
			array(
				'order_id'       => $draft->get_id(),
				'order_item_ids' => array( $saved['line_id'] ),
			),
			'order-item'
		);
		$this->assertSame( 'storesuite_forbidden', $remove_attempt['data']['code'] ?? '' );

		$reloaded_line     = \WC_Order_Factory::get_order_item( $saved['line_id'] );
		$reloaded_shipping = \WC_Order_Factory::get_order_item( $saved['shipping_id'] );
		$this->assertNotFalse( $reloaded_line );
		$this->assertSame( 2, $reloaded_line->get_quantity() );
		$this->assertSame( '40', $reloaded_line->get_total() );
		$this->assertNotFalse( $reloaded_shipping );
		$this->assertSame( '10', $reloaded_shipping->get_total() );
	}

	/**
	 * WooCommerce saves a posted `items` payload before it adds the new item.
	 */
	public function test_adding_an_item_cannot_change_or_remove_items_of_another_order() {
		$saved   = $this->create_order_with_items( 'processing', '20', 2 );
		$product = $this->create_product( 'Pencil', '3' );
		$draft   = new \WC_Order();
		$draft->set_status( 'auto-draft' );
		$draft->save();

		$this->sign_in_as_staff( 'orders.view', 'orders.create' );

		foreach ( array( 9, 0 ) as $qty ) {
			$attempt = $this->do_ajax(
				'woocommerce_add_order_item',
				array(
					'order_id' => $draft->get_id(),
					'items'    => $this->encode_items_payload(
						array(
							$saved['line_id'] => array(
								'name'  => 'Altered Item',
								'qty'   => $qty,
								'total' => '1',
							),
						)
					),
					'data'     => array(
						array(
							'id'  => $product->get_id(),
							'qty' => 1,
						),
					),
				),
				'order-item'
			);
			$this->assertSame( 'storesuite_forbidden', $attempt['data']['code'] ?? '', "Quantity {$qty}." );
		}

		$line = \WC_Order_Factory::get_order_item( $saved['line_id'] );
		$this->assertNotFalse( $line );
		$this->assertSame( 2, $line->get_quantity() );
		$this->assertSame( '40', $line->get_total() );
		$this->assertCount( 0, wc_get_order( $draft->get_id() )->get_items() );
	}

	public function test_adding_an_item_still_saves_unsaved_edits_of_the_same_order() {
		$order   = $this->create_order_with_items( 'pending', '15', 1 );
		$product = $this->create_product( 'Pencil', '3' );

		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );

		$added = $this->do_ajax(
			'woocommerce_add_order_item',
			array(
				'order_id' => $order['order']->get_id(),
				'items'    => $this->encode_items_payload(
					array(
						$order['line_id'] => array(
							'name'  => 'Item 15',
							'qty'   => 4,
							'total' => '60',
						),
					),
					array( $order['shipping_id'] => '10' )
				),
				'data'     => array(
					array(
						'id'  => $product->get_id(),
						'qty' => 1,
					),
				),
			),
			'order-item'
		);

		$this->assertTrue( $added['success'], wp_json_encode( $added ) );
		$this->assertSame( 4, \WC_Order_Factory::get_order_item( $order['line_id'] )->get_quantity() );
		$this->assertCount( 2, wc_get_order( $order['order']->get_id() )->get_items() );
	}

	public function test_requests_mixing_items_from_two_orders_are_refused_as_a_whole() {
		$first  = $this->create_order_with_items( 'pending', '15', 1 );
		$second = $this->create_order_with_items( 'pending', '30', 1 );

		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );

		$mixed_save = $this->do_ajax(
			'woocommerce_save_order_items',
			array(
				'order_id' => $first['order']->get_id(),
				'items'    => $this->encode_items_payload(
					array(
						$first['line_id']  => array(
							'name'  => 'Changed First',
							'qty'   => 5,
							'total' => '75',
						),
						$second['line_id'] => array(
							'name'  => 'Changed Second',
							'qty'   => 5,
							'total' => '150',
						),
					)
				),
			),
			'order-item'
		);
		$this->assertSame( 'storesuite_forbidden', $mixed_save['data']['code'] ?? '' );
		$this->assertSame( 1, \WC_Order_Factory::get_order_item( $first['line_id'] )->get_quantity() );
		$this->assertSame( 1, \WC_Order_Factory::get_order_item( $second['line_id'] )->get_quantity() );

		$mixed_remove = $this->do_ajax(
			'woocommerce_remove_order_item',
			array(
				'order_id'       => $first['order']->get_id(),
				'order_item_ids' => array( $first['line_id'], $second['line_id'] ),
			),
			'order-item'
		);
		$this->assertSame( 'storesuite_forbidden', $mixed_remove['data']['code'] ?? '' );
		$this->assertNotFalse( \WC_Order_Factory::get_order_item( $first['line_id'] ) );
		$this->assertNotFalse( \WC_Order_Factory::get_order_item( $second['line_id'] ) );
	}

	public function test_normal_item_operations_on_the_named_order_succeed_for_staff() {
		$product = $this->create_product( 'Notebook', '12' );
		$draft   = new \WC_Order();
		$draft->set_status( 'auto-draft' );
		$draft->save();

		$this->sign_in_as_staff( 'orders.view', 'orders.create' );

		$added = $this->do_ajax(
			'woocommerce_add_order_item',
			array(
				'order_id' => $draft->get_id(),
				'data'     => array(
					array(
						'id'  => $product->get_id(),
						'qty' => 1,
					),
				),
			),
			'order-item'
		);
		$this->assertTrue( $added['success'], wp_json_encode( $added ) );

		$items   = array_values( wc_get_order( $draft->get_id() )->get_items() );
		$this->assertCount( 1, $items );
		$item_id = $items[0]->get_id();

		$updated = $this->do_ajax(
			'woocommerce_save_order_items',
			array(
				'order_id' => $draft->get_id(),
				'items'    => $this->encode_items_payload(
					array(
						$item_id => array(
							'name'  => 'Notebook',
							'qty'   => 3,
							'total' => '36',
						),
					)
				),
			),
			'order-item'
		);
		$this->assertTrue( $updated['success'], wp_json_encode( $updated ) );
		$this->assertSame( 3, \WC_Order_Factory::get_order_item( $item_id )->get_quantity() );

		// WC_AJAX::remove_order_item() wraps wp_send_json_success() in catch (Exception),
		// which catches WP_Ajax_UnitTestCase's WPAjaxDieContinueException; assert directly.
		$_POST = array(
			'security'       => wp_create_nonce( 'order-item' ),
			'order_id'       => $draft->get_id(),
			'order_item_ids' => array( $item_id ),
		);
		$this->_last_response = '';
		ob_start();
		try {
			$this->_handleAjax( 'woocommerce_remove_order_item' );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( \WPAjaxDieStopException $e ) {
			unset( $e );
		}
		$this->assertStringContainsString( '"success":true', $this->_last_response );
		$this->assertStringNotContainsString( 'storesuite_forbidden', $this->_last_response );
		$this->assertCount( 0, wc_get_order( $draft->get_id() )->get_items() );
	}

	public function test_store_owners_keep_woocommerces_existing_behaviour() {
		$first  = $this->create_order_with_items( 'pending', '15', 1 );
		$second = $this->create_order_with_items( 'pending', '30', 1 );

		wp_set_current_user( $this->shop_manager_id );

		$response = $this->do_ajax(
			'woocommerce_save_order_items',
			array(
				'order_id' => $first['order']->get_id(),
				'items'    => $this->encode_items_payload(
					array(
						$second['line_id'] => array(
							'name'  => 'Owner Updated',
							'qty'   => 4,
							'total' => '120',
						),
					)
				),
			),
			'order-item'
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 4, \WC_Order_Factory::get_order_item( $second['line_id'] )->get_quantity() );
	}
}
