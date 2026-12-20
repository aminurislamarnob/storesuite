<?php
/**
 * Tests for root `uninstall.php`: safe default data preservation (clearing only
 * scheduled hooks) vs opt-in complete cleanup when `storesuite_delete_data_on_uninstall`
 * is `'yes'`.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests;

use PluginizeLab\StoreSuite\Export\ExportCleanup;
use PluginizeLab\StoreSuite\ListTable\ColumnManager;
use PluginizeLab\StoreSuite\ListTable\SavedFilters;
use PluginizeLab\StoreSuite\Module\Manager;
use PluginizeLab\StoreSuite\Modules\Customers\Installer as CustomersInstaller;
use PluginizeLab\StoreSuite\Modules\Customers\Settings as CustomersSettings;
use PluginizeLab\StoreSuite\Modules\EditHistory\Installer as EditHistoryInstaller;
use PluginizeLab\StoreSuite\Modules\EditHistory\Retention as EditHistoryRetention;
use PluginizeLab\StoreSuite\Modules\EditHistory\Settings as EditHistorySettings;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\ActivityLogger;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer as EmployeeInstaller;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\LoginHandler;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles as EmployeeRoles;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Settings as EmployeeSettings;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Emails\Manager as EmailManager;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Installer as InventoryInstaller;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Settings as InventorySettings;
use PluginizeLab\StoreSuite\Modules\InventoryManager\StockLog;
use PluginizeLab\StoreSuite\Modules\ProductReviews\ReviewRepository;
use PluginizeLab\StoreSuite\Modules\ProductReviews\Settings as ReviewSettings;
use PluginizeLab\StoreSuite\Notification\NotificationHooks;
use PluginizeLab\StoreSuite\Notification\NotificationInstaller;
use PluginizeLab\StoreSuite\Order\OrderExportController;
use PluginizeLab\StoreSuite\Product\ProductExportController;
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
		wp_clear_scheduled_hook( ExportCleanup::HOOK );
		wp_clear_scheduled_hook( ActivityLogger::CRON_HOOK );
		wp_clear_scheduled_hook( StockLog::CRON_HOOK );
		wp_clear_scheduled_hook( EmailManager::DIGEST_HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) && class_exists( 'ActionScheduler', false ) && \ActionScheduler::is_initialized() ) {
			as_unschedule_all_actions( StockLog::CRON_HOOK, array(), EmailManager::AS_GROUP );
			as_unschedule_all_actions( EmailManager::DIGEST_HOOK, array(), EmailManager::AS_GROUP );
			as_unschedule_all_actions( EditHistoryRetention::HOOK );
		}
		parent::tear_down();
	}

	/**
	 * Schedule core crons and module crons / Action Scheduler jobs for tests.
	 *
	 * @return void
	 */
	private function seed_all_schedules() {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', NotificationHooks::CLEANUP_HOOK );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'storesuite_scheduled_auto_draft_delete' );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', ExportCleanup::HOOK );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', ActivityLogger::CRON_HOOK );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', StockLog::CRON_HOOK );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', EmailManager::DIGEST_HOOK );

		if ( function_exists( 'as_schedule_recurring_action' ) && class_exists( 'ActionScheduler', false ) && \ActionScheduler::is_initialized() ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, StockLog::CRON_HOOK, array(), EmailManager::AS_GROUP, true );
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, EmailManager::DIGEST_HOOK, array(), EmailManager::AS_GROUP, true );
			EditHistoryRetention::schedule();
			$this->assertNotFalse( as_next_scheduled_action( EditHistoryRetention::HOOK ) );
		}
	}

	/**
	 * Assert that core and module schedules are all cleared.
	 *
	 * @return void
	 */
	private function assert_all_schedules_cleared() {
		$this->assertFalse( wp_next_scheduled( NotificationHooks::CLEANUP_HOOK ) );
		$this->assertFalse( wp_next_scheduled( 'storesuite_scheduled_auto_draft_delete' ) );
		$this->assertFalse( wp_next_scheduled( ExportCleanup::HOOK ) );
		$this->assertFalse( wp_next_scheduled( ActivityLogger::CRON_HOOK ) );
		$this->assertFalse( wp_next_scheduled( StockLog::CRON_HOOK ) );
		$this->assertFalse( wp_next_scheduled( EmailManager::DIGEST_HOOK ) );

		if ( function_exists( 'as_next_scheduled_action' ) && class_exists( 'ActionScheduler', false ) && \ActionScheduler::is_initialized() ) {
			$this->assertFalse( as_next_scheduled_action( StockLog::CRON_HOOK, array(), EmailManager::AS_GROUP ) );
			$this->assertFalse( as_next_scheduled_action( EmailManager::DIGEST_HOOK, array(), EmailManager::AS_GROUP ) );
			$this->assertFalse( as_next_scheduled_action( EditHistoryRetention::HOOK ) );
		}
	}

	public function test_should_remove_all_data_honors_constant_override_and_option() {
		update_option( 'storesuite_settings', array( 'storesuite_delete_data_on_uninstall' => 'no' ) );

		$this->assertFalse( storesuite_should_remove_all_data( false ) );
		$this->assertTrue( storesuite_should_remove_all_data( true ) );

		update_option( 'storesuite_settings', array( 'storesuite_delete_data_on_uninstall' => 'yes' ) );
		$this->assertTrue( storesuite_should_remove_all_data( false ) );
	}

	public function test_default_uninstall_preserves_data_and_clears_core_and_module_schedules() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'StoreSuite Dashboard',
			)
		);

		update_option( 'storesuite_settings', array( 'storesuite_delete_data_on_uninstall' => 'no' ) );
		update_option( Manager::ACTIVE_OPTION, array( 'customers', 'employee-manager' ) );
		update_option( EmployeeSettings::OPTION_KEY, array( 'enable_activity_log' => true ) );
		update_option( 'storesuite_myshopdashboard_page_id', $page_id );
		$this->seed_all_schedules();

		// An export just started: no setting keeps its customer details in the uploads folder.
		$user_id     = self::factory()->user->create();
		$export_file = trailingslashit( wp_upload_dir()['basedir'] ) . 'storesuite-order-export-' . $user_id . '-' . str_repeat( 'aB3', 8 ) . '.csv';
		file_put_contents( $export_file, 'Order ID' );
		file_put_contents( $export_file . '.headers', 'Order ID' );
		update_user_meta( $user_id, OrderExportController::PENDING_EXPORT_META, array( 'filename' => basename( $export_file ) ) );

		storesuite_uninstall_site();

		$this->assertFileDoesNotExist( $export_file );
		$this->assertFileDoesNotExist( $export_file . '.headers' );
		$this->assertSame( '', get_user_meta( $user_id, OrderExportController::PENDING_EXPORT_META, true ) );
		$this->assert_all_schedules_cleared();
		$this->assertSame( array( 'storesuite_delete_data_on_uninstall' => 'no' ), get_option( 'storesuite_settings' ) );
		$this->assertSame( array( 'customers', 'employee-manager' ), get_option( Manager::ACTIVE_OPTION ) );
		$this->assertSame( array( 'enable_activity_log' => true ), get_option( EmployeeSettings::OPTION_KEY ) );
		$this->assertSame( 'page', get_post_type( $page_id ) );
	}

	public function test_plugin_deactivate_clears_core_and_module_schedules_without_losing_active_modules() {
		update_option( Manager::ACTIVE_OPTION, array( 'employee-manager', 'inventory-manager' ) );
		$this->seed_all_schedules();

		pluginizelab_storesuite()->deactivate();

		$this->assert_all_schedules_cleared();
		$this->assertSame( array( 'employee-manager', 'inventory-manager' ), get_option( Manager::ACTIVE_OPTION ) );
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
	 * Drops core and bundled module tables (DDL commits the test transaction),
	 * so it restores every table and role immediately afterwards in `finally`.
	 */
	public function test_opt_in_uninstall_removes_core_and_bundled_module_data() {
		global $wpdb;

		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );

		$page_id    = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$product_id = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => $product_id ) );
		$user_id    = self::factory()->user->create();

		CustomersInstaller::install();
		InventoryInstaller::install();
		EmployeeInstaller::install();
		EditHistoryInstaller::install();
		EmployeeRoles::install();
		LoginHandler::create_page();
		$login_page_id = (int) get_option( LoginHandler::PAGE_OPTION );

		update_option( 'storesuite_settings', array( 'storesuite_delete_data_on_uninstall' => 'yes' ) );
		update_option( Manager::ACTIVE_OPTION, array( 'customers', 'employee-manager', 'inventory-manager', 'product-reviews' ) );
		update_option( 'storesuite_myshopdashboard_page_id', $page_id );
		update_option( 'storesuite_myshop_products_endpoint', 'custom-products' );
		update_option( 'storesuiteXmyshop_keep', 'preserve-me' );
		update_option( 'unrelated_plugin_option', 'preserve-me-too' );
		update_option( 'storesuite_rewrite_version', '1.5.1' );
		update_option( 'storesuite_db_version', '1.5.1' );
		update_option( 'storesuite_notifications_last_id', 5 );
		update_option( 'storesuite_endpoints_signature', 'sig' );
		update_option( 'storesuite_allow_tracking', 'no' );
		update_option( 'storesuite_tracking_last_send', 12345 );
		update_option( CustomersSettings::OPTION_KEY, array( 'include_guests' => true ) );
		update_option( EmployeeSettings::OPTION_KEY, array( 'enable_activity_log' => true ) );
		update_option( InventorySettings::OPTION_KEY, array( 'enable_stock_log' => true ) );
		update_option( ReviewSettings::OPTION_KEY, array( 'allow_store_reply' => true ) );
		update_option( EditHistorySettings::OPTION_KEY, array( 'retention_days' => 30 ) );
		update_option( EmailManager::QUEUE_OPTION, array( 1 ) );
		set_transient( 'storesuite_analytics_preload_abc', 'cached', HOUR_IN_SECONDS );
		set_transient( 'storesuite_ai_img_abc', array( 'mime' => 'image/png' ), HOUR_IN_SECONDS );
		update_post_meta( $product_id, '_storesuite_stock_notice', 'low' );
		update_user_meta( $user_id, 'storesuite_profile_picture_id', 99 );
		update_user_meta( $user_id, ColumnManager::HIDDEN_COLUMNS_META, array( 'products' => array( 'sku' ) ) );
		update_user_meta( $user_id, SavedFilters::META, array( 'products' => array( 'id' => array( 'name' => 'Drafts' ) ) ) );

		// An export that was started but never downloaded, beside a file the
		// store owner put there.
		$uploads     = trailingslashit( wp_upload_dir()['basedir'] );
		$export_file = $uploads . 'storesuite-product-export-' . $user_id . '-' . str_repeat( 'aB3', 8 ) . '.csv';
		$owner_file  = $uploads . 'storesuite-product-export-2026-12-16.csv';
		foreach ( array( $export_file, $export_file . '.headers', $owner_file ) as $file ) {
			file_put_contents( $file, 'ID,Name' );
		}
		update_user_meta( $user_id, ProductExportController::PENDING_EXPORT_META, array( 'filename' => basename( $export_file ) ) );
		$order_export_file = str_replace( 'product-export', 'order-export', $export_file );
		$owner_order_file  = str_replace( 'product-export', 'order-export', $owner_file );
		foreach ( array( $order_export_file, $order_export_file . '.headers', $owner_order_file ) as $file ) {
			file_put_contents( $file, 'Order ID' );
		}
		update_user_meta( $user_id, OrderExportController::PENDING_EXPORT_META, array( 'filename' => basename( $order_export_file ) ) );
		update_comment_meta( $comment_id, ReviewRepository::STORE_REPLY_META, '1' );
		$this->seed_all_schedules();

		try {
			storesuite_uninstall_site();

			$this->assert_all_schedules_cleared();

			$dropped_tables = array(
				NotificationInstaller::get_table_name(),
				CustomersInstaller::notes_table(),
				CustomersInstaller::tags_table(),
				CustomersInstaller::tag_rel_table(),
				CustomersInstaller::identity_table(),
				InventoryInstaller::stock_log_table(),
				EmployeeInstaller::employees_table(),
				EmployeeInstaller::activity_log_table(),
				EditHistoryInstaller::entries_table(),
				EditHistoryInstaller::changes_table(),
			);

			foreach ( $dropped_tables as $table ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ), "Expected {$table} to be dropped." );
			}

			$this->assertNull( get_post( $page_id ) );
			$this->assertNull( get_post( $login_page_id ) );
			$this->assertNull( get_role( 'storesuite_read_only' ) );
			$this->assertFalse( get_option( 'storesuite_settings' ) );
			$this->assertFalse( get_option( Manager::ACTIVE_OPTION ) );
			$this->assertFalse( get_option( 'storesuite_myshop_products_endpoint' ) );
			$this->assertSame( 'preserve-me', get_option( 'storesuiteXmyshop_keep' ) );
			$this->assertSame( 'preserve-me-too', get_option( 'unrelated_plugin_option' ) );
			$this->assertFalse( get_option( 'storesuite_rewrite_version' ) );
			$this->assertFalse( get_option( 'storesuite_db_version' ) );
			$this->assertFalse( get_option( 'storesuite_notifications_last_id' ) );
			$this->assertFalse( get_option( 'storesuite_endpoints_signature' ) );
			$this->assertFalse( get_option( 'storesuite_allow_tracking' ) );
			$this->assertFalse( get_option( 'storesuite_tracking_last_send' ) );
			$this->assertFalse( get_option( LoginHandler::PAGE_OPTION ) );
			$this->assertFalse( get_option( CustomersSettings::OPTION_KEY ) );
			$this->assertFalse( get_option( EmployeeSettings::OPTION_KEY ) );
			$this->assertFalse( get_option( InventorySettings::OPTION_KEY ) );
			$this->assertFalse( get_option( ReviewSettings::OPTION_KEY ) );
			$this->assertFalse( get_option( EditHistorySettings::OPTION_KEY ) );
			$this->assertFalse( get_option( EditHistoryInstaller::SCHEMA_VERSION_OPTION ) );
			$this->assertFalse( get_option( EmailManager::QUEUE_OPTION ) );
			$this->assertFalse( get_transient( 'storesuite_analytics_preload_abc' ) );
			$this->assertFalse( get_transient( 'storesuite_ai_img_abc' ) );
			$this->assertSame( '', get_post_meta( $product_id, '_storesuite_stock_notice', true ) );
			$this->assertSame( '', get_user_meta( $user_id, 'storesuite_profile_picture_id', true ) );
			$this->assertSame( '', get_user_meta( $user_id, ColumnManager::HIDDEN_COLUMNS_META, true ) );
			$this->assertSame( '', get_user_meta( $user_id, SavedFilters::META, true ) );
			$this->assertSame( '', get_user_meta( $user_id, ProductExportController::PENDING_EXPORT_META, true ) );
			$this->assertFileDoesNotExist( $export_file );
			$this->assertFileDoesNotExist( $export_file . '.headers' );
			$this->assertFileExists( $owner_file );
			$this->assertSame( '', get_user_meta( $user_id, OrderExportController::PENDING_EXPORT_META, true ) );
			$this->assertFileDoesNotExist( $order_export_file );
			$this->assertFileDoesNotExist( $order_export_file . '.headers' );
			$this->assertFileExists( $owner_order_file );
			$this->assertSame( '', get_comment_meta( $comment_id, ReviewRepository::STORE_REPLY_META, true ) );
		} finally {
			array_map( 'wp_delete_file', array( $export_file, $export_file . '.headers', $owner_file ) );
			array_map( 'wp_delete_file', array( $order_export_file, $order_export_file . '.headers', $owner_order_file ) );
			delete_option( 'storesuiteXmyshop_keep' );
			delete_option( 'unrelated_plugin_option' );
			delete_option( 'storesuite_settings' );
			NotificationInstaller::create_table();
			CustomersInstaller::install();
			InventoryInstaller::install();
			EmployeeInstaller::install();
			EditHistoryInstaller::install();
			EmployeeRoles::install();
		}
	}
}
