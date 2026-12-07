<?php
/**
 * Product Reviews REST tests: store replies.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Cache;
use PluginizeLab\StoreSuite\Modules\ProductReviews\RestController;
use PluginizeLab\StoreSuite\Notification\NotificationManager;
use PluginizeLab\StoreSuite\Modules\ProductReviews\ReviewRepository;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;
use WC_Comments;
use WP_REST_Request;

/**
 * Tests for POST storesuite/v1/reviews/{id}/replies and PUT/DELETE
 * storesuite/v1/reviews/replies/{id}, dispatched through a real REST server.
 * The module is not active in the test install, so each test registers its
 * routes and cache busting the way Module::boot() does.
 */
class ReplyTest extends StoreSuiteTestCase {

	/**
	 * Product the reviews are on.
	 *
	 * @var \WC_Product
	 */
	private $product;

	/**
	 * Fresh REST server with the reviews routes and a product.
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

		$this->product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) );
	}

	/**
	 * Dispatch a request through the real REST server.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route under storesuite/v1.
	 * @param array  $params Body params.
	 * @return \WP_REST_Response
	 */
	private function request( $method, $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/storesuite/v1/' . $route );
		if ( $params ) {
			$request->set_body_params( $params );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * POST a reply to a review.
	 *
	 * @param int    $review_id Review ID.
	 * @param string $content   Reply text.
	 * @return \WP_REST_Response
	 */
	private function reply( $review_id, $content ) {
		return $this->request( 'POST', 'reviews/' . $review_id . '/replies', array( 'content' => $content ) );
	}

	/**
	 * Add a review to the product.
	 *
	 * @param string $status comment_approved: '0', '1', 'spam' or 'trash'.
	 * @param array  $args   Other comment fields.
	 * @return int Comment ID.
	 */
	private function add_review( $status = '1', array $args = array() ) {
		$id = self::factory()->comment->create(
			array_merge(
				array(
					'comment_post_ID'      => $this->product->get_id(),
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
		WC_Comments::clear_transients( $this->product->get_id() );

		return $id;
	}

	/**
	 * Staff holding Reviews reply (and view), with a name and an email.
	 *
	 * @param string ...$more Other permissions.
	 * @return int User ID.
	 */
	private function sign_in_as_replier( ...$more ) {
		$user_id = $this->sign_in_as_staff( 'reviews.view', 'reviews.reply', ...$more );
		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => 'Sam Staff',
				'user_email'   => 'sam@example.com',
			)
		);
		wp_set_current_user( 0 );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	public function test_a_reply_is_an_approved_comment_by_the_signed_in_user_under_the_review() {
		// Every comment waits for approval on this site, and the staff
		// member holds no WordPress comment capability.
		update_option( 'comment_moderation', 1 );
		update_option( 'comment_previously_approved', 1 );
		$review  = $this->add_review();
		$user_id = $this->sign_in_as_replier();

		$response = $this->reply( $review, 'Thank you, Ann!' );

		$this->assertSame( 201, $response->get_status() );
		$replies = get_comments(
			array(
				'parent'    => $review,
				'post_type' => 'product',
				'status'    => 'any',
			)
		);
		$this->assertCount( 1, $replies );
		$reply = $replies[0];
		$this->assertSame( $user_id, (int) $reply->user_id );
		$this->assertSame( 'Sam Staff', $reply->comment_author );
		$this->assertSame( 'sam@example.com', $reply->comment_author_email );
		$this->assertSame( $this->product->get_id(), (int) $reply->comment_post_ID );
		$this->assertSame( 'Thank you, Ann!', $reply->comment_content );
		$this->assertSame( 'comment', $reply->comment_type, 'A plain comment, not a review.' );
		$this->assertSame( '1', $reply->comment_approved, 'Stored approved whatever the moderation settings.' );

		$data = $response->get_data();
		$this->assertSame( $review, $data['id'], 'The response is the review with its replies.' );
		$this->assertSame( array( (int) $reply->comment_ID ), array_column( $data['replies'], 'id' ) );
		$this->assertTrue( $data['replies'][0]['is_store_reply'] );
		$this->assertSame( 'approved', $data['replies'][0]['status'] );
	}

	public function test_a_review_can_have_several_store_replies_posted_one_after_another() {
		$review = $this->add_review();
		$this->sign_in_as_replier();

		$first  = $this->reply( $review, 'Thank you, Ann!' );
		$second = $this->reply( $review, 'PS: the hoodie is back in stock.' );

		$this->assertSame( 201, $first->get_status() );
		$this->assertSame( 201, $second->get_status(), 'A follow-up a moment later is not a comment flood.' );
		$this->assertSame(
			array( 'Thank you, Ann!', 'PS: the hoodie is back in stock.' ),
			array_column( $second->get_data()['replies'], 'content' )
		);
	}

	public function test_a_reply_sends_the_built_in_new_comment_email_and_nothing_else() {
		update_option( 'comments_notify', 1 );
		update_option( 'moderation_notify', 1 );
		$author_id = self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_email' => 'author@example.com',
			)
		);
		wp_update_post(
			array(
				'ID'          => $this->product->get_id(),
				'post_author' => $author_id,
			)
		);
		$review = $this->add_review();
		$this->sign_in_as_replier();
		reset_phpmailer_instance();

		$this->reply( $review, 'Thank you, Ann!' );

		$sent = tests_retrieve_phpmailer_instance()->mock_sent;
		$this->assertCount( 1, $sent, 'One email: WordPress\'s own new-comment notice to the product author, as for a reply from WordPress admin.' );
		$this->assertSame( 'author@example.com', $sent[0]['to'][0][0] );
		$this->assertStringContainsString( 'Thank you, Ann!', $sent[0]['body'] );
	}

	public function test_a_reply_raises_no_new_review_notification() {
		wp_set_current_user( $this->shop_manager_id );
		Cache::delete( NotificationManager::RECIPIENTS_CACHE_KEY );
		$manager = new NotificationManager();
		// A review written on the store front rings the bell.
		$review = wp_new_comment(
			wp_slash(
				array(
					'comment_post_ID'      => $this->product->get_id(),
					'comment_type'         => 'review',
					'comment_author'       => 'Ann',
					'comment_author_email' => 'ann@example.com',
					'comment_author_url'   => '',
					'comment_content'      => 'Lovely.',
				)
			)
		);
		$this->assertSame( array( 'New review' ), $this->bell_titles( $manager ), 'The bell rings for a new review.' );

		$this->sign_in_as_replier();
		$this->assertSame( 201, $this->reply( $review, 'Thank you, Ann!' )->get_status() );

		$this->assertSame( array( 'New review' ), $this->bell_titles( $manager ), 'A reply is not a new review.' );
	}

	/**
	 * The titles of the store owner's notifications, as the bell lists them.
	 *
	 * @param NotificationManager $manager Manager.
	 * @return string[]
	 */
	private function bell_titles( NotificationManager $manager ) {
		return wp_list_pluck( $manager->get_for_user( $this->shop_manager_id ), 'title' );
	}

	public function test_posting_a_reply_fires_reply_created_with_the_saved_reply() {
		$review = $this->add_review();
		$this->sign_in_as_replier();
		$fired = $this->record( 'storesuite_review_reply_created' );

		$this->reply( $review, 'Thank you, Ann!' );

		$this->assertCount( 1, $fired );
		list( $id, $reply ) = $fired[0];
		$this->assertInstanceOf( \WP_Comment::class, $reply );
		$this->assertSame( (int) $reply->comment_ID, $id );
		$this->assertSame( $review, (int) $reply->comment_parent );
		$this->assertSame( 'Thank you, Ann!', $reply->comment_content );
	}

	public function test_a_reply_needs_text() {
		$review = $this->add_review();
		$this->sign_in_as_replier();
		$fired = $this->record( 'storesuite_review_reply_created' );

		foreach ( array( '', '   ', '<p> </p>' ) as $content ) {
			$response = $this->reply( $review, $content );

			$this->assertSame( 400, $response->get_status(), $content );
			$this->assertSame( 'storesuite_review_reply_invalid', $response->as_error()->get_error_code(), $content );
		}
		$response = $this->request( 'POST', 'reviews/' . $review . '/replies' );
		$this->assertSame( 'storesuite_review_reply_invalid', $response->as_error()->get_error_code(), 'No text at all.' );

		$this->assertSame( array(), ReviewRepository::replies_of( get_comment( $review ) ) );
		$this->assertCount( 0, $fired );
	}

	public function test_only_a_review_can_be_replied_to() {
		$review = $this->add_review();
		$this->sign_in_as_replier();

		$cases = array(
			'no such comment'              => 999999,
			'a reply'                      => self::factory()->comment->create(
				array(
					'comment_post_ID' => $this->product->get_id(),
					'comment_parent'  => $review,
				)
			),
			'a plain comment on a product' => self::factory()->comment->create(
				array( 'comment_post_ID' => $this->product->get_id() )
			),
		);

		foreach ( $cases as $label => $id ) {
			$response = $this->reply( $id, 'Thank you!' );

			$this->assertSame( 404, $response->get_status(), $label );
			$this->assertSame( 'storesuite_review_not_found', $response->as_error()->get_error_code(), $label );
		}
	}

	public function test_a_review_in_spam_or_trash_takes_no_reply() {
		$this->sign_in_as_replier();

		foreach ( array( 'spam', 'trash' ) as $status ) {
			$review   = $this->add_review( $status );
			$response = $this->reply( $review, 'Thank you!' );

			$this->assertSame( 409, $response->get_status(), $status );
			$this->assertSame( 'storesuite_review_not_repliable', $response->as_error()->get_error_code(), $status );
			$this->assertSame( array(), ReviewRepository::replies_of( get_comment( $review ) ), $status );
		}

		$pending = $this->add_review( '0' );
		$this->assertSame( 201, $this->reply( $pending, 'Thank you!' )->get_status(), 'A pending review takes a reply.' );
	}

	public function test_replying_needs_reviews_reply() {
		$review = $this->add_review();

		wp_set_current_user( 0 );
		$response = $this->reply( $review, 'Thank you!' );
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.moderate', 'reviews.edit', 'reviews.delete' );
		$response = $this->reply( $review, 'Thank you!' );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->assertSame( array(), ReviewRepository::replies_of( get_comment( $review ) ) );

		wp_set_current_user( $this->shop_manager_id );
		$this->assertSame( 201, $this->reply( $review, 'Thank you!' )->get_status(), 'Store owners hold every Reviews action.' );
	}

	/**
	 * Add a reply to a comment in the product's review thread.
	 *
	 * @param int   $parent_id Comment replied to.
	 * @param int   $user_id   Author; 0 for a guest.
	 * @param array $args      Other comment fields.
	 * @return int Comment ID.
	 */
	private function add_reply( $parent_id, $user_id, array $args = array() ) {
		return self::factory()->comment->create(
			array_merge(
				array(
					'comment_post_ID'  => $this->product->get_id(),
					'comment_parent'   => $parent_id,
					'comment_approved' => '1',
					'user_id'          => $user_id,
					'comment_author'   => $user_id ? get_userdata( $user_id )->display_name : 'Guest',
					'comment_content'  => 'Old text.',
				),
				$args
			)
		);
	}

	/**
	 * PUT a reply's new text.
	 *
	 * @param int    $reply_id Reply ID.
	 * @param string $content  New text.
	 * @return \WP_REST_Response
	 */
	private function edit_reply( $reply_id, $content ) {
		return $this->request( 'PUT', 'reviews/replies/' . $reply_id, array( 'content' => $content ) );
	}

	public function test_a_store_reply_can_be_edited_by_anyone_who_may_reply() {
		$review = $this->add_review();
		// Written by the store owner, edited by a staff member.
		$reply = $this->add_reply( $review, $this->shop_manager_id, array( 'comment_approved' => '0' ) );
		$this->sign_in_as_replier();

		$response = $this->edit_reply( $reply, 'Thanks a lot, Ann.' );

		$this->assertSame( 200, $response->get_status() );
		$stored = get_comment( $reply );
		$this->assertSame( 'Thanks a lot, Ann.', $stored->comment_content );
		$this->assertSame( '0', $stored->comment_approved, 'An edit never changes the reply\'s status.' );
		$this->assertSame( $this->shop_manager_id, (int) $stored->user_id, 'The reply keeps its author.' );
		$data = $response->get_data();
		$this->assertSame( $review, $data['id'], 'The response is the review with its replies.' );
		$this->assertSame( array( 'Thanks a lot, Ann.' ), array_column( $data['replies'], 'content' ) );
	}

	public function test_editing_a_reply_fires_reply_updated_with_the_saved_reply() {
		$reply = $this->add_reply( $this->add_review(), $this->shop_manager_id );
		$this->sign_in_as_replier();
		$fired = $this->record( 'storesuite_review_reply_updated' );

		$this->edit_reply( $reply, 'Thanks a lot, Ann.' );

		$this->assertCount( 1, $fired );
		list( $id, $saved ) = $fired[0];
		$this->assertSame( $reply, $id );
		$this->assertInstanceOf( \WP_Comment::class, $saved );
		$this->assertSame( 'Thanks a lot, Ann.', $saved->comment_content, 'The reply as saved.' );
	}

	public function test_an_edited_reply_needs_text() {
		$reply = $this->add_reply( $this->add_review(), $this->shop_manager_id );
		$this->sign_in_as_replier();
		$fired = $this->record( 'storesuite_review_reply_updated' );

		$response = $this->edit_reply( $reply, '  ' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'storesuite_review_reply_invalid', $response->as_error()->get_error_code() );
		$this->assertSame( 'Old text.', get_comment( $reply )->comment_content );
		$this->assertCount( 0, $fired );
	}

	/**
	 * Customer replies: by a registered customer and by a guest.
	 *
	 * @return array
	 */
	public function provide_customer_reply_authors() {
		return array(
			'a customer' => array( 'customer' ),
			'a guest'    => array( 'guest' ),
		);
	}

	/**
	 * @dataProvider provide_customer_reply_authors
	 *
	 * @param string $author customer or guest.
	 */
	public function test_a_customer_reply_cannot_be_edited( $author ) {
		$reply = $this->add_reply( $this->add_review(), 'customer' === $author ? $this->customer_id : 0 );
		wp_set_current_user( $this->shop_manager_id );
		$fired = $this->record( 'storesuite_review_reply_updated' );

		$response = $this->edit_reply( $reply, 'Changed by the store.' );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_review_customer_reply', $response->as_error()->get_error_code() );
		$this->assertSame( 'Old text.', get_comment( $reply )->comment_content );
		$this->assertCount( 0, $fired );
	}

	public function test_only_a_reply_in_a_review_thread_can_be_edited() {
		$review = $this->add_review();
		wp_set_current_user( $this->shop_manager_id );

		$cases = array(
			'no such comment'               => 999999,
			'a review'                      => $review,
			'a reply on a blog post'        => self::factory()->comment->create(
				array(
					'comment_post_ID' => self::factory()->post->create(),
					'comment_parent'  => self::factory()->comment->create(),
					'user_id'         => $this->shop_manager_id,
				)
			),
			'a reply to a non-review comment' => $this->add_reply(
				self::factory()->comment->create( array( 'comment_post_ID' => $this->product->get_id() ) ),
				$this->shop_manager_id
			),
		);

		foreach ( $cases as $label => $id ) {
			$response = $this->edit_reply( $id, 'Changed.' );

			$this->assertSame( 404, $response->get_status(), $label );
			$this->assertSame( 'storesuite_review_reply_not_found', $response->as_error()->get_error_code(), $label );
		}
		$this->assertSame( 'Lovely.', get_comment( $review )->comment_content );
	}

	public function test_a_reply_to_a_reply_is_in_the_review_thread() {
		$review   = $this->add_review();
		$customer = $this->add_reply( $review, $this->customer_id );
		$reply    = $this->add_reply( $customer, $this->shop_manager_id );
		$this->sign_in_as_replier();

		$response = $this->edit_reply( $reply, 'Thanks a lot, Ann.' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $review, $response->get_data()['id'] );
		$this->assertSame( 'Thanks a lot, Ann.', get_comment( $reply )->comment_content );
	}

	public function test_editing_a_reply_needs_reviews_reply() {
		$reply = $this->add_reply( $this->add_review(), $this->shop_manager_id );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.moderate', 'reviews.edit', 'reviews.delete' );
		$response = $this->edit_reply( $reply, 'Changed.' );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );
		$this->assertSame( 'Old text.', get_comment( $reply )->comment_content );
	}

	/**
	 * DELETE a reply.
	 *
	 * @param int $reply_id Reply ID.
	 * @return \WP_REST_Response
	 */
	private function delete_reply( $reply_id ) {
		return $this->request( 'DELETE', 'reviews/replies/' . $reply_id );
	}

	public function test_a_store_reply_is_deleted_permanently() {
		$review = $this->add_review();
		$kept   = $this->add_reply( $review, $this->shop_manager_id, array( 'comment_content' => 'Kept.' ) );
		$reply  = $this->add_reply( $review, $this->shop_manager_id, array( 'comment_date' => '2030-01-01 10:00:00' ) );
		$this->sign_in_as_replier();

		$response = $this->delete_reply( $reply );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( get_comment( $reply ), 'Gone for good, not in the trash.' );
		$data = $response->get_data();
		$this->assertSame( $review, $data['id'], 'The response is the review with the replies left.' );
		$this->assertSame( array( $kept ), array_column( $data['replies'], 'id' ) );
	}

	public function test_the_replies_under_a_deleted_store_reply_move_up_to_its_parent() {
		$review = $this->add_review();
		$other  = $this->add_reply( $review, $this->customer_id, array( 'comment_date' => '2030-01-01 10:00:00' ) );
		$reply  = $this->add_reply( $review, $this->shop_manager_id, array( 'comment_date' => '2030-01-01 11:00:00' ) );
		$answer = $this->add_reply( $reply, $this->customer_id, array( 'comment_date' => '2030-01-01 12:00:00' ) );
		$deeper = $this->add_reply( $answer, $this->shop_manager_id, array( 'comment_date' => '2030-01-01 13:00:00' ) );
		$this->sign_in_as_replier();

		$response = $this->delete_reply( $reply );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( get_comment( $reply ) );
		$this->assertSame( $review, (int) get_comment( $answer )->comment_parent, 'A customer answer moves up to the review, as WordPress does.' );
		$this->assertSame( $answer, (int) get_comment( $deeper )->comment_parent, 'Deeper replies stay where they were.' );
		$this->assertSame( array( $other, $answer, $deeper ), array_column( $response->get_data()['replies'], 'id' ) );
	}

	public function test_deleting_a_reply_fires_reply_deleted_with_the_reply_as_it_was() {
		$reply = $this->add_reply( $this->add_review(), $this->shop_manager_id );
		$this->sign_in_as_replier();
		$fired = $this->record( 'storesuite_review_reply_deleted' );

		$this->delete_reply( $reply );

		$this->assertCount( 1, $fired );
		list( $id, $deleted ) = $fired[0];
		$this->assertSame( $reply, $id );
		$this->assertInstanceOf( \WP_Comment::class, $deleted );
		$this->assertSame( 'Old text.', $deleted->comment_content );
	}

	/**
	 * @dataProvider provide_customer_reply_authors
	 *
	 * @param string $author customer or guest.
	 */
	public function test_a_customer_reply_cannot_be_deleted( $author ) {
		$reply = $this->add_reply( $this->add_review(), 'customer' === $author ? $this->customer_id : 0 );
		wp_set_current_user( $this->shop_manager_id );
		$fired = $this->record( 'storesuite_review_reply_deleted' );

		$response = $this->delete_reply( $reply );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_review_customer_reply', $response->as_error()->get_error_code() );
		$this->assertNotNull( get_comment( $reply ) );
		$this->assertCount( 0, $fired );
	}

	public function test_a_review_is_not_deleted_through_the_reply_route() {
		$review = $this->add_review();
		wp_set_current_user( $this->shop_manager_id );

		$response = $this->delete_reply( $review );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'storesuite_review_reply_not_found', $response->as_error()->get_error_code() );
		$this->assertNotNull( get_comment( $review ) );
	}

	public function test_deleting_a_reply_needs_reviews_reply() {
		$reply = $this->add_reply( $this->add_review(), $this->shop_manager_id );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.moderate', 'reviews.edit', 'reviews.delete' );
		$response = $this->delete_reply( $reply );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );
		$this->assertNotNull( get_comment( $reply ) );
	}

	/**
	 * POST a status change.
	 *
	 * @param int    $id     Comment ID.
	 * @param string $action approve, unapprove, spam, trash or restore.
	 * @return \WP_REST_Response
	 */
	private function moderate( $id, $action ) {
		return $this->request( 'POST', 'reviews/' . $id . '/status', array( 'action' => $action ) );
	}

	/**
	 * @dataProvider provide_customer_reply_authors
	 *
	 * @param string $author customer or guest.
	 */
	public function test_a_customer_reply_is_moderated_like_a_review( $author ) {
		$review = $this->add_review();
		$reply  = $this->add_reply( $review, 'customer' === $author ? $this->customer_id : 0, array( 'comment_approved' => '0' ) );
		$this->sign_in_as_staff( 'reviews.view', 'reviews.moderate' );

		$steps = array(
			'approve'   => array( '1', 'approved' ),
			'unapprove' => array( '0', 'pending' ),
			'spam'      => array( 'spam', 'spam' ),
			'restore'   => array( '0', 'pending' ),
			'trash'     => array( 'trash', 'trash' ),
		);

		foreach ( $steps as $action => list( $stored, $status ) ) {
			$response = $this->moderate( $reply, $action );

			$this->assertSame( 200, $response->get_status(), $action );
			$this->assertSame( $stored, get_comment( $reply )->comment_approved, $action );
			$data = $response->get_data();
			$this->assertSame( $reply, $data['id'], $action );
			$this->assertTrue( $data['changed'], $action );
			$this->assertSame( $status, $data['status'], $action );
			$this->assertSame( $review, $data['review']['id'], $action . ': the response carries the review the reply is under.' );
			$this->assertSame(
				array(
					array(
						'id'     => $reply,
						'status' => $status,
					),
				),
				array_map(
					static function ( $row ) {
						return array(
							'id'     => $row['id'],
							'status' => $row['status'],
						);
					},
					$data['review']['replies']
				),
				$action
			);
		}
		$this->assertSame( '1', get_comment( $review )->comment_approved, 'The review itself is left alone.' );
	}

	public function test_moderating_a_customer_reply_fires_the_reply_actions_with_the_reply() {
		$reply = $this->add_reply( $this->add_review(), $this->customer_id, array( 'comment_approved' => '0' ) );
		wp_set_current_user( $this->shop_manager_id );
		$events = array( 'approved', 'unapproved', 'spammed', 'trashed', 'restored' );
		$fired  = array();
		$review = array();
		foreach ( $events as $event ) {
			$fired[ $event ]  = $this->record( 'storesuite_review_reply_' . $event );
			$review[ $event ] = $this->record( 'storesuite_review_' . $event );
		}

		$steps = array(
			'approve'   => array( 'approved', '1' ),
			'unapprove' => array( 'unapproved', '0' ),
			'spam'      => array( 'spammed', 'spam' ),
			'restore'   => array( 'restored', '0' ),
			'trash'     => array( 'trashed', 'trash' ),
		);

		foreach ( $steps as $action => list( $event, $stored ) ) {
			$this->moderate( $reply, $action );

			$this->assertCount( 1, $fired[ $event ], $action );
			list( $id, $comment ) = $fired[ $event ][0];
			$this->assertSame( $reply, $id, $action );
			$this->assertInstanceOf( \WP_Comment::class, $comment, $action );
			$this->assertSame( $stored, $comment->comment_approved, $action . ': the reply as it is after the change.' );
		}

		foreach ( $review as $event => $calls ) {
			$this->assertCount( 0, $calls, $event . ': the review actions are for reviews only.' );
		}
	}

	public function test_a_store_reply_is_not_moderated() {
		$reply = $this->add_reply( $this->add_review(), $this->shop_manager_id, array( 'comment_approved' => '0' ) );
		wp_set_current_user( $this->shop_manager_id );

		$response = $this->moderate( $reply, 'approve' );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'storesuite_review_not_found', $response->as_error()->get_error_code() );
		$this->assertSame( '0', get_comment( $reply )->comment_approved );
	}

	public function test_moderating_a_customer_reply_needs_reviews_moderate() {
		$reply = $this->add_reply( $this->add_review(), $this->customer_id, array( 'comment_approved' => '0' ) );

		$this->sign_in_as_staff( 'reviews.view', 'reviews.reply', 'reviews.edit', 'reviews.delete' );
		$response = $this->moderate( $reply, 'approve' );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );
		$this->assertSame( '0', get_comment( $reply )->comment_approved );
	}

	/**
	 * Record each call of an action as `[ id, comment ]`.
	 *
	 * @param string $hook Action name.
	 * @return \ArrayObject
	 */
	private function record( $hook ) {
		$fired = new \ArrayObject();
		add_action(
			$hook,
			static function ( $id, $comment ) use ( $fired ) {
				$fired[] = array( $id, $comment );
			},
			10,
			2
		);

		return $fired;
	}

	public function test_the_same_reply_twice_is_refused_as_a_duplicate() {
		$review = $this->add_review();
		$this->sign_in_as_replier();
		$this->reply( $review, 'Thank you, Ann!' );

		$response = $this->reply( $review, 'Thank you, Ann!' );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'comment_duplicate', $response->as_error()->get_error_code() );
		$this->assertCount( 1, ReviewRepository::replies_of( get_comment( $review ) ) );
	}
}
