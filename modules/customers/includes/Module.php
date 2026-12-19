<?php
/**
 * Customer CRM module entry point.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\Customers;

use PluginizeLab\StoreSuite\Abstracts\Module as BaseModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer CRM module: a WooCommerce-admin React list + profile view shipped to
 * the frontend dashboard (like Analytics), backed by module-owned notes and
 * tags. Registers the `customers` permission area: view, create (add a
 * customer), edit (profile, notes and tags) and export.
 */
class Module extends BaseModule {

	const ENDPOINT = 'customers';
	const AREA     = 'customers';

	/**
	 * {@inheritDoc}
	 */
	public function get_slug() {
		return 'customers';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return __( 'Customer CRM', 'storesuite' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'A searchable customer list with a per-customer profile: purchase history, lifetime value, internal notes and tags.', 'storesuite' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_requires() {
		return array( 'woocommerce/woocommerce.php' );
	}

	/**
	 * One-shot setup: create the CRM tables.
	 *
	 * @return void
	 */
	public function activate() {
		Installer::install();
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
		add_filter( 'storesuite_endpoint_customers_title', array( $this, 'get_endpoint_title' ) );
		add_filter( 'storesuite_dashboard_menus', array( $this, 'register_menu' ), 20 );
		add_action( 'storesuite_load_custom_template', array( $this, 'load_template' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		// Register the permission area so the shortcode gate and the employee
		// role editor both know about it.
		add_filter( 'storesuite_endpoint_capability_map', array( $this, 'register_endpoint_area' ) );
		add_filter( 'storesuite_capability_registry', array( $this, 'register_capability' ) );
		add_filter( 'storesuite_permission_list', array( $this, 'register_permission_list' ) );

		( new Assets() )->register();
	}

	/**
	 * Register the `/customers/` rewrite endpoint.
	 *
	 * @return void
	 */
	public function register_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_PAGES );
	}

	/**
	 * Expose the endpoint to the Rewrites helper.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public function register_query_var( $vars ) {
		if ( is_array( $vars ) ) {
			$vars[ self::ENDPOINT ] = self::ENDPOINT;
		}
		return $vars;
	}

	/**
	 * Provide the title for the shared dashboard header.
	 *
	 * @return string
	 */
	public function get_endpoint_title() {
		return __( 'Customers', 'storesuite' );
	}

	/**
	 * Map the customers endpoint to its permission area for the core shortcode
	 * gate.
	 *
	 * @param array $map Endpoint => area.
	 * @return array
	 */
	public function register_endpoint_area( $map ) {
		if ( is_array( $map ) ) {
			$map[ self::ENDPOINT ] = array( self::AREA, 'view' );
		}
		return $map;
	}

	/**
	 * Register the Customers permission area (for the role editor and checks).
	 *
	 * @param array $areas Area key => definition.
	 * @return array
	 */
	public function register_capability( $areas ) {
		if ( is_array( $areas ) ) {
			$areas[ self::AREA ] = array(
				'label'   => __( 'Customers', 'storesuite' ),
				'actions' => array( 'view', 'create', 'edit', 'export' ),
				'order'   => 90,
			);
		}
		return $areas;
	}

	/**
	 * Describe what the Customers page and routes need (see
	 * Permission\PermissionList).
	 *
	 * @param array $entries Key => entry.
	 * @return array
	 */
	public function register_permission_list( $entries ) {
		if ( ! is_array( $entries ) ) {
			return $entries;
		}

		$base    = 'storesuite/v1/customers';
		$profile = $base . '/(?P<id>' . CustomerDirectory::KEY_PATTERN . ')';

		$entries[ 'endpoint:' . self::ENDPOINT ] = array( 'needs' => 'customers.view' );

		$routes = array(
			'GET /' . $base                          => 'customers.view',
			'POST /' . $base                         => 'customers.create',
			'GET /' . $profile                       => 'customers.view',
			'GET /' . $profile . '/orders'           => 'customers.view',
			'GET /' . $base . '/export'              => 'customers.export',
			'GET /' . $profile . '/notes'            => 'customers.view',
			'POST /' . $profile . '/notes'           => 'customers.edit',
			'DELETE /' . $base . '/notes/(?P<note_id>\\d+)' => 'customers.edit',
			'GET /' . $profile . '/tags'             => 'customers.view',
			'POST,PUT,PATCH /' . $profile . '/tags'  => 'customers.edit',
			'GET /' . $base . '/tags'                => 'customers.view',
		);

		foreach ( $routes as $route => $needs ) {
			$entries[ 'rest:' . $route ] = array( 'needs' => $needs );
		}

		$entries[ 'rest:POST,PUT,PATCH /' . $profile ] = array(
			'variants' => array(
				array(
					'label' => 'profile',
					'request' => array(),
					'needs' => 'customers.edit',
				),
				array(
					'label'   => 'login email change',
					'request' => array(
						'id' => '@customer_profile',
						'email' => 'new-address@example.test',
					),
					'needs'   => 'owner',
				),
			),
		);

		return $entries;
	}

	/**
	 * Register the module REST routes.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		require_once __DIR__ . '/OrderSource.php';
		( new CustomerController() )->register_routes();
		( new RestController() )->register_routes();
	}

	/**
	 * Add the "Customers" sidebar item.
	 *
	 * @param array $menus Menu definitions.
	 * @return array
	 */
	public function register_menu( $menus ) {
		if ( ! is_array( $menus ) ) {
			return $menus;
		}

		$customer_menu = array(
			'title'      => __( 'Customers', 'storesuite' ),
			'url'        => storesuite_get_navigation_url( self::ENDPOINT ),
			'permission' => storesuite_permission_cap( self::AREA ),
			'target'     => '_self',
			'pos'        => 25,
			'icon'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"><path d="M12,12A6,6,0,1,0,6,6,6,6,0,0,0,12,12ZM12,2A4,4,0,1,1,8,6,4,4,0,0,1,12,2Z"/><path d="M12,14a9,9,0,0,0-9,9,1,1,0,0,0,2,0,7,7,0,0,1,14,0,1,1,0,0,0,2,0A9,9,0,0,0,12,14Z"/></svg>',
		);

		$position = array_search( 'edit-account-details', array_keys( $menus ), true );
		if ( false === $position ) {
			$menus[ self::ENDPOINT ] = $customer_menu;
			return $menus;
		}
		return array_slice( $menus, 0, $position, true )
			+ array( self::ENDPOINT => $customer_menu )
			+ array_slice( $menus, $position, null, true );
	}

	/**
	 * Render the CRM mount point on the customers endpoint.
	 *
	 * @param array $query_vars Query vars.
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

		$template = $this->get_path() . '/templates/customers.php';
		if ( file_exists( $template ) ) {
			include $template;
		}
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
		return 'users';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_video_url() {
		return 'https://www.youtube.com/watch?v=5u2DEPj_6PY&list=PLRXm-XxYUr5g';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_doc_url() {
		return 'https://storesuite.dev/docs/customers/';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_settings_section() {
		return array(
			'label'       => __( 'Customers', 'storesuite' ),
			'title'       => __( 'Customer Settings', 'storesuite' ),
			'description' => __( 'Choose how the customer list is sorted and which customers it includes.', 'storesuite' ),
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
	 * Permanent teardown.
	 *
	 * @return void
	 */
	public function uninstall() {
		Installer::uninstall();
		delete_option( Settings::OPTION_KEY );
	}
}
