<?php
/**
 * Inline edit tests: one cell of a Products list row, changed in place.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Sends the inline edit request as store owners and as staff with the
 * Employee Manager's capability grants on, as on a live site.
 */
class ProductInlineEditTest extends StoreSuiteAjaxTestCase {

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Turn on the Employee Manager's grants.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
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
		$product->set_description( 'Holds everything.' );
		$product->set_sku( $sku );
		$product->save();

		return $product->get_id();
	}

	/**
	 * Save one cell.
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

	public function test_staff_with_edit_change_the_status_and_get_the_row_back() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();

		$response = $this->edit_cell( $product_id, 'status', 'draft' );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$product = wc_get_product( $product_id );
		$this->assertSame( 'draft', $product->get_status() );
		$this->assertSame( 'Canvas Tote', $product->get_name() );
		$this->assertSame( 'TOTE-001', $product->get_sku() );
		$this->assertSame( '25', $product->get_regular_price() );
		$this->assertSame( 'Holds everything.', $product->get_description() );

		$row = $response['data']['row'];
		$this->assertStringContainsString( 'id="product-row-' . $product_id . '"', $row );
		$this->assertStringContainsString( 'Canvas Tote', $row );
		$this->assertMatchesRegularExpression( '#storesuite-badge-default">\s*Draft\s*<#', $row );
	}

	public function test_the_status_takes_only_the_allowed_statuses() {
		$this->create_storesuite_users();
		wp_set_current_user( $this->shop_manager_id );
		$product_id = $this->product();

		foreach ( array( 'pending', 'draft', 'private', 'publish' ) as $status ) {
			$response = $this->edit_cell( $product_id, 'status', $status );
			$this->assertTrue( $response['success'], $status . ': ' . wp_json_encode( $response ) );
			$this->assertSame( $status, get_post_status( $product_id ) );
		}

		foreach ( array( 'trash', 'future', 'auto-draft', 'inherit', 'not-a-status', '', array( 'draft' ) ) as $status ) {
			$response = $this->edit_cell( $product_id, 'status', $status );
			$this->assertFalse( $response['success'], wp_json_encode( $status ) );
			$this->assertSame( 'Choose one of the listed statuses.', $response['data']['message'] );
			$this->assertSame( 'publish', get_post_status( $product_id ) );
		}
	}

	public function test_the_sku_is_saved_and_can_be_emptied() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();

		$response = $this->edit_cell( $product_id, 'sku', ' TOTE-2\\" ' );
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 'TOTE-2"', wc_get_product( $product_id )->get_sku(), 'Slashes added to the request are not stored.' );
		$this->assertStringContainsString( 'TOTE-2&quot;', $response['data']['row'] );
		$this->assertSame( 'publish', get_post_status( $product_id ) );

		$response = $this->edit_cell( $product_id, 'sku', '' );
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( '', wc_get_product( $product_id )->get_sku() );
		$this->assertStringContainsString( 'class="no-sku"', $response['data']['row'] );
	}

	public function test_a_sku_of_another_product_is_refused() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();
		$this->product( 'Enamel Mug', 'MUG-001' );

		$response = $this->edit_cell( $product_id, 'sku', 'MUG-001' );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'Another product already uses the SKU "MUG-001".', $response['data']['message'] );
		$this->assertSame( 'TOTE-001', wc_get_product( $product_id )->get_sku() );

		$response = $this->edit_cell( $product_id, 'sku', 'TOTE-001' );
		$this->assertTrue( $response['success'], 'A product may keep its own SKU.' );
	}

	public function test_an_unknown_field_is_refused() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();

		foreach ( array( '', 'name', 'post_author', array( 'sku' ) ) as $field ) {
			$response = $this->edit_cell( $product_id, $field, 'draft' );
			$this->assertFalse( $response['success'], wp_json_encode( $field ) );
			$this->assertSame( 'This field cannot be edited here.', $response['data']['message'] );
		}

		$product = wc_get_product( $product_id );
		$this->assertSame( 'publish', $product->get_status() );
		$this->assertSame( 'Canvas Tote', $product->get_name() );
		$this->assertSame( 'TOTE-001', $product->get_sku() );
	}

	public function test_a_sku_without_a_text_value_is_refused() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();

		foreach ( array( array(), array( 'value' => array( 'A', 'B' ) ) ) as $value ) {
			$response = $this->do_ajax(
				'storesuite_product_inline_edit',
				array(
					'product_id' => $product_id,
					'field'      => 'sku',
				) + $value
			);
			$this->assertFalse( $response['success'], wp_json_encode( $value ) );
			$this->assertSame( 'TOTE-001', wc_get_product( $product_id )->get_sku(), 'A request without a value does not empty the SKU.' );
		}
	}

	public function test_a_product_that_is_not_on_the_list_is_refused() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$page_id    = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$trashed_id = $this->product();
		wp_trash_post( $trashed_id );

		foreach ( array( 0, 999999999, $page_id, $trashed_id ) as $product_id ) {
			$response = $this->edit_cell( $product_id, 'status', 'draft' );
			$this->assertFalse( $response['success'], (string) $product_id );
			$this->assertSame( 'This product could not be found.', $response['data']['message'] );
		}

		$this->assertSame( 'publish', get_post_status( $page_id ) );
		$this->assertSame( 'trash', get_post_status( $trashed_id ), 'An inline edit does not take a product out of the trash.' );
	}

	public function test_a_product_the_site_keeps_the_user_from_editing_is_refused() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$locked_id = $this->product();
		$open_id   = $this->product( 'Enamel Mug', 'MUG-001' );
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) use ( $locked_id ) {
				return 'edit_post' === $cap && (int) $args[0] === $locked_id ? array( 'do_not_allow' ) : $caps;
			},
			10,
			4
		);

		$response = $this->edit_cell( $locked_id, 'status', 'draft' );
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'You are not allowed to edit this product.', $response['data']['message'] );
		$this->assertSame( 'publish', get_post_status( $locked_id ) );

		$this->assertTrue( $this->edit_cell( $open_id, 'status', 'draft' )['success'] );
	}

	public function test_a_cell_the_list_does_not_open_is_refused() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$scheduled = wc_get_product( $this->product() );
		$scheduled->set_status( 'future' );
		$scheduled->set_date_created( time() + WEEK_IN_SECONDS );
		$scheduled->save();

		$response = $this->edit_cell( $scheduled->get_id(), 'status', 'publish' );
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'This field cannot be edited here.', $response['data']['message'] );
		$this->assertSame( 'future', get_post_status( $scheduled->get_id() ) );

		add_filter( 'wc_product_sku_enabled', '__return_false' );
		$this->assertFalse( $this->edit_cell( $scheduled->get_id(), 'sku', 'TOTE-9' )['success'] );
		$this->assertSame( 'TOTE-001', wc_get_product( $scheduled->get_id() )->get_sku( 'edit' ) );
	}
}
