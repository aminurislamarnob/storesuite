<?php
/**
 * The list of dashboard requests and the permission each needs.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Permission;

use PluginizeLab\StoreSuite\ListTable\ColumnManager;
use PluginizeLab\StoreSuite\ListTable\ListActions;
use PluginizeLab\StoreSuite\ListTable\SavedFilters;
use PluginizeLab\StoreSuite\Order\OrderPermissions;

defined( 'ABSPATH' ) || exit;

/**
 * Describes every dashboard request and what it needs, so the coverage tests
 * can prove each one is checked. The checks themselves live in the handlers;
 * this list only says what they must require.
 *
 * Each entry is keyed `{type}:{name}`:
 *
 * - `endpoint:{query var}`          a dashboard page, e.g. `endpoint:add-new-product`;
 * - `ajax:{action}`                 a `wp_ajax_*` action StoreSuite registers;
 * - `wc_ajax:{action}`              a WooCommerce AJAX action StoreSuite guards;
 * - `form:{Class}::{method}`        a dashboard form handler on `template_redirect`,
 *                                   by its short class name, e.g.
 *                                   `form:OrderController::handle_order_bulk_actions`;
 * - `rest:{METHODS} {route}`        a REST route, e.g. `rest:GET /storesuite/v1/customers`.
 *                                   METHODS is one method or several joined
 *                                   by commas (`POST,PUT,PATCH`), and the
 *                                   route is the pattern it was registered with.
 *
 * and holds either `needs`, what every request needs, or `variants`, when
 * what it needs depends on the request:
 *
 *     'endpoint:employees' => array(
 *         'variants' => array(
 *             array( 'label' => 'employee list', 'request' => array(), 'needs' => 'team.view' ),
 *             array( 'label' => 'roles', 'request' => array( 'view' => 'roles' ), 'needs' => 'roles.view' ),
 *         ),
 *     ),
 *
 * `request` holds the request values that select the variant (query args for
 * pages, params for AJAX, REST and forms). Values that need a real object
 * name a fixture the coverage test creates: `@order` (a saved order),
 * `@draft_order` (a new, never saved order), `@order_note` and
 * `@draft_order_note` (a note on each), `@customer` (a customer's user ID),
 * `@customer_profile` (the same kind of account as the Customers routes name
 * it, `r-{ID}`), `@employee` (a staff member's user ID), `@product_edit` and
 * `@order_edit` (an Edit history entry of a product and of an order, made by a
 * store owner) and `@refunded_edit` (one of an order that was refunded
 * before). A requirement is one of:
 *
 * - `'products.view'`                                   one area and action;
 * - `array( 'any' => array( 'products.create', ... ) )`  any of several;
 * - `array( 'all' => array( 'products.create', ... ) )`  all of several;
 * - `'owner'`                                           store owners only (`manage_woocommerce`);
 * - `'admin'`                                           site administrators only (`manage_options`),
 *                                                       for the StoreSuite admin screens;
 * - `'own_account'`                                     any signed-in dashboard user, on their own account;
 * - `'public'`                                          anyone, signed in or not.
 *
 * A form entry whose handler runs on one dashboard page names it with
 * `page` (an endpoint key), e.g. `'page' => 'import-products'`.
 *
 * Modules add their requests through the `storesuite_permission_list` filter.
 */
class PermissionList {

	/**
	 * Every listed request.
	 *
	 * @return array<string,array> Key => entry.
	 */
	public static function all() {
		/**
		 * Filter the list of dashboard requests and the permission each needs.
		 *
		 * @param array<string,array> $list Key => entry (see PermissionList).
		 */
		$list = apply_filters( 'storesuite_permission_list', self::core_entries() );

		return is_array( $list ) ? $list : self::core_entries();
	}

	/**
	 * Core's dashboard pages and AJAX actions.
	 *
	 * @return array<string,array>
	 */
	private static function core_entries() {
		$pages = array(
			'products'          => 'products.view',
			'add-new-product'   => 'products.create',
			'edit-product'      => 'products.edit',
			'orders'            => 'orders.view',
			'add-new-order'     => 'orders.create',
			'edit-order'        => 'orders.edit',
			'order-details'     => 'orders.view',
			'analytics'         => 'analytics.view',
			'coupons'           => 'coupons.view',
			'add-new-coupon'    => 'coupons.create',
			'edit-coupon'       => 'coupons.edit',
			'categories'        => 'categories.view',
			'add-new-category'  => 'categories.create',
			'edit-category'     => 'categories.edit',
			'tags'              => 'tags.view',
			'add-new-tag'       => 'tags.create',
			'edit-tag'          => 'tags.edit',
			'brands'            => 'brands.view',
			'add-new-brand'     => 'brands.create',
			'edit-brand'        => 'brands.edit',
			'attributes'        => 'attributes.view',
			'add-new-attribute' => 'attributes.create',
			'edit-attribute'    => 'attributes.edit',
			'attribute-terms'   => 'attributes.view',
			'edit-account-details' => 'own_account',
			'notifications'     => 'owner',
		);

		$ajax = array(
			// Products.
			'storesuite_add_product_action'          => 'products.create',
			'storesuite_edit_product_action'         => 'products.edit',
			'storesuite_delete_product'              => 'products.delete',
			'storesuite_duplicate_product'           => 'products.create',
			'storesuite_get_product_quick_edit_form' => 'products.edit',
			'storesuite_product_quick_edit'          => 'products.edit',
			'storesuite_product_inline_edit'         => 'products.edit',
			'storesuite_bulk_edit_products'          => 'products.edit',
			'storesuite_bulk_trash_products'         => 'products.delete',
			'storesuite_load_variations'             => 'products.edit',
			'storesuite_generate_variations'         => 'products.edit',
			'storesuite_save_variations'             => 'products.edit',
			'storesuite_add_variation'               => 'products.edit',
			'storesuite_remove_variation'            => 'products.edit',
			'storesuite_bulk_edit_variations'        => 'products.edit',
			'storesuite_save_default_attributes'     => 'products.edit',
			// Coupons.
			'storesuite_add_coupon'                  => 'coupons.create',
			'storesuite_edit_coupon'                 => 'coupons.edit',
			'storesuite_delete_coupon'               => 'coupons.delete',
			'storesuite_duplicate_coupon'            => 'coupons.create',
			'storesuite_bulk_edit_coupons'           => 'coupons.edit',
			'storesuite_bulk_trash_coupons'          => 'coupons.delete',
			// Categories, tags, brands and attributes.
			'storesuite_add_product_category'        => 'categories.create',
			'storesuite_edit_product_category'       => 'categories.edit',
			'storesuite_delete_product_category'     => 'categories.delete',
			'storesuite_add_product_tag'             => 'tags.create',
			'storesuite_edit_product_tag'            => 'tags.edit',
			'storesuite_delete_product_tag'          => 'tags.delete',
			'storesuite_add_product_brand'           => 'brands.create',
			'storesuite_edit_product_brand'          => 'brands.edit',
			'storesuite_delete_product_brand'        => 'brands.delete',
			'storesuite_add_product_attribute'       => 'attributes.create',
			'storesuite_edit_product_attribute'      => 'attributes.edit',
			'storesuite_delete_product_attribute'    => 'attributes.delete',
			'storesuite_edit_attribute_term'         => 'attributes.edit',
			'storesuite_delete_attribute_term'       => 'attributes.delete',
			// A new global attribute term, from the Attributes screen or the
			// product form.
			'storesuite_add_attribute_term'          => 'attributes.create',
			// Export.
			'storesuite_product_export'              => 'products.export',
			'storesuite_download_product_csv'        => 'products.export',
			'storesuite_order_export'                => 'orders.export',
			'storesuite_download_order_csv'          => 'orders.export',
			// AI product search on the Products list.
			'storesuite_ai_product_search'           => 'products.view',
			// AI on the product form.
			'storesuite_generate_product_bundle'     => array( 'any' => array( 'products.create', 'products.edit' ) ),
			'storesuite_generate_product_image'      => array( 'any' => array( 'products.create', 'products.edit' ) ),
			'storesuite_insert_product_image'        => array( 'any' => array( 'products.create', 'products.edit' ) ),
			// Account details: everyone on the dashboard saves their own.
			'storesuite_save_account_details'        => 'own_account',
			// The deactivation survey on the wp-admin Plugins screen.
			'storesuite_submit-uninstall-reason'     => 'admin',
		);

		// The StoreSuite admin screens (settings, modules, changelog) are for
		// site administrators; the dashboard's notifications for store owners.
		$module = '/storesuite/v1/modules/(?P<slug>[A-Za-z0-9_\-]+)';
		$rest   = array(
			'GET,POST /storesuite/v1/settings'      => 'admin',
			'GET /storesuite/v1/settings/sections'  => 'admin',
			'GET /storesuite/v1/modules'            => 'admin',
			'POST ' . $module . '/activate'         => 'admin',
			'POST ' . $module . '/deactivate'       => 'admin',
			'GET,POST ' . $module . '/settings'     => 'admin',
			'GET /storesuite/v1/changelog'          => 'admin',
			'GET /storesuite/v1/notifications/poll' => 'owner',
			'POST /storesuite/v1/notifications/seen'  => 'owner',
			'POST /storesuite/v1/notifications/clear' => 'owner',
		);

		$entries = array();
		foreach ( $pages as $query_var => $needs ) {
			$entries[ 'endpoint:' . $query_var ] = array( 'needs' => $needs );
		}
		foreach ( $ajax as $action => $needs ) {
			$entries[ 'ajax:' . $action ] = array( 'needs' => $needs );
		}
		foreach ( $rest as $route => $needs ) {
			$entries[ 'rest:' . $route ] = array( 'needs' => $needs );
		}

		// Import adds products; with "Update existing products" on it also
		// changes them. The page, each step and each batch.
		$import = array(
			array(
				'label'   => 'add only',
				'request' => array(),
				'needs'   => 'products.create',
			),
			array(
				'label'   => 'update existing',
				'request' => array( 'update_existing' => '1' ),
				'needs'   => array( 'all' => array( 'products.create', 'products.edit' ) ),
			),
		);

		$server_file = array(
			'label'   => 'server file',
			'request' => array( 'file_url' => 'products.csv' ),
			'needs'   => 'owner',
		);

		$entries['endpoint:import-products']                   = array( 'variants' => array_merge( $import, array( $server_file ) ) );
		$entries['ajax:woocommerce_do_ajax_product_import']    = array( 'variants' => array_merge( $import, array( $server_file ) ) );
		$entries['form:ProductImportController::handle_step_submission'] = array(
			'page'     => 'import-products',
			'variants' => array_map(
				static function ( $variant ) {
					// The upload step's form.
					$variant['request'] += array(
						'step'      => 'upload',
						'save_step' => '1',
					);
					return $variant;
				},
				array_merge( $import, array( $server_file ) )
			),
		);

		$entries['rest:GET /wc-analytics/reports'] = array( 'needs' => 'analytics.view' );
		$analytics = array(
			'performance-indicators'         => '',
			'performance-indicators/allowed' => '',
			'revenue/stats'                  => '',
			'products'                       => '',
			'products/stats' => '',
			'categories'                     => '',
			'variations'                     => '',
			'variations/stats' => '',
			'taxes'                          => '',
			'taxes/stats' => '',
			'stock'                          => '',
			'stock/stats' => '',
			'customers'                     => 'customers.view',
			'customers/stats'               => 'customers.view',
			'orders'                        => 'orders.view',
			'orders/stats'                  => 'orders.view',
			'coupons'                       => 'coupons.view',
			'coupons/stats'                 => 'coupons.view',
			'downloads'                     => 'orders.view',
			'downloads/stats'               => 'orders.view',
		);
		foreach ( $analytics as $report => $requirement ) {
			$entries[ 'rest:GET /wc-analytics/reports/' . $report ] = array(
				'needs' => $requirement ? array( 'all' => array( 'analytics.view', $requirement ) ) : 'analytics.view',
			);
		}
		$entries['rest:GET /wc-analytics/customers'] = array( 'needs' => array( 'all' => array( 'analytics.view', 'customers.view' ) ) );

		$export_variants = array(
			array(
				'label'   => 'customer report',
				'request' => array( 'type' => 'customers' ),
				'needs'   => array( 'all' => array( 'analytics.view', 'customers.export' ) ),
			),
			array(
				'label'   => 'other report',
				'request' => array( 'type' => 'products' ),
				'needs'   => 'owner',
			),
		);
		// WooCommerce 11.4 lets report types contain hyphens.
		$export = '/wc-analytics/reports/' . ( version_compare( WC_VERSION, '11.4.0', '>=' ) ? '(?P<type>[a-z-]+)' : '(?P<type>[a-z]+)' ) . '/export';
		$entries[ 'rest:POST,PUT,PATCH ' . $export ] = array( 'variants' => $export_variants );
		$entries[ 'rest:GET ' . $export . '/(?P<export_id>[a-z0-9]+)/status' ] = array( 'variants' => $export_variants );

		$entries['rest:GET /wc-analytics/leaderboards']         = array( 'needs' => 'analytics.view' );
		$entries['rest:GET /wc-analytics/leaderboards/allowed'] = array( 'needs' => 'analytics.view' );
		$entries['rest:GET /wc-analytics/leaderboards/(?P<leaderboard>\w+)'] = array(
			'variants' => array(
				array(
					'label' => 'aggregate',
					'request' => array( 'leaderboard' => 'products' ),
					'needs' => 'analytics.view',
				),
				array(
					'label' => 'customers',
					'request' => array( 'leaderboard' => 'customers' ),
					'needs' => array( 'all' => array( 'analytics.view', 'customers.view' ) ),
				),
				array(
					'label' => 'coupons',
					'request' => array( 'leaderboard' => 'coupons' ),
					'needs' => array( 'all' => array( 'analytics.view', 'coupons.view' ) ),
				),
			),
		);

		// AI text: product fields; integrations add their own fields' variants.
		$entries['ajax:storesuite_generate_product_field'] = array(
			'variants' => array(
				array(
					'label'   => 'product field',
					'request' => array( 'field' => 'title' ),
					'needs'   => array( 'any' => array( 'products.create', 'products.edit' ) ),
				),
			),
		);

		// An attribute row on the product form: adding a product, or editing one.
		$entries['ajax:storesuite_add_attribute'] = array(
			'variants' => array(
				array(
					'label'   => 'add form',
					'request' => array( 'product_id' => 0 ),
					'needs'   => 'products.create',
				),
				array(
					'label'   => 'saved product',
					'request' => array( 'product_id' => 1 ),
					'needs'   => 'products.edit',
				),
			),
		);

		// Hiding a list's columns and keeping its filters, for anyone who may
		// open the list.
		$entries[ 'ajax:' . ColumnManager::SAVE_ACTION ]  = array( 'variants' => self::list_view_variants( ColumnManager::lists() ) );
		$entries[ 'ajax:' . SavedFilters::SAVE_ACTION ]   = array( 'variants' => self::list_view_variants( SavedFilters::lists() ) );
		$entries[ 'ajax:' . SavedFilters::DELETE_ACTION ] = array( 'variants' => self::list_view_variants( SavedFilters::lists() ) );

		return self::order_entries( self::term_list_entries( $entries ) );
	}

	/**
	 * A request that names one of the dashboard's lists and needs view on
	 * that list's area. A list that is not registered, or names no registered
	 * area, is refused to all but store owners.
	 *
	 * @param array<string,array{area:string}> $lists List key => list.
	 * @return array[] Variants.
	 */
	private static function list_view_variants( array $lists ) {
		$variants = array(
			array(
				'label'   => 'unknown list',
				'request' => array( 'list' => 'unknown' ),
				'needs'   => 'owner',
			),
		);
		foreach ( $lists as $list => $config ) {
			$variants[] = array(
				'label'   => $list,
				'request' => array( 'list' => $list ),
				'needs'   => Registry::offers( $config['area'], 'view' ) ? $config['area'] . '.view' : 'owner',
			);
		}

		return $variants;
	}

	/**
	 * The term lists' shared actions, which check the area of the list they
	 * were sent from: bulk delete needs delete, quick edit needs edit.
	 *
	 * @param array<string,array> $entries Entries so far.
	 * @return array<string,array>
	 */
	private static function term_list_entries( array $entries ) {
		$variants = static function ( $action, $wrap ) {
			$list = array();
			foreach ( ListActions::AREAS as $object_type => $area ) {
				// Attributes themselves have no bulk delete.
				if ( 'delete' === $action && 'attribute' === $object_type ) {
					continue;
				}
				$list[] = array(
					'label'   => $object_type,
					'request' => $wrap( array( 'object_type' => $object_type ) ),
					'needs'   => $area . '.' . $action,
				);
			}
			return array( 'variants' => $list );
		};
		$plain    = static function ( $request ) {
			return $request;
		};

		$entries['ajax:storesuite_bulk_delete_terms']        = $variants( 'delete', $plain );
		$entries['ajax:storesuite_get_list_quick_edit_form'] = $variants( 'edit', $plain );
		$entries['ajax:storesuite_save_list_quick_edit']     = $variants(
			'edit',
			static function ( $request ) {
				return array( 'data' => $request );
			}
		);

		return $entries;
	}

	/**
	 * Orders: StoreSuite's order requests, WooCommerce's order requests the
	 * dashboard sends (guarded by Order\OrderPermissions) and the bulk
	 * action form.
	 *
	 * @param array<string,array> $entries Entries so far.
	 * @return array<string,array>
	 */
	private static function order_entries( array $entries ) {
		// Changing an order: Orders add while it is a new draft, Orders edit
		// once it is saved.
		$change = static function ( $field, $draft, $saved ) {
			return array(
				'variants' => array(
					array(
						'label'   => 'new draft',
						'request' => array( $field => $draft ),
						'needs'   => 'orders.create',
					),
					array(
						'label'   => 'saved order',
						'request' => array( $field => $saved ),
						'needs'   => 'orders.edit',
					),
				),
			);
		};

		// Requests that send the order form's status also need Orders refund
		// when it is "refunded".
		$change_with_status = array(
			'variants' => array(
				array(
					'label'   => 'new draft',
					'request' => array( 'order_id' => '@draft_order' ),
					'needs'   => 'orders.create',
				),
				array(
					'label'   => 'new draft as refunded',
					'request' => array(
						'order_id'     => '@draft_order',
						'order_status' => 'wc-refunded',
					),
					'needs'   => array( 'all' => array( 'orders.create', 'orders.refund' ) ),
				),
				array(
					'label'   => 'saved order',
					'request' => array( 'order_id' => '@order' ),
					'needs'   => 'orders.edit',
				),
				array(
					'label'   => 'saved order as refunded',
					'request' => array(
						'order_id'     => '@order',
						'order_status' => 'wc-refunded',
					),
					'needs'   => array( 'all' => array( 'orders.edit', 'orders.refund' ) ),
				),
			),
		);

		$entries['ajax:storesuite_create_order']          = $change_with_status;
		$entries['ajax:storesuite_add_shipping_to_order'] = $change_with_status;
		$entries['ajax:storesuite_add_order_note']        = $change( 'order_id', '@draft_order', '@order' );
		$entries['ajax:storesuite_delete_order_note']     = $change( 'note_id', '@draft_order_note', '@order_note' );

		foreach ( OrderPermissions::ORDER_REQUESTS as $action => $field ) {
			$entries[ 'wc_ajax:' . $action ] = 'note_id' === $field
				? $change( $field, '@draft_order_note', '@order_note' )
				: $change( $field, '@draft_order', '@order' );
		}

		// Issuing and deleting a refund.
		foreach ( OrderPermissions::REFUND_REQUESTS as $action ) {
			$entries[ 'wc_ajax:' . $action ] = array( 'needs' => 'orders.refund' );
		}

		// The orders list filters by customer, so search needs only view.
		$entries[ 'wc_ajax:' . OrderPermissions::CUSTOMER_SEARCH ]  = array( 'needs' => 'orders.view' );
		$entries[ 'wc_ajax:' . OrderPermissions::CUSTOMER_DETAILS ] = array(
			'variants' => array(
				array(
					'label'   => 'customer account',
					'request' => array( 'user_id' => '@customer' ),
					'needs'   => array( 'any' => array( 'orders.create', 'orders.edit' ) ),
				),
			),
		);

		// The orders list bulk actions: a status change edits, the trash deletes, the export exports.
		$bulk = static function ( $action ) {
			return array(
				'storesuite_bulk_action_nonce' => 'not-a-nonce',
				'action'                       => $action,
				'bulk_order_ids'               => array( '@order' ),
			);
		};

		$entries['form:OrderController::handle_order_bulk_actions'] = array(
			'variants' => array(
				array(
					'label'   => 'status change',
					'request' => $bulk( 'mark_completed' ),
					'needs'   => 'orders.edit',
				),
				array(
					'label'   => 'mark refunded',
					'request' => $bulk( 'mark_refunded' ),
					'needs'   => array( 'all' => array( 'orders.edit', 'orders.refund' ) ),
				),
				array(
					'label'   => 'trash',
					'request' => $bulk( 'trash' ),
					'needs'   => 'orders.delete',
				),
				array(
					'label'   => 'export',
					'request' => $bulk( 'export' ),
					'needs'   => 'orders.export',
				),
			),
		);

		return $entries;
	}
}
