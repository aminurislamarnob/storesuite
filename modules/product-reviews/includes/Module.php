<?php
/**
 * Product Reviews module entry point.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\ProductReviews;

use PluginizeLab\StoreSuite\Abstracts\Module as BaseModule;
use PluginizeLab\StoreSuite\Permission\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product reviews on the dashboard: a list of every product review, with
 * moderation, editing, replies and rating summaries. Reviews stay WordPress
 * comments; the module adds no tables. Registers the `reviews` permission
 * area: view, moderate, edit, reply and delete.
 */
class Module extends BaseModule {

	const ENDPOINT = 'reviews';
	const AREA     = 'reviews';

	/**
	 * {@inheritDoc}
	 */
	public function get_slug() {
		return 'product-reviews';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return __( 'Product Reviews', 'storesuite' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Moderate, edit and reply to product reviews from the dashboard, with rating summaries.', 'storesuite' );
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
	public function get_icon() {
		return 'reviews';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_video_url() {
		return 'https://www.youtube.com/watch?v=MQ1za03QNbU&list=PLRXm-XxYUr5g';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_doc_url() {
		return 'https://storesuite.dev/docs/reviews/';
	}

	/**
	 * Boot hooks for an active module.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'init', array( $this, 'register_endpoint' ) );
		add_filter( 'storesuite_query_var_filter', array( $this, 'register_query_var' ) );
		add_filter( 'storesuite_dashboard_menus', array( $this, 'register_menu' ) );
		add_action( 'storesuite_load_custom_template', array( $this, 'load_template' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		add_filter( 'storesuite_endpoint_capability_map', array( $this, 'register_endpoint_area' ) );
		add_filter( 'storesuite_capability_registry', array( $this, 'register_capability' ) );
		add_filter( 'storesuite_permission_list', array( $this, 'register_permission_list' ) );
		add_filter( 'storesuite_endpoint_' . self::ENDPOINT . '_title', array( $this, 'endpoint_title' ) );
		add_filter( 'storesuite_notification', array( $this, 'link_review_notification' ), 10, 2 );

		ReviewRepository::register_cache_busting();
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
	 * Register the Reviews permission area.
	 *
	 * @param array $areas Area key => definition.
	 * @return array
	 */
	public function register_capability( $areas ) {
		if ( is_array( $areas ) ) {
			$areas[ self::AREA ] = array(
				'label'   => __( 'Reviews', 'storesuite' ),
				'actions' => array( 'view', 'moderate', 'edit', 'reply', 'delete' ),
				'order'   => 105,
			);
		}
		return $areas;
	}

	/**
	 * Describe what the Reviews page and routes need (see
	 * Permission\PermissionList).
	 *
	 * @param array $entries Key => entry.
	 * @return array
	 */
	public function register_permission_list( $entries ) {
		if ( ! is_array( $entries ) ) {
			return $entries;
		}

		$base   = 'storesuite/v1/reviews';
		$review = $base . '/(?P<id>\\d+)';
		$reply  = $base . '/replies/(?P<id>\\d+)';

		$entries[ 'endpoint:' . self::ENDPOINT ] = array(
			'variants' => array(
				array(
					'label'   => 'reviews list',
					'request' => array(),
					'needs'   => 'reviews.view',
				),
				array(
					'label'   => 'ratings by product',
					'request' => array( 'view' => 'ratings' ),
					'needs'   => 'reviews.view',
				),
			),
		);

		$routes = array(
			'GET /' . $base                     => 'reviews.view',
			'GET /' . $base . '/product-lookup' => 'reviews.view',
			'GET /' . $base . '/summary'        => 'reviews.view',
			'GET /' . $base . '/products'       => 'reviews.view',
			'GET /' . $review                   => 'reviews.view',
			'POST,PUT,PATCH /' . $review        => 'reviews.edit',
			'DELETE /' . $review                => 'reviews.delete',
			'POST /' . $review . '/status'      => 'reviews.moderate',
			'POST /' . $base . '/bulk'          => 'reviews.moderate',
			'POST /' . $review . '/replies'     => 'reviews.reply',
			'PUT,PATCH /' . $reply              => 'reviews.reply',
			'DELETE /' . $reply                 => 'reviews.reply',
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
	 * Add the Reviews menu right after Coupons. Without Coupons it goes
	 * before Account details; with neither, it goes last.
	 *
	 * @param array $menus Menu definitions.
	 * @return array
	 */
	public function register_menu( $menus ) {
		if ( ! is_array( $menus ) ) {
			return $menus;
		}

		$list_url   = storesuite_get_navigation_url( self::ENDPOINT );
		$labels     = self::view_labels();
		$permission = storesuite_permission_cap( self::AREA );

		$menu = array(
			'title'      => __( 'Reviews', 'storesuite' ),
			'url'        => $list_url,
			'permission' => $permission,
			'icon'       => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"><path d="M23.836,8.794a3.179,3.179,0,0,0-3.067-2.226H16.4L15.073,2.432a3.227,3.227,0,0,0-6.146,0L7.6,6.568H3.231a3.227,3.227,0,0,0-1.9,5.832L4.887,15,3.535,19.187A3.178,3.178,0,0,0,4.719,22.8a3.177,3.177,0,0,0,3.8-.019L12,20.219l3.482,2.559a3.227,3.227,0,0,0,4.983-3.591L19.113,15l3.56-2.6A3.177,3.177,0,0,0,23.836,8.794Zm-2.343,1.991-4.144,3.029a1,1,0,0,0-.362,1.116L18.562,19.8a1.227,1.227,0,0,1-1.895,1.365l-4.075-3a1,1,0,0,0-1.184,0l-4.075,3a1.227,1.227,0,0,1-1.9-1.365L7.013,14.93a1,1,0,0,0-.362-1.116L2.507,10.785a1.227,1.227,0,0,1,.724-2.217h5.1a1,1,0,0,0,.952-.694l1.55-4.831a1.227,1.227,0,0,1,2.336,0l1.55,4.831a1,1,0,0,0,.952.694h5.1a1.227,1.227,0,0,1,.724,2.217Z"/></svg>',
			'submenu'    => array(
				'all-reviews' => array(
					'title'      => $labels['list'],
					'url'        => $list_url,
					'permission' => $permission,
					'endpoint'   => self::ENDPOINT,
					'view'       => 'list',
					'default'    => true,
				),
				'ratings-by-product' => array(
					'title'      => $labels['ratings'],
					'url'        => add_query_arg( 'view', 'ratings', $list_url ),
					'permission' => $permission,
					'endpoint'   => self::ENDPOINT,
					'view'       => 'ratings',
				),
			),
		);

		// The badge: reviews waiting for approval, for users who may see them.
		if ( storesuite_current_user_can( self::AREA ) ) {
			$pending = ReviewRepository::pending_count();

			$menu['count']       = $pending;
			$menu['count_label'] = sprintf(
				/* translators: %s: number of reviews */
				_n( '%s review waiting for approval', '%s reviews waiting for approval', $pending, 'storesuite' ),
				number_format_i18n( $pending )
			);
		}

		$keys     = array_keys( $menus );
		$position = array_search( 'coupons', $keys, true );
		$position = false !== $position
			? $position + 1
			: array_search( 'edit-account-details', $keys, true );

		if ( false === $position ) {
			$menus['reviews'] = $menu;
			return $menus;
		}

		return array_slice( $menus, 0, $position, true )
			+ array( 'reviews' => $menu )
			+ array_slice( $menus, $position, null, true );
	}

	/**
	 * The reviews views and their names, in menu order; the first is the
	 * default.
	 *
	 * @return array<string,string> View key => label.
	 */
	public static function view_labels() {
		return array(
			'list'    => __( 'All reviews', 'storesuite' ),
			'ratings' => __( 'Ratings by product', 'storesuite' ),
		);
	}

	/**
	 * Supply the dashboard page title (and breadcrumb leaf) for the reviews
	 * endpoint: the name of the view `?view=` picks.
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
	 * Point a "New review" notification at the reviews page with that review
	 * open in the panel, for users who hold Reviews view. Anyone else, and a
	 * comment the panel cannot open (deleted, or not a review), keeps the
	 * notification as built: the public comment link, or no link with the
	 * "no longer exists" message.
	 *
	 * @param array  $notification Built notification.
	 * @param object $row          Stored notification row.
	 * @return array
	 */
	public function link_review_notification( $notification, $row ) {
		if ( ! is_array( $notification ) || ! is_object( $row ) || 'product_review' !== ( $row->type ?? '' )
			|| ! storesuite_current_user_can( self::AREA ) ) {
			return $notification;
		}

		$review = ReviewRepository::find( (int) $row->object_id );
		$page   = storesuite_get_navigation_url( self::ENDPOINT );

		if ( $review && $page ) {
			$notification['url'] = add_query_arg( 'review', (int) $review->comment_ID, $page );
		}

		return $notification;
	}

	/**
	 * Render the reviews page: the shell the React app mounts into, or the
	 * no-permission screen.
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

		$template = $this->get_path() . '/templates/reviews.php';

		if ( file_exists( $template ) ) {
			include $template;
		}
	}

	/**
	 * Enqueue the React reviews app on the reviews endpoint.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! storesuite_is_endpoint_url( self::ENDPOINT ) || ! storesuite_current_user_can( self::AREA ) ) {
			return;
		}

		$handle     = 'storesuite-product-reviews';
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
			'window.StoreSuiteReviews = ' . wp_json_encode( $this->get_app_config() ) . ';',
			'before'
		);

		wp_set_script_translations( $handle, 'storesuite' );
	}

	/**
	 * Settings the reviews app reads on load.
	 *
	 * @return array
	 */
	public function get_app_config() {
		$views = array();
		foreach ( self::view_labels() as $key => $label ) {
			$views[] = array(
				'key'   => $key,
				'label' => $label,
			);
		}

		return array(
			'root'           => esc_url_raw( rest_url() ),
			'nonce'          => wp_create_nonce( 'wp_rest' ),
			'baseUrl'        => esc_url_raw( storesuite_get_navigation_url( self::ENDPOINT ) ),
			'views'          => $views,
			'perPage'        => Settings::per_page(),
			// The Reviews actions the user holds; the app shows only their controls.
			'can'            => Registry::current_user_actions( self::AREA ),
			// Whether customers can still leave new reviews (WooCommerce setting).
			'reviewsEnabled' => wc_reviews_enabled(),
			'emptyImage'     => storesuite_get_not_found_image( 'reviews' ),
		);
	}

	/**
	 * The reviews app is dashboard-only.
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
	 * Nothing cleared the cached counts while the module was off.
	 *
	 * @return void
	 */
	public function activate() {
		ReviewRepository::clear_cache();
	}

	/**
	 * Permanent teardown: the settings go, the reviews stay.
	 *
	 * @return void
	 */
	public function uninstall() {
		delete_option( Settings::OPTION_KEY );
		delete_metadata( 'comment', 0, ReviewRepository::STORE_REPLY_META, '', true );
		ReviewRepository::clear_cache();
	}
}
