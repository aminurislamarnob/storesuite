<?php
/**
 * Product Reviews REST tests: editing a review's text and stars.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Modules\ProductReviews\RestController;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;
use WC_Comments;
use WP_REST_Request;

/**
 * Tests for PUT storesuite/v1/reviews/{id}, dispatched through a real REST
 * server. The module is not active in the test install, so each test
 * registers its routes on rest_api_init the way Module::boot() does.
 */
class EditReviewTest extends StoreSuiteTestCase {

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
	 * PUT changes to one review through the real REST server.
	 *
	 * @param int   $id     Comment ID.
	 * @param array $params Request params.
	 * @return \WP_REST_Response
	 */
	private function edit( $id, array $params ) {
		$request = new WP_REST_Request( 'PUT', '/storesuite/v1/reviews/' . $id );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Add a review with a star rating to a product: by default an approved
	 * review by a guest.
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

	public function test_edits_the_review_text() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product, 4, array( 'comment_content' => 'Lovley hodie.' ) );

		$response = $this->edit( $review, array( 'content' => "Lovely hoodie.\n\nTom & Jerry loved it." ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( "Lovely hoodie.\n\nTom & Jerry loved it.", $response->get_data()['content'] );
		$this->assertSame( "Lovely hoodie.\n\nTom &amp; Jerry loved it.", get_comment( $review )->comment_content );
		$this->assertSame( '4', get_comment_meta( $review, 'rating', true ), 'The stars stay as they were.' );
	}

	public function test_a_rating_edit_recalculates_the_products_rating_data() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product, 3 );
		$this->add_review( $product, 5 );
		$this->assertSame( '4.00', wc_get_product( $product->get_id() )->get_average_rating(), 'Seeded: (3 + 5) / 2.' );

		$response = $this->edit( $review, array( 'rating' => 1 ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1, $response->get_data()['rating'] );
		$this->assertSame( 'Lovely.', get_comment( $review )->comment_content, 'The text stays as it was.' );

		$saved = wc_get_product( $product->get_id() );
		$this->assertSame( '3.00', $saved->get_average_rating(), '(1 + 5) / 2.' );
		$this->assertSame(
			array(
				1 => 1,
				5 => 1,
			),
			$saved->get_rating_counts()
		);
		$this->assertSame( 2, $saved->get_review_count() );
	}

	public function test_edits_the_text_and_the_rating_together() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product, 2 );

		$data = $this->edit(
			$review,
			array(
				'content' => 'Better than I thought.',
				'rating'  => '5',
			)
		)->get_data();

		$this->assertSame( 'Better than I thought.', $data['content'] );
		$this->assertSame( 5, $data['rating'] );
		$this->assertSame( '5.00', wc_get_product( $product->get_id() )->get_average_rating() );
	}

	public function test_refuses_empty_text() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product, 4 );

		foreach ( array( '', "  \n\t ", '<b> </b>' ) as $text ) {
			$response = $this->edit(
				$review,
				array(
					'content' => $text,
					'rating'  => 2,
				)
			);

			$this->assertSame( 400, $response->get_status(), wp_json_encode( $text ) );
			$this->assertSame( 'storesuite_review_invalid', $response->as_error()->get_error_code() );
			$this->assertSame( 'Write the review text.', $response->as_error()->get_error_message() );
		}

		$this->assertSame( 'Lovely.', get_comment( $review )->comment_content );
		$this->assertSame( '4', get_comment_meta( $review, 'rating', true ), 'A refused edit changes nothing.' );
	}

	public function test_refuses_a_rating_outside_1_to_5() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product, 4 );

		foreach ( array( 0, 6, -1, '', 'five', 2.5, '3.5', array( 3 ) ) as $rating ) {
			$response = $this->edit(
				$review,
				array(
					'content' => 'Changed.',
					'rating'  => $rating,
				)
			);

			$this->assertSame( 400, $response->get_status(), wp_json_encode( $rating ) );
			$this->assertSame( 'storesuite_review_invalid', $response->as_error()->get_error_code(), wp_json_encode( $rating ) );
			$this->assertSame( 'Choose a rating from 1 to 5 stars.', $response->as_error()->get_error_message(), wp_json_encode( $rating ) );
		}

		$this->assertSame( 'Lovely.', get_comment( $review )->comment_content, 'A refused edit changes nothing.' );
		$this->assertSame( '4', get_comment_meta( $review, 'rating', true ) );
		$this->assertSame( '4.00', wc_get_product( $product->get_id() )->get_average_rating() );
	}

	public function test_lists_every_failing_field() {
		$review = $this->add_review( self::factory()->product->create() );

		$error = $this->edit(
			$review,
			array(
				'content' => ' ',
				'rating'  => 9,
			)
		)->as_error();

		$this->assertSame( 'Write the review text. Choose a rating from 1 to 5 stars.', $error->get_error_message() );
		$this->assertSame(
			array(
				'content' => 'Write the review text.',
				'rating'  => 'Choose a rating from 1 to 5 stars.',
			),
			$error->get_error_data()['params']
		);
	}

	public function test_refuses_an_edit_that_changes_nothing() {
		$review = $this->add_review( self::factory()->product->create() );

		$response = $this->edit( $review, array() );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'storesuite_review_invalid', $response->as_error()->get_error_code() );
		$this->assertSame( 'Send the review text, the rating or both.', $response->as_error()->get_error_message() );
	}

	public function test_fires_the_review_updated_action_with_the_saved_review() {
		$review = $this->add_review( self::factory()->product->create(), 2 );
		$calls  = array();
		add_action(
			'storesuite_review_updated',
			static function ( $id, $comment ) use ( &$calls ) {
				$calls[] = array( $id, $comment );
			},
			10,
			2
		);

		$this->edit(
			$review,
			array(
				'content' => 'Changed.',
				'rating'  => 4,
			)
		);

		$this->assertCount( 1, $calls );
		$this->assertSame( $review, $calls[0][0] );
		$this->assertInstanceOf( \WP_Comment::class, $calls[0][1] );
		$this->assertSame( 'Changed.', $calls[0][1]->comment_content, 'The action sees the saved review.' );
		$this->assertSame( '4', get_comment_meta( $review, 'rating', true ) );
	}

	public function test_a_refused_edit_fires_no_action() {
		$review = $this->add_review( self::factory()->product->create() );
		$this->sign_in_as_staff( 'reviews.view' );

		$this->edit( $review, array( 'content' => 'Changed.' ) );
		$this->edit( 999999, array( 'content' => 'Changed.' ) );
		wp_set_current_user( $this->shop_manager_id );
		$this->edit( $review, array( 'content' => '' ) );

		$this->assertSame( 0, did_action( 'storesuite_review_updated' ) );
	}

	public function test_editing_needs_reviews_edit_even_with_moderate() {
		$review = $this->add_review( self::factory()->product->create() );

		wp_set_current_user( 0 );
		$response = $this->edit( $review, array( 'content' => 'Changed.' ) );
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.moderate', 'reviews.reply', 'reviews.delete' );
		$response = $this->edit( $review, array( 'content' => 'Changed.' ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );
		$this->assertSame( 'Lovely.', get_comment( $review )->comment_content );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.edit' );
		$response = $this->edit( $review, array( 'content' => 'Changed.' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Changed.', get_comment( $review )->comment_content );
	}

	public function test_only_a_product_review_can_be_edited() {
		$product = self::factory()->product->create();
		$review  = $this->add_review( $product );
		$reply   = self::factory()->comment->create(
			array(
				'comment_post_ID' => $product->get_id(),
				'comment_parent'  => $review,
				'comment_content' => 'Thanks!',
			)
		);
		$post_comment = self::factory()->comment->create(
			array(
				'comment_post_ID' => self::factory()->post->create(),
				'comment_type'    => 'review',
				'comment_content' => 'Hi.',
			)
		);

		foreach ( array(
			'no such comment' => 999999,
			'a reply'         => $reply,
			'a post comment'  => $post_comment,
		) as $label => $id ) {
			$response = $this->edit( $id, array( 'content' => 'Changed.' ) );

			$this->assertSame( 404, $response->get_status(), $label );
			$this->assertSame( 'storesuite_review_not_found', $response->as_error()->get_error_code(), $label );
		}

		$this->assertSame( 'Thanks!', get_comment( $reply )->comment_content );
		$this->assertSame( 'Hi.', get_comment( $post_comment )->comment_content );
	}

	public function test_the_response_is_the_review_as_the_panel_reads_it() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) );
		$review  = $this->add_review( $product, 2 );
		$reply   = self::factory()->comment->create(
			array(
				'comment_post_ID' => $product->get_id(),
				'comment_parent'  => $review,
				'comment_content' => 'Sorry to hear that.',
			)
		);

		$data = $this->edit( $review, array( 'rating' => 4 ) )->get_data();

		$read = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/storesuite/v1/reviews/' . $review ) )->get_data();
		$this->assertSame( $read, $data );
		$this->assertSame( array( $reply ), array_column( $data['replies'], 'id' ) );
		$this->assertSame( 'Blue Hoodie', $data['product']['name'] );
	}

	public function test_the_response_carries_the_list_row_fields_so_the_row_can_follow() {
		$review = $this->add_review( self::factory()->product->create(), 2 );

		$data = $this->edit(
			$review,
			array(
				'content' => 'Short <b>and</b> sweet.',
				'rating'  => 5,
			)
		)->get_data();

		$row = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/storesuite/v1/reviews' ) )->get_data()['items'][0];
		$this->assertSame( $review, $row['id'] );
		$this->assertSame( $row, array_intersect_key( $data, $row ), 'Every list row field, with the same value.' );
		$this->assertSame( 'Short and sweet.', $data['excerpt'] );
	}

	public function test_an_edit_keeps_the_review_status() {
		$product = self::factory()->product->create();

		foreach ( array(
			'0'     => 'pending',
			'1'     => 'approved',
			'spam'  => 'spam',
			'trash' => 'trash',
		) as $approved => $status ) {
			$review = $this->add_review( $product, 3, array( 'comment_approved' => (string) $approved ) );

			$response = $this->edit( $review, array( 'content' => 'Edited.' ) );

			$this->assertSame( 200, $response->get_status(), $status );
			$this->assertSame( $status, $response->get_data()['status'], $status );
			$this->assertSame( (string) $approved, get_comment( $review )->comment_approved, $status );
			$this->assertSame( 'Edited.', get_comment( $review )->comment_content, $status );
		}
	}
}
