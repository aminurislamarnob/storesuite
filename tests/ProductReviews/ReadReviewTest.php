<?php
/**
 * Product Reviews REST tests: reading one review with its replies.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Modules\ProductReviews\RestController;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;
use WC_Comments;
use WP_REST_Request;

/**
 * Tests for GET storesuite/v1/reviews/{id}, dispatched through a real REST
 * server. The module is not active in the test install, so each test
 * registers its routes on rest_api_init the way Module::boot() does.
 */
class ReadReviewTest extends StoreSuiteTestCase {

	/**
	 * Fresh REST server with the reviews routes; signed in as a store owner.
	 */
	public function set_up() {
		parent::set_up();

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		add_action(
			'rest_api_init',
			static function () {
				( new RestController() )->register_routes();
			}
		);

		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * GET one review through the real REST server.
	 *
	 * @param int $id Comment ID.
	 * @return \WP_REST_Response
	 */
	private function read( $id ) {
		return rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/storesuite/v1/reviews/' . $id ) );
	}

	/**
	 * Add a comment to a post: by default an approved review by a guest.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $args    Comment fields.
	 * @return int Comment ID.
	 */
	private function add_comment( $post_id, array $args = array() ) {
		return self::factory()->comment->create(
			array_merge(
				array(
					'comment_post_ID'      => $post_id,
					'comment_type'         => 'review',
					'comment_approved'     => '1',
					'comment_author'       => 'Ann',
					'comment_author_email' => 'ann@example.com',
					'comment_content'      => 'Lovely.',
				),
				$args
			)
		);
	}

	/**
	 * Add a review with a star rating to a product.
	 *
	 * @param \WC_Product $product Product.
	 * @param int         $rating  Stars, 1 to 5.
	 * @param array       $args    Comment fields.
	 * @return int Comment ID.
	 */
	private function add_review( $product, $rating = 5, array $args = array() ) {
		$id = $this->add_comment( $product->get_id(), $args );
		update_comment_meta( $id, 'rating', $rating );
		WC_Comments::clear_transients( $product->get_id() );

		return $id;
	}

	public function test_reads_the_whole_review() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) );
		$long    = trim( str_repeat( 'Warm and soft. ', 30 ) );
		$text    = $long . "\n\nTom &amp; Jerry <b>loved</b> it.";
		$review  = $this->add_review(
			$product,
			4,
			array(
				'comment_author'   => 'Ann Lee',
				'comment_content'  => $text,
				'comment_date'     => '2026-03-04 09:30:00',
				'comment_date_gmt' => '2026-03-04 09:30:00',
				'comment_approved' => '0',
			)
		);
		update_comment_meta( $review, 'verified', 1 );

		$response = $this->read( $review );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $review, $data['id'] );
		$this->assertSame( 'Ann Lee', $data['author'] );
		$this->assertSame( $long . "\n\nTom & Jerry loved it.", $data['content'], 'The whole text, as plain text with its line breaks.' );
		$this->assertSame( 4, $data['rating'] );
		$this->assertSame( 'pending', $data['status'] );
		$this->assertTrue( $data['verified'] );
		$this->assertSame( '2026-03-04T09:30:00+00:00', $data['date_gmt'] );
		$this->assertSame( date_i18n( get_option( 'date_format' ), strtotime( '2026-03-04 09:30:00' ) ), $data['date'] );
		$this->assertSame(
			array(
				'id'   => $product->get_id(),
				'name' => 'Blue Hoodie',
				'url'  => storesuite_get_navigation_url( 'edit-product' ) . $product->get_id(),
			),
			$data['product']
		);
		$this->assertSame( array(), $data['replies'] );
	}

	public function test_lists_every_reply_in_the_thread_oldest_first() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product );
		$other   = $this->add_review( $product );

		$second = $this->add_comment(
			$product->get_id(),
			array(
				'comment_parent'   => $review,
				'comment_type'     => 'comment',
				'comment_author'   => 'Bo',
				'comment_content'  => 'Thanks <i>Ann</i> &amp; all!',
				'comment_date'     => '2026-03-06 08:00:00',
				'comment_date_gmt' => '2026-03-06 08:00:00',
				'comment_approved' => '0',
			)
		);
		$first  = $this->add_comment(
			$product->get_id(),
			array(
				'comment_parent'   => $review,
				'comment_date_gmt' => '2026-03-05 08:00:00',
			)
		);
		$nested = $this->add_comment(
			$product->get_id(),
			array(
				'comment_parent'   => $first,
				'comment_type'     => 'comment',
				'comment_date_gmt' => '2026-03-07 08:00:00',
			)
		);
		$spam   = $this->add_comment(
			$product->get_id(),
			array(
				'comment_parent'   => $review,
				'comment_date_gmt' => '2026-03-08 08:00:00',
				'comment_approved' => 'spam',
			)
		);
		$trash  = $this->add_comment(
			$product->get_id(),
			array(
				'comment_parent'   => $review,
				'comment_date_gmt' => '2026-03-09 08:00:00',
				'comment_approved' => 'trash',
			)
		);
		$this->add_comment( $product->get_id(), array( 'comment_parent' => $other ) );

		$replies = $this->read( $review )->get_data()['replies'];

		$this->assertSame( array( $first, $second, $nested, $spam, $trash ), array_column( $replies, 'id' ), 'Replies to replies are in the thread; replies to other reviews are not.' );
		$this->assertSame( array( 'approved', 'pending', 'approved', 'spam', 'trash' ), array_column( $replies, 'status' ) );
		$this->assertSame( array( $review, $review, $first, $review, $review ), array_column( $replies, 'parent' ) );

		$this->assertSame( 'Bo', $replies[1]['author'] );
		$this->assertSame( 'Thanks Ann & all!', $replies[1]['content'] );
		$this->assertSame( '2026-03-06T08:00:00+00:00', $replies[1]['date_gmt'] );
		$this->assertSame( date_i18n( get_option( 'date_format' ), strtotime( '2026-03-06 08:00:00' ) ), $replies[1]['date'] );
	}

	public function test_marks_replies_by_dashboard_users_as_store_replies() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product );

		$staff_id = self::factory()->user->create( array( 'role' => '' ) );
		get_user_by( 'id', $staff_id )->add_cap( 'storesuite_access_dashboard' );

		$by = function ( $user_id, $minute ) use ( $product, $review ) {
			return $this->add_comment(
				$product->get_id(),
				array(
					'comment_parent'   => $review,
					'comment_type'     => 'comment',
					'user_id'          => $user_id,
					'comment_date_gmt' => '2026-03-05 08:0' . $minute . ':00',
				)
			);
		};
		$by( $this->shop_manager_id, 1 );
		$by( $staff_id, 2 );
		$by( $this->admin_id, 3 );
		$by( $this->customer_id, 4 );
		$by( 0, 5 );

		$replies = $this->read( $review )->get_data()['replies'];

		$this->assertSame(
			array( true, true, true, false, false ),
			array_column( $replies, 'is_store_reply' ),
			'Store owners and staff with dashboard access write store replies; customers and guests write customer replies.'
		);
	}

	public function test_reads_a_review_in_any_status() {
		$product = self::factory()->product->create();

		foreach ( array(
			'0'     => 'pending',
			'1'     => 'approved',
			'spam'  => 'spam',
			'trash' => 'trash',
		) as $approved => $status ) {
			$review   = $this->add_review( $product, 3, array( 'comment_approved' => (string) $approved ) );
			$response = $this->read( $review );

			$this->assertSame( 200, $response->get_status(), $status );
			$this->assertSame( $status, $response->get_data()['status'] );
		}
	}

	public function test_anything_but_a_product_review_is_not_found() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product );
		$post_id = self::factory()->post->create();

		$cases = array(
			'no such comment'               => 999999,
			'a reply'                       => $this->add_comment( $product->get_id(), array( 'comment_parent' => $review ) ),
			'a plain comment on a product'  => $this->add_comment( $product->get_id(), array( 'comment_type' => 'comment' ) ),
			'a review-type comment on post' => $this->add_comment( $post_id ),
		);

		foreach ( $cases as $label => $id ) {
			$response = $this->read( $id );

			$this->assertSame( 404, $response->get_status(), $label );
			$this->assertSame( 'storesuite_review_not_found', $response->as_error()->get_error_code(), $label );
			$this->assertNotEmpty( $response->as_error()->get_error_message(), $label );
		}
	}

	public function test_reading_a_review_needs_reviews_view() {
		$review = $this->add_review( self::factory()->product->create() );

		wp_set_current_user( 0 );
		$response = $this->read( $review );
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'reviews.moderate', 'reviews.reply' );
		$response = $this->read( $review );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'reviews.view' );
		$this->assertSame( 200, $this->read( $review )->get_status() );
	}

	public function test_the_product_links_to_the_dashboard_only_for_users_who_may_edit_products() {
		$review = $this->add_review( self::factory()->product->create() );

		$this->sign_in_as_staff( 'reviews.view', 'products.view' );

		$this->assertSame( '', $this->read( $review )->get_data()['product']['url'] );
	}
}
