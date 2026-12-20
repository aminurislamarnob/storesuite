<?php
/**
 * Products list tests: staff see only the product controls they can use.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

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
		$this->assertStringNotContainsString( '<option value="export">', $html, 'No bulk export without export.' );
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
		$this->assertStringContainsString( '<option value="export">', $html );
		$this->assertStringContainsString( 'cb-select-all-products', $html );
		$this->assertStringContainsString( 'name="bulk_product_ids[]"', $html );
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
