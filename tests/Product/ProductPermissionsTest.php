<?php
/**
 * Product permission tests: staff holding exactly the Products action a
 * request needs get it done, without being lent `manage_woocommerce`.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Runs the product AJAX handlers as staff with the Employee Manager's
 * capability grants on, as on a live site.
 */
class ProductPermissionsTest extends StoreSuiteAjaxTestCase {

	/**
	 * Whether `manage_woocommerce` was held when the product was written.
	 *
	 * @var bool|null
	 */
	private $owner_cap_at_save;

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Turn on the Employee Manager's grants and record the capability the
	 * save ran with.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();

		$this->owner_cap_at_save = null;
		$record                  = function () {
			$this->owner_cap_at_save = current_user_can( 'manage_woocommerce' );
		};
		add_action( 'storesuite_new_product_added', $record );
		add_action( 'storesuite_product_updated', $record );
		add_action( 'wp_trash_post', $record );
	}

	/**
	 * A product to work on.
	 *
	 * @return \WC_Product_Simple
	 */
	private function product() {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Blue Mug' );
		$product->set_regular_price( '12' );
		$product->save();

		return $product;
	}

	public function test_staff_with_add_create_a_product_without_owner_access() {
		$this->sign_in_as_staff( 'products.view', 'products.create' );
		$existing = $this->product();

		$response = $this->do_ajax(
			'storesuite_add_product_action',
			array(
				'product_title' => 'Red Mug',
				'product_id'    => $existing->get_id(),
			),
			'_storesuite_add_product_',
			'storesuite_add_product_nonce'
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertFalse( $this->owner_cap_at_save, 'Products are no longer lent manage_woocommerce.' );
		$this->assertSame( 'Blue Mug', wc_get_product( $existing->get_id() )->get_name(), 'A posted ID does not turn adding into editing.' );
		$created = wc_get_products( array( 'name' => 'Red Mug' ) );
		$this->assertCount( 1, $created );
		$this->assertSame( 0, $created[0]->get_total_sales() );
	}

	public function test_staff_with_edit_update_an_existing_product_only() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product = $this->product();
		$product->set_total_sales( 14 );
		$product->save();

		$response = $this->do_ajax(
			'storesuite_edit_product_action',
			array(
				'product_id'    => $product->get_id(),
				'product_title' => 'Blue Mug XL',
			),
			'_storesuite_edit_product_',
			'storesuite_edit_product_nonce'
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertFalse( $this->owner_cap_at_save );
		$this->assertSame( 'Blue Mug XL', wc_get_product( $product->get_id() )->get_name() );
		$this->assertSame( 14, wc_get_product( $product->get_id() )->get_total_sales() );

		$missing = $this->do_ajax(
			'storesuite_edit_product_action',
			array( 'product_title' => 'Ghost' ),
			'_storesuite_edit_product_',
			'storesuite_edit_product_nonce'
		);
		$this->assertFalse( $missing['success'], 'Editing without a product adds nothing.' );
		$this->assertCount( 0, wc_get_products( array( 'name' => 'Ghost' ) ) );
	}

	public function test_staff_with_delete_trash_products_one_by_one_and_in_bulk() {
		$this->sign_in_as_staff( 'products.view', 'products.delete' );
		$one = $this->product();
		$two = $this->product();

		$single = $this->do_ajax(
			'storesuite_delete_product',
			array( 'id' => $one->get_id() ),
			'_storesuite_delete_nonce_',
			'storesuite_delete_product_nonce'
		);
		$this->assertTrue( $single['success'], wp_json_encode( $single ) );
		$this->assertFalse( $this->owner_cap_at_save );
		$this->assertSame( 'trash', get_post_status( $one->get_id() ) );

		$bulk = $this->do_ajax( 'storesuite_bulk_trash_products', array( 'product_ids' => array( $two->get_id() ) ) );
		$this->assertTrue( $bulk['success'], wp_json_encode( $bulk ) );
		$this->assertSame( 'trash', get_post_status( $two->get_id() ), 'The per-product delete check passes on the granted WooCommerce capabilities.' );
	}

	public function test_edit_alone_does_not_trash_or_add() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product = $this->product();

		$trash = $this->do_ajax( 'storesuite_bulk_trash_products', array( 'product_ids' => array( $product->get_id() ) ) );
		$this->assertSame( 'storesuite_forbidden', $trash['data']['code'] );
		$this->assertSame( 'publish', get_post_status( $product->get_id() ) );

		$add = $this->do_ajax( 'storesuite_add_product_action', array( 'product_title' => 'Sneaky' ), '_storesuite_add_product_', 'storesuite_add_product_nonce' );
		$this->assertSame( 'storesuite_forbidden', $add['data']['code'] );
	}

	public function test_staff_with_edit_open_the_quick_edit_form() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product = $this->product();

		$response = $this->do_ajax( 'storesuite_get_product_quick_edit_form', array( 'product_id' => $product->get_id() ), 'storesuite_product_quick_edit_form' );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
	}

	public function test_a_product_save_reports_skipped_attribute_values() {
		wc_create_attribute( array( 'name' => 'Finish', 'slug' => 'finish' ) );
		register_taxonomy( 'pa_finish', 'product' );
		$matte = wp_insert_term( 'Matte', 'pa_finish' );
		$this->sign_in_as_staff( 'products.edit' );
		$product = $this->product();

		$response = $this->do_ajax(
			'storesuite_edit_product_action',
			array(
				'product_id'                      => $product->get_id(),
				'product_title'                   => 'Updated Mug',
				'storesuite_attributes_submitted'  => '1',
				'attribute_names'                 => array( 'pa_finish' ),
				'attribute_values'                => array( array( $matte['term_id'] ) ),
				'attribute_position'              => array( 0 ),
			),
			'_storesuite_edit_product_',
			'storesuite_edit_product_nonce'
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertArrayHasKey( 'skipped_attribute_values', $response['data'] );
		$this->assertSame( array(), $response['data']['skipped_attribute_values'] );
	}

	public function test_product_edit_skips_new_global_values_without_attributes_create() {
		wc_create_attribute( array( 'name' => 'Material', 'slug' => 'material' ) );
		register_taxonomy( 'pa_material', 'product' );
		$existing = wp_insert_term( 'Clay', 'pa_material' );
		$this->sign_in_as_staff( 'products.edit' );
		$product  = $this->product();
		$data     = array(
			'product_id'                     => $product->get_id(),
			'product_title'                   => 'Updated Mug',
			'storesuite_attributes_submitted' => '1',
			'attribute_names'                 => array( ' pa_material ' ),
			'attribute_values'                => array( 'Clay | Porcelain | Stoneware' ),
			'attribute_position'              => array( 0 ),
		);

		$response = $this->do_ajax( 'storesuite_edit_product_action', $data, '_storesuite_edit_product_', 'storesuite_edit_product_nonce' );
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( array( 'Porcelain', 'Stoneware' ), $response['data']['skipped_attribute_values'] );
		$this->assertStringContainsString( 'permission to create attribute terms', $response['data']['message'] );
		$this->assertNull( term_exists( 'Porcelain', 'pa_material' ) );
		$this->assertSame( array( $existing['term_id'] ), wp_get_object_terms( $product->get_id(), 'pa_material', array( 'fields' => 'ids' ) ) );

		$this->sign_in_as_staff( 'products.edit', 'attributes.create' );
		$response = $this->do_ajax( 'storesuite_edit_product_action', $data, '_storesuite_edit_product_', 'storesuite_edit_product_nonce' );
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( array(), $response['data']['skipped_attribute_values'] );
		$this->assertNotNull( term_exists( 'Porcelain', 'pa_material' ) );
	}

	public function test_attribute_terms_are_added_only_to_product_attributes() {
		$attribute_id = wc_create_attribute(
			array(
				'name' => 'Colour',
				'slug' => 'colour',
			)
		);
		register_taxonomy( 'pa_colour', 'product' );
		$this->sign_in_as_staff( 'attributes.view', 'attributes.create' );

		$added = $this->do_ajax(
			'storesuite_add_attribute_term',
			array(
				'taxonomy'  => 'pa_colour',
				'term_name' => 'Teal',
			),
			'_storesuite_add_attribute_term_',
			'storesuite_add_attribute_term_nonce'
		);
		$this->assertTrue( $added['success'], wp_json_encode( $added ) );
		$this->assertNotFalse( get_term_by( 'name', 'Teal', 'pa_colour' ) );

		$elsewhere = $this->do_ajax(
			'storesuite_add_attribute_term',
			array(
				'taxonomy'  => 'product_cat',
				'term_name' => 'Smuggled',
			),
			'_storesuite_add_attribute_term_',
			'storesuite_add_attribute_term_nonce'
		);
		$this->assertFalse( $elsewhere['success'] );
		$this->assertFalse( get_term_by( 'name', 'Smuggled', 'product_cat' ) );

		wc_delete_attribute( $attribute_id );
		unregister_taxonomy( 'pa_colour' );
	}
}
