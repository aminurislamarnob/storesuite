<?php
/**
 * Edit History module entry point.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

use PluginizeLab\StoreSuite\Abstracts\Module as BaseModule;
use PluginizeLab\StoreSuite\Assets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records the old and new value of each field an inline or bulk edit changed,
 * lists the edits on the dashboard's History page, and undoes them.
 */
class Module extends BaseModule {

	const ENDPOINT = 'edit-history';
	const AREA     = 'history';

	/**
	 * {@inheritDoc}
	 */
	public function get_slug() {
		return 'edit-history';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return __( 'Edit History', 'storesuite' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Record the old and new value of every field changed by an inline or bulk edit, list them on a History page, and undo them.', 'storesuite' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon() {
		return 'document';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_requires() {
		return array( 'woocommerce/woocommerce.php' );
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
	public function get_settings_section() {
		return array( 'description' => __( 'Choose how long recorded edits are kept.', 'storesuite' ) );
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
	 * One-shot setup: create the history tables and schedule the clean-up.
	 *
	 * @return void
	 */
	public function activate() {
		Installer::install();
		Retention::schedule();
	}

	/**
	 * Stop the daily clean-up. What was recorded is kept.
	 *
	 * @return void
	 */
	public function deactivate() {
		Retention::unschedule();
	}

	/**
	 * Permanent teardown: drop the history. Switching the module off keeps it.
	 *
	 * @return void
	 */
	public function uninstall() {
		Retention::unschedule();
		Installer::uninstall();
		delete_option( Settings::OPTION_KEY );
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
		add_filter( 'storesuite_dashboard_menus', array( $this, 'register_menu' ), 27 );
		add_action( 'storesuite_load_custom_template', array( $this, 'load_template' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'storesuite_endpoint_' . self::ENDPOINT . '_title', array( $this, 'endpoint_title' ) );

		add_filter( 'storesuite_endpoint_capability_map', array( $this, 'register_endpoint_area' ) );
		add_filter( 'storesuite_capability_registry', array( $this, 'register_capability' ) );
		add_filter( 'storesuite_permission_list', array( $this, 'register_permission_list' ) );

		( new Recorder() )->register();
		( new UndoController() )->register();
		( new ProductCard() )->register();
		Retention::register();
	}

	/**
	 * Register the History page's address and those of its further pages.
	 *
	 * @return void
	 */
	public function register_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_PAGES );

		$dashboard = pluginizelab_storesuite()->get_storesuite_query()->store_front_base;
		add_rewrite_rule(
			$dashboard . '/' . self::ENDPOINT . '/page/([^/]+)/?$',
			'index.php?pagename=' . $dashboard . '&' . self::ENDPOINT . '=1&paged=$matches[1]',
			'top'
		);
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
	 * Register the History permission area.
	 *
	 * @param array $areas Area key => definition.
	 * @return array
	 */
	public function register_capability( $areas ) {
		if ( is_array( $areas ) ) {
			$areas[ self::AREA ] = array(
				'label'   => __( 'History', 'storesuite' ),
				'actions' => array( 'view' ),
				'order'   => 107,
			);
		}
		return $areas;
	}

	/**
	 * Describe what the History page needs (see Permission\PermissionList).
	 *
	 * @param array $entries Key => entry.
	 * @return array
	 */
	public function register_permission_list( $entries ) {
		if ( is_array( $entries ) ) {
			$entries[ 'endpoint:' . self::ENDPOINT ] = array( 'needs' => self::AREA . '.view' );
		}
		return $entries;
	}

	/**
	 * Add the History menu item before Account details.
	 *
	 * @param array $menus Menu definitions.
	 * @return array
	 */
	public function register_menu( $menus ) {
		if ( ! is_array( $menus ) ) {
			return $menus;
		}

		$history = array(
			self::ENDPOINT => array(
				'title'      => __( 'History', 'storesuite' ),
				'url'        => storesuite_get_navigation_url( self::ENDPOINT ),
				'permission' => storesuite_permission_cap( self::AREA ),
				'icon'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M12,0A12.02,12.02,0,0,0,2,5.378V3A1,1,0,0,0,0,3V8a1,1,0,0,0,1,1H6A1,1,0,0,0,6,7H3.349A10,10,0,1,1,2,12a1,1,0,0,0-2,0A12,12,0,1,0,12,0Zm0,6a1,1,0,0,0-1,1v5a1,1,0,0,0,.293.707l3,3a1,1,0,0,0,1.414-1.414L13,11.586V7A1,1,0,0,0,12,6Z"/></svg>',
			),
		);

		$position = array_search( 'edit-account-details', array_keys( $menus ), true );
		if ( false === $position ) {
			return $menus + $history;
		}

		return array_slice( $menus, 0, $position, true ) + $history + array_slice( $menus, $position, null, true );
	}

	/**
	 * Supply the dashboard page title (and breadcrumb leaf).
	 *
	 * @return string
	 */
	public function endpoint_title() {
		return __( 'History', 'storesuite' );
	}

	/**
	 * Render the History page, or the no-permission screen.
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

		$entry_id           = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the entry to show.
		$storesuite_history = new HistoryPage( absint( get_query_var( 'paged' ) ), $entry_id );
		include $this->get_path() . '/templates/history.php';
	}

	/**
	 * Load the module's styles on the History page, on the product edit page,
	 * which holds the Edit History card, and on the lists whose edits are
	 * recorded. The History page and those lists also get the Undo script.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		$views_history = storesuite_current_user_can( self::AREA );
		$offers_undo   = ( $views_history && storesuite_is_endpoint_url( self::ENDPOINT ) )
			|| ( storesuite_is_endpoint_url( 'products' ) && storesuite_current_user_can( 'products', 'edit' ) )
			|| ( storesuite_is_endpoint_url( 'orders' ) && storesuite_current_user_can( 'orders', 'edit' ) );
		if ( ! $offers_undo && ! ( $views_history && storesuite_is_endpoint_url( 'edit-product' ) ) ) {
			return;
		}

		wp_enqueue_style(
			'storesuite-edit-history',
			$this->get_url() . '/assets/edit-history.css',
			array( 'storesuite_style', 'storesuite_sweetalert2_style' ),
			Assets::asset_version( $this->get_path() . '/assets/edit-history.css' )
		);
		if ( ! $offers_undo ) {
			return;
		}

		wp_enqueue_script(
			'storesuite-edit-history',
			$this->get_url() . '/assets/edit-history.js',
			array( 'storesuite_sweetalert2_script' ),
			Assets::asset_version( $this->get_path() . '/assets/edit-history.js' ),
			true
		);
		wp_localize_script(
			'storesuite-edit-history',
			'StoreSuiteEditHistory',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'action'   => UndoController::AJAX_ACTION,
				'nonce'    => wp_create_nonce( UndoController::AJAX_ACTION ),
				'i18n'     => array(
					'undo'             => __( 'Undo', 'storesuite' ),
					'cancel'           => __( 'Cancel', 'storesuite' ),
					'confirm_title'    => __( 'Undo this edit?', 'storesuite' ),
					'confirm_text'     => __( 'Each field goes back to its old value, unless it was changed again since.', 'storesuite' ),
					'confirm_order'    => __( 'Each order goes back to its old status, unless it was changed again since. This is a normal status change: the WooCommerce emails and stock changes for that status run again.', 'storesuite' ),
					'result_title'     => __( 'Undo finished', 'storesuite' ),
					'ok_button'        => __( 'OK', 'storesuite' ),
					'error_title'      => __( 'Error!', 'storesuite' ),
					'unexpected_error' => __( 'An unexpected error occurred. Please try again.', 'storesuite' ),
				),
			)
		);
	}
}
