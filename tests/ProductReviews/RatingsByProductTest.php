<?php
/**
 * Product Reviews REST tests: the ratings by product table.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Modules\ProductReviews\RestController;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;
use WC_Comments;
use WP_REST_Request;

/**
 * Tests for GET storesuite/v1/reviews/products, dispatched through a real
 * REST server.
 */
class RatingsByProductTest extends StoreSuiteTestCase {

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
	 * Dispatch a GET request for the table.
	 *
	 * @param array $params Request params.
	 * @return \WP_REST_Response
	 */
	private function ratings( array $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/storesuite/v1/reviews/products' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Product names in a response, in order.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @return string[]
	 */
	private function names( $response ) {
		return array_column( $response->get_data()['items'], 'name' );
	}

	/**
	 * A product with reviews carrying these star ratings, all approved
	 * unless `$status` says otherwise.
	 *
	 * @param string $name    Product name.
	 * @param int[]  $ratings One star rating per review.
	 * @param string $status  Comment approval of every review.
	 * @return \WC_Product
	 */
	private function product_rated( $name, array $ratings, $status = '1' ) {
		$product = self::factory()->product->create( array( 'name' => $name ) );

		foreach ( $ratings as $rating ) {
			$id = self::factory()->comment->create(
				array(
					'comment_post_ID'  => $product->get_id(),
					'comment_type'     => 'review',
					'comment_approved' => $status,
				)
			);
			update_comment_meta( $id, 'rating', $rating );
		}

		// WooCommerce stores the product's rating data on a recount.
		WC_Comments::clear_transients( $product->get_id() );

		return wc_get_product( $product->get_id() );
	}

	public function test_lists_only_products_with_a_review_with_their_average_and_count() {
		$hoodie = $this->product_rated( 'Blue Hoodie', array( 5, 4, 4 ) );
		$this->product_rated( 'Cap', array() );
		$this->product_rated( 'Scarf', array( 3 ), '0' );

		$response = $this->ratings();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'             => $hoodie->get_id(),
					'name'           => 'Blue Hoodie',
					'average_rating' => 4.33,
					'review_count'   => 3,
				),
			),
			$response->get_data()['items'],
			'A product without reviews, or with only reviews waiting for approval, is not listed.'
		);
		$this->assertSame( 1, $response->get_data()['total'] );
		$this->assertSame( 1, $response->get_data()['total_pages'] );
	}

	/**
	 * Products whose review counts and averages sort apart: by count
	 * Mug (4), Hoodie (3), Scarf (2), Cap (1); by average Cap (5.00),
	 * Scarf (4.50), Hoodie (3.67), Mug (2.50).
	 */
	private function rated_products() {
		$this->product_rated( 'Hoodie', array( 5, 4, 2 ) );
		$this->product_rated( 'Cap', array( 5 ) );
		$this->product_rated( 'Mug', array( 1, 2, 3, 4 ) );
		$this->product_rated( 'Scarf', array( 5, 4 ) );
	}

	public function test_most_reviews_come_first_by_default() {
		$this->rated_products();

		$this->assertSame( array( 'Mug', 'Hoodie', 'Scarf', 'Cap' ), $this->names( $this->ratings() ) );
		$this->assertSame(
			array( 'Cap', 'Scarf', 'Hoodie', 'Mug' ),
			$this->names(
				$this->ratings(
					array(
						'orderby' => 'review_count',
						'order'   => 'asc',
					)
				)
			)
		);
	}

	public function test_sorts_by_average_rating_both_ways() {
		$this->rated_products();

		$this->assertSame(
			array( 'Cap', 'Scarf', 'Hoodie', 'Mug' ),
			$this->names(
				$this->ratings(
					array(
						'orderby' => 'average_rating',
						'order'   => 'desc',
					)
				)
			),
			'Highest rated first.'
		);
		$this->assertSame(
			array( 'Mug', 'Hoodie', 'Scarf', 'Cap' ),
			$this->names(
				$this->ratings(
					array(
						'orderby' => 'average_rating',
						'order'   => 'asc',
					)
				)
			),
			'Lowest rated first.'
		);
	}

	public function test_ties_go_to_the_other_figure_then_the_name() {
		$this->product_rated( 'Beanie', array( 4, 4 ) );
		$this->product_rated( 'Apron', array( 4, 4 ) );
		$this->product_rated( 'Glove', array( 5, 5 ) );
		$this->product_rated( 'Sock', array( 4 ) );

		$this->assertSame( array( 'Glove', 'Apron', 'Beanie', 'Sock' ), $this->names( $this->ratings() ), 'Same count: higher average, then by name.' );
		$this->assertSame(
			array( 'Glove', 'Apron', 'Beanie', 'Sock' ),
			$this->names( $this->ratings( array( 'orderby' => 'average_rating' ) ) ),
			'Same average: more reviews, then by name.'
		);
	}

	public function test_the_table_is_paginated() {
		$this->rated_products();

		$first = $this->ratings(
			array(
				'per_page' => 3,
				'page'     => 1,
			)
		);
		$this->assertSame( array( 'Mug', 'Hoodie', 'Scarf' ), $this->names( $first ) );
		$this->assertSame( 4, $first->get_data()['total'] );
		$this->assertSame( 2, $first->get_data()['total_pages'] );
		$this->assertSame( '4', $first->get_headers()['X-WP-Total'] );
		$this->assertSame( '2', $first->get_headers()['X-WP-TotalPages'] );

		$second = $this->ratings(
			array(
				'per_page' => 3,
				'page'     => 2,
			)
		);
		$this->assertSame( array( 'Cap' ), $this->names( $second ) );

		$this->assertSame(
			array(),
			$this->ratings(
				array(
					'per_page' => 3,
					'page'     => 3,
				)
			)->get_data()['items'],
			'A page past the end is empty.'
		);
	}

	public function test_pages_follow_the_reviews_per_page_setting() {
		update_option( \PluginizeLab\StoreSuite\Modules\ProductReviews\Settings::OPTION_KEY, array( 'per_page' => 5 ) );
		for ( $i = 1; $i <= 6; $i++ ) {
			$this->product_rated( sprintf( 'Sock %02d', $i ), array( 4 ) );
		}

		$response = $this->ratings();

		$this->assertCount( 5, $response->get_data()['items'] );
		$this->assertSame( 2, $response->get_data()['total_pages'] );
	}

	public function test_a_trashed_product_is_not_listed() {
		$this->product_rated( 'Hoodie', array( 4 ) );
		$old = $this->product_rated( 'Old Cap', array( 5 ) );
		wp_trash_post( $old->get_id() );

		$this->assertSame( array( 'Hoodie' ), $this->names( $this->ratings() ) );
	}

	public function test_an_unknown_sort_is_refused() {
		$this->assertSame( 400, $this->ratings( array( 'orderby' => 'name' ) )->get_status() );
		$this->assertSame( 400, $this->ratings( array( 'order' => 'sideways' ) )->get_status() );
	}

	public function test_the_table_needs_reviews_view() {
		wp_set_current_user( 0 );
		$response = $this->ratings();
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$response = $this->ratings();
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'reviews.view' );
		$this->assertSame( 200, $this->ratings()->get_status() );
	}
}
