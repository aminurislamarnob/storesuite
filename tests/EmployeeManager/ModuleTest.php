<?php
/**
 * Employee Manager Module tests: the dashboard integration filters (query
 * var, endpoint area, menu, endpoint title), the admin icon and Settings
 * section, the shared settings sanitizing, the Team app mount point and the
 * settings the app is given.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EmployeeManager;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\ActivityLogger;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Assets;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\EmployeeManager;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\LoginHandler;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Module;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Settings;
use WP_UnitTestCase;

/**
 * Tests for PluginizeLab\StoreSuite\Modules\EmployeeManager\Module.
 *
 * The module is not activated through the Manager here; a directly
 * constructed instance is enough to test its integration surface.
 */
class ModuleTest extends WP_UnitTestCase {

	/**
	 * Build a module instance pointing at the real bootstrap file.
	 *
	 * @return Module
	 */
	private function make_module() {
		return require STORESUITE_DIR . '/modules/employee-manager/module.php';
	}

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	public function tear_down() {
		unset( $_GET['view'] );
		delete_option( Settings::OPTION_KEY );
		remove_all_filters( 'storesuite_employees_per_page' );
		remove_all_filters( 'storesuite_activity_log_per_page' );
		parent::tear_down();
		// Forget the staff roles a test installed.
		wp_roles()->for_site();
	}

	public function test_module_metadata() {
		$module = $this->make_module();

		$this->assertSame( 'employee-manager', $module->get_slug() );
		$this->assertSame( array( 'woocommerce/woocommerce.php' ), $module->get_requires() );
		$this->assertSame( 'team', $module->get_icon() );
		$this->assertTrue( $module->has_settings() );

		$section = $module->get_settings_section();
		$this->assertSame( 'Team', $section['label'] );
		$this->assertSame( 'Team Settings', $section['title'] );
		$this->assertArrayNotHasKey( 'icon', $section, 'The section inherits the module icon.' );
	}

	public function test_grants_staff_access_and_warns_before_deactivation() {
		$module = $this->make_module();

		$this->assertTrue( $module->grants_staff_access() );
		$this->assertStringContainsString( 'Staff will lose access', $module->get_deactivation_warning() );
	}

	public function test_suspended_employees_stay_signed_out_while_the_module_is_off() {
		$refuse = array( LoginHandler::class, 'refuse_suspended_employee' );
		$module = $this->make_module();

		delete_option( Installer::SCHEMA_VERSION_OPTION );
		$module->boot_always();
		$this->assertFalse( has_filter( 'authenticate', $refuse ), 'Nothing to enforce before the module was ever installed.' );

		update_option( Installer::SCHEMA_VERSION_OPTION, Installer::SCHEMA_VERSION );
		$module->boot_always();
		$this->assertSame( PHP_INT_MAX, has_filter( 'authenticate', $refuse ) );
		$this->assertSame( PHP_INT_MAX, has_filter( 'wp_is_application_passwords_available_for_user', array( LoginHandler::class, 'allow_application_passwords' ) ) );
	}

	public function test_employees_endpoint_is_gated_on_the_permission_of_its_view() {
		$module = $this->make_module();

		$this->assertSame( array( 'employees' => 'employees' ), $module->register_query_var( array() ) );
		$this->assertSame( 'not-an-array', $module->register_query_var( 'not-an-array' ) );

		$map = $module->register_endpoint_area( array( 'products' => array( 'products', 'view' ) ) );
		$this->assertSame( array( 'products', 'view' ), $map['products'] );
		$this->assertSame( array( 'team', 'view' ), $map['employees'] );

		$_GET['view'] = 'roles';
		$this->assertSame( array( 'roles', 'view' ), $module->register_endpoint_area( array() )['employees'] );

		$_GET['view'] = 'activity';
		$this->assertSame( array( 'team', 'view' ), $module->register_endpoint_area( array() )['employees'] );
	}

	public function test_registers_the_team_and_roles_areas() {
		$areas = $this->make_module()->register_areas( array() );

		$this->assertSame( array( 'view', 'create', 'edit', 'delete' ), $areas['team']['actions'] );
		$this->assertSame( array( 'view', 'create', 'edit', 'delete' ), $areas['roles']['actions'] );
		$this->assertSame( 'not-an-array', $this->make_module()->register_areas( 'not-an-array' ) );
	}

	public function test_team_menu_lists_each_view_before_account_details() {
		$menus = $this->make_module()->register_menu(
			array_fill_keys( array( 'dashboard', 'customers', 'inventory', 'edit-account-details', 'logout' ), array() )
		);

		$this->assertSame(
			array( 'dashboard', 'customers', 'inventory', 'employees', 'edit-account-details', 'logout' ),
			array_keys( $menus )
		);
		$this->assertSame( 'storesuite_team_view', $menus['employees']['permission'] );
		$this->assertSame( array( 'team-employees', 'team-roles', 'team-activity' ), array_keys( $menus['employees']['submenu'] ) );
		$this->assertSame(
			array( 'storesuite_team_view', 'storesuite_roles_view', 'storesuite_team_view' ),
			array_values( wp_list_pluck( $menus['employees']['submenu'], 'permission' ) ),
			'Each view is gated on the permission it needs.'
		);
		$this->assertTrue( $menus['employees']['submenu']['team-employees']['default'] );
		$this->assertStringContainsString( 'view=roles', $menus['employees']['submenu']['team-roles']['url'] );
		$this->assertStringContainsString( 'view=activity', $menus['employees']['submenu']['team-activity']['url'] );
	}

	public function test_team_menu_is_appended_without_account_details() {
		$menus = $this->make_module()->register_menu( array_fill_keys( array( 'dashboard', 'logout' ), array() ) );

		$this->assertSame( array( 'dashboard', 'logout', 'employees' ), array_keys( $menus ) );
	}

	public function test_endpoint_title_follows_the_view_query_arg() {
		$module = $this->make_module();

		$this->assertSame( 'Employees', $module->endpoint_title( '' ) );

		$_GET['view'] = 'roles';
		$this->assertSame( 'Roles', $module->endpoint_title( '' ) );

		$_GET['view'] = 'activity';
		$this->assertSame( 'Activity log', $module->endpoint_title( '' ) );

		$_GET['view'] = 'unknown';
		$this->assertSame( 'Employees', $module->endpoint_title( '' ), 'Unknown views fall back to the employee list.' );
	}

	public function test_settings_use_the_shared_schema_sanitizing() {
		$saved = $this->make_module()->update_settings(
			array(
				'enable_activity_log' => 'false',
				'log_retention_days'  => 'abc',
				'max_employees'       => '99999',
				'unknown'             => 'dropped',
			)
		);

		$this->assertFalse( $saved['enable_activity_log'], 'The string "false" turns a toggle off.' );
		$this->assertSame( 90, $saved['log_retention_days'], 'A non-numeric number falls back to its default.' );
		$this->assertSame( 10000, $saved['max_employees'], 'Numbers are clamped to the schema maximum.' );
		$this->assertArrayNotHasKey( 'unknown', $saved );
	}

	/**
	 * The module reads these while it boots, before `init`, when loading
	 * translations triggers WordPress's "called too early" notice.
	 */
	public function test_settings_read_at_boot_translate_nothing() {
		$translated = 0;
		$count      = static function ( $text ) use ( &$translated ) {
			++$translated;
			return $text;
		};
		add_filter( 'gettext', $count );

		$values = array(
			Settings::value( 'enable_activity_log' ),
			Settings::value( 'log_retention_days' ),
			Settings::value( 'max_employees' ),
			Settings::value( 'lock_wp_admin' ),
		);
		remove_filter( 'gettext', $count );

		$this->assertSame( array( true, 90, 0, true ), $values );
		$this->assertSame( 0, $translated );
		$this->assertSame( 'Your team account is ready', Settings::value( 'welcome_email_subject' ) );

		update_option( Settings::OPTION_KEY, array( 'enable_activity_log' => false ) );
		$this->assertFalse( Settings::value( 'enable_activity_log' ), 'A saved value wins over the default.' );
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

	public function test_load_template_renders_nothing_off_the_employees_endpoint() {
		$this->assertSame( '', $this->render_template( array( 'products' => '' ) ) );
	}

	public function test_load_template_shows_no_permission_to_users_without_the_area() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );

		$html = $this->render_template( array( 'employees' => '' ) );

		$this->assertStringContainsString( 'Permission denied', $html );
		$this->assertStringNotContainsString( 'storesuite-team-app', $html );
	}

	public function test_load_template_checks_the_permission_of_the_requested_view() {
		storesuite_tests_select_employee_manager();
		$user = self::factory()->user->create();
		get_user_by( 'id', $user )->add_cap( 'storesuite_access_dashboard' );
		get_user_by( 'id', $user )->add_cap( 'storesuite_roles_view' );
		wp_set_current_user( $user );

		$this->assertStringContainsString( 'Permission denied', $this->render_template( array( 'employees' => '' ) ), 'The employee list needs Team view.' );

		$_GET['view'] = 'roles';
		$this->assertStringContainsString( '<div id="storesuite-team-app"', $this->render_template( array( 'employees' => '' ) ), 'Roles view opens the roles view.' );
	}

	public function test_the_app_config_names_the_users_own_team_and_roles_actions() {
		storesuite_tests_select_employee_manager();
		$module = $this->make_module();
		add_filter( 'storesuite_capability_registry', array( $module, 'register_areas' ) );

		$user = self::factory()->user->create();
		foreach ( array( 'storesuite_access_dashboard', 'storesuite_team_view', 'storesuite_team_edit', 'storesuite_orders_view' ) as $cap ) {
			get_user_by( 'id', $user )->add_cap( $cap );
		}
		wp_set_current_user( $user );

		$config = ( new Assets( '/path', 'https://example.test/module' ) )->get_config();

		$this->assertSame(
			array(
				'team'  => array( 'view', 'edit' ),
				'roles' => array(),
			),
			$config['can']
		);
		$this->assertSame(
			array(
				'orders' => array( 'view' ),
				'team'   => array( 'view', 'edit' ),
			),
			(array) $config['grantable']
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( '{}', wp_json_encode( ( new Assets( '/path', 'https://example.test/module' ) )->get_config()['grantable'] ), 'Nothing grantable is still an object to the app.' );
	}

	public function test_load_template_renders_the_team_app_mount_point_for_managers() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$this->assertStringContainsString( '<div id="storesuite-team-app"', $this->render_template( array( 'employees' => '' ) ) );
	}

	public function test_the_app_config_names_the_view_areas_and_page_sizes() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$_GET['view'] = 'roles';
		add_filter( 'storesuite_employees_per_page', fn() => 500 );
		add_filter( 'storesuite_activity_log_per_page', fn() => 0 );

		$config = ( new Assets( '/path', 'https://example.test/module' ) )->get_config();

		$this->assertSame( 'roles', $config['view'] );
		$this->assertSame( 100, $config['perPage'], 'Page sizes stay within the REST maximum.' );
		$this->assertSame( 1, $config['logPerPage'] );
		$this->assertSame(
			array(
				'key'     => 'products',
				'label'   => 'Products',
				'actions' => array( 'view', 'create', 'edit', 'delete', 'export' ),
			),
			$config['areas'][0]
		);
		$this->assertNotContains( 'access_dashboard', array_column( $config['areas'], 'key' ), 'Dashboard access comes with every role, so it is no area.' );
		$this->assertSame( array_column( $config['areas'], 'actions', 'key' ), (array) $config['grantable'], 'A store manager can grant everything.' );
		$this->assertTrue( $config['activityLogEnabled'] );
		$this->assertSame( wp_create_nonce( 'wp_rest' ), $config['nonce'] );
		$this->assertSame( storesuite_get_navigation_url( 'employees' ), $config['baseUrl'] );
		$this->assertSame(
			array( 'employees', 'activity' ),
			array_keys( $config['emptyImages'] ),
			'The app can switch to either list, so it gets both illustrations.'
		);
	}

	public function test_the_app_config_lists_the_actions_the_activity_log_filters_by() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$actions = ( new Assets( '/path', 'https://example.test/module' ) )->get_config()['activityActions'];

		$this->assertSame(
			array(
				'key'   => 'product.create',
				'label' => 'Product added',
			),
			$actions[0]
		);
		$this->assertContains(
			array(
				'key'   => 'review.approve',
				'label' => 'Review approved',
			),
			$actions
		);
		$this->assertContains(
			array(
				'key'   => 'review_reply.create',
				'label' => 'Reply posted',
			),
			$actions
		);
		$this->assertSame( array_keys( ActivityLogger::action_labels() ), array_column( $actions, 'key' ), 'Every action the feed can be filtered by.' );
	}

	public function test_the_app_config_lists_the_views_the_user_may_switch_to() {
		storesuite_tests_select_employee_manager();
		Roles::install();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$rina = EmployeeManager::create(
			array(
				'email'      => 'rina@example.test',
				'first_name' => 'Rina',
				'role'       => 'storesuite_read_only',
			)
		);
		$_GET['view'] = 'roles';

		$config = ( new Assets( '/path', 'https://example.test/module' ) )->get_config();

		$this->assertSame(
			array(
				array(
					'key'   => 'employees',
					'label' => 'Employees',
				),
				array(
					'key'   => 'roles',
					'label' => 'Roles',
				),
				array(
					'key'   => 'activity',
					'label' => 'Activity log',
				),
			),
			$config['views']
		);
		$this->assertSame(
			array(
				array(
					'id'   => $rina,
					'name' => 'Rina',
				),
			),
			$config['teamMembers'],
			'The activity log can be opened from the roles view, so the team comes along.'
		);

		// Roles view alone opens the roles view, and names no one.
		$user = self::factory()->user->create();
		get_user_by( 'id', $user )->add_cap( 'storesuite_access_dashboard' );
		get_user_by( 'id', $user )->add_cap( 'storesuite_roles_view' );
		wp_set_current_user( $user );

		$config = ( new Assets( '/path', 'https://example.test/module' ) )->get_config();

		$this->assertSame( array( 'roles' ), array_column( $config['views'], 'key' ) );
		$this->assertSame( array(), $config['teamMembers'] );
	}

	public function test_the_activity_log_lists_the_team_and_a_former_member_the_address_asks_for() {
		Roles::install();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$zara   = EmployeeManager::create(
			array(
				'email'      => 'zara@example.test',
				'first_name' => 'Zara',
				'role'       => 'storesuite_read_only',
			)
		);
		$adam   = EmployeeManager::create(
			array(
				'email'      => 'adam@example.test',
				'first_name' => 'Adam',
				'role'       => 'storesuite_read_only',
			)
		);
		$former   = self::factory()->user->create( array( 'display_name' => 'Former Member' ) );
		$stranger = self::factory()->user->create( array( 'display_name' => 'Private Customer' ) );

		// The former member is in the log; the stranger never was.
		$viewer = get_current_user_id();
		wp_set_current_user( $former );
		( new ActivityLogger() )->log( 'product_updated', 'product', 1, 'Edited a product' );
		wp_set_current_user( $viewer );

		$_GET['view']     = 'activity';
		$_GET['employee'] = (string) $stranger;
		$config           = ( new Assets( '/path', 'https://example.test/module' ) )->get_config();
		$this->assertNotContains( 'Private Customer', array_column( $config['teamMembers'], 'name' ), 'Only people in the log are named.' );

		$_GET['employee'] = (string) $former;
		$config           = ( new Assets( '/path', 'https://example.test/module' ) )->get_config();
		unset( $_GET['employee'] );

		$this->assertSame(
			array(
				array(
					'id'   => $adam,
					'name' => 'Adam',
				),
				array(
					'id'   => $zara,
					'name' => 'Zara',
				),
				array(
					'id'   => $former,
					'name' => 'Former Member',
				),
			),
			$config['teamMembers']
		);
		$this->assertSame( add_query_arg( 'view', 'activity', storesuite_get_navigation_url( 'employees' ) ), $config['activityUrl'] );
	}

	/**
	 * Kept LAST: uninstall() drops the module tables (DDL commits the test
	 * transaction), so it re-installs immediately for later tests.
	 */
	public function test_uninstall_unschedules_activity_log_cron_and_cleans_module_data() {
		global $wpdb;

		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );

		Roles::install();
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', ActivityLogger::CRON_HOOK );
		update_option( Settings::OPTION_KEY, array( 'enable_activity_log' => false ) );

		$this->make_module()->uninstall();

		$this->assertFalse( wp_next_scheduled( ActivityLogger::CRON_HOOK ) );
		$this->assertFalse( get_option( Settings::OPTION_KEY ) );
		$this->assertNull( get_role( 'storesuite_read_only' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Installer::employees_table() ) ) );

		Installer::install();
	}
}
