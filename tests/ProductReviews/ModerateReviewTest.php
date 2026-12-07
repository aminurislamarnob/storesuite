<?php
/**
 * Product Reviews REST tests: changing a review's status.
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
 * Tests for POST storesuite/v1/reviews/{id}/status, dispatched through a
 * real REST server. The module is not active in the test install, so each
 * test registers its routes and cache busting the way Module::boot() does.
 */
class ModerateReviewTest extends StoreSuiteTestCase {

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
	 * POST a status change through the real REST server.
	 *
	 * @param int    $id     Comment ID.
	 * @param string $action approve, unapprove, spam, trash or restore.
	 * @return \WP_REST_Response
	 */
	private function moderate( $id, $action ) {
		$request = new WP_REST_Request( 'POST', '/storesuite/v1/reviews/' . $id . '/status' );
		$request->set_body_params( array( 'action' => $action ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Add a review with a star rating to a product.
	 *
	 * @param \WC_Product $product Product.
	 * @param int         $rating  Stars, 1 to 5.
	 * @param string      $status  comment_approved: '0', '1', 'spam' or 'trash'.
	 * @param array       $args    Other comment fields.
	 * @return int Comment ID.
	 */
	private function add_review( $product, $rating, $status, array $args = array() ) {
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
		update_comment_meta( $id, 'rating', $rating );
		WC_Comments::clear_transients( $product->get_id() );

		return $id;
	}

	/**
	 * The product's stored rating data, read fresh.
	 *
	 * @param \WC_Product $product Product.
	 * @return array{average:string,reviews:int,ratings:array}
	 */
	private function rating_data( $product ) {
		$fresh   = wc_get_product( $product->get_id() );
		$ratings = $fresh->get_rating_counts();
		krsort( $ratings );

		return array(
			'average' => (string) $fresh->get_average_rating(),
			'reviews' => (int) $fresh->get_review_count(),
			'ratings' => $ratings,
		);
	}

	public function test_approving_a_pending_review_publishes_it_and_counts_its_rating() {
		$product = self::factory()->product->create();
		$this->add_review( $product, 5, '1' );
		$pending = $this->add_review( $product, 2, '0' );

		$response = $this->moderate( $pending, 'approve' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '1', get_comment( $pending )->comment_approved );
		$this->assertSame( 'approved', $response->get_data()['status'] );
		$this->assertSame(
			array(
				'average' => '3.50',
				'reviews' => 2,
				'ratings' => array(
					5 => 1,
					2 => 1,
				),
			),
			$this->rating_data( $product )
		);
	}

	/**
	 * Unapprove, spam and trash each take an approved review off the product
	 * page, so its rating stops counting.
	 *
	 * @return array
	 */
	public function provide_actions_that_unpublish() {
		return array(
			'unapprove' => array( 'unapprove', '0', 'pending' ),
			'spam'      => array( 'spam', 'spam', 'spam' ),
			'trash'     => array( 'trash', 'trash', 'trash' ),
		);
	}

	/**
	 * @dataProvider provide_actions_that_unpublish
	 *
	 * @param string $action   Action.
	 * @param string $stored   comment_approved afterwards.
	 * @param string $reported Status the response reports.
	 */
	public function test_unpublishing_an_approved_review_stops_counting_its_rating( $action, $stored, $reported ) {
		$product  = self::factory()->product->create();
		$approved = $this->add_review( $product, 1, '1' );
		$this->add_review( $product, 4, '1' );

		$response = $this->moderate( $approved, $action );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $stored, get_comment( $approved )->comment_approved );
		$this->assertSame( $reported, $response->get_data()['status'] );
		$this->assertSame(
			array(
				'average' => '4.00',
				'reviews' => 1,
				'ratings' => array( 4 => 1 ),
			),
			$this->rating_data( $product )
		);
	}

	/**
	 * @return array
	 */
	public function provide_unpublishing_actions() {
		return array(
			'spam'  => array( 'spam' ),
			'trash' => array( 'trash' ),
		);
	}

	/**
	 * @dataProvider provide_unpublishing_actions
	 *
	 * @param string $action spam or trash.
	 */
	public function test_restoring_puts_a_review_back_where_it_was( $action ) {
		$product  = self::factory()->product->create();
		$approved = $this->add_review( $product, 2, '1' );
		$pending  = $this->add_review( $product, 5, '0' );
		$this->add_review( $product, 4, '1' );
		$this->moderate( $approved, $action );
		$this->moderate( $pending, $action );

		$restored = $this->moderate( $approved, 'restore' );
		$this->moderate( $pending, 'restore' );

		$this->assertSame( 200, $restored->get_status() );
		$this->assertSame( 'approved', $restored->get_data()['status'] );
		$this->assertSame( '1', get_comment( $approved )->comment_approved );
		$this->assertSame( '0', get_comment( $pending )->comment_approved, 'A review that was pending goes back to Pending.' );
		$this->assertSame(
			array(
				'average' => '3.00',
				'reviews' => 2,
				'ratings' => array(
					4 => 1,
					2 => 1,
				),
			),
			$this->rating_data( $product )
		);
	}

	public function test_a_review_seeded_into_spam_is_restored_to_pending() {
		$review = $this->add_review( self::factory()->product->create(), 3, 'spam' );

		$this->assertSame( 'pending', $this->moderate( $review, 'restore' )->get_data()['status'] );
	}

	public function test_only_a_review_in_spam_or_trash_can_be_restored() {
		$product = self::factory()->product->create();

		foreach ( array( '0', '1' ) as $status ) {
			$review   = $this->add_review( $product, 3, $status );
			$response = $this->moderate( $review, 'restore' );

			$this->assertSame( 409, $response->get_status(), $status );
			$this->assertSame( 'storesuite_review_not_restorable', $response->as_error()->get_error_code(), $status );
			$this->assertSame( $status, get_comment( $review )->comment_approved, $status );
		}
	}

	public function test_anything_but_a_product_review_is_not_found() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product, 4, '1' );

		$cases = array(
			'no such comment'              => 999999,
			// A customer reply is moderated like a review (ReplyTest).
			'a store reply'                => self::factory()->comment->create(
				array(
					'comment_post_ID'  => $product->get_id(),
					'comment_parent'   => $review,
					'comment_approved' => '0',
					'user_id'          => $this->shop_manager_id,
				)
			),
			'a plain comment on a product' => self::factory()->comment->create(
				array(
					'comment_post_ID'  => $product->get_id(),
					'comment_approved' => '0',
				)
			),
			'a review-type comment on post' => self::factory()->comment->create(
				array(
					'comment_post_ID'  => self::factory()->post->create(),
					'comment_type'     => 'review',
					'comment_approved' => '0',
				)
			),
		);

		foreach ( $cases as $label => $id ) {
			$response = $this->moderate( $id, 'approve' );

			$this->assertSame( 404, $response->get_status(), $label );
			$this->assertSame( 'storesuite_review_not_found', $response->as_error()->get_error_code(), $label );
			if ( 999999 !== $id ) {
				$this->assertSame( '0', get_comment( $id )->comment_approved, $label );
			}
		}
	}

	/**
	 * Record every review lifecycle action as `hook => [ [ id, comment ] ]`.
	 *
	 * @return \ArrayObject
	 */
	private function record_lifecycle_actions() {
		$fired = new \ArrayObject();
		$hooks = array( 'approved', 'unapproved', 'spammed', 'trashed', 'restored' );

		foreach ( $hooks as $hook ) {
			add_action(
				'storesuite_review_' . $hook,
				static function ( $id, $comment ) use ( $fired, $hook ) {
					$fired[] = array( $hook, $id, $comment );
				},
				10,
				2
			);
		}

		return $fired;
	}

	public function test_each_change_fires_its_lifecycle_action_with_the_changed_review() {
		$review = $this->add_review( self::factory()->product->create(), 4, '0' );
		$fired  = $this->record_lifecycle_actions();

		$steps = array(
			'approve'   => array( 'approved', '1' ),
			'unapprove' => array( 'unapproved', '0' ),
			'spam'      => array( 'spammed', 'spam' ),
			'restore'   => array( 'restored', '0' ),
			'trash'     => array( 'trashed', 'trash' ),
		);

		foreach ( $steps as $action => list( $hook, $stored ) ) {
			$count = count( $fired );
			$this->moderate( $review, $action );

			$this->assertCount( $count + 1, $fired, $action );
			list( $name, $id, $comment ) = $fired[ $count ];
			$this->assertSame( $hook, $name, $action );
			$this->assertSame( $review, $id, $action );
			$this->assertInstanceOf( \WP_Comment::class, $comment, $action );
			$this->assertSame( $stored, $comment->comment_approved, $action . ': the comment as it is after the change.' );
		}
	}

	public function test_a_review_already_in_that_status_is_left_alone() {
		$product  = self::factory()->product->create();
		$approved = $this->add_review( $product, 4, '1' );
		$pending  = $this->add_review( $product, 2, '0' );
		$spam     = $this->add_review( $product, 1, 'spam' );
		$trash    = $this->add_review( $product, 1, 'trash' );
		$fired    = $this->record_lifecycle_actions();
		$moved    = did_action( 'transition_comment_status' );

		$cases = array(
			array( $approved, 'approve', 'approved' ),
			array( $pending, 'unapprove', 'pending' ),
			array( $spam, 'spam', 'spam' ),
			array( $trash, 'trash', 'trash' ),
		);

		foreach ( $cases as list( $id, $action, $status ) ) {
			$response = $this->moderate( $id, $action );

			$this->assertSame( 200, $response->get_status(), $action );
			$this->assertFalse( $response->get_data()['changed'], $action );
			$this->assertSame( $status, $response->get_data()['status'], $action );
		}

		$this->assertCount( 0, $fired, 'Nothing changed, so no lifecycle action fires.' );
		$this->assertSame( $moved, did_action( 'transition_comment_status' ) );
	}

	public function test_the_response_carries_the_review_and_the_number_still_waiting_for_approval() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) );
		$review  = $this->add_review( $product, 4, '0', array( 'comment_author' => 'Ann Lee' ) );
		$this->add_review( $product, 3, '0' );
		$this->add_review( self::factory()->product->create(), 3, '0' );
		$this->assertSame( 3, ReviewRepository::pending_count(), 'Cached before the change.' );

		$data = $this->moderate( $review, 'approve' )->get_data();

		$this->assertSame( $review, $data['id'] );
		$this->assertTrue( $data['changed'] );
		$this->assertSame( 'approved', $data['status'] );
		$this->assertSame( 2, $data['pending_count'], 'Pending top-level reviews across the store, after the change.' );
		$this->assertSame( $review, $data['review']['id'] );
		$this->assertSame( 'approved', $data['review']['status'] );
		$this->assertSame( 'Ann Lee', $data['review']['author'] );
		$this->assertSame( 'Blue Hoodie', $data['review']['product']['name'] );
		$this->assertSame( array(), $data['review']['replies'] );
	}

	public function test_changing_a_status_needs_reviews_moderate() {
		$review = $this->add_review( self::factory()->product->create(), 4, '0' );

		wp_set_current_user( 0 );
		$response = $this->moderate( $review, 'approve' );
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.reply', 'reviews.edit', 'reviews.delete' );
		$response = $this->moderate( $review, 'approve' );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );
		$this->assertSame( '0', get_comment( $review )->comment_approved );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.moderate' );
		$this->assertSame( 200, $this->moderate( $review, 'approve' )->get_status() );
		$this->assertSame( '1', get_comment( $review )->comment_approved, 'Staff need no WordPress comment capability.' );
	}

	public function test_approving_sends_the_built_in_new_comment_email_and_nothing_else() {
		update_option( 'comments_notify', 1 );
		$author_id = self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_email' => 'author@example.com',
			)
		);
		$product   = self::factory()->product->create();
		wp_update_post(
			array(
				'ID'          => $product->get_id(),
				'post_author' => $author_id,
			)
		);
		$review = $this->add_review( $product, 4, '0' );
		$spam   = $this->add_review( $product, 4, '1' );
		$trash  = $this->add_review( $product, 4, '1' );
		$hold   = $this->add_review( $product, 4, '1' );
		reset_phpmailer_instance();

		$this->moderate( $spam, 'spam' );
		$this->moderate( $trash, 'trash' );
		$this->moderate( $hold, 'unapprove' );
		$this->assertSame( array(), tests_retrieve_phpmailer_instance()->mock_sent, 'No email for these changes, as in WordPress admin.' );

		$this->moderate( $review, 'approve' );

		$sent = tests_retrieve_phpmailer_instance()->mock_sent;
		$this->assertCount( 1, $sent, 'One email: WordPress\'s own new-comment notice to the product author.' );
		$this->assertSame( 'author@example.com', $sent[0]['to'][0][0] );
	}

	public function test_an_unknown_action_is_refused() {
		$review = $this->add_review( self::factory()->product->create(), 4, '0' );

		foreach ( array( 'delete', 'hold', '' ) as $action ) {
			$response = $this->moderate( $review, $action );

			$this->assertSame( 400, $response->get_status(), $action );
			$this->assertSame( 'rest_invalid_param', $response->as_error()->get_error_code(), $action );
		}
		$this->assertSame( '0', get_comment( $review )->comment_approved );
	}
}
