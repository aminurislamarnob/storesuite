<?php
/**
 * Orders list result notice tests (#376): what a bulk action did is reported on
 * the list it returns to, with the list's filters still applied.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Order;

use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Posts the Orders bulk form from a list address, follows the redirect and
 * reads the list it lands on.
 */
class OrderBulkResultNoticeTest extends StoreSuiteTestCase {

	/**
	 * Route the dashboard page's addresses and sign in as the store owner.
	 */
	public function set_up() {
		parent::set_up();
		// The installer stores the page here too; without it WooCommerce takes
		// the `orders` address for a My Account page.
		update_option( 'storesuite_myshopdashboard_page_id', $this->create_dashboard_page() );
		pluginizelab_storesuite()->storesuite_rewrites->add_endpoints();
		flush_rewrite_rules( false );
		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * Clean up request state.
	 */
	public function tear_down() {
		$_POST                     = array();
		$_GET                      = array();
		$_REQUEST                  = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		parent::tear_down();
	}

	/**
	 * Request an Orders list address.
	 *
	 * @param string $url List address.
	 */
	private function visit( $url ) {
		$this->go_to( $url );
		$this->assertTrue( storesuite_is_dashboard_page( true ), $url );
	}

	/**
	 * Submit the bulk form from the Orders list.
	 *
	 * @param string $action    Bulk action value.
	 * @param array  $order_ids Submitted order IDs.
	 * @param string $query     Query string of the list the form was submitted from.
	 * @return string The address the browser is sent to.
	 */
	private function submit_bulk_action( $action, array $order_ids, $query = '' ) {
		$this->visit( storesuite_get_navigation_url( 'orders' ) . ( '' === $query ? '' : '?' . $query ) );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'storesuite_bulk_action_nonce' => wp_create_nonce( 'storesuite_order_bulk_action' ),
			'action'                       => $action,
			'bulk_order_ids'               => $order_ids,
		);

		$redirect = $this->capture_redirect(
			static function () {
				do_action( 'template_redirect' );
			}
		);

		$_POST                     = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$this->assertIsString( $redirect, 'The bulk action returns to the list.' );

		return $redirect;
	}

	/**
	 * Open the Orders list at an address.
	 *
	 * @param string $url List address.
	 * @return string The page's HTML.
	 */
	private function open_list( $url ) {
		$this->visit( $url );
		return do_shortcode( '[storesuite_dashboard]' );
	}

	/**
	 * The result notice of a rendered list, as a screen reader would read it.
	 *
	 * @param string $html List HTML.
	 * @return string|null Text of the notice, or null when there is none.
	 */
	private function notice_text( $html ) {
		$document = new \DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();

		$notice = ( new \DOMXPath( $document ) )->query( '//main//*[@role="status"]' )->item( 0 );

		return $notice ? trim( preg_replace( '/\s+/', ' ', $notice->textContent ) ) : null;
	}

	public function test_a_status_change_reports_how_many_orders_were_updated_and_skipped() {
		$first     = self::factory()->order->create( array( 'status' => 'processing' ) );
		$second    = self::factory()->order->create( array( 'status' => 'on-hold' ) );
		$completed = self::factory()->order->create( array( 'status' => 'completed' ) );
		$product   = self::factory()->product->create();

		$url = $this->submit_bulk_action( 'mark_completed', array( $first->get_id(), $second->get_id(), $completed->get_id(), $product->get_id(), 999999 ) );

		$this->assertSame( 'completed', wc_get_order( $first->get_id() )->get_status() );
		$this->assertSame( 'completed', wc_get_order( $second->get_id() )->get_status() );
		$this->assertSame( '2 orders updated. 3 orders skipped.', $this->notice_text( $this->open_list( $url ) ) );
	}

	public function test_export_submitted_without_its_dialog_changes_nothing_and_reports_nothing() {
		$order = self::factory()->order->create( array( 'status' => 'processing' ) );

		$url = $this->submit_bulk_action( 'export', array( $order->get_id() ), 'order_status=processing' );

		$this->assertSame( 'processing', wc_get_order( $order->get_id() )->get_status() );
		$this->assertSame( storesuite_get_navigation_url( 'orders' ) . '?order_status=processing', $url );
	}

	public function test_moving_orders_to_the_trash_reports_how_many_were_moved_and_skipped() {
		$order   = self::factory()->order->create();
		$trashed = self::factory()->order->create()->get_id();
		wc_get_order( $trashed )->delete();

		$url = $this->submit_bulk_action( 'trash', array( $order->get_id(), $trashed, 999999 ) );

		$this->assertSame( 'trash', wc_get_order( $order->get_id() )->get_status() );
		$this->assertSame( '1 order moved to trash. 2 orders skipped.', $this->notice_text( $this->open_list( $url ) ) );
	}

	public function test_the_filters_and_search_of_the_list_are_kept() {
		$filters = array(
			// WordPress reads `m` too: only the dashboard page's own month finds the page.
			'm'               => current_time( 'Ym' ),
			'search_by'       => 'Salt & Pepper #1+2',
			'search-filter'   => 'products',
			'order_status'    => 'processing',
			'_customer_user'  => (string) $this->customer_id,
			'order_channel'   => 'checkout,store-api',
			'date_from'       => '2026-01-05',
			'date_to'         => '2026-01-31',
			'payment_method'  => 'cod',
			'shipping_method' => 'flat_rate',
			'coupon_code'     => 'spring sale',
		);

		foreach ( array( 'mark_completed', 'trash' ) as $action ) {
			$order = self::factory()->order->create();

			$url = $this->submit_bulk_action( $action, array( $order->get_id() ), http_build_query( $filters ) );

			$this->assertStringStartsWith( storesuite_get_navigation_url( 'orders' ) . '?', $url );
			wp_parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $kept );
			$this->assertEquals( $filters, array_intersect_key( $kept, $filters ), $action );
		}
	}

	public function test_the_list_still_shows_only_matching_orders_after_the_action() {
		$done    = self::factory()->order->create( array( 'status' => 'processing' ) );
		$matches = self::factory()->order->create( array( 'status' => 'processing' ) );
		$other   = self::factory()->order->create( array( 'status' => 'on-hold' ) );

		$url  = $this->submit_bulk_action( 'mark_completed', array( $done->get_id() ), 'order_status=processing' );
		$list = $this->open_list( $url );

		$this->assertSame( '1 order updated.', $this->notice_text( $list ) );
		$this->assertStringContainsString( 'value="' . $matches->get_id() . '"', $list );
		$this->assertStringNotContainsString( 'value="' . $other->get_id() . '"', $list );
		$this->assertStringNotContainsString( 'value="' . $done->get_id() . '"', $list );
	}

	public function test_the_result_of_the_previous_action_is_not_kept() {
		$order = self::factory()->order->create()->get_id();

		$url = $this->submit_bulk_action( 'mark_completed', array( $order ), 'order_status=processing&updated=5&trashed=4&skipped=3' );

		$this->assertSame( storesuite_get_navigation_url( 'orders' ) . '?order_status=processing&updated=1', $url );
	}

	public function test_an_order_submitted_twice_counts_once() {
		$order = self::factory()->order->create()->get_id();

		$url = $this->submit_bulk_action( 'mark_completed', array( $order, $order ) );

		$this->assertSame( '1 order updated.', $this->notice_text( $this->open_list( $url ) ) );
	}

	public function test_a_normal_page_load_shows_no_notice() {
		self::factory()->order->create();
		$list = storesuite_get_navigation_url( 'orders' );

		$this->assertNull( $this->notice_text( $this->open_list( $list ) ) );
		$this->assertNull( $this->notice_text( $this->open_list( $list . '?order_status=processing&search_by=mug' ) ) );
	}

	public function test_the_counts_in_the_address_cannot_inject_markup() {
		$script = rawurlencode( '"><script>alert(376)</script>' );
		$list   = storesuite_get_navigation_url( 'orders' );

		$html = $this->open_list( $list . "?updated={$script}&trashed={$script}&skipped={$script}" );
		$this->assertStringNotContainsString( 'alert(376)', $html );
		$this->assertNull( $this->notice_text( $html ) );

		$html = $this->open_list( $list . "?updated=2{$script}" );
		$this->assertStringNotContainsString( 'alert(376)', $html );
		$this->assertSame( '2 orders updated.', $this->notice_text( $html ) );
	}

	public function test_the_notice_does_not_follow_the_user_to_the_next_page() {
		add_filter(
			'storesuite_orders_per_page',
			static function () {
				return 1;
			},
			99
		);
		$order = self::factory()->order->create()->get_id();
		self::factory()->order->create();

		$list = $this->open_list( $this->submit_bulk_action( 'mark_completed', array( $order, 999999 ) ) );
		$this->assertSame( '1 order updated. 1 order skipped.', $this->notice_text( $list ) );

		$this->assertSame( 1, preg_match( '/class="next page-numbers" href="([^"]+)"/', $list, $next ) );
		$this->assertNull( $this->notice_text( $this->open_list( wp_specialchars_decode( $next[1] ) ) ) );
	}

	public function test_an_extension_can_add_an_action_button_to_the_notice() {
		add_action(
			'storesuite_order_bulk_notice_actions',
			static function ( $result ) {
				printf( '<button type="button">Review %d of %d</button>', (int) $result['updated'], (int) array_sum( $result ) );
			}
		);
		$order = self::factory()->order->create()->get_id();

		$url = $this->submit_bulk_action( 'mark_completed', array( $order, 999999 ) );

		$this->assertSame( '1 order updated. 1 order skipped. Review 1 of 2', $this->notice_text( $this->open_list( $url ) ) );
		$this->assertStringNotContainsString( 'Review', $this->open_list( storesuite_get_navigation_url( 'orders' ) ), 'Only with a result to act on.' );
	}
}
