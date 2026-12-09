<?php
/**
 * Product Reviews REST tests: changing the status of several reviews.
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
 * Tests for POST storesuite/v1/reviews/bulk, dispatched through a real REST
 * server. The module is not active in the test install, so each test
 * registers its routes and cache busting the way Module::boot() does.
 */
class BulkModerateTest extends StoreSuiteTestCase {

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
	 * POST a bulk status change through the real REST server.
	 *
	 * @param string $action approve, unapprove, spam or trash.
	 * @param array  $ids    Review IDs.
	 * @return \WP_REST_Response
	 */
	private function bulk( $action, array $ids ) {
		$request = new WP_REST_Request( 'POST', '/storesuite/v1/reviews/bulk' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'action' => $action,
					'ids'    => $ids,
				)
			)
		);

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Add a review with a star rating to a product.
	 *
	 * @param \WC_Product $product Product.
	 * @param int         $rating  Stars, 1 to 5.
	 * @param string      $status  comment_approved: '0', '1', 'spam' or 'trash'.
	 * @return int Comment ID.
	 */
	private function add_review( $product, $rating, $status ) {
		$id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $product->get_id(),
				'comment_type'     => 'review',
				'comment_approved' => $status,
				'comment_author'   => 'Ann',
			)
		);
		update_comment_meta( $id, 'rating', $rating );
		WC_Comments::clear_transients( $product->get_id() );

		return $id;
	}

	public function test_approves_every_selected_review_and_reports_each_one() {
		$hoodie = self::factory()->product->create();
		$cap    = self::factory()->product->create();
		$first  = $this->add_review( $hoodie, 5, '0' );
		$second = $this->add_review( $hoodie, 3, '0' );
		$third  = $this->add_review( $cap, 2, '0' );
		$left   = $this->add_review( $cap, 1, '0' );

		$response = $this->bulk( 'approve', array( $first, $second, $third ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'      => $first,
					'success' => true,
					'changed' => true,
					'status'  => 'approved',
				),
				array(
					'id'      => $second,
					'success' => true,
					'changed' => true,
					'status'  => 'approved',
				),
				array(
					'id'      => $third,
					'success' => true,
					'changed' => true,
					'status'  => 'approved',
				),
			),
			$data['results']
		);
		$this->assertSame( 1, $data['pending_count'] );
		$this->assertSame( '0', get_comment( $left )->comment_approved );
		$this->assertSame( '4.00', (string) wc_get_product( $hoodie->get_id() )->get_average_rating() );
		$this->assertSame( 2, wc_get_product( $hoodie->get_id() )->get_review_count() );
		$this->assertSame( '2.00', (string) wc_get_product( $cap->get_id() )->get_average_rating() );
	}

	public function test_reports_ids_that_are_not_reviews_and_changes_the_rest() {
		$product  = self::factory()->product->create();
		$pending  = $this->add_review( $product, 4, '0' );
		$approved = $this->add_review( $product, 5, '1' );
		$reply    = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $product->get_id(),
				'comment_parent'   => $pending,
				'comment_approved' => '1',
			)
		);

		$response = $this->bulk( 'spam', array( $pending, 999999, $reply, $approved, $pending ) );
		$results  = $response->get_data()['results'];

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $pending, 999999, $reply, $approved ), array_column( $results, 'id' ), 'One result per review, in the order asked; a repeated ID once.' );
		$this->assertSame( array( true, false, false, true ), array_column( $results, 'success' ) );
		$this->assertSame( 'spam', $results[0]['status'] );
		$this->assertSame( 'spam', $results[3]['status'] );

		foreach ( array( 1, 2 ) as $failed ) {
			$this->assertSame( 'storesuite_review_not_found', $results[ $failed ]['code'] );
			$this->assertNotEmpty( $results[ $failed ]['message'] );
			$this->assertArrayNotHasKey( 'status', $results[ $failed ] );
		}

		$this->assertSame( 'spam', get_comment( $pending )->comment_approved );
		$this->assertSame( 'spam', get_comment( $approved )->comment_approved );
		$this->assertSame( '1', get_comment( $reply )->comment_approved, 'A reply is not a review: bulk changes leave it alone.' );
	}

	public function test_a_review_already_in_that_status_succeeds_unchanged() {
		$product  = self::factory()->product->create();
		$trashed  = $this->add_review( $product, 4, 'trash' );
		$approved = $this->add_review( $product, 5, '1' );

		$results = $this->bulk( 'trash', array( $trashed, $approved ) )->get_data()['results'];

		$this->assertSame(
			array(
				'id'      => $trashed,
				'success' => true,
				'changed' => false,
				'status'  => 'trash',
			),
			$results[0]
		);
		$this->assertTrue( $results[1]['changed'] );
	}

	public function test_fires_one_lifecycle_action_per_changed_review() {
		$product  = self::factory()->product->create();
		$first    = $this->add_review( $product, 4, '1' );
		$second   = $this->add_review( $product, 2, '1' );
		$unmoved  = $this->add_review( $product, 2, '0' );
		$unapproved = array();
		add_action(
			'storesuite_review_unapproved',
			static function ( $id, $comment ) use ( &$unapproved ) {
				$unapproved[] = array( $id, $comment->comment_approved );
			},
			10,
			2
		);

		$this->bulk( 'unapprove', array( $first, 999999, $unmoved, $second ) );

		$this->assertSame( array( array( $first, '0' ), array( $second, '0' ) ), $unapproved );
	}

	public function test_offers_approve_unapprove_spam_and_trash_only() {
		$review = $this->add_review( self::factory()->product->create(), 4, 'spam' );

		foreach ( array( 'restore', 'delete', '' ) as $action ) {
			$response = $this->bulk( $action, array( $review ) );

			$this->assertSame( 400, $response->get_status(), $action );
			$this->assertSame( 'rest_invalid_param', $response->as_error()->get_error_code(), $action );
		}
		$this->assertSame( 'spam', get_comment( $review )->comment_approved );
	}

	public function test_needs_between_one_and_a_hundred_ids() {
		$review = $this->add_review( self::factory()->product->create(), 4, '0' );

		$this->assertSame( 400, $this->bulk( 'approve', array() )->get_status() );
		$this->assertSame( 400, $this->bulk( 'approve', range( 1, 101 ) )->get_status() );
		$this->assertSame( '0', get_comment( $review )->comment_approved );
		$this->assertSame( 200, $this->bulk( 'approve', array_merge( array( $review ), range( 900001, 900099 ) ) )->get_status() );
	}

	public function test_needs_reviews_moderate() {
		$review = $this->add_review( self::factory()->product->create(), 4, '0' );

		wp_set_current_user( 0 );
		$response = $this->bulk( 'approve', array( $review ) );
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.reply', 'reviews.edit', 'reviews.delete' );
		$response = $this->bulk( 'approve', array( $review ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );
		$this->assertSame( '0', get_comment( $review )->comment_approved );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.moderate' );
		$this->assertSame( 200, $this->bulk( 'approve', array( $review ) )->get_status() );
		$this->assertSame( '1', get_comment( $review )->comment_approved );
	}
}
