<?php
/**
 * Product Reviews REST tests: a store reply stays a store reply whatever
 * happens to its author later.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\EmployeeManager;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;
use WC_Comments;
use WP_REST_Request;

/**
 * An employee replies to a review from the dashboard and then loses dashboard
 * access: suspended, removed from the team or with the account deleted. The
 * reply is still the store's: a colleague sees it as a store reply and can
 * edit or delete it. A customer's reply never becomes a store reply.
 *
 * The Employee Manager and Product Reviews modules are booted for each test.
 */
class StoreReplyAuthorTest extends StoreSuiteTestCase {

	/**
	 * Review the replies are under.
	 *
	 * @var int
	 */
	private $review;

	/**
	 * Create the Employee Manager tables outside any test transaction, so
	 * booting the module runs no DDL.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Boot the modules and add a review to a product.
	 */
	public function set_up() {
		parent::set_up();
		storesuite_tests_select_employee_manager();

		wp_roles()->for_site();
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		foreach ( array( 'employee-manager', 'product-reviews' ) as $slug ) {
			( require STORESUITE_DIR . '/modules/' . $slug . '/module.php' )->boot();
		}

		$product      = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) );
		$this->review = self::factory()->comment->create(
			array(
				'comment_post_ID'      => $product->get_id(),
				'comment_type'         => 'review',
				'comment_approved'     => '1',
				'comment_author'       => 'Ann',
				'comment_author_email' => 'ann@example.com',
				'comment_content'      => 'Lovely.',
			)
		);
		update_comment_meta( $this->review, 'rating', 4 );
		WC_Comments::clear_transients( $product->get_id() );
	}

	/**
	 * Forget the REST server and the roles of this test.
	 */
	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		parent::tear_down();
		wp_roles()->for_site();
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
	 * Sign in as a new employee whose role holds Reviews view and reply.
	 *
	 * @param string $email Email address.
	 * @return int User ID.
	 */
	private function sign_in_as_employee( $email ) {
		$role = get_role( 'storesuite_custom_review_replies' )
			? 'storesuite_custom_review_replies'
			: Roles::save_custom_role( 'Review replies', array( 'reviews' => array( 'view', 'reply' ) ) );

		$user_id = EmployeeManager::create(
			array(
				'email' => $email,
				'role'  => $role,
			)
		);
		$this->assertIsInt( $user_id );
		wp_set_current_user( 0 );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Reply to the review from the dashboard as the signed-in user.
	 *
	 * @param string $content Reply text.
	 * @return int Reply ID.
	 */
	private function reply_from_dashboard( $content ) {
		$response = $this->request( 'POST', 'reviews/' . $this->review . '/replies', array( 'content' => $content ) );
		$this->assertSame( 201, $response->get_status() );

		$replies = $response->get_data()['replies'];

		return (int) end( $replies )['id'];
	}

	/**
	 * The ways an employee loses dashboard access.
	 *
	 * @return array
	 */
	public function provide_lost_access() {
		return array(
			'suspended'             => array( 'suspended' ),
			'removed from the team' => array( 'removed' ),
			'account deleted'       => array( 'deleted' ),
		);
	}

	/**
	 * Take dashboard access away from an employee.
	 *
	 * @param int    $user_id Employee.
	 * @param string $change  A provide_lost_access() value.
	 * @return void
	 */
	private function lose_access( $user_id, $change ) {
		if ( 'suspended' === $change ) {
			$this->assertTrue( EmployeeManager::set_status( $user_id, 'suspended' ) );
		} elseif ( 'removed' === $change ) {
			$this->assertTrue( EmployeeManager::delete( $user_id ) );
		} else {
			self::delete_user( $user_id );
		}

		clean_user_cache( $user_id );
	}

	/**
	 * The review's replies as the dashboard reads them.
	 *
	 * @return array[]
	 */
	private function replies() {
		$response = $this->request( 'GET', 'reviews/' . $this->review );
		$this->assertSame( 200, $response->get_status() );

		return $response->get_data()['replies'];
	}

	/**
	 * @dataProvider provide_lost_access
	 *
	 * @param string $change How the author loses dashboard access.
	 */
	public function test_a_dashboard_reply_stays_a_store_reply_when_its_author_loses_dashboard_access( $change ) {
		$author = $this->sign_in_as_employee( 'sam@example.test' );
		$reply  = $this->reply_from_dashboard( 'Thank you, Ann!' );

		$this->lose_access( $author, $change );
		$this->sign_in_as_employee( 'kim@example.test' );

		$replies = $this->replies();
		$this->assertSame( array( $reply ), array_column( $replies, 'id' ) );
		$this->assertTrue( $replies[0]['is_store_reply'] );
	}

	/**
	 * @dataProvider provide_lost_access
	 *
	 * @param string $change How the author loses dashboard access.
	 */
	public function test_a_colleague_can_still_edit_and_delete_the_reply_of_an_author_who_lost_dashboard_access( $change ) {
		$author = $this->sign_in_as_employee( 'sam@example.test' );
		$reply  = $this->reply_from_dashboard( 'Thank you, Ann!' );

		$this->lose_access( $author, $change );
		$this->sign_in_as_employee( 'kim@example.test' );

		$edited = $this->request( 'PUT', 'reviews/replies/' . $reply, array( 'content' => 'Thanks a lot, Ann.' ) );
		$this->assertSame( 200, $edited->get_status() );
		$this->assertSame( 'Thanks a lot, Ann.', get_comment( $reply )->comment_content );

		$deleted = $this->request( 'DELETE', 'reviews/replies/' . $reply );
		$this->assertSame( 200, $deleted->get_status() );
		$this->assertNull( get_comment( $reply ) );
	}

	public function test_a_customer_reply_on_the_store_front_stays_a_customer_reply() {
		wp_set_current_user( $this->customer_id );
		$customer = wp_get_current_user();
		$reply    = wp_new_comment(
			wp_slash(
				array(
					'comment_post_ID'      => (int) get_comment( $this->review )->comment_post_ID,
					'comment_parent'       => $this->review,
					'user_id'              => $this->customer_id,
					'comment_author'       => $customer->display_name,
					'comment_author_email' => $customer->user_email,
					'comment_author_url'   => '',
					'comment_content'      => 'Thanks for the quick answer!',
				)
			)
		);
		wp_set_comment_status( $reply, 'approve' );
		$this->sign_in_as_employee( 'kim@example.test' );

		$replies = $this->replies();
		$this->assertSame( array( $reply ), array_column( $replies, 'id' ) );
		$this->assertFalse( $replies[0]['is_store_reply'] );

		$edited = $this->request( 'PUT', 'reviews/replies/' . $reply, array( 'content' => 'Changed by the store.' ) );
		$this->assertSame( 403, $edited->get_status() );
		$this->assertSame( 'storesuite_review_customer_reply', $edited->as_error()->get_error_code() );
	}
}
