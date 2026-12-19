<?php
/**
 * Product form tests: the cost of goods field follows WooCommerce's feature.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Test\StoreSuiteFixtures;
use WP_UnitTestCase;

/**
 * Renders the edit product form with the Cost of Goods Sold feature off.
 */
class ProductFormCostOfGoodsTest extends WP_UnitTestCase {

	use StoreSuiteFixtures;

	/**
	 * The edit form of a product, as the product controller renders it.
	 *
	 * @param \WC_Product $product Product to edit.
	 * @return string
	 */
	private function render_edit_form( \WC_Product $product ) {
		ob_start();
		storesuite_get_template_part(
			'products/product-form',
			'',
			array(
				'query_vars'    => array( 'edit-product' => $product->get_id() ),
				'template_type' => 'edit-product',
				'product'       => $product,
			)
		);
		return ob_get_clean();
	}

	public function test_the_edit_form_reads_no_cost_while_cost_of_goods_is_off() {
		update_option( 'woocommerce_feature_cost_of_goods_sold_enabled', 'no' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$product = new \WC_Product_Simple();
		$product->set_name( 'Blue Mug' );
		$product->save();

		// WooCommerce reports reading a cost with the feature off as incorrect usage, which fails the test.
		$html = $this->render_edit_form( $product );

		$this->assertStringContainsString( 'Blue Mug', $html );
		$this->assertStringNotContainsString( 'name="_cogs_value"', $html );
	}
}
