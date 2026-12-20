<?php
/**
 * Order export request tests: which orders and columns the CSV file holds,
 * and the life of the temporary file between the first batch and the download.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Order;

use PluginizeLab\StoreSuite\Order\OrderExportController;
use PluginizeLab\StoreSuite\Test\OrderStorageFixtures;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Drives the order export and download requests as a store owner and as staff.
 * Staff without Orders export are covered by PermissionCoverageTest.
 */
class OrderExportTest extends StoreSuiteAjaxTestCase {

	use OrderStorageFixtures;

	/**
	 * Files the tests left in the uploads folder.
	 *
	 * @var string[]
	 */
	private $files = array();

	/**
	 * Create WooCommerce's order tables.
	 */
	public static function wpSetUpBeforeClass() {
		self::create_order_tables();
	}

	/**
	 * Drop WooCommerce's order tables.
	 */
	public static function wpTearDownAfterClass() {
		self::drop_order_tables();
	}

	/**
	 * Sign in as a store owner.
	 */
	public function set_up() {
		parent::set_up();
		$this->create_storesuite_users();
		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * Clear the request and the files.
	 */
	public function tear_down() {
		unset( $_GET['nonce'], $_GET['export_id'], $_REQUEST['nonce'], $_REQUEST['export_id'] );
		array_map( 'wp_delete_file', array_filter( $this->files, 'file_exists' ) );
		$this->files = array();
		parent::tear_down();
	}

	/**
	 * Save an order.
	 *
	 * @param array $props Order properties, as `set_{$prop}()` takes them.
	 * @return \WC_Order
	 */
	private function create_order( array $props = array() ) {
		$order = wc_create_order();
		$order->set_props( array_merge( array( 'status' => 'processing' ), $props ) );
		$order->save();

		return $order;
	}

	/**
	 * Run one export step.
	 *
	 * @param array $fields Request fields.
	 * @return array Decoded response.
	 */
	private function export_step( array $fields = array() ) {
		$response = $this->do_ajax( 'storesuite_order_export', $fields, OrderExportController::EXPORT_NONCE );
		$this->export_files();

		return $response;
	}

	/**
	 * Paths of the temporary files of the signed-in user's export.
	 *
	 * @return string[] The CSV file and its headers file, or an empty array.
	 */
	private function export_files() {
		$pending = get_user_meta( get_current_user_id(), OrderExportController::PENDING_EXPORT_META, true );
		if ( ! $pending ) {
			return array();
		}

		$path        = trailingslashit( wp_upload_dir()['basedir'] ) . $pending['filename'];
		$files       = array( $path, $path . '.headers' );
		$this->files = array_merge( $this->files, $files, array( $path . '.ids' ) );

		return $files;
	}

	/**
	 * Export a set number of orders per step, so an export takes several.
	 *
	 * @param int $limit Orders per step.
	 */
	private function orders_per_step( $limit ) {
		add_filter(
			'woocommerce_order_export_batch_limit',
			static function () use ( $limit ) {
				return $limit;
			}
		);
	}

	/**
	 * A filter callback that does something the first time it runs, and changes nothing.
	 *
	 * @param callable $callback What to do once.
	 * @return callable
	 */
	private function after_first_batch( callable $callback ) {
		$done = false;

		return static function ( $value ) use ( $callback, &$done ) {
			if ( ! $done ) {
				$done = true;
				$callback();
			}
			return $value;
		};
	}

	/**
	 * Request the download an export answered with.
	 *
	 * @param string $url Download address.
	 * @return array{refused:string,output:string} The refusal message, and what was streamed.
	 */
	private function download( $url ) {
		$query = array();
		wp_parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$_POST                = array();
		$_GET                 = $query;
		$_REQUEST             = $query;
		$this->_last_response = '';
		$refused              = '';

		try {
			$this->_handleAjax( 'storesuite_download_order_csv' );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( \WPAjaxDieStopException $e ) {
			$refused = $e->getMessage();
		}

		return array(
			'refused' => $refused,
			'output'  => $this->_last_response,
		);
	}

	/**
	 * The signed-in user's download address for an export.
	 *
	 * @param string $export_id Export ID.
	 * @return string
	 */
	private function download_url( $export_id ) {
		return add_query_arg(
			array(
				'nonce'     => wp_create_nonce( OrderExportController::DOWNLOAD_NONCE ),
				'export_id' => $export_id,
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Run an export to the end and download its file.
	 *
	 * @param array $fields Request fields, sent with every step.
	 * @return array<int,array<string,string>> The file's rows, each keyed by the header row.
	 */
	private function exported_rows( array $fields = array() ) {
		$response = $this->export_step( $fields );

		for ( $steps = 1; $steps < 20 && 'done' !== ( $response['data']['step'] ?? 'done' ); $steps++ ) {
			$response = $this->export_step(
				array_merge(
					$fields,
					array(
						'step'      => $response['data']['step'],
						'export_id' => $response['data']['export_id'],
					)
				)
			);
		}
		$this->assertSame( 'done', $response['data']['step'] ?? '', wp_json_encode( $response ) );

		$download = $this->download( $response['data']['url'] );
		$this->assertSame( '', $download['refused'] );
		$this->assertStringStartsWith( "\xEF\xBB\xBF", $download['output'], 'The file says it is UTF-8.' );

		$stream = fopen( 'php://memory', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $stream, substr( $download['output'], 3 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		rewind( $stream );
		$header = fgetcsv( $stream, 0, ',', '"', '\\' );
		$rows   = array();
		// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		while ( $row = fgetcsv( $stream, 0, ',', '"', '\\' ) ) {
			$rows[] = array_combine( $header, $row );
		}
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $rows;
	}

	/**
	 * IDs of the orders in an export, in file order.
	 *
	 * @param array $fields Request fields.
	 * @return int[]
	 */
	private function exported_ids( array $fields = array() ) {
		return array_map( 'intval', array_column( $this->exported_rows( $fields ), 'Order ID' ) );
	}

	public function test_the_file_holds_one_row_per_order_newest_first_without_refunds() {
		$older = $this->create_order( array( 'date_created' => '2026-01-05 10:00:00' ) );
		$newer = $this->create_order( array( 'date_created' => '2026-03-05 10:00:00' ) );
		$this->assertNotWPError(
			wc_create_refund(
				array(
					'order_id' => $older->get_id(),
					'amount'   => 0,
				)
			)
		);

		$this->assertSame( array( $newer->get_id(), $older->get_id() ), $this->exported_ids() );
	}

	public function test_a_row_holds_the_order_customer_addresses_items_and_totals() {
		$mug = self::factory()->product->create(
			array(
				'name'          => 'Blue Mug',
				'sku'           => 'MUG-1',
				'regular_price' => '10',
			)
		);
		$bag = self::factory()->product->create(
			array(
				'name'          => 'Canvas Bag',
				'sku'           => '',
				'regular_price' => '7.5',
			)
		);

		$order = $this->create_order(
			array(
				'customer_id'          => $this->customer_id,
				'date_created'         => '2026-01-05 09:05:00',
				'date_paid'            => '2026-01-06 10:00:00',
				'billing_first_name'   => 'Alice',
				'billing_last_name'    => 'Smith',
				'billing_company'      => 'Smith Ltd',
				'billing_address_1'    => '1 High Street',
				'billing_address_2'    => 'Flat 2',
				'billing_city'         => 'Dallas',
				'billing_state'        => 'TX',
				'billing_postcode'     => '75001',
				'billing_country'      => 'US',
				'billing_phone'        => '555 0100',
				'billing_email'        => 'alice@example.test',
				'shipping_first_name'  => 'Bob',
				'shipping_last_name'   => 'Jones',
				'shipping_company'     => 'Jones Ltd',
				'shipping_address_1'   => '9 Low Road',
				'shipping_address_2'   => 'Unit 4',
				'shipping_city'        => 'Reno',
				'shipping_state'       => 'NV',
				'shipping_postcode'    => '89501',
				'shipping_country'     => 'US',
				'payment_method_title' => 'Cash on delivery',
				'customer_note'        => 'Ring the bell',
				'currency'             => 'EUR',
				'created_via'          => 'checkout',
			)
		);
		$order->add_product( $mug, 2 );
		$order->add_product( $bag, 1 );

		$shipping = new \WC_Order_Item_Shipping();
		$shipping->set_props(
			array(
				'method_title' => 'Flat rate',
				'total'        => '5',
			)
		);
		$order->add_item( $shipping );

		$coupon = new \WC_Order_Item_Coupon();
		$coupon->set_props(
			array(
				'code'     => 'spring',
				'discount' => '3',
			)
		);
		$order->add_item( $coupon );

		$order->set_discount_total( '3' );
		$order->set_shipping_total( '5' );
		$order->set_cart_tax( '1.25' );
		$order->set_shipping_tax( '0.5' );
		$order->set_total( '31.25' );
		$order->set_status( 'completed' );
		$order->save();
		// WooCommerce stamps the date with the status, so it is set after.
		$order->set_date_completed( '2026-01-07 11:30:00' );
		$order->save();

		add_filter(
			'woocommerce_order_number',
			static function ( $number ) {
				return 'WEB-' . $number;
			}
		);

		$rows = $this->exported_rows();

		$this->assertCount( 1, $rows );
		$this->assertSame(
			array(
				'Order ID'             => (string) $order->get_id(),
				'Order number'         => 'WEB-' . $order->get_id(),
				'Status'               => 'completed',
				'Date created'         => '2026-01-05 09:05:00',
				'Date paid'            => '2026-01-06 10:00:00',
				'Date completed'       => '2026-01-07 11:30:00',
				'Customer ID'          => (string) $this->customer_id,
				'Customer email'       => 'alice@example.test',
				'Billing first name'   => 'Alice',
				'Billing last name'    => 'Smith',
				'Billing company'      => 'Smith Ltd',
				'Billing address 1'    => '1 High Street',
				'Billing address 2'    => 'Flat 2',
				'Billing city'         => 'Dallas',
				'Billing state'        => 'TX',
				'Billing postcode'     => '75001',
				'Billing country'      => 'US',
				'Billing phone'        => '555 0100',
				'Shipping first name'  => 'Bob',
				'Shipping last name'   => 'Jones',
				'Shipping company'     => 'Jones Ltd',
				'Shipping address 1'   => '9 Low Road',
				'Shipping address 2'   => 'Unit 4',
				'Shipping city'        => 'Reno',
				'Shipping state'       => 'NV',
				'Shipping postcode'    => '89501',
				'Shipping country'     => 'US',
				'Payment method'       => 'Cash on delivery',
				'Shipping method'      => 'Flat rate',
				'Items'                => 'Blue Mug [MUG-1] × 2, Canvas Bag × 1',
				'Item count'           => '3',
				'Coupons'              => 'spring',
				'Subtotal'             => '27.50',
				'Discount total'       => '3.00',
				'Shipping total'       => '5.00',
				'Tax total'            => '1.75',
				'Order total'          => '31.25',
				'Currency'             => 'EUR',
				'Customer note'        => 'Ring the bell',
				'Created via'          => 'checkout',
			),
			$rows[0]
		);
		$this->assertCount( 40, $rows[0] );
	}

	public function test_chosen_statuses_limit_the_file_and_none_chosen_means_all() {
		$processing = $this->create_order( array( 'date_created' => '2026-01-03 10:00:00' ) );
		$completed  = $this->create_order(
			array(
				'status'       => 'completed',
				'date_created' => '2026-01-02 10:00:00',
			)
		);
		$cancelled  = $this->create_order(
			array(
				'status'       => 'cancelled',
				'date_created' => '2026-01-01 10:00:00',
			)
		);
		$this->create_order( array( 'status' => 'auto-draft' ) );
		$this->create_order()->delete();

		$this->assertSame( array( $processing->get_id(), $completed->get_id(), $cancelled->get_id() ), $this->exported_ids(), 'Every status the Orders list shows.' );
		$this->assertSame( array( $completed->get_id() ), $this->exported_ids( array( 'export_statuses' => array( 'completed' ) ) ) );
		$this->assertSame( array( $processing->get_id(), $cancelled->get_id() ), $this->exported_ids( array( 'export_statuses' => array( 'wc-processing', 'cancelled' ) ) ) );
	}

	public function test_the_date_range_covers_both_days_in_the_store_time_zone() {
		update_option( 'timezone_string', 'Asia/Dhaka' );
		$january  = $this->create_order( array( 'date_created' => '2026-01-31 23:30:00' ) );
		$first    = $this->create_order( array( 'date_created' => '2026-02-01 00:30:00' ) );
		$last     = $this->create_order( array( 'date_created' => '2026-02-28 23:30:00' ) );
		$march    = $this->create_order( array( 'date_created' => '2026-03-01 00:30:00' ) );
		$february = array(
			'date_from' => '2026-02-01',
			'date_to'   => '2026-02-28',
		);

		$this->assertSame( array( $last->get_id(), $first->get_id() ), $this->exported_ids( $february ) );
		$this->assertSame( array( $march->get_id(), $last->get_id(), $first->get_id() ), $this->exported_ids( array( 'date_from' => '2026-02-01' ) ) );
		$this->assertSame( array( $last->get_id(), $first->get_id(), $january->get_id() ), $this->exported_ids( array( 'date_to' => '2026-02-28' ) ) );
		$this->assertSame( array(), $this->exported_ids( array( 'export_statuses' => array( 'completed' ) ) + $february ), 'The status and the dates apply together.' );
	}

	/**
	 * A choice the store cannot honour must not turn into a wider export.
	 *
	 * @dataProvider unusable_choices
	 *
	 * @param array $fields Request fields.
	 */
	public function test_a_status_or_date_the_store_does_not_know_is_refused( array $fields ) {
		$this->create_order();

		$response = $this->export_step( $fields );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'A chosen order status or date cannot be used. Reload the page and try again.', $response['data']['error'] );
		$this->assertSame( array(), $this->export_files(), 'No file is started.' );
	}

	public static function unusable_choices() {
		return array(
			'unknown status'          => array( array( 'export_statuses' => array( 'completed', 'nonsense' ) ) ),
			'the trash'               => array( array( 'export_statuses' => array( 'trash' ) ) ),
			'a WooCommerce query word' => array( array( 'export_statuses' => array( 'all' ) ) ),
			'not a list of statuses'  => array( array( 'export_statuses' => array( array( 'completed' ) ) ) ),
			'a day that never was'    => array( array( 'date_from' => '2026-02-31' ) ),
			'a query operator'        => array( array( 'date_to' => '>2026-01-01' ) ),
			'not a date'              => array( array( 'date_to' => array( '2026-01-01' ) ) ),
		);
	}

	public function test_chosen_columns_are_the_whole_file_in_the_standard_order() {
		$this->create_order(
			array(
				'billing_city' => 'Dallas',
				'date_created' => '2026-01-02 10:00:00',
			)
		);
		$this->create_order(
			array(
				'status'       => 'completed',
				'billing_city' => 'Reno',
				'date_created' => '2026-01-01 10:00:00',
			)
		);
		$this->orders_per_step( 1 );

		$this->assertSame(
			array(
				array(
					'Status'       => 'processing',
					'Billing city' => 'Dallas',
					'Currency'     => 'USD',
				),
				array(
					'Status'       => 'completed',
					'Billing city' => 'Reno',
					'Currency'     => 'USD',
				),
			),
			$this->exported_rows( array( 'export_columns' => array( 'currency', 'status', 'billing_city' ) ) )
		);
	}

	public function test_an_unknown_column_is_ignored() {
		$this->create_order( array( 'billing_city' => 'Dallas' ) );

		$this->assertSame(
			array(
				array(
					'Status'       => 'processing',
					'Billing city' => 'Dallas',
				),
			),
			$this->exported_rows( array( 'export_columns' => array( 'nonsense', 'billing_city', 'Order ID', array( 'currency' ), 'status' ) ) )
		);
	}

	/**
	 * No choice means every column, so a choice with nothing usable in it must not become no choice.
	 *
	 * @dataProvider unusable_columns
	 *
	 * @param array $columns Column IDs in the request.
	 */
	public function test_a_choice_without_one_known_column_is_refused( array $columns ) {
		$this->create_order();

		$response = $this->export_step( array( 'export_columns' => $columns ) );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'A chosen column cannot be used. Reload the page and try again.', $response['data']['error'] );
		$this->assertSame( array(), $this->export_files(), 'No file is started.' );
	}

	public static function unusable_columns() {
		return array(
			'only unknown columns'      => array( array( 'nonsense', 'more_nonsense' ) ),
			'a header instead of an ID' => array( array( 'Order ID' ) ),
			'an empty ID'               => array( array( '' ) ),
			'not a list of columns'     => array( array( array( 'order_id' ) ) ),
		);
	}

	public function test_an_export_in_steps_reports_its_progress() {
		$this->orders_per_step( 1 );
		$this->create_order();
		$this->create_order();

		$first = $this->export_step();
		$this->assertTrue( $first['success'], wp_json_encode( $first ) );
		$this->assertSame( array( 'step', 'percentage', 'export_id' ), array_keys( $first['data'] ) );
		$this->assertSame( 2, $first['data']['step'] );
		$this->assertSame( 50, $first['data']['percentage'] );

		$second = $this->export_step(
			array(
				'step'      => 2,
				'export_id' => $first['data']['export_id'],
			)
		);
		$this->assertSame( array( 'step', 'percentage', 'url' ), array_keys( $second['data'] ) );
		$this->assertSame( 'done', $second['data']['step'] );
		$this->assertSame( 100, $second['data']['percentage'] );
		$this->assertStringNotContainsString( '.csv', $second['data']['url'], 'The address names no file.' );
	}

	/**
	 * Both order storages look orders up by ID in their own way.
	 *
	 * @dataProvider order_storages
	 *
	 * @param string $storage Order storage.
	 */
	public function test_ticked_orders_are_exactly_the_orders_in_the_file( $storage ) {
		$this->use_order_storage( $storage );
		$oldest = $this->create_order( array( 'date_created' => '2026-01-01 10:00:00' ) );
		$this->create_order( array( 'date_created' => '2026-01-02 10:00:00' ) );
		$older = $this->create_order(
			array(
				'status'       => 'cancelled',
				'date_created' => '2026-01-03 10:00:00',
			)
		);
		$newest = $this->create_order( array( 'date_created' => time() + DAY_IN_SECONDS ) );
		$this->orders_per_step( 2 );

		$this->assertSame(
			array( $newest->get_id(), $older->get_id(), $oldest->get_id() ),
			$this->exported_ids( array( 'order_ids' => implode( ',', array( $oldest->get_id(), $newest->get_id(), $older->get_id() ) ) ) )
		);
	}

	public function test_ids_that_are_not_orders_are_left_out() {
		$order  = $this->create_order();
		$other  = $this->create_order();
		$refund = wc_create_refund(
			array(
				'order_id' => $other->get_id(),
				'amount'   => 0,
			)
		);
		$this->assertNotWPError( $refund );
		$trashed    = $this->create_order();
		$trashed_id = $trashed->get_id();
		$trashed->delete();
		$not_orders = array( $refund->get_id(), $trashed_id, self::factory()->product->create()->get_id(), PHP_INT_MAX );

		$this->assertSame( array( $order->get_id() ), $this->exported_ids( array( 'order_ids' => implode( ',', array_merge( array( $order->get_id() ), $not_orders ) ) ) ) );
		$this->assertSame( array(), $this->exported_ids( array( 'order_ids' => implode( ',', $not_orders ) ) ), 'Not every order when none is left.' );
	}

	public function test_statuses_and_dates_do_not_apply_to_ticked_orders() {
		$order = $this->create_order( array( 'date_created' => '2026-01-05 10:00:00' ) );
		$this->create_order( array( 'status' => 'completed' ) );
		$ticked = array( 'order_ids' => (string) $order->get_id() );

		$this->assertSame(
			array( $order->get_id() ),
			$this->exported_ids(
				$ticked + array(
					'export_statuses' => array( 'completed' ),
					'date_from'       => '2026-02-01',
					'date_to'         => '2026-02-28',
				)
			)
		);
		$this->assertSame( array( $order->get_id() ), $this->exported_ids( $ticked + array( 'date_from' => 'never' ) ), 'Not even one that cannot be used.' );
	}

	public function test_chosen_columns_apply_to_ticked_orders() {
		$order = $this->create_order();
		$this->create_order();

		$rows = $this->exported_rows(
			array(
				'order_ids'      => (string) $order->get_id(),
				'export_columns' => array( 'order_id', 'status' ),
			)
		);

		$this->assertSame(
			array(
				array(
					'Order ID' => (string) $order->get_id(),
					'Status'   => 'processing',
				),
			),
			$rows
		);
	}

	/**
	 * A list of ticked orders that cannot be read must not turn into an export of every order.
	 *
	 * @dataProvider unusable_order_lists
	 *
	 * @param mixed $order_ids Request value.
	 */
	public function test_an_unusable_list_of_ticked_orders_is_refused( $order_ids ) {
		$this->create_order();

		$response = $this->export_step( array( 'order_ids' => $order_ids ) );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'The selected orders cannot be exported. Reload the page and try again.', $response['data']['error'] );
		$this->assertSame( array(), $this->export_files(), 'No file is started.' );
	}

	public static function unusable_order_lists() {
		return array(
			'nothing ticked'          => array( '' ),
			'no ID'                   => array( 'all' ),
			'an ID and something else' => array( '1,two' ),
			'an unfinished list'      => array( '1,' ),
			'zero'                    => array( '0' ),
			'a negative number'       => array( '-1' ),
			'not a list of IDs'       => array( array( '1' ) ),
		);
	}

	public function test_orders_created_in_the_same_second_are_each_exported_once() {
		$ids = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$ids[] = $this->create_order( array( 'date_created' => '2026-01-05 10:00:00' ) )->get_id();
		}
		$this->orders_per_step( 2 );

		$this->assertSame( array_reverse( $ids ), $this->exported_ids() );
	}

	public function test_an_order_placed_while_the_export_runs_does_not_repeat_a_row() {
		$older = $this->create_order( array( 'date_created' => '2026-01-05 10:00:00' ) );
		$newer = $this->create_order( array( 'date_created' => '2026-01-06 10:00:00' ) );
		$this->orders_per_step( 1 );

		$place_order = function () {
			$this->create_order( array( 'date_created' => time() + 5 ) );
		};
		add_filter( 'woocommerce_order_export_rows', $this->after_first_batch( $place_order ) );

		$this->assertSame( array( $newer->get_id(), $older->get_id() ), $this->exported_ids() );
	}

	public function test_an_order_dated_ahead_is_exported_when_the_last_day_reaches_it() {
		$today    = $this->create_order();
		$tomorrow = $this->create_order( array( 'date_created' => time() + DAY_IN_SECONDS ) );

		$this->assertSame( array( $today->get_id() ), $this->exported_ids( array( 'date_to' => wp_date( 'Y-m-d' ) ) ) );
		$this->assertSame( array( $tomorrow->get_id(), $today->get_id() ), $this->exported_ids( array( 'date_to' => wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) ) ) );
	}

	public function test_an_export_finishes_when_orders_are_deleted_while_it_runs() {
		$oldest = $this->create_order( array( 'date_created' => '2026-01-04 10:00:00' ) );
		$older  = $this->create_order( array( 'date_created' => '2026-01-05 10:00:00' ) );
		$newer  = $this->create_order( array( 'date_created' => '2026-01-06 10:00:00' ) );
		$this->orders_per_step( 2 );

		$delete_orders = static function () use ( $oldest, $older ) {
			$oldest->delete( true );
			$older->delete( true );
		};
		add_filter( 'woocommerce_order_export_rows', $this->after_first_batch( $delete_orders ) );

		$this->assertSame( array( $newer->get_id(), $older->get_id() ), $this->exported_ids() );
	}

	/**
	 * Six processing orders, the newest first, exported two at a time while something happens to them after the first two.
	 *
	 * @param string   $storage Order storage.
	 * @param callable $change  Receives the orders.
	 * @return array{0:int[],1:int[]} IDs of the orders, and of those in the file.
	 */
	private function export_processing_orders_while( $storage, callable $change ) {
		$this->use_order_storage( $storage );
		$orders = array();
		for ( $day = 9; $day > 3; $day-- ) {
			$orders[] = $this->create_order( array( 'date_created' => "2026-01-0$day 10:00:00" ) );
		}
		$this->orders_per_step( 2 );
		add_filter(
			'woocommerce_order_export_rows',
			$this->after_first_batch(
				static function () use ( $change, $orders ) {
					$change( $orders );
				}
			)
		);

		return array(
			array_map(
				static function ( $order ) {
					return $order->get_id();
				},
				$orders
			),
			$this->exported_ids( array( 'export_statuses' => array( 'processing' ) ) ),
		);
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $storage Order storage.
	 */
	public function test_orders_completed_while_the_export_runs_push_no_other_order_out_of_the_file( $storage ) {
		list( $orders, $exported ) = $this->export_processing_orders_while(
			$storage,
			static function ( $orders ) {
				$orders[0]->update_status( 'completed' );
				$orders[1]->update_status( 'completed' );
			}
		);

		$this->assertSame( $orders, $exported );
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $storage Order storage.
	 */
	public function test_orders_that_start_to_match_or_change_place_while_the_export_runs_repeat_no_row( $storage ) {
		list( $orders, $exported ) = $this->export_processing_orders_while(
			$storage,
			function ( $orders ) {
				$this->create_order( array( 'date_created' => '2026-01-20 10:00:00' ) );
				$orders[0]->set_date_created( '2026-01-01 10:00:00' );
				$orders[0]->save();
				$orders[5]->set_date_created( '2026-01-19 10:00:00' );
				$orders[5]->save();
			}
		);

		sort( $orders );
		sort( $exported );
		$this->assertSame( $orders, $exported );
	}

	public function test_an_order_deleted_before_its_turn_is_left_out_and_the_export_still_finishes() {
		list( $orders, $exported ) = $this->export_processing_orders_while(
			'hpos',
			static function ( $orders ) {
				$orders[3]->delete( true );
				$orders[5]->delete();
			}
		);

		$this->assertSame( array( $orders[0], $orders[1], $orders[2], $orders[4] ), $exported );
	}

	public function test_cells_starting_with_a_formula_character_are_made_safe() {
		$order = $this->create_order(
			array(
				'billing_first_name' => '=HYPERLINK("http://example.test")',
				'billing_last_name'  => '+1+1',
				'billing_company'    => '-2+3',
				'billing_city'       => '@SUM(A1)',
				'customer_note'      => 'Leave it = fine',
			)
		);
		$order->add_product( self::factory()->product->create( array( 'name' => '=cmd|calc' ) ), 1 );
		$order->save();

		$row = $this->exported_rows()[0];

		$this->assertSame( '\'=HYPERLINK("http://example.test")', $row['Billing first name'] );
		$this->assertSame( "'+1+1", $row['Billing last name'] );
		$this->assertSame( "'-2+3", $row['Billing company'] );
		$this->assertSame( "'@SUM(A1)", $row['Billing city'] );
		$this->assertSame( "'=cmd|calc × 1", $row['Items'] );
		$this->assertSame( 'Leave it = fine', $row['Customer note'] );
	}

	public function test_extensions_can_change_the_columns_the_query_a_value_and_a_row() {
		$mine = $this->create_order( array( 'billing_city' => 'Dallas' ) );
		$mine->set_created_via( 'checkout' );
		$mine->update_meta_data( '_courier', 'Pigeon Post' );
		$mine->save();
		$this->create_order( array( 'created_via' => 'admin' ) );

		add_filter(
			'storesuite_order_export_default_columns',
			static function ( $columns ) {
				unset( $columns['customer_email'] );
				$columns['courier'] = 'Courier';
				return $columns;
			}
		);
		add_filter(
			'storesuite_order_export_query_args',
			static function ( $args ) {
				$args['created_via'] = 'checkout';
				return $args;
			}
		);
		add_filter(
			'storesuite_order_export_column_courier',
			static function ( $value, $order ) {
				return $order->get_meta( '_courier' );
			},
			10,
			2
		);
		add_filter(
			'storesuite_order_export_column_billing_city',
			static function ( $value ) {
				return strtoupper( $value );
			}
		);
		add_filter(
			'storesuite_order_export_row_data',
			static function ( $row, $order ) {
				$row['status'] = 'order ' . $order->get_id() . ' is ' . $row['status'];
				return $row;
			},
			10,
			2
		);

		$rows = $this->exported_rows();

		$this->assertCount( 1, $rows );
		$this->assertArrayNotHasKey( 'Customer email', $rows[0] );
		$this->assertSame( 'Pigeon Post', $rows[0]['Courier'] );
		$this->assertSame( 'DALLAS', $rows[0]['Billing city'] );
		$this->assertSame( 'order ' . $mine->get_id() . ' is processing', $rows[0]['Status'] );
	}

	public function test_a_column_added_by_an_extension_can_be_chosen_or_left_out() {
		$this->create_order();
		// WooCommerce's exporters treat the part of an ID before a colon, and "meta", in their own way.
		add_filter(
			'storesuite_order_export_default_columns',
			static function ( $columns ) {
				return $columns + array(
					'meta:_courier' => 'Courier',
					'pos:till'      => 'Till',
				);
			}
		);
		add_filter(
			'storesuite_order_export_column_pos:till',
			static function () {
				return 'Till 4';
			}
		);

		$this->assertSame( array( array( 'Till' => 'Till 4' ) ), $this->exported_rows( array( 'export_columns' => array( 'pos:till' ) ) ) );
		$this->assertSame( array( array( 'Status' => 'processing' ) ), $this->exported_rows( array( 'export_columns' => array( 'status' ) ) ) );
	}

	public function test_only_the_staff_member_who_started_an_export_can_download_it_and_only_once() {
		$order   = $this->create_order();
		$staff   = $this->sign_in_as_staff( 'orders.export' );
		$started = $this->export_step( array( 'filename' => 'storesuite-decoy.csv' ) );
		$this->assertTrue( $started['success'], wp_json_encode( $started ) );
		$this->assertStringNotContainsString( 'decoy', implode( ' ', $this->export_files() ), 'A file name in the request is ignored.' );
		$query = array();
		wp_parse_str( wp_parse_url( $started['data']['url'], PHP_URL_QUERY ), $query );

		foreach ( array( $this->sign_in_as_staff( 'orders.export' ), $this->shop_manager_id ) as $other_user ) {
			wp_set_current_user( $other_user );
			$attempt = $this->download( $this->download_url( $query['export_id'] ) );
			$this->assertSame( 'Invalid export file.', $attempt['refused'] );
			$this->assertSame( '', $attempt['output'] );
		}

		wp_set_current_user( $staff );
		$this->assertSame( 'Invalid export file.', $this->download( $this->download_url( '' ) )['refused'], 'The export ID is required.' );
		$files = $this->export_files();
		$mine  = $this->download( $this->download_url( $query['export_id'] ) );
		$this->assertStringContainsString( (string) $order->get_id(), $mine['output'] );
		$this->assertFileDoesNotExist( $files[0] );
		$this->assertFileDoesNotExist( $files[1] );
		$this->assertSame( 'Invalid export file.', $this->download( $this->download_url( $query['export_id'] ) )['refused'] );
	}

	public function test_a_new_export_replaces_the_one_before() {
		$this->create_order();
		$before = $this->export_step();
		$files  = $this->export_files();
		$this->assertFileExists( $files[0] );

		$this->assertTrue( $this->export_step()['success'] );

		$this->assertFileDoesNotExist( $files[0] );
		$this->assertFileDoesNotExist( $files[1] );
		$this->assertSame( 'Invalid export file.', $this->download( $before['data']['url'] )['refused'] );
	}

	public function test_an_export_leaves_no_list_of_its_orders_behind() {
		$this->create_order();
		$this->create_order();
		$this->orders_per_step( 1 );

		$given_up = $this->export_step();
		$list     = $this->export_files()[0] . '.ids';
		$this->assertFileExists( $list );
		$this->exported_rows();

		$this->assertSame( 2, $given_up['data']['step'] );
		$this->assertFileDoesNotExist( $list, 'The next export removes it.' );
		$this->assertSame( array(), array_filter( $this->files, 'file_exists' ), 'A finished export has no use for it.' );
	}

	public function test_a_step_or_download_without_a_valid_nonce_is_refused() {
		$this->create_order();
		$url = $this->export_step()['data']['url'];

		$this->assertSame( 'Security verification failed.', $this->download( add_query_arg( 'nonce', 'wrong', $url ) )['refused'] );
		$this->assertSame( '', $this->download( $url )['refused'], 'A refused download leaves the file for its owner.' );

		$this->expectException( \WPAjaxDieStopException::class );
		$this->do_ajax( 'storesuite_order_export', array( 'security' => 'wrong' ) );
	}
}
