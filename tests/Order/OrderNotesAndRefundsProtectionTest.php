<?php
/**
 * Order note and refund protection tests (#342).
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Order;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Verifies that order-note deletion handlers only remove actual order notes and
 * that order bulk trash skips WC_Order_Refund objects.
 */
class OrderNotesAndRefundsProtectionTest extends StoreSuiteAjaxTestCase {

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

	public function test_delete_note_requests_refuse_non_order_note_comments_and_keep_them() {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Reviewed Kettle' );
		$product->set_regular_price( '45' );
		$product->save();

		$review_id = wp_insert_comment(
			array(
				'comment_post_ID'  => $product->get_id(),
				'comment_author'   => 'Reviewer',
				'comment_content'  => 'Great kettle!',
				'comment_type'     => 'review',
				'comment_approved' => 1,
			)
		);
		$reply_id  = wp_insert_comment(
			array(
				'comment_post_ID'  => $product->get_id(),
				'comment_parent'   => $review_id,
				'comment_author'   => 'Store Team',
				'comment_content'  => 'Thank you!',
				'comment_type'     => 'comment',
				'comment_approved' => 1,
			)
		);
		$post_id   = self::factory()->post->create( array( 'post_type' => 'post' ) );
		$blog_id   = wp_insert_comment(
			array(
				'comment_post_ID'  => $post_id,
				'comment_author'   => 'Reader',
				'comment_content'  => 'Nice post.',
				'comment_type'     => 'comment',
				'comment_approved' => 1,
			)
		);

		$this->sign_in_as_staff( 'orders.view', 'orders.create', 'orders.edit', 'orders.delete' );

		foreach ( array( $review_id, $reply_id, $blog_id ) as $comment_id ) {
			$wc_response = $this->do_ajax(
				'woocommerce_delete_order_note',
				array( 'note_id' => $comment_id ),
				'delete-order-note'
			);
			$this->assertFalse( $wc_response['success'] ?? true, "WC delete-note allowed comment {$comment_id}" );
			$this->assertNotNull( get_comment( $comment_id ), "Comment {$comment_id} was deleted via WC delete-note" );

			$ss_response = $this->do_ajax(
				'storesuite_delete_order_note',
				array( 'note_id' => $comment_id ),
				'_storesuite_delete_nonce_',
				'storesuite_delete_order_note_nonce'
			);
			$this->assertFalse( $ss_response['success'], "StoreSuite delete-note allowed comment {$comment_id}" );
			$this->assertNotNull( get_comment( $comment_id ), "Comment {$comment_id} was deleted via StoreSuite delete-note" );
		}
	}

	public function test_deleting_real_order_notes_still_works_for_staff_and_owners() {
		$draft = new \WC_Order();
		$draft->set_status( 'auto-draft' );
		$draft->save();
		$draft_note_id = $draft->add_order_note( 'Draft note' );

		$saved = wc_create_order();
		$saved->set_status( 'processing' );
		$saved->save();
		$saved_wc_note_id = $saved->add_order_note( 'Saved note 1' );
		$saved_ss_note_id = $saved->add_order_note( 'Saved note 2' );
		$owner_note_id    = $saved->add_order_note( 'Owner note' );

		// Draft note with Orders create via WooCommerce's endpoint (returns empty body on success).
		$this->sign_in_as_staff( 'orders.view', 'orders.create' );
		$_POST = array(
			'security' => wp_create_nonce( 'delete-order-note' ),
			'note_id'  => $draft_note_id,
		);
		$this->_last_response = '';
		try {
			$this->_handleAjax( 'woocommerce_delete_order_note' );
		} catch ( \WPAjaxDieStopException $e ) {
			$this->assertSame( '', $e->getMessage() );
		}
		$this->assertNull( get_comment( $draft_note_id ) );

		// Saved order notes with Orders edit.
		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
		$_POST = array(
			'security' => wp_create_nonce( 'delete-order-note' ),
			'note_id'  => $saved_wc_note_id,
		);
		$this->_last_response = '';
		try {
			$this->_handleAjax( 'woocommerce_delete_order_note' );
		} catch ( \WPAjaxDieStopException $e ) {
			$this->assertSame( '', $e->getMessage() );
		}
		$this->assertNull( get_comment( $saved_wc_note_id ) );

		$ss_deleted = $this->do_ajax(
			'storesuite_delete_order_note',
			array( 'note_id' => $saved_ss_note_id ),
			'_storesuite_delete_nonce_',
			'storesuite_delete_order_note_nonce'
		);
		$this->assertTrue( $ss_deleted['success'], wp_json_encode( $ss_deleted ) );
		$this->assertNull( get_comment( $saved_ss_note_id ) );

		// Store owner keeps full ability.
		wp_set_current_user( $this->shop_manager_id );
		$_POST = array(
			'security' => wp_create_nonce( 'delete-order-note' ),
			'note_id'  => $owner_note_id,
		);
		$this->_last_response = '';
		try {
			$this->_handleAjax( 'woocommerce_delete_order_note' );
		} catch ( \WPAjaxDieStopException $e ) {
			$this->assertSame( '', $e->getMessage() );
		}
		$this->assertNull( get_comment( $owner_note_id ) );
	}

	public function test_bulk_trash_skips_refunds_and_trashes_real_orders() {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Wool Scarf' );
		$product->set_regular_price( '35' );
		$product->save();

		$parent_order = wc_create_order();
		$parent_order->add_product( $product, 1 );
		$parent_order->calculate_totals();
		$parent_order->set_status( 'processing' );
		$parent_order->save();

		$refund = wc_create_refund(
			array(
				'order_id' => $parent_order->get_id(),
				'amount'   => '10',
				'reason'   => 'Partial refund',
			)
		);
		$this->assertNotWPError( $refund );
		$refund_id = $refund->get_id();

		$trashable_order = wc_create_order();
		$trashable_order->set_status( 'cancelled' );
		$trashable_order->save();

		$deleted_events = array();
		$track_deleted  = static function ( $id ) use ( &$deleted_events ) {
			$deleted_events[] = (int) $id;
		};
		add_action( 'storesuite_order_deleted', $track_deleted );

		$this->sign_in_as_staff( 'orders.view', 'orders.delete' );

		$_POST = array(
			'storesuite_bulk_action_nonce' => wp_create_nonce( 'storesuite_order_bulk_action' ),
			'action'                       => 'trash',
			'bulk_order_ids'               => array( $refund_id, $trashable_order->get_id() ),
		);
		$_REQUEST                  = $_POST;
		$_SERVER['REQUEST_METHOD'] = 'POST';

		try {
			$this->capture_redirect(
				static function () {
					do_action( 'template_redirect' );
				}
			);
		} finally {
			remove_action( 'storesuite_order_deleted', $track_deleted );
		}

		$this->assertInstanceOf( \WC_Order_Refund::class, wc_get_order( $refund_id ), 'Refund must not be deleted by bulk order trash.' );
		$this->assertCount( 1, wc_get_order( $parent_order->get_id() )->get_refunds() );
		$this->assertSame( 'trash', wc_get_order( $trashable_order->get_id() )->get_status() );
		$this->assertSame( array( $trashable_order->get_id() ), $deleted_events );
	}
}
