<?php
/**
 * Bell notices for low and out-of-stock products.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Notification;

use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Stock is changed the way a store changes it — orders sell it, WooCommerce's
 * product API restocks it — and the bell is read through the notifications
 * REST routes.
 *
 * @group storesuite-notifications
 */
class StockNotificationsTest extends StoreSuiteTestCase {

	const POLL_ROUTE = '/storesuite/v1/notifications/poll';

	/**
	 * Module registry to restore after a test that switched a module on.
	 *
	 * @var array|null
	 */
	private $saved_module_registry = null;

	/**
	 * Store-wide WooCommerce thresholds and a dashboard page; read the bell as
	 * the store owner.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		update_option( 'woocommerce_manage_stock', 'yes' );
		update_option( 'woocommerce_notify_low_stock_amount', 2 );
		update_option( 'woocommerce_notify_no_stock_amount', 0 );

		$this->create_dashboard_page();

		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Put back the module registry a test replaced.
	 *
	 * @return void
	 */
	public function tear_down() {
		if ( null !== $this->saved_module_registry ) {
			$this->swap_module_registry( $this->saved_module_registry['discovered'], $this->saved_module_registry['modules'] );
			$this->saved_module_registry = null;
		}

		parent::tear_down();
	}

	/**
	 * Replace the module manager's memoized registry.
	 *
	 * @param bool  $discovered Whether discovery has run.
	 * @param array $modules    Registered modules, keyed by slug.
	 * @return array The registry it replaced: `discovered` and `modules`.
	 */
	private function swap_module_registry( $discovered, array $modules ) {
		$manager    = pluginizelab_storesuite()->modules;
		$reflection = new \ReflectionClass( $manager );
		$previous   = array();

		foreach ( array(
			'discovered' => $discovered,
			'modules'    => $modules,
		) as $property => $value ) {
			$prop = $reflection->getProperty( $property );
			$prop->setAccessible( true );
			$previous[ $property ] = $prop->getValue( $manager );
			$prop->setValue( $manager, $value );
		}

		return $previous;
	}

	/**
	 * A published, stock-managed simple product.
	 *
	 * @param int   $stock Stock quantity.
	 * @param array $args  Extra product factory arguments.
	 * @return \WC_Product
	 */
	private function stocked_product( $stock, array $args = array() ) {
		return self::factory()->product->create(
			array_merge(
				array(
					'name'           => 'Blue Mug',
					'manage_stock'   => true,
					'stock_quantity' => $stock,
				),
				$args
			)
		);
	}

	/**
	 * Sell units the way a paid order does: the order moves from pending to
	 * processing and WooCommerce reduces the stock.
	 *
	 * @param \WC_Product $product  Product sold.
	 * @param int         $quantity Units sold.
	 * @return void
	 */
	private function sell( $product, $quantity = 1 ) {
		$order = self::factory()->order->create(
			array(
				'status'   => 'pending',
				'product'  => $product,
				'quantity' => $quantity,
			)
		);

		$order->update_status( 'processing' );
	}

	/**
	 * Set the stock through WooCommerce's product API.
	 *
	 * @param \WC_Product $product  Product restocked.
	 * @param int         $quantity New stock quantity.
	 * @return void
	 */
	private function restock( $product, $quantity ) {
		wc_update_product_stock( $product, $quantity, 'set' );
	}

	/**
	 * The stock notices the current user's bell shows, newest first.
	 *
	 * @return array[]
	 */
	private function stock_notices() {
		$response = $this->do_rest_request( 'GET', self::POLL_ROUTE, array( 'cursor' => 0 ) );
		$this->assertSame( 200, $response->get_status() );

		$data  = $response->get_data();
		$items = isset( $data['items'] ) ? $data['items'] : array();

		return array_values(
			array_filter(
				$items,
				function ( $item ) {
					return in_array( $item['type'], array( 'low_stock', 'out_of_stock' ), true );
				}
			)
		);
	}

	public function test_selling_down_to_the_threshold_records_one_low_stock_notice() {
		$product = $this->stocked_product( 5 );

		$this->sell( $product, 3 );

		$notices = $this->stock_notices();
		$this->assertCount( 1, $notices );
		$this->assertSame( 'low_stock', $notices[0]['type'] );
		$this->assertSame( 'Low stock', $notices[0]['title'] );
		$this->assertStringContainsString( 'Blue Mug', $notices[0]['message'] );
		$this->assertStringContainsString( 'Current stock: 2.', $notices[0]['message'] );
	}

	public function test_shop_managers_see_the_notice_too() {
		$product = $this->stocked_product( 5 );

		$this->sell( $product, 3 );

		wp_set_current_user( $this->shop_manager_id );
		$this->assertSame( array( 'low_stock' ), array_column( $this->stock_notices(), 'type' ) );
	}

	public function test_further_sales_while_low_record_nothing_more() {
		$product = $this->stocked_product( 5 );

		$this->sell( $product, 3 );
		$this->sell( $product );

		$this->assertCount( 1, $this->stock_notices() );
	}

	public function test_selling_the_last_unit_records_one_out_of_stock_notice() {
		$product = $this->stocked_product( 5 );

		$this->sell( $product, 3 );
		$this->sell( $product, 2 );

		$notices = $this->stock_notices();
		$this->assertSame( array( 'out_of_stock', 'low_stock' ), array_column( $notices, 'type' ) );
		$this->assertSame( 'Out of stock', $notices[0]['title'] );
		$this->assertStringContainsString( 'Blue Mug', $notices[0]['message'] );
		$this->assertStringContainsString( 'Current stock: 0.', $notices[0]['message'] );
	}

	public function test_a_notice_read_after_a_restock_still_says_what_happened_and_the_current_stock() {
		$product = $this->stocked_product( 5 );
		$this->sell( $product, 3 );
		$this->sell( $product, 2 );

		$this->restock( $product, 40 );

		$this->assertSame(
			array(
				'"Blue Mug" ran out of stock. Current stock: 40.',
				'"Blue Mug" ran low on stock. Current stock: 40.',
			),
			array_column( $this->stock_notices(), 'message' )
		);
	}

	public function test_restocking_from_zero_to_a_still_low_number_records_nothing() {
		$product = $this->stocked_product( 3 );
		$this->sell( $product, 3 );
		$this->assertSame( array( 'out_of_stock' ), array_column( $this->stock_notices(), 'type' ) );

		$this->restock( $product, 2 );
		$this->sell( $product );

		$this->assertSame( array( 'out_of_stock' ), array_column( $this->stock_notices(), 'type' ) );
	}

	public function test_restocking_above_the_threshold_lets_the_next_drop_notify_again() {
		$product = $this->stocked_product( 5 );
		$this->sell( $product, 3 );

		$this->restock( $product, 10 );
		$this->sell( $product, 8 );

		$this->assertSame( array( 'low_stock', 'low_stock' ), array_column( $this->stock_notices(), 'type' ) );

		$this->sell( $product, 2 );
		$this->restock( $product, 6 );
		$this->sell( $product, 6 );

		$this->assertSame(
			array( 'out_of_stock', 'out_of_stock', 'low_stock', 'low_stock' ),
			array_column( $this->stock_notices(), 'type' )
		);
	}

	public function test_the_product_low_stock_amount_wins_over_the_store_wide_threshold() {
		$product = $this->stocked_product( 10, array( 'low_stock_amount' => 5 ) );

		$this->sell( $product, 5 );
		$this->assertSame( array( 'low_stock' ), array_column( $this->stock_notices(), 'type' ) );

		// 5 is above the store-wide threshold (2) but not above the product's own.
		$this->sell( $product, 2 );
		$this->restock( $product, 5 );
		$this->sell( $product );

		$this->assertSame( array( 'low_stock' ), array_column( $this->stock_notices(), 'type' ) );
	}

	public function test_nothing_is_recorded_or_tracked_while_the_switch_is_off() {
		$this->set_storesuite_option( 'storesuite_notification_stock', 'no' );
		$product = $this->stocked_product( 5 );

		$this->sell( $product, 3 );
		$this->assertSame( array(), $this->stock_notices() );

		$this->set_storesuite_option( 'storesuite_notification_stock', 'yes' );
		$this->sell( $product );

		$this->assertSame( array( 'low_stock' ), array_column( $this->stock_notices(), 'type' ) );
	}

	public function test_products_without_stock_management_record_nothing() {
		$product = self::factory()->product->create( array( 'name' => 'Gift Card' ) );

		$this->sell( $product, 3 );

		$this->assertSame( array(), $this->stock_notices() );
	}

	public function test_without_the_inventory_module_the_notice_opens_the_product_edit_page() {
		$product = $this->stocked_product( 5 );

		$this->sell( $product, 5 );

		$notices = $this->stock_notices();
		$this->assertSame( 'out_of_stock', $notices[0]['type'] );
		$this->assertSame( 'http://example.org/storesuite-dashboard/edit-product/' . $product->get_id(), $notices[0]['url'] );
	}

	public function test_with_the_inventory_module_on_the_notice_opens_the_stock_list_filtered_to_the_product() {
		$this->activate_inventory_module();
		$mug      = $this->stocked_product( 5, array( 'name' => 'Mug' ) );
		$blue_mug = $this->stocked_product( 5 );

		$this->sell( $mug, 5 );
		$this->sell( $blue_mug, 5 );

		$urls = array_column( $this->stock_notices(), 'url' );
		$this->assertSame(
			array(
				'http://example.org/storesuite-dashboard/inventory/?product_id=' . $blue_mug->get_id(),
				'http://example.org/storesuite-dashboard/inventory/?product_id=' . $mug->get_id(),
			),
			$urls,
			'The list shows that product alone, not every product whose name contains its own.'
		);
	}

	public function test_a_variation_with_its_own_stock_gets_its_own_notice_opening_the_parent_edit_page() {
		$parent    = self::factory()->product->create( array( 'type' => 'variable', 'name' => 'Mug' ) );
		$variation = $this->variation_of( $parent, array( 'manage_stock' => true, 'stock_quantity' => 5 ) );

		$this->sell( $variation, 3 );

		$notices = $this->stock_notices();
		$this->assertSame( array( 'low_stock' ), array_column( $notices, 'type' ) );
		$this->assertStringContainsString( $variation->get_name(), $notices[0]['message'] );
		$this->assertSame( 'http://example.org/storesuite-dashboard/edit-product/' . $parent->get_id(), $notices[0]['url'] );
	}

	public function test_variations_sharing_the_parent_stock_raise_one_notice_for_the_parent() {
		$parent = self::factory()->product->create(
			array(
				'type'           => 'variable',
				'name'           => 'Mug',
				'manage_stock'   => true,
				'stock_quantity' => 5,
			)
		);
		$small  = $this->variation_of( $parent );
		$large  = $this->variation_of( $parent );

		$this->sell( $small, 3 );
		$this->sell( $large );

		$notices = $this->stock_notices();
		$this->assertSame( array( 'low_stock' ), array_column( $notices, 'type' ) );
		$this->assertStringContainsString( '"Mug" ran low on stock. Current stock: 1.', $notices[0]['message'] );

		$this->restock( $parent, 10 );
		$this->sell( $large, 8 );

		$this->assertSame( array( 'low_stock', 'low_stock' ), array_column( $this->stock_notices(), 'type' ) );
	}

	public function test_a_notice_for_a_deleted_product_says_so_and_links_nowhere() {
		$low = $this->stocked_product( 5 );
		$out = $this->stocked_product( 5 );
		$this->sell( $low, 3 );
		$this->sell( $out, 5 );

		$low->delete( true );
		$out->delete( true );

		$notices = $this->stock_notices();
		$this->assertSame( array( 'out_of_stock', 'low_stock' ), array_column( $notices, 'type' ) );
		$this->assertSame( 'A product ran out of stock (product no longer exists).', $notices[0]['message'] );
		$this->assertSame( 'A product ran low on stock (product no longer exists).', $notices[1]['message'] );
		$this->assertSame( array( '', '' ), array_column( $notices, 'url' ) );
	}

	/**
	 * A published variation of a variable product.
	 *
	 * @param \WC_Product $parent Variable product.
	 * @param array      $props  Variation props, e.g. manage_stock and stock_quantity.
	 * @return \WC_Product_Variation
	 */
	private function variation_of( $parent, array $props = array() ) {
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '10' );
		$variation->set_props( $props );
		$variation->save();

		return $variation;
	}

	/**
	 * Switch the Inventory Manager module on. The suite loads WooCommerce
	 * directly, so it is listed as an active plugin to meet the module's
	 * requirement. The module manager memoizes discovery (and includes each
	 * bundled module only once), and earlier tests may have left it holding
	 * fixture modules, so it discovers again with the module registered;
	 * tear_down() puts the previous registry back.
	 *
	 * @return void
	 */
	private function activate_inventory_module() {
		$this->saved_module_registry = $this->swap_module_registry( false, array() );

		$module = new \PluginizeLab\StoreSuite\Modules\InventoryManager\Module( STORESUITE_DIR . '/modules/inventory-manager/module.php' );
		add_filter(
			'storesuite_register_modules',
			function ( $registered ) use ( $module ) {
				$registered['inventory-manager'] = $module;
				return $registered;
			}
		);

		add_filter(
			'option_active_plugins',
			function ( $plugins ) {
				$plugins   = is_array( $plugins ) ? $plugins : array();
				$plugins[] = 'woocommerce/woocommerce.php';
				return array_unique( $plugins );
			}
		);

		update_option( 'storesuite_active_modules', array( 'inventory-manager' ) );
	}
}
