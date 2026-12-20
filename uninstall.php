<?php
/**
 * StoreSuite uninstall routine.
 *
 * Runs when the plugin is deleted from wp-admin. The plugin itself is NOT
 * bootstrapped here:
 *  - Scheduled core WP-Cron hooks and bundled module background schedules
 *    (via `Module\Manager::deactivate_all()`) are always cleared so deleting
 *    the plugin never leaves orphaned background jobs behind.
 *  - Tables, module data, staff roles, pages, metadata, and settings are
 *    preserved by default (matching WooCommerce and Dokan) so reinstalling
 *    never wipes store data. Destructive cleanup runs only when the admin
 *    explicitly enables "Delete all data on uninstall" in General Settings or
 *    defines `STORESUITE_REMOVE_ALL_DATA` as `true`.
 *
 * @package StoreSuite
 */

// Exit if accessed directly or not during an uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$storesuite_autoload = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $storesuite_autoload ) ) {
	require_once $storesuite_autoload;
}

if ( ! defined( 'STORESUITE_DIR' ) ) {
	define( 'STORESUITE_DIR', __DIR__ );
}

if ( ! function_exists( 'storesuite_should_remove_all_data' ) ) {
	/**
	 * Determine whether StoreSuite uninstall should remove all stored data.
	 *
	 * @param bool|null $constant_override Optional override simulating
	 *                                     `STORESUITE_REMOVE_ALL_DATA` in tests.
	 * @return bool
	 */
	function storesuite_should_remove_all_data( $constant_override = null ) {
		$constant_enabled = null === $constant_override
			? ( defined( 'STORESUITE_REMOVE_ALL_DATA' ) && true === STORESUITE_REMOVE_ALL_DATA )
			: (bool) $constant_override;

		if ( $constant_enabled ) {
			return true;
		}

		$storesuite_settings = get_option( 'storesuite_settings', array() );
		return is_array( $storesuite_settings )
			&& isset( $storesuite_settings['storesuite_delete_data_on_uninstall'] )
			&& 'yes' === $storesuite_settings['storesuite_delete_data_on_uninstall'];
	}
}

if ( ! function_exists( 'storesuite_uninstall_site' ) ) {
	/**
	 * Clean up StoreSuite schedules and (when opted in) all StoreSuite data
	 * on the current site.
	 *
	 * @return void
	 */
	function storesuite_uninstall_site() {
		// Always clear core scheduled WP-Cron hooks (safe, non-destructive).
		wp_clear_scheduled_hook( 'storesuite_notifications_cleanup' );
		wp_clear_scheduled_hook( 'storesuite_scheduled_auto_draft_delete' );

		$storesuite_remove_all_data = storesuite_should_remove_all_data();

		// Discover bundled modules only: other active plugins are loaded during
		// an uninstall request, so disable extension registration and directory
		// overrides so each plugin owns cleanup for its own modules.
		$storesuite_manager = null;
		if ( class_exists( \PluginizeLab\StoreSuite\Module\Manager::class ) ) {
			remove_all_actions( \PluginizeLab\StoreSuite\Module\Manager::REGISTRATION_ACTION );
			remove_all_filters( 'storesuite_register_modules' );
			remove_all_filters( 'storesuite_modules_dir' );

			$storesuite_manager = new \PluginizeLab\StoreSuite\Module\Manager();
		}

		if ( ! $storesuite_remove_all_data ) {
			if ( $storesuite_manager ) {
				$storesuite_manager->deactivate_all();
			}
			return;
		}

		if ( $storesuite_manager ) {
			$storesuite_manager->uninstall_all();
		}

		// Delete the StoreSuite Dashboard page created on activation.
		$dashboard_page_id = (int) get_option( 'storesuite_myshopdashboard_page_id' );
		if ( $dashboard_page_id > 0 && 'page' === get_post_type( $dashboard_page_id ) ) {
			wp_delete_post( $dashboard_page_id, true );
		}

		// Drop core plugin tables and clean endpoint options / transients.
		global $wpdb;
		$notifications_table = $wpdb->prefix . 'storesuite_notifications';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching -- Trusted $wpdb prefix + hard-coded table name.
		$wpdb->query( "DROP TABLE IF EXISTS {$notifications_table}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing plugin-owned endpoint options and transients on full uninstall.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( 'storesuite_myshop_' ) . '%',
				$wpdb->esc_like( '_transient_storesuite_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_storesuite_' ) . '%'
			)
		);

		// Remove core post and user metadata.
		delete_metadata( 'post', 0, '_storesuite_stock_notice', '', true );
		delete_metadata( 'user', 0, 'storesuite_profile_picture_id', '', true );
		delete_metadata( 'user', 0, '_storesuite_hidden_columns', '', true );
		delete_metadata( 'user', 0, '_storesuite_saved_filters', '', true );

		// Remove product and order exports that were started but never downloaded:
		// the record on the user, and the CSV file it names in the uploads folder.
		delete_metadata( 'user', 0, '_storesuite_pending_product_export', '', true );
		delete_metadata( 'user', 0, '_storesuite_pending_order_export', '', true );
		$storesuite_exports = glob( trailingslashit( wp_upload_dir()['basedir'] ) . 'storesuite-*-export-*' );
		foreach ( $storesuite_exports ? $storesuite_exports : array() as $storesuite_export ) {
			// `{user ID}-{24 random characters}`, so a downloaded export (named by date) is kept.
			if ( preg_match( '/^storesuite-(product|order)-export-\d+-[A-Za-z0-9]{24}\.csv(\.headers)?$/D', basename( $storesuite_export ) ) ) {
				wp_delete_file( $storesuite_export );
			}
		}

		// Remove core and module-system options.
		delete_option( 'storesuite_settings' );
		delete_option( 'storesuite_active_modules' );
		delete_option( 'storesuite_flush_rewrite_rules' );
		delete_option( 'storesuite_rewrite_version' );
		delete_option( 'storesuite_db_version' );
		delete_option( 'storesuite_sales_recount_cursor' );
		delete_option( 'storesuite_sales_recount_item_cursor' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Remove an interrupted sales repair's scratch table.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'storesuite_sales_recount_items' ) );
		if ( function_exists( 'as_unschedule_all_actions' ) && did_action( 'action_scheduler_init' ) ) {
			as_unschedule_all_actions( 'storesuite_recount_product_sales', null, 'storesuite' );
		}
		delete_option( 'storesuite_myshopdashboard_page_id' );
		delete_option( 'storesuite_notifications_last_id' );
		delete_option( 'storesuite_endpoints_signature' );
		delete_option( 'storesuite_allow_tracking' );
		delete_option( 'storesuite_tracking_last_send' );

		wp_cache_flush();
	}
}

storesuite_uninstall_site();
