<?php
/**
 * Products list tests: staff see only the product controls they can use.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Assets;
use PluginizeLab\StoreSuite\Product\ProductHooks;
use PluginizeLab\StoreSuite\Test\StoreSuiteFixtures;
use WP_UnitTestCase;

/**
 * Renders the products list and its title action per permission.
 */
class ProductListPermissionsTest extends WP_UnitTestCase {

	use StoreSuiteFixtures;

	/**
	 * A product on the list.
	 *
	 * @var int
	 */
	private $product_id;

	/**
	 * Add a product to list.
	 */
	public function set_up() {
		parent::set_up();
		$this->create_dashboard_page();

		$product = new \WC_Product_Simple();
		$product->set_name( 'Blue Mug' );
		$product->save();
		$this->product_id = $product->get_id();
	}

	/**
	 * The products list as the current user sees it.
	 *
	 * @return string
	 */
	private function render_list() {
		ob_start();
		storesuite_get_template_part( 'products/products' );
		return ob_get_clean();
	}

	public function test_view_only_staff_see_a_read_only_list_linking_to_the_storefront() {
		$this->sign_in_as_staff( 'products.view' );
		$html = $this->render_list();

		$this->assertStringContainsString( 'Blue Mug', $html );
		$this->assertStringNotContainsString( 'storesuite-toolbar-add', $html, 'No Add Product button.' );
		$this->assertStringNotContainsString( 'storesuite-import-link', $html, 'No Import button.' );
		$this->assertStringNotContainsString( 'storesuite-export-toggle', $html, 'No Export button without export.' );
		$this->assertStringNotContainsString( 'id="storesuite-product-export-modal"', $html, 'No Export dialog without export.' );
		$this->assertStringNotContainsString( '<option value="export"', $html, 'No bulk export without export.' );
		$this->assertStringNotContainsString( 'bulk-action-selector-products', $html, 'No bulk menu without a bulk action.' );
		$this->assertStringNotContainsString( 'cb-select-all-products', $html, 'No Select all without a bulk action.' );
		$this->assertStringNotContainsString( 'name="bulk_product_ids[]"', $html, 'No row checkboxes without a bulk action.' );
		$this->assertStringContainsString( 'storesuite-column-manager-toggle', $html, 'The Columns menu needs no more than view.' );
		$this->assertStringNotContainsString( 'storesuite-item-inline-edit', $html, 'No Quick edit.' );
		$this->assertStringNotContainsString( 'storesuite-delete-product', $html, 'No Delete.' );
		$this->assertStringNotContainsString( 'storesuite-duplicate-item', $html, 'No Duplicate.' );
		$this->assertStringNotContainsString( '<option value="edit">', $html, 'No bulk edit.' );
		$this->assertStringNotContainsString( '<option value="trash">', $html, 'No bulk trash.' );
		$this->assertStringNotContainsString( storesuite_get_navigation_url( 'edit-product' ) . $this->product_id, $html, 'No link to the edit form.' );
		$this->assertMatchesRegularExpression(
			'#<td class="tbl-product-name"[^>]*>\s*<a href="' . preg_quote( esc_url( get_permalink( $this->product_id ) ), '#' ) . '"#',
			$html,
			'The name opens the storefront page.'
		);
	}

	public function test_each_control_follows_its_own_action() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$html = $this->render_list();
		$this->assertStringContainsString( 'storesuite-item-inline-edit', $html );
		$this->assertStringContainsString( '<option value="edit">', $html );
		$this->assertStringContainsString( esc_url( storesuite_get_navigation_url( 'edit-product' ) . $this->product_id ), $html );
		$this->assertStringNotContainsString( 'storesuite-delete-product', $html );
		$this->assertStringNotContainsString( 'storesuite-duplicate-item', $html );
		$this->assertStringNotContainsString( 'storesuite-toolbar-add', $html );

		$this->sign_in_as_staff( 'products.view', 'products.delete' );
		$html = $this->render_list();
		$this->assertStringContainsString( 'storesuite-delete-product', $html );
		$this->assertStringContainsString( '<option value="trash">', $html );
		$this->assertStringNotContainsString( 'storesuite-item-inline-edit', $html );

		$this->sign_in_as_staff( 'products.view', 'products.create' );
		$html = $this->render_list();
		$this->assertStringContainsString( 'storesuite-toolbar-add', $html );
		$this->assertStringContainsString( 'storesuite-import-link', $html );
		$this->assertMatchesRegularExpression( '#<button[^>]*storesuite-duplicate-item[^>]*data-object="product"[^>]*data-id="' . $this->product_id . '"[^>]*>Duplicate</button>#', $html );
		$this->assertStringNotContainsString( 'storesuite-export-toggle', $html );

		$this->sign_in_as_staff( 'products.view', 'products.export' );
		$html = $this->render_list();
		$this->assertStringContainsString( 'storesuite-export-toggle', $html );
		$this->assertStringContainsString( 'id="storesuite-product-export-modal"', $html );
		$this->assertStringContainsString( '<option value="export" data-allows-empty-selection>', $html );
		$this->assertStringContainsString( 'cb-select-all-products', $html );
		$this->assertStringContainsString( 'name="bulk_product_ids[]"', $html );
	}

	/**
	 * The cells of the product's row that open for editing in place.
	 *
	 * @return array<string,mixed> Field => the value the editor starts from.
	 */
	private function editable_cells() {
		$cells = array();
		$html  = new \WP_HTML_Tag_Processor( $this->render_list() );
		while ( $html->next_tag( array( 'class_name' => 'storesuite-inline-edit-button' ) ) ) {
			$this->assertSame( (string) $this->product_id, $html->get_attribute( 'data-product-id' ) );
			$cells[ $html->get_attribute( 'data-inline-field' ) ] = json_decode( $html->get_attribute( 'data-inline-value' ), true );
		}

		return $cells;
	}

	public function test_cells_open_for_editing_only_with_edit() {
		$product = wc_get_product( $this->product_id );
		$product->set_sku( '0012"' );
		$product->save();

		$this->sign_in_as_staff( 'products.view', 'products.create', 'products.delete', 'products.export' );
		$this->assertSame( array(), $this->editable_cells() );

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$cells = $this->editable_cells();
		$this->assertSame( 'publish', $cells['status'] );
		$this->assertSame( '0012"', $cells['sku'] );
	}

	public function test_a_scheduled_products_status_does_not_open_for_editing() {
		$product = wc_get_product( $this->product_id );
		$product->set_status( 'future' );
		$product->set_date_created( time() + WEEK_IN_SECONDS );
		$product->save();

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$cells = $this->editable_cells();
		$this->assertArrayNotHasKey( 'status', $cells );
		$this->assertArrayHasKey( 'sku', $cells );
	}

	public function test_the_sku_does_not_open_for_editing_while_skus_are_off() {
		add_filter( 'wc_product_sku_enabled', '__return_false' );

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$cells = $this->editable_cells();
		$this->assertArrayNotHasKey( 'sku', $cells );
		$this->assertArrayHasKey( 'status', $cells );
	}

	/**
	 * Products whose price is set on the product itself, or not.
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	public function price_by_type() {
		return array(
			'simple'   => array( \WC_Product_Simple::class, true ),
			'external' => array( \WC_Product_External::class, true ),
			'variable' => array( \WC_Product_Variable::class, false ),
			'grouped'  => array( \WC_Product_Grouped::class, false ),
		);
	}

	/**
	 * @dataProvider price_by_type
	 *
	 * @param string $type_class Product class.
	 * @param bool   $opens      Whether the Price cell opens for editing.
	 */
	public function test_the_price_opens_for_editing_on_simple_and_external_products_only( $type_class, $opens ) {
		wp_delete_post( $this->product_id, true );
		$product = new $type_class();
		$product->set_name( 'Blue Mug' );
		$product->set_regular_price( '12.5' );
		$product->set_sale_price( '10' );
		$this->product_id = $product->save();

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$cells = $this->editable_cells();

		if ( $opens ) {
			$this->assertSame(
				array(
					'regular_price' => '12.5',
					'sale_price'    => '10',
				),
				$cells['price']
			);
		} else {
			$this->assertArrayNotHasKey( 'price', $cells );
		}
	}

	/**
	 * Products, and how their Stock cell opens for editing.
	 *
	 * @return array<string,array{0:string,1:bool,2:string,3:array<string,string>}>
	 */
	public function stock_cell_by_product() {
		return array(
			'simple, managed'                => array( \WC_Product_Simple::class, true, 'yes', array( 'stock_quantity' => '7' ) ),
			'simple, not managed'            => array( \WC_Product_Simple::class, false, 'yes', array( 'stock_status' => 'instock' ) ),
			'simple, managed, store-wide off' => array( \WC_Product_Simple::class, true, 'no', array() ),
			'simple, not managed, store-wide off' => array( \WC_Product_Simple::class, false, 'no', array( 'stock_status' => 'instock' ) ),
			'grouped'                        => array( \WC_Product_Grouped::class, false, 'yes', array( 'stock_status' => 'instock' ) ),
			'external'                       => array( \WC_Product_External::class, false, 'yes', array() ),
			'variable, managed'              => array( \WC_Product_Variable::class, true, 'yes', array() ),
			'variable, not managed'          => array( \WC_Product_Variable::class, false, 'yes', array() ),
		);
	}

	/**
	 * A quantity where the product counts its own stock, the stock status
	 * where one set by hand is kept, and nothing where WooCommerce works the
	 * status out.
	 *
	 * @dataProvider stock_cell_by_product
	 *
	 * @param string               $type_class Product class.
	 * @param bool                 $managed    Whether the product manages stock.
	 * @param string               $store_wide The store's stock management setting.
	 * @param array<string,string> $expected   The stock field that opens, if any.
	 */
	public function test_the_stock_cell_opens_the_field_the_product_keeps( $type_class, $managed, $store_wide, $expected ) {
		wp_delete_post( $this->product_id, true );
		$product = new $type_class();
		$product->set_name( 'Blue Mug' );
		if ( $managed ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( 7 );
		}
		$this->product_id = $product->save();
		update_option( 'woocommerce_manage_stock', $store_wide );

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$this->assertSame( $expected, array_intersect_key( $this->editable_cells(), array_flip( array( 'stock_quantity', 'stock_status' ) ) ) );
	}

	/**
	 * What the Products page hands the cell editor, or null when the page
	 * does not load it.
	 *
	 * @return array|null
	 */
	private function editor_config() {
		global $wp;

		// Scripts outlive a test: start from a fresh registration.
		wp_dequeue_script( 'storesuite_product_inline_edit_script' );
		wp_deregister_script( 'storesuite_product_inline_edit_script' );
		$assets = new Assets();
		$assets->register_all_scripts();

		$wp->query_vars['products'] = '';
		$assets->enqueue_front_scripts();
		unset( $wp->query_vars['products'] );

		if ( ! wp_script_is( 'storesuite_product_inline_edit_script' ) ) {
			return null;
		}

		$data = wp_scripts()->get_data( 'storesuite_product_inline_edit_script', 'data' );

		return json_decode( rtrim( substr( $data, strpos( $data, '{' ) ), ';' ), true );
	}

	public function test_the_cell_editor_loads_only_with_edit_and_offers_the_allowed_statuses() {
		$this->go_to( get_permalink( $this->create_dashboard_page() ) );
		storesuite_is_dashboard_page( true );

		$this->sign_in_as_staff( 'products.view', 'products.delete' );
		$this->assertNull( $this->editor_config() );

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$this->assertSame(
			array(
				'publish' => 'Online',
				'draft'   => 'Draft',
				'pending' => 'Pending Review',
				'private' => 'Private',
			),
			$this->editor_config()['statuses']
		);
		$this->assertSame(
			array(
				'instock'     => 'In stock',
				'outofstock'  => 'Out of stock',
				'onbackorder' => 'On backorder',
			),
			$this->editor_config()['stock_statuses']
		);
	}

	public function test_the_title_add_button_needs_add() {
		$this->sign_in_as_staff( 'products.view' );
		$this->assertSame( '', trim( $this->render_title_action() ) );

		$this->sign_in_as_staff( 'products.view', 'products.create' );
		$this->assertStringContainsString( 'storesuite-title-action', $this->render_title_action() );
	}

	/**
	 * The Products page title action, rendered as if on the Products page.
	 *
	 * @return string
	 */
	private function render_title_action() {
		$query = $this->getMockBuilder( \stdClass::class )->addMethods( array( 'get_current_endpoint' ) )->getMock();
		$query->method( 'get_current_endpoint' )->willReturn( 'products' );

		$storesuite = pluginizelab_storesuite();
		$container  = new \ReflectionProperty( $storesuite, 'container' );
		$container->setAccessible( true );
		$services = $container->getValue( $storesuite );
		$container->setValue( $storesuite, array_merge( $services, array( 'storesuite_rewrites' => $query ) ) );

		ob_start();
		( new ProductHooks() )->render_title_add_product_button();
		$html = ob_get_clean();

		$container->setValue( $storesuite, $services );

		return $html;
	}
}
