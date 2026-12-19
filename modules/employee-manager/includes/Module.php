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
 * predefined staff roles. While active it registers the Team and Roles
 * permission areas, enforces staff permissions across the dashboard, and adds
 * a frontend login and a per-employee activity log. The
 * Team screens (employees, roles, activity log) are a React app (see
 * modules/employee-manager/src/) fed by RestController.
 */
class Module extends BaseModule {

	const ENDPOINT = 'employees';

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

		// Rebuilding the ready-made roles needs core's helper functions,
		// which load on `init` 4, and translated role names.
		if ( did_action( 'init' ) ) {
			Roles::maybe_upgrade();
		} else {
			add_action( 'init', array( Roles::class, 'maybe_upgrade' ), 5 );
		}

		add_action( 'init', array( $this, 'register_endpoint' ) );
		add_filter( 'storesuite_query_var_filter', array( $this, 'register_query_var' ) );
		// After Customer CRM (20) and Inventory Manager (25), so Team follows their items.
		add_filter( 'storesuite_dashboard_menus', array( $this, 'register_menu' ), 30 );
		add_action( 'storesuite_load_custom_template', array( $this, 'load_template' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_filter( 'storesuite_endpoint_capability_map', array( $this, 'register_endpoint_area' ) );
		add_filter( 'storesuite_capability_registry', array( $this, 'register_areas' ) );
		add_filter( 'storesuite_permission_list', array( $this, 'register_permission_list' ) );
		add_filter( 'storesuite_endpoint_' . self::ENDPOINT . '_title', array( $this, 'endpoint_title' ) );

		( new Assets( $this->get_path(), $this->get_url() ) )->register();
		( new ActivityLogger() )->register();
		( new PermissionsEnforcer() )->register();
		( new LoginHandler() )->register();
		( new WelcomeEmail() )->register();
	}

	/**
	 * Keep suspended employees signed out while the module is off, once it
	 * has been set up.
	 *
	 * @return void
	 */
	public function boot_always() {
		if ( get_option( Installer::SCHEMA_VERSION_OPTION ) ) {
			LoginHandler::register_authentication();
		}
	}

	/**
	 * Staff accounts reach the dashboard only while this module is active.
	 *
	 * @return bool
	 */
	public function grants_staff_access() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_deactivation_warning() {
		return __( 'Staff will lose access to StoreSuite until you reactivate Employee Manager.', 'storesuite' );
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
	 * This request's view decides the permission check; the app then
	 * switches between the views the user may open without a page load.
	 *
	 * @param array $query_vars Current WP query vars.
	 * @return void
	 */
	public function load_template( $query_vars ) {
		if ( ! is_array( $query_vars ) || ! isset( $query_vars[ self::ENDPOINT ] ) ) {
			return;
		}

		if ( ! self::can_open_view( self::get_current_view() ) ) {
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
	 * The Team views and their names, in menu order.
	 *
	 * @return array<string,string> View key => label.
	 */
	public static function view_labels() {
		return array(
			'employees' => __( 'Employees', 'storesuite' ),
			'roles'     => __( 'Roles', 'storesuite' ),
			'activity'  => __( 'Activity log', 'storesuite' ),
		);
	}

	/**
	 * Page title (and breadcrumb leaf) for the active Team view.
	 *
	 * @param string $title Incoming title (empty for this endpoint).
	 * @return string
	 */
	public function endpoint_title( $title ) {
		return self::view_labels()[ self::get_current_view() ];
	}

	/**
	 * The permission each Team view needs: the employee list and the
	 * activity log need Team view, the roles view Roles view.
	 *
	 * @param string $view One of self::VIEWS.
	 * @return array{0:string,1:string} Area and action.
	 */
	public static function view_permission( $view ) {
		return 'roles' === $view ? array( 'roles', 'view' ) : array( 'team', 'view' );
	}

	/**
	 * Whether the current user may open a Team view.
	 *
	 * @param string $view One of self::VIEWS.
	 * @return bool
	 */
	public static function can_open_view( $view ) {
		list( $area, $action ) = self::view_permission( $view );

		return storesuite_current_user_can( $area, $action );
	}

	/**
	 * Gate the `/employees/` endpoint on the permission its current view needs.
	 *
	 * @param array $map Query var => array( area, action ).
	 * @return array
	 */
	public function register_endpoint_area( $map ) {
		if ( is_array( $map ) ) {
			$map[ self::ENDPOINT ] = self::view_permission( self::get_current_view() );
		}
		return $map;
	}

	/**
	 * Register the Team and Roles permission areas.
	 *
	 * @param array $areas Area key => definition.
	 * @return array
	 */
	public function register_areas( $areas ) {
		if ( ! is_array( $areas ) ) {
			return $areas;
		}

		$areas['team']  = array(
			'label'   => __( 'Team', 'storesuite' ),
			'actions' => array( 'view', 'create', 'edit', 'delete' ),
			'order'   => 110,
		);
		$areas['roles'] = array(
			'label'   => __( 'Roles', 'storesuite' ),
			'actions' => array( 'view', 'create', 'edit', 'delete' ),
			'order'   => 120,
		);

		return $areas;
	}

	/**
	 * Describe what the Team page and routes need (see Permission\PermissionList).
	 *
	 * @param array $entries Key => entry.
	 * @return array
	 */
	public function register_permission_list( $entries ) {
		if ( ! is_array( $entries ) ) {
			return $entries;
		}

		$base     = 'storesuite/v1/employees';
		$employee = $base . '/(?P<id>\\d+)';
		$role     = $base . '/roles/(?P<slug>[a-z0-9_]+)';

		$entries[ 'endpoint:' . self::ENDPOINT ] = array(
			'variants' => array(
				array(
					'label'   => 'employee list',
					'request' => array(),
					'needs'   => 'team.view',
				),
				array(
					'label'   => 'roles',
					'request' => array( 'view' => 'roles' ),
					'needs'   => 'roles.view',
				),
				array(
					'label'   => 'activity log',
					'request' => array( 'view' => 'activity' ),
					'needs'   => 'team.view',
				),
			),
		);

		$routes = array(
			'GET /' . $base                    => 'team.view',
			'POST /' . $base                   => 'team.create',
			'GET /' . $base . '/roles'         => array( 'any' => array( 'roles.view', 'team.create', 'team.edit' ) ),
			'POST /' . $base . '/roles'        => 'roles.create',
			'POST,PUT,PATCH /' . $role         => 'roles.edit',
			'DELETE /' . $role                 => 'roles.delete',
			'GET /' . $base . '/activity'      => 'team.view',
		);

		foreach ( $routes as $route => $needs ) {
			$entries[ 'rest:' . $route ] = array( 'needs' => $needs );
		}

		$employee_actions = array(
			'POST,PUT,PATCH /' . $employee   => 'team.edit',
			'DELETE /' . $employee           => 'team.delete',
			'POST /' . $employee . '/invite' => 'team.edit',
		);
		foreach ( $employee_actions as $route => $action ) {
			$entries[ 'rest:' . $route ] = array(
				'variants' => array(
					array(
						'label'   => 'target role',
						'request' => array( 'id' => '@employee' ),
						'needs'   => array( 'all' => array( $action, 'orders.view' ) ),
					),
				),
			);
		}

		// Employees sign in and set their first password while signed out.
		$entries['form:LoginHandler::maybe_handle_login']          = array( 'needs' => 'public' );
		$entries['form:LoginHandler::maybe_handle_password_setup'] = array( 'needs' => 'public' );

		return $entries;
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
	 * Account details it goes last. Each view is gated on the permission it
	 * needs, so someone holding only Roles view still reaches Roles.
	 *
	 * @param array $menus Existing menu definitions.
	 * @return array
	 */
	public function register_menu( $menus ) {
		if ( ! is_array( $menus ) ) {
			return $menus;
		}

		$url     = storesuite_get_navigation_url( self::ENDPOINT );
		$submenu = array();

		foreach ( self::view_labels() as $view => $label ) {
			$submenu[ 'team-' . $view ] = array(
				'title'      => $label,
				'url'        => 'employees' === $view ? $url : add_query_arg( 'view', $view, $url ),
				'permission' => storesuite_permission_cap( ...self::view_permission( $view ) ),
				'endpoint'   => self::ENDPOINT,
				'view'       => $view,
				'default'    => 'employees' === $view,
			);
		}

		$menu = array(
			'title'      => __( 'Team', 'storesuite' ),
			'url'        => $url,
			'permission' => storesuite_permission_cap( 'team' ),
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
	public function get_video_url() {
		return 'https://www.youtube.com/watch?v=UzBZsLvicqI&list=PLRXm-XxYUr5g';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_doc_url() {
		return 'https://storesuite.dev/docs/team/';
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
		ActivityLogger::unschedule();
		Roles::remove_all();
		Installer::uninstall();
		LoginHandler::remove_page();
		delete_option( Settings::OPTION_KEY );
	}
}
