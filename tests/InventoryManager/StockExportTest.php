<?php
/**
 * Inventory Manager CSV export tests: who may download the stock list, and
 * what the file holds.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\InventoryManager;

use PluginizeLab\StoreSuite\Modules\InventoryManager\RestController;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * GET storesuite/v1/inventory/export, served through the test suite's REST
 * server (Spy_REST_Server) the way a browser download is, so the body is the
 * file the user saves. The module is not active in the test install, so each
 * test registers the routes on rest_api_init the same way Module::boot() does.
 */
class StockExportTest extends StoreSuiteTestCase {

	/**
	 * Register the inventory routes on a fresh REST server.
	 */
	public function set_up() {
		parent::set_up();

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		add_action(
			'rest_api_init',
			static function () {
				( new RestController() )->register_routes();
			}
		);

		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Forget the query string of the last download.
	 */
	public function tear_down() {
		$_GET = array();

		parent::tear_down();
	}

	/**
	 * Download the stock list as the current user.
	 *
	 * @param array $params Query string: search, filters and sort.
	 * @return array{status:int,headers:array,body:string}
	 */
	private function export( array $params = array() ) {
		$_GET                      = $params;
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$server = rest_get_server();
		$server->serve_request( '/storesuite/v1/inventory/export' );

		return array(
			'status'  => (int) $server->status,
			'headers' => $server->sent_headers,
			'body'    => $server->sent_body,
		);
	}

	/**
	 * The rows of a downloaded file, header first.
	 *
	 * @param string $body CSV text.
	 * @return string[][]
	 */
	private function rows( $body ) {
		$rows = array();
		foreach ( preg_split( '/\r\n|\n/', trim( $body ) ) as $line ) {
			$rows[] = str_getcsv( $line, ',', '"', '' );
		}

		return $rows;
	}

	/**
	 * Create a published simple product.
	 *
	 * @param string   $name  Product name.
	 * @param int|null $qty   Stock quantity; null for no stock management.
	 * @param array    $props Other product props (sku, stock_status, ...).
	 * @return \WC_Product_Simple
	 */
	private function create_product( $name, $qty, array $props = array() ) {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( '10' );
		$product->set_manage_stock( null !== $qty );
		if ( null !== $qty ) {
			$product->set_stock_quantity( $qty );
		}
		$product->set_props( $props );
		$product->save();

		return $product;
	}

	public function test_the_file_holds_a_translated_header_and_readable_values_for_each_item() {
		update_option( 'woocommerce_notify_low_stock_amount', 2 );

		$scarf = $this->create_product(
			'Wool Scarf',
			14,
			array(
				'sku'              => 'WS-1',
				'low_stock_amount' => 3,
				'backorders'       => 'notify',
			)
		);
		$card  = $this->create_product( 'Paper Card', null, array( 'stock_status' => 'outofstock' ) );

		$tee = new \WC_Product_Variable();
		$tee->set_name( 'Tee' );
		$tee->save();
		$large = new \WC_Product_Variation();
		$large->set_parent_id( $tee->get_id() );
		$large->set_regular_price( '5' );
		$large->set_manage_stock( true );
		$large->set_stock_quantity( 1 );
		$large->save();

		$file = $this->export();

		$this->assertSame( 200, $file['status'] );
		$this->assertSame( 'text/csv; charset=UTF-8', $file['headers']['Content-Type'] );
		$this->assertSame( 'attachment; filename="storesuite-inventory.csv"', $file['headers']['Content-Disposition'] );
		$this->assertSame(
			array(
				array( 'ID', 'Product', 'SKU', 'Type', 'Stock managed', 'Status', 'Stock', 'Low threshold', 'Backorders' ),
				// No stock management: no quantity, threshold or backorder setting, as on screen.
				array( (string) $card->get_id(), 'Paper Card', '', 'Simple product', 'No', 'Out of stock', '', '', '' ),
				// Without its own low-stock amount: WooCommerce's store-wide one.
				array( (string) $large->get_id(), 'Tee', '', 'Variation', 'Yes', 'In stock', '1', '2', 'Do not allow' ),
				array( (string) $scarf->get_id(), 'Wool Scarf', 'WS-1', 'Simple product', 'Yes', 'In stock', '14', '3', 'Allow, but notify customer' ),
			),
			$this->rows( $file['body'] )
		);
	}

	/**
	 * The Product column of a download, in file order.
	 *
	 * @param array $params Query string: search, filters and sort.
	 * @return string[]
	 */
	private function exported_names( array $params ) {
		return array_column( array_slice( $this->rows( $this->export( $params )['body'] ), 1 ), 1 );
	}

	public function test_the_file_follows_the_search_filters_and_sort_across_every_batch() {
		update_option( 'woocommerce_notify_low_stock_amount', 2 );
		// Read two items at a time, so five low items take three batches.
		add_filter(
			'storesuite_inventory_export_batch_size',
			static function () {
				return 2;
			}
		);

		$this->create_product( 'Elder', 10 );
		$this->create_product( 'Apple', 1 );
		$this->create_product( 'Grape', 2 );
		$this->create_product( 'Banana', 0 );
		$this->create_product( 'Cherry', 2 );
		$this->create_product( 'Date', -1 );
		$this->create_product( 'Fig', null, array( 'stock_status' => 'outofstock' ) );

		$this->assertSame(
			array( 'Cherry', 'Grape', 'Apple', 'Banana', 'Date' ),
			$this->exported_names(
				array(
					'low_only' => '1',
					'orderby'  => 'stock',
					'order'    => 'desc',
					// The page on screen does not limit the file.
					'page'     => '2',
					'per_page' => '1',
				)
			),
			'Every low item and nothing else, highest stock first, ties by name.'
		);
		$this->assertSame(
			array( 'Date', 'Banana', 'Fig' ),
			$this->exported_names(
				array(
					'stock_status' => 'outofstock',
					'orderby'      => 'stock',
				)
			),
			'Lowest stock first; a row without a quantity comes last, as on screen.'
		);
		$this->assertSame(
			array( 'Date', 'Banana' ),
			$this->exported_names(
				array(
					'search'       => 'a',
					'stock_status' => 'outofstock',
					'orderby'      => 'name',
					'order'        => 'desc',
				)
			)
		);
		$this->assertSame(
			array( 'Apple', 'Banana', 'Cherry', 'Date', 'Elder', 'Fig', 'Grape' ),
			$this->exported_names( array() ),
			'Without a search, filter or sort: the whole list by name.'
		);
	}

	public function test_the_low_only_file_holds_a_variation_low_at_its_parents_amount() {
		update_option( 'woocommerce_notify_low_stock_amount', 2 );

		$tee = new \WC_Product_Variable();
		$tee->set_name( 'Tee' );
		$tee->set_manage_stock( true );
		$tee->set_stock_quantity( 50 );
		$tee->set_low_stock_amount( 10 );
		$tee->save();
		$large = new \WC_Product_Variation();
		$large->set_parent_id( $tee->get_id() );
		$large->set_regular_price( '5' );
		$large->set_manage_stock( true );
		$large->set_stock_quantity( 5 );
		$large->save();

		$rows = array_slice( $this->rows( $this->export( array( 'low_only' => '1' ) )['body'] ), 1 );

		$this->assertSame(
			array( array( (string) $large->get_id(), 'Tee', '', 'Variation', 'Yes', 'In stock', '5', '10', 'Do not allow' ) ),
			$rows,
			'5 in stock is low at the parent\'s amount of 10, which the variation follows without its own.'
		);
	}

	public function test_the_file_follows_the_product_filter() {
		$mug = $this->create_product( 'Mug', 5 );
		$this->create_product( 'Blue Mug', 5 );

		$this->assertSame( array( 'Mug' ), $this->exported_names( array( 'product' => (string) $mug->get_id() ) ) );
	}

	public function test_the_file_refuses_a_sort_the_list_does_not_know() {
		$this->assertSame( 400, $this->export( array( 'orderby' => 'price' ) )['status'] );
	}

	public function test_text_that_a_spreadsheet_would_run_as_a_formula_is_written_as_text() {
		$product = $this->create_product( '=HYPERLINK("https://example.com","Click")', -2, array( 'sku' => '@SKU' ) );

		$rows = $this->rows( $this->export()['body'] );

		$this->assertSame(
			array( (string) $product->get_id(), '\'=HYPERLINK("https://example.com","Click")', '\'@SKU', 'Simple product', 'Yes', 'Out of stock', '-2', '2', 'Do not allow' ),
			$rows[1],
			'Product and SKU are prefixed with a quote; a quantity below zero stays a number.'
		);
	}

	public function test_only_users_holding_inventory_export_may_download_the_stock_list() {
		$this->sign_in_as_staff( 'inventory.view', 'inventory.edit' );
		$this->assertSame( 403, $this->export()['status'], 'Inventory view and edit do not include export.' );

		$this->sign_in_as_staff( 'inventory.view', 'inventory.export' );
		$this->assertSame( 200, $this->export()['status'] );

		wp_set_current_user( $this->admin_id );
		$this->assertSame( 200, $this->export()['status'], 'Store owners always can.' );

		wp_set_current_user( $this->shop_manager_id );
		$this->assertSame( 200, $this->export()['status'], 'Shop managers always can.' );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->export()['status'] );
	}
}
