<?php
/**
 * Inventory Manager module entry point.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\InventoryManager;

use PluginizeLab\StoreSuite\Abstracts\Module as BaseModule;
use PluginizeLab\StoreSuite\Permission\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inventory management module: a stock list across products/variations with
 * inline + bulk quantity edits, a low-stock view, a stock
 * movement log, and low-stock email alerts. Registers the `inventory`
 * permission area: view, edit for stock changes, and export for the CSV.
 */
class Module extends BaseModule {

	const ENDPOINT = 'inventory';
	const AREA     = 'inventory';

	/**
	 * {@inheritDoc}
	 */
	public function get_slug() {
		return 'inventory-manager';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return __( 'Inventory Manager', 'storesuite' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'A stock list across all product types with inline and bulk quantity updates, a low-stock view, a stock movement log, and low-stock email alerts.', 'storesuite' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_requires() {
		return array( 'woocommerce/woocommerce.php' );
	}

	/**
	 * One-shot setup: create the stock log table.
	 *
	 * @return void
	 */
	public function activate() {
		Installer::install();
		Emails\Manager::sync_digest_schedule();
	}

	/**
	 * Non-destructive teardown: clear scheduled crons.
	 *
	 * @return void
	 */
	public function deactivate() {
		StockLog::unschedule();
		Emails\Manager::unschedule();
	}

	/**
	 * Boot hooks for an active module.
	 *
	 * @return void
	 */
	public function boot() {
		Installer::maybe_upgrade();

		add_action( 'init', array( $this, 'register_endpoint' ) );
		add_filter( 'storesuite_query_var_filter', array( $this, 'register_query_var' ) );
		// After Customer CRM's menu filter (priority 20), so Inventory can sit below Customers.
		add_filter( 'storesuite_dashboard_menus', array( $this, 'register_menu' ), 25 );
		add_action( 'storesuite_load_custom_template', array( $this, 'load_template' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		add_filter( 'storesuite_endpoint_capability_map', array( $this, 'register_endpoint_area' ) );
		add_filter( 'storesuite_capability_registry', array( $this, 'register_capability' ) );
		add_filter( 'storesuite_permission_list', array( $this, 'register_permission_list' ) );
		add_filter( 'storesuite_endpoint_inventory_title', array( $this, 'endpoint_title' ) );
		add_filter( 'storesuite_notification', array( $this, 'link_stock_notification' ), 10, 2 );

		( new StockLog() )->register();
		( new Emails\Manager() )->register();
	}

	/**
	 * Point a bell stock notice at the stock list showing that product alone
	 * (its `product_id` address argument), for users who can view Inventory.
	 * Core links it to the product's edit page; a notice for a product that
	 * no longer exists has no link and keeps none.
	 *
	 * @param array  $notification Notification as core built it.
	 * @param object $row          Stored notification row.
	 * @return array
	 */
	public function link_stock_notification( $notification, $row ) {
		if ( ! is_array( $notification ) || ! is_object( $row )
			|| ! in_array( $row->type ?? '', array( 'low_stock', 'out_of_stock' ), true )
			|| '' === ( $notification['url'] ?? '' )
			|| ! storesuite_current_user_can( self::AREA ) ) {
			return $notification;
		}

		$page = storesuite_get_navigation_url( self::ENDPOINT );
		if ( $page ) {
			$notification['url'] = add_query_arg( 'product_id', (int) $row->object_id, $page );
		}

		return $notification;
	}

	/**
	 * @return void
	 */
	public function register_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_PAGES );
	}

	/**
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
	 * Register the Inventory permission area.
	 *
	 * @param array $areas Area key => definition.
	 * @return array
	 */
	public function register_capability( $areas ) {
		if ( is_array( $areas ) ) {
			$areas[ self::AREA ] = array(
				'label'   => __( 'Inventory', 'storesuite' ),
				'actions' => array( 'view', 'edit', 'export' ),
				'order'   => 100,
			);
		}
		return $areas;
	}

	/**
	 * Describe what the Inventory page and routes need (see
	 * Permission\PermissionList).
	 *
	 * @param array $entries Key => entry.
	 * @return array
	 */
	public function register_permission_list( $entries ) {
		if ( ! is_array( $entries ) ) {
			return $entries;
		}

		$base = 'storesuite/v1/inventory';

		$entries[ 'endpoint:' . self::ENDPOINT ] = array(
			'variants' => array(
				array(
					'label'   => 'stock list',
					'request' => array(),
					'needs'   => 'inventory.view',
				),
				array(
					'label'   => 'movement log',
					'request' => array( 'view' => 'log' ),
					'needs'   => 'inventory.view',
				),
			),
		);

		$routes = array(
			'GET /' . $base                         => 'inventory.view',
			'GET /' . $base . '/export'             => 'inventory.export',
			'POST /' . $base . '/(?P<id>\\d+)/stock' => 'inventory.edit',
			'POST /' . $base . '/bulk'              => 'inventory.edit',
			'GET /' . $base . '/log'                => 'inventory.view',
		);

		foreach ( $routes as $route => $needs ) {
			$entries[ 'rest:' . $route ] = array( 'needs' => $needs );
		}

		return $entries;
	}

	/**
	 * @return void
	 */
	public function register_rest_routes() {
		( new RestController() )->register_routes();
	}

	/**
	 * Add the Inventory menu right after Customers. Without Customer CRM it
	 * takes the same place, before Account details; with neither, it goes last.
	 *
	 * @param array $menus Menu definitions.
	 * @return array
	 */
	public function register_menu( $menus ) {
		if ( ! is_array( $menus ) ) {
			return $menus;
		}

		$list_url = storesuite_get_navigation_url( self::ENDPOINT );
		$labels   = self::view_labels();

		$menu = array(
			'title'      => __( 'Inventory', 'storesuite' ),
			'url'        => $list_url,
			'permission' => storesuite_permission_cap( self::AREA ),
			'icon'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"><path d="M21,4H3A3,3,0,0,0,0,7v10a3,3,0,0,0,3,3H21a3,3,0,0,0,3-3V7A3,3,0,0,0,21,4Zm1,13a1,1,0,0,1-1,1H3a1,1,0,0,1-1-1V7A1,1,0,0,1,3,6H21a1,1,0,0,1,1,1ZM6,9a1,1,0,0,0-1,1v4a1,1,0,0,0,2,0V10A1,1,0,0,0,6,9Zm5,0a1,1,0,0,0-1,1v4a1,1,0,0,0,2,0V10A1,1,0,0,0,11,9Zm5,0a1,1,0,0,0-1,1v4a1,1,0,0,0,2,0V10A1,1,0,0,0,16,9Z"/></svg>',
			'submenu'    => array(
				'stock-list'   => array(
					'title'      => $labels['list'],
					'url'        => $list_url,
					'permission' => storesuite_permission_cap( self::AREA ),
					'endpoint'   => self::ENDPOINT,
					'view'       => 'list',
					'default'    => true,
				),
				'movement-log' => array(
					'title'      => $labels['log'],
					'url'        => add_query_arg( 'view', 'log', $list_url ),
					'permission' => storesuite_permission_cap( self::AREA ),
					'endpoint'   => self::ENDPOINT,
					'view'       => 'log',
				),
			),
		);

		$keys     = array_keys( $menus );
		$position = array_search( 'customers', $keys, true );
		$position = false !== $position
			? $position + 1
			: array_search( 'edit-account-details', $keys, true );

		if ( false === $position ) {
			$menus['inventory'] = $menu;
			return $menus;
		}

		return array_slice( $menus, 0, $position, true )
			+ array( 'inventory' => $menu )
			+ array_slice( $menus, $position, null, true );
	}

	/**
	 * The inventory views and their names, in menu order; the first is the
	 * default.
	 *
	 * @return array<string,string> View key => label.
	 */
	public static function view_labels() {
		return array(
			'list' => __( 'Stock list', 'storesuite' ),
			'log'  => __( 'Movement log', 'storesuite' ),
		);
	}

	/**
	 * Supply the dashboard page title (and breadcrumb leaf) for the inventory
	 * endpoint. The endpoint hosts two views on one page, switched via `?view=`,
	 * so the title reflects the active view.
	 *
	 * @param string $title Incoming title (empty for this endpoint).
	 * @return string
	 */
	public function endpoint_title( $title ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view switch for the page title.
		$view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$labels = self::view_labels();

		return $labels[ $view ] ?? $labels['list'];
	}

	/**
	 * Render the inventory list or the stock log.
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

		// The React app renders both the stock list and the movement log, as
		// `?view=` names, and switches between them without a page load.
		$template = $this->get_path() . '/templates/inventory.php';

		if ( file_exists( $template ) ) {
			include $template;
		}
	}

	/**
	 * Enqueue the React inventory app on the inventory endpoint.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! storesuite_is_endpoint_url( self::ENDPOINT ) || ! storesuite_current_user_can( self::AREA ) ) {
			return;
		}

		$handle     = 'storesuite-inventory-manager';
		$build      = $this->get_path() . '/assets/build';
		$build_url  = $this->get_url() . '/assets/build';
		$asset_file = $build . '/script.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = include $asset_file;

		wp_enqueue_script(
			$handle,
			$build_url . '/script.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( file_exists( $build . '/script.css' ) ) {
			wp_enqueue_style(
				$handle,
				$build_url . '/script.css',
				array( 'wp-components' ),
				$asset['version']
			);
		}

		wp_add_inline_script(
			$handle,
			'window.StoreSuiteInventory = ' . wp_json_encode( $this->get_app_config() ) . ';',
			'before'
		);

		wp_set_script_translations( $handle, 'storesuite' );
	}

	/**
	 * Settings the inventory app reads on load.
	 *
	 * @return array
	 */
	public function get_app_config() {
		// Both views need Inventory view, which opening the page already
		// took, so the app may switch to either in place.
		$views = array();
		foreach ( self::view_labels() as $key => $label ) {
			$views[] = array(
				'key'   => $key,
				'label' => $label,
			);
		}

		// The movement log's type filter, named as the log rows are.
		$log_types = array();
		foreach ( StockLog::type_labels() as $key => $label ) {
			$log_types[] = array(
				'key'   => $key,
				'label' => $label,
			);
		}

		return array(
			'root'       => esc_url_raw( rest_url() ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'baseUrl'    => esc_url_raw( storesuite_get_navigation_url( self::ENDPOINT ) ),
			'views'      => $views,
			'perPage'    => max( 1, min( RestController::MAX_ITEMS, (int) apply_filters( 'storesuite_inventory_per_page', 20 ) ) ),
			'logPerPage' => max( 1, min( RestController::MAX_ITEMS, (int) apply_filters( 'storesuite_stock_log_per_page', 30 ) ) ),
			'logTypes'   => $log_types,
			// The Inventory actions the user holds; without edit the list is read-only.
			'can'        => Registry::current_user_actions( self::AREA ),
			// The empty-list illustration, with the Inventory icon.
			'emptyImage' => storesuite_get_not_found_image( 'inventory' ),
		);
	}

	/**
	 * Keep the bundled script.js dashboard-only. The admin loader still
	 * supports that filename for older bundled modules.
	 *
	 * @return void
	 */
	public function enqueue_admin_assets() {}

	/**
	 * {@inheritDoc}
	 */
	public function has_settings() {
		return true;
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
	public function get_icon() {
		return 'inventory';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_video_url() {
		return 'https://www.youtube.com/watch?v=azoUkq677_M&list=PLRXm-XxYUr5g';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_doc_url() {
		return 'https://storesuite.dev/docs/inventory/';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_settings_section() {
		return array(
			'label'       => __( 'Inventory', 'storesuite' ),
			'title'       => __( 'Inventory Settings', 'storesuite' ),
			'description' => __( 'Configure stock alert emails and the stock movement log. The store-wide low-stock threshold is set in WooCommerce → Settings → Products → Inventory.', 'storesuite' ),
		);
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
		StockLog::unschedule();
		Emails\Manager::unschedule();
		Installer::uninstall();
		delete_option( Settings::OPTION_KEY );
		delete_option( Emails\Manager::QUEUE_OPTION );
		delete_option( Emails\Manager::ALERT_SETTINGS_OPTION );
		delete_option( Emails\Manager::DIGEST_SETTINGS_OPTION );
	}
}
