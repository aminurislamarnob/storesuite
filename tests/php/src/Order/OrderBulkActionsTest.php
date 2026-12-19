<?php
/**
 * Tests for the order list bulk actions.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Order;

use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * @covers \PluginizeLab\StoreSuite\Order\OrderController::handle_order_bulk_actions
 * @group storesuite-order
 */
class OrderBulkActionsTest extends StoreSuiteTestCase {

	public function set_up() {
		parent::set_up();

		// The bulk handler redirects back to the orders endpoint URL.
		$this->create_dashboard_page();
	}

	/**
	 * Run the bulk action handler and return the redirect's query args.
	 *
	 * @param string $action      Bulk action name.
	 * @param array  $order_ids   Order IDs to act on.
	 * @param bool   $valid_nonce Whether to send a valid nonce.
	 * @return array Query args of the captured redirect URL.
	 */
	private function run_bulk( $action, $order_ids, $valid_nonce = true ) {
		$_POST = array(
			'storesuite_bulk_action_nonce' => $valid_nonce ? wp_create_nonce( 'storesuite_order_bulk_action' ) : 'bad-nonce',
			'action'                       => $action,
			'bulk_order_ids'               => $order_ids,
		);

		$controller = \pluginizelab_storesuite()->storesuite_order_controller;

		$redirect = $this->capture_redirect(
			function () use ( $controller ) {
				$controller->handle_order_bulk_actions();
			}
		);

		$_POST = array();

		$query = array();
		if ( $redirect ) {
			wp_parse_str( (string) wp_parse_url( $redirect, PHP_URL_QUERY ), $query );
		}

		return $query;
	}

	public function test_bulk_mark_completed_updates_orders() {
		wp_set_current_user( $this->admin_id );
		$order_a = self::factory()->order->create();
		$order_b = self::factory()->order->create();

		// A non-existent ID must be skipped without aborting the batch.
		// (Result counts in the redirect arrive with the Tier 1 branch.)
		$this->run_bulk( 'mark_completed', array( $order_a->get_id(), $order_b->get_id(), 999999 ) );

		$this->assertSame( 'completed', wc_get_order( $order_a->get_id() )->get_status() );
		$this->assertSame( 'completed', wc_get_order( $order_b->get_id() )->get_status() );
	}

	public function test_bulk_trash_soft_deletes_orders() {
		wp_set_current_user( $this->admin_id );
		$order = self::factory()->order->create();

		$this->run_bulk( 'trash', array( $order->get_id() ) );

		$this->assertSame( 'trash', wc_get_order( $order->get_id() )->get_status() );
	}

	public function test_bulk_action_rejected_without_valid_nonce() {
		wp_set_current_user( $this->admin_id );
		$order = self::factory()->order->create( array( 'status' => 'processing' ) );

		$this->run_bulk( 'mark_completed', array( $order->get_id() ), false );

		$this->assertSame( 'processing', wc_get_order( $order->get_id() )->get_status() );
	}

	public function test_bulk_actions_need_their_orders_permission() {
		wp_set_current_user( $this->admin_id );
		$order = self::factory()->order->create( array( 'status' => 'processing' ) );

		wp_set_current_user( $this->customer_id );
		$this->assert_refused( 'mark_completed', $order->get_id() );

		// A status change needs edit; moving to the trash needs delete.
		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
		$this->assert_refused( 'trash', $order->get_id() );
		$this->run_bulk( 'mark_completed', array( $order->get_id() ) );
		$this->assertSame( 'completed', wc_get_order( $order->get_id() )->get_status() );

		$this->sign_in_as_staff( 'orders.view', 'orders.delete' );
		$this->assert_refused( 'mark_processing', $order->get_id() );
		$this->run_bulk( 'trash', array( $order->get_id() ) );
		$this->assertSame( 'trash', wc_get_order( $order->get_id() )->get_status() );
	}

	/**
	 * Assert a bulk action ends with "Permission denied" and leaves the order as it was.
	 *
	 * @param string $action   Bulk action.
	 * @param int    $order_id Order ID.
	 * @return void
	 */
	private function assert_refused( $action, $order_id ) {
		$status = wc_get_order( $order_id )->get_status();

		try {
			$this->run_bulk( $action, array( $order_id ) );
			$this->fail( $action . ' was not refused.' );
		} catch ( \WPDieException $e ) {
			$this->assertStringContainsString( 'You do not have permission to perform this action.', $e->getMessage() );
		}

		$_POST = array();
		$this->assertSame( $status, wc_get_order( $order_id )->get_status() );
	}

	public function test_unknown_bulk_action_skips_everything() {
		wp_set_current_user( $this->admin_id );
		$order = self::factory()->order->create( array( 'status' => 'processing' ) );

		$this->run_bulk( 'mark_exploded', array( $order->get_id() ) );

		$this->assertSame( 'processing', wc_get_order( $order->get_id() )->get_status() );
	}
}
