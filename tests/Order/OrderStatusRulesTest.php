<?php
/**
 * Order status validation and permission tests (#340).
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Order;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Verifies that order status changes accept only registered WooCommerce order
 * statuses and that setting an order to Refunded requires Orders refund on
 * both the order form and the bulk action.
 */
class OrderStatusRulesTest extends StoreSuiteAjaxTestCase {

	/**
	 * Create the Employee Manager tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Register Employee Manager capability grants and dashboard page.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
		$this->create_dashboard_page();
		$this->create_storesuite_users();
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
	 * Create a saved processing order with a line item so WooCommerce's full
	 * refund hook would create a refund record if triggered.
	 *
	 * @return \WC_Order
	 */
	private function create_paid_order() {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Ceramic Plate' );
		$product->set_regular_price( '30' );
		$product->save();

		$order = wc_create_order();
		$order->add_product( $product, 1 );
		$order->set_billing_email( 'buyer@example.org' );
		$order->calculate_totals();
		$order->set_status( 'processing' );
		$order->save();

		return $order;
	}

	/**
	 * Dispatch the order bulk action form handler on template_redirect.
	 *
	 * @param string $action    Bulk action value, e.g. 'mark_refunded'.
	 * @param int[]  $order_ids Order IDs.
	 * @return array{redirect:?string,forbidden:bool}
	 */
	private function submit_bulk_action( $action, array $order_ids ) {
		$_POST = array(
			'storesuite_bulk_action_nonce' => wp_create_nonce( 'storesuite_order_bulk_action' ),
			'action'                       => $action,
			'bulk_order_ids'               => $order_ids,
		);
		$_REQUEST                  = $_POST;
		$_SERVER['REQUEST_METHOD'] = 'POST';

		$buffers = ob_get_level();
		ob_start();
		try {
			$redirect = $this->capture_redirect(
				static function () {
					do_action( 'template_redirect' );
				}
			);
			return array(
				'redirect'  => $redirect,
				'forbidden' => false,
			);
		} catch ( \WPDieException $e ) {
			return array(
				'redirect'  => null,
				'forbidden' => false !== strpos( $e->getMessage(), 'You do not have permission to perform this action.' ),
			);
		} finally {
			while ( ob_get_level() > $buffers ) {
				ob_end_clean();
			}
		}
	}

	public function test_unregistered_and_internal_statuses_are_refused_for_staff_and_owners() {
		$order = $this->create_paid_order();

		$actors = array(
			'staff' => function () {
				$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
			},
			'owner' => function () {
				wp_set_current_user( $this->shop_manager_id );
			},
		);

		foreach ( $actors as $actor_label => $sign_in ) {
			$sign_in();

			foreach ( array( 'trash', 'wc-trash', 'auto-draft', 'wc-auto-draft', 'draft', 'bogus-status', '' ) as $bad_status ) {
				$response = $this->do_ajax(
					'storesuite_create_order',
					array(
						'order_id'          => $order->get_id(),
						'order_status'      => $bad_status,
						'_billing_city'     => 'Tampered City',
						'context'           => 'edit',
					),
					'order-item'
				);

				$this->assertFalse( $response['success'], "Form accepted '{$bad_status}' for {$actor_label}" );
				$reloaded = wc_get_order( $order->get_id() );
				$this->assertSame( 'processing', $reloaded->get_status(), "Order status changed to '{$reloaded->get_status()}' for '{$bad_status}'" );
				$this->assertNotSame( 'Tampered City', $reloaded->get_billing_city(), 'Refused status save must not persist other fields.' );
			}

			foreach ( array( 'mark_trash', 'mark_auto-draft', 'mark_bogus-status' ) as $bad_bulk ) {
				$this->submit_bulk_action( $bad_bulk, array( $order->get_id() ) );
				$this->assertSame( 'processing', wc_get_order( $order->get_id() )->get_status() );
			}
		}
	}

	public function test_edit_only_staff_cannot_set_refunded_on_form_or_in_bulk() {
		$order       = $this->create_paid_order();
		$emails_sent = 0;
		$count_mail  = static function ( $args ) use ( &$emails_sent ) {
			++$emails_sent;
			return $args;
		};
		add_filter( 'wp_mail', $count_mail );

		try {
			$this->sign_in_as_staff( 'orders.view', 'orders.edit' );

			foreach ( array( 'wc-refunded', 'refunded' ) as $refund_status ) {
				$form = $this->do_ajax(
					'storesuite_create_order',
					array(
						'order_id'     => $order->get_id(),
						'order_status' => $refund_status,
						'context'      => 'edit',
					),
					'order-item'
				);

				$this->assertFalse( $form['success'] );
				$this->assertSame( 'storesuite_forbidden', $form['data']['code'] ?? '' );
				$this->assertSame( 'processing', wc_get_order( $order->get_id() )->get_status() );
				$this->assertCount( 0, wc_get_order( $order->get_id() )->get_refunds() );
			}

			$bulk = $this->submit_bulk_action( 'mark_refunded', array( $order->get_id() ) );
			$this->assertTrue( $bulk['forbidden'], 'Bulk mark_refunded must refuse edit-only staff.' );
			$this->assertSame( 'processing', wc_get_order( $order->get_id() )->get_status() );
			$this->assertCount( 0, wc_get_order( $order->get_id() )->get_refunds() );
			$this->assertSame( 0, $emails_sent, 'No refund email may be sent when setting Refunded is refused.' );
		} finally {
			remove_filter( 'wp_mail', $count_mail );
		}
	}

	public function test_staff_with_orders_refund_and_owners_can_set_refunded_on_form_and_in_bulk() {
		$form_order = $this->create_paid_order();
		$bulk_order = $this->create_paid_order();

		$this->sign_in_as_staff( 'orders.view', 'orders.edit', 'orders.refund' );

		$form = $this->do_ajax(
			'storesuite_create_order',
			array(
				'order_id'     => $form_order->get_id(),
				'order_status' => 'wc-refunded',
				'context'      => 'edit',
			),
			'order-item'
		);
		$this->assertTrue( $form['success'], wp_json_encode( $form ) );
		$this->assertSame( 'refunded', wc_get_order( $form_order->get_id() )->get_status() );

		$bulk = $this->submit_bulk_action( 'mark_refunded', array( $bulk_order->get_id() ) );
		$this->assertFalse( $bulk['forbidden'] );
		$this->assertSame( 'refunded', wc_get_order( $bulk_order->get_id() )->get_status() );

		$owner_order = $this->create_paid_order();
		wp_set_current_user( $this->shop_manager_id );
		$owner_bulk = $this->submit_bulk_action( 'mark_refunded', array( $owner_order->get_id() ) );
		$this->assertFalse( $owner_bulk['forbidden'] );
		$this->assertSame( 'refunded', wc_get_order( $owner_order->get_id() )->get_status() );
	}

	public function test_custom_registered_order_statuses_work_on_form_and_in_bulk() {
		register_post_status(
			'wc-packed',
			array(
				'label'                     => 'Packed',
				'public'                    => true,
				'show_in_admin_status_list' => true,
			)
		);
		$register_custom = static function ( array $statuses ) {
			$statuses['wc-packed'] = 'Packed';
			return $statuses;
		};
		add_filter( 'wc_order_statuses', $register_custom );

		try {
			$form_order = $this->create_paid_order();
			$bulk_order = $this->create_paid_order();

			$this->sign_in_as_staff( 'orders.view', 'orders.edit' );

			$form = $this->do_ajax(
				'storesuite_create_order',
				array(
					'order_id'     => $form_order->get_id(),
					'order_status' => 'wc-packed',
					'context'      => 'edit',
				),
				'order-item'
			);
			$this->assertTrue( $form['success'], wp_json_encode( $form ) );
			$this->assertSame( 'packed', wc_get_order( $form_order->get_id() )->get_status() );

			$bulk = $this->submit_bulk_action( 'mark_packed', array( $bulk_order->get_id() ) );
			$this->assertFalse( $bulk['forbidden'] );
			$this->assertSame( 'packed', wc_get_order( $bulk_order->get_id() )->get_status() );
		} finally {
			remove_filter( 'wc_order_statuses', $register_custom );
		}
	}
}
