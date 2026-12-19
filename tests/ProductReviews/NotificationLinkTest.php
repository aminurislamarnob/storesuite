<?php
/**
 * Product Reviews tests: the bell's "New review" link.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Cache;
use PluginizeLab\StoreSuite\Notification\NotificationManager;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * With the module active, a "New review" notification opens the review on
 * the dashboard reviews page for users who hold Reviews view; otherwise it
 * keeps the public comment link. The module is not active in the test
 * install, so "active" means booting it the way the module manager does.
 */
class NotificationLinkTest extends StoreSuiteTestCase {

	/**
	 * Product the reviews are on.
	 *
	 * @var \WC_Product
	 */
	private $product;

	/**
	 * A pending review.
	 *
	 * @var int
	 */
	private $review;

	/**
	 * A dashboard page, a product and a review waiting for approval.
	 */
	public function set_up() {
		parent::set_up();

		$this->create_dashboard_page();
		$this->product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) );
		$this->review  = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->product->get_id(),
				'comment_type'     => 'review',
				'comment_approved' => '0',
				'comment_author'   => 'Ann',
			)
		);
	}

	/**
	 * Switch the module on for this request.
	 *
	 * @return void
	 */
	private function activate_module() {
		( require STORESUITE_DIR . '/modules/product-reviews/module.php' )->boot();
	}

	/**
	 * The dashboard address that opens a review in the panel.
	 *
	 * @param int $review_id Comment ID.
	 * @return string
	 */
	private function dashboard_link( $review_id ) {
		return home_url( '/storesuite-dashboard/reviews/?review=' . $review_id );
	}

	/**
	 * A notification as the current user's bell shows it.
	 *
	 * Staff never receive notification rows (only store owners do), so this
	 * builds the row the table would hold and formats it the way the bell
	 * and the notifications page do.
	 *
	 * @param string $type      Event type.
	 * @param int    $object_id Related object ID.
	 * @return array
	 */
	private function notification( $type, $object_id ) {
		return ( new NotificationManager() )->format(
			(object) array(
				'id'         => 1,
				'user_id'    => get_current_user_id(),
				'type'       => $type,
				'object_id'  => $object_id,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'seen_at'    => null,
			)
		);
	}

	public function test_store_owners_open_the_review_on_the_dashboard() {
		$this->activate_module();
		wp_set_current_user( $this->shop_manager_id );
		Cache::delete( NotificationManager::RECIPIENTS_CACHE_KEY );
		$manager = new NotificationManager();
		$manager->insert( 'product_review', $this->review );

		$recent = $manager->get_recent( $this->shop_manager_id );

		$this->assertCount( 1, $recent );
		$this->assertSame( 'New review', $recent[0]['title'] );
		$this->assertSame( 'Ann left a review on "Blue Hoodie".', $recent[0]['message'] );
		$this->assertSame( $this->dashboard_link( $this->review ), $recent[0]['url'] );
	}

	public function test_staff_with_reviews_view_open_the_review_on_the_dashboard() {
		$this->activate_module();
		$this->sign_in_as_staff( 'reviews.view' );

		$this->assertSame( $this->dashboard_link( $this->review ), $this->notification( 'product_review', $this->review )['url'] );
	}

	public function test_staff_without_reviews_view_keep_the_public_link() {
		$this->activate_module();
		$this->sign_in_as_staff( 'products.view', 'reviews.reply' );

		$this->assertSame( get_comment_link( $this->review ), $this->notification( 'product_review', $this->review )['url'] );
	}

	public function test_staff_refused_reviews_view_keep_the_public_link() {
		$this->activate_module();
		$this->sign_in_as_staff( 'reviews.view' );
		add_filter(
			'storesuite_user_can',
			static function ( $allowed, $area ) {
				return 'reviews' === $area ? false : $allowed;
			},
			10,
			2
		);

		$this->assertSame(
			get_comment_link( $this->review ),
			$this->notification( 'product_review', $this->review )['url'],
			'Staff refused Reviews view (e.g. suspended) keep the public link.'
		);
	}

	public function test_a_review_that_no_longer_exists_keeps_its_message_and_has_no_link() {
		$this->activate_module();
		wp_set_current_user( $this->shop_manager_id );
		wp_delete_comment( $this->review, true );

		$notification = $this->notification( 'product_review', $this->review );

		$this->assertSame( 'New review', $notification['title'] );
		$this->assertSame( 'A product review was submitted (review no longer exists).', $notification['message'] );
		$this->assertSame( '', $notification['url'] );
	}

	public function test_with_the_module_off_store_owners_keep_the_public_link() {
		wp_set_current_user( $this->shop_manager_id );

		$this->assertSame( get_comment_link( $this->review ), $this->notification( 'product_review', $this->review )['url'] );
	}

	public function test_with_the_module_off_staff_with_reviews_view_keep_the_public_link() {
		$this->sign_in_as_staff( 'reviews.view' );

		$this->assertSame( get_comment_link( $this->review ), $this->notification( 'product_review', $this->review )['url'] );
	}

	public function test_a_comment_the_reviews_page_cannot_open_keeps_the_public_link() {
		$this->activate_module();
		wp_set_current_user( $this->shop_manager_id );
		$comment = self::factory()->comment->create(
			array(
				'comment_post_ID' => $this->product->get_id(),
				'comment_type'    => 'comment',
			)
		);

		$this->assertSame( get_comment_link( $comment ), $this->notification( 'product_review', $comment )['url'] );
	}

	public function test_without_a_dashboard_page_the_public_link_stays() {
		$this->activate_module();
		wp_set_current_user( $this->shop_manager_id );
		$this->set_storesuite_option( 'storesuite_dashboard_page_id', 0 );

		$this->assertSame( get_comment_link( $this->review ), $this->notification( 'product_review', $this->review )['url'] );
	}

	public function test_other_notifications_are_unchanged() {
		$this->activate_module();
		wp_set_current_user( $this->shop_manager_id );
		$order = wc_create_order();

		$order_notification = $this->notification( 'new_order', $order->get_id() );
		$this->assertSame( 'New order', $order_notification['title'] );
		$this->assertSame( home_url( '/storesuite-dashboard/order-details/' . $order->get_id() ), $order_notification['url'] );

		$customer_notification = $this->notification( 'new_customer', $this->customer_id );
		$this->assertSame( 'New customer', $customer_notification['title'] );
		$this->assertSame( '', $customer_notification['url'] );

		$this->assertSame( '', $this->notification( 'something_else', $this->review )['url'], 'An unknown type with a review ID is left alone.' );
	}
}
