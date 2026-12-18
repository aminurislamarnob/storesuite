<?php
/**
 * Staff holding Analytics view open the Analytics page and read
 * WooCommerce's reports, and no other WooCommerce records.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Analytics;

use Automattic\WooCommerce\Admin\API\Reports\Customers\DataStore as CustomersDataStore;
use PluginizeLab\StoreSuite\Analytics\Assets;
use PluginizeLab\StoreSuite\Analytics\Controller;
use PluginizeLab\StoreSuite\Analytics\StaffReportDownloads;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Runs with the Employee Manager's grants on, as on a live site.
 */
class AnalyticsStaffPermissionsTest extends StoreSuiteTestCase {

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Turn on the grants.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
	}

	/**
	 * Reset the scripts and the request's query vars.
	 */
	public function tear_down() {
		$GLOBALS['wp_scripts']     = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp']->query_vars = array();
		parent::tear_down();
	}

	/**
	 * WooCommerce's REST read checks, as its controllers run them.
	 *
	 * @return array<string,bool> Record => whether the current user may read it.
	 */
	private function reads() {
		return array(
			'reports'   => wc_rest_check_manager_permissions( 'reports', 'read' ),
			'orders'    => wc_rest_check_post_permissions( 'shop_order', 'read' ),
			'products'  => wc_rest_check_post_permissions( 'product', 'read' ),
			'coupons'   => wc_rest_check_post_permissions( 'shop_coupon', 'read' ),
			'customers' => wc_rest_check_user_permissions( 'read' ),
			'settings'  => wc_rest_check_manager_permissions( 'settings', 'read' ),
		);
	}

	public function test_analytics_view_does_not_grant_global_woocommerce_capabilities() {
		$this->sign_in_as_staff( 'orders.view' );
		$this->assertFalse( $this->reads()['reports'], 'No reports without Analytics view.' );

		$this->sign_in_as_staff( 'analytics.view' );
		$this->assertSame(
			array(
				'reports'   => false,
				'orders'    => false,
				'products'  => false,
				'coupons'   => false,
				'customers' => false,
				'settings'  => false,
			),
			$this->reads()
		);
		$this->assertFalse( wc_rest_check_manager_permissions( 'reports', 'edit' ), 'Reads only.' );
	}

	public function test_analytics_only_staff_can_load_overview_indicators() {
		$this->sign_in_as_staff( 'analytics.view' );
		$request = new \WP_REST_Request( 'GET', '/wc-analytics/reports/performance-indicators' );
		$request->set_query_params(
			array(
				'after'  => '2025-01-01T00:00:00',
				'before' => '2025-01-31T23:59:59',
				'stats'  => array( 'revenue/total_sales', 'orders/orders_count' ),
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( array( 'revenue/total_sales', 'orders/orders_count' ), array_column( $response->get_data(), 'stat' ) );
	}

	/**
	 * @dataProvider coupon_segment_requests
	 *
	 * @param string   $route       Stats route that can group by coupon.
	 * @param string[] $permissions Permissions besides Analytics view.
	 * @param string   $segmentby   Requested grouping.
	 * @param int      $status      Expected response status.
	 */
	public function test_grouping_stats_by_coupon_needs_coupons_view( $route, $permissions, $segmentby, $status ) {
		$this->sign_in_as_staff( 'analytics.view', ...$permissions );
		$request = new \WP_REST_Request( 'GET', $route );
		$request->set_query_params(
			array(
				'after'     => '2025-01-01T00:00:00',
				'before'    => '2025-01-31T23:59:59',
				'interval'  => 'month',
				'segmentby' => $segmentby,
			)
		);

		$response = rest_do_request( $request );
		$this->assertSame( $status, $response->get_status(), wp_json_encode( $response->get_data() ) );
	}

	/**
	 * Coupon grouping by route and permission.
	 *
	 * @return array
	 */
	public function coupon_segment_requests() {
		$revenue = '/wc-analytics/reports/revenue/stats';
		$orders  = '/wc-analytics/reports/orders/stats';

		return array(
			'revenue by coupon'                  => array( $revenue, array(), 'coupon', 403 ),
			'revenue by coupon with Coupons'     => array( $revenue, array( 'coupons.view' ), 'coupon', 200 ),
			'revenue by product'                 => array( $revenue, array(), 'product', 200 ),
			'orders by coupon'                   => array( $orders, array( 'orders.view' ), 'coupon', 403 ),
			'orders by coupon with Coupons'      => array( $orders, array( 'orders.view', 'coupons.view' ), 'coupon', 200 ),
			'orders by product'                  => array( $orders, array( 'orders.view' ), 'product', 200 ),
		);
	}

	public function test_customer_export_permission_reaches_the_export_handler() {
		$this->sign_in_as_staff( 'analytics.view', 'customers.export' );
		add_filter(
			'rest_dispatch_request',
			static function ( $result, $request ) {
				return '/wc-analytics/reports/customers/export' === $request->get_route() ? rest_ensure_response( 'export handler' ) : $result;
			},
			10,
			2
		);

		$response = rest_do_request( new \WP_REST_Request( 'POST', '/wc-analytics/reports/customers/export' ) );
		$this->assertSame( 'export handler', $response->get_data() );
	}

	public function test_a_staff_customer_export_is_queued_under_an_id_bound_to_the_staff_member() {
		$customer_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		CustomersDataStore::update_registered_customer( $customer_id );
		$this->sign_in_as_staff( 'analytics.view', 'customers.export' );

		$response  = rest_do_request( new \WP_REST_Request( 'POST', '/wc-analytics/reports/customers/export' ) );
		$export_id = $response->get_data()['export_id'] ?? '';

		$this->assertNotSame( '', $export_id );
		$this->assertTrue( StaffReportDownloads::owns_export_file( 'wc-customers-report-export-' . $export_id ) );
	}

	public function test_customer_export_link_is_bound_to_the_staff_member_who_created_it() {
		$staff_id = $this->sign_in_as_staff( 'analytics.view', 'customers.export' );
		$filename = 'wc-customers-report-export-' . StaffReportDownloads::sign_export_id();
		$this->assertTrue( StaffReportDownloads::owns_export_file( $filename ) );

		$this->sign_in_as_staff( 'analytics.view', 'customers.export' );
		$this->assertFalse( StaffReportDownloads::owns_export_file( $filename ) );

		wp_set_current_user( $staff_id );
		$this->assertTrue( StaffReportDownloads::owns_export_file( $filename ) );
	}

	/**
	 * @dataProvider leaderboard_permissions
	 *
	 * @param string[] $permissions Additional view permissions.
	 * @param string[] $ids Expected leaderboard IDs.
	 */
	public function test_leaderboards_follow_data_permissions( $permissions, $ids ) {
		$this->sign_in_as_staff( 'analytics.view', ...$permissions );
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/wc-analytics/leaderboards/allowed' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $ids, array_column( $response->get_data(), 'id' ) );
	}

	/**
	 * Leaderboard visibility by permission.
	 *
	 * @return array
	 */
	public function leaderboard_permissions() {
		return array(
			'aggregate only' => array( array(), array( 'categories', 'products' ) ),
			'customer data'  => array( array( 'customers.view' ), array( 'customers', 'categories', 'products' ) ),
			'coupon data'    => array( array( 'coupons.view' ), array( 'coupons', 'categories', 'products' ) ),
		);
	}

	public function test_leaderboard_display_strips_unsupported_markup() {
		$this->sign_in_as_staff( 'analytics.view' );
		add_filter(
			'woocommerce_leaderboards',
			static function ( $boards ) {
				foreach ( $boards as &$board ) {
					if ( 'products' === $board['id'] ) {
						$board['rows'] = array( array( array( 'display' => '<a href="/shop/"><mark>Test product</mark></a>', 'value' => 'Test product' ) ) );
					}
				}
				return $boards;
			}
		);

		$request = new \WP_REST_Request( 'GET', '/wc-analytics/leaderboards' );
		$request->set_query_params( array( 'persisted_query' => '{}' ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$boards = array_column( $response->get_data(), 'rows', 'id' );
		$this->assertSame( '<a href="/shop/">Test product</a>', $boards['products'][0][0]['display'] );
	}

	public function test_the_page_and_its_assets_need_analytics_view() {
		$endpoint = get_option( 'storesuite_myshop_analytics_endpoint', 'analytics' );
		$render   = function () use ( $endpoint ) {
			ob_start();
			$redirect = $this->capture_redirect(
				static function () use ( $endpoint ) {
					( new Controller() )->load_template( array( $endpoint => '' ) );
				}
			);
			return array( $redirect, ob_get_clean() );
		};

		$this->sign_in_as_staff( 'orders.view' );
		list( $redirect ) = $render();
		$this->assertNotNull( $redirect, 'Sent back to the dashboard without Analytics view.' );

		$this->sign_in_as_staff( 'analytics.view' );
		list( $redirect, $html ) = $render();
		$this->assertNull( $redirect );
		$this->assertStringContainsString( 'storesuite-analytics-app', $html );

		// WooCommerce's admin bootstrap, which the assets run, asks for the
		// admin page outside wp-admin.
		$this->setExpectedIncorrectUsage( 'get_current_page' );
		$GLOBALS['wp']->query_vars = array( pluginizelab_storesuite()->get_storesuite_query()->query_vars['analytics'] => '' );
		( new Assets() )->enqueue_scripts();
		$this->assertTrue( wp_script_is( 'storesuite-analytics', 'enqueued' ) );
		$this->assertStringContainsString(
			'"searchTypes":[]',
			implode( '', (array) wp_scripts()->get_data( 'storesuite-analytics', 'before' ) ),
			'Customer search needs Customers view.'
		);
		$this->assertStringContainsString(
			'"availableReports":["overview","revenue","products","categories","variations","taxes","stock"]',
			implode( '', (array) wp_scripts()->get_data( 'storesuite-analytics', 'before' ) )
		);
	}
}
