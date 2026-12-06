<?php
/**
 * Product Reviews REST tests: deleting a review permanently.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Modules\ProductReviews\RestController;
use PluginizeLab\StoreSuite\Modules\ProductReviews\ReviewRepository;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;
use WC_Comments;
use WP_REST_Request;

/**
 * Tests for DELETE storesuite/v1/reviews/{id}, dispatched through a real
 * REST server. The module is not active in the test install, so each test
 * registers its routes and cache busting the way Module::boot() does.
 */
class DeleteReviewTest extends StoreSuiteTestCase {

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
		ReviewRepository::register_cache_busting();
		ReviewRepository::clear_cache();

		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * DELETE one review through the real REST server.
	 *
	 * @param int $id Comment ID.
	 * @return \WP_REST_Response
	 */
	private function delete( $id ) {
		return rest_get_server()->dispatch( new WP_REST_Request( 'DELETE', '/storesuite/v1/reviews/' . $id ) );
	}

	/**
	 * Add a review with a star rating to a product.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $status  comment_approved: '0', '1', 'spam' or 'trash'.
	 * @param array       $args    Other comment fields.
	 * @return int Comment ID.
	 */
	private function add_review( $product, $status, array $args = array() ) {
		$id = self::factory()->comment->create(
			array_merge(
				array(
					'comment_post_ID'      => $product->get_id(),
					'comment_type'         => 'review',
					'comment_approved'     => $status,
					'comment_author'       => 'Ann',
					'comment_author_email' => 'ann@example.com',
					'comment_content'      => 'Lovely.',
				),
				$args
			)
		);
		update_comment_meta( $id, 'rating', 4 );
		WC_Comments::clear_transients( $product->get_id() );

		return $id;
	}

	/**
	 * @return array
	 */
	public function provide_deletable_statuses() {
		return array(
			'spam'  => array( 'spam' ),
			'trash' => array( 'trash' ),
		);
	}

	/**
	 * @dataProvider provide_deletable_statuses
	 *
	 * @param string $status spam or trash.
	 */
	public function test_a_review_in_spam_or_trash_is_deleted_for_good( $status ) {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product, $status );
		$kept    = $this->add_review( $product, '1' );

		$response = $this->delete( $review );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( get_comment( $review ), 'The review is gone, not moved to the trash.' );
		$this->assertSame( $review, $response->get_data()['id'] );
		$this->assertTrue( $response->get_data()['deleted'] );
		$this->assertInstanceOf( \WP_Comment::class, get_comment( $kept ), 'Other reviews stay.' );
	}

	/**
	 * Add a reply under a review or another reply.
	 *
	 * @param \WC_Product $product Product.
	 * @param int         $parent  Comment replied to.
	 * @param array       $args    Other comment fields.
	 * @return int Comment ID.
	 */
	private function add_reply( $product, $parent, array $args = array() ) {
		return self::factory()->comment->create(
			array_merge(
				array(
					'comment_post_ID'  => $product->get_id(),
					'comment_parent'   => $parent,
					'comment_approved' => '1',
					'comment_content'  => 'Thanks!',
				),
				$args
			)
		);
	}

	/**
	 * The IDs of every comment on a product, in any status.
	 *
	 * @param \WC_Product $product Product.
	 * @return int[]
	 */
	private function comments_on( $product ) {
		$ids = get_comments(
			array(
				'post_id'   => $product->get_id(),
				'post_type' => 'product',
				'status'    => 'any',
				'fields'    => 'ids',
			)
		);
		sort( $ids );

		return array_map( 'intval', $ids );
	}

	public function test_deleting_a_review_deletes_every_reply_under_it() {
		$product  = self::factory()->product->create();
		$review   = $this->add_review( $product, 'trash' );
		$store    = $this->add_reply( $product, $review );
		$customer = $this->add_reply(
			$product,
			$review,
			array(
				'comment_type'     => 'review',
				'comment_approved' => '0',
			)
		);
		$this->add_reply( $product, $store, array( 'comment_approved' => 'spam' ) );
		$this->add_reply( $product, $customer );
		$other       = $this->add_review( $product, '1' );
		$other_reply = $this->add_reply( $product, $other );

		$response = $this->delete( $review );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array( $other, $other_reply ),
			$this->comments_on( $product ),
			'No reply is left behind, so none becomes a review of its own; the other review keeps its reply.'
		);
	}

	/**
	 * Record each storesuite_review_deleted call as `[ id, comment ]`.
	 *
	 * @return \ArrayObject
	 */
	private function record_deleted_action() {
		$fired = new \ArrayObject();

		add_action(
			'storesuite_review_deleted',
			static function ( $id, $comment ) use ( $fired ) {
				$fired[] = array( $id, $comment );
			},
			10,
			2
		);

		return $fired;
	}

	public function test_a_delete_fires_the_review_deleted_action_with_the_review_as_it_was() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) );
		$review  = $this->add_review( $product, 'spam', array( 'comment_author' => 'Ann Lee' ) );
		$this->add_reply( $product, $review );
		$fired = $this->record_deleted_action();

		$this->delete( $review );

		$this->assertCount( 1, $fired, 'One action, for the review; its replies fire none.' );
		list( $id, $comment ) = $fired[0];
		$this->assertSame( $review, $id );
		$this->assertInstanceOf( \WP_Comment::class, $comment );
		$this->assertSame( (string) $review, $comment->comment_ID );
		$this->assertSame( 'Ann Lee', $comment->comment_author );
		$this->assertSame( 'spam', $comment->comment_approved );
		$this->assertSame( (string) $product->get_id(), $comment->comment_post_ID );
		$this->assertNull( get_comment( $review ), 'It fires after the delete.' );
	}

	public function test_a_refused_delete_fires_no_action() {
		$product = self::factory()->product->create();
		$fired   = $this->record_deleted_action();

		$this->delete( $this->add_review( $product, '1' ) );
		$this->delete( 999999 );
		$this->sign_in_as_staff( 'reviews.view', 'reviews.moderate' );
		$this->delete( $this->add_review( $product, 'trash' ) );

		$this->assertCount( 0, $fired );
	}

	public function test_deleting_needs_reviews_delete_even_with_moderate() {
		$review = $this->add_review( self::factory()->product->create(), 'trash' );

		wp_set_current_user( 0 );
		$response = $this->delete( $review );
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.moderate', 'reviews.edit', 'reviews.reply' );
		$response = $this->delete( $review );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );
		$this->assertSame( 'trash', get_comment( $review )->comment_approved );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.delete' );
		$this->assertSame( 200, $this->delete( $review )->get_status() );
		$this->assertNull( get_comment( $review ), 'Staff need no WordPress comment capability.' );
	}

	public function test_anything_but_a_product_review_is_not_found() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product, 'trash' );

		$cases = array(
			'no such comment'               => 999999,
			'a reply'                       => $this->add_reply( $product, $review, array( 'comment_approved' => 'trash' ) ),
			'a plain comment on a product'  => self::factory()->comment->create(
				array(
					'comment_post_ID'  => $product->get_id(),
					'comment_approved' => 'trash',
				)
			),
			'a review-type comment on post' => self::factory()->comment->create(
				array(
					'comment_post_ID'  => self::factory()->post->create(),
					'comment_type'     => 'review',
					'comment_approved' => 'trash',
				)
			),
		);

		foreach ( $cases as $label => $id ) {
			$response = $this->delete( $id );

			$this->assertSame( 404, $response->get_status(), $label );
			$this->assertSame( 'storesuite_review_not_found', $response->as_error()->get_error_code(), $label );
			if ( 999999 !== $id ) {
				$this->assertInstanceOf( \WP_Comment::class, get_comment( $id ), $label );
			}
		}
	}

	public function test_the_response_carries_the_number_still_waiting_for_approval() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product, 'spam' );
		$this->add_review( $product, '0' );
		$this->add_review( self::factory()->product->create(), '0' );

		$this->assertSame( 2, $this->delete( $review )->get_data()['pending_count'] );
	}

	public function test_a_review_that_is_not_in_spam_or_trash_is_refused() {
		$product = self::factory()->product->create();

		foreach ( array( '0', '1' ) as $status ) {
			$review   = $this->add_review( $product, $status );
			$response = $this->delete( $review );

			$this->assertSame( 409, $response->get_status(), $status );
			$this->assertSame( 'storesuite_review_not_deletable', $response->as_error()->get_error_code(), $status );
			$this->assertSame( $status, get_comment( $review )->comment_approved, $status );
		}
	}
}
