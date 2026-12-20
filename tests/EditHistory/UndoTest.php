<?php
/**
 * Edit history tests: undoing an inline edit.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EditHistory;

use PluginizeLab\StoreSuite\Modules\EditHistory\EntryRepository;
use PluginizeLab\StoreSuite\Modules\EditHistory\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer as EmployeeInstaller;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\EditHistoryPage;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Sends inline edits and undo requests, and checks the product and the
 * History page afterwards, with the Employee Manager's capability grants on,
 * as on a live site.
 */
class UndoTest extends StoreSuiteAjaxTestCase {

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
	 * A published product on the list, costing $25.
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
	 * @return int The entry the response offers to undo.
	 */
	private function edit_cell( $product_id, $field, $value ) {
		$response = $this->do_ajax(
			'storesuite_product_inline_edit',
			array(
				'product_id' => $product_id,
				'field'      => $field,
				'value'      => $value,
			)
		);
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );

		return $response['data']['undo']['entry_id'];
	}

	/**
	 * Undo an entry.
	 *
	 * @param int   $entry_id Entry ID.
	 * @param array $params   Further request values.
	 * @return array Decoded response.
	 */
	private function undo( $entry_id, array $params = array() ) {
		return $this->do_ajax( 'storesuite_undo_edit', array( 'entry_id' => $entry_id ) + $params );
	}

	public function test_an_inline_edit_can_be_undone_from_its_response() {
		$product_id = $this->product();
		$entry_id   = $this->edit_cell( $product_id, 'status', 'draft' );

		$response = $this->undo( $entry_id );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 'publish', get_post_status( $product_id ) );
	}

	/**
	 * Give the product values that stay stored when an edit changes them.
	 *
	 * @param int      $product_id Product ID.
	 * @param callable $change     Receives the product.
	 */
	private function change_product( $product_id, $change ) {
		$product = wc_get_product( $product_id );
		$change( $product );
		$product->save();
	}

	/**
	 * Make one inline edit that changes several properties of the product at
	 * once, as an edit of one cell may.
	 *
	 * @param int      $product_id Product ID.
	 * @param callable $change     Receives the product.
	 * @return int The entry the response offers to undo.
	 */
	private function edit_several( $product_id, $change ) {
		$run = static function ( $product ) use ( $change, &$run ) {
			remove_action( 'woocommerce_before_product_object_save', $run );
			$change( $product );
		};
		add_action( 'woocommerce_before_product_object_save', $run );

		return $this->edit_cell( $product_id, 'sku', wc_get_product( $product_id )->get_sku() );
	}

	/**
	 * The tracked fields of a product as WooCommerce returns them.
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
			'sku'                => $product->get_sku(),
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

	/**
	 * Two sets of values for every tracked field.
	 *
	 * @return array<string,array{0:callable,1:callable}>
	 */
	public static function every_field() {
		$plain  = static function ( $product ) {
			$product->set_status( 'publish' );
			$product->set_regular_price( '25' );
			$product->set_sale_price( '' );
			$product->set_sku( 'TOTE-001' );
			$product->set_manage_stock( false );
			$product->set_stock_quantity( '' );
			$product->set_stock_status( 'onbackorder' );
			$product->set_backorders( 'no' );
			$product->set_sold_individually( false );
			$product->set_tax_status( 'taxable' );
			$product->set_tax_class( '' );
			$product->set_weight( '' );
			$product->set_length( '' );
			$product->set_width( '' );
			$product->set_height( '' );
			$product->set_shipping_class_id( 0 );
			$product->set_catalog_visibility( 'visible' );
			$product->set_featured( false );
			$product->set_cogs_value( null );
			$product->set_reviews_allowed( true );
		};
		$filled = static function ( $product ) {
			$product->set_status( 'pending' );
			$product->set_regular_price( '30.5' );
			$product->set_sale_price( '19.99' );
			$product->set_sku( 'TOTE-002' );
			$product->set_manage_stock( true );
			$product->set_stock_quantity( 12 );
			$product->set_stock_status( 'instock' );
			$product->set_backorders( 'notify' );
			$product->set_sold_individually( true );
			$product->set_tax_status( 'shipping' );
			$product->set_tax_class( 'reduced-rate' );
			$product->set_weight( '1.5' );
			$product->set_length( '10' );
			$product->set_width( '20' );
			$product->set_height( '30' );
			$product->set_shipping_class_id( get_term_by( 'name', 'Bulky', 'product_shipping_class' )->term_id );
			$product->set_catalog_visibility( 'search' );
			$product->set_featured( true );
			$product->set_cogs_value( 8 );
			$product->set_reviews_allowed( false );
		};

		return array(
			'set by the edit'     => array( $plain, $filled ),
			'emptied by the edit' => array( $filled, $plain ),
		);
	}

	/**
	 * @dataProvider every_field
	 *
	 * @param callable $before Sets the product's values before the edit.
	 * @param callable $edit   Sets the values the edit gives it.
	 */
	public function test_every_tracked_field_is_put_back( $before, $edit ) {
		update_option( 'woocommerce_feature_cost_of_goods_sold_enabled', 'yes' );
		self::factory()->term->create(
			array(
				'taxonomy' => 'product_shipping_class',
				'name'     => 'Bulky',
			)
		);
		$product_id = $this->product();
		$this->change_product( $product_id, $before );
		$original = $this->stored( $product_id );

		$entry_id = $this->edit_several( $product_id, $edit );
		foreach ( $this->stored( $product_id ) as $field => $value ) {
			$this->assertNotSame( $original[ $field ], $value, "The edit changes {$field}." );
		}
		$response = $this->undo( $entry_id );

		$this->assertSame( '20 changes reverted, 0 skipped.', $response['data']['message'] );
		$this->assertSame( $original, $this->stored( $product_id ) );
	}

	public function test_a_field_changed_again_since_is_skipped() {
		$product_id = $this->product();
		$entry_id   = $this->edit_several(
			$product_id,
			static function ( $product ) {
				$product->set_weight( '2' );
				$product->set_featured( true );
			}
		);
		$this->change_product(
			$product_id,
			static function ( $product ) {
				$product->set_weight( '3' );
			}
		);

		$response = $this->undo( $entry_id );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame(
			'1 change reverted, 1 skipped. A change is skipped when its value was changed again since, or can no longer be put back.',
			$response['data']['message']
		);
		$this->assertSame( '3', wc_get_product( $product_id )->get_weight() );
		$this->assertFalse( wc_get_product( $product_id )->get_featured() );
	}

	public function test_the_same_number_written_another_way_is_not_a_newer_change() {
		$product_id = $this->product();
		$entry_id   = $this->edit_cell(
			$product_id,
			'price',
			array(
				'regular_price' => '30',
				'sale_price'    => '20',
			)
		);
		update_post_meta( $product_id, '_regular_price', '30.00' );
		update_post_meta( $product_id, '_sale_price', '20.0' );

		$response = $this->undo( $entry_id );

		$this->assertSame( '2 changes reverted, 0 skipped.', $response['data']['message'] );
		$this->assertSame( '25', wc_get_product( $product_id )->get_price() );
	}

	public function test_an_undo_is_listed_and_its_original_is_marked() {
		$product_id = $this->product();
		$entry_id   = $this->edit_cell( $product_id, 'status', 'draft' );
		$undone     = array();
		add_action(
			'storesuite_edit_undone',
			static function ( ...$args ) use ( &$undone ) {
				$undone[] = $args;
			},
			10,
			5
		);

		$this->undo( $entry_id );

		list( $undo, $original ) = $this->history_entries();
		$this->assertSame( 'Undo', $undo['action'] );
		$this->assertSame( 'Canvas Tote', $undo['summary'] );
		$this->assertSame( array( array( 'Canvas Tote', 'Status', 'Draft', 'Online' ) ), $undo['changes'] );
		$this->assertFalse( $undo['undone'] );

		$this->assertSame( 'Inline edit', $original['action'] );
		$this->assertTrue( $original['undone'] );

		$undo_entry = $undone[0][1];
		$this->assertSame( array( array( $entry_id, $undo_entry, 'product', array( $product_id ), 'Canvas Tote' ) ), $undone );
		$this->assertSame( $entry_id, (int) EntryRepository::find( $undo_entry )->undo_of );
	}

	public function test_an_entry_cannot_be_undone_twice() {
		$product_id = $this->product();
		$entry_id   = $this->edit_cell( $product_id, 'status', 'draft' );
		$this->undo( $entry_id );
		$this->edit_cell( $product_id, 'status', 'draft' );

		$response = $this->undo( $entry_id );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'This edit was already undone.', $response['data']['message'] );
		$this->assertSame( 'draft', get_post_status( $product_id ) );
		$this->assertCount( 3, $this->history_entries() );
	}

	public function test_of_two_undos_at_once_one_is_refused() {
		$product_id = $this->product();
		$entry_id   = $this->edit_cell( $product_id, 'status', 'draft' );

		$second = null;
		$meet   = function () use ( $entry_id, &$second, &$meet ) {
			remove_action( 'woocommerce_before_product_object_save', $meet );
			$second = $this->undo( $entry_id );
			// The first request has not answered yet.
			$this->_last_response = '';
		};
		add_action( 'woocommerce_before_product_object_save', $meet );
		$first = $this->undo( $entry_id );

		$this->assertTrue( $first['success'], wp_json_encode( $first ) );
		$this->assertFalse( $second['success'] );
		$this->assertStringStartsWith( 'This edit is being undone right now.', $second['data']['message'] );
		$this->assertSame( 'publish', get_post_status( $product_id ) );
		$this->assertCount( 2, $this->history_entries() );
	}

	public function test_an_undo_can_be_undone_itself() {
		$product_id = $this->product();
		$this->undo( $this->edit_cell( $product_id, 'status', 'draft' ) );

		$response = $this->undo( $this->history_entries()[0]['undo'] );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 'draft', get_post_status( $product_id ) );
		$this->assertSame( array( false, true, true ), wp_list_pluck( $this->history_entries(), 'undone' ) );
	}

	public function test_an_undo_that_puts_nothing_back_leaves_the_entry_as_it_was() {
		$product_id = $this->product();
		$entry_id   = $this->edit_cell( $product_id, 'status', 'draft' );
		$this->edit_cell( $product_id, 'status', 'private' );

		$response = $this->undo( $entry_id );

		$this->assertSame( 0, $response['data']['reverted'] );
		$this->assertStringStartsWith( '0 changes reverted, 1 skipped.', $response['data']['message'] );
		$this->assertSame( 'private', get_post_status( $product_id ) );
		$this->assertSame( array( false, false ), wp_list_pluck( $this->history_entries(), 'undone' ) );

		wp_update_post(
			array(
				'ID'          => $product_id,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( 1, $this->undo( $entry_id )['data']['reverted'] );
	}

	/**
	 * The stock of a product as it is sold.
	 *
	 * @param int $product_id Product ID.
	 * @return array Stock managed, quantity, stock status and backorders.
	 */
	private function stock( $product_id ) {
		$product = wc_get_product( $product_id );

		return array( $product->get_manage_stock(), $product->get_stock_quantity(), $product->get_stock_status(), $product->get_backorders() );
	}

	public function test_undoing_a_sold_out_edit_puts_the_quantity_and_the_status_back() {
		$product_id = $this->product();
		$this->change_product(
			$product_id,
			static function ( $product ) {
				$product->set_manage_stock( true );
				$product->set_stock_quantity( 5 );
			}
		);
		$entry_id = $this->edit_cell( $product_id, 'stock_quantity', '0' );
		$this->assertSame( array( true, 0, 'outofstock', 'no' ), $this->stock( $product_id ) );

		$this->assertSame( '2 changes reverted, 0 skipped.', $this->undo( $entry_id )['data']['message'] );
		$this->assertSame( array( true, 5, 'instock', 'no' ), $this->stock( $product_id ) );
	}

	public function test_stock_management_stays_on_when_the_quantity_was_changed_since() {
		$product_id = $this->product();
		$entry_id   = $this->edit_several(
			$product_id,
			static function ( $product ) {
				$product->set_manage_stock( true );
				$product->set_stock_quantity( 12 );
				$product->set_weight( '2' );
			}
		);
		$this->change_product(
			$product_id,
			static function ( $product ) {
				$product->set_stock_quantity( 7 );
			}
		);

		$response = $this->undo( $entry_id );

		$this->assertStringStartsWith( '1 change reverted, 2 skipped.', $response['data']['message'] );
		$this->assertSame( array( true, 7, 'instock', 'no' ), $this->stock( $product_id ) );
		$this->assertSame( '', wc_get_product( $product_id )->get_weight() );
	}

	public function test_the_quantity_is_not_emptied_when_stock_management_has_to_stay_on() {
		$product_id = $this->product();
		$entry_id   = $this->edit_several(
			$product_id,
			static function ( $product ) {
				$product->set_manage_stock( true );
				$product->set_stock_quantity( 12 );
			}
		);
		$this->change_product(
			$product_id,
			static function ( $product ) {
				$product->set_backorders( 'yes' );
			}
		);

		$this->assertSame( 2, $this->undo( $entry_id )['data']['skipped'] );
		$this->assertSame( array( true, 12, 'instock', 'yes' ), $this->stock( $product_id ) );
	}

	public function test_stock_management_stays_off_when_the_status_was_set_by_hand_since() {
		$product_id = $this->product();
		$this->change_product(
			$product_id,
			static function ( $product ) {
				$product->set_manage_stock( true );
				$product->set_stock_quantity( 5 );
			}
		);
		$entry_id = $this->edit_several(
			$product_id,
			static function ( $product ) {
				$product->set_manage_stock( false );
				$product->set_stock_quantity( '' );
			}
		);
		$this->edit_cell( $product_id, 'stock_status', 'outofstock' );

		$this->assertSame( 2, $this->undo( $entry_id )['data']['skipped'] );
		$this->assertSame( array( false, null, 'outofstock', 'no' ), $this->stock( $product_id ) );
	}

	public function test_a_price_is_not_put_back_below_a_newer_sale_price() {
		$product_id = $this->product();
		$entry_id   = $this->edit_cell(
			$product_id,
			'price',
			array(
				'regular_price' => '40',
				'sale_price'    => '',
			)
		);
		$this->edit_cell(
			$product_id,
			'price',
			array(
				'regular_price' => '40',
				'sale_price'    => '30',
			)
		);

		$this->assertSame( 1, $this->undo( $entry_id )['data']['skipped'] );
		$this->assertSame( '40', wc_get_product( $product_id )->get_regular_price() );
		$this->assertSame( '30', wc_get_product( $product_id )->get_sale_price() );
	}

	public function test_an_sku_another_product_uses_now_is_not_put_back() {
		$product_id = $this->product();
		$entry_id   = $this->edit_several(
			$product_id,
			static function ( $product ) {
				$product->set_sku( 'TOTE-002' );
				$product->set_weight( '2' );
			}
		);
		$other_id = $this->product( 'Hoodie', 'TOTE-001' );

		$response = $this->undo( $entry_id );

		$this->assertStringStartsWith( '1 change reverted, 1 skipped.', $response['data']['message'] );
		$this->assertSame( 'TOTE-002', wc_get_product( $product_id )->get_sku() );
		$this->assertSame( '', wc_get_product( $product_id )->get_weight() );
		$this->assertSame( 'TOTE-001', wc_get_product( $other_id )->get_sku() );
	}

	public function test_a_deleted_or_trashed_product_is_left_alone() {
		$deleted = $this->product( 'Hoodie', 'HOOD-001' );
		$trashed = $this->product();
		$entries = array(
			$this->edit_cell( $deleted, 'sku', 'HOOD-002' ),
			$this->edit_cell( $trashed, 'sku', 'TOTE-002' ),
		);
		wp_delete_post( $deleted, true );
		wp_trash_post( $trashed );

		foreach ( $entries as $entry_id ) {
			$response = $this->undo( $entry_id );
			$this->assertTrue( $response['success'], wp_json_encode( $response ) );
			$this->assertStringStartsWith( '0 changes reverted, 1 skipped.', $response['data']['message'] );
		}
		$this->assertSame( 'TOTE-002', wc_get_product( $trashed )->get_sku() );
		$this->assertSame( 'trash', get_post_status( $trashed ) );
	}

	public function test_a_class_deleted_since_is_not_put_back() {
		$bulky = self::factory()->term->create( array( 'taxonomy' => 'product_shipping_class' ) );
		$small = self::factory()->term->create( array( 'taxonomy' => 'product_shipping_class' ) );
		\WC_Tax::create_tax_class( 'Books' );
		$product_id = $this->product();
		$this->change_product(
			$product_id,
			static function ( $product ) use ( $bulky ) {
				$product->set_shipping_class_id( $bulky );
				$product->set_tax_class( 'books' );
			}
		);
		$entry_id = $this->edit_several(
			$product_id,
			static function ( $product ) use ( $small ) {
				$product->set_shipping_class_id( $small );
				$product->set_tax_class( 'reduced-rate' );
			}
		);
		wp_delete_term( $bulky, 'product_shipping_class' );
		\WC_Tax::delete_tax_class_by( 'slug', 'books' );

		$this->assertSame( 2, $this->undo( $entry_id )['data']['skipped'] );
		$this->assertSame( $small, wc_get_product( $product_id )->get_shipping_class_id() );
		$this->assertSame( 'reduced-rate', wc_get_product( $product_id )->get_tax_class() );
	}

	/**
	 * A product scheduled for tomorrow that an edit turned into a draft.
	 *
	 * @return int[] Product ID and entry ID.
	 */
	private function unscheduled_product() {
		$product_id = $this->product();
		$this->change_product(
			$product_id,
			static function ( $product ) {
				$product->set_date_created( time() + DAY_IN_SECONDS );
				$product->set_status( 'future' );
			}
		);
		$this->assertSame( 'future', get_post_status( $product_id ) );
		$entry_id = $this->edit_several(
			$product_id,
			static function ( $product ) {
				$product->set_status( 'draft' );
			}
		);

		return array( $product_id, $entry_id );
	}

	public function test_a_product_taken_off_its_schedule_is_scheduled_again() {
		list( $product_id, $entry_id ) = $this->unscheduled_product();

		$this->assertSame( 2, $this->undo( $entry_id )['data']['reverted'] );
		$this->assertSame( 'future', get_post_status( $product_id ) );
	}

	public function test_a_schedule_that_has_passed_does_not_put_the_product_online() {
		global $wpdb;

		list( $product_id, $entry_id ) = $this->unscheduled_product();
		// As if the edit was made two days ago.
		$wpdb->update(
			Installer::changes_table(),
			array( 'old_value' => time() - DAY_IN_SECONDS ),
			array(
				'entry_id' => $entry_id,
				'field'    => 'scheduled_for',
			)
		);

		$this->assertSame( 2, $this->undo( $entry_id )['data']['skipped'] );
		$this->assertSame( 'draft', get_post_status( $product_id ) );
	}

	public function test_a_write_that_fails_is_skipped() {
		$product_id = $this->product();
		$entry_id   = $this->edit_cell( $product_id, 'status', 'draft' );
		add_action(
			'woocommerce_before_product_object_save',
			static function () {
				throw new \RuntimeException( 'Disk full.' );
			}
		);

		$response = $this->undo( $entry_id );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 1, $response['data']['skipped'] );
		$this->assertSame( 'draft', get_post_status( $product_id ) );
	}

	/**
	 * Whether an undo request was refused for a missing permission.
	 *
	 * @param int $entry_id Entry ID.
	 * @return bool
	 */
	private function is_refused( $entry_id ) {
		$response = $this->undo( $entry_id );

		return ! $response['success'] && 'storesuite_forbidden' === ( $response['data']['code'] ?? '' );
	}

	public function test_staff_without_history_view_undo_only_their_own_edits() {
		$product_id = $this->product();
		$others     = $this->edit_cell( $product_id, 'status', 'draft' );

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$this->assertTrue( $this->is_refused( $others ) );
		$this->assertSame( 'draft', get_post_status( $product_id ) );

		$own = $this->edit_cell( $product_id, 'status', 'private' );
		$this->assertSame( 1, $this->undo( $own )['data']['reverted'] );
		$this->assertSame( 'draft', get_post_status( $product_id ) );
	}

	public function test_staff_with_history_view_and_products_edit_undo_any_edit() {
		$product_id = $this->product();
		$entry_id   = $this->edit_cell( $product_id, 'status', 'draft' );

		$staff = $this->sign_in_as_staff( 'history.view', 'products.view', 'products.edit' );
		$this->assertSame( $entry_id, (int) $this->history_entries()[0]['undo'] );
		$this->assertSame( 1, $this->undo( $entry_id )['data']['reverted'] );

		$this->assertSame( 'publish', get_post_status( $product_id ) );
		$this->assertSame( get_userdata( $staff )->display_name, $this->history_entries()[0]['who'] );
	}

	public function test_staff_without_products_edit_are_offered_no_undo_and_refused() {
		$product_id = $this->product();
		$entry_id   = $this->edit_cell( $product_id, 'status', 'draft' );

		$this->sign_in_as_staff( 'history.view', 'products.view' );
		$html = $this->history_page();
		$this->assertCount( 1, $this->history_entries( $html ) );
		$this->assertStringNotContainsString( 'storesuite-history-undo', $html );
		$this->assertStringNotContainsString( 'Actions', $html );
		$this->assertTrue( $this->is_refused( $entry_id ) );
		$this->assertSame( 'draft', get_post_status( $product_id ) );
	}

	public function test_a_staff_member_who_lost_products_edit_cannot_undo_their_own_edit() {
		$product_id = $this->product();
		$staff      = $this->sign_in_as_staff( 'history.view', 'products.view', 'products.edit' );
		$entry_id   = $this->edit_cell( $product_id, 'status', 'draft' );

		get_user_by( 'id', $staff )->remove_cap( 'storesuite_products_edit' );
		wp_set_current_user( 0 );
		wp_set_current_user( $staff );

		$this->assertTrue( $this->is_refused( $entry_id ) );
	}

	public function test_an_undone_entry_offers_no_undo() {
		$this->undo( $this->edit_cell( $this->product(), 'status', 'draft' ) );

		list( $undo, $original ) = $this->history_entries();
		$this->assertNotNull( $undo['undo'] );
		$this->assertNull( $original['undo'] );
	}

	public function test_an_entry_that_is_gone_is_reported() {
		$response = $this->undo( 987654 );
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'This edit is no longer in the history.', $response['data']['message'] );

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$this->assertTrue( $this->is_refused( 987654 ) );
	}

	public function test_an_edit_that_changed_nothing_offers_no_undo() {
		$product_id = $this->product();
		$this->edit_cell( $product_id, 'status', 'draft' );

		$response = $this->do_ajax(
			'storesuite_product_inline_edit',
			array(
				'product_id' => $product_id,
				'field'      => 'status',
				'value'      => 'draft',
			)
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertArrayNotHasKey( 'undo', $response['data'] );
	}

	public function test_an_undo_answers_with_the_fresh_rows_when_asked() {
		$product_id = $this->product();
		$entry_id   = $this->edit_cell( $product_id, 'sku', 'TOTE-002' );

		$rows = $this->undo( $entry_id, array( 'rows' => '1' ) )['data']['rows'];
		$this->assertCount( 1, $rows );
		$this->assertStringContainsString( 'id="product-row-' . $product_id . '"', $rows[0] );
		$this->assertStringContainsString( 'TOTE-001', $rows[0] );

		$this->assertArrayNotHasKey( 'rows', $this->undo( $this->edit_cell( $product_id, 'sku', 'TOTE-003' ) )['data'] );
	}

	/**
	 * Turn products into drafts in one edit, as a bulk action does.
	 *
	 * @param int[] $product_ids Product IDs.
	 * @return int Entry ID.
	 */
	private function draft_together( array $product_ids ) {
		do_action( 'storesuite_before_dashboard_edit', 'inline_edit', 'product', $product_ids );
		foreach ( $product_ids as $product_id ) {
			$this->change_product(
				$product_id,
				static function ( $product ) {
					$product->set_status( 'draft' );
					$product->set_featured( true );
				}
			);
		}
		do_action( 'storesuite_after_dashboard_edit', 'inline_edit', 'product', $product_ids );

		return (int) $this->history_entries()[0]['undo'];
	}

	public function test_an_edit_of_several_products_is_undone_as_one() {
		$tote   = $this->product();
		$hoodie = $this->product( 'Hoodie', 'HOOD-001' );
		$mug    = $this->product( 'Mug', 'MUG-001' );

		$entry_id = $this->draft_together( array( $tote, $hoodie, $mug ) );
		wp_delete_post( $tote, true );
		$this->edit_cell( $hoodie, 'status', 'private' );
		$response = $this->undo( $entry_id, array( 'rows' => '1' ) );

		$this->assertStringStartsWith( '3 changes reverted, 3 skipped.', $response['data']['message'] );
		$this->assertCount( 2, $response['data']['rows'] );
		$this->assertSame( array( 'private', 'publish' ), array( get_post_status( $hoodie ), get_post_status( $mug ) ) );

		$undo = $this->history_entries()[0];
		$this->assertSame( 'Hoodie and 1 more', $undo['summary'] );
		$this->assertSame(
			array(
				array( 'Hoodie', 'Featured', 'Yes', 'No' ),
				array( 'Mug', 'Status', 'Draft', 'Online' ),
				array( 'Mug', 'Featured', 'Yes', 'No' ),
			),
			$undo['changes']
		);
	}

	public function test_a_product_the_user_may_not_edit_is_skipped() {
		$tote     = $this->product();
		$mug      = $this->product( 'Mug', 'MUG-001' );
		$entry_id = $this->draft_together( array( $tote, $mug ) );

		$this->sign_in_as_staff( 'history.view', 'products.view', 'products.edit' );
		add_filter(
			'storesuite_user_can',
			static function ( $allowed, $area, $action, $user_id, $object_id ) use ( $mug ) {
				return $allowed && $object_id !== $mug;
			},
			10,
			5
		);

		$this->assertSame( 2, $this->undo( $entry_id )['data']['skipped'] );
		$this->assertSame( array( 'publish', 'draft' ), array( get_post_status( $tote ), get_post_status( $mug ) ) );
	}

	public function test_undo_is_not_offered_to_a_user_who_may_not_undo() {
		$product_id = $this->product();
		$this->sign_in_as_staff( 'products.edit' );
		add_action(
			'storesuite_after_dashboard_edit',
			static function () {
				add_filter( 'storesuite_user_can', '__return_false' );
			}
		);

		$response = $this->do_ajax(
			'storesuite_product_inline_edit',
			array(
				'product_id' => $product_id,
				'field'      => 'status',
				'value'      => 'draft',
			)
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertArrayNotHasKey( 'undo', $response['data'] );
	}
}
