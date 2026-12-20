<?php
/**
 * Order screen tests: staff see only the order controls they can use.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Order;

use PluginizeLab\StoreSuite\Test\StoreSuiteFixtures;
use WP_UnitTestCase;

/**
 * Renders the orders list and an order's details per permission.
 */
class OrderScreensPermissionsTest extends WP_UnitTestCase {

	use StoreSuiteFixtures;

	/**
	 * An order with a note.
	 *
	 * @var \WC_Order
	 */
	private $order;

	/**
	 * Add an order to list.
	 */
	public function set_up() {
		parent::set_up();
		$this->create_dashboard_page();

		$this->order = wc_create_order();
		$this->order->set_status( 'processing' );
		$this->order->save();
		$this->order->add_order_note( 'Packed.' );
	}

	/**
	 * Clear the query vars.
	 */
	public function tear_down() {
		$GLOBALS['wp']->query_vars = array();
		parent::tear_down();
	}

	/**
	 * The orders list as the current user sees it.
	 *
	 * @return string
	 */
	private function render_list() {
		ob_start();
		storesuite_get_template_part( 'orders/orders' );
		return ob_get_clean();
	}

	/**
	 * The order's details page as the current user sees it.
	 *
	 * @return string
	 */
	private function render_details() {
		set_query_var( 'order-details', $this->order->get_id() );
		ob_start();
		storesuite_get_template_part( 'orders/order-details' );
		return ob_get_clean();
	}

	public function test_view_only_staff_see_orders_without_controls() {
		$this->sign_in_as_staff( 'orders.view' );
		$edit_url = esc_url( storesuite_get_navigation_url( 'edit-order' ) . $this->order->get_id() );

		$list = $this->render_list();
		$this->assertStringContainsString( '#' . $this->order->get_order_number(), $list );
		$this->assertStringNotContainsString( esc_url( storesuite_get_navigation_url( 'add-new-order' ) ), $list, 'No Add Order.' );
		$this->assertStringNotContainsString( $edit_url, $list, 'No Edit.' );
		$this->assertStringNotContainsString( 'value="mark_completed"', $list, 'No status change.' );
		$this->assertStringNotContainsString( 'value="trash"', $list, 'No trash.' );
		$this->assertStringNotContainsString( 'bulk-action-selector-top', $list, 'No bulk menu without a bulk action.' );
		$this->assertStringNotContainsString( 'id="doaction"', $list, 'No Apply button.' );
		$this->assertStringNotContainsString( 'cb-select-all-orders', $list, 'Nothing to select rows for.' );
		$this->assertStringNotContainsString( 'name="bulk_order_ids[]"', $list, 'Nothing to select rows for.' );
		$this->assertStringContainsString( 'storesuite-column-manager-toggle', $list, 'The Columns menu needs no more than view.' );

		$details = $this->render_details();
		$this->assertStringContainsString( 'Packed.', $details );
		$this->assertStringNotContainsString( $edit_url, $details, 'No Edit Order.' );
		$this->assertStringNotContainsString( 'delete_note', $details, 'No note Delete.' );
		$this->assertStringNotContainsString( 'add_order_note', $details, 'No Add Note.' );
	}

	public function test_each_control_follows_its_own_action() {
		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
		$list = $this->render_list();
		$this->assertStringContainsString( esc_url( storesuite_get_navigation_url( 'edit-order' ) . $this->order->get_id() ), $list );
		$this->assertStringContainsString( 'value="mark_completed"', $list );
		$this->assertStringNotContainsString( 'value="trash"', $list );
		$this->assertStringContainsString( 'id="doaction"', $list );
		$this->assertStringContainsString( 'cb-select-all-orders', $list );
		$this->assertStringContainsString( 'name="bulk_order_ids[]"', $list );
		$details = $this->render_details();
		$this->assertStringContainsString( 'delete_note', $details );
		$this->assertStringContainsString( 'add_order_note', $details );

		$this->sign_in_as_staff( 'orders.view', 'orders.delete' );
		$list = $this->render_list();
		$this->assertStringContainsString( 'value="trash"', $list );
		$this->assertStringNotContainsString( 'value="mark_completed"', $list );

		$this->sign_in_as_staff( 'orders.view', 'orders.create' );
		$this->assertStringContainsString( esc_url( storesuite_get_navigation_url( 'add-new-order' ) ), $this->render_list() );
	}
}
