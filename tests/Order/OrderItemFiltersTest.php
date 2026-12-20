<?php
/**
 * Orders list filters matched through the order's line items: shipping method
 * and coupon used.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Order;

use PluginizeLab\StoreSuite\Test\OrderStorageFixtures;
use PluginizeLab\StoreSuite\Test\StoreSuiteFixtures;
use WP_UnitTestCase;

/**
 * Renders the orders list with the filters in the address, under both order
 * storages, and checks which orders it shows.
 */
class OrderItemFiltersTest extends WP_UnitTestCase {

	use OrderStorageFixtures;
	use StoreSuiteFixtures;

	/**
	 * Give the test site both order storages.
	 */
	public static function wpSetUpBeforeClass() {
		self::create_order_tables();
	}

	/**
	 * Leave the test site as it was.
	 */
	public static function wpTearDownAfterClass() {
		self::drop_order_tables();
	}

	/**
	 * Open the dashboard as a store owner.
	 */
	public function set_up() {
		parent::set_up();
		$this->create_dashboard_page();
		$this->create_storesuite_users();
		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * Clear the address.
	 */
	public function tear_down() {
		$_GET                      = array();
		$GLOBALS['wp']->query_vars = array();
		parent::tear_down();
	}

	/**
	 * The orders list page as the current user sees it.
	 *
	 * @param array $address Query values in the address.
	 * @return string
	 */
	private function render_list( array $address = array() ) {
		$_GET = wp_slash( $address );
		ob_start();
		storesuite_get_template_part( 'orders/orders' );
		return ob_get_clean();
	}

	/**
	 * The IDs of the orders the list shows, in order of ID.
	 *
	 * @param array $address Query values in the address.
	 * @return int[]
	 */
	private function listed_orders( array $address ) {
		preg_match_all( '/class="order-view">#(\d+)</', $this->render_list( $address ), $matches );
		$ids = array_map( 'intval', $matches[1] );
		sort( $ids );
		return $ids;
	}

	/**
	 * Elements of the filter drawer's form.
	 *
	 * @param string $html  Rendered orders list.
	 * @param string $xpath What to find inside the form.
	 * @return \DOMElement[]
	 */
	private function drawer_elements( $html, $xpath ) {
		$document = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		return iterator_to_array( ( new \DOMXPath( $document ) )->query( '//form[contains(@class,"storesuite-filters-form-offcanvas")]' . $xpath ) );
	}

	/**
	 * The shipping methods the filter drawer offers.
	 *
	 * @param string $html Rendered orders list.
	 * @return array<string, string> Value => label.
	 */
	private function offered_shipping_methods( $html ) {
		$offered = array();
		foreach ( $this->drawer_elements( $html, '//select[@name="shipping_method"]/option' ) as $option ) {
			$offered[ $option->getAttribute( 'value' ) ] = trim( $option->textContent );
		}
		return $offered;
	}

	/**
	 * Create an order.
	 *
	 * @param array $props Optional: shipping (method ID), coupon (code), status, customer_id, created_via, note (customer note).
	 * @return int Order ID.
	 */
	private function create_order( array $props = array() ) {
		$order = wc_create_order(
			array(
				'status'        => $props['status'] ?? 'processing',
				'customer_id'   => $props['customer_id'] ?? 0,
				'customer_note' => $props['note'] ?? '',
				'created_via'   => $props['created_via'] ?? 'checkout',
			)
		);

		if ( isset( $props['shipping'] ) ) {
			$item = new \WC_Order_Item_Shipping();
			$item->set_method_title( 'Delivery' );
			$item->set_method_id( $props['shipping'] );
			$item->set_instance_id( '3' );
			$order->add_item( $item );
		}

		if ( isset( $props['coupon'] ) ) {
			$item = new \WC_Order_Item_Coupon();
			$item->set_code( $props['coupon'] );
			$order->add_item( $item );
		}

		$order->save();

		return $order->get_id();
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $storage Order storage.
	 */
	public function test_the_list_shows_orders_shipped_with_the_chosen_method( $storage ) {
		$this->use_order_storage( $storage );
		$pickup = $this->create_order( array( 'shipping' => 'local_pickup' ) );
		$this->create_order( array( 'shipping' => 'flat_rate' ) );
		$this->create_order();

		$this->assertSame( array( $pickup ), $this->listed_orders( array( 'shipping_method' => 'local_pickup' ) ) );
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $storage Order storage.
	 */
	public function test_the_list_shows_orders_that_used_the_typed_coupon( $storage ) {
		$this->use_order_storage( $storage );
		$used = $this->create_order( array( 'coupon' => 'café10' ) );
		$this->create_order( array( 'coupon' => 'café100' ) );
		$this->create_order( array( 'coupon' => 'café1' ) );
		$this->create_order( array( 'coupon' => 'cafe10' ) );
		$this->create_order();

		$this->assertSame( array( $used ), $this->listed_orders( array( 'coupon_code' => 'café10' ) ) );
		$this->assertSame( array( $used ), $this->listed_orders( array( 'coupon_code' => ' CAFÉ10 ' ) ), 'A code is typed in any case, as at the checkout.' );
		$this->assertSame( array(), $this->listed_orders( array( 'coupon_code' => 'café' ) ), 'A part of a code is not a match.' );
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $storage Order storage.
	 */
	public function test_a_coupon_code_with_special_characters_is_matched( $storage ) {
		$this->use_order_storage( $storage );
		$used = $this->create_order( array( 'coupon' => "mum's 50%ab & <more>" ) );
		$this->create_order( array( 'coupon' => 'mum' ) );

		$this->assertSame( array( $used ), $this->listed_orders( array( 'coupon_code' => "Mum's 50%ab & <more>" ) ) );
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $storage Order storage.
	 */
	public function test_an_unusable_filter_value_is_ignored( $storage ) {
		$this->use_order_storage( $storage );
		$all = array(
			$this->create_order( array( 'shipping' => 'flat_rate' ) ),
			$this->create_order( array( 'coupon' => 'welcome10' ) ),
		);

		$ignored = array(
			'unknown shipping method' => array( 'shipping_method' => 'teleport' ),
			'empty shipping method'   => array( 'shipping_method' => '' ),
			'shipping method list'    => array( 'shipping_method' => array( 'flat_rate' ) ),
			'empty coupon code'       => array( 'coupon_code' => '' ),
			'blank coupon code'       => array( 'coupon_code' => '   ' ),
			'coupon code list'        => array( 'coupon_code' => array( 'welcome10' ) ),
		);
		foreach ( $ignored as $case => $address ) {
			$this->assertSame( $all, $this->listed_orders( $address ), $case );
		}
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $storage Order storage.
	 */
	public function test_orders_from_before_woocommerce_3_4_are_matched_by_shipping_method( $storage ) {
		$this->use_order_storage( $storage );
		// They hold the method and its zone instance in one value.
		$old = $this->create_order( array( 'shipping' => 'flat_rate:3' ) );
		$this->create_order( array( 'shipping' => 'flat_rate_express' ) );

		$this->assertSame( array( $old ), $this->listed_orders( array( 'shipping_method' => 'flat_rate' ) ) );
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $storage Order storage.
	 */
	public function test_the_filters_combine_with_each_other_and_with_every_other_filter( $storage ) {
		$this->use_order_storage( $storage );
		$match = array(
			'shipping'    => 'local_pickup',
			'coupon'      => 'welcome10',
			'status'      => 'completed',
			'customer_id' => $this->customer_id,
			'created_via' => 'admin',
		);
		$order = $this->create_order( $match );
		// Each differs from the match in one value.
		foreach (
			array(
				'shipping'    => 'flat_rate',
				'coupon'      => 'summer',
				'status'      => 'processing',
				'customer_id' => $this->shop_manager_id,
				'created_via' => 'checkout',
			) as $prop => $other
		) {
			$this->create_order( array_merge( $match, array( $prop => $other ) ) );
		}
		$last_year = wc_get_order( $this->create_order( $match ) );
		$last_year->set_date_created( '-1 year' );
		$last_year->save();

		$this->assertSame(
			array( $order ),
			$this->listed_orders(
				array(
					'shipping_method' => 'local_pickup',
					'coupon_code'     => 'welcome10',
					'order_status'    => 'completed',
					'_customer_user'  => (string) $this->customer_id,
					'order_channel'   => 'admin',
					'm'               => wp_date( 'Ym' ),
				)
			)
		);
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $storage Order storage.
	 */
	public function test_the_filters_combine_with_search( $storage ) {
		$this->use_order_storage( $storage );
		$matches = array();
		foreach ( array( 'Socks', 'Boots' ) as $product ) {
			foreach ( array( 'local_pickup', 'flat_rate' ) as $shipping ) {
				// Legacy storage searches an order's own text, the order tables search its items.
				$id    = $this->create_order(
					array(
						'shipping' => $shipping,
						'coupon'   => 'welcome10',
						'note'     => $product,
					)
				);
				$order = wc_get_order( $id );
				$item  = new \WC_Order_Item_Product();
				$item->set_name( $product );
				$order->add_item( $item );
				$order->save();
				$matches[ $product ][ $shipping ] = $id;
			}
		}

		$this->assertSame(
			array( $matches['Socks']['local_pickup'] ),
			$this->listed_orders(
				array(
					'search_by'       => 'Socks',
					'search-filter'   => 'all',
					'shipping_method' => 'local_pickup',
					'coupon_code'     => 'welcome10',
				)
			)
		);
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $storage Order storage.
	 */
	public function test_paging_counts_only_matching_orders( $storage ) {
		$this->use_order_storage( $storage );
		add_filter(
			'storesuite_orders_per_page',
			static function () {
				return 2;
			},
			99
		);
		$matches = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$id    = $this->create_order(
				array(
					'shipping' => 'flat_rate',
					'coupon'   => 'welcome10',
				)
			);
			$order = wc_get_order( $id );
			// A second shipping line must not count the order twice.
			$item = new \WC_Order_Item_Shipping();
			$item->set_method_id( 'flat_rate' );
			$order->add_item( $item );
			$order->save();
			$matches[] = $id;
			$this->create_order();
		}
		$address = array(
			'shipping_method' => 'flat_rate',
			'coupon_code'     => 'welcome10',
		);

		$this->assertStringContainsString( 'Showing 1 to 2 of 3', $this->render_list( $address ) );
		$shown = $this->listed_orders( $address );

		set_query_var( 'paged', 2 );
		$this->assertStringContainsString( 'Showing 3 to 3 of 3', $this->render_list( $address ) );
		$shown = array_merge( $shown, $this->listed_orders( $address ) );

		sort( $shown );
		$this->assertSame( $matches, $shown );
	}

	public function test_the_drawer_offers_the_registered_shipping_method_types() {
		$offered = $this->offered_shipping_methods( $this->render_list() );

		$this->assertSame( 'All shipping methods', $offered[''] );
		$this->assertSame( 'Flat rate', $offered['flat_rate'] );
		$this->assertSame( 'Free shipping', $offered['free_shipping'] );
		$this->assertArrayHasKey( 'local_pickup', $offered );
	}

	public function test_shipping_methods_with_the_same_title_can_be_told_apart() {
		// As WooCommerce's own two pickup methods, when the checkout is the block one.
		add_action(
			'woocommerce_load_shipping_methods',
			static function () {
				$method               = new \WC_Shipping_Local_Pickup();
				$method->id           = 'pickup_location';
				$method->method_title = 'Local pickup';
				WC()->shipping()->register_shipping_method( $method );
			}
		);

		$offered = $this->offered_shipping_methods( $this->render_list() );

		$this->assertSame( 'Local pickup (local_pickup)', $offered['local_pickup'] );
		$this->assertSame( 'Local pickup (pickup_location)', $offered['pickup_location'] );
		$this->assertSame( 'Flat rate', $offered['flat_rate'] );
	}

	public function test_the_drawer_keeps_the_active_filters_and_search() {
		$html = $this->render_list(
			array(
				'shipping_method' => 'free_shipping',
				'coupon_code'     => 'Mum\'s "10%ab"',
				'search_by'       => 'Socks & "Boots"',
				'search-filter'   => 'products',
			)
		);

		$selected = $this->drawer_elements( $html, '//select[@name="shipping_method"]/option[@selected]' );
		$this->assertCount( 1, $selected );
		$this->assertSame( 'free_shipping', $selected[0]->getAttribute( 'value' ) );

		$values = array();
		foreach ( $this->drawer_elements( $html, '//input[@name]' ) as $input ) {
			$values[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
		}
		$this->assertSame( 'mum\'s "10%ab"', $values['coupon_code'] );
		$this->assertSame( 'Socks & "Boots"', $values['search_by'] );
		$this->assertSame( 'products', $values['search-filter'] );
	}

	public function test_the_drawer_sends_no_search_when_there_is_none() {
		$this->assertSame( array(), $this->drawer_elements( $this->render_list(), '//input[@type="hidden"]' ) );
	}

	public function test_staff_with_orders_view_can_filter_without_seeing_the_stores_coupons() {
		self::factory()->coupon->create( array( 'code' => 'secret50' ) );
		$order = $this->create_order(
			array(
				'shipping' => 'flat_rate',
				'coupon'   => 'welcome10',
			)
		);
		$this->create_order();
		$this->sign_in_as_staff( 'orders.view' );

		$html = $this->render_list();
		$this->assertArrayHasKey( 'flat_rate', $this->offered_shipping_methods( $html ) );
		$coupon = $this->drawer_elements( $html, '//*[@name="coupon_code"]' );
		$this->assertCount( 1, $coupon );
		$this->assertSame( 'text', $coupon[0]->getAttribute( 'type' ), 'A typed code, not a list.' );
		$this->assertStringNotContainsString( 'secret50', $html );
		$this->assertStringNotContainsString( 'welcome10', $html );

		$this->assertSame( array( $order ), $this->listed_orders( array( 'shipping_method' => 'flat_rate' ) ) );
		$this->assertSame( array( $order ), $this->listed_orders( array( 'coupon_code' => 'welcome10' ) ) );
	}
}
