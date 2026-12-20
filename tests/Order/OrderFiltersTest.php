<?php
/**
 * Orders list filter tests: creation date range and payment method.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Order;

use Automattic\WooCommerce\Utilities\OrderUtil;
use PluginizeLab\StoreSuite\Test\StoreSuiteFixtures;
use WP_UnitTestCase;

/**
 * Opens the Orders page through its address, as a browser does, and reads
 * which orders it lists and what its filter drawer shows.
 */
class OrderFiltersTest extends WP_UnitTestCase {

	use StoreSuiteFixtures;

	/**
	 * Dashboard page ID.
	 *
	 * @var int
	 */
	private $page_id;

	/**
	 * Create WooCommerce's HPOS tables before PHPUnit starts its transaction.
	 */
	public static function wpSetUpBeforeClass() {
		wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
	}

	/**
	 * Sign in as a store owner in a store that is not on UTC.
	 */
	public function set_up() {
		parent::set_up();
		update_option( 'timezone_string', 'America/New_York' );
		$this->page_id = $this->create_dashboard_page();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
	}

	/**
	 * Clear the request.
	 */
	public function tear_down() {
		$GLOBALS['wp']->query_vars = array();
		$_GET                      = array();
		$_REQUEST                  = array();
		parent::tear_down();
	}

	/**
	 * Both order storages.
	 *
	 * @return array[]
	 */
	public function order_storages() {
		return array(
			'legacy order storage'           => array( 'no' ),
			'high-performance order storage' => array( 'yes' ),
		);
	}

	/**
	 * Keep orders in the given storage for the rest of the test.
	 *
	 * @param string $hpos 'yes' for high-performance order storage.
	 */
	private function use_order_storage( $hpos ) {
		add_filter(
			'pre_option_woocommerce_custom_orders_table_enabled',
			static function () use ( $hpos ) {
				return $hpos;
			}
		);
		$this->assertSame( 'yes' === $hpos, OrderUtil::custom_orders_table_usage_is_enabled() );
	}

	/**
	 * Create an order.
	 *
	 * @param string $created Creation date and time in the store's timezone.
	 * @param array  $props   Other order properties.
	 * @return int Order ID.
	 */
	private function create_order( $created, array $props = array() ) {
		$order = wc_create_order();
		$order->set_props( array_merge( array( 'date_created' => $created ), $props ) );
		$order->save();

		return $order->get_id();
	}

	/**
	 * Open the Orders page with the given filters in its address, in the form
	 * the dashboard's rewrite rules give it.
	 *
	 * @param array $filters Query args.
	 * @return string Page HTML, empty when the address does not lead to the dashboard page.
	 */
	private function open_orders( array $filters = array() ) {
		$this->go_to(
			add_query_arg(
				array_merge(
					array(
						'pagename' => get_post( $this->page_id )->post_name,
						'orders'   => '',
					),
					array_map( 'rawurlencode', $filters )
				),
				home_url( '/' )
			)
		);

		return is_page( $this->page_id ) ? do_shortcode( get_post( $this->page_id )->post_content ) : '';
	}

	/**
	 * The orders a page lists, newest first.
	 *
	 * @param string $html Page HTML.
	 * @return int[]
	 */
	private function listed_orders( $html ) {
		$this->assertStringContainsString( 'storesuite-order-filter-offcanvas', $html, 'The Orders list renders.' );
		preg_match_all( '/class="order-view">#(\d+)</', $html, $matches );

		return array_map( 'intval', $matches[1] );
	}

	/**
	 * The filter drawer's fields.
	 *
	 * @param string $html Page HTML.
	 * @return array<string,\DOMElement> Field name => element.
	 */
	private function drawer_fields( $html ) {
		$document = new \DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR );
		$fields = array();

		foreach ( ( new \DOMXPath( $document ) )->query( '//*[@id="storesuite-order-filter-offcanvas"]//*[@name]' ) as $field ) {
			$fields[ $field->getAttribute( 'name' ) ] = $field;
		}

		return $fields;
	}

	/**
	 * The value each filter drawer field holds.
	 *
	 * @param string $html Page HTML.
	 * @return array<string,string> Field name => value.
	 */
	private function drawer_values( $html ) {
		return array_map(
			static function ( $field ) {
				foreach ( $field->getElementsByTagName( 'option' ) as $option ) {
					if ( $option->hasAttribute( 'selected' ) ) {
						return $option->getAttribute( 'value' );
					}
				}
				return $field->getAttribute( 'value' );
			},
			$this->drawer_fields( $html )
		);
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $hpos 'yes' for high-performance order storage.
	 */
	public function test_a_date_range_lists_the_orders_created_from_the_first_to_the_last_day( $hpos ) {
		$this->use_order_storage( $hpos );
		$this->create_order( '2026-01-09 23:30:00' );
		$first_minutes = $this->create_order( '2026-01-10 00:30:00' );
		$last_minutes  = $this->create_order( '2026-01-12 23:30:00' );
		$this->create_order( '2026-01-13 00:30:00' );

		$html = $this->open_orders(
			array(
				'date_from' => '2026-01-10',
				'date_to'   => '2026-01-12',
			)
		);

		$this->assertSame( array( $last_minutes, $first_minutes ), $this->listed_orders( $html ) );
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $hpos 'yes' for high-performance order storage.
	 */
	public function test_either_date_works_alone( $hpos ) {
		$this->use_order_storage( $hpos );
		$before = $this->create_order( '2026-01-09 23:30:00' );
		$on_day = $this->create_order( '2026-01-10 12:00:00' );
		$after  = $this->create_order( '2026-01-11 00:30:00' );

		$this->assertSame(
			array( $after, $on_day ),
			$this->listed_orders( $this->open_orders( array( 'date_from' => '2026-01-10' ) ) ),
			'From a day on.'
		);
		$this->assertSame(
			array( $on_day, $before ),
			$this->listed_orders( $this->open_orders( array( 'date_to' => '2026-01-10' ) ) ),
			'Up to a day.'
		);
	}

	/**
	 * Addresses with a date that is not a day.
	 *
	 * @return array[]
	 */
	public function invalid_dates() {
		return array(
			'words'             => array( 'date_from', 'last-week' ),
			'a day that is not' => array( 'date_from', '2026-02-30' ),
			'another format'    => array( 'date_from', '10/01/2026' ),
			'an operator'       => array( 'date_from', '2026-01-01...2026-01-05' ),
			'a timestamp'       => array( 'date_from', '1767225600' ),
			'a list'            => array( 'date_from[]', '2026-01-20' ),
		);
	}

	/**
	 * @dataProvider invalid_dates
	 *
	 * @param string $key   Query arg.
	 * @param string $value Its value.
	 */
	public function test_an_invalid_date_is_ignored( $key, $value ) {
		$early = $this->create_order( '2026-01-10 12:00:00' );
		$late  = $this->create_order( '2026-01-20 12:00:00' );

		$this->assertSame(
			array( $late, $early ),
			$this->listed_orders( $this->open_orders( array( $key => $value ) ) ),
			'The date alone filters nothing.'
		);
		$this->assertSame(
			array( $early ),
			$this->listed_orders(
				$this->open_orders(
					array(
						$key      => $value,
						'date_to' => '2026-01-15',
					)
				)
			),
			'The valid date beside it still applies.'
		);
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $hpos 'yes' for high-performance order storage.
	 */
	public function test_an_old_month_link_opens_the_list_for_that_month( $hpos ) {
		$this->use_order_storage( $hpos );
		$this->create_order( '2026-01-31 23:30:00' );
		$first_day = $this->create_order( '2026-02-01 00:30:00' );
		$last_day  = $this->create_order( '2026-02-28 23:30:00' );
		$this->create_order( '2026-03-01 00:30:00' );

		$this->assertSame(
			array( $last_day, $first_day ),
			$this->listed_orders( $this->open_orders( array( 'm' => '202602' ) ) )
		);
	}

	public function test_the_month_of_other_pages_is_left_to_wordpress() {
		$account = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) );

		$this->go_to( home_url( '/?pagename=' . $account->post_name . '&orders=&m=202602' ) );
		$this->assertSame( '202602', get_query_var( 'm' ), 'WooCommerce has an orders endpoint on its account page too.' );
	}

	/**
	 * Addresses and the date range their list and drawer use.
	 *
	 * @return array[]
	 */
	public function addresses_and_their_range() {
		return array(
			'no date'                   => array( array(), '', '' ),
			'a range'                   => array(
				array(
					'date_from' => '2026-01-10',
					'date_to'   => '2026-01-12',
				),
				'2026-01-10',
				'2026-01-12',
			),
			'an open range'             => array( array( 'date_to' => '2026-01-12' ), '', '2026-01-12' ),
			'an invalid date'           => array( array( 'date_from' => '2026-02-30' ), '', '' ),
			'a month'                   => array( array( 'm' => '202602' ), '2026-02-01', '2026-02-28' ),
			'no month'                  => array( array( 'm' => '0' ), '', '' ),
			'an invalid month'          => array( array( 'm' => '202613' ), '', '' ),
			'a range over a month'      => array(
				array(
					'm'         => '202602',
					'date_from' => '2026-03-05',
				),
				'2026-03-05',
				'',
			),
			'a month beside a bad date' => array(
				array(
					'm'         => '202602',
					'date_from' => 'soon',
				),
				'2026-02-01',
				'2026-02-28',
			),
		);
	}

	/**
	 * @dataProvider addresses_and_their_range
	 *
	 * @param array  $filters Query args.
	 * @param string $from    Expected from date.
	 * @param string $to      Expected to date.
	 */
	public function test_the_drawer_shows_the_dates_in_use( array $filters, $from, $to ) {
		$drawer = $this->drawer_values( $this->open_orders( $filters ) );

		$this->assertSame( $from, $drawer['date_from'] );
		$this->assertSame( $to, $drawer['date_to'] );
		$this->assertArrayNotHasKey( 'm', $drawer, 'The month dropdown is gone.' );
	}

	public function test_a_date_range_takes_the_place_of_a_month() {
		$this->create_order( '2026-02-10 12:00:00' );
		$march = $this->create_order( '2026-03-10 12:00:00' );

		$html = $this->open_orders(
			array(
				'm'         => '202602',
				'date_from' => '2026-03-01',
			)
		);

		$this->assertSame( array( $march ), $this->listed_orders( $html ) );
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $hpos 'yes' for high-performance order storage.
	 */
	public function test_a_payment_method_lists_the_orders_paid_with_it( $hpos ) {
		$this->use_order_storage( $hpos );
		$cod = $this->create_order( '2026-01-10 12:00:00', array( 'payment_method' => 'cod' ) );
		$this->create_order( '2026-01-11 12:00:00', array( 'payment_method' => 'bacs' ) );
		$this->create_order( '2026-01-12 12:00:00' );

		$this->assertSame( array( $cod ), $this->listed_orders( $this->open_orders( array( 'payment_method' => 'cod' ) ) ) );
	}

	public function test_the_drawer_offers_registered_payment_methods_enabled_or_not() {
		$this->assertSame( 'no', WC()->payment_gateways()->payment_gateways()['bacs']->enabled );
		add_filter(
			'woocommerce_gateway_title',
			static function ( $title, $id ) {
				$titles = array(
					'cod'    => 'Pay the <em>courier</em>',
					'cheque' => '',
				);
				return $titles[ $id ] ?? $title;
			},
			10,
			2
		);

		$html   = $this->open_orders( array( 'payment_method' => 'bacs' ) );
		$select = $this->drawer_fields( $html )['payment_method'];
		$offers = array();
		foreach ( $select->getElementsByTagName( 'option' ) as $option ) {
			$offers[ $option->getAttribute( 'value' ) ] = $option->textContent;
		}

		$this->assertSame( 'All payment methods', $offers[''] );
		$this->assertSame( 'Pay the courier', $offers['cod'] );
		$this->assertSame( 'Direct bank transfer', $offers['bacs'], 'A disabled one.' );
		$this->assertSame( 'Check payments', $offers['cheque'], 'One without a title for customers.' );
		$this->assertSame( 'bacs', $this->drawer_values( $html )['payment_method'], 'The one in use is selected.' );
	}

	public function test_an_unknown_payment_method_is_ignored() {
		$order = $this->create_order( '2026-01-10 12:00:00', array( 'payment_method' => 'removed_gateway' ) );
		$other = $this->create_order( '2026-01-09 12:00:00', array( 'payment_method' => 'cod' ) );

		foreach ( array( array( 'payment_method' => 'removed_gateway' ), array( 'payment_method[]' => 'cod' ) ) as $address ) {
			$html = $this->open_orders( $address );

			$this->assertSame( array( $order, $other ), $this->listed_orders( $html ) );
			$this->assertSame( '', $this->drawer_values( $html )['payment_method'] );
		}
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $hpos 'yes' for high-performance order storage.
	 */
	public function test_an_order_status_and_a_customer_that_are_gone_are_ignored( $hpos ) {
		$this->use_order_storage( $hpos );
		$customer_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		wp_delete_user( $customer_id );
		$cod = $this->create_order( '2026-01-10 12:00:00', array( 'payment_method' => 'cod' ) );
		$this->create_order( '2026-01-11 12:00:00', array( 'payment_method' => 'bacs' ) );

		$this->assertSame(
			array( $cod ),
			$this->listed_orders(
				$this->open_orders(
					array(
						'order_status'   => 'removed-status',
						'_customer_user' => (string) $customer_id,
						'payment_method' => 'cod',
					)
				)
			)
		);
	}

	/**
	 * Each of the other orders misses exactly one of the filters.
	 */
	public function test_the_filters_combine_with_the_other_filters_and_search() {
		$this->use_order_storage( 'yes' );
		$customer_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		$wanted      = array(
			'status'         => 'processing',
			'customer_id'    => $customer_id,
			'created_via'    => 'admin',
			'payment_method' => 'cod',
			'billing_email'  => 'wanted@example.com',
		);
		$match       = $this->create_order( '2026-01-10 12:00:00', $wanted );
		$this->create_order( '2026-01-20 12:00:00', $wanted );
		$this->create_order( '2026-01-10 12:00:00', array_merge( $wanted, array( 'payment_method' => 'bacs' ) ) );
		$this->create_order( '2026-01-10 12:00:00', array_merge( $wanted, array( 'status' => 'completed' ) ) );
		$this->create_order( '2026-01-10 12:00:00', array_merge( $wanted, array( 'customer_id' => 0 ) ) );
		$this->create_order( '2026-01-10 12:00:00', array_merge( $wanted, array( 'created_via' => 'pos-rest-api' ) ) );
		$this->create_order( '2026-01-10 12:00:00', array_merge( $wanted, array( 'billing_email' => 'other@example.com' ) ) );

		$html = $this->open_orders(
			array(
				'date_from'      => '2026-01-09',
				'date_to'        => '2026-01-11',
				'payment_method' => 'cod',
				'order_status'   => 'processing',
				'_customer_user' => (string) $customer_id,
				'order_channel'  => 'admin',
				'search_by'      => 'wanted@example.com',
				'search-filter'  => 'customer_email',
			)
		);

		$this->assertSame( array( $match ), $this->listed_orders( $html ) );
	}

	/**
	 * @dataProvider order_storages
	 *
	 * @param string $hpos 'yes' for high-performance order storage.
	 */
	public function test_a_search_looks_where_search_by_says( $hpos ) {
		$this->use_order_storage( $hpos );
		$named = $this->create_order( '2026-01-10 12:00:00', array( 'billing_first_name' => 'Marigold' ) );
		$mail  = $this->create_order( '2026-01-11 12:00:00', array( 'billing_email' => 'marigold@example.com' ) );
		$sold  = $this->create_order( '2026-01-12 12:00:00' );
		wc_get_order( $sold )->add_product( self::factory()->product->create( array( 'name' => 'Marigold Seeds' ) ) );
		$other = $this->create_order( '2026-01-13 12:00:00', array( 'customer_note' => 'Marigold' ) );

		$found = function ( $text, $search_by ) {
			return $this->listed_orders(
				$this->open_orders(
					array(
						'search_by'     => $text,
						'search-filter' => $search_by,
					)
				)
			);
		};

		$this->assertSame( array( $sold, $mail, $named ), $found( 'marigold', 'all' ) );
		$this->assertSame( array( $mail, $named ), $found( 'marigold', 'customers' ) );
		$this->assertSame( array( $mail ), $found( 'marigold', 'customer_email' ) );
		$this->assertSame( array( $sold ), $found( 'marigold', 'products' ) );
		$this->assertSame( array( $other ), $found( (string) $other, 'order_id' ) );
	}

	public function test_the_drawer_keeps_the_search() {
		$drawer = $this->drawer_values(
			$this->open_orders(
				array(
					'search_by'     => 'Jane "JD" Doe',
					'search-filter' => 'customers',
				)
			)
		);
		$this->assertSame( 'Jane "JD" Doe', $drawer['search_by'] );
		$this->assertSame( 'customers', $drawer['search-filter'] );

		$drawer = $this->drawer_values( $this->open_orders() );
		$this->assertArrayNotHasKey( 'search_by', $drawer );
		$this->assertArrayNotHasKey( 'search-filter', $drawer );
	}

	public function test_staff_with_orders_view_use_the_filters_under_the_same_customer_rule() {
		$owner_id    = get_current_user_id();
		$customer_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		$cod         = array( 'payment_method' => 'cod' );
		$owners      = $this->create_order( '2026-01-10 12:00:00', array_merge( $cod, array( 'customer_id' => $owner_id ) ) );
		$customers   = $this->create_order( '2026-01-09 12:00:00', array_merge( $cod, array( 'customer_id' => $customer_id ) ) );
		$this->create_order( '2026-01-10 12:00:00', array( 'payment_method' => 'bacs' ) );
		$this->create_order( '2026-01-20 12:00:00', $cod );
		$filters = array(
			'date_to'        => '2026-01-11',
			'payment_method' => 'cod',
		);

		$this->sign_in_as_staff( 'orders.view' );

		$html = $this->open_orders( $filters );
		$this->assertSame( array( $owners, $customers ), $this->listed_orders( $html ) );
		$this->assertSame( '2026-01-11', $this->drawer_values( $html )['date_to'] );
		$this->assertSame( 'cod', $this->drawer_values( $html )['payment_method'] );

		$this->assertSame(
			array( $customers ),
			$this->listed_orders( $this->open_orders( $filters + array( '_customer_user' => (string) $customer_id ) ) ),
			'Staff filter by a customer account.'
		);
		$this->assertSame(
			array( $owners, $customers ),
			$this->listed_orders( $this->open_orders( $filters + array( '_customer_user' => (string) $owner_id ) ) ),
			'An account that is not a customer is still ignored for staff.'
		);
	}
}
