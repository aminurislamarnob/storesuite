<?php
/**
 * Inventory Manager REST tests: permissions, the stock list, single and bulk
 * stock updates and the movement log feed.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\InventoryManager;

use PluginizeLab\StoreSuite\Modules\InventoryManager\Installer;
use PluginizeLab\StoreSuite\Modules\InventoryManager\RestController;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Settings;
use PluginizeLab\StoreSuite\Modules\InventoryManager\StockLog;
use PluginizeLab\StoreSuite\Modules\InventoryManager\StockRepository;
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
	 * What the stock list says about one product's low state: the Low
	 * threshold column, the row highlight, the banner total and the
	 * "Low stock only" result.
	 *
	 * @param int $id Product ID.
	 * @return array{low_stock:mixed,is_low:mixed,banner_total:int,low_only_ids:int[]}
	 */
	private function low_stock_view( $id ) {
		$all = $this->dispatch( 'GET', '/inventory' )->get_data();
		$row = wp_list_filter( $all['items'], array( 'id' => $id ) );
		$row = reset( $row );

		$low_only = $this->dispatch( 'GET', '/inventory', array( 'low_only' => true ) )->get_data();

		return array(
			'low_stock'    => $row['low_stock'],
			'is_low'       => $row['is_low'],
			'banner_total' => $all['totals']['low'],
			'low_only_ids' => wp_list_pluck( $low_only['items'], 'id' ),
		);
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
		$this->create_product( 'Nearly Gone', 1 ); // Below WooCommerce's default store-wide threshold of 2.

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
		$draft = $this->create_unmanaged_product( 'Draft', 'instock', array( 'status' => 'draft' ) );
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
		$this->assertTrue( StockRepository::is_listed_product( $listed ) );
		$this->assertFalse( StockRepository::is_listed_product( $draft ) );
		$this->assertFalse( StockRepository::is_listed_product( $external ) );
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

	public function test_a_product_without_its_own_amount_is_low_at_the_woocommerce_store_wide_threshold() {
		// A value saved for the module's former "Default low-stock threshold" is ignored.
		update_option( Settings::OPTION_KEY, array( 'low_stock_default_threshold' => 10 ) );
		$product = $this->create_product( 'Four Left', 4 );

		update_option( 'woocommerce_notify_low_stock_amount', 3 );
		$this->assertSame(
			array(
				'low_stock'    => 3,
				'is_low'       => false,
				'banner_total' => 0,
				'low_only_ids' => array(),
			),
			$this->low_stock_view( $product->get_id() ),
			'Above the store-wide threshold: not low.'
		);

		update_option( 'woocommerce_notify_low_stock_amount', 5 );
		$this->assertSame(
			array(
				'low_stock'    => 5,
				'is_low'       => true,
				'banner_total' => 1,
				'low_only_ids' => array( $product->get_id() ),
			),
			$this->low_stock_view( $product->get_id() ),
			'Raising the store-wide threshold makes the same product low.'
		);
	}

	public function test_a_products_own_low_stock_amount_wins_over_the_store_wide_threshold() {
		update_option( 'woocommerce_notify_low_stock_amount', 5 );

		$earlier = $this->create_product( 'Warns Earlier', 7 );
		$earlier->set_low_stock_amount( 8 );
		$earlier->save();

		$later = $this->create_product( 'Warns Later', 3 );
		$later->set_low_stock_amount( 1 );
		$later->save();

		$this->assertSame(
			array(
				'low_stock'    => 8,
				'is_low'       => true,
				'banner_total' => 1,
				'low_only_ids' => array( $earlier->get_id() ),
			),
			$this->low_stock_view( $earlier->get_id() ),
			'Its own amount (8) makes 7 in stock low, above the store-wide 5.'
		);
		$this->assertSame(
			array(
				'low_stock'    => 1,
				'is_low'       => false,
				'banner_total' => 1,
				'low_only_ids' => array( $earlier->get_id() ),
			),
			$this->low_stock_view( $later->get_id() ),
			'Its own amount (1) keeps 3 in stock out of the low list, below the store-wide 5.'
		);
	}

	public function test_a_variation_without_its_own_amount_is_low_at_its_parents_amount() {
		update_option( 'woocommerce_notify_low_stock_amount', 2 );

		$parent = $this->create_variable_product( 'Shared Stock', 50 );
		$parent->set_low_stock_amount( 10 );
		$parent->save();
		$variation = $this->create_variation( $parent, 5 );

		$this->assertSame(
			array(
				'low_stock'    => 10,
				'is_low'       => true,
				'banner_total' => 1,
				'low_only_ids' => array( $variation->get_id() ),
			),
			$this->low_stock_view( $variation->get_id() ),
			'As in WooCommerce: the variation\'s own amount, else its parent\'s (10), else the store-wide 2.'
		);
	}

	/*
	|-----------------------------------------------------------------------
	| GET /inventory — sorting
	|-----------------------------------------------------------------------
	*/

	/**
	 * A catalogue for the sort tests: four counted products, two of them
	 * tied, and two without a quantity, one of which still carries a `_stock`
	 * value from before its stock management was switched off.
	 */
	private function create_sort_catalogue() {
		$this->create_product( 'Elder', 7 );
		$this->create_unmanaged_product( 'Fig', 'outofstock' );
		$this->create_product( 'Apple', 7 );
		$this->create_product( 'Cherry', -2 ); // Sold on backorder.
		$banana = $this->create_unmanaged_product( 'Banana' );
		update_post_meta( $banana->get_id(), '_stock', '0' );
		$this->create_product( 'Date', 0 );
	}

	/**
	 * The listed names, page by page.
	 *
	 * @param array $params   List route params.
	 * @param int   $per_page Rows per page.
	 * @return string[][]
	 */
	private function listed_pages( array $params, $per_page ) {
		$pages = array();
		$page  = 1;
		do {
			$data    = $this->dispatch( 'GET', '/inventory', $params + array( 'page' => $page, 'per_page' => $per_page ) )->get_data();
			$pages[] = wp_list_pluck( $data['items'], 'name' );
			++$page;
		} while ( $page <= $data['total_pages'] );

		return $pages;
	}

	public function test_sorting_by_stock_lowest_first_lists_rows_without_a_quantity_last_across_pages() {
		$this->create_sort_catalogue();

		$this->assertSame(
			array(
				array( 'Cherry', 'Date', 'Apple', 'Elder' ),
				array( 'Banana', 'Fig' ),
			),
			$this->listed_pages(
				array(
					'orderby' => 'stock',
					'order'   => 'asc',
				),
				4
			),
			'Lowest stock first, ties by name; rows without a quantity come last, by name.'
		);
	}

	public function test_sorting_by_stock_highest_first_still_lists_rows_without_a_quantity_last() {
		$this->create_sort_catalogue();

		$this->assertSame(
			array(
				array( 'Apple', 'Elder', 'Date', 'Cherry' ),
				array( 'Banana', 'Fig' ),
			),
			$this->listed_pages(
				array(
					'orderby' => 'stock',
					'order'   => 'desc',
				),
				4
			)
		);
	}

	public function test_the_list_is_sorted_by_name_a_to_z_unless_asked_otherwise() {
		$this->create_sort_catalogue();

		$this->assertSame(
			array(
				array( 'Apple', 'Banana', 'Cherry', 'Date' ),
				array( 'Elder', 'Fig' ),
			),
			$this->listed_pages( array(), 4 ),
			'Name A to Z by default.'
		);
		$this->assertSame(
			array(
				array( 'Fig', 'Elder', 'Date', 'Cherry' ),
				array( 'Banana', 'Apple' ),
			),
			$this->listed_pages(
				array(
					'orderby' => 'name',
					'order'   => 'desc',
				),
				4
			),
			'Name Z to A.'
		);
	}

	public function test_the_sort_applies_to_the_searched_and_filtered_list() {
		$this->create_sort_catalogue();
		$sort = array(
			'orderby' => 'stock',
			'order'   => 'desc',
		);

		$this->assertSame(
			array( array( 'Date', 'Cherry', 'Fig' ) ),
			$this->listed_pages( $sort + array( 'stock_status' => 'outofstock' ), 20 ),
			'Out of stock, highest stock first, the product marked out of stock by hand last.'
		);
		$this->assertSame(
			array( array( 'Date', 'Cherry' ) ),
			$this->listed_pages( $sort + array( 'low_only' => true ), 20 )
		);
		$this->assertSame(
			array( array( 'Apple', 'Date', 'Banana' ) ),
			$this->listed_pages( $sort + array( 'search' => 'a' ), 20 )
		);
	}

	public function test_the_list_filters_to_exactly_one_product_and_names_it() {
		$mug  = $this->create_product( 'Mug', 5 );
		$blue = $this->create_product( 'Blue Mug', 5 );

		$this->assertSame( array( $mug->get_id(), $blue->get_id() ), $this->listed_ids( array( 'search' => 'Mug' ) ), 'A search matches part of a name.' );

		$data = $this->dispatch( 'GET', '/inventory', array( 'product' => $mug->get_id() ) )->get_data();
		$this->assertSame( array( $mug->get_id() ), wp_list_pluck( $data['items'], 'id' ) );
		$this->assertSame( 1, $data['total'] );
		$this->assertSame(
			array(
				'id'   => $mug->get_id(),
				'name' => 'Mug',
			),
			$data['product'],
			'The list names the product it is filtered to.'
		);

		$this->assertSame(
			array(),
			$this->listed_ids(
				array(
					'product'      => $mug->get_id(),
					'stock_status' => 'outofstock',
				)
			),
			'The product filter works together with the others.'
		);
		$this->assertNull( $this->dispatch( 'GET', '/inventory' )->get_data()['product'] );
	}

	public function test_the_list_refuses_a_sort_it_does_not_know() {
		$this->assertSame( 400, $this->dispatch( 'GET', '/inventory', array( 'orderby' => 'price' ) )->get_status() );
		$this->assertSame( 400, $this->dispatch( 'GET', '/inventory', array( 'order' => 'sideways' ) )->get_status() );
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

	public function test_a_row_save_answers_with_the_low_stock_total_for_the_banner() {
		update_option( 'woocommerce_notify_low_stock_amount', 2 );
		$this->create_product( 'Already Low', 1 );
		$product = $this->create_product( 'Adjustable', 10 );
		$route   = '/inventory/' . $product->get_id() . '/stock';

		$this->assertSame( array( 'low' => 2 ), $this->dispatch( 'POST', $route, array( 'qty' => 2 ) )->get_data()['totals'] );
		$this->assertSame( array( 'low' => 1 ), $this->dispatch( 'POST', $route, array( 'low_stock_amount' => 1 ) )->get_data()['totals'] );
		$this->assertSame(
			array( 'low' => 1 ),
			$this->dispatch( 'GET', '/inventory', array( 'search' => 'Adjustable' ) )->get_data()['totals'],
			'The same total the list gives, whatever the list is filtered to.'
		);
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

	public function test_set_item_stock_changes_the_status_of_a_product_without_stock_management() {
		$product = $this->create_unmanaged_product( 'Paper Card' );

		$response = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'stock_status' => 'outofstock' ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'outofstock', $data['item']['stock_status'] );
		$this->assertFalse( $data['item']['managed'] );

		$fresh = wc_get_product( $product->get_id() );
		$this->assertSame( 'outofstock', $fresh->get_stock_status() );
		$this->assertFalse( $fresh->get_manage_stock(), 'The inventory screen never switches stock management on.' );
	}

	public function test_a_status_change_is_logged_with_who_made_it_and_the_old_and_new_status() {
		$product = $this->create_unmanaged_product( 'Paper Card' );

		$this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'stock_status' => 'outofstock' ) );

		$log = $this->dispatch( 'GET', '/inventory/log', array( 'product' => $product->get_id() ) )->get_data();
		$this->assertSame( 1, $log['total'] );
		$row = $log['items'][0];
		$this->assertSame( 'status', $row['change_type'] );
		$this->assertSame( 'Status change', $row['change_type_label'] );
		$this->assertNull( $row['qty_before'] );
		$this->assertNull( $row['qty_after'] );
		$this->assertSame( 'In stock', $row['status_before'] );
		$this->assertSame( 'Out of stock', $row['status_after'] );
		$this->assertSame( get_userdata( self::$shop_manager_id )->display_name, $row['user_name'] );
		$this->assertNotEmpty( $row['created_at'] );
	}

	public function test_log_rows_other_than_status_changes_carry_no_status() {
		$product = $this->create_product( 'Counted', 5 );
		$this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'qty' => 4 ) );

		$row = $this->dispatch( 'GET', '/inventory/log', array( 'product' => $product->get_id() ) )->get_data()['items'][0];

		$this->assertNull( $row['status_before'] );
		$this->assertNull( $row['status_after'] );
	}

	public function test_setting_the_status_a_product_already_has_logs_nothing() {
		$product = $this->create_unmanaged_product( 'Paper Card', 'onbackorder' );

		$response = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'stock_status' => 'onbackorder' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'onbackorder', $response->get_data()['item']['stock_status'] );
		$this->assertSame( 0, StockLog::query( array( 'product_id' => $product->get_id() ) )['total'] );
	}

	public function test_a_status_change_logs_nothing_while_the_stock_log_is_off() {
		update_option( Settings::OPTION_KEY, array( 'enable_stock_log' => false ) );
		$product = $this->create_unmanaged_product( 'Paper Card' );

		$response = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'stock_status' => 'outofstock' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'outofstock', wc_get_product( $product->get_id() )->get_stock_status() );
		$this->assertSame( 0, StockLog::query( array( 'product_id' => $product->get_id() ) )['total'] );
	}

	public function test_set_item_stock_refuses_a_status_for_a_stock_managed_product() {
		$product = $this->create_product( 'Counted', 5 );

		$response = $this->dispatch(
			'POST',
			'/inventory/' . $product->get_id() . '/stock',
			array(
				'qty'          => 0,
				'stock_status' => 'onbackorder',
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'storesuite_stock_managed', $response->as_error()->get_error_code() );

		$fresh = wc_get_product( $product->get_id() );
		$this->assertSame( 5, $fresh->get_stock_quantity(), 'A refused request writes nothing, not even the fields it may change.' );
		$this->assertSame( 'instock', $fresh->get_stock_status() );
		$this->assertSame( 0, StockLog::query( array( 'product_id' => $product->get_id() ) )['total'] );
	}

	public function test_set_item_stock_changes_the_status_of_a_variation_without_stock_management() {
		$parent    = $this->create_variable_product( 'Split Stock' );
		$variation = $this->create_variation( $parent, null, 'instock' );

		$response = $this->dispatch( 'POST', '/inventory/' . $variation->get_id() . '/stock', array( 'stock_status' => 'onbackorder' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'onbackorder', wc_get_product( $variation->get_id() )->get_stock_status() );
		$this->assertSame( 1, StockLog::query( array( 'product_id' => $variation->get_id() ) )['total'] );
	}

	public function test_set_item_stock_refuses_a_status_for_a_variation_that_follows_its_parents_stock() {
		$parent    = $this->create_variable_product( 'Shared Stock', 6 );
		$variation = $this->create_variation( $parent );

		$response = $this->dispatch( 'POST', '/inventory/' . $variation->get_id() . '/stock', array( 'stock_status' => 'outofstock' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'storesuite_stock_managed', $response->as_error()->get_error_code() );
		$this->assertSame( 'instock', wc_get_product( $variation->get_id() )->get_stock_status() );
		$this->assertSame( 0, StockLog::query( array( 'product_id' => $variation->get_id() ) )['total'] );
	}

	public function test_set_item_stock_refuses_a_request_without_a_change() {
		$product = $this->create_unmanaged_product( 'Paper Card' );

		$response = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'storesuite_nothing_to_update', $response->as_error()->get_error_code() );
	}

	public function test_set_item_stock_refuses_an_unknown_stock_status() {
		$product = $this->create_unmanaged_product( 'Paper Card' );

		$response = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'stock_status' => 'discontinued' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'instock', wc_get_product( $product->get_id() )->get_stock_status() );
	}

	public function test_a_rows_own_low_stock_amount_can_be_set_and_the_row_comes_back_low() {
		update_option( 'woocommerce_notify_low_stock_amount', 2 );
		$product = $this->create_product( 'Five Left', 5 );

		$response = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'low_stock_amount' => 6 ) );
		$item     = $response->get_data()['item'];

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 6, $item['low_stock_amount'], 'The row carries its own amount for the input.' );
		$this->assertSame( 6, $item['low_stock'] );
		$this->assertTrue( $item['is_low'], 'Five left is at or below its own amount of six.' );
		$this->assertSame( 5, $item['stock_qty'], 'The quantity was not sent, so it stays.' );
		$this->assertSame( 6, wc_get_product( $product->get_id() )->get_low_stock_amount() );
	}

	public function test_clearing_a_rows_own_low_stock_amount_brings_back_the_store_wide_threshold() {
		update_option( 'woocommerce_notify_low_stock_amount', 3 );
		$product = $this->create_product( 'Five Left', 5 );
		$product->set_low_stock_amount( 8 );
		$product->save();

		$item = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'low_stock_amount' => '' ) )->get_data()['item'];

		$this->assertSame( '', $item['low_stock_amount'], 'No amount of its own any more.' );
		$this->assertSame( 3, $item['low_stock'], 'The row shows the store-wide number.' );
		$this->assertFalse( $item['is_low'] );
		$this->assertSame( '', wc_get_product( $product->get_id() )->get_low_stock_amount() );
	}

	public function test_a_low_stock_amount_that_is_not_a_whole_number_of_zero_or_more_is_refused() {
		$product = $this->create_product( 'Five Left', 5 );
		$product->set_low_stock_amount( 4 );
		$product->save();

		foreach ( array( 'abc', -1, '2.5' ) as $amount ) {
			$response = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'low_stock_amount' => $amount ) );

			$this->assertSame( 400, $response->get_status(), "Amount {$amount} is refused." );
			$this->assertSame( 'rest_invalid_param', $response->as_error()->get_error_code() );
		}
		$this->assertSame( 4, wc_get_product( $product->get_id() )->get_low_stock_amount() );

		$this->assertSame(
			0,
			$this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'low_stock_amount' => '0' ) )->get_data()['item']['low_stock'],
			'Zero is an amount of its own, not a cleared one.'
		);
	}

	public function test_a_rows_backorder_setting_can_be_changed_and_the_row_comes_back_with_its_new_status() {
		$product = $this->create_product( 'Sold Out', 0 );
		$this->assertSame( 'outofstock', wc_get_product( $product->get_id() )->get_stock_status() );

		$item = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'backorders' => 'notify' ) )->get_data()['item'];
		$this->assertSame( 'notify', $item['backorders'] );
		$this->assertSame( 'onbackorder', $item['stock_status'], 'With backorders allowed, no stock means on backorder.' );

		$item = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'backorders' => 'yes' ) )->get_data()['item'];
		$this->assertSame( 'yes', $item['backorders'] );

		$item = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'backorders' => 'no' ) )->get_data()['item'];
		$this->assertSame( 'no', $item['backorders'] );
		$this->assertSame( 'outofstock', $item['stock_status'] );
		$this->assertSame( 'no', wc_get_product( $product->get_id() )->get_backorders() );

		$response = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'backorders' => 'maybe' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->as_error()->get_error_code() );
	}

	public function test_low_stock_amount_and_backorders_are_refused_for_a_product_without_stock_management() {
		$product = $this->create_unmanaged_product( 'Marked In' );

		foreach ( array( array( 'low_stock_amount' => 4 ), array( 'backorders' => 'yes' ) ) as $params ) {
			$response = $this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', $params );

			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'storesuite_stock_not_managed', $response->as_error()->get_error_code() );
			$this->assertSame( 'Stock is not managed for this product.', $response->as_error()->get_error_message() );
		}

		$fresh = wc_get_product( $product->get_id() );
		$this->assertFalse( $fresh->get_manage_stock(), 'The inventory screen never switches stock management on.' );
		$this->assertSame( '', $fresh->get_low_stock_amount() );
		$this->assertSame( 'no', $fresh->get_backorders() );
		$this->assertSame( 'instock', $fresh->get_stock_status() );
	}

	public function test_one_save_changes_the_quantity_and_the_other_fields_together() {
		update_option( 'woocommerce_notify_low_stock_amount', 2 );
		$product = $this->create_product( 'Five Left', 5 );
		( new StockLog() )->register(); // Capture changes made outside the screen too, as on a live store.

		$response = $this->dispatch(
			'POST',
			'/inventory/' . $product->get_id() . '/stock',
			array(
				'qty'              => 3,
				'low_stock_amount' => 4,
				'backorders'       => 'notify',
			)
		);
		$item     = $response->get_data()['item'];

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 3, $item['stock_qty'] );
		$this->assertSame( 4, $item['low_stock'] );
		$this->assertTrue( $item['is_low'] );
		$this->assertSame( 'notify', $item['backorders'] );

		$log = StockLog::query( array( 'product_id' => $product->get_id() ) );
		$this->assertSame( 1, $log['total'], 'Only the quantity change is logged, once.' );
		$this->assertSame( 'manual', $log['items'][0]['change_type'] );
		$this->assertSame( '5', (string) $log['items'][0]['qty_before'] );
		$this->assertSame( '3', (string) $log['items'][0]['qty_after'] );
	}

	public function test_low_stock_amount_and_backorder_edits_add_no_movement_log_row() {
		$product = $this->create_product( 'Sold Out', 0 );
		( new StockLog() )->register(); // Capture changes made outside the screen too, as on a live store.

		$this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'low_stock_amount' => 4 ) );
		$this->dispatch( 'POST', '/inventory/' . $product->get_id() . '/stock', array( 'backorders' => 'yes' ) );
		$this->dispatch(
			'POST',
			'/inventory/' . $product->get_id() . '/stock',
			array(
				'low_stock_amount' => '',
				'backorders'       => 'no',
			)
		);

		$this->assertSame( 0, StockLog::query( array( 'product_id' => $product->get_id() ) )['total'] );
	}

	public function test_inventory_rejects_page_and_bulk_sizes_over_one_hundred() {
		$this->assertSame( 400, $this->dispatch( 'GET', '/inventory', array( 'per_page' => 101 ) )->get_status() );
		$this->assertSame( 400, $this->dispatch( 'GET', '/inventory/log', array( 'per_page' => 101 ) )->get_status() );
		$this->assertSame( 400, $this->dispatch( 'POST', '/inventory/bulk', array( 'ids' => range( 100001, 100101 ) ) )->get_status() );
	}

	public function test_set_item_stock_returns_400_for_unknown_products() {
		$response = $this->dispatch( 'POST', '/inventory/999999/stock', array( 'qty' => 9 ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'storesuite_no_product', $response->as_error()->get_error_code() );
	}

	public function test_staff_receive_the_same_stock_response_for_hidden_and_missing_products() {
		$hidden = $this->create_product( 'Hidden Item', 4 );
		$hidden->set_status( 'draft' );
		$hidden->save();

		storesuite_tests_select_employee_manager();
		$staff = self::factory()->user->create_and_get( array( 'role' => '' ) );
		$staff->add_cap( 'storesuite_access_dashboard' );
		$staff->add_cap( storesuite_permission_cap( 'inventory', 'edit' ) );
		wp_set_current_user( $staff->ID );

		$missing = $this->dispatch( 'POST', '/inventory/999999/stock', array( 'qty' => 8 ) );
		$denied  = $this->dispatch( 'POST', '/inventory/' . $hidden->get_id() . '/stock', array( 'qty' => 8 ) );
		$this->assertSame( $missing->get_data(), $denied->get_data() );
		$this->assertSame( 4, wc_get_product( $hidden->get_id() )->get_stock_quantity() );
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

	public function test_log_rows_name_their_type_in_plain_words() {
		StockLog::record( 501, 3, 4, 'manual' );
		StockLog::record( 501, 4, 5, 'bulk' );
		StockLog::record( 501, null, 6, 'adjustment' );
		StockLog::record( 501, 6, 5, 'order_reduce', '#1' );
		StockLog::record( 501, 5, 6, 'order_restore', '#1' );
		StockLog::record( 501, null, null, 'status' );
		StockLog::record( 501, 6, 9, 'supplier_sync' );

		$data   = $this->dispatch( 'GET', '/inventory/log', array( 'product' => 501 ) )->get_data();
		$labels = wp_list_pluck( $data['items'], 'change_type_label', 'change_type' );
		ksort( $labels );

		$this->assertSame(
			array(
				'adjustment'    => 'Changed elsewhere',
				'bulk'          => 'Bulk update',
				'manual'        => 'Manual edit',
				'order_reduce'  => 'Order placed',
				'order_restore' => 'Order cancelled or refunded',
				'status'        => 'Status change',
				'supplier_sync' => 'supplier_sync',
			),
			$labels,
			'Known types are named in plain words; an unknown one is shown as stored.'
		);
	}

	public function test_log_filters_by_type_with_totals_and_paging() {
		StockLog::record( 601, 1, 2, 'manual' );
		StockLog::record( 601, 2, 3, 'manual' );
		StockLog::record( 601, 3, 4, 'manual' );
		StockLog::record( 601, 4, 9, 'bulk' );
		StockLog::record( 602, 5, 6, 'manual' );

		$first = $this->dispatch(
			'GET',
			'/inventory/log',
			array(
				'type'     => 'manual',
				'per_page' => 3,
			)
		);
		$data  = $first->get_data();
		$this->assertSame( 4, $data['total'] );
		$this->assertSame( 2, $data['total_pages'] );
		$this->assertSame( '4', $first->get_headers()['X-WP-Total'] );
		$this->assertSame( array( 'manual' ), array_unique( wp_list_pluck( $data['items'], 'change_type' ) ) );
		$this->assertCount( 3, $data['items'] );

		$second = $this->dispatch(
			'GET',
			'/inventory/log',
			array(
				'type'     => 'manual',
				'per_page' => 3,
				'page'     => 2,
			)
		)->get_data();
		$this->assertCount( 1, $second['items'] );
		$this->assertSame( 'manual', $second['items'][0]['change_type'] );

		$both = $this->dispatch(
			'GET',
			'/inventory/log',
			array(
				'type'    => 'manual',
				'product' => 601,
			)
		)->get_data();
		$this->assertSame( 3, $both['total'], 'The type and product filters work together.' );

		$this->assertSame( 1, $this->dispatch( 'GET', '/inventory/log', array( 'type' => 'bulk' ) )->get_data()['total'] );
		$this->assertSame( 5, $this->dispatch( 'GET', '/inventory/log' )->get_data()['total'], 'No type lists every row.' );
	}

	public function test_log_pages_rows_written_in_the_same_second_newest_first_without_repeats() {
		// A bulk update writes its rows within one second.
		$ids = array();
		for ( $i = 1; $i <= 10; $i++ ) {
			$ids[] = StockLog::record( 700 + $i, 0, $i, 'bulk' );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'UPDATE ' . Installer::stock_log_table() . " SET created_at = '2026-01-05 09:30:00'" );

		$paged = array();
		for ( $page = 1; $page <= 4; $page++ ) {
			$data  = $this->dispatch(
				'GET',
				'/inventory/log',
				array(
					'per_page' => 3,
					'page'     => $page,
				)
			)->get_data();
			$paged = array_merge( $paged, wp_list_pluck( $data['items'], 'id' ) );
		}

		$this->assertSame( array_reverse( $ids ), $paged, 'Every row once, the last written first.' );
	}

	public function test_log_names_the_product_it_is_filtered_to() {
		$product = $this->create_product( 'Wool Scarf', 5 );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'DELETE FROM ' . Installer::stock_log_table() );

		$data = $this->dispatch( 'GET', '/inventory/log', array( 'product' => $product->get_id() ) )->get_data();
		$this->assertSame(
			array(
				'id'   => $product->get_id(),
				'name' => 'Wool Scarf',
			),
			$data['product'],
			'The product is named even before it has any movements.'
		);
		$this->assertSame( array(), $data['items'] );

		$gone = $this->dispatch( 'GET', '/inventory/log', array( 'product' => 999999 ) )->get_data();
		$this->assertSame( '#999999', $gone['product']['name'], 'A deleted product is named by its ID, as its rows are.' );

		$this->assertNull( $this->dispatch( 'GET', '/inventory/log' )->get_data()['product'] );
	}

	public function test_a_product_filter_does_not_name_a_product_the_list_cannot_hold() {
		$draft = $this->create_product( 'Secret Draft', 5 );
		$draft->set_status( 'draft' );
		$draft->save();
		$private = $this->create_product( 'Secret Private', 5 );
		$private->set_status( 'private' );
		$private->save();
		$trashed = $this->create_product( 'Secret Trashed', 5 );
		wp_trash_post( $trashed->get_id() );
		$hidden_parent = new \WC_Product_Variable();
		$hidden_parent->set_name( 'Secret Parent' );
		$hidden_parent->set_status( 'draft' );
		$hidden_parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $hidden_parent->get_id() );
		$variation->set_manage_stock( true );
		$variation->set_stock_quantity( 5 );
		$variation->save();

		foreach ( array( $draft, $private, $trashed, $variation ) as $product ) {
			$id = $product->get_id();
			foreach ( array( '/inventory', '/inventory/log' ) as $route ) {
				$this->assertSame(
					'#' . $id,
					$this->dispatch( 'GET', $route, array( 'product' => $id ) )->get_data()['product']['name'],
					"$route does not name product $id: guessing IDs must not reveal unlisted products."
				);
			}
		}
	}

	public function test_log_refuses_a_type_it_does_not_know() {
		$response = $this->dispatch( 'GET', '/inventory/log', array( 'type' => 'nonsense' ) );

		$this->assertSame( 400, $response->get_status() );
	}

	/*
	|-----------------------------------------------------------------------
	| Removed routes
	|-----------------------------------------------------------------------
	*/

	public function test_there_is_no_low_stock_feed_route() {
		$this->create_product( 'Nearly Gone', 1 );

		$response = $this->dispatch( 'GET', '/inventory/low-stock' );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'rest_no_route', $response->as_error()->get_error_code() );
	}
}
