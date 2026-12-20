<?php
/**
 * Inventory Manager Module tests: metadata, the dashboard integration filters
 * (query var, capability map, menu, endpoint title), the settings surface,
 * template permission gating, and uninstall.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\InventoryManager;

use PluginizeLab\StoreSuite\Module\ScheduledActions;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Emails\Manager as EmailManager;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Installer;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Module;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Settings;
use WP_UnitTestCase;

/**
 * Tests for PluginizeLab\StoreSuite\Modules\InventoryManager\Module.
 *
 * The module is not activated through the Manager here; a directly
 * constructed instance is enough to test its pure integration surface.
 */
class ModuleTest extends WP_UnitTestCase {

	/**
	 * Build a module instance pointing at the real bootstrap file.
	 *
	 * @return Module
	 */
	private function make_module() {
		return new Module( STORESUITE_DIR . '/modules/inventory-manager/module.php' );
	}

	public function test_module_metadata() {
		$module = $this->make_module();

		$this->assertSame( 'inventory-manager', $module->get_slug() );
		$this->assertNotEmpty( $module->get_name() );
		$this->assertSame( array( 'woocommerce/woocommerce.php' ), $module->get_requires() );
		$this->assertTrue( $module->has_settings() );
		$this->assertSame( Settings::get_schema(), $module->get_settings_schema() );
	}

	public function test_dashboard_integration_filters_merge_and_pass_through_bad_input() {
		$module = $this->make_module();

		$this->assertSame(
			array(
				'existing'  => 'existing',
				'inventory' => 'inventory',
			),
			$module->register_query_var( array( 'existing' => 'existing' ) )
		);
		$this->assertSame( 'not-an-array', $module->register_query_var( 'not-an-array' ) );

		$map = $module->register_endpoint_area( array( 'products' => array( 'products', 'view' ) ) );
		$this->assertSame( array( 'inventory', 'view' ), $map['inventory'] );

		$areas = $module->register_capability( array() );
		$this->assertSame( array( 'view', 'edit', 'export' ), $areas['inventory']['actions'], 'Export is granted on its own, apart from view and edit.' );
	}

	public function test_menu_entry_contains_both_views_gated_on_the_inventory_capability() {
		$menus = $this->make_module()->register_menu( array() );

		$this->assertArrayHasKey( 'inventory', $menus );
		$this->assertSame( 'storesuite_inventory_view', $menus['inventory']['permission'] );
		$this->assertArrayHasKey( 'stock-list', $menus['inventory']['submenu'] );
		$this->assertArrayHasKey( 'movement-log', $menus['inventory']['submenu'] );
		$this->assertStringContainsString( 'view=log', $menus['inventory']['submenu']['movement-log']['url'] );
	}

	public function test_menu_entry_follows_customers() {
		$menus = $this->make_module()->register_menu(
			array_fill_keys( array( 'dashboard', 'analytics', 'customers', 'edit-account-details', 'logout' ), array() )
		);

		$this->assertSame(
			array( 'dashboard', 'analytics', 'customers', 'inventory', 'edit-account-details', 'logout' ),
			array_keys( $menus )
		);
	}

	public function test_menu_entry_takes_the_customers_place_without_customer_crm() {
		$menus = $this->make_module()->register_menu(
			array_fill_keys( array( 'dashboard', 'analytics', 'edit-account-details', 'logout' ), array() )
		);

		$this->assertSame(
			array( 'dashboard', 'analytics', 'inventory', 'edit-account-details', 'logout' ),
			array_keys( $menus )
		);
	}

	public function test_menu_entry_is_appended_when_neither_anchor_exists() {
		$menus = $this->make_module()->register_menu( array_fill_keys( array( 'dashboard', 'logout' ), array() ) );

		$this->assertSame( array( 'dashboard', 'logout', 'inventory' ), array_keys( $menus ) );
	}

	public function test_endpoint_title_follows_the_view_query_arg() {
		$module = $this->make_module();

		$this->assertSame( 'Stock list', $module->endpoint_title( '' ) );

		$_GET['view'] = 'log';
		$this->assertSame( 'Movement log', $module->endpoint_title( '' ) );

		$_GET['view'] = 'unknown';
		$this->assertSame( 'Stock list', $module->endpoint_title( '' ), 'Unknown views fall back to the stock list.' );

		unset( $_GET['view'] );
	}

	public function test_filtered_page_sizes_stay_within_rest_bounds() {
		add_filter( 'storesuite_inventory_per_page', static function () { return 150; } );
		add_filter( 'storesuite_stock_log_per_page', '__return_zero' );
		$config = $this->make_module()->get_app_config();
		$this->assertSame( 100, $config['perPage'] );
		$this->assertSame( 1, $config['logPerPage'] );
	}

	public function test_the_app_config_names_both_views_for_switching_in_place() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$config = $this->make_module()->get_app_config();

		$this->assertSame( storesuite_get_navigation_url( 'inventory' ), $config['baseUrl'] );
		$this->assertSame(
			array(
				array(
					'key'   => 'list',
					'label' => 'Stock list',
				),
				array(
					'key'   => 'log',
					'label' => 'Movement log',
				),
			),
			$config['views'],
			'Both views need Inventory view, so the app may switch to either.'
		);

		$menus = $this->make_module()->register_menu( array() );
		$this->assertSame(
			array_column( $config['views'], 'label' ),
			array_values( wp_list_pluck( $menus['inventory']['submenu'], 'title' ) ),
			'The sidebar names the views as the title does.'
		);
	}

	public function test_the_app_config_names_every_log_type_for_the_type_filter() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$config = $this->make_module()->get_app_config();

		$this->assertSame(
			array(
				array(
					'key'   => 'manual',
					'label' => 'Manual edit',
				),
				array(
					'key'   => 'bulk',
					'label' => 'Bulk update',
				),
				array(
					'key'   => 'adjustment',
					'label' => 'Changed elsewhere',
				),
				array(
					'key'   => 'order_reduce',
					'label' => 'Order placed',
				),
				array(
					'key'   => 'order_restore',
					'label' => 'Order cancelled or refunded',
				),
				array(
					'key'   => 'status',
					'label' => 'Status change',
				),
			),
			$config['logTypes']
		);
	}

	/**
	 * Render load_template() output for the current user.
	 *
	 * @param array $query_vars Query vars to pass.
	 * @return string
	 */
	private function render_template( array $query_vars ) {
		ob_start();
		$this->make_module()->load_template( $query_vars );
		return ob_get_clean();
	}

	public function test_load_template_renders_nothing_off_the_inventory_endpoint() {
		$this->assertSame( '', $this->render_template( array( 'products' => '' ) ) );
	}

	public function test_load_template_shows_no_permission_to_users_without_the_area() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );

		$this->assertStringContainsString( 'Permission denied', $this->render_template( array( 'inventory' => '' ) ) );
	}

	public function test_load_template_renders_the_inventory_screen_for_managers() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$html = $this->render_template( array( 'inventory' => '' ) );

		$this->assertNotSame( '', $html );
		$this->assertStringNotContainsString( 'Permission denied', $html );
	}

	public function test_the_bell_link_is_changed_only_for_stock_notices_users_can_open_in_inventory() {
		$module = $this->make_module();
		$row    = static function ( $type ) {
			return (object) array(
				'type'      => $type,
				'object_id' => 5,
			);
		};
		$notice = array(
			'type' => 'low_stock',
			'url'  => 'http://example.org/edit-product/5',
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( $notice, $module->link_stock_notification( $notice, $row( 'low_stock' ) ), 'Without Inventory view the notice keeps its link.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$review = array(
			'type' => 'product_review',
			'url'  => 'http://example.org/review',
		);
		$this->assertSame( $review, $module->link_stock_notification( $review, $row( 'product_review' ) ), 'Other notices are left alone.' );
		$gone = array(
			'type' => 'out_of_stock',
			'url'  => '',
		);
		$this->assertSame( $gone, $module->link_stock_notification( $gone, $row( 'out_of_stock' ) ), 'A notice for a deleted product stays without a link.' );
	}

	public function test_activate_stamps_the_schema_version() {
		delete_option( Installer::SCHEMA_VERSION_OPTION );

		// The table already exists (bootstrap), so activate() is DDL-free here.
		$this->make_module()->activate();

		$this->assertSame( Installer::SCHEMA_VERSION, get_option( Installer::SCHEMA_VERSION_OPTION ) );
	}

	public function test_deactivate_clears_the_scheduled_actions() {
		$module = $this->make_module();
		$module->deactivate();

		if ( function_exists( 'as_next_scheduled_action' ) ) {
			$this->assertFalse( as_next_scheduled_action( EmailManager::DIGEST_HOOK, array(), EmailManager::AS_GROUP ) );
		}
		$this->assertFalse( wp_next_scheduled( EmailManager::DIGEST_HOOK ) );
	}

	public function test_cancel_via_sql_cancels_matching_hook_and_group_only() {
		if ( ! function_exists( 'as_schedule_recurring_action' ) || ! class_exists( 'ActionScheduler', false ) || ! \ActionScheduler::is_initialized() ) {
			$this->markTestSkipped( 'Action Scheduler is required to test the SQL action-cancellation fallback.' );
		}

		as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, EmailManager::DIGEST_HOOK, array(), EmailManager::AS_GROUP, true );
		as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, 'storesuite_unrelated_sql_test_hook', array(), EmailManager::AS_GROUP, true );
		as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, EmailManager::DIGEST_HOOK, array(), 'other-group', true );

		try {
			ScheduledActions::cancel_via_sql( EmailManager::DIGEST_HOOK, EmailManager::AS_GROUP );

			$this->assertFalse( as_next_scheduled_action( EmailManager::DIGEST_HOOK, array(), EmailManager::AS_GROUP ) );
			$this->assertNotFalse( as_next_scheduled_action( 'storesuite_unrelated_sql_test_hook', array(), EmailManager::AS_GROUP ) );
			$this->assertNotFalse( as_next_scheduled_action( EmailManager::DIGEST_HOOK, array(), 'other-group' ) );
		} finally {
			as_unschedule_all_actions( 'storesuite_unrelated_sql_test_hook', array(), EmailManager::AS_GROUP );
			as_unschedule_all_actions( EmailManager::DIGEST_HOOK, array(), 'other-group' );
		}
	}

	/**
	 * Kept LAST: uninstall() drops the stock-log table (DDL commits the test
	 * transaction), so it re-installs immediately and creates no other data.
	 */
	public function test_uninstall_drops_the_table_and_deletes_every_module_option() {
		global $wpdb;

		// The WP test framework rewrites DROP TABLE → DROP TEMPORARY TABLE via
		// a 'query' filter, which would leave the real table in place; detach
		// the rewrites so uninstall() runs its actual DDL.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );

		update_option( Settings::OPTION_KEY, array( 'enable_stock_log' => false ) );
		update_option( EmailManager::QUEUE_OPTION, array( 1 ) );
		update_option( EmailManager::ALERT_SETTINGS_OPTION, array( 'enabled' => 'yes' ) );
		update_option( EmailManager::DIGEST_SETTINGS_OPTION, array( 'enabled' => 'yes' ) );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', \PluginizeLab\StoreSuite\Modules\InventoryManager\StockLog::CRON_HOOK );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', EmailManager::DIGEST_HOOK );

		$this->make_module()->uninstall();

		$this->assertFalse( wp_next_scheduled( \PluginizeLab\StoreSuite\Modules\InventoryManager\StockLog::CRON_HOOK ) );
		$this->assertFalse( wp_next_scheduled( EmailManager::DIGEST_HOOK ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Installer::stock_log_table() ) ) );
		$this->assertFalse( get_option( Installer::SCHEMA_VERSION_OPTION ) );
		$this->assertFalse( get_option( Settings::OPTION_KEY ) );
		$this->assertFalse( get_option( EmailManager::QUEUE_OPTION ) );
		$this->assertFalse( get_option( EmailManager::ALERT_SETTINGS_OPTION ) );
		$this->assertFalse( get_option( EmailManager::DIGEST_SETTINGS_OPTION ) );

		// Restore the table for the rest of the suite; the options above were
		// deleted for real (the DROP committed this test's transaction), which
		// is fine — tests treat absent options as the clean state.
		Installer::install();
	}
}
