<?php
/**
 * Employee Manager — role definitions & lifecycle.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EmployeeManager;

use PluginizeLab\StoreSuite\Permission\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and manages the staff roles.
 *
 * Predefined roles ship with fixed permission sets. Custom roles are real WP
 * roles (slug `storesuite_custom_{key}`) whose permissions the store owner
 * picks in the role editor. Both flavours are prefixed `storesuite_` so they
 * are easy to enumerate and remove on uninstall.
 *
 * A role's permissions are a map of area => actions (see
 * Permission\Registry), held as `storesuite_{area}_{action}` capabilities.
 * Roles are additive (they only grant `read`, dashboard access and those
 * capabilities), so a staff user gets exactly the dashboard actions their
 * role allows and nothing in wp-admin.
 */
class Roles {

	const ROLE_PREFIX        = 'storesuite_';
	const CUSTOM_ROLE_PREFIX = 'storesuite_custom_';

	/**
	 * Version of the predefined roles' definitions. Bump it whenever
	 * predefined() changes, so existing sites rebuild the roles.
	 */
	const DEFINITION_VERSION = '7';

	/**
	 * Option holding the definition version the predefined roles were built from.
	 */
	const VERSION_OPTION = 'storesuite_staff_roles_version';

	/**
	 * Predefined roles: role slug => [ label, permissions ].
	 *
	 * The sets name module areas (customers, inventory, reviews, history,
	 * team, roles) whether or not those modules are active, so turning a
	 * module on later needs no rebuild.
	 *
	 * @return array<string,array{label:string,permissions:array<string,string[]>}>
	 */
	public static function predefined() {
		$crud          = array( 'view', 'create', 'edit', 'delete' );
		$products_full = array( 'view', 'create', 'edit', 'delete', 'export' );
		$view          = array( 'view' );

		return array(
			'storesuite_shop_manager'    => array(
				'label'       => __( 'Shop Manager', 'storesuite' ),
				'permissions' => array(
					'products'   => $products_full,
					'orders'     => array( 'view', 'create', 'edit', 'delete', 'refund', 'export' ),
					'coupons'    => $crud,
					'categories' => $crud,
					'tags'       => $crud,
					'brands'     => $crud,
					'attributes' => $crud,
					'analytics'  => $view,
					'customers'  => array( 'view', 'create', 'edit', 'export' ),
					'inventory'  => array( 'view', 'edit', 'export' ),
					'reviews'    => array( 'view', 'moderate', 'reply', 'delete' ),
					'history'    => $view,
					'team'       => $crud,
					'roles'      => $crud,
				),
			),
			'storesuite_order_fulfiller' => array(
				'label'       => __( 'Order Fulfiller', 'storesuite' ),
				'permissions' => array(
					'orders' => array( 'view', 'edit' ),
				),
			),
			'storesuite_product_editor'  => array(
				'label'       => __( 'Product Editor', 'storesuite' ),
				'permissions' => array(
					'products'   => $products_full,
					'categories' => $crud,
					'tags'       => $crud,
					'brands'     => $crud,
					'attributes' => $crud,
					'inventory'  => array( 'view', 'edit' ),
					'reviews'    => array( 'view', 'reply' ),
				),
			),
			'storesuite_read_only'       => array(
				'label'       => __( 'Read Only', 'storesuite' ),
				'permissions' => array(
					'products'   => $view,
					'orders'     => $view,
					'coupons'    => $view,
					'categories' => $view,
					'tags'       => $view,
					'brands'     => $view,
					'attributes' => $view,
					'analytics'  => $view,
					'customers'  => $view,
					'inventory'  => $view,
					'reviews'    => $view,
					'history'    => $view,
				),
			),
		);
	}

	/**
	 * Create the predefined roles, rebuilding any that exist so their
	 * permissions match predefined() exactly, and record the definition
	 * version. Called on module activation.
	 *
	 * @return void
	 */
	public static function install() {
		foreach ( self::predefined() as $slug => $def ) {
			self::upsert_role( $slug, $def['label'], $def['permissions'] );
		}

		update_option( self::VERSION_OPTION, self::DEFINITION_VERSION );
	}

	/**
	 * Rebuild the predefined roles when they were built from another
	 * definition version. Runs on every boot of the active module.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( self::DEFINITION_VERSION !== get_option( self::VERSION_OPTION ) ) {
			self::install();
		}
	}

	/**
	 * Create or replace a role holding exactly the given permissions, plus
	 * `read` and dashboard access.
	 *
	 * @param string                 $slug        Role slug.
	 * @param string                 $label       Display name.
	 * @param array<string,string[]> $permissions Area => actions.
	 * @return void
	 */
	public static function upsert_role( $slug, $label, array $permissions ) {
		$caps = array_merge(
			array(
				'read'                                         => true,
				Registry::cap( 'access_dashboard' ) => true,
			),
			Registry::caps( $permissions )
		);

		// remove_role + add_role guarantees the cap set matches exactly (WP has
		// no "replace caps" API; add_role is a no-op if the role exists).
		remove_role( $slug );
		add_role( $slug, $label, $caps );
	}

	/**
	 * All StoreSuite-managed roles, keyed by slug.
	 *
	 * `permissions` lists the registered areas only. `areas` names every
	 * area the role holds any action in; it serves the current role form
	 * until the role editor grid replaces it.
	 *
	 * @return array<string,array{slug:string,label:string,permissions:array,areas:string[],is_custom:bool,is_predefined:bool}>
	 */
	public static function all() {
		$roles  = array();
		$wp     = wp_roles();
		$predef = self::predefined();

		foreach ( $wp->roles as $slug => $data ) {
			if ( 0 !== strpos( $slug, self::ROLE_PREFIX ) ) {
				continue;
			}

			$permissions    = Registry::from_caps( (array) $data['capabilities'] );
			$roles[ $slug ] = array(
				'slug'          => $slug,
				'label'         => $data['name'],
				'permissions'   => $permissions,
				'is_custom'     => 0 === strpos( $slug, self::CUSTOM_ROLE_PREFIX ),
				'is_predefined' => isset( $predef[ $slug ] ),
			);
		}

		return $roles;
	}

	/**
	 * Every permission a role's capabilities hold, including areas that are
	 * not registered right now (a module turned off, say).
	 *
	 * @param string $slug Role slug.
	 * @return array<int,array{0:string,1:string}> List of [ area, action ].
	 */
	public static function held_permissions( $slug ) {
		$role = get_role( $slug );
		$held = array();

		foreach ( $role ? $role->capabilities : array() as $cap => $granted ) {
			$permission = $granted ? Registry::parse_cap( $cap ) : null;
			if ( $permission ) {
				$held[] = $permission;
			}
		}

		return $held;
	}

	/**
	 * What a role holds in areas that are not registered right now.
	 *
	 * @param string $slug Role slug.
	 * @return array<string,string[]> Permissions map.
	 */
	private static function unregistered_permissions( $slug ) {
		$registered = Registry::all();
		$held       = array();

		foreach ( self::held_permissions( $slug ) as $permission ) {
			if ( ! isset( $registered[ $permission[0] ] ) ) {
				$held[ $permission[0] ][] = $permission[1];
			}
		}

		return $held;
	}

	/**
	 * Create a custom role from a label + permissions map, or update one.
	 *
	 * The permissions are normalised first: unknown areas and actions are
	 * dropped and every area holding an action also gets view. A new role's
	 * slug comes from its label and must not exist yet. An update only
	 * reaches an existing custom role, so no other WordPress role (such as
	 * `administrator`) can be rewritten through this path.
	 *
	 * @param string $label       Display name.
	 * @param array  $permissions Area => actions.
	 * @param string $slug        Existing custom role slug (for edits), or '' to create.
	 * @return string|\WP_Error The role slug, or an error.
	 */
	public static function save_custom_role( $label, array $permissions, $slug = '' ) {
		$label = sanitize_text_field( $label );
		if ( '' === $label ) {
			return new \WP_Error( 'storesuite_invalid_role', __( 'A role name is required.', 'storesuite' ) );
		}

		$is_new = '' === $slug;
		if ( $is_new ) {
			$key = sanitize_key( str_replace( '-', '_', sanitize_title( $label ) ) );
			if ( '' === $key ) {
				return new \WP_Error( 'storesuite_invalid_role', __( 'Use letters or numbers in the role name.', 'storesuite' ) );
			}

			$slug = self::CUSTOM_ROLE_PREFIX . $key;
			if ( get_role( $slug ) ) {
				return new \WP_Error( 'storesuite_role_exists', __( 'A role with that name already exists.', 'storesuite' ) );
			}
		} elseif ( ! self::is_custom_role( $slug ) ) {
			return new \WP_Error( 'storesuite_not_custom', __( 'Only custom roles can be changed.', 'storesuite' ) );
		}

		// Areas of modules that are off can't be shown or changed right now;
		// keep what the role holds there for when they come back on.
		self::upsert_role( $slug, $label, Registry::normalize( $permissions ) + self::unregistered_permissions( $slug ) );

		/**
		 * Fires after a custom role was added (`storesuite_role_created`) or
		 * its name or permissions saved (`storesuite_role_updated`).
		 *
		 * @param string $slug  Role slug.
		 * @param string $label Role name.
		 */
		do_action( $is_new ? 'storesuite_role_created' : 'storesuite_role_updated', $slug, $label );

		return $slug;
	}

	/**
	 * Delete a custom role nobody on the team holds, moving any other users
	 * with that role (assigned outside StoreSuite) to a fallback.
	 *
	 * @param string $slug     Role slug (must be a custom role).
	 * @param string $fallback Role to move affected users to (default customer).
	 * @return bool|\WP_Error
	 */
	public static function delete_custom_role( $slug, $fallback = 'customer' ) {
		if ( ! self::is_custom_role( $slug ) ) {
			return new \WP_Error( 'storesuite_not_custom', __( 'Only custom roles can be deleted.', 'storesuite' ) );
		}

		$members = EmployeeManager::count_by_role()[ $slug ] ?? 0;
		if ( $members > 0 ) {
			return new \WP_Error(
				'storesuite_role_in_use',
				sprintf(
					/* translators: %d: number of employees with the role. */
					_n(
						'%d employee has this role. Give them another role first.',
						'%d employees have this role. Give them another role first.',
						$members,
						'storesuite'
					),
					$members
				)
			);
		}

		$label = wp_roles()->role_names[ $slug ] ?? $slug;
		self::reassign_users( $slug, $fallback );
		remove_role( $slug );

		/**
		 * Fires after a custom role was deleted.
		 *
		 * @param string $slug  Role slug.
		 * @param string $label Role name.
		 */
		do_action( 'storesuite_role_deleted', $slug, $label );

		return true;
	}

	/**
	 * Is $slug an existing custom StoreSuite role?
	 *
	 * @param string $slug Role slug.
	 * @return bool
	 */
	public static function is_custom_role( $slug ) {
		return is_string( $slug )
			&& 0 === strpos( $slug, self::CUSTOM_ROLE_PREFIX )
			&& null !== get_role( $slug );
	}

	/**
	 * Move every user holding $from to $to.
	 *
	 * @param string $from Source role slug.
	 * @param string $to   Destination role slug.
	 * @return void
	 */
	public static function reassign_users( $from, $to ) {
		$users = get_users( array( 'role' => $from ) );
		foreach ( $users as $user ) {
			$user->remove_role( $from );
			$user->add_role( $to );
		}
	}

	/**
	 * Remove every StoreSuite-managed role, reassigning holders to `customer`
	 * (or a valid non-StoreSuite default/subscriber fallback when WooCommerce
	 * is unavailable), and forget the definition version. Called on module
	 * uninstall only.
	 *
	 * @return void
	 */
	public static function remove_all() {
		$managed  = array_keys( self::all() );
		$default  = (string) get_option( 'default_role', 'subscriber' );
		$fallback = '';

		if ( get_role( 'customer' ) ) {
			$fallback = 'customer';
		} elseif ( '' !== $default && 0 !== strpos( $default, self::ROLE_PREFIX ) && ! in_array( $default, $managed, true ) && get_role( $default ) ) {
			$fallback = $default;
		} elseif ( get_role( 'subscriber' ) ) {
			$fallback = 'subscriber';
		}

		foreach ( $managed as $slug ) {
			if ( '' !== $fallback ) {
				self::reassign_users( $slug, $fallback );
			}
			remove_role( $slug );
		}

		delete_option( self::VERSION_OPTION );
	}
}
