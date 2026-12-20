<?php
/**
 * Staff permission registry.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Permission;

defined( 'ABSPATH' ) || exit;

/**
 * The dashboard areas staff permissions are given in, and the actions each
 * area offers.
 *
 * A permission is an area plus an action, held as the WordPress capability
 * `storesuite_{area}_{action}` and checked with storesuite_current_user_can().
 * Core registers its own areas here. Modules add theirs through the
 * `storesuite_capability_registry` filter, only while they are active, so the
 * role editor and the checks pick them up:
 *
 *     add_filter( 'storesuite_capability_registry', function ( $areas ) {
 *         $areas['bookings'] = array(
 *             'label'   => __( 'Bookings', 'my-module' ),
 *             'actions' => array( 'view', 'edit' ),
 *             'order'   => 95,
 *         );
 *         return $areas;
 *     } );
 *
 * Every area offers `view`; create, moderate, edit, reply, delete, refund and
 * export each imply it (see normalize()).
 */
class Registry {

	/**
	 * Every action an area can offer, in display order.
	 */
	const ACTIONS = array( 'view', 'create', 'moderate', 'edit', 'reply', 'delete', 'refund', 'export' );

	/**
	 * The WordPress capability behind a permission: `storesuite_{area}_{action}`,
	 * or `storesuite_access_dashboard` for the base permission whatever the
	 * action. storesuite_permission_cap() wraps this; code that can run
	 * before core's functions load on `init` calls it directly.
	 *
	 * @param string $area   Area key, or `access_dashboard`.
	 * @param string $action Action key.
	 * @return string
	 */
	public static function cap( $area, $action = 'view' ) {
		if ( 'access_dashboard' === $area ) {
			return 'storesuite_access_dashboard';
		}

		return 'storesuite_' . $area . '_' . $action;
	}

	/**
	 * The areas core registers.
	 *
	 * @return array<string,array{label:string,actions:string[],order:int}>
	 */
	public static function core_areas() {
		$crud = array( 'view', 'create', 'edit', 'delete' );

		return array(
			'products'   => array(
				'label'   => __( 'Products', 'storesuite' ),
				'actions' => array( 'view', 'create', 'edit', 'delete', 'export' ),
				'order'   => 10,
			),
			'orders'     => array(
				'label'   => __( 'Orders', 'storesuite' ),
				'actions' => array( 'view', 'create', 'edit', 'delete', 'refund', 'export' ),
				'order'   => 20,
			),
			'coupons'    => array(
				'label'   => __( 'Coupons', 'storesuite' ),
				'actions' => $crud,
				'order'   => 30,
			),
			'categories' => array(
				'label'   => __( 'Categories', 'storesuite' ),
				'actions' => $crud,
				'order'   => 40,
			),
			'tags'       => array(
				'label'   => __( 'Tags', 'storesuite' ),
				'actions' => $crud,
				'order'   => 50,
			),
			'brands'     => array(
				'label'   => __( 'Brands', 'storesuite' ),
				'actions' => $crud,
				'order'   => 60,
			),
			'attributes' => array(
				'label'   => __( 'Attributes', 'storesuite' ),
				'actions' => $crud,
				'order'   => 70,
			),
			'analytics'  => array(
				'label'   => __( 'Analytics', 'storesuite' ),
				'actions' => array( 'view' ),
				'order'   => 80,
			),
		);
	}

	/**
	 * Every registered area, core and module, in display order.
	 *
	 * Entries a filter malformed are dropped, actions are limited to the
	 * known ones in their display order, and `view` is always offered.
	 *
	 * @return array<string,array{label:string,actions:string[],order:int}>
	 */
	public static function areas() {
		/**
		 * Filter the staff permission areas.
		 *
		 * @param array $areas Area key => array{
		 *     @type string   $label   Name shown in the role editor.
		 *     @type string[] $actions Actions the area offers (see Registry::ACTIONS).
		 *     @type int      $order   Display order; lower comes first.
		 * }
		 */
		$filtered = apply_filters( 'storesuite_capability_registry', self::core_areas() );
		$areas    = array();
		$position = 0;

		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $area ) {
			if ( ! is_string( $key ) || sanitize_key( $key ) !== $key || 'access_dashboard' === $key || ! is_array( $area ) ) {
				continue;
			}

			$actions = isset( $area['actions'] ) && is_array( $area['actions'] ) ? $area['actions'] : array();

			$areas[ $key ] = array(
				'label'    => isset( $area['label'] ) ? (string) $area['label'] : $key,
				'actions'  => array_values( array_intersect( self::ACTIONS, array_merge( array( 'view' ), array_filter( $actions, 'is_string' ) ) ) ),
				'order'    => isset( $area['order'] ) ? (int) $area['order'] : 100,
				'position' => $position++,
			);
		}

		uasort(
			$areas,
			static function ( $a, $b ) {
				return array( $a['order'], $a['position'] ) <=> array( $b['order'], $b['position'] );
			}
		);

		foreach ( $areas as &$area ) {
			unset( $area['position'] );
		}
		unset( $area );

		return $areas;
	}

	/**
	 * Whether an area is registered and offers an action.
	 *
	 * @param string $area   Area key.
	 * @param string $action Action key.
	 * @return bool
	 */
	public static function offers( $area, $action ) {
		$areas = self::areas();

		return isset( $areas[ $area ] ) && in_array( $action, $areas[ $area ]['actions'], true );
	}

	/**
	 * Every permission there is: each area with all the actions it offers.
	 *
	 * @return array<string,string[]> Area key => action keys.
	 */
	public static function all() {
		return wp_list_pluck( self::areas(), 'actions' );
	}

	/**
	 * Clean a permissions map (area key => action keys).
	 *
	 * Keeps only registered areas and the actions they offer, adds `view` to
	 * every area holding another action, orders both as the registry does,
	 * and leaves out areas with no actions.
	 *
	 * @param mixed $permissions Raw map, e.g. from a REST request.
	 * @return array<string,string[]>
	 */
	public static function normalize( $permissions ) {
		$clean = array();

		if ( ! is_array( $permissions ) ) {
			return $clean;
		}

		foreach ( self::areas() as $key => $area ) {
			if ( empty( $permissions[ $key ] ) || ! is_array( $permissions[ $key ] ) ) {
				continue;
			}

			$held = array_intersect( $area['actions'], array_filter( $permissions[ $key ], 'is_string' ) );
			if ( $held ) {
				$clean[ $key ] = array_values( array_intersect( $area['actions'], array_merge( array( 'view' ), $held ) ) );
			}
		}

		return $clean;
	}

	/**
	 * The capability map for a permissions map, as WP_Role stores it.
	 *
	 * @param array<string,string[]> $permissions Permissions map.
	 * @return array<string,bool> Capability => true.
	 */
	public static function caps( array $permissions ) {
		$caps = array();

		foreach ( $permissions as $area => $actions ) {
			foreach ( (array) $actions as $action ) {
				$caps[ self::cap( $area, $action ) ] = true;
			}
		}

		return $caps;
	}

	/**
	 * The area and action a `storesuite_{area}_{action}` capability stands
	 * for, whether or not the area is registered right now.
	 *
	 * @param string $cap Capability name.
	 * @return array{0:string,1:string}|null Area and action, or null for any
	 *                                       other capability.
	 */
	public static function parse_cap( $cap ) {
		if ( ! is_string( $cap ) || ! preg_match( '/^storesuite_([a-z0-9_]+)_(' . implode( '|', self::ACTIONS ) . ')$/', $cap, $match ) ) {
			return null;
		}

		return array( $match[1], $match[2] );
	}

	/**
	 * The registered permissions a capability map holds.
	 *
	 * @param array $caps Capability => granted, as on WP_Role or WP_User.
	 * @return array<string,string[]> Permissions map.
	 */
	public static function from_caps( array $caps ) {
		$permissions = array();

		foreach ( self::all() as $area => $actions ) {
			foreach ( $actions as $action ) {
				if ( ! empty( $caps[ self::cap( $area, $action ) ] ) ) {
					$permissions[ $area ][] = $action;
				}
			}
		}

		return $permissions;
	}

	/**
	 * The registered permissions the current user holds. Store owners
	 * (`manage_woocommerce`) hold every one.
	 *
	 * @return array<string,string[]> Permissions map.
	 */
	public static function current_user_permissions() {
		$permissions = array();

		foreach ( array_keys( self::all() ) as $area ) {
			$actions = self::current_user_actions( $area );
			if ( $actions ) {
				$permissions[ $area ] = $actions;
			}
		}

		return $permissions;
	}

	/**
	 * The actions of one area the current user may perform, for an app's
	 * config.
	 *
	 * @param string $area Area key.
	 * @return string[]
	 */
	public static function current_user_actions( $area ) {
		$actions = array();

		foreach ( self::all()[ $area ] ?? array() as $action ) {
			if ( storesuite_current_user_can( $area, $action ) ) {
				$actions[] = $action;
			}
		}

		return $actions;
	}
}
