<?php
/**
 * Inline edit tests: one cell of a Products list row, changed in place.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Installer as InventoryInstaller;
use PluginizeLab\StoreSuite\Modules\InventoryManager\StockLog;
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
		InventoryInstaller::install();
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
	 * A published product that manages its own stock.
	 *
	 * @param int $quantity Stock quantity.
	 * @return int Product ID.
	 */
	private function product_with_stock( $quantity ) {
		$product = wc_get_product( $this->product( 'Enamel Mug', 'MUG-001' ) );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $quantity );

		return $product->save();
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

	/**
	 * Check the stored regular and sale price.
	 *
	 * @param string $regular    Regular price.
	 * @param string $sale       Sale price.
	 * @param int    $product_id Product ID.
	 * @param string $message    Failure message.
	 */
	private function assertPrices( $regular, $sale, $product_id, $message = '' ) {
		$product = wc_get_product( $product_id );
		$this->assertSame( array( $regular, $sale ), array( $product->get_regular_price(), $product->get_sale_price() ), $message );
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

	public function test_the_regular_and_sale_price_are_saved_together() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();

		$response = $this->edit_cell(
			$product_id,
			'price',
			array(
				'regular_price' => '30',
				'sale_price'    => ' 19.99 ',
			)
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertPrices( '30', '19.99', $product_id );
		$this->assertSame( '19.99', wc_get_product( $product_id )->get_price() );
		$this->assertStringContainsString( '19.99', $response['data']['row'] );
		$this->assertSame( 'TOTE-001', wc_get_product( $product_id )->get_sku() );
	}

	public function test_a_sale_price_that_is_not_lower_than_the_regular_price_is_refused() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();

		foreach ( array( array( '30', '30' ), array( '30', '30.00' ), array( '9', '10' ), array( '', '10' ), array( '0', '0' ) ) as $prices ) {
			$response = $this->edit_cell(
				$product_id,
				'price',
				array(
					'regular_price' => $prices[0],
					'sale_price'    => $prices[1],
				)
			);
			$this->assertFalse( $response['success'], wp_json_encode( $prices ) );
			$this->assertSame( 'The sale price must be lower than the regular price.', $response['data']['message'] );
			$this->assertPrices( '25', '', $product_id, wp_json_encode( $prices ) );
		}
	}

	public function test_an_invalid_price_is_refused_and_the_old_one_kept() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();

		foreach ( array( 'abc', '-5', '12abc', '$12', '1,234.50', '1.2.3', '1 000', '1e3', '.' ) as $price ) {
			foreach ( array( array( $price, '' ), array( '99999', $price ) ) as $prices ) {
				$response = $this->edit_cell(
					$product_id,
					'price',
					array(
						'regular_price' => $prices[0],
						'sale_price'    => $prices[1],
					)
				);
				$this->assertFalse( $response['success'], wp_json_encode( $prices ) );
				$this->assertSame( sprintf( '"%s" is not a valid price. Use digits only, with "." before the decimals.', $price ), $response['data']['message'] );
				$this->assertPrices( '25', '', $product_id, wp_json_encode( $prices ) );
			}
		}
	}

	public function test_prices_use_the_decimal_separator_of_the_store() {
		update_option( 'woocommerce_price_decimal_sep', ',' );
		update_option( 'woocommerce_price_thousand_sep', '.' );
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();

		$response = $this->edit_cell(
			$product_id,
			'price',
			array(
				'regular_price' => '1234,5',
				'sale_price'    => '999,99',
			)
		);
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertPrices( '1234.5', '999.99', $product_id );

		$button = new \WP_HTML_Tag_Processor( $response['data']['row'] );
		while ( $button->next_tag( array( 'class_name' => 'storesuite-inline-edit-button' ) ) ) {
			if ( 'price' === $button->get_attribute( 'data-inline-field' ) ) {
				$prices = json_decode( $button->get_attribute( 'data-inline-value' ), true );
			}
		}
		$this->assertSame(
			array(
				'regular_price' => '1234,5',
				'sale_price'    => '999,99',
			),
			$prices ?? null,
			'The editor starts from prices written the way it takes them.'
		);

		// In this store 1.500 reads as fifteen hundred, which is not what would be saved.
		$response = $this->edit_cell(
			$product_id,
			'price',
			array(
				'regular_price' => '1.500',
				'sale_price'    => '',
			)
		);
		$this->assertFalse( $response['success'] );
		$this->assertSame( '"1.500" is not a valid price. Use digits only, with "," before the decimals.', $response['data']['message'] );
		$this->assertPrices( '1234.5', '999.99', $product_id );
	}

	public function test_both_prices_can_be_emptied() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();
		$prices     = static function ( $regular, $sale ) {
			return array(
				'regular_price' => $regular,
				'sale_price'    => $sale,
			);
		};

		$this->assertTrue( $this->edit_cell( $product_id, 'price', $prices( '30', '20' ) )['success'] );
		$this->assertTrue( $this->edit_cell( $product_id, 'price', $prices( '30', '' ) )['success'] );
		$this->assertPrices( '30', '', $product_id );
		$this->assertSame( '30', wc_get_product( $product_id )->get_price(), 'The sale is over.' );

		$this->assertTrue( $this->edit_cell( $product_id, 'price', $prices( '', '' ) )['success'] );
		$this->assertPrices( '', '', $product_id );
	}

	public function test_a_price_request_without_both_prices_is_refused() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();

		foreach ( array( '30', array(), array( 'regular_price' => '30' ), array( 'sale_price' => '3' ), array( 'regular_price' => array( '30' ), 'sale_price' => '' ) ) as $value ) {
			$response = $this->edit_cell( $product_id, 'price', $value );
			$this->assertFalse( $response['success'], wp_json_encode( $value ) );
			$this->assertSame( 'Enter a valid price.', $response['data']['message'] );
			$this->assertPrices( '25', '', $product_id, wp_json_encode( $value ) );
		}
	}

	public function test_the_price_of_a_variable_or_grouped_product_is_refused() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );

		foreach ( array( new \WC_Product_Variable(), new \WC_Product_Grouped() ) as $product ) {
			$product->set_name( 'Gift Set' );
			$product_id = $product->save();

			$response = $this->edit_cell(
				$product_id,
				'price',
				array(
					'regular_price' => '30',
					'sale_price'    => '',
				)
			);
			$this->assertFalse( $response['success'], $product->get_type() );
			$this->assertSame( 'This field cannot be edited here.', $response['data']['message'] );
			$this->assertSame( '', get_post_meta( $product_id, '_regular_price', true ) );
		}
	}

	public function test_the_stock_quantity_is_saved_and_moves_the_stock_status() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product_with_stock( 5 );

		$response = $this->edit_cell( $product_id, 'stock_quantity', ' 12 ' );
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 12, wc_get_product( $product_id )->get_stock_quantity() );
		$this->assertStringContainsString( 'In stock(12)', $response['data']['row'] );

		$response = $this->edit_cell( $product_id, 'stock_quantity', '0' );
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 0, wc_get_product( $product_id )->get_stock_quantity() );
		$this->assertSame( 'outofstock', wc_get_product( $product_id )->get_stock_status() );
		$this->assertStringContainsString( 'Out of stock', $response['data']['row'] );
	}

	public function test_an_invalid_stock_quantity_is_refused_and_the_old_one_kept() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product_with_stock( 5 );

		foreach ( array( '', ' ', 'abc', '12abc', '1,200', '1e3', '2.5', '--1', '99999999999999999999', array( '12' ) ) as $quantity ) {
			$response = $this->edit_cell( $product_id, 'stock_quantity', $quantity );
			$this->assertFalse( $response['success'], wp_json_encode( $quantity ) );
			$this->assertSame( 'Enter a valid stock quantity.', $response['data']['message'] );
			$this->assertSame( 5, wc_get_product( $product_id )->get_stock_quantity(), wp_json_encode( $quantity ) );
		}
	}

	public function test_a_store_that_counts_in_decimals_takes_a_decimal_quantity() {
		remove_filter( 'woocommerce_stock_amount', 'intval' );
		add_filter( 'woocommerce_stock_amount', 'floatval' );
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product_with_stock( 5 );

		$response = $this->edit_cell( $product_id, 'stock_quantity', '2.5' );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 2.5, wc_get_product( $product_id )->get_stock_quantity() );
	}

	public function test_the_stock_quantity_is_refused_where_the_product_does_not_manage_its_own_stock() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );

		$variable = new \WC_Product_Variable();
		$variable->set_name( 'Gift Set' );
		$variable->set_manage_stock( true );
		$variable->set_stock_quantity( 5 );

		foreach ( array( $this->product(), $variable->save() ) as $product_id ) {
			$before   = wc_get_product( $product_id )->get_stock_quantity();
			$response = $this->edit_cell( $product_id, 'stock_quantity', '12' );
			$this->assertFalse( $response['success'], wc_get_product( $product_id )->get_type() );
			$this->assertSame( 'This field cannot be edited here.', $response['data']['message'] );
			$this->assertSame( $before, wc_get_product( $product_id )->get_stock_quantity() );
		}

		$managed_id = $this->product_with_stock( 5 );
		update_option( 'woocommerce_manage_stock', 'no' );
		$this->assertFalse( $this->edit_cell( $managed_id, 'stock_quantity', '12' )['success'], 'Stock management is off for the store.' );
		$this->assertSame( 5, wc_get_product( $managed_id )->get_stock_quantity() );
	}

	public function test_the_stock_status_is_saved_where_the_product_does_not_manage_stock() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$grouped = new \WC_Product_Grouped();
		$grouped->set_name( 'Gift Set' );

		foreach ( array( $this->product(), $grouped->save() ) as $product_id ) {
			foreach ( array(
				'outofstock'  => 'Out of stock',
				'onbackorder' => 'On backorder',
				'instock'     => 'In stock',
			) as $status => $badge ) {
				$response = $this->edit_cell( $product_id, 'stock_status', $status );
				$this->assertTrue( $response['success'], $status . ': ' . wp_json_encode( $response ) );
				$this->assertSame( $status, wc_get_product( $product_id )->get_stock_status() );
				$this->assertStringContainsString( '>' . $badge . '<', $response['data']['row'] );
			}
			$this->assertFalse( wc_get_product( $product_id )->get_manage_stock(), 'Stock management stays off.' );
		}
	}

	public function test_an_unknown_stock_status_is_refused() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$product_id = $this->product();
		$this->assertTrue( $this->edit_cell( $product_id, 'stock_status', 'outofstock' )['success'] );

		foreach ( array( '', 'In stock', 'INSTOCK', 'sold-out', array( 'instock' ) ) as $status ) {
			$response = $this->edit_cell( $product_id, 'stock_status', $status );
			$this->assertFalse( $response['success'], wp_json_encode( $status ) );
			$this->assertSame( 'Choose one of the listed stock statuses.', $response['data']['message'] );
			$this->assertSame( 'outofstock', wc_get_product( $product_id )->get_stock_status(), wp_json_encode( $status ) );
		}
	}

	public function test_the_stock_status_is_refused_where_woocommerce_works_it_out() {
		$this->sign_in_as_staff( 'products.view', 'products.edit' );

		$variable = new \WC_Product_Variable();
		$variable->set_name( 'Gift Set' );
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $variable->save() );
		$variation->set_regular_price( '5' );
		$variation->save();
		$variable = wc_get_product( $variable->get_id() );
		$variable->save();

		$external = new \WC_Product_External();
		$external->set_name( 'Affiliate Mug' );

		foreach ( array( $this->product_with_stock( 5 ), $variable->get_id(), $external->save() ) as $product_id ) {
			$response = $this->edit_cell( $product_id, 'stock_status', 'outofstock' );
			$this->assertFalse( $response['success'], wc_get_product( $product_id )->get_type() );
			$this->assertSame( 'This field cannot be edited here.', $response['data']['message'] );
			$this->assertSame( 'instock', wc_get_product( $product_id )->get_stock_status(), wc_get_product( $product_id )->get_type() );
		}
	}

	public function test_a_stock_quantity_change_is_recorded_in_the_movement_log() {
		$product_id = $this->product_with_stock( 5 );
		( new StockLog() )->register();
		$user_id = $this->sign_in_as_staff( 'products.view', 'products.edit' );

		$this->assertTrue( $this->edit_cell( $product_id, 'stock_quantity', '12' )['success'] );
		$this->assertFalse( $this->edit_cell( $product_id, 'stock_quantity', 'abc' )['success'] );

		$rows = StockLog::query( array( 'product_id' => $product_id ) )['items'];
		$this->assertCount( 1, $rows, 'One row for the change, none for the refused one.' );
		$this->assertSame( array( '5', '12', (string) $user_id ), array( $rows[0]['qty_before'], $rows[0]['qty_after'], $rows[0]['user_id'] ) );
	}
}
