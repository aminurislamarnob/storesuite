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
		$GLOBALS['wp_scripts']     = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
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

	/**
	 * The actions beside the Orders page title, where small screens show them.
	 *
	 * @return string
	 */
	private function render_title_actions() {
		$GLOBALS['wp']->query_vars['orders'] = '';
		ob_start();
		do_action( 'storesuite_dashboard_title_after' );
		return ob_get_clean();
	}

	public function test_the_export_button_and_dialog_need_export() {
		$this->sign_in_as_staff( 'orders.view', 'orders.create', 'orders.edit', 'orders.delete', 'orders.refund' );
		$this->assertStringNotContainsString( 'storesuite-order-export-modal', $this->render_list() );
		$this->assertStringContainsString( 'storesuite-title-action', $this->render_title_actions() );
		$this->assertStringNotContainsString( 'storesuite-order-export-modal', $this->render_title_actions() );

		$this->sign_in_as_staff( 'orders.view', 'orders.export' );
		$list = $this->render_list();
		$this->assertStringContainsString( 'aria-controls="storesuite-order-export-modal"', $list );
		$this->assertStringContainsString( 'aria-controls="storesuite-order-export-modal"', $this->render_title_actions() );

		$dialog = substr( $list, strpos( $list, 'id="storesuite-order-export-modal"' ) );
		$this->assertMatchesRegularExpression( '#<select name="export_statuses\[\]"[^>]* multiple#', $dialog );
		foreach ( wc_get_order_statuses() as $status => $label ) {
			$this->assertStringContainsString( '<option value="' . substr( $status, 3 ) . '">' . esc_html( $label ) . '</option>', $dialog );
		}
		$this->assertMatchesRegularExpression( '#<input type="date" name="date_from"#', $dialog );
		$this->assertMatchesRegularExpression( '#<input type="date" name="date_to"#', $dialog );
		$this->assertStringContainsString( '<progress', $dialog );
	}

	public function test_the_bulk_export_needs_export_and_is_enough_to_select_orders() {
		$this->sign_in_as_staff( 'orders.view', 'orders.create', 'orders.edit', 'orders.delete', 'orders.refund' );
		$this->assertStringNotContainsString( '<option value="export"', $this->render_list() );

		$this->sign_in_as_staff( 'orders.view', 'orders.export' );
		$list = $this->render_list();
		$this->assertSame( 1, preg_match( '#<select name="action" id="bulk-action-selector-top".*?</select>#s', $list, $menu ) );
		preg_match_all( '#<option value="([^"]+)"[^>]*>([^<]+)</option>#', $menu[0], $options );
		$this->assertSame( array( '-1', 'export' ), $options[1] );
		$this->assertSame( 'Export', $options[2][1] );
		$this->assertStringContainsString( 'id="doaction"', $list );
		$this->assertStringContainsString( 'cb-select-all-orders', $list );
		$this->assertStringContainsString( 'name="bulk_order_ids[]" value="' . $this->order->get_id() . '"', $list );
	}

	public function test_the_bulk_export_answers_without_ticked_orders_and_the_other_bulk_actions_do_not() {
		$this->sign_in_as_staff( 'orders.view', 'orders.edit', 'orders.export' );

		preg_match_all( '#<option value="([^"]+)" data-allows-empty-selection>#', $this->render_list(), $options );

		$this->assertSame( array( 'export' ), $options[1] );
	}

	public function test_the_export_dialog_can_say_how_many_orders_are_selected_and_how_to_export_all() {
		$this->sign_in_as_staff( 'orders.view', 'orders.export' );

		$this->assertSame( 1, preg_match( '#<div class="storesuite-export-bulk-notice" hidden>(.*?)</div>#s', $this->render_list(), $notice ) );
		$this->assertSame( 'Selected orders to export: . The order statuses and dates below do not apply to them. To export all orders, clear your selection.', trim( wp_strip_all_tags( $notice[1] ) ) );
		$this->assertStringContainsString( '<span class="storesuite-export-selected-count"></span>', $notice[1] );
		$this->assertMatchesRegularExpression( '#<button type="button" class="[^"]*storesuite-export-clear-selection[^"]*">#', $notice[1] );
	}

	public function test_the_export_dialog_offers_every_column_of_the_file() {
		add_filter(
			'storesuite_order_export_default_columns',
			static function ( $columns ) {
				$columns['courier'] = 'Courier & van';
				return $columns;
			}
		);

		$this->sign_in_as_staff( 'orders.view', 'orders.export' );
		$list = $this->render_list();

		$this->assertSame( 1, preg_match( '#<select name="export_columns\[\]"[^>]* multiple[^>]*>(.*?)</select>#s', $list, $select ) );
		preg_match_all( '#<option value="([^"]+)">([^<]+)</option>#', $select[1], $options );
		$this->assertCount( 41, $options[1] );
		$this->assertSame( array( 'order_id', 'order_number', 'status' ), array_slice( $options[1], 0, 3 ) );
		$this->assertSame( array( 'created_via', 'courier' ), array_slice( $options[1], -2 ) );
		$this->assertSame( array( 'Order ID', 'Courier &amp; van' ), array( $options[2][0], $options[2][40] ) );
		$this->assertStringNotContainsString( ' selected', $select[1], 'Nothing is chosen at first, which exports every column.' );
	}

	public function test_the_export_script_loads_on_the_orders_list_for_staff_with_export() {
		$this->go_to( get_permalink( storesuite_get_option_by_key( 'storesuite_dashboard_page_id' ) ) );
		$this->assertTrue( storesuite_is_dashboard_page( true ) );
		$loads = function ( $endpoint ) {
			$GLOBALS['wp_scripts']     = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$GLOBALS['wp']->query_vars = array( $endpoint => '' );
			pluginizelab_storesuite()->scripts->register_all_scripts();
			pluginizelab_storesuite()->scripts->enqueue_front_scripts();
			$config = wp_scripts()->get_data( 'storesuite_order_export_script', 'data' );

			return wp_script_is( 'storesuite_order_export_script', 'enqueued' )
				&& false !== strpos( (string) $config, wp_create_nonce( 'storesuite_order_export' ) );
		};

		$this->sign_in_as_staff( 'orders.view', 'orders.create', 'orders.export' );
		$this->assertTrue( $loads( 'orders' ) );
		$this->assertStringContainsString( 'Choose at least one order to export.', wp_scripts()->get_data( 'storesuite_order_export_script', 'data' ) );
		$this->assertFalse( $loads( 'add-new-order' ) );

		$this->sign_in_as_staff( 'orders.view', 'orders.create' );
		$this->assertFalse( $loads( 'orders' ) );
	}
}
