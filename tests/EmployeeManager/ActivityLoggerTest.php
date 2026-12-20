<?php
/**
 * The activity log records product, order, team and role changes made from
 * the dashboard, by whoever made them, and filters by employee.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EmployeeManager;

use PluginizeLab\StoreSuite\Modules\EditHistory\Installer as EditHistoryInstaller;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\ActivityLogger;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\EmployeeManager;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\RestController;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Settings;
use PluginizeLab\StoreSuite\Modules\ProductReviews\RestController as ReviewsRestController;
use PluginizeLab\StoreSuite\Order\OrderExportController;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;
use WP_REST_Request;

/**
 * Drives each event through the dashboard code that makes the change.
 */
class ActivityLoggerTest extends StoreSuiteAjaxTestCase {

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
		EditHistoryInstaller::install();
	}

	/**
	 * Record events, serve the Team routes and start from an empty log.
	 */
	public function set_up() {
		parent::set_up();

		wp_roles()->for_site();
		Roles::install();
		( new ActivityLogger() )->register();
		( new PermissionsEnforcer() )->register();

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		add_action(
			'rest_api_init',
			static function () {
				( new RestController() )->register_routes();
				( new ReviewsRestController() )->register_routes();
			}
		);
		$module = require STORESUITE_DIR . '/modules/employee-manager/module.php';
		add_filter( 'storesuite_capability_registry', array( $module, 'register_areas' ) );

		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Installer::activity_log_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Forget the REST server, the request and the roles this test added.
	 */
	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_POST                     = array();
		parent::tear_down();
		wp_roles()->for_site();
	}

	public function test_the_purge_is_scheduled_once_init_has_run() {
		global $wp_actions;

		// Scheduling reads the cron schedules, whose names WooCommerce
		// translates; translating before init logs a notice.
		wp_clear_scheduled_hook( ActivityLogger::CRON_HOOK );
		$init = $wp_actions['init'];
		unset( $wp_actions['init'] );
		try {
			( new ActivityLogger() )->register();
			$this->assertFalse( wp_next_scheduled( ActivityLogger::CRON_HOOK ), 'Nothing is scheduled before init.' );
			$this->assertSame( 10, has_action( 'init', array( ActivityLogger::class, 'schedule_purge' ) ) );
		} finally {
			$wp_actions['init'] = $init; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		ActivityLogger::schedule_purge();
		$this->assertIsInt( wp_next_scheduled( ActivityLogger::CRON_HOOK ) );

		wp_clear_scheduled_hook( ActivityLogger::CRON_HOOK );
		( new ActivityLogger() )->register();
		$this->assertIsInt( wp_next_scheduled( ActivityLogger::CRON_HOOK ), 'After init it is scheduled at once.' );
	}

	/**
	 * Log entries, oldest first, as [ action, user, summary ].
	 *
	 * @return array<int,array{0:string,1:int,2:string}>
	 */
	private function entries() {
		$items = array_reverse( ActivityLogger::query( array( 'per_page' => 100 ) )['items'] );

		return array_map(
			static function ( $row ) {
				return array( $row['action'], (int) $row['user_id'], $row['summary'] );
			},
			$items
		);
	}

	/**
	 * The actions logged, oldest first.
	 *
	 * @return string[]
	 */
	private function actions() {
		return array_column( $this->entries(), 0 );
	}

	/**
	 * A REST request to the Team routes.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route under storesuite/v1.
	 * @param array  $params Parameters.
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
	 * A review on a product.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $author     Reviewer name.
	 * @param string $status     comment_approved: '0', '1', 'spam' or 'trash'.
	 * @return int Review (comment) ID.
	 */
	private function add_review( $product_id, $author, $status = '0' ) {
		$id = self::factory()->comment->create(
			array(
				'comment_post_ID'      => $product_id,
				'comment_type'         => 'review',
				'comment_approved'     => $status,
				'comment_author'       => $author,
				'comment_author_email' => strtolower( $author ) . '@example.test',
				'comment_content'      => 'Lovely.',
			)
		);
		update_comment_meta( $id, 'rating', 4 );
		wp_update_comment_count_now( $product_id );

		return $id;
	}

	/**
	 * Change a review's or a customer reply's status from the dashboard.
	 *
	 * @param int    $id     Comment ID.
	 * @param string $action approve, unapprove, spam, trash or restore.
	 * @return \WP_REST_Response
	 */
	private function moderate( $id, $action ) {
		return $this->dispatch( 'POST', '/reviews/' . $id . '/status', array( 'action' => $action ) );
	}

	public function test_review_status_changes_are_recorded_by_whoever_made_them() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) )->get_id();
		$review  = $this->add_review( $product, 'Ann' );
		$staff   = $this->sign_in_as_staff( 'reviews.view', 'reviews.moderate' );

		foreach ( array( 'approve', 'unapprove', 'spam', 'restore', 'trash', 'restore' ) as $action ) {
			$this->assertSame( 200, $this->moderate( $review, $action )->get_status(), $action );
		}

		$this->assertSame(
			array(
				array( 'review.approve', $staff, 'approved the review by Ann on "Blue Hoodie"' ),
				array( 'review.unapprove', $staff, 'unapproved the review by Ann on "Blue Hoodie"' ),
				array( 'review.spam', $staff, 'marked the review by Ann on "Blue Hoodie" as spam' ),
				array( 'review.restore', $staff, 'restored the review by Ann on "Blue Hoodie"' ),
				array( 'review.trash', $staff, 'moved the review by Ann on "Blue Hoodie" to the trash' ),
				array( 'review.restore', $staff, 'restored the review by Ann on "Blue Hoodie"' ),
			),
			$this->entries()
		);

		$entry = ActivityLogger::query()['items'][0];
		$this->assertSame( 'review', $entry['object_type'] );
		$this->assertSame( $review, (int) $entry['object_id'] );
		$this->assertSame(
			array(
				'product_id' => $product,
				'review_id'  => $review,
			),
			json_decode( $entry['meta'], true )
		);
	}

	public function test_moderating_a_customer_reply_is_recorded_as_a_reply() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) )->get_id();
		$review  = $this->add_review( $product, 'Ann', '1' );
		$reply   = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $product,
				'comment_parent'   => $review,
				'comment_approved' => '0',
				'comment_author'   => 'Bob',
				'comment_content'  => 'Same here.',
			)
		);
		$staff   = $this->sign_in_as_staff( 'reviews.view', 'reviews.moderate' );

		foreach ( array( 'approve', 'unapprove', 'spam', 'restore', 'trash', 'restore' ) as $action ) {
			$this->assertSame( 200, $this->moderate( $reply, $action )->get_status(), $action );
		}

		$this->assertSame(
			array(
				array( 'review_reply.approve', $staff, 'approved the reply by Bob to the review by Ann on "Blue Hoodie"' ),
				array( 'review_reply.unapprove', $staff, 'unapproved the reply by Bob to the review by Ann on "Blue Hoodie"' ),
				array( 'review_reply.spam', $staff, 'marked the reply by Bob to the review by Ann on "Blue Hoodie" as spam' ),
				array( 'review_reply.restore', $staff, 'restored the reply by Bob to the review by Ann on "Blue Hoodie"' ),
				array( 'review_reply.trash', $staff, 'moved the reply by Bob to the review by Ann on "Blue Hoodie" to the trash' ),
				array( 'review_reply.restore', $staff, 'restored the reply by Bob to the review by Ann on "Blue Hoodie"' ),
			),
			$this->entries()
		);

		$entry = ActivityLogger::query()['items'][0];
		$this->assertSame( 'review_reply', $entry['object_type'] );
		$this->assertSame( $reply, (int) $entry['object_id'] );
		$this->assertSame(
			array(
				'product_id' => $product,
				'review_id'  => $review,
			),
			json_decode( $entry['meta'], true )
		);
	}

	public function test_a_customer_answer_to_a_store_reply_is_recorded_against_the_review() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) )->get_id();
		$review  = $this->add_review( $product, 'Ann', '1' );
		$staff   = $this->sign_in_as_staff( 'reviews.view', 'reviews.moderate' );
		$store   = self::factory()->comment->create(
			array(
				'comment_post_ID' => $product,
				'comment_parent'  => $review,
				'user_id'         => $staff,
				'comment_author'  => 'Sam Staff',
			)
		);
		$answer  = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $product,
				'comment_parent'   => $store,
				'comment_approved' => '0',
				'comment_author'   => 'Bob',
			)
		);

		$this->assertSame( 200, $this->moderate( $answer, 'approve' )->get_status() );

		$this->assertSame(
			array( array( 'review_reply.approve', $staff, 'approved the reply by Bob to the review by Ann on "Blue Hoodie"' ) ),
			$this->entries()
		);
		$this->assertSame(
			array(
				'product_id' => $product,
				'review_id'  => $review,
			),
			json_decode( ActivityLogger::query()['items'][0]['meta'], true )
		);
	}

	public function test_a_bulk_status_change_records_one_entry_per_review_changed() {
		$hoodie = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) )->get_id();
		$cap    = self::factory()->product->create( array( 'name' => 'Red Cap' ) )->get_id();
		$ann    = $this->add_review( $hoodie, 'Ann' );
		$cara   = $this->add_review( $cap, 'Cara' );
		$done   = $this->add_review( $cap, 'Dev', '1' );
		$staff  = $this->sign_in_as_staff( 'reviews.view', 'reviews.moderate' );

		$response = $this->dispatch(
			'POST',
			'/reviews/bulk',
			array(
				'action' => 'approve',
				'ids'    => array( $ann, $cara, $done, 999999 ),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array( 'review.approve', $staff, 'approved the review by Ann on "Blue Hoodie"' ),
				array( 'review.approve', $staff, 'approved the review by Cara on "Red Cap"' ),
			),
			$this->entries(),
			'A review already approved, or no review at all, records nothing.'
		);
	}

	public function test_review_edits_and_permanent_deletes_are_recorded() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) )->get_id();
		$review  = $this->add_review( $product, 'Ann', 'trash' );
		$staff   = $this->sign_in_as_staff( 'reviews.view', 'reviews.edit', 'reviews.delete' );

		$edited  = $this->dispatch(
			'PUT',
			'/reviews/' . $review,
			array(
				'content' => 'Lovely, and warm.',
				'rating'  => 5,
			)
		);
		$deleted = $this->dispatch( 'DELETE', '/reviews/' . $review );

		$this->assertSame( 200, $edited->get_status(), wp_json_encode( $edited->get_data() ) );
		$this->assertSame( 200, $deleted->get_status(), wp_json_encode( $deleted->get_data() ) );
		$this->assertNull( get_comment( $review ) );
		$this->assertSame(
			array(
				array( 'review.update', $staff, 'edited the review by Ann on "Blue Hoodie"' ),
				array( 'review.delete', $staff, 'deleted the review by Ann on "Blue Hoodie"' ),
			),
			$this->entries(),
			'A deleted review is still named in its entry.'
		);
	}

	public function test_store_replies_posted_edited_and_deleted_are_recorded() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) )->get_id();
		$review  = $this->add_review( $product, 'Ann', '1' );
		$staff   = $this->sign_in_as_staff( 'reviews.view', 'reviews.reply' );
		wp_update_user(
			array(
				'ID'           => $staff,
				'display_name' => 'Sam Staff',
			)
		);
		wp_set_current_user( 0 );
		wp_set_current_user( $staff );

		$posted  = $this->dispatch( 'POST', '/reviews/' . $review . '/replies', array( 'content' => 'Thank you, Ann!' ) );
		$reply   = (int) $posted->get_data()['replies'][0]['id'];
		$edited  = $this->dispatch( 'PUT', '/reviews/replies/' . $reply, array( 'content' => 'Thank you so much, Ann!' ) );
		$deleted = $this->dispatch( 'DELETE', '/reviews/replies/' . $reply );

		$this->assertSame( array( 201, 200, 200 ), array( $posted->get_status(), $edited->get_status(), $deleted->get_status() ) );
		$this->assertSame(
			array(
				array( 'review_reply.create', $staff, 'replied to the review by Ann on "Blue Hoodie"' ),
				array( 'review_reply.update', $staff, 'edited the reply by Sam Staff to the review by Ann on "Blue Hoodie"' ),
				array( 'review_reply.delete', $staff, 'deleted the reply by Sam Staff to the review by Ann on "Blue Hoodie"' ),
			),
			$this->entries()
		);

		$entry = ActivityLogger::query()['items'][0];
		$this->assertSame( 'review_reply', $entry['object_type'] );
		$this->assertSame( $reply, (int) $entry['object_id'] );
		$this->assertSame(
			array(
				'product_id' => $product,
				'review_id'  => $review,
			),
			json_decode( $entry['meta'], true )
		);
	}

	public function test_review_changes_outside_the_dashboard_or_with_the_log_off_are_not_recorded() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) )->get_id();
		$review  = $this->add_review( $product, 'Ann' );
		$other   = $this->add_review( $product, 'Bob' );
		$this->sign_in_as_staff( 'reviews.view', 'reviews.moderate', 'reviews.edit', 'reviews.reply' );

		// What WordPress admin does: core comment functions, no dashboard route.
		wp_set_comment_status( $review, 'approve' );
		wp_update_comment(
			array(
				'comment_ID'       => $review,
				'comment_content'  => 'Edited in wp-admin.',
				'comment_approved' => 1,
			)
		);
		wp_spam_comment( $other );
		wp_unspam_comment( $other );
		wp_trash_comment( $other );
		wp_delete_comment( $other, true );
		$this->assertSame( array(), $this->entries(), 'Changes made in WordPress admin are not logged.' );

		Settings::update( array( 'enable_activity_log' => false ) );
		$this->moderate( $review, 'unapprove' );
		$this->dispatch( 'PUT', '/reviews/' . $review, array( 'rating' => 2 ) );
		$this->dispatch( 'POST', '/reviews/' . $review . '/replies', array( 'content' => 'Thanks!' ) );
		$this->assertSame( 'unapproved', wp_get_comment_status( $review ), 'The change itself went through.' );
		$this->assertSame( array(), $this->entries(), 'Nothing is recorded while the log is off.' );
	}

	public function test_review_and_reply_actions_have_readable_labels() {
		$labels = ActivityLogger::action_labels();

		foreach (
			array(
				'review.approve'         => 'Review approved',
				'review.unapprove'       => 'Review unapproved',
				'review.spam'            => 'Review marked as spam',
				'review.trash'           => 'Review moved to trash',
				'review.restore'         => 'Review restored',
				'review.delete'          => 'Review deleted',
				'review.update'          => 'Review edited',
				'review_reply.create'    => 'Reply posted',
				'review_reply.update'    => 'Reply edited',
				'review_reply.delete'    => 'Reply deleted',
				'review_reply.approve'   => 'Reply approved',
				'review_reply.unapprove' => 'Reply unapproved',
				'review_reply.spam'      => 'Reply marked as spam',
				'review_reply.trash'     => 'Reply moved to trash',
				'review_reply.restore'   => 'Reply restored',
			) as $action => $label
		) {
			$this->assertSame( $label, $labels[ $action ] ?? null, $action );
		}
	}

	public function test_an_inline_edit_is_recorded_once_as_a_product_update() {
		$product = self::factory()->product->create( array( 'name' => 'Blue Mug' ) )->get_id();
		$staff   = $this->sign_in_as_staff( 'products.view', 'products.edit' );
		$edit    = function ( $field, $value ) use ( $product ) {
			return $this->do_ajax(
				'storesuite_product_inline_edit',
				array(
					'product_id' => $product,
					'field'      => $field,
					'value'      => $value,
				)
			);
		};

		$this->assertFalse( $edit( 'status', 'trash' )['success'] );
		$this->assertSame( array(), $this->entries(), 'A refused edit is not recorded.' );

		$this->assertTrue( $edit( 'sku', 'MUG-7' )['success'] );
		$this->assertSame( array( array( 'product.update', $staff, sprintf( 'updated product "Blue Mug" (#%d)', $product ) ) ), $this->entries() );
		$this->assertSame( 'Product updated', ActivityLogger::action_labels()['product.update'] );
	}

	public function test_an_undone_edit_is_recorded_once_as_a_change_undone() {
		( require STORESUITE_DIR . '/modules/edit-history/module.php' )->boot();
		$product = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) )->get_id();
		$staff   = $this->sign_in_as_staff( 'products.edit', 'team.view' );
		$edit    = $this->do_ajax(
			'storesuite_product_inline_edit',
			array(
				'product_id' => $product,
				'field'      => 'status',
				'value'      => 'draft',
			)
		);

		$undo = array( 'entry_id' => $edit['data']['undo']['entry_id'] );
		$this->assertTrue( $this->do_ajax( 'storesuite_undo_edit', $undo )['success'] );
		$this->assertFalse( $this->do_ajax( 'storesuite_undo_edit', $undo )['success'] );

		$this->assertSame(
			array(
				array( 'product.update', $staff, 'updated product "Blue Hoodie" (#' . $product . ')' ),
				array( 'edit.undo', $staff, 'undid an edit of Blue Hoodie' ),
			),
			$this->entries()
		);
		$feed = $this->dispatch( 'GET', '/employees/activity', array( 'action' => 'edit.undo' ) )->get_data();
		$this->assertSame( array( 'Change undone' ), array_column( $feed['items'], 'action_label' ) );
		$entry = ActivityLogger::query()['items'][0];
		$this->assertSame( array( 'product', $product ), array( $entry['object_type'], (int) $entry['object_id'] ) );
	}

	public function test_an_undone_edit_of_a_product_with_a_long_name_is_recorded() {
		( require STORESUITE_DIR . '/modules/edit-history/module.php' )->boot();
		$product = self::factory()->product->create( array( 'name' => str_repeat( 'নীল হুডি ', 30 ) ) )->get_id();
		$this->sign_in_as_staff( 'products.edit' );
		$edit = $this->do_ajax(
			'storesuite_product_inline_edit',
			array(
				'product_id' => $product,
				'field'      => 'status',
				'value'      => 'draft',
			)
		);

		$this->do_ajax( 'storesuite_undo_edit', array( 'entry_id' => $edit['data']['undo']['entry_id'] ) );

		$this->assertContains( 'edit.undo', $this->actions() );
	}

	public function test_product_deletes_are_recorded_by_whoever_made_them() {
		$single = self::factory()->product->create( array( 'name' => 'Blue Mug' ) )->get_id();
		$bulk   = self::factory()->product->create( array( 'name' => 'Red Mug' ) )->get_id();
		$staff  = $this->sign_in_as_staff( 'products.view', 'products.delete' );

		$this->do_ajax(
			'storesuite_delete_product',
			array(
				'id'                              => $single,
				'storesuite_delete_product_nonce' => wp_create_nonce( '_storesuite_delete_nonce_' ),
			)
		);
		$this->do_ajax( 'storesuite_bulk_trash_products', array( 'product_ids' => array( $bulk ) ) );

		$this->assertSame(
			array(
				array( 'product.delete', $staff, sprintf( 'deleted product "Blue Mug" (#%d)', $single ) ),
				array( 'product.delete', $staff, sprintf( 'deleted product "Red Mug" (#%d)', $bulk ) ),
			),
			$this->entries()
		);
	}

	public function test_a_duplicated_product_is_recorded_as_added() {
		$source = self::factory()->product->create( array( 'name' => 'Blue Mug' ) )->get_id();
		$staff  = $this->sign_in_as_staff( 'products.view', 'products.create' );

		$response = $this->do_ajax( 'storesuite_duplicate_product', array( 'id' => $source ), '_storesuite_duplicate_product_', 'storesuite_duplicate_product_nonce' );
		$copy     = $response['data']['id'];

		$this->assertSame(
			array( array( 'product.create', $staff, sprintf( 'created product "Blue Mug (Copy)" (#%d)', $copy ) ) ),
			$this->entries()
		);
		$this->assertSame( 'Product added', ActivityLogger::action_labels()['product.create'] );
	}

	public function test_order_creates_updates_deletes_and_refunds_are_recorded() {
		$this->create_dashboard_page();
		$staff = $this->sign_in_as_staff( 'orders.view', 'orders.create', 'orders.edit', 'orders.delete', 'orders.refund' );
		$order = new \WC_Order();
		$order->set_status( 'auto-draft' );
		$order->save();
		$id   = $order->get_id();
		$save = function ( $context ) use ( $id ) {
			$this->do_ajax(
				'storesuite_create_order',
				array(
					'order_id'     => $id,
					'order_status' => 'wc-processing',
					'context'      => $context,
				),
				'order-item'
			);
		};

		$save( 'add' );
		$save( 'edit' );

		$item = new \WC_Order_Item_Fee();
		$item->set_total( 20 );
		$order = wc_get_order( $id );
		$order->add_item( $item );
		$order->calculate_totals();
		wc_create_refund(
			array(
				'order_id' => $id,
				'amount'   => 5,
			)
		);

		$_POST = array(
			'storesuite_bulk_action_nonce' => wp_create_nonce( 'storesuite_order_bulk_action' ),
			'action'                       => 'trash',
			'bulk_order_ids'               => array( $id ),
		);
		$this->capture_redirect(
			static function () {
				pluginizelab_storesuite()->storesuite_order_controller->handle_order_bulk_actions();
			}
		);

		$logged = array_values(
			array_filter(
				$this->entries(),
				static function ( $entry ) {
					return 'order.status_change' !== $entry[0];
				}
			)
		);
		$this->assertSame(
			array(
				array( 'order.create', $staff, sprintf( 'created order #%d', $id ) ),
				array( 'order.update', $staff, sprintf( 'updated order #%d', $id ) ),
				array( 'order.refund', $staff, html_entity_decode( wp_strip_all_tags( sprintf( 'refunded %s on order #%d', wc_price( 5 ), $id ) ), ENT_QUOTES, 'UTF-8' ) ),
				array( 'order.delete', $staff, sprintf( 'deleted order #%d', $id ) ),
			),
			$logged
		);
	}

	public function test_a_finished_order_export_is_recorded_once_with_its_number_of_orders() {
		add_filter(
			'woocommerce_order_export_batch_limit',
			static function () {
				return 2;
			}
		);
		$staff = $this->sign_in_as_staff( 'orders.view', 'orders.export' );
		for ( $i = 0; $i < 3; $i++ ) {
			wc_create_order( array( 'status' => 'completed' ) );
		}
		$counts = array();
		add_action(
			'storesuite_orders_exported',
			static function ( $count ) use ( &$counts ) {
				$counts[] = $count;
			}
		);
		$GLOBALS['wpdb']->query( 'DELETE FROM ' . Installer::activity_log_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$first = $this->do_ajax( 'storesuite_order_export', array(), OrderExportController::EXPORT_NONCE );
		$this->assertSame( array(), $this->entries(), 'Nothing is recorded while the file is being built.' );

		$last = $this->do_ajax(
			'storesuite_order_export',
			array(
				'step'      => $first['data']['step'],
				'export_id' => $first['data']['export_id'],
			),
			OrderExportController::EXPORT_NONCE
		);
		// Starting another export deletes this one's file; there is nothing in the next one.
		$this->do_ajax( 'storesuite_order_export', array( 'export_statuses' => array( 'failed' ) ), OrderExportController::EXPORT_NONCE );
		$file = get_user_meta( $staff, OrderExportController::PENDING_EXPORT_META, true )['filename'];
		array_map( 'wp_delete_file', glob( trailingslashit( wp_upload_dir()['basedir'] ) . $file . '*' ) );

		$this->assertSame( 'done', $last['data']['step'] );
		$this->assertSame( array( 3, 0 ), $counts );
		$this->assertSame(
			array(
				array( 'order.export', $staff, 'exported 3 orders to a CSV file' ),
				array( 'order.export', $staff, 'exported 0 orders to a CSV file' ),
			),
			$this->entries()
		);
		$this->assertSame( 'Orders exported', ActivityLogger::action_labels()['order.export'] );
	}

	public function test_team_and_role_changes_are_recorded() {
		$lead = $this->sign_in_as_staff( 'team.view', 'team.create', 'team.edit', 'team.delete', 'roles.view', 'roles.create', 'roles.edit', 'roles.delete' );

		$created = $this->dispatch(
			'POST',
			'/employees/roles',
			array(
				'label'       => 'Packers',
				'permissions' => array(),
			)
		);
		$this->assertSame( 201, $created->get_status(), wp_json_encode( $created->get_data() ) );
		$slug = $created->get_data()['slug'];
		$this->dispatch( 'PUT', '/employees/roles/' . $slug, array( 'label' => 'Box Packers' ) );

		$rina = EmployeeManager::create(
			array(
				'email'      => 'rina@example.test',
				'first_name' => 'Rina',
				'last_name'  => 'Tester',
				'role'       => $slug,
			)
		);
		$this->dispatch( 'PUT', '/employees/' . $rina, array( 'first_name' => 'Rina' ) );
		$this->dispatch( 'PUT', '/employees/' . $rina, array( 'last_name' => 'Islam' ) );
		$this->dispatch( 'POST', '/employees/' . $rina . '/invite' );
		$this->dispatch( 'DELETE', '/employees/' . $rina );
		$this->dispatch( 'DELETE', '/employees/roles/' . $slug );

		$this->assertSame(
			array(
				array( 'role.create', $lead, 'added role Packers' ),
				array( 'role.update', $lead, 'updated role Box Packers' ),
				array( 'employee.create', $lead, 'added a team member' ),
				array( 'employee.update', $lead, 'updated team member Rina Islam' ),
				array( 'employee.invite', $lead, 'sent the setup email to Rina Islam again' ),
				array( 'employee.delete', $lead, 'removed team member Rina Islam' ),
				array( 'role.delete', $lead, 'deleted role Box Packers' ),
			),
			$this->entries(),
			'Saving an unchanged name records nothing.'
		);

		$labels = ActivityLogger::action_labels();
		foreach (
			array(
				'product.delete'  => 'Product deleted',
				'order.create'    => 'Order created',
				'order.update'    => 'Order updated',
				'order.delete'    => 'Order deleted',
				'order.refund'    => 'Order refunded',
				'employee.update' => 'Team member updated',
				'employee.delete' => 'Team member removed',
				'employee.invite' => 'Invite sent',
				'role.create'     => 'Role added',
				'role.update'     => 'Role updated',
				'role.delete'     => 'Role deleted',
			) as $action => $label
		) {
			$this->assertSame( $label, $labels[ $action ] ?? null, $action );
		}
	}

	public function test_a_role_change_is_a_team_member_update() {
		$this->sign_in_as_staff( 'team.view', 'team.edit' );
		$rina = EmployeeManager::create(
			array(
				'email' => 'rina@example.test',
				'role'  => 'storesuite_order_fulfiller',
			)
		);

		EmployeeManager::update( $rina, array( 'role' => 'storesuite_order_fulfiller' ) );
		EmployeeManager::update( $rina, array( 'role' => 'storesuite_product_editor' ) );

		$this->assertSame( array( 'employee.create', 'employee.update' ), $this->actions() );
		$this->assertSame( array( 'role' => 'storesuite_product_editor' ), json_decode( ActivityLogger::query()['items'][0]['meta'], true ) );
	}

	public function test_the_feed_filters_by_employee() {
		$rina  = $this->sign_in_as_staff( 'team.view' );
		$tomas = self::factory()->user->create();
		foreach ( array( $rina, $tomas, $rina ) as $user_id ) {
			wp_set_current_user( $user_id );
			do_action( 'storesuite_log_activity', 'login', 'employee', $user_id, 'signed in' );
		}
		wp_set_current_user( $rina );

		$all    = $this->dispatch( 'GET', '/employees/activity' )->get_data();
		$hers   = $this->dispatch( 'GET', '/employees/activity', array( 'employee' => $rina ) )->get_data();
		$refuse = $this->dispatch( 'GET', '/employees/activity', array( 'employee' => 'nobody' ) );

		$this->assertSame( 3, $all['total'] );
		$this->assertSame( 2, $hers['total'] );
		$this->assertSame( array( $rina, $rina ), array_column( $hers['items'], 'user_id' ) );
		$this->assertSame( 400, $refuse->get_status() );
	}

	public function test_the_feed_filters_by_action() {
		$rina  = $this->sign_in_as_staff( 'team.view' );
		$tomas = self::factory()->user->create();
		foreach ( array( 'review.approve', 'login', 'review.approve', 'review_reply.create' ) as $index => $action ) {
			wp_set_current_user( 0 === $index ? $tomas : $rina );
			do_action( 'storesuite_log_activity', $action, 'review', 1, $action );
		}
		wp_set_current_user( $rina );

		$approvals = $this->dispatch( 'GET', '/employees/activity', array( 'action' => 'review.approve' ) );
		$hers      = $this->dispatch(
			'GET',
			'/employees/activity',
			array(
				'action'   => 'review.approve',
				'employee' => $rina,
			)
		)->get_data();
		$refuse    = $this->dispatch( 'GET', '/employees/activity', array( 'action' => 'something.else' ) );

		$this->assertSame( 200, $approvals->get_status() );
		$this->assertSame( 2, $approvals->get_data()['total'] );
		$this->assertSame( array( 'Review approved', 'Review approved' ), array_column( $approvals->get_data()['items'], 'action_label' ) );
		$this->assertSame( 1, $hers['total'], 'The action and employee filters combine.' );
		$this->assertSame( 400, $refuse->get_status(), 'Only actions the log names can be asked for.' );
	}

	public function test_sign_ins_are_recorded_for_employees_while_the_log_is_on() {
		$employee = EmployeeManager::create(
			array(
				'email' => 'rina@example.test',
				'role'  => 'storesuite_read_only',
			)
		);
		$customer = self::factory()->user->create();
		$wpdb     = $GLOBALS['wpdb'];
		$wpdb->query( 'DELETE FROM ' . Installer::activity_log_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// Nobody is signed in yet when WordPress announces a sign-in.
		wp_set_current_user( 0 );
		do_action( 'wp_login', 'rina', get_userdata( $employee ) );
		do_action( 'wp_login', 'someone', get_userdata( $customer ) );
		$this->assertSame( array( array( 'login', $employee, 'signed in' ) ), $this->entries(), 'Only employees, logged against themselves.' );

		Settings::update( array( 'enable_activity_log' => false ) );
		do_action( 'wp_login', 'rina', get_userdata( $employee ) );
		$this->assertCount( 1, $this->entries(), 'Nothing is recorded while the log is off.' );
	}
}
