<?php
/**
 * Employee Manager module entry point.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EmployeeManager;

use PluginizeLab\StoreSuite\Abstracts\Module as BaseModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role-based staff access module.
 *
 * On activation it creates the employees + activity-log tables and the four
 * predefined staff roles. While active it enforces per-area permissions across
 * the dashboard and adds a frontend login and a per-employee activity log. The
 * Team screens (employees, roles, activity log) are a React app (see
 * modules/employee-manager/src/) fed by RestController.
 */
class Module extends BaseModule {

	const ENDPOINT = 'employees';
	const AREA     = 'manage_employees';

	/**
	 * Team views on the `/employees/` endpoint, switched by `?view=`.
	 */
	const VIEWS = array( 'employees', 'roles', 'activity' );

	/**
	 * {@inheritDoc}
	 */
	public function get_slug() {
		return 'employee-manager';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return __( 'Employee Manager', 'storesuite' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Add staff accounts with predefined or custom roles and granular permissions, a frontend-only login, and a per-employee activity log.', 'storesuite' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_requires() {
		return array( 'woocommerce/woocommerce.php' );
	}

	/**
	 * One-shot setup: schema + roles. The Manager flags a rewrite flush after
	 * this returns so the `/employees` endpoint is routable next request.
	 *
	 * @return void
	 */
	public function activate() {
		Installer::install();
		Roles::install();
		LoginHandler::create_page();
	}

	/**
	 * Boot hooks for an active module. Runs on `storesuite_loaded`.
	 *
	 * @return void
	 */
	public function boot() {
		Installer::maybe_upgrade();

		add_action( 'init', array( $this, 'register_endpoint' ) );
		add_filter( 'storesuite_query_var_filter', array( $this, 'register_query_var' ) );
		// After Customer CRM (20) and Inventory Manager (25), so Team follows their items.
		add_filter( 'storesuite_dashboard_menus', array( $this, 'register_menu' ), 30 );
		add_action( 'storesuite_load_custom_template', array( $this, 'load_template' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_filter( 'storesuite_endpoint_capability_map', array( $this, 'register_endpoint_area' ) );
		add_filter( 'storesuite_endpoint_' . self::ENDPOINT . '_title', array( $this, 'endpoint_title' ) );

		( new Assets( $this->get_path(), $this->get_url() ) )->register();
		( new ActivityLogger() )->register();
		( new PermissionsEnforcer() )->register();
		( new LoginHandler() )->register();
		( new WelcomeEmail() )->register();
	}

	/**
	 * One-shot teardown when the module is deactivated (non-destructive: keeps
	 * data and roles, clears the scheduled log purge only).
	 *
	 * @return void
	 */
	public function deactivate() {
		ActivityLogger::unschedule();
	}

	/**
	 * Register the Team REST routes.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		( new RestController() )->register_routes();
	}

	/**
	 * Render the Team app's mount point on the `/employees/` endpoint.
	 *
	 * The app shows the view named by the `view` query arg (employees list,
	 * roles editor or activity log), each listed under Team in the sidebar.
	 *
	 * @param array $query_vars Current WP query vars.
	 * @return void
	 */
	public function load_template( $query_vars ) {
		if ( ! is_array( $query_vars ) || ! isset( $query_vars[ self::ENDPOINT ] ) ) {
			return;
		}

		if ( ! storesuite_current_user_can( self::AREA ) ) {
			storesuite_get_template_part( 'global/no-permission' );
			return;
		}

		$template = $this->get_path() . '/templates/team.php';

		if ( file_exists( $template ) ) {
			include $template;
		}
	}

	/**
	 * The Team view the request asks for; unknown views fall back to the
	 * employee list.
	 *
	 * @return string One of self::VIEWS.
	 */
	public static function get_current_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view switch.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';

		return in_array( $view, self::VIEWS, true ) ? $view : 'employees';
	}

	/**
	 * Page title (and breadcrumb leaf) for the active Team view.
	 *
	 * @param string $title Incoming title (empty for this endpoint).
	 * @return string
	 */
	public function endpoint_title( $title ) {
		$titles = array(
			'employees' => __( 'Employees', 'storesuite' ),
			'roles'     => __( 'Roles', 'storesuite' ),
			'activity'  => __( 'Activity log', 'storesuite' ),
		);

		return $titles[ self::get_current_view() ];
	}

	/**
	 * Gate the `/employees/` endpoint on the manage-employees area.
	 *
	 * @param array $map Query var => area.
	 * @return array
	 */
	public function register_endpoint_area( $map ) {
		if ( is_array( $map ) ) {
			$map[ self::ENDPOINT ] = self::AREA;
		}
		return $map;
	}

	/**
	 * Keep the Team bundle on the dashboard: the base class would also load
	 * `assets/build/script.js` on the wp-admin Settings screen.
	 *
	 * @return void
	 */
	public function enqueue_admin_assets() {}

	/**
	 * Register the `/employees` rewrite endpoint.
	 *
	 * @return void
	 */
	public function register_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_PAGES );
	}

	/**
	 * Expose the endpoint to the StoreSuite Rewrites helper.
	 *
	 * @param array $vars Existing query vars.
	 * @return array
	 */
	public function register_query_var( $vars ) {
		if ( is_array( $vars ) ) {
			$vars[ self::ENDPOINT ] = self::ENDPOINT;
		}
		return $vars;
	}

	/**
	 * Add a "Team" item with one submenu entry per view, right before
	 * Account details (so after the Customers and Inventory items); without
	 * Account details it goes last.
	 *
	 * @param array $menus Existing menu definitions.
	 * @return array
	 */
	public function register_menu( $menus ) {
		if ( ! is_array( $menus ) ) {
			return $menus;
		}

		$url        = storesuite_get_navigation_url( self::ENDPOINT );
		$permission = Capabilities::cap_for_area( self::AREA );
		$submenu    = array();
		$labels     = array(
			'employees' => __( 'Employees', 'storesuite' ),
			'roles'     => __( 'Roles', 'storesuite' ),
			'activity'  => __( 'Activity log', 'storesuite' ),
		);

		foreach ( $labels as $view => $label ) {
			$submenu[ 'team-' . $view ] = array(
				'title'      => $label,
				'url'        => 'employees' === $view ? $url : add_query_arg( 'view', $view, $url ),
				'permission' => $permission,
				'endpoint'   => self::ENDPOINT,
				'view'       => $view,
				'default'    => 'employees' === $view,
			);
		}

		$menu = array(
			'title'      => __( 'Team', 'storesuite' ),
			'url'        => $url,
			'permission' => $permission,
			'icon'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"><path d="M7.5,13A4.5,4.5,0,1,1,12,8.5,4.505,4.505,0,0,1,7.5,13Zm0-7A2.5,2.5,0,1,0,10,8.5,2.5,2.5,0,0,0,7.5,6ZM15,23V22.5a7.5,7.5,0,0,0-15,0V23a1,1,0,0,0,2,0V22.5a5.5,5.5,0,0,1,11,0V23a1,1,0,0,0,2,0Zm9-5a7.008,7.008,0,0,0-11.667-5.217,1,1,0,1,0,1.334,1.49A5,5,0,0,1,22,18a1,1,0,0,0,2,0ZM17.5,9A4.5,4.5,0,1,1,22,4.5,4.505,4.505,0,0,1,17.5,9Zm0-7A2.5,2.5,0,1,0,20,4.5,2.5,2.5,0,0,0,17.5,2Z"/></svg>',
			'submenu'    => $submenu,
		);

		$position = array_search( 'edit-account-details', array_keys( $menus ), true );
		if ( false === $position ) {
			$menus[ self::ENDPOINT ] = $menu;
			return $menus;
		}

		return array_slice( $menus, 0, $position, true )
			+ array( self::ENDPOINT => $menu )
			+ array_slice( $menus, $position, null, true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_settings() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon() {
		return 'team';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_settings_section() {
		return array(
			'label'       => __( 'Team', 'storesuite' ),
			'title'       => __( 'Team Settings', 'storesuite' ),
			'description' => __( 'Configure the employee activity log, staff limits, the welcome email and wp-admin access.', 'storesuite' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_settings_schema() {
		return Settings::get_schema();
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_settings() {
		return Settings::get();
	}

	/**
	 * {@inheritDoc}
	 */
	public function update_settings( array $data ) {
		return Settings::update( $data );
	}

	/**
	 * Permanent teardown: drop tables and remove the staff roles (reassigning
	 * holders to `customer`). Runs from the plugin's root uninstall.php.
	 *
	 * @return void
	 */
	public function uninstall() {
		Roles::remove_all();
		Installer::uninstall();
		LoginHandler::remove_page();
		delete_option( Settings::OPTION_KEY );
	}
}
