<?php
/**
 * Duplicate product tests: the "Duplicate" row action makes a draft copy
 * with its own SKU and answers with the copy's edit address.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Sends the request as staff with the Employee Manager's capability grants
 * on, as on a live site.
 */
class ProductDuplicateTest extends StoreSuiteAjaxTestCase {

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Turn on the grants and create the dashboard page the edit address is on.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
		$this->create_dashboard_page();
	}

	/**
	 * Send the duplicate request the way the row action does.
	 *
	 * @param int $product_id Product to copy.
	 * @return array Decoded response.
	 */
	private function duplicate( $product_id ) {
		return $this->do_ajax( 'storesuite_duplicate_product', array( 'id' => $product_id ), '_storesuite_duplicate_product_', 'storesuite_duplicate_product_nonce' );
	}

	public function test_staff_with_create_get_a_draft_copy_with_its_own_sku() {
		$source = new \WC_Product_Simple();
		$source->set_name( 'Blue Hoodie' );
		$source->set_sku( 'HOOD-1' );
		$source->set_regular_price( '40' );
		$source->set_total_sales( 7 );
		$source->save();
		$this->sign_in_as_staff( 'products.view', 'products.create' );

		$response = $this->duplicate( $source->get_id() );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$copy = wc_get_product( $response['data']['id'] );
		$this->assertNotSame( $source->get_id(), $copy->get_id() );
		$this->assertSame( 'Blue Hoodie (Copy)', $copy->get_name() );
		$this->assertSame( 'draft', $copy->get_status() );
		$this->assertSame( '40', $copy->get_regular_price() );
		$this->assertSame( 0, $copy->get_total_sales() );
		$this->assertNotSame( 'HOOD-1', $copy->get_sku() );
		$this->assertStringStartsWith( 'HOOD-1-', $copy->get_sku() );
		$this->assertSame( storesuite_get_navigation_url( 'edit-product' ) . $copy->get_id(), $response['data']['edit_url'] );

		$original = wc_get_product( $source->get_id() );
		$this->assertSame( 'publish', $original->get_status(), 'The original is left alone.' );
		$this->assertSame( 'HOOD-1', $original->get_sku() );
	}

	public function test_the_response_says_whether_the_user_may_open_the_copy() {
		$source = self::factory()->product->create()->get_id();

		$this->sign_in_as_staff( 'products.view', 'products.create' );
		$this->assertFalse( $this->duplicate( $source )['data']['can_edit'], 'The edit page needs Products edit.' );

		$this->sign_in_as_staff( 'products.view', 'products.create', 'products.edit' );
		$this->assertTrue( $this->duplicate( $source )['data']['can_edit'] );
	}

	public function test_a_variation_is_not_duplicated_on_its_own() {
		$variation = $this->variable_product()->get_children()[0];
		$this->sign_in_as_staff( 'products.view', 'products.create' );
		$before = $this->products_and_variations();

		$response = $this->duplicate( $variation );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'A variation cannot be duplicated on its own.', $response['data']['error'] );
		$this->assertSame( $before, $this->products_and_variations() );
	}

	public function test_only_a_product_outside_the_trash_is_duplicated() {
		$trashed = new \WC_Product_Simple();
		$trashed->set_name( 'Old Mug' );
		$trashed->save();
		wp_trash_post( $trashed->get_id() );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->sign_in_as_staff( 'products.view', 'products.create' );
		$before = $this->products_and_variations();

		foreach ( array( $trashed->get_id(), $page, 999999, 0 ) as $id ) {
			$response = $this->duplicate( $id );

			$this->assertFalse( $response['success'] );
			$this->assertSame( 'Product not found', $response['data']['error'] );
		}
		$this->assertSame( $before, $this->products_and_variations() );
	}

	public function test_the_copy_keeps_variations_images_attributes_terms_and_settings() {
		$category = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$tag      = self::factory()->term->create( array( 'taxonomy' => 'product_tag' ) );
		$brand    = self::factory()->term->create( array( 'taxonomy' => 'product_brand' ) );
		$image    = self::factory()->attachment->create();
		$gallery  = array( self::factory()->attachment->create() );
		$source   = $this->variable_product();
		$source->set_category_ids( array( $category ) );
		$source->set_tag_ids( array( $tag ) );
		$source->set_image_id( $image );
		$source->set_gallery_image_ids( $gallery );
		$source->set_weight( '0.2' );
		$source->set_catalog_visibility( 'search' );
		$source->update_meta_data( 'care_label', 'Wash cold' );
		$source->save();
		wp_set_object_terms( $source->get_id(), array( $brand ), 'product_brand' );
		$this->sign_in_as_staff( 'products.view', 'products.create' );

		$response = $this->duplicate( $source->get_id() );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$copy = wc_get_product( $response['data']['id'] );
		$this->assertSame( 'variable', $copy->get_type() );
		$this->assertSame( array( $category ), $copy->get_category_ids() );
		$this->assertSame( array( $tag ), $copy->get_tag_ids() );
		$this->assertSame( array( $brand ), wp_get_object_terms( $copy->get_id(), 'product_brand', array( 'fields' => 'ids' ) ) );
		$this->assertSame( $image, (int) $copy->get_image_id() );
		$this->assertSame( $gallery, $copy->get_gallery_image_ids() );
		$this->assertSame( '0.2', $copy->get_weight() );
		$this->assertSame( 'search', $copy->get_catalog_visibility() );
		$this->assertSame( 'Wash cold', $copy->get_meta( 'care_label' ) );
		$this->assertSame( array( 'S', 'L' ), $copy->get_attributes()['size']->get_options() );

		$variations = array_map( 'wc_get_product', $copy->get_children() );
		$this->assertCount( 2, $variations );
		$this->assertSame( array(), array_intersect( $source->get_children(), $copy->get_children() ), 'The copy has variations of its own.' );
		$prices = array();
		foreach ( $variations as $variation ) {
			$prices[ $variation->get_attribute( 'size' ) ] = $variation->get_regular_price();
			$this->assertNotContains( $variation->get_sku(), array( 'TEE-S', 'TEE-L' ) );
		}
		ksort( $prices );
		$this->assertSame( array( 'L' => '12', 'S' => '10' ), $prices );
	}

	public function test_the_copy_is_announced_with_its_own_and_the_source_id() {
		$source = new \WC_Product_Simple();
		$source->set_name( 'Blue Mug' );
		$source->save();
		$this->sign_in_as_staff( 'products.view', 'products.create' );
		$announced = array();
		add_action(
			'storesuite_product_duplicated',
			static function ( $new_id, $source_id ) use ( &$announced ) {
				$announced[] = array( $new_id, $source_id );
			},
			10,
			2
		);
		// Extensions finish a copy on the action WooCommerce fires in wp-admin.
		add_action(
			'woocommerce_product_duplicate',
			static function ( $copy, $product ) {
				update_post_meta( $copy->get_id(), '_copied_by_extension_from', $product->get_id() );
			},
			10,
			2
		);

		$copy_id = $this->duplicate( $source->get_id() )['data']['id'];

		$this->assertSame( array( array( $copy_id, $source->get_id() ) ), $announced );
		$this->assertSame( (string) $source->get_id(), get_post_meta( $copy_id, '_copied_by_extension_from', true ) );
	}

	public function test_a_copy_that_could_not_be_saved_is_reported() {
		$source = new \WC_Product_Simple();
		$source->set_name( 'Blue Mug' );
		$source->save();
		$this->sign_in_as_staff( 'products.view', 'products.create' );

		add_filter( 'wp_insert_post_empty_content', '__return_true' );
		$refused = $this->duplicate( $source->get_id() );
		remove_filter( 'wp_insert_post_empty_content', '__return_true' );
		add_action(
			'woocommerce_product_duplicate_before_save',
			static function () {
				throw new \Exception( 'Bundles cannot be copied.' );
			}
		);
		$stopped = $this->duplicate( $source->get_id() );

		$this->assertFalse( $refused['success'] );
		$this->assertSame( 'The product could not be duplicated. Please try again.', $refused['data']['error'] );
		$this->assertFalse( $stopped['success'] );
		$this->assertSame( 'Bundles cannot be copied.', $stopped['data']['error'] );
		$this->assertSame( 0, did_action( 'storesuite_product_duplicated' ) );
	}

	/**
	 * A variable product: two sizes, each with its own SKU and price.
	 *
	 * @return \WC_Product_Variable
	 */
	private function variable_product() {
		$size = new \WC_Product_Attribute();
		$size->set_name( 'Size' );
		$size->set_options( array( 'S', 'L' ) );
		$size->set_visible( true );
		$size->set_variation( true );

		$product = new \WC_Product_Variable();
		$product->set_name( 'T-Shirt' );
		$product->set_sku( 'TEE' );
		$product->set_attributes( array( $size ) );
		$product->save();

		foreach ( array( 'S' => '10', 'L' => '12' ) as $option => $price ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
			$variation->set_attributes( array( 'size' => $option ) );
			$variation->set_sku( 'TEE-' . $option );
			$variation->set_regular_price( $price );
			$variation->save();
		}

		return wc_get_product( $product->get_id() );
	}

	/**
	 * Number of products and variations in the store, whatever their status.
	 *
	 * @return int
	 */
	private function products_and_variations() {
		return count(
			get_posts(
				array(
					'post_type'   => array( 'product', 'product_variation' ),
					'post_status' => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			)
		);
	}
}
