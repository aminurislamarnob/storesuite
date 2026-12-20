<?php
/**
 * Edit history tests: recording and undoing a product bulk edit.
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
 * Sends the bulk edit popup's request and undo requests, and checks the
 * products and the History page afterwards, with the Employee Manager's
 * capability grants on, as on a live site.
 */
class BulkEditHistoryTest extends StoreSuiteAjaxTestCase {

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
		// PHPUnit restores hooks between requests while WooCommerce's class remains loaded.
		if ( class_exists( 'WC_Admin_Post_Types', false ) && ! has_action( 'woocommerce_product_bulk_and_quick_edit' ) ) {
			new \WC_Admin_Post_Types();
		}
		update_option( 'woocommerce_manage_stock', 'yes' );
		$this->switch_module_on();
		$this->create_storesuite_users();
		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * A published product on the list, costing $25.
	 *
	 * @param string        $name   Name.
	 * @param callable|null $change Receives the product before it is saved.
	 * @return int Product ID.
	 */
	private function product( $name, $change = null ) {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_regular_price( '25' );
		if ( $change ) {
			$change( $product );
		}
		$product->save();

		return $product->get_id();
	}

	/**
	 * Submit the bulk edit popup.
	 *
	 * @param int[] $product_ids Ticked products.
	 * @param array $fields      The fields filled in; the others are sent as "No change".
	 * @return array Decoded response.
	 */
	private function bulk_edit( array $product_ids, array $fields ) {
		$unchanged = array_fill_keys(
			array( 'comment_status', 'change_regular_price', '_regular_price', 'change_sale_price', '_sale_price', 'change_cogs_value', '_cogs_value', '_tax_status', '_tax_class', 'change_weight', '_weight', 'change_dimensions', '_length', '_width', '_height', '_shipping_class', '_visibility', '_featured', '_stock_status', '_manage_stock', 'change_stock', '_stock', '_backorders', '_sold_individually' ),
			''
		);
		$response  = $this->do_ajax(
			'storesuite_bulk_edit_products',
			$fields + $unchanged + array(
				'post_type'                    => 'product',
				'post'                         => $product_ids,
				'_status'                      => '-1',
				'woocommerce_bulk_edit'        => '1',
				'woocommerce_quick_edit_nonce' => wp_create_nonce( 'woocommerce_quick_edit_nonce' ),
			)
		);
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );

		return $response;
	}

	/**
	 * Undo what a response offers to undo.
	 *
	 * @param array $response Decoded response of a bulk edit.
	 * @return array Data of the undo response.
	 */
	private function undo( array $response ) {
		$undo = $this->do_ajax( 'storesuite_undo_edit', array( 'entry_id' => $response['data']['undo']['entry_id'] ) );
		$this->assertTrue( $undo['success'], wp_json_encode( $undo ) );

		return $undo['data'];
	}

	public function test_a_bulk_edit_is_one_entry_and_is_undone_as_a_whole() {
		$beanie = $this->product( 'Beanie' );
		$candle = $this->product( 'Candle' );

		$response = $this->bulk_edit( array( $beanie, $candle ), array( '_status' => 'draft' ) );

		$this->assertSame( '2 products updated.', $response['data']['message'] );
		$entries = $this->history_entries();
		$this->assertCount( 1, $entries );
		$this->assertSame( 'Bulk edit', $entries[0]['action'] );
		$this->assertSame( 'Beanie and 1 more', $entries[0]['summary'] );
		$this->assertSame(
			array(
				array( 'Beanie', 'Status', 'Online', 'Draft' ),
				array( 'Candle', 'Status', 'Online', 'Draft' ),
			),
			$entries[0]['changes']
		);

		$undo = $this->undo( $response );

		$this->assertSame( array( 2, 0 ), array( $undo['reverted'], $undo['skipped'] ) );
		$this->assertSame( array( 'publish', 'publish' ), array( get_post_status( $beanie ), get_post_status( $candle ) ) );
	}

	/**
	 * The built-in fields of the popup as WooCommerce returns them.
	 *
	 * @param int $product_id Product ID.
	 * @return array Field => value.
	 */
	private function stored( $product_id ) {
		$product = wc_get_product( $product_id );

		return array(
			'status'             => $product->get_status(),
			'regular_price'      => $product->get_regular_price(),
			'sale_price'         => $product->get_sale_price(),
			'stock_quantity'     => $product->get_stock_quantity(),
			'stock_status'       => $product->get_stock_status(),
			'manage_stock'       => $product->get_manage_stock(),
			'backorders'         => $product->get_backorders(),
			'sold_individually'  => $product->get_sold_individually(),
			'tax_status'         => $product->get_tax_status(),
			'tax_class'          => $product->get_tax_class(),
			'weight'             => $product->get_weight(),
			'length'             => $product->get_length(),
			'width'              => $product->get_width(),
			'height'             => $product->get_height(),
			'shipping_class'     => $product->get_shipping_class(),
			'catalog_visibility' => $product->get_catalog_visibility(),
			'featured'           => $product->get_featured(),
			'cost_of_goods'      => $product->get_cogs_value(),
			'reviews_allowed'    => $product->get_reviews_allowed(),
		);
	}

	public function test_every_field_of_the_popup_is_recorded_and_put_back() {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_feature_cost_of_goods_sold_enabled', 'yes' );
		self::factory()->term->create(
			array(
				'taxonomy' => 'product_shipping_class',
				'name'     => 'Bulky',
				'slug'     => 'bulky',
			)
		);
		$beanie   = $this->product(
			'Beanie',
			static function ( $product ) {
				$product->set_stock_status( 'outofstock' );
			}
		);
		$original = $this->stored( $beanie );

		$response = $this->bulk_edit(
			array( $beanie ),
			array(
				'_status'              => 'private',
				'comment_status'       => 'closed',
				'change_regular_price' => '1',
				'_regular_price'       => '40',
				'change_sale_price'    => '1',
				'_sale_price'          => '32',
				'change_cogs_value'    => '1',
				'_cogs_value'          => '8',
				'_tax_status'          => 'shipping',
				'_tax_class'           => 'reduced-rate',
				'change_weight'        => '1',
				'_weight'              => '2.5',
				'change_dimensions'    => '1',
				'_length'              => '30',
				'_width'               => '20',
				'_height'              => '10',
				'_shipping_class'      => 'bulky',
				'_visibility'          => 'catalog',
				'_featured'            => 'yes',
				'_manage_stock'        => 'yes',
				'change_stock'         => '1',
				'_stock'               => '14',
				'_backorders'          => 'notify',
				'_sold_individually'   => 'yes',
			)
		);

		$this->assertSame(
			array(
				array( 'Beanie', 'Status', 'Online', 'Private' ),
				array( 'Beanie', 'Regular price', '$25.00', '$40.00' ),
				array( 'Beanie', 'Sale price', '—', '$32.00' ),
				array( 'Beanie', 'Stock quantity', '—', '14' ),
				array( 'Beanie', 'Stock status', 'Out of stock', 'In stock' ),
				array( 'Beanie', 'Stock management', 'No', 'Yes' ),
				array( 'Beanie', 'Backorders', 'Do not allow', 'Allow, but notify customer' ),
				array( 'Beanie', 'Sold individually', 'No', 'Yes' ),
				array( 'Beanie', 'Tax status', 'Taxable', 'Shipping only' ),
				array( 'Beanie', 'Tax class', 'Standard', 'Reduced rate' ),
				array( 'Beanie', 'Weight', '—', '2.5' ),
				array( 'Beanie', 'Length', '—', '30' ),
				array( 'Beanie', 'Width', '—', '20' ),
				array( 'Beanie', 'Height', '—', '10' ),
				array( 'Beanie', 'Shipping class', '—', 'Bulky' ),
				array( 'Beanie', 'Catalog visibility', 'Shop and search results', 'Shop only' ),
				array( 'Beanie', 'Featured', 'No', 'Yes' ),
				array( 'Beanie', 'Reviews allowed', 'Yes', 'No' ),
				array( 'Beanie', 'Cost of goods', '—', '$8.00' ),
			),
			$this->history_entries()[0]['changes']
		);

		$undo = $this->undo( $response );

		$this->assertSame( array( 19, 0 ), array( $undo['reverted'], $undo['skipped'] ) );
		$this->assertSame( $original, $this->stored( $beanie ) );
	}

	public function test_only_products_and_fields_whose_value_really_changed_are_recorded() {
		$beanie = $this->product( 'Beanie' );
		$candle = $this->product(
			'Candle',
			static function ( $product ) {
				$product->set_weight( '2.50' );
				$product->set_featured( true );
			}
		);
		$fields = array(
			'change_weight' => '1',
			'_weight'       => '2.5',
			'_featured'     => 'yes',
		);

		$this->bulk_edit( array( $beanie, $candle ), $fields );
		$this->assertSame(
			array(
				array( 'Beanie', 'Weight', '—', '2.5' ),
				array( 'Beanie', 'Featured', 'No', 'Yes' ),
			),
			$this->history_entries()[0]['changes']
		);

		$response = $this->bulk_edit( array( $beanie, $candle ), $fields );
		$this->assertCount( 1, $this->history_entries() );
		$this->assertArrayNotHasKey( 'undo', $response['data'] );
	}

	public function test_a_relative_price_change_is_recorded_by_its_result() {
		$beanie = $this->product( 'Beanie' );
		$mug    = $this->product(
			'Mug',
			static function ( $product ) {
				$product->set_regular_price( '9.99' );
			}
		);

		$response = $this->bulk_edit(
			array( $beanie, $mug ),
			array(
				'change_regular_price' => '2',
				'_regular_price'       => '10%',
			)
		);

		$this->assertSame(
			array(
				array( 'Beanie', 'Regular price', '$25.00', '$27.50' ),
				array( 'Mug', 'Regular price', '$9.99', '$10.99' ),
			),
			$this->history_entries()[0]['changes']
		);

		$this->undo( $response );

		$this->assertSame( array( '25', '9.99' ), array( wc_get_product( $beanie )->get_regular_price(), wc_get_product( $mug )->get_regular_price() ) );
	}

	public function test_what_a_bulk_edit_wrote_before_it_broke_off_is_recorded() {
		$beanie = $this->product( 'Beanie' );
		$candle = $this->product( 'Candle' );
		add_action(
			'woocommerce_before_product_object_save',
			static function ( $product ) use ( $candle ) {
				if ( $candle === $product->get_id() ) {
					throw new \RuntimeException( 'Disk full.' );
				}
			}
		);

		try {
			$this->bulk_edit( array( $beanie, $candle ), array( '_featured' => 'yes' ) );
			$this->fail( 'The bulk edit breaks off.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'Disk full.', $e->getMessage() );
		}

		$this->assertSame( array( array( 'Beanie', 'Featured', 'No', 'Yes' ) ), $this->history_entries()[0]['changes'] );
	}

	public function test_the_sale_dates_a_price_change_removes_are_put_back() {
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );
		$from     = strtotime( 'tomorrow 10:00 UTC' );
		$to       = $from + WEEK_IN_SECONDS;
		$beanie   = $this->product(
			'Beanie',
			static function ( $product ) use ( $from, $to ) {
				$product->set_sale_price( '20' );
				$product->set_date_on_sale_from( $from );
				$product->set_date_on_sale_to( $to );
			}
		);
		$response = $this->bulk_edit(
			array( $beanie ),
			array(
				'change_regular_price' => '1',
				'_regular_price'       => '30',
			)
		);
		$this->assertTrue( wc_get_product( $beanie )->is_on_sale(), 'WooCommerce starts the sale at once.' );
		$this->assertSame(
			array(
				array( 'Beanie', 'Regular price', '$25.00', '$30.00' ),
				array( 'Beanie', 'Sale start', gmdate( 'Y-m-d H:i', $from ), '—' ),
				array( 'Beanie', 'Sale end', gmdate( 'Y-m-d H:i', $to ), '—' ),
			),
			$this->history_entries()[0]['changes']
		);

		$undo = $this->undo( $response );

		$this->assertSame( array( 3, 0 ), array( $undo['reverted'], $undo['skipped'] ) );
		$product = wc_get_product( $beanie );
		$this->assertFalse( $product->is_on_sale() );
		$this->assertSame( '25', $product->get_price() );
		$this->assertSame( array( $from, $to ), array( $product->get_date_on_sale_from()->getTimestamp(), $product->get_date_on_sale_to()->getTimestamp() ) );
	}

	/**
	 * A $100 product on sale until tomorrow whose regular price a bulk edit raises to $110, which removes the end of the sale.
	 *
	 * @param string $sale_price Sale price before the edit.
	 * @return array{0:int,1:array} Product ID, and the response of the bulk edit.
	 */
	private function raise_regular_price_during_sale( $sale_price = '80' ) {
		$beanie   = $this->product(
			'Beanie',
			static function ( $product ) use ( $sale_price ) {
				$product->set_regular_price( '100' );
				$product->set_sale_price( $sale_price );
				$product->set_date_on_sale_to( strtotime( 'tomorrow' ) );
			}
		);
		$response = $this->bulk_edit(
			array( $beanie ),
			array(
				'change_regular_price' => '1',
				'_regular_price'       => '110',
			)
		);
		$this->assertNull( wc_get_product( $beanie )->get_date_on_sale_to(), 'WooCommerce removes the end of the sale.' );

		return array( $beanie, $response );
	}

	/**
	 * Someone starts another sale after the bulk edit. The old sale's end is not its end.
	 *
	 * @dataProvider newer_sales
	 *
	 * @param string $sale_price    Price of the newer sale.
	 * @param string $regular_price Regular price the undo leaves.
	 * @param int[]  $counts        Changes reverted and skipped.
	 */
	public function test_the_end_of_a_sale_is_not_given_to_a_newer_sale( $sale_price, $regular_price, array $counts ) {
		list( $beanie, $response ) = $this->raise_regular_price_during_sale();
		$product                   = wc_get_product( $beanie );
		$product->set_sale_price( $sale_price );
		$product->save();

		$undo = $this->undo( $response );

		$product = wc_get_product( $beanie );
		$this->assertNull( $product->get_date_on_sale_to(), 'The newer sale goes on.' );
		$this->assertSame( array( $regular_price, $sale_price ), array( $product->get_regular_price(), $product->get_sale_price() ) );
		$this->assertSame( $counts, array( $undo['reverted'], $undo['skipped'] ) );
	}

	public static function newer_sales() {
		return array(
			'one the old regular price cannot have' => array( '105', '110', array( 0, 2 ) ),
			'one the old regular price can have'    => array( '90', '100', array( 1, 1 ) ),
			'no sale any more'                      => array( '', '100', array( 1, 1 ) ),
		);
	}

	public function test_sale_dates_stay_out_when_their_sale_price_cannot_be_put_back() {
		$beanie   = $this->product(
			'Beanie',
			static function ( $product ) {
				$product->set_sale_price( '20' );
				$product->set_date_on_sale_to( strtotime( 'tomorrow' ) );
			}
		);
		$response = $this->bulk_edit(
			array( $beanie ),
			array(
				'change_sale_price' => '1',
				'_sale_price'       => '10',
			)
		);
		$product  = wc_get_product( $beanie );
		$product->set_regular_price( '15' );
		$product->save();

		$undo = $this->undo( $response );

		$product = wc_get_product( $beanie );
		$this->assertSame( array( '15', '10', null ), array( $product->get_regular_price(), $product->get_sale_price(), $product->get_date_on_sale_to() ) );
		$this->assertSame( array( 0, 2 ), array( $undo['reverted'], $undo['skipped'] ) );
	}

	public function test_a_new_sale_price_alone_does_not_list_the_sale_dates() {
		$beanie = $this->product(
			'Beanie',
			static function ( $product ) {
				$product->set_sale_price( '20' );
				$product->set_date_on_sale_to( strtotime( 'tomorrow' ) );
			}
		);

		$this->do_ajax(
			'storesuite_product_inline_edit',
			array(
				'product_id' => $beanie,
				'field'      => 'price',
				'value'      => array(
					'regular_price' => '25',
					'sale_price'    => '15',
				),
			)
		);

		$this->assertSame( array( array( 'Beanie', 'Sale price', '$20.00', '$15.00' ) ), $this->history_entries()[0]['changes'] );
	}

	public function test_a_scheduled_product_put_online_is_scheduled_again() {
		$date     = time() + DAY_IN_SECONDS;
		$beanie   = $this->product(
			'Beanie',
			static function ( $product ) use ( $date ) {
				$product->set_date_created( $date );
				$product->set_status( 'future' );
			}
		);
		$response = $this->bulk_edit( array( $beanie ), array( '_status' => 'publish' ) );
		$this->assertSame( 'publish', get_post_status( $beanie ) );
		$this->assertLessThanOrEqual( time(), wc_get_product( $beanie )->get_date_created()->getTimestamp() );

		$undo = $this->undo( $response );

		$this->assertSame( 0, $undo['skipped'] );
		$this->assertSame( 'future', get_post_status( $beanie ) );
		$this->assertSame( $date, wc_get_product( $beanie )->get_date_created()->getTimestamp() );
	}

	/**
	 * A published variable product with a Blue variation in stock and a Red
	 * one that is not, each priced at $25.
	 *
	 * @param callable|null $change Receives the variable product before it is saved again.
	 * @return int[] IDs of the product, Blue and Red.
	 */
	private function hoodie( $change = null ) {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Color' );
		$attribute->set_options( array( 'Blue', 'Red' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		$hoodie = new \WC_Product_Variable();
		$hoodie->set_name( 'Hoodie' );
		$hoodie->set_status( 'publish' );
		$hoodie->set_attributes( array( $attribute ) );
		$hoodie->save();

		$ids = array( $hoodie->get_id() );
		foreach ( array(
			'Blue' => 'instock',
			'Red'  => 'outofstock',
		) as $color => $stock_status ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $hoodie->get_id() );
			$variation->set_attributes( array( 'color' => $color ) );
			$variation->set_regular_price( '25' );
			$variation->set_stock_status( $stock_status );
			$variation->save();
			$ids[] = $variation->get_id();
		}

		$hoodie = \WC_Product_Variable::sync( $hoodie->get_id() );
		if ( $change ) {
			$change( $hoodie );
			$hoodie->save();
		}

		return $ids;
	}

	/**
	 * The stock of a variable product and its variations.
	 *
	 * @param int[] $ids IDs, as hoodie() returns them.
	 * @return array Stock managed, quantity and backorders of the product, then the stock status of each.
	 */
	private function family_stock( array $ids ) {
		$hoodie = wc_get_product( $ids[0] );

		return array_merge(
			array( $hoodie->get_manage_stock(), $hoodie->get_stock_quantity(), $hoodie->get_backorders() ),
			array_map(
				static function ( $id ) {
					return get_post_meta( $id, '_stock_status', true );
				},
				$ids
			)
		);
	}

	public function test_the_stock_status_given_to_the_variations_is_put_back() {
		$ids      = $this->hoodie();
		$original = $this->family_stock( $ids );
		$this->assertSame( array( false, null, 'no', 'instock', 'instock', 'outofstock' ), $original );

		$response = $this->bulk_edit( array( $ids[0] ), array( '_stock_status' => 'outofstock' ) );
		$this->assertSame( array( false, null, 'no', 'outofstock', 'outofstock', 'outofstock' ), $this->family_stock( $ids ) );
		$this->assertSame(
			array(
				array( 'Hoodie', 'Stock status', 'In stock', 'Out of stock' ),
				array( 'Hoodie', 'Stock status (Color: Blue)', 'In stock', 'Out of stock' ),
			),
			$this->history_entries()[0]['changes']
		);

		$undo = $this->undo( $response );

		$this->assertSame( array( 2, 0 ), array( $undo['reverted'], $undo['skipped'] ) );
		$this->assertSame( $original, $this->family_stock( $ids ) );
	}

	/**
	 * Bulk edits of the stock of a variable product.
	 *
	 * @return array<string,array> Whether the product manages its stock (5 pieces), fields of the popup, the stock
	 *                             after the edit (see family_stock()).
	 */
	public static function stock_edits() {
		return array(
			'stock used up'              => array(
				true,
				array(
					'change_stock' => '3',
					'_stock'       => '5',
				),
				array( true, 0, 'no', 'outofstock', 'outofstock', 'outofstock' ),
			),
			'sold out, with backorders'  => array(
				true,
				array(
					'change_stock' => '1',
					'_stock'       => '0',
					'_backorders'  => 'yes',
				),
				array( true, 0, 'yes', 'onbackorder', 'onbackorder', 'onbackorder' ),
			),
			'managed, with a quantity'   => array(
				false,
				array(
					'_manage_stock' => 'yes',
					'change_stock'  => '1',
					'_stock'        => '7',
				),
				array( true, 7, 'no', 'instock', 'instock', 'instock' ),
			),
			'managed without a quantity' => array(
				false,
				array( '_manage_stock' => 'yes' ),
				array( true, 0, 'no', 'outofstock', 'outofstock', 'outofstock' ),
			),
			'no longer managed'          => array(
				true,
				array( '_manage_stock' => 'no' ),
				array( false, null, 'no', 'instock', 'instock', 'instock' ),
			),
		);
	}

	/**
	 * @dataProvider stock_edits
	 *
	 * @param bool  $managed Whether the product manages its stock before the edit.
	 * @param array $fields  Fields of the popup.
	 * @param array $edited  The stock after the edit.
	 */
	public function test_the_stock_of_a_variable_product_and_its_variations_is_put_back( $managed, array $fields, array $edited ) {
		$ids      = $this->hoodie( $managed ? array( $this, 'manage_five' ) : null );
		$original = $this->family_stock( $ids );
		$this->assertSame(
			$managed ? array( true, 5, 'no', 'instock', 'instock', 'instock' ) : array( false, null, 'no', 'instock', 'instock', 'outofstock' ),
			$original
		);

		$response = $this->bulk_edit( array( $ids[0] ), $fields );
		$stored   = $this->family_stock( $ids );
		$stored[1] = null === $stored[1] && $stored[0] ? 0 : $stored[1];
		$this->assertSame( $edited, $stored );

		$undo = $this->undo( $response );

		$this->assertSame( 0, $undo['skipped'] );
		$this->assertSame( $original, $this->family_stock( $ids ) );
	}

	/**
	 * Let a product manage its stock, with 5 pieces.
	 *
	 * @param \WC_Product $product Product.
	 */
	public function manage_five( $product ) {
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 5 );
	}

	/**
	 * Set the stock status of a variation by hand.
	 *
	 * @param int    $variation_id Variation ID.
	 * @param string $stock_status Stock status.
	 */
	private function set_variation_stock( $variation_id, $stock_status ) {
		$variation = wc_get_product( $variation_id );
		$variation->set_stock_status( $stock_status );
		$variation->save();
		\WC_Product_Variable::sync( $variation->get_parent_id() );
	}

	public function test_a_variation_changed_again_since_is_skipped_and_the_others_are_put_back() {
		$ids = $this->hoodie();
		$this->set_variation_stock( $ids[2], 'onbackorder' );
		$response = $this->bulk_edit( array( $ids[0] ), array( '_stock_status' => 'outofstock' ) );
		$this->set_variation_stock( $ids[2], 'instock' );

		$undo = $this->undo( $response );

		// Of the product, Blue and Red, only Blue still had what the edit gave it.
		$this->assertSame( array( 1, 2 ), array( $undo['reverted'], $undo['skipped'] ) );
		$this->assertSame( array( false, null, 'no', 'instock', 'instock', 'instock' ), $this->family_stock( $ids ) );
	}

	public function test_stock_management_stays_off_when_a_variation_would_lose_its_newer_status() {
		$ids      = $this->hoodie( array( $this, 'manage_five' ) );
		$response = $this->bulk_edit(
			array( $ids[0] ),
			array(
				'_manage_stock' => 'no',
				'_featured'     => 'yes',
			)
		);
		$this->set_variation_stock( $ids[2], 'outofstock' );

		$undo = $this->undo( $response );

		// Managed by the product, Red would be in stock again.
		$this->assertSame( array( 1, 2 ), array( $undo['reverted'], $undo['skipped'] ) );
		$this->assertFalse( wc_get_product( $ids[0] )->get_featured() );
		$this->assertSame( array( false, null, 'no', 'instock', 'instock', 'outofstock' ), $this->family_stock( $ids ) );
	}

	public function test_a_variation_with_its_own_stock_does_not_keep_stock_management_off() {
		$ids = $this->hoodie( array( $this, 'manage_five' ) );
		$red = wc_get_product( $ids[2] );
		$red->set_manage_stock( true );
		$red->set_stock_quantity( 3 );
		$red->save();
		$response = $this->bulk_edit( array( $ids[0] ), array( '_manage_stock' => 'no' ) );
		$red      = wc_get_product( $ids[2] );
		$red->set_stock_quantity( 0 );
		$red->save();

		$undo = $this->undo( $response );

		$this->assertSame( array( 2, 0 ), array( $undo['reverted'], $undo['skipped'] ) );
		$this->assertSame( array( true, 5, 'no', 'instock', 'instock', 'outofstock' ), $this->family_stock( $ids ) );
	}

	public function test_the_heading_of_an_entry_does_not_name_every_variation() {
		$ids = $this->hoodie();
		$this->set_variation_stock( $ids[2], 'instock' );

		$this->bulk_edit( array( $ids[0] ), array( '_stock_status' => 'outofstock' ) );

		$this->assertSame( '3 changes: Stock status, Variation stock status', $this->history_entries()[0]['heading'] );
	}

	public function test_a_bulk_price_change_leaves_variable_products_alone() {
		$ids      = $this->hoodie();
		$response = $this->bulk_edit(
			array( $ids[0] ),
			array(
				'change_regular_price' => '1',
				'_regular_price'       => '40',
				'change_sale_price'    => '1',
				'_sale_price'          => '30',
			)
		);

		$this->assertSame( array( '25', '25' ), array( wc_get_product( $ids[1] )->get_price(), wc_get_product( $ids[2] )->get_price() ) );
		$this->assertArrayNotHasKey( 'undo', $response['data'] );
		$this->assertSame( array(), $this->history_entries() );
	}

	public function test_the_undo_message_counts_skips_and_names_what_it_does_not_cover() {
		$beanie   = $this->product( 'Beanie' );
		$candle   = $this->product( 'Candle' );
		$response = $this->bulk_edit( array( $beanie, $candle ), array( '_status' => 'draft' ) );
		wp_update_post(
			array(
				'ID'          => $candle,
				'post_status' => 'private',
			)
		);

		$this->assertSame(
			'1 change reverted, 1 skipped. A change is skipped when its value was changed again since, or can no longer be put back. Fields that other plugins add to bulk edit are not covered.',
			$this->undo( $response )['message']
		);
		$this->assertSame( array( 'publish', 'private' ), array( get_post_status( $beanie ), get_post_status( $candle ) ) );
	}

	public function test_staff_undo_their_own_bulk_edit_without_history_view() {
		$ids    = $this->hoodie();
		$beanie = $this->product( 'Beanie' );
		$this->sign_in_as_staff( 'products.view', 'products.edit' );

		$response = $this->bulk_edit(
			array( $ids[0], $beanie ),
			array(
				'_status'       => 'draft',
				'_stock_status' => 'outofstock',
			)
		);
		$undo     = $this->undo( $response );

		$this->assertSame( array( 5, 0 ), array( $undo['reverted'], $undo['skipped'] ) );
		$this->assertSame( array( 'publish', 'publish' ), array( get_post_status( $ids[0] ), get_post_status( $beanie ) ) );
		$this->assertSame( array( false, null, 'no', 'instock', 'instock', 'outofstock' ), $this->family_stock( $ids ) );
	}

	/**
	 * Undo a bulk edit, with the server ending the request when it gets to one
	 * of the products.
	 *
	 * @param array $response   Decoded response of the bulk edit.
	 * @param int   $product_id Product ID.
	 */
	private function undo_until( array $response, $product_id ) {
		$end = static function ( $type, $id ) use ( $product_id ) {
			if ( $id === $product_id ) {
				throw new \RuntimeException( 'Out of time.' );
			}
			return $type;
		};
		add_filter( 'woocommerce_product_type_query', $end, 10, 2 );

		try {
			$this->undo( $response );
			$this->fail( 'The undo stops.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'Out of time.', $e->getMessage() );
		} finally {
			remove_filter( 'woocommerce_product_type_query', $end );
		}
	}

	/**
	 * Let a few minutes pass since an undo was interrupted.
	 */
	private function wait_for_the_claim_to_run_out() {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET undoing_at = %s WHERE undoing_at IS NOT NULL', Installer::entries_table(), gmdate( 'Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS ) ) );
	}

	public function test_an_undo_that_stops_halfway_is_recorded_so_far_and_can_be_finished() {
		$ids      = array( $this->product( 'Beanie' ), $this->product( 'Candle' ), $this->product( 'Kettle' ), $this->product( 'Mug' ) );
		$response = $this->bulk_edit(
			$ids,
			array(
				'_status'   => 'draft',
				'_featured' => 'yes',
			)
		);
		$entry_id = $response['data']['undo']['entry_id'];

		$this->undo_until( $response, $ids[2] );

		$this->assertSame( array( 'publish', 'publish', 'draft', 'draft' ), array_map( 'get_post_status', $ids ) );
		list( $undo, $edit ) = $this->history_entries();
		$this->assertSame( array( 'Undo', 'Beanie and 1 more' ), array( $undo['action'], $undo['summary'] ) );
		$this->assertSame( '4 changes: Status, Featured', $undo['heading'] );
		$this->assertSame(
			array(
				array( 'Beanie', 'Status', 'Draft', 'Online' ),
				array( 'Beanie', 'Featured', 'Yes', 'No' ),
				array( 'Candle', 'Status', 'Draft', 'Online' ),
				array( 'Candle', 'Featured', 'Yes', 'No' ),
			),
			$undo['changes']
		);
		$this->assertFalse( $edit['undone'] );
		$this->assertSame( (string) $entry_id, $edit['undo'] );

		$refused = $this->do_ajax( 'storesuite_undo_edit', array( 'entry_id' => $entry_id ) );
		$this->assertFalse( $refused['success'] );
		$this->assertSame( 'This edit is being undone right now. If that was interrupted, try again in a few minutes.', $refused['data']['message'] );

		$this->wait_for_the_claim_to_run_out();
		$result = $this->undo( $response );

		$this->assertSame( array( 8, 0 ), array( $result['reverted'], $result['skipped'] ) );
		$this->assertSame( array( 'publish', 'publish', 'publish', 'publish' ), array_map( 'get_post_status', $ids ) );
		list( $rest, , $edit ) = $this->history_entries();
		$this->assertSame( 'Kettle and 1 more', $rest['summary'] );
		$this->assertCount( 4, $rest['changes'] );
		$this->assertTrue( $edit['undone'] );
		$this->assertNull( $edit['undo'] );
	}

	public function test_an_undo_that_stopped_with_nothing_left_to_put_back_is_finished_too() {
		$beanie   = $this->product( 'Beanie' );
		$candle   = $this->product( 'Candle' );
		$response = $this->bulk_edit( array( $beanie, $candle ), array( '_status' => 'draft' ) );
		wp_update_post(
			array(
				'ID'          => $candle,
				'post_status' => 'private',
			)
		);
		$this->undo_until( $response, $candle );
		$this->wait_for_the_claim_to_run_out();

		$result = $this->undo( $response );

		$this->assertSame( array( 1, 1 ), array( $result['reverted'], $result['skipped'] ) );
		list( $undo, $edit ) = $this->history_entries();
		$this->assertSame( array( 'Undo', 'Bulk edit' ), array( $undo['action'], $edit['action'] ) );
		$this->assertTrue( $edit['undone'] );
	}

	public function test_an_undo_that_stopped_before_it_recorded_its_only_product_counts_it_as_put_back() {
		$beanie   = $this->product( 'Beanie' );
		$response = $this->bulk_edit( array( $beanie ), array( '_status' => 'draft' ) );
		$updates  = did_action( 'woocommerce_update_product' );
		$end      = static function ( $type ) use ( $updates ) {
			if ( did_action( 'woocommerce_update_product' ) > $updates ) {
				throw new \RuntimeException( 'Out of time.' );
			}
			return $type;
		};
		add_filter( 'woocommerce_product_type_query', $end );
		try {
			$this->undo( $response );
			$this->fail( 'The undo stops.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'publish', get_post_status( $beanie ) );
		}
		remove_filter( 'woocommerce_product_type_query', $end );
		$this->wait_for_the_claim_to_run_out();

		$result = $this->undo( $response );

		$this->assertSame( array( 1, 0 ), array( $result['reverted'], $result['skipped'] ) );
		$this->assertTrue( $this->history_entries()[0]['undone'] );
	}
}
