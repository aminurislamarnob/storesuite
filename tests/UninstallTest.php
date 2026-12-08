<?php
/**
 * Tests for root `uninstall.php`: safe default data preservation (clearing only
 * scheduled hooks) vs opt-in complete cleanup when `storesuite_delete_data_on_uninstall`
 * is `'yes'`.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests;

use PluginizeLab\StoreSuite\Module\Manager;
use PluginizeLab\StoreSuite\Modules\ProductReviews\ReviewRepository;
use PluginizeLab\StoreSuite\Notification\NotificationHooks;
use PluginizeLab\StoreSuite\Notification\NotificationInstaller;
use WP_UnitTestCase;

/**
 * Covers `storesuite_uninstall_site()` in `uninstall.php`.
 */
class UninstallTest extends WP_UnitTestCase {

	/**
	 * Load `uninstall.php` once so `storesuite_uninstall_site()` is available
	 * without running destructive cleanup during load.
	 */
	public static function wpSetUpBeforeClass() {
		NotificationInstaller::create_table();

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'storesuite/storesuite.php' );
		}

		if ( ! function_exists( 'storesuite_uninstall_site' ) ) {
			require STORESUITE_DIR . '/uninstall.php';
		}
	}

	public function set_up() {
		parent::set_up();
		NotificationInstaller::create_table();
	}

	public function tear_down() {
		wp_clear_scheduled_hook( NotificationHooks::CLEANUP_HOOK );
		wp_clear_scheduled_hook( 'storesuite_scheduled_auto_draft_delete' );
		parent::tear_down();
	}

	public function test_default_uninstall_preserves_data_and_clears_core_crons() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'StoreSuite Dashboard',
			)
		);

		update_option( 'storesuite_settings', array( 'storesuite_delete_data_on_uninstall' => 'no' ) );
		update_option( Manager::ACTIVE_OPTION, array( 'customers' ) );
		update_option( 'storesuite_myshopdashboard_page_id', $page_id );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', NotificationHooks::CLEANUP_HOOK );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'storesuite_scheduled_auto_draft_delete' );

		storesuite_uninstall_site();

		$this->assertFalse( wp_next_scheduled( NotificationHooks::CLEANUP_HOOK ) );
		$this->assertFalse( wp_next_scheduled( 'storesuite_scheduled_auto_draft_delete' ) );
		$this->assertSame( array( 'storesuite_delete_data_on_uninstall' => 'no' ), get_option( 'storesuite_settings' ) );
		$this->assertSame( array( 'customers' ), get_option( Manager::ACTIVE_OPTION ) );
		$this->assertSame( 'page', get_post_type( $page_id ) );
	}

	public function test_product_reviews_uninstall_cleans_store_reply_comment_meta() {
		$product_id = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => $product_id ) );
		update_comment_meta( $comment_id, ReviewRepository::STORE_REPLY_META, '1' );

		$module = new \PluginizeLab\StoreSuite\Modules\ProductReviews\Module( STORESUITE_DIR . '/modules/product-reviews/module.php' );
		$module->uninstall();

		$this->assertSame( '', get_comment_meta( $comment_id, ReviewRepository::STORE_REPLY_META, true ) );
	}

	/**
	 * Kept LAST: full uninstall drops `storesuite_notifications` (DDL commits
	 * the test transaction), so it restores the table immediately afterwards.
	 */
	public function test_opt_in_uninstall_removes_core_table_pages_options_transients_and_meta() {
		global $wpdb;

		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );

		$page_id    = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$product_id = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$user_id    = self::factory()->user->create();

		update_option( 'storesuite_settings', array( 'storesuite_delete_data_on_uninstall' => 'yes' ) );
		update_option( Manager::ACTIVE_OPTION, array() );
		update_option( 'storesuite_myshopdashboard_page_id', $page_id );
		update_option( 'storesuite_myshop_products_endpoint', 'custom-products' );
		update_option( 'storesuite_rewrite_version', '1.5.1' );
		update_option( 'storesuite_db_version', '1.5.1' );
		update_option( 'storesuite_notifications_last_id', 5 );
		set_transient( 'storesuite_test_cache', 'cached', HOUR_IN_SECONDS );
		update_post_meta( $product_id, '_storesuite_stock_notice', 'low' );
		update_user_meta( $user_id, 'storesuite_profile_picture_id', 99 );

		storesuite_uninstall_site();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', NotificationInstaller::get_table_name() ) ) );
		$this->assertNull( get_post( $page_id ) );
		$this->assertFalse( get_option( 'storesuite_settings' ) );
		$this->assertFalse( get_option( Manager::ACTIVE_OPTION ) );
		$this->assertFalse( get_option( 'storesuite_myshop_products_endpoint' ) );
		$this->assertFalse( get_option( 'storesuite_rewrite_version' ) );
		$this->assertFalse( get_option( 'storesuite_db_version' ) );
		$this->assertFalse( get_option( 'storesuite_notifications_last_id' ) );
		$this->assertFalse( get_transient( 'storesuite_test_cache' ) );
		$this->assertSame( '', get_post_meta( $product_id, '_storesuite_stock_notice', true ) );
		$this->assertSame( '', get_user_meta( $user_id, 'storesuite_profile_picture_id', true ) );

		NotificationInstaller::create_table();
	}
}
