<?php
/**
 * Inventory Manager REST tests: permissions, the stock list, single and bulk
 * stock updates, the movement log feed, and the cached low-stock feed.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\InventoryManager;

use PluginizeLab\StoreSuite\Cache;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Installer;
use PluginizeLab\StoreSuite\Modules\InventoryManager\RestController;
use PluginizeLab\StoreSuite\Modules\InventoryManager\StockLog;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Tests for the storesuite/v1/inventory endpoints, dispatched through a real
 * REST server. The routes normally register from Module::boot(); the module
 * is not active in the test install, so each test registers them on
 * rest_api_init the same way boot() does.
 */
class RestControllerTest extends WP_UnitTestCase {

	/**
	 * User with manage_woocommerce (passes storesuite_current_user_can).
	 *
	 * @var int
	 */
	private static $shop_manager_id;

	/**
	 * User without inventory access.
	 *
	 * @var int
	 */
	private static $customer_id;

	/**
	 * Create shared users once for the class.
	 *
	 * @param \WP_UnitTest_Factory $factory Fixture factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$shop_manager_id = $factory->user->create( array( 'role' => 'shop_manager' ) );
		self::$customer_id     = $factory->user->create( array( 'role' => 'customer' ) );
	}

	/**
	 * Fresh REST server with the inventory routes; clean log + cache.
	 */
	public function set_up() {
		parent::set_up();

		global $wpdb, $wp_rest_server;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'DELETE FROM ' . Installer::stock_log_table() );
		Cache::delete( RestController::CACHE_KEY );

		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		add_action(
			'rest_api_init',
			function () {
				( new RestController() )->register_routes();
			}
		);

		wp_set_current_user( self::$shop_manager_id );
	}

	/**
	 * Drop the REST server global.
	 */
	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		parent::tear_down();
	}

	/**
	 * Dispatch a request through the real REST server.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route below /storesuite/v1.
	 * @param array  $params Request params.
	 * @return \WP_REST_Response
	 */
	private function dispatch( $method, $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/storesuite/v1' . $route );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Create a published, stock-managed product.
	 *
	 * @param string $title Product name.
	 * @param int    $qty   Stock quantity.
	 * @return WC_Product_Simple
	 */
	private function create_product( $title, $qty ) {
		$product = new WC_Product_Simple();
		$product->set_name( $title );
		$product->set_regular_price( '10' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $qty );
		$product->save();

		return $product;
	}

	/**
	 * Create a published product without stock management, its stock status
	 * set by hand.
	 *
	 * @param string $title  Product name.
	 * @param string $status Stock status.
	 * @param array  $props  Optional product props (e.g. status, sku).
	 * @return WC_Product_Simple
	 */
	private function create_unmanaged_product( $title, $status = 'instock', array $props = array() ) {
		$product = new WC_Product_Simple();
		$product->set_name( $title );
		$product->set_regular_price( '10' );
		$product->set_manage_stock( false );
		$product->set_stock_status( $status );
		$product->set_props( $props );
		$product->save();

		return $product;
	}

	/**
	 * Create a published variable product.
	 *
	 * @param string   $title Product name.
	 * @param int|null $qty   Parent-level stock; null leaves stock to the variations.
	 * @param array    $props Optional product props (e.g. status).
	 * @return WC_Product_Variable
	 */
	private function create_variable_product( $title, $qty = null, array $props = array() ) {
		$product = new WC_Product_Variable();
		$product->set_name( $title );
		$product->set_manage_stock( null !== $qty );
		if ( null !== $qty ) {
			$product->set_stock_quantity( $qty );
		}
		$product->set_props( $props );
		$product->save();

		return $product;
	}

	/**
	 * Create a published variation.
	 *
	 * @param WC_Product_Variable $parent Parent product.
	 * @param int|null            $qty    Own stock; null for no stock management of its own.
	 * @param string              $status Stock status set by hand when unmanaged.
	 * @return WC_Product_Variation
	 */
	private function create_variation( $parent, $qty = null, $status = 'instock' ) {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '5' );
		$variation->set_manage_stock( null !== $qty );
		if ( null !== $qty ) {
			$variation->set_stock_quantity( $qty );
		} else {
			$variation->set_stock_status( $status );
		}
		$variation->save();

		return $variation;
	}

	/**
	 * The IDs of the listed items, sorted.
	 *
	 * @param array $params List route params.
	 * @return int[]
	 */
	private function listed_ids( array $params = array() ) {
		$ids = wp_list_pluck( $this->dispatch( 'GET', '/inventory', $params )->get_data()['items'], 'id' );
		sort( $ids );

		return $ids;
	}

	/*
	|-----------------------------------------------------------------------
	| Permissions
	|-----------------------------------------------------------------------
	*/

	public function test_inventory_routes_require_the_manage_inventory_area() {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->dispatch( 'GET', '/inventory' )->get_status() );

		wp_set_current_user( self::$customer_id );
		$this->assertSame( 403, $this->dispatch( 'GET', '/inventory' )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'GET', '/inventory/log' )->get_status() );
		$this->assertSame( 403, $this->dispatch( 'GET', '/inventory/low-stock' )->get_status() );

		wp_set_current_user( self::$shop_manager_id );
		$this->assertSame( 200, $this->dispatch( 'GET', '/inventory' )->get_status(), 'manage_woocommerce holders pass every StoreSuite area.' );
	}

	/*
	|-----------------------------------------------------------------------
	| GET /inventory
	|-----------------------------------------------------------------------
	*/

	public function test_list_returns_items_low_total_and_pagination_headers() {
		$this->create_product( 'Healthy', 10 );
		$this->create_product( 'Nearly Gone', 1 ); // Below the default threshold of 2.

		$response = $this->dispatch( 'GET', '/inventory' );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 2, $data['total'] );
		$this->assertCount( 2, $data['items'] );
		$this->assertSame( 1, $data['totals']['low'], 'The low-stock banner total counts only low items.' );

		$headers = $response->get_headers();
		$this->assertSame( '2', $headers['X-WP-Total'] );
		$this->assertSame( '1', $headers['X-WP-TotalPages'] );
	}

	public function test_list_holds_products_without_stock_management_with_an_empty_quantity() {
		$this->create_product( 'Counted', 5 );
		$marked = $this->create_unmanaged_product( 'Marked Out', 'outofstock' );

		$data = $this->dispatch( 'GET', '/inventory', array( 'stock_status' => 'outofstock' ) )->get_data();

		$this->assertSame( 1, $data['total'] );
		$item = $data['items'][0];
		$this->assertSame( $marked->get_id(), $item['id'] );
		$this->assertFalse( $item['managed'] );
		$this->assertSame( 'outofstock', $item['stock_status'] );
		$this->assertSame( '', $item['stock_qty'] );
		$this->assertSame( '', $item['low_stock'] );
		$this->assertFalse( $item['is_low'] );

		$all = $this->dispatch( 'GET', '/inventory' )->get_data();
		$this->assertSame( 2, $all['total'] );
		$by_name = array_column( $all['items'], null, 'name' );
		$this->assertTrue( $by_name['Counted']['managed'] );
		$this->assertSame( 5, $by_name['Counted']['stock_qty'] );
	}

	public function test_a_variable_product_is_listed_once_as_its_parent_or_its_variations() {
		// Stock kept on the parent: one row, the parent's.
		$shared = $this->create_variable_product( 'Shared Stock', 6 );
		$this->create_variation( $shared );
		$this->create_variation( $shared );

		// Stock kept per variation (or not at all): one row per variation.
		$split  = $this->create_variable_product( 'Split Stock' );
		$counted = $this->create_variation( $split, 3 );
		$marked  = $this->create_variation( $split, null, 'onbackorder' );

		$this->assertSame(
			array( $shared->get_id(), $counted->get_id(), $marked->get_id() ),
			$this->listed_ids()
		);

		$items = array_column( $this->dispatch( 'GET', '/inventory' )->get_data()['items'], null, 'id' );
		$this->assertTrue( $items[ $shared->get_id() ]['managed'] );
		$this->assertSame( 6, $items[ $shared->get_id() ]['stock_qty'] );
		$this->assertTrue( $items[ $counted->get_id() ]['managed'] );
		$this->assertFalse( $items[ $marked->get_id() ]['managed'] );
		$this->assertSame( 'onbackorder', $items[ $marked->get_id() ]['stock_status'] );
	}

	public function test_a_variation_with_its_own_count_is_listed_under_a_parent_that_keeps_stock() {
		$parent = $this->create_variable_product( 'Shared Stock', 6 );
		$this->create_variation( $parent );
		$own = $this->create_variation( $parent, 2 );

		$this->assertSame( array( $parent->get_id(), $own->get_id() ), $this->listed_ids() );
	}

	public function test_list_leaves_out_unpublished_products_and_types_without_stock() {
		$listed = $this->create_unmanaged_product( 'Listed' );
		$this->create_unmanaged_product( 'Draft', 'instock', array( 'status' => 'draft' ) );
		$this->create_unmanaged_product( 'Private', 'outofstock', array( 'status' => 'private' ) );
		$draft_parent = $this->create_variable_product( 'Draft Variable', null, array( 'status' => 'draft' ) );
		$this->create_variation( $draft_parent, 4 );

		$grouped = new \WC_Product_Grouped();
		$grouped->set_name( 'Grouped' );
		$grouped->set_children( array( $listed->get_id() ) );
		$grouped->save();

		$external = new \WC_Product_External();
		$external->set_name( 'External' );
		$external->set_product_url( 'https://example.com/' );
		$external->save();

		$this->assertSame( array( $listed->get_id() ), $this->listed_ids() );
	}

	public function test_low_total_and_low_only_count_stock_managed_items_only() {
		$low = $this->create_product( 'Nearly Gone', 1 );
		$this->create_product( 'Healthy', 10 );
		$this->create_unmanaged_product( 'Marked Out', 'outofstock' );
		$imported = $this->create_unmanaged_product( 'Marked In' );
		// A quantity left behind from before stock management was switched
		// off (an import, another plugin) is not a count.
		update_post_meta( $imported->get_id(), '_stock', '0' );

		$data = $this->dispatch( 'GET', '/inventory' )->get_data();
		$this->assertSame( 4, $data['total'] );
		$this->assertSame( 1, $data['totals']['low'] );

		$this->assertSame( array( $low->get_id() ), $this->listed_ids( array( 'low_only' => true ) ) );
	}

	public function test_list_low_only_filter() {
		$this->create_product( 'Healthy', 10 );
		$low = $this->create_product( 'Nearly Gone', 1 );

		$data = $this->dispatch( 'GET', '/inventory', array( 'low_only' => true ) )->get_data();

		$this->assertSame( 1, $data['total'] );
		$this->assertSame( $low->get_id(), $data['items'][0]['id'] );
	}

	/*
	|-----------------------------------------------------------------------
	| POST /inventory/{id}/stock
	|-----------------------------------------------------------------------
	*/

	public function test_set_item_stock_updates_logs_and_returns_the_fresh_item() {
		$product = $this->create_product( 'Adjustable', 3 );

		$response = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'qty' => 9 ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 9, $data['item']['stock_qty'] );
		$this->assertSame( 9, wc_get_product( $product->get_id() )->get_stock_quantity() );

		$log = StockLog::query( array( 'product_id' => $product->get_id() ) );
		$this->assertSame( 'manual', $log['items'][0]['change_type'] );
	}

	public function test_set_item_stock_refuses_a_quantity_for_a_product_without_stock_management() {
		$product = $this->create_unmanaged_product( 'Marked Out', 'outofstock' );

		$response = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'qty' => 9 ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'storesuite_stock_not_managed', $response->as_error()->get_error_code() );
		$this->assertSame( 'Stock is not managed for this product.', $response->as_error()->get_error_message() );

		$fresh = wc_get_product( $product->get_id() );
		$this->assertFalse( $fresh->get_manage_stock(), 'The inventory screen never switches stock management on.' );
		$this->assertNull( $fresh->get_stock_quantity() );
		$this->assertSame( 'outofstock', $fresh->get_stock_status() );
		$this->assertSame( 0, StockLog::query( array( 'product_id' => $product->get_id() ) )['total'] );
	}

	public function test_set_item_stock_returns_400_for_unknown_products() {
		$response = $this->dispatch( 'POST', '/inventory/999999/stock', array( 'qty' => 9 ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'storesuite_no_product', $response->as_error()->get_error_code() );
	}

	/*
	|-----------------------------------------------------------------------
	| POST /inventory/bulk
	|-----------------------------------------------------------------------
	*/

	public function test_bulk_update_supports_set_increase_and_decrease() {
		$a = $this->create_product( 'Bulk A', 5 );
		$b = $this->create_product( 'Bulk B', 5 );

		$data = $this->dispatch(
			'POST',
			'/inventory/bulk',
			array(
				'ids' => array( $a->get_id(), $b->get_id() ),
				'op'  => 'increase',
				'qty' => 3,
			)
		)->get_data();
		$this->assertSame( 2, $data['updated'] );
		$this->assertSame( 8, wc_get_product( $a->get_id() )->get_stock_quantity() );
		$this->assertSame( 8, wc_get_product( $b->get_id() )->get_stock_quantity() );

		$this->dispatch(
			'POST',
			'/inventory/bulk',
			array(
				'ids' => array( $a->get_id() ),
				'op'  => 'decrease',
				'qty' => 100,
			)
		);
		$this->assertSame( 0, wc_get_product( $a->get_id() )->get_stock_quantity(), 'Decrease clamps at zero.' );

		$this->dispatch(
			'POST',
			'/inventory/bulk',
			array(
				'ids' => array( $b->get_id() ),
				'op'  => 'set',
				'qty' => 1,
			)
		);
		$this->assertSame( 1, wc_get_product( $b->get_id() )->get_stock_quantity() );

		// Bulk changes are logged with their own change type.
		$log = StockLog::query( array( 'product_id' => $a->get_id() ) );
		$this->assertSame( 'bulk', $log['items'][0]['change_type'] );
	}

	public function test_bulk_update_skips_products_without_stock_management_and_says_so() {
		$a        = $this->create_product( 'Bulk A', 5 );
		$b        = $this->create_product( 'Bulk B', 1 );
		$c        = $this->create_product( 'Bulk C', 0 );
		$marked   = $this->create_unmanaged_product( 'Marked Out', 'outofstock' );
		$unlisted = $this->create_unmanaged_product( 'Marked In' );

		$response = $this->dispatch(
			'POST',
			'/inventory/bulk',
			array(
				'ids' => array( $a->get_id(), $marked->get_id(), $b->get_id(), $unlisted->get_id(), $c->get_id() ),
				'op'  => 'increase',
				'qty' => 2,
			)
		);
		$data = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 3, $data['updated'] );
		$this->assertSame( 2, $data['skipped'] );
		$this->assertSame( '3 products updated. 2 skipped because their stock is not managed.', $data['message'] );

		$this->assertSame( 7, wc_get_product( $a->get_id() )->get_stock_quantity() );
		$this->assertSame( 2, wc_get_product( $c->get_id() )->get_stock_quantity() );
		foreach ( array( $marked, $unlisted ) as $product ) {
			$fresh = wc_get_product( $product->get_id() );
			$this->assertFalse( $fresh->get_manage_stock() );
			$this->assertNull( $fresh->get_stock_quantity() );
		}
		$this->assertSame( 'outofstock', wc_get_product( $marked->get_id() )->get_stock_status() );
	}

	public function test_bulk_update_message_leaves_out_the_skip_note_when_nothing_was_skipped() {
		$a = $this->create_product( 'Bulk A', 5 );

		$data = $this->dispatch(
			'POST',
			'/inventory/bulk',
			array(
				'ids' => array( $a->get_id() ),
				'op'  => 'set',
				'qty' => 2,
			)
		)->get_data();

		$this->assertSame( 0, $data['skipped'] );
		$this->assertSame( '1 product updated.', $data['message'] );
	}

	public function test_bulk_update_skips_unknown_ids_and_rejects_an_empty_selection() {
		$a = $this->create_product( 'Bulk A', 5 );

		$data = $this->dispatch(
			'POST',
			'/inventory/bulk',
			array(
				'ids' => array( $a->get_id(), 999999 ),
				'op'  => 'set',
				'qty' => 2,
			)
		)->get_data();
		$this->assertSame( 1, $data['updated'], 'Unknown IDs are skipped, not counted.' );

		$response = $this->dispatch( 'POST', '/inventory/bulk', array( 'ids' => array() ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'storesuite_no_products', $response->as_error()->get_error_code() );
	}

	/*
	|-----------------------------------------------------------------------
	| GET /inventory/log
	|-----------------------------------------------------------------------
	*/

	public function test_log_rows_are_enriched_with_product_and_user_names() {
		$product = $this->create_product( 'Logged', 5 );
		$this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'qty' => 4 ) );

		$data = $this->dispatch( 'GET', '/inventory/log', array( 'product' => $product->get_id() ) )->get_data();

		$this->assertSame( 1, $data['total'] );
		$row = $data['items'][0];
		$this->assertSame( 'Logged', $row['product_name'] );
		$this->assertSame( get_userdata( self::$shop_manager_id )->display_name, $row['user_name'] );
		$this->assertSame( 5, $row['qty_before'] );
		$this->assertSame( 4, $row['qty_after'] );
	}

	/*
	|-----------------------------------------------------------------------
	| GET /inventory/low-stock (cached feed)
	|-----------------------------------------------------------------------
	*/

	public function test_low_stock_feed_lists_low_items_and_primes_the_cache() {
		$this->create_product( 'Healthy', 10 );
		$low = $this->create_product( 'Nearly Gone', 1 );

		$data = $this->dispatch( 'GET', '/inventory/low-stock' )->get_data();

		$this->assertCount( 1, $data );
		$this->assertSame( $low->get_id(), $data[0]['id'] );
		$this->assertTrue( Cache::has( RestController::CACHE_KEY ), 'The feed result is cached for the dashboard widget.' );
	}

	public function test_low_stock_feed_serves_from_cache_until_a_stock_change_busts_it() {
		$product = $this->create_product( 'Nearly Gone', 1 );

		// Poison the cache on purpose: a cached response must win…
		Cache::set( RestController::CACHE_KEY, array( array( 'id' => 424242 ) ), HOUR_IN_SECONDS );
		$data = $this->dispatch( 'GET', '/inventory/low-stock' )->get_data();
		$this->assertSame( 424242, $data[0]['id'] );

		// …until any stock change busts it via the registered hooks.
		RestController::register_cache_busting();
		wc_update_product_stock( $product, 0 );
		$this->assertFalse( Cache::has( RestController::CACHE_KEY ) );

		$data = $this->dispatch( 'GET', '/inventory/low-stock' )->get_data();
		$this->assertSame( $product->get_id(), $data[0]['id'] );
	}
}
