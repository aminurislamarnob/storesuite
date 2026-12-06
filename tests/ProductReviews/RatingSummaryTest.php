<?php
/**
 * Product Reviews REST tests: the rating summary.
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
 * Tests for GET storesuite/v1/reviews/summary: the average rating, the number
 * of reviews and the star distribution of approved reviews, plus the number
 * of reviews waiting for approval, store-wide or for one product. Dispatched
 * through a real REST server, with the cache clearing Module::boot() hooks.
 */
class RatingSummaryTest extends StoreSuiteTestCase {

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

		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * Dispatch a GET request for the summary.
	 *
	 * @param array $params Request params.
	 * @return \WP_REST_Response
	 */
	private function summary( array $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/storesuite/v1/reviews/summary' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Add a review with a star rating to a product.
	 *
	 * @param \WC_Product $product Product.
	 * @param int         $rating  Stars, 1 to 5; 0 for none.
	 * @param array       $args    Comment fields.
	 * @return int Comment ID.
	 */
	private function add_review( $product, $rating = 5, array $args = array() ) {
		$id = self::factory()->comment->create(
			array_merge(
				array(
					'comment_post_ID'      => $product->get_id(),
					'comment_type'         => 'review',
					'comment_approved'     => '1',
					'comment_author'       => 'Ann',
					'comment_author_email' => 'ann@example.com',
					'comment_content'      => 'Lovely.',
				),
				$args
			)
		);
		if ( $rating ) {
			update_comment_meta( $id, 'rating', $rating );
		}
		WC_Comments::clear_transients( $product->get_id() );

		return $id;
	}

	public function test_the_store_summary_counts_approved_reviews_only() {
		$hoodie = self::factory()->product->create();
		$cap    = self::factory()->product->create();

		$first = $this->add_review( $hoodie, 5 );
		$this->add_review( $hoodie, 4 );
		$this->add_review( $cap, 5 );
		$this->add_review( $cap, 1 );

		// None of these is an approved review.
		$this->add_review( $hoodie, 2, array( 'comment_approved' => '0' ) );
		$this->add_review( $hoodie, 2, array( 'comment_approved' => 'spam' ) );
		$this->add_review( $hoodie, 2, array( 'comment_approved' => 'trash' ) );
		$this->add_review( $hoodie, 2, array( 'comment_parent' => $first ) );
		$this->add_review( $hoodie, 2, array( 'comment_type' => 'comment' ) );
		$post = self::factory()->post->create();
		update_comment_meta( self::factory()->comment->create( array( 'comment_post_ID' => $post, 'comment_type' => 'review' ) ), 'rating', 2 );

		$response = $this->summary();
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( $data['product'], 'A store-wide summary names no product.' );
		$this->assertSame( 4, $data['total'] );
		$this->assertSame( 3.75, $data['average'] );
		$this->assertSame(
			array(
				5 => 2,
				4 => 1,
				3 => 0,
				2 => 0,
				1 => 1,
			),
			$data['stars'],
			'Pending, spam and trashed reviews, replies, other comments and reviews of other post types do not count.'
		);
	}

	public function test_a_store_without_approved_reviews_has_an_empty_summary() {
		$this->add_review( self::factory()->product->create(), 5, array( 'comment_approved' => '0' ) );

		$response = $this->summary();
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 0, $data['total'] );
		$this->assertSame( 0.0, $data['average'] );
		$this->assertSame( array( 5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0 ), $data['stars'] );
		$this->assertSame( 1, $data['pending'] );
	}

	public function test_a_review_without_stars_counts_as_a_review_but_not_as_a_rating() {
		$product = self::factory()->product->create();
		$this->add_review( $product, 4 );
		$this->add_review( $product, 0 );

		$data = $this->summary()->get_data();

		$this->assertSame( 2, $data['total'] );
		$this->assertSame( 4.0, $data['average'] );
		$this->assertSame( 1, array_sum( $data['stars'] ) );
	}

	public function test_the_summary_counts_reviews_waiting_for_approval_apart() {
		$product = self::factory()->product->create();
		$first   = $this->add_review( $product, 5, array( 'comment_approved' => '0' ) );
		$this->add_review( $product, 3, array( 'comment_approved' => '0' ) );
		$this->add_review( $product, 4 );

		// None of these waits for approval as a review.
		$this->add_review( $product, 0, array( 'comment_approved' => '0', 'comment_parent' => $first ) );
		$this->add_review( $product, 0, array( 'comment_approved' => '0', 'comment_type' => 'comment' ) );
		$this->add_review( $product, 0, array( 'comment_approved' => 'spam' ) );

		$data = $this->summary()->get_data();

		$this->assertSame( 2, $data['pending'], 'Only pending top-level reviews wait for approval; replies and other comments do not.' );
		$this->assertSame( 1, $data['total'], 'Reviews waiting for approval are not in the total.' );
		$this->assertSame( 4.0, $data['average'] );
	}

	public function test_a_product_filter_gives_that_products_numbers() {
		$hoodie = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) );
		$cap    = self::factory()->product->create();

		$this->add_review( $hoodie, 5 );
		$this->add_review( $hoodie, 4 );
		$this->add_review( $hoodie, 4 );
		$this->add_review( $hoodie, 2, array( 'comment_approved' => '0' ) );
		$this->add_review( $hoodie, 1, array( 'comment_approved' => 'spam' ) );
		$this->add_review( $cap, 1 );
		$this->add_review( $cap, 3, array( 'comment_approved' => '0' ) );
		$this->add_review( $cap, 3, array( 'comment_approved' => '0' ) );

		$response = $this->summary( array( 'product_id' => $hoodie->get_id() ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'id'   => $hoodie->get_id(),
				'name' => 'Blue Hoodie',
			),
			$data['product']
		);
		$this->assertSame( 3, $data['total'] );
		$this->assertSame( 4.33, $data['average'] );
		$this->assertSame(
			array(
				5 => 1,
				4 => 2,
				3 => 0,
				2 => 0,
				1 => 0,
			),
			$data['stars']
		);
		$this->assertSame( 1, $data['pending'], "Only the product's own reviews wait for approval." );
	}

	public function test_a_product_without_approved_reviews_has_an_empty_summary() {
		$product = self::factory()->product->create();
		$this->add_review( $product, 5, array( 'comment_approved' => '0' ) );

		$response = $this->summary( array( 'product_id' => $product->get_id() ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 0, $data['total'] );
		$this->assertSame( 0.0, $data['average'] );
		$this->assertSame( array( 5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0 ), $data['stars'] );
		$this->assertSame( 1, $data['pending'] );
	}

	public function test_the_store_summary_follows_every_review_change() {
		$product = self::factory()->product->create();
		$first   = $this->add_review( $product, 5, array( 'comment_approved' => '0' ) );
		$second  = $this->add_review( $product, 3 );

		$numbers = function () {
			$data = $this->summary()->get_data();
			return array( $data['total'], $data['average'], $data['pending'] );
		};

		$this->assertSame( array( 1, 3.0, 1 ), $numbers() );

		wp_set_comment_status( $first, 'approve' );
		$this->assertSame( array( 2, 4.0, 0 ), $numbers(), 'Approved.' );

		wp_set_comment_status( $first, 'hold' );
		$this->assertSame( array( 1, 3.0, 1 ), $numbers(), 'Unapproved.' );

		wp_set_comment_status( $first, 'approve' );
		wp_spam_comment( $second );
		$this->assertSame( array( 1, 5.0, 0 ), $numbers(), 'Spammed.' );

		wp_unspam_comment( $second );
		$this->assertSame( array( 2, 4.0, 0 ), $numbers(), 'Restored from spam.' );

		wp_trash_comment( $second );
		$this->assertSame( array( 1, 5.0, 0 ), $numbers(), 'Trashed.' );

		wp_untrash_comment( $second );
		$this->assertSame( array( 2, 4.0, 0 ), $numbers(), 'Restored from the trash.' );

		update_comment_meta( $second, 'rating', 1 );
		$this->assertSame( array( 2, 3.0, 0 ), $numbers(), 'Stars changed.' );

		wp_update_comment(
			array(
				'comment_ID'       => $second,
				'comment_approved' => '1',
				'comment_meta'     => array( 'rating' => 5 ),
			)
		);
		$this->assertSame( array( 2, 5.0, 0 ), $numbers(), 'Edited.' );

		wp_delete_comment( $first, true );
		$this->assertSame( array( 1, 5.0, 0 ), $numbers(), 'Deleted.' );

		wp_insert_comment(
			array(
				'comment_post_ID'  => $product->get_id(),
				'comment_type'     => 'review',
				'comment_approved' => '1',
				'comment_meta'     => array( 'rating' => 2 ),
			)
		);
		$this->assertSame( array( 2, 3.5, 0 ), $numbers(), 'A new review.' );

		add_comment_meta(
			self::factory()->comment->create(
				array(
					'comment_post_ID'  => $product->get_id(),
					'comment_type'     => 'review',
					'comment_approved' => '1',
				)
			),
			'rating',
			5
		);
		$this->assertSame( array( 3, 4.0, 0 ), $numbers(), 'A new review whose stars are added after it, as on the store front.' );
	}

	public function test_a_products_summary_follows_a_status_change() {
		$product = self::factory()->product->create();
		$pending = $this->add_review( $product, 2, array( 'comment_approved' => '0' ) );
		$this->add_review( $product, 4 );

		wp_set_comment_status( $pending, 'approve' );
		$data = $this->summary( array( 'product_id' => $product->get_id() ) )->get_data();

		$this->assertSame( 2, $data['total'] );
		$this->assertSame( 3.0, $data['average'] );
		$this->assertSame( 1, $data['stars'][2] );
		$this->assertSame( 0, $data['pending'] );

		wp_trash_comment( $pending );
		$data = $this->summary( array( 'product_id' => $product->get_id() ) )->get_data();

		$this->assertSame( 1, $data['total'] );
		$this->assertSame( 4.0, $data['average'] );
		$this->assertSame( 0, $data['stars'][2] );
	}

	public function test_the_summary_of_something_that_is_not_a_product_is_not_found() {
		$post = self::factory()->post->create();

		$response = $this->summary( array( 'product_id' => $post ) );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'storesuite_review_product_not_found', $response->as_error()->get_error_code() );
	}
}
