<?php
/**
 * Product Reviews REST tests: the reviews list.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Modules\ProductReviews\RestController;
use PluginizeLab\StoreSuite\Modules\ProductReviews\Settings;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;
use WC_Comments;
use WP_REST_Request;

/**
 * Tests for GET storesuite/v1/reviews, dispatched through a real REST server.
 * The module is not active in the test install, so each test registers its
 * routes on rest_api_init the way Module::boot() does.
 */
class RestControllerTest extends StoreSuiteTestCase {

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
	 * Dispatch a request through the real REST server.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route below /storesuite/v1.
	 * @param array  $params Request params.
	 * @return \WP_REST_Response
	 */
	private function dispatch( $method, $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/storesuite/v1' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Add a comment to a post.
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

	/**
	 * IDs of the rows a list response holds.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @return int[]
	 */
	private function ids( $response ) {
		return array_column( $response->get_data()['items'], 'id' );
	}

	public function test_the_list_needs_reviews_view() {
		wp_set_current_user( 0 );
		$response = $this->dispatch( 'GET', '/reviews' );
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'products.view', 'reviews.edit' );
		$response = $this->dispatch( 'GET', '/reviews' );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'reviews.view' );
		$this->assertSame( 200, $this->dispatch( 'GET', '/reviews' )->get_status() );

		wp_set_current_user( $this->shop_manager_id );
		$this->assertSame( 200, $this->dispatch( 'GET', '/reviews' )->get_status(), 'Store owners pass every area.' );
	}

	public function test_lists_only_top_level_product_reviews() {
		$product = self::factory()->product->create();
		$post_id = self::factory()->post->create();

		$review = $this->add_review( $product );
		$this->add_comment( $product->get_id(), array( 'comment_parent' => $review ) );
		$this->add_comment(
			$product->get_id(),
			array(
				'comment_parent' => $review,
				'comment_type'   => 'comment',
			)
		);
		$this->add_comment( $product->get_id(), array( 'comment_type' => 'comment' ) );
		$this->add_comment( $post_id );
		$this->add_comment( $post_id, array( 'comment_type' => 'comment' ) );

		$response = $this->dispatch( 'GET', '/reviews' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $review ), $this->ids( $response ), 'Replies, plain comments and comments on posts are not rows.' );
		$this->assertSame( 1, $response->get_data()['total'] );
	}

	public function test_lists_pending_and_approved_reviews_newest_first() {
		$product  = self::factory()->product->create();
		$older    = $this->add_review( $product, 5, array( 'comment_date_gmt' => '2026-01-01 10:00:00' ) );
		$pending  = $this->add_review(
			$product,
			3,
			array(
				'comment_date_gmt' => '2026-01-03 10:00:00',
				'comment_approved' => '0',
			)
		);
		$newer    = $this->add_review( $product, 4, array( 'comment_date_gmt' => '2026-01-02 10:00:00' ) );
		$spam     = $this->add_review( $product, 1, array( 'comment_approved' => 'spam' ) );
		$trash    = $this->add_review( $product, 1, array( 'comment_approved' => 'trash' ) );
		$response = $this->dispatch( 'GET', '/reviews' );

		$this->assertSame( array( $pending, $newer, $older ), $this->ids( $response ), 'Spam and trash stay out of the default list.' );
		$this->assertNotContains( $spam, $this->ids( $response ) );
		$this->assertNotContains( $trash, $this->ids( $response ) );
	}

	public function test_pages_hold_the_number_of_reviews_the_setting_names() {
		$product = self::factory()->product->create();
		$ids     = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$ids[] = $this->add_review( $product, 5, array( 'comment_date_gmt' => sprintf( '2026-01-%02d 10:00:00', $i ) ) );
		}
		$newest_first = array_reverse( $ids );

		update_option( Settings::OPTION_KEY, array( 'per_page' => 5 ) );

		$first = $this->dispatch( 'GET', '/reviews' );
		$this->assertSame( array_slice( $newest_first, 0, 5 ), $this->ids( $first ) );
		$this->assertSame( 7, $first->get_data()['total'] );
		$this->assertSame( 2, $first->get_data()['total_pages'] );
		$this->assertSame( '7', $first->get_headers()['X-WP-Total'] );

		$second = $this->dispatch( 'GET', '/reviews', array( 'page' => 2 ) );
		$this->assertSame( array_slice( $newest_first, 5 ), $this->ids( $second ) );

		$this->assertSame( array_slice( $newest_first, 0, 3 ), $this->ids( $this->dispatch( 'GET', '/reviews', array( 'per_page' => 3 ) ) ), 'A request may name its own page size.' );
	}

	public function test_the_page_size_defaults_to_twenty() {
		delete_option( Settings::OPTION_KEY );
		$product = self::factory()->product->create();
		for ( $i = 1; $i <= 21; $i++ ) {
			$this->add_comment( $product->get_id() );
		}

		$data = $this->dispatch( 'GET', '/reviews' )->get_data();

		$this->assertCount( 20, $data['items'] );
		$this->assertSame( 2, $data['total_pages'] );
	}

	public function test_a_page_past_the_end_is_empty() {
		$this->add_review( self::factory()->product->create() );

		$data = $this->dispatch( 'GET', '/reviews', array( 'page' => 3 ) )->get_data();

		$this->assertSame( array(), $data['items'] );
		$this->assertSame( 1, $data['total'] );
		$this->assertSame( 1, $data['total_pages'] );
	}

	public function test_a_row_describes_the_review() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) );
		$review  = $this->add_review(
			$product,
			4,
			array(
				'comment_author'   => 'Ann Lee',
				'comment_content'  => str_repeat( 'Warm and soft. ', 30 ),
				'comment_date'     => '2026-03-04 09:30:00',
				'comment_date_gmt' => '2026-03-04 09:30:00',
				'comment_approved' => '0',
			)
		);
		update_comment_meta( $review, 'verified', 1 );

		$row = $this->dispatch( 'GET', '/reviews' )->get_data()['items'][0];

		$this->assertSame( $review, $row['id'] );
		$this->assertSame( 'Ann Lee', $row['author'] );
		$this->assertSame( $product->get_id(), $row['product']['id'] );
		$this->assertSame( 'Blue Hoodie', $row['product']['name'] );
		$this->assertSame( storesuite_get_navigation_url( 'edit-product' ) . $product->get_id(), $row['product']['url'], 'Owners may edit products, so the product links to its dashboard page.' );
		$this->assertSame( 4, $row['rating'] );
		$this->assertStringStartsWith( 'Warm and soft. Warm and soft.', $row['excerpt'] );
		$this->assertLessThan( mb_strlen( str_repeat( 'Warm and soft. ', 30 ) ), mb_strlen( $row['excerpt'] ), 'A long review is shortened.' );
		$this->assertStringEndsWith( '…', $row['excerpt'] );
		$this->assertSame( '2026-03-04T09:30:00+00:00', $row['date_gmt'] );
		$this->assertSame( date_i18n( get_option( 'date_format' ), strtotime( '2026-03-04 09:30:00' ) ), $row['date'] );
		$this->assertSame( 'pending', $row['status'] );
		$this->assertTrue( $row['verified'] );
	}

	public function test_a_row_without_a_rating_or_verified_purchase_says_so() {
		$product = self::factory()->product->create();
		$review  = $this->add_comment( $product->get_id(), array( 'comment_content' => 'Tom &amp; Jerry <b>loved</b> it.' ) );
		update_comment_meta( $review, 'verified', 0 );

		$row = $this->dispatch( 'GET', '/reviews' )->get_data()['items'][0];

		$this->assertNull( $row['rating'] );
		$this->assertFalse( $row['verified'] );
		$this->assertSame( 'Tom & Jerry loved it.', $row['excerpt'], 'The excerpt is plain text.' );
		$this->assertSame( 'approved', $row['status'] );
	}

	public function test_the_product_links_to_the_dashboard_only_for_users_who_may_edit_products() {
		$product = self::factory()->product->create();
		$this->add_review( $product );

		$this->sign_in_as_staff( 'reviews.view', 'products.view' );
		$row = $this->dispatch( 'GET', '/reviews' )->get_data()['items'][0];

		$this->assertSame( '', $row['product']['url'] );
	}
	public function test_review_lists_reject_page_sizes_over_one_hundred() {
		$this->assertSame( 400, $this->dispatch( 'GET', '/reviews', array( 'per_page' => 101 ) )->get_status() );
		$this->assertSame( 400, $this->dispatch( 'GET', '/reviews/products', array( 'per_page' => 101 ) )->get_status() );
	}

}
