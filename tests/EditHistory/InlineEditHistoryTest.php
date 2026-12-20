<?php
/**
 * Edit history tests: what an inline edit leaves on the History page.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EditHistory;

use PluginizeLab\StoreSuite\Modules\EditHistory\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer as EmployeeInstaller;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\EditHistoryPage;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Sends the inline edit request and reads the result back from the History
 * page, with the Employee Manager's capability grants on, as on a live site.
 */
class InlineEditHistoryTest extends StoreSuiteAjaxTestCase {

	use EditHistoryPage;

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		EmployeeInstaller::install();
		Installer::install();
	}

	/**
	 * Switch the module on, and sign in as a store owner.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
		$this->switch_module_on();
		$this->create_storesuite_users();
		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * A published product on the list.
	 *
	 * @param string $name Name.
	 * @param string $sku  SKU.
	 * @return int Product ID.
	 */
	private function product( $name = 'Canvas Tote', $sku = 'TOTE-001' ) {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_regular_price( '25' );
		$product->set_sku( $sku );
		$product->save();

		return $product->get_id();
	}

	/**
	 * Save one cell of the Products list.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $field      Field.
	 * @param mixed  $value      New value.
	 * @return array Decoded response.
	 */
	private function edit_cell( $product_id, $field, $value ) {
		return $this->do_ajax(
			'storesuite_product_inline_edit',
			array(
				'product_id' => $product_id,
				'field'      => $field,
				'value'      => $value,
			)
		);
	}

	public function test_an_inline_edit_is_listed_with_its_old_and_new_value() {
		$product_id = $this->product();

		$response = $this->edit_cell( $product_id, 'status', 'draft' );
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );

		$entries = $this->history_entries();
		$this->assertCount( 1, $entries );
		$this->assertSame( 'Canvas Tote', $entries[0]['summary'] );
		$this->assertSame( 'Inline edit', $entries[0]['action'] );
		$this->assertSame( array( array( 'Canvas Tote', 'Status', 'Online', 'Draft' ) ), $entries[0]['changes'] );
		$this->assertSame( wp_get_current_user()->display_name, $entries[0]['who'] );
	}

	public function test_a_price_edit_lists_both_prices() {
		$product_id = $this->product();

		$response = $this->edit_cell(
			$product_id,
			'price',
			array(
				'regular_price' => '30',
				'sale_price'    => '19.50',
			)
		);
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );

		$entries = $this->history_entries();
		$this->assertCount( 1, $entries );
		$this->assertSame(
			array(
				array( 'Canvas Tote', 'Regular price', '$25.00', '$30.00' ),
				array( 'Canvas Tote', 'Sale price', '—', '$19.50' ),
			),
			$entries[0]['changes']
		);
	}

	public function test_selling_out_lists_the_quantity_and_the_status_it_leads_to() {
		$product_id = $this->product();
		$product    = wc_get_product( $product_id );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 5 );
		$product->save();

		$response = $this->edit_cell( $product_id, 'stock_quantity', '0' );
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );

		$this->assertSame(
			array(
				array( 'Canvas Tote', 'Stock quantity', '5', '0' ),
				array( 'Canvas Tote', 'Stock status', 'In stock', 'Out of stock' ),
			),
			$this->history_entries()[0]['changes']
		);
	}

	/**
	 * Run a callback on the product while the next inline edit writes it, as
	 * an edit that changes several properties does.
	 *
	 * @param callable $change Receives the product.
	 */
	private function while_saving( $change ) {
		$run = static function ( $product ) use ( $change, &$run ) {
			remove_action( 'woocommerce_before_product_object_save', $run );
			$change( $product );
		};
		add_action( 'woocommerce_before_product_object_save', $run );
	}

	public function test_everything_one_edit_changes_is_listed_in_one_entry() {
		update_option( 'woocommerce_feature_cost_of_goods_sold_enabled', 'yes' );
		$bulky      = self::factory()->term->create(
			array(
				'taxonomy' => 'product_shipping_class',
				'name'     => 'Bulky',
			)
		);
		$product_id = $this->product();

		$this->while_saving(
			static function ( $product ) use ( $bulky ) {
				$product->set_regular_price( '30.50' );
				$product->set_sale_price( '19.99' );
				$product->set_manage_stock( true );
				$product->set_stock_quantity( 12 );
				$product->set_backorders( 'notify' );
				$product->set_sold_individually( true );
				$product->set_tax_status( 'shipping' );
				$product->set_tax_class( 'reduced-rate' );
				$product->set_weight( '1.5' );
				$product->set_length( '10' );
				$product->set_width( '20' );
				$product->set_height( '30' );
				$product->set_shipping_class_id( $bulky );
				$product->set_catalog_visibility( 'search' );
				$product->set_featured( true );
				$product->set_cogs_value( 8 );
				$product->set_reviews_allowed( false );
			}
		);
		$response = $this->edit_cell( $product_id, 'sku', 'TOTE-002' );
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );

		$entries = $this->history_entries();
		$this->assertCount( 1, $entries );
		$this->assertEqualsCanonicalizing(
			array(
				array( 'Canvas Tote', 'SKU', 'TOTE-001', 'TOTE-002' ),
				array( 'Canvas Tote', 'Regular price', '$25.00', '$30.50' ),
				array( 'Canvas Tote', 'Sale price', '—', '$19.99' ),
				array( 'Canvas Tote', 'Stock management', 'No', 'Yes' ),
				array( 'Canvas Tote', 'Stock quantity', '—', '12' ),
				array( 'Canvas Tote', 'Backorders', 'Do not allow', 'Allow, but notify customer' ),
				array( 'Canvas Tote', 'Sold individually', 'No', 'Yes' ),
				array( 'Canvas Tote', 'Tax status', 'Taxable', 'Shipping only' ),
				array( 'Canvas Tote', 'Tax class', 'Standard', 'Reduced rate' ),
				array( 'Canvas Tote', 'Weight', '—', '1.5' ),
				array( 'Canvas Tote', 'Length', '—', '10' ),
				array( 'Canvas Tote', 'Width', '—', '20' ),
				array( 'Canvas Tote', 'Height', '—', '30' ),
				array( 'Canvas Tote', 'Shipping class', '—', 'Bulky' ),
				array( 'Canvas Tote', 'Catalog visibility', 'Shop and search results', 'Search results only' ),
				array( 'Canvas Tote', 'Featured', 'No', 'Yes' ),
				array( 'Canvas Tote', 'Cost of goods', '—', '$8.00' ),
				array( 'Canvas Tote', 'Reviews allowed', 'Yes', 'No' ),
			),
			$entries[0]['changes']
		);
	}

	public function test_an_edit_that_changes_no_tracked_field_is_not_listed() {
		$product_id = $this->product();

		$this->while_saving(
			static function ( $product ) {
				$product->set_regular_price( '25.00' );
				$product->set_description( 'Holds everything.' );
			}
		);
		$response = $this->edit_cell( $product_id, 'status', 'publish' );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( array(), $this->history_entries() );
	}

	public function test_a_refused_edit_is_not_listed() {
		$this->product( 'Hoodie', 'HOOD-001' );
		$product_id = $this->product();

		$this->assertFalse( $this->edit_cell( $product_id, 'sku', 'HOOD-001' )['success'] );
		$this->assertFalse( $this->edit_cell( $product_id, 'status', 'trash' )['success'] );

		$this->assertSame( array(), $this->history_entries() );
	}
}
