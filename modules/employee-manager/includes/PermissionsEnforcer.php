<?php
/**
 * Employee Manager — permission enforcement.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EmployeeManager;

use PluginizeLab\StoreSuite\Analytics\StaffReports;
use PluginizeLab\StoreSuite\Analytics\StaffReportDownloads;
use PluginizeLab\StoreSuite\Permission\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bridges StoreSuite's `storesuite_{area}_{action}` permissions to the
 * WordPress / WooCommerce capabilities the dashboard's underlying APIs check,
 * without editing any core file.
 *
 * Responsibilities:
 *  1. Refuse suspended employees every permission.
 *  2. Grant the WooCommerce capabilities each held action needs, only during
 *     a dashboard page request or a dashboard AJAX request.
 *  3. Grant `upload_files` on the media library's browse and upload requests
 *     to staff who may add or edit products, categories, tags or brands.
 *
 * Staff are never granted `manage_woocommerce`: every dashboard handler
 * checks the exact permission it needs (see Permission\PermissionList).
 */
class PermissionsEnforcer {

	/**
	 * Media library requests the dashboard's image pickers make: browse,
	 * upload, and load one attachment.
	 */
	const MEDIA_ACTIONS = array( 'query-attachments', 'upload-attachment', 'get-attachment' );

	/**
	 * Areas whose create or edit permission lets staff use the media library.
	 */
	const MEDIA_AREAS = array( 'products', 'categories', 'tags', 'brands' );

	/**
	 * Extra WooCommerce capabilities a request needs from staff holding a
	 * permission the area's own grants don't cover: action => [ permission
	 * => caps ]. WooCommerce's customer search checks `edit_shop_orders`,
	 * but the orders list filter only needs Orders view.
	 */
	const REQUEST_GRANTS = array(
		'woocommerce_json_search_customers' => array( 'orders.view' => array( 'edit_shop_orders' ) ),
	);

	/**
	 * Register the enforcement hooks. Called from Module::boot().
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'storesuite_user_can', array( $this, 'block_suspended' ), 10, 4 );
		add_filter( 'user_has_cap', array( $this, 'grant_scoped_caps' ), 10, 3 );
		add_filter( 'woocommerce_prevent_admin_access', array( $this, 'allow_media_uploads' ) );
		add_filter( 'rest_endpoints', array( new StaffReports(), 'scope_endpoints' ) );
		add_action( 'admin_init', array( StaffReportDownloads::class, 'maybe_download' ), 4 );
	}

	/**
	 * Deny every StoreSuite permission to a suspended employee.
	 *
	 * @param bool   $allowed Current decision.
	 * @param string $area    Area key.
	 * @param string $action  Action key.
	 * @param int    $user_id User ID.
	 * @return bool
	 */
	public function block_suspended( $allowed, $area, $action, $user_id ) {
		unset( $area, $action );
		if ( $allowed && $user_id && self::is_suspended( $user_id ) ) {
			return false;
		}
		return $allowed;
	}

	/**
	 * Grant the WooCommerce caps a staff member's actions need — scoped to a
	 * dashboard page render or a dashboard AJAX request, never globally.
	 *
	 * @param array    $allcaps The user's current capabilities.
	 * @param string[] $caps    The primitive caps being checked (unused).
	 * @param array    $args    [ requested_cap, user_id, ... ] (unused).
	 * @return array
	 */
	public function grant_scoped_caps( $allcaps, $caps, $args ) {
		unset( $caps, $args );

		// Only staff accounts get grants; store owners already pass. No
		// dashboard handler runs before `init`, and the registry's area
		// names can't be translated earlier.
		if ( ! did_action( 'init' ) || empty( $allcaps[ Registry::cap( 'access_dashboard' ) ] ) || ! empty( $allcaps['manage_woocommerce'] ) ) {
			return $allcaps;
		}

		// Asking for the signed-in user can start sign-in, and a capability
		// check made during sign-in lands here again: grant nothing then.
		static $resolving_user = false;
		if ( $resolving_user ) {
			return $allcaps;
		}
		$resolving_user = true;
		try {
			$user_id = get_current_user_id();
		} finally {
			$resolving_user = false;
		}

		if ( ! $user_id || ! storesuite_staff_access_is_enabled() || self::is_suspended( $user_id ) ) {
			return $allcaps;
		}

		if ( wp_doing_ajax() ) {
			$action = self::current_ajax_action();

			if ( in_array( $action, self::MEDIA_ACTIONS, true ) ) {
				if ( self::may_use_media( Registry::from_caps( $allcaps ) ) ) {
					$allcaps['upload_files'] = true;
				}
				return $allcaps;
			}

			$map = self::ajax_capability_map();
			if ( ! isset( $map[ $action ] ) ) {
				return $allcaps;
			}

			$held    = Registry::from_caps( $allcaps );
			$allcaps = self::grant_held( $allcaps, $held );

			foreach ( self::REQUEST_GRANTS[ $action ] ?? array() as $permission => $caps ) {
				list( $area, $area_action ) = explode( '.', $permission );
				if ( in_array( $area_action, $held[ $area ] ?? array(), true ) ) {
					$allcaps = array_merge( $allcaps, array_fill_keys( $caps, true ) );
				}
			}

			return $allcaps;
		}

		// The page is known only once the main query ran; asking earlier
		// would also cache a wrong answer in storesuite_is_dashboard_page().
		if ( did_action( 'wp' ) && storesuite_is_dashboard_page() ) {
			$allcaps = self::grant_held( $allcaps, Registry::from_caps( $allcaps ) );
		}

		return $allcaps;
	}

	/**
	 * Let staff who may pick images upload them. The media uploader posts to
	 * wp-admin/async-upload.php, which WooCommerce sends to My Account for
	 * accounts without edit_posts; staff never hold that.
	 *
	 * @param bool $prevent Whether WooCommerce keeps the user out of wp-admin.
	 * @return bool
	 */
	public function allow_media_uploads( $prevent ) {
		if ( $prevent && wp_doing_ajax() && 'upload-attachment' === self::current_ajax_action() && current_user_can( 'upload_files' ) ) {
			return false;
		}

		return $prevent;
	}

	/**
	 * Add the WooCommerce caps for every held permission.
	 *
	 * @param array                  $allcaps Capability map.
	 * @param array<string,string[]> $held    Permissions the user holds.
	 * @return array
	 */
	private static function grant_held( array $allcaps, array $held ) {
		foreach ( $held as $area => $actions ) {
			foreach ( $actions as $action ) {
				foreach ( self::wc_caps( $area, $action ) as $cap ) {
					$allcaps[ $cap ] = true;
				}
			}
		}

		return $allcaps;
	}

	/**
	 * Whether held permissions include create or edit in an area whose forms
	 * pick images.
	 *
	 * @param array<string,string[]> $held Permissions the user holds.
	 * @return bool
	 */
	private static function may_use_media( array $held ) {
		foreach ( self::MEDIA_AREAS as $area ) {
			if ( array_intersect( array( 'create', 'edit' ), $held[ $area ] ?? array() ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The AJAX action of the current request ('' when none).
	 *
	 * @return string
	 */
	private static function current_ajax_action() {
		// Reading the action name for cap-mapping needs no nonce; each handler
		// verifies its own nonce before doing work.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
	}

	/**
	 * Is this user a suspended employee?
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_suspended( $user_id ) {
		$record = EmployeeManager::get_record( (int) $user_id );
		return $record && 'suspended' === $record['status'];
	}

	/**
	 * The WooCommerce primitive caps one held action needs.
	 *
	 * @param string $area   Area key.
	 * @param string $action Action key.
	 * @return string[]
	 */
	public static function wc_caps( $area, $action ) {
		$term_write  = array( 'manage_product_terms', 'edit_product_terms', 'assign_product_terms' );
		$term_delete = array( 'manage_product_terms', 'delete_product_terms' );
		$terms       = array(
			'create' => array_merge( $term_write, array( 'upload_files' ) ),
			'edit'   => array_merge( $term_write, array( 'upload_files' ) ),
			'delete' => $term_delete,
		);

		$map = array(
			'products'   => array(
				'view'   => array( 'read_private_products' ),
				'create' => array( 'edit_products', 'edit_published_products', 'publish_products', 'assign_product_terms', 'upload_files' ),
				'edit'   => array( 'edit_products', 'edit_published_products', 'edit_others_products', 'edit_private_products', 'read_private_products', 'publish_products', 'assign_product_terms', 'upload_files' ),
				'delete' => array( 'delete_products', 'delete_published_products', 'delete_others_products', 'delete_private_products' ),
				'export' => array( 'read_private_products' ),
			),
			'orders'     => array(
				'view'   => array( 'read_private_shop_orders' ),
				'create' => array( 'edit_shop_orders', 'edit_published_shop_orders', 'publish_shop_orders' ),
				'edit'   => array( 'edit_shop_orders', 'edit_others_shop_orders', 'edit_published_shop_orders', 'edit_private_shop_orders', 'read_private_shop_orders', 'publish_shop_orders' ),
				'delete' => array( 'delete_shop_orders', 'delete_others_shop_orders', 'delete_published_shop_orders', 'delete_private_shop_orders' ),
				'refund' => array( 'edit_shop_orders' ),
				'export' => array( 'read_private_shop_orders' ),
			),
			'coupons'    => array(
				'view'   => array( 'read_private_shop_coupons' ),
				'create' => array( 'edit_shop_coupons', 'edit_published_shop_coupons', 'publish_shop_coupons' ),
				'edit'   => array( 'edit_shop_coupons', 'edit_others_shop_coupons', 'edit_published_shop_coupons', 'edit_private_shop_coupons', 'read_private_shop_coupons', 'publish_shop_coupons' ),
				'delete' => array( 'delete_shop_coupons', 'delete_others_shop_coupons', 'delete_published_shop_coupons', 'delete_private_shop_coupons' ),
			),
			'categories' => $terms,
			'tags'       => $terms,
			'brands'     => $terms,
			'attributes' => array(
				'create' => $term_write,
				'edit'   => $term_write,
				'delete' => $term_delete,
			),
		);

		/**
		 * Filter the WooCommerce caps granted for one held StoreSuite action.
		 *
		 * @param string[] $caps   Capability slugs.
		 * @param string   $area   Area key.
		 * @param string   $action Action key.
		 */
		return (array) apply_filters( 'storesuite_wc_caps_for_permission', $map[ $area ][ $action ] ?? array(), $area, $action );
	}

	/**
	 * The dashboard AJAX actions during which staff get the WooCommerce
	 * capabilities of the permissions they hold. Other requests get none.
	 *
	 * Only the keys decide: during a listed action staff get the caps of
	 * every permission they hold, whatever its area, because one request can
	 * reach into several (saving a product assigns terms). The value names
	 * the area (or areas) the action belongs to, for readers. Each handler
	 * checks its exact permission itself before doing anything. Filterable
	 * so other modules can register their own actions.
	 *
	 * @return array<string,string|string[]>
	 */
	public static function ajax_capability_map() {
		$terms = array( 'categories', 'tags', 'brands', 'attributes' );

		$map = array(
			// Products.
			'storesuite_add_product_action'          => 'products',
			'storesuite_edit_product_action'         => 'products',
			'storesuite_delete_product'              => 'products',
			'storesuite_duplicate_product'           => 'products',
			'storesuite_product_quick_edit'          => 'products',
			'storesuite_get_product_quick_edit_form' => 'products',
			'storesuite_product_inline_edit'         => 'products',
			'storesuite_bulk_edit_products'          => 'products',
			'storesuite_bulk_trash_products'         => 'products',
			'storesuite_product_export'              => 'products',
			'storesuite_download_product_csv'        => 'products',
			'storesuite_load_variations'             => 'products',
			'storesuite_generate_variations'         => 'products',
			'storesuite_save_variations'             => 'products',
			'storesuite_add_variation'               => 'products',
			'storesuite_remove_variation'            => 'products',
			'storesuite_bulk_edit_variations'        => 'products',
			'storesuite_save_default_attributes'     => 'products',
			'storesuite_add_attribute'               => 'products',
			'woocommerce_do_ajax_product_import'     => 'products',
			'storesuite_generate_product_field'      => 'products',
			'storesuite_generate_product_bundle'     => 'products',
			'storesuite_generate_product_image'      => 'products',
			'storesuite_insert_product_image'        => 'products',
			'storesuite_ai_product_search'           => 'products',
			// Orders, and WooCommerce's order requests from the dashboard.
			'storesuite_add_order_note'              => 'orders',
			'storesuite_delete_order_note'           => 'orders',
			'storesuite_add_shipping_to_order'       => 'orders',
			'storesuite_create_order'                => 'orders',
			'storesuite_order_export'                => 'orders',
			'storesuite_download_order_csv'          => 'orders',
			'storesuite_add_order_tracking'          => 'orders',
			'storesuite_delete_order_tracking'       => 'orders',
			'woocommerce_add_order_item'             => 'orders',
			'woocommerce_add_order_fee'              => 'orders',
			'woocommerce_add_coupon_discount'        => 'orders',
			'woocommerce_remove_order_coupon'        => 'orders',
			'woocommerce_remove_order_item'          => 'orders',
			'woocommerce_calc_line_taxes'            => 'orders',
			'woocommerce_save_order_items'           => 'orders',
			'woocommerce_load_order_items'           => 'orders',
			'woocommerce_add_order_note'             => 'orders',
			'woocommerce_delete_order_note'          => 'orders',
			'woocommerce_refund_line_items'          => 'orders',
			'woocommerce_delete_refund'              => 'orders',
			'woocommerce_json_search_customers'      => 'orders',
			'woocommerce_get_customer_details'       => 'orders',
			// Coupons.
			'storesuite_add_coupon'                  => 'coupons',
			'storesuite_edit_coupon'                 => 'coupons',
			'storesuite_delete_coupon'               => 'coupons',
			'storesuite_duplicate_coupon'            => 'coupons',
			'storesuite_bulk_edit_coupons'           => 'coupons',
			'storesuite_bulk_trash_coupons'          => 'coupons',
			// Categories, tags, brands and attributes.
			'storesuite_add_product_category'        => 'categories',
			'storesuite_edit_product_category'       => 'categories',
			'storesuite_delete_product_category'     => 'categories',
			'storesuite_add_product_tag'             => 'tags',
			'storesuite_edit_product_tag'            => 'tags',
			'storesuite_delete_product_tag'          => 'tags',
			'storesuite_add_product_brand'           => 'brands',
			'storesuite_edit_product_brand'          => 'brands',
			'storesuite_delete_product_brand'        => 'brands',
			'storesuite_add_product_attribute'       => 'attributes',
			'storesuite_edit_product_attribute'      => 'attributes',
			'storesuite_delete_product_attribute'    => 'attributes',
			'storesuite_add_attribute_term'          => 'attributes',
			'storesuite_edit_attribute_term'         => 'attributes',
			'storesuite_delete_attribute_term'       => 'attributes',
			// Shared by the term lists.
			'storesuite_bulk_delete_terms'           => $terms,
			'storesuite_get_list_quick_edit_form'    => $terms,
			'storesuite_save_list_quick_edit'        => $terms,
		);

		/**
		 * Filter the AJAX action => area(s) map used to scope capability grants.
		 *
		 * @param array<string,string|string[]> $map Action => area key or keys.
		 */
		return apply_filters( 'storesuite_ajax_capability_map', $map );
	}
}
