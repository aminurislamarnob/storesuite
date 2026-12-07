<?php
/**
 * Product Reviews REST tests: the list filters and the status counts.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Modules\ProductReviews\RestController;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;
use WC_Comments;
use WP_REST_Request;

/**
 * Tests for the filters of GET storesuite/v1/reviews (status, rating,
 * product, search) and the count per status it returns, dispatched through a
 * real REST server.
 */
class ListFiltersTest extends StoreSuiteTestCase {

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
	 * Dispatch a GET request for the list.
	 *
	 * @param array $params Request params.
	 * @return \WP_REST_Response
	 */
	private function list_reviews( array $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/storesuite/v1/reviews' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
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
		update_comment_meta( $id, 'rating', $rating );
		WC_Comments::clear_transients( $product->get_id() );

		return $id;
	}

	/**
	 * IDs of the rows a list response holds, in order.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @return int[]
	 */
	private function ids( $response ) {
		return array_column( $response->get_data()['items'], 'id' );
	}

	/**
	 * IDs of the rows a list response holds, sorted.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @return int[]
	 */
	private function sorted_ids( $response ) {
		$ids = $this->ids( $response );
		sort( $ids );

		return $ids;
	}

	/**
	 * One review in each status on one product.
	 *
	 * @return array<string,int> Status => review ID.
	 */
	private function one_review_per_status() {
		$product = self::factory()->product->create();

		return array(
			'pending'  => $this->add_review( $product, 5, array( 'comment_approved' => '0' ) ),
			'approved' => $this->add_review( $product, 5, array( 'comment_approved' => '1' ) ),
			'spam'     => $this->add_review( $product, 5, array( 'comment_approved' => 'spam' ) ),
			'trash'    => $this->add_review( $product, 5, array( 'comment_approved' => 'trash' ) ),
		);
	}

	public function test_the_status_filter_lists_one_status() {
		$reviews = $this->one_review_per_status();

		foreach ( $reviews as $status => $id ) {
			$response = $this->list_reviews( array( 'status' => $status ) );

			$this->assertSame( 200, $response->get_status(), $status );
			$this->assertSame( array( $id ), $this->ids( $response ), $status );
			$this->assertSame( 1, $response->get_data()['total'], $status );
		}
	}

	public function test_all_means_pending_and_approved() {
		$reviews = $this->one_review_per_status();
		$expected = array( $reviews['pending'], $reviews['approved'] );
		sort( $expected );

		$this->assertSame( $expected, $this->sorted_ids( $this->list_reviews( array( 'status' => 'all' ) ) ) );
		$this->assertSame( $expected, $this->sorted_ids( $this->list_reviews() ), 'All is the default.' );
	}

	public function test_the_list_counts_the_reviews_in_each_status() {
		$product = self::factory()->product->create();
		$this->add_review( $product, 5, array( 'comment_approved' => '0' ) );
		$this->add_review( $product, 5, array( 'comment_approved' => '0' ) );
		$this->add_review( $product, 5, array( 'comment_approved' => '1' ) );
		$this->add_review( $product, 5, array( 'comment_approved' => 'spam' ) );
		$this->add_review( $product, 5, array( 'comment_approved' => 'trash' ) );
		$this->add_review( $product, 5, array( 'comment_approved' => 'trash' ) );
		$this->add_review( $product, 5, array( 'comment_approved' => 'trash' ) );
		// A reply is not a review, so it is not counted.
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $product->get_id(),
				'comment_parent'   => $this->add_review( $product, 5, array( 'comment_approved' => '1' ) ),
				'comment_type'     => 'review',
				'comment_approved' => '0',
			)
		);

		$expected = array(
			'all'      => 4,
			'pending'  => 2,
			'approved' => 2,
			'spam'     => 1,
			'trash'    => 3,
		);

		$this->assertSame( $expected, $this->list_reviews()->get_data()['counts'] );
		$this->assertSame( $expected, $this->list_reviews( array( 'status' => 'trash' ) )->get_data()['counts'], 'The counts do not follow the status tab.' );
	}

	public function test_the_rating_filter_lists_reviews_with_that_many_stars() {
		$product = self::factory()->product->create();
		$one     = $this->add_review( $product, 1 );
		$this->add_review( $product, 2 );
		$this->add_review( $product, 5 );
		$one_pending = $this->add_review( $product, 1, array( 'comment_approved' => '0' ) );
		$this->add_review( $product, 1, array( 'comment_approved' => 'spam' ) );

		$response = $this->list_reviews( array( 'rating' => 1 ) );
		$expected = array( $one, $one_pending );
		sort( $expected );

		$this->assertSame( $expected, $this->sorted_ids( $response ) );
		$this->assertSame( 2, $response->get_data()['total'] );
		$this->assertSame(
			array(
				'all'      => 2,
				'pending'  => 1,
				'approved' => 1,
				'spam'     => 1,
				'trash'    => 0,
			),
			$response->get_data()['counts'],
			'The tab counts follow the rating filter.'
		);
	}

	public function test_a_rating_outside_one_to_five_is_refused() {
		foreach ( array( 0, 6 ) as $rating ) {
			$response = $this->list_reviews( array( 'rating' => $rating ) );

			$this->assertSame( 400, $response->get_status(), (string) $rating );
			$this->assertSame( 'rest_invalid_param', $response->as_error()->get_error_code(), (string) $rating );
		}
	}

	public function test_the_product_filter_lists_one_products_reviews() {
		$hoodie = self::factory()->product->create();
		$cap    = self::factory()->product->create();
		$first  = $this->add_review( $hoodie, 5 );
		$second = $this->add_review( $hoodie, 3, array( 'comment_approved' => '0' ) );
		$this->add_review( $hoodie, 3, array( 'comment_approved' => 'trash' ) );
		$this->add_review( $cap, 4 );
		$this->add_review( $cap, 4, array( 'comment_approved' => 'spam' ) );

		$response = $this->list_reviews( array( 'product_id' => $hoodie->get_id() ) );
		$expected = array( $first, $second );
		sort( $expected );

		$this->assertSame( $expected, $this->sorted_ids( $response ) );
		$this->assertSame(
			array(
				'all'      => 2,
				'pending'  => 1,
				'approved' => 1,
				'spam'     => 0,
				'trash'    => 1,
			),
			$response->get_data()['counts'],
			'The tab counts follow the product filter.'
		);
	}

	public function test_the_product_filter_matches_nothing_for_a_post_that_is_not_a_product() {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_type'    => 'review',
			)
		);
		$this->add_review( self::factory()->product->create() );

		$response = $this->list_reviews( array( 'product_id' => $post_id ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $this->ids( $response ) );
		$this->assertSame( 0, $response->get_data()['total'] );
	}

	public function test_the_search_matches_review_text_reviewer_name_and_reviewer_email() {
		$product = self::factory()->product->create();
		$text    = $this->add_review( $product, 5, array( 'comment_content' => 'The zipper broke after a week.' ) );
		$name    = $this->add_review( $product, 5, array( 'comment_author' => 'Zelda Park' ) );
		$email   = $this->add_review( $product, 5, array( 'comment_author_email' => 'zed@shop.example' ) );
		$this->add_review(
			$product,
			5,
			array(
				'comment_author_url' => 'https://zeta.example',
				'comment_author_IP'  => '10.9.8.7',
			)
		);
		$spam = $this->add_review(
			$product,
			5,
			array(
				'comment_content'  => 'Cheap zippers here.',
				'comment_approved' => 'spam',
			)
		);

		$this->assertSame( array( $text ), $this->ids( $this->list_reviews( array( 'search' => 'ZIPPER' ) ) ), 'Review text, any case.' );
		$this->assertSame( array( $name ), $this->ids( $this->list_reviews( array( 'search' => 'zelda' ) ) ), 'Reviewer name.' );
		$this->assertSame( array( $email ), $this->ids( $this->list_reviews( array( 'search' => 'zed@shop' ) ) ), 'Reviewer email.' );
		$this->assertSame( array(), $this->ids( $this->list_reviews( array( 'search' => 'zeta' ) ) ), 'Not the reviewer URL.' );
		$this->assertSame( array(), $this->ids( $this->list_reviews( array( 'search' => '10.9.8' ) ) ), 'Not the reviewer IP.' );

		$response = $this->list_reviews(
			array(
				'search' => 'zipper',
				'status' => 'spam',
			)
		);
		$this->assertSame( array( $spam ), $this->ids( $response ) );
		$this->assertSame(
			array(
				'all'      => 1,
				'pending'  => 0,
				'approved' => 1,
				'spam'     => 1,
				'trash'    => 0,
			),
			$response->get_data()['counts'],
			'The tab counts follow the search.'
		);
	}

	public function test_the_search_treats_wildcards_as_text() {
		$product = self::factory()->product->create();
		$this->add_review( $product, 5, array( 'comment_content' => 'Fits well.' ) );
		$percent = $this->add_review( $product, 5, array( 'comment_content' => 'Got 50% off.' ) );

		$this->assertSame( array( $percent ), $this->ids( $this->list_reviews( array( 'search' => '%' ) ) ) );
		$this->assertCount( 2, $this->ids( $this->list_reviews( array( 'search' => '  ' ) ) ), 'A blank search matches every review.' );
	}

	public function test_the_filters_combine() {
		$hoodie = self::factory()->product->create();
		$cap    = self::factory()->product->create();
		$match  = $this->add_review(
			$hoodie,
			1,
			array(
				'comment_approved' => '0',
				'comment_content'  => 'Seams split.',
			)
		);
		// Each of these misses exactly one filter.
		$this->add_review(
			$hoodie,
			1,
			array(
				'comment_approved' => '1',
				'comment_content'  => 'Seams split.',
			)
		);
		$this->add_review(
			$hoodie,
			2,
			array(
				'comment_approved' => '0',
				'comment_content'  => 'Seams split.',
			)
		);
		$this->add_review(
			$cap,
			1,
			array(
				'comment_approved' => '0',
				'comment_content'  => 'Seams split.',
			)
		);
		$this->add_review(
			$hoodie,
			1,
			array(
				'comment_approved' => '0',
				'comment_content'  => 'Too small.',
			)
		);

		$response = $this->list_reviews(
			array(
				'status'     => 'pending',
				'rating'     => 1,
				'product_id' => $hoodie->get_id(),
				'search'     => 'seams',
			)
		);

		$this->assertSame( array( $match ), $this->ids( $response ) );
		$this->assertSame( 1, $response->get_data()['total'] );
		$this->assertSame(
			array(
				'all'      => 2,
				'pending'  => 1,
				'approved' => 1,
				'spam'     => 0,
				'trash'    => 0,
			),
			$response->get_data()['counts'],
			'The tab counts follow every filter but the status.'
		);
	}

	public function test_a_filter_with_no_matches_returns_an_empty_page() {
		$this->add_review( self::factory()->product->create(), 5 );

		$data = $this->list_reviews( array( 'rating' => 2 ) )->get_data();

		$this->assertSame( array(), $data['items'] );
		$this->assertSame( 0, $data['total'] );
		$this->assertSame( 0, $data['total_pages'] );
	}

	public function test_an_unknown_status_is_refused() {
		$response = $this->list_reviews( array( 'status' => 'hold' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->as_error()->get_error_code() );
	}
}
