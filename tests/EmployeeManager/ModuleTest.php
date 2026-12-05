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

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Assets;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Module;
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

	public function tear_down() {
		unset( $_GET['view'] );
		delete_option( Settings::OPTION_KEY );
		remove_all_filters( 'storesuite_employees_per_page' );
		remove_all_filters( 'storesuite_activity_log_per_page' );
		parent::tear_down();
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

	public function test_employees_endpoint_is_gated_on_the_manage_employees_area() {
		$module = $this->make_module();

		$this->assertSame( array( 'employees' => 'employees' ), $module->register_query_var( array() ) );
		$this->assertSame( 'not-an-array', $module->register_query_var( 'not-an-array' ) );

		$map = $module->register_endpoint_area( array( 'products' => 'products' ) );
		$this->assertSame( 'products', $map['products'] );
		$this->assertSame( 'manage_employees', $map['employees'] );
	}

	public function test_team_menu_lists_each_view_before_account_details() {
		$menus = $this->make_module()->register_menu(
			array_fill_keys( array( 'dashboard', 'customers', 'inventory', 'edit-account-details', 'logout' ), array() )
		);

		$this->assertSame(
			array( 'dashboard', 'customers', 'inventory', 'employees', 'edit-account-details', 'logout' ),
			array_keys( $menus )
		);
		$this->assertSame( 'storesuite_manage_employees', $menus['employees']['permission'] );
		$this->assertSame( array( 'team-employees', 'team-roles', 'team-activity' ), array_keys( $menus['employees']['submenu'] ) );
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
		$this->assertSame( array( 'key' => 'access_dashboard', 'label' => 'Access dashboard' ), $config['areas'][0] );
		$this->assertSame( array_column( $config['areas'], 'key' ), $config['grantable'], 'A store manager can grant every area.' );
		$this->assertTrue( $config['activityLogEnabled'] );
		$this->assertSame( wp_create_nonce( 'wp_rest' ), $config['nonce'] );
	}
}
