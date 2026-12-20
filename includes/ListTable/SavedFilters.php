<?php

namespace PluginizeLab\StoreSuite\ListTable;

use PluginizeLab\StoreSuite\Order\OrderManager;
use PluginizeLab\StoreSuite\Product\Products;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The saved filters of the dashboard's lists: filter values, search text and
 * sorting a user keeps under a name, and applies again by opening the list at
 * an address that carries them.
 *
 * To put the "Saved filters" menu on a list:
 *
 * 1. Register the list in core_lists(), or from an extension through the
 *    `storesuite_saved_filter_lists` filter. The list key is the list's
 *    dashboard endpoint key: the menu's script loads there, and its saved
 *    filters open that page.
 * 2. Load the menu in the list's toolbar: storesuite_get_template_part(
 *    'shared/saved-filters', '', array( 'list' => $list ) ).
 */
class SavedFilters {

	/**
	 * User meta holding the user's saved filters, per list: list key =>
	 * saved filter ID => array{name:string,values:array<string,string>}.
	 */
	const META = '_storesuite_saved_filters';

	/**
	 * The AJAX action that saves a filter, and its nonce action.
	 */
	const SAVE_ACTION = 'storesuite_save_list_filter';

	/**
	 * The AJAX action that deletes a saved filter, and its nonce action.
	 */
	const DELETE_ACTION = 'storesuite_delete_list_filter';

	/**
	 * How many filters a user can save per list.
	 */
	const LIMIT = 20;

	/**
	 * The constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
		add_action( 'wp_ajax_' . self::DELETE_ACTION, array( $this, 'handle_delete' ) );
	}

	/**
	 * Core's lists with saved filters.
	 *
	 * @return array<string,array>
	 */
	private static function core_lists() {
		return array(
			'orders'   => array(
				'area'   => 'orders',
				'values' => array( new OrderManager(), 'get_address_values' ),
			),
			'products' => array(
				'area'   => 'products',
				'values' => array( Products::class, 'get_address_values' ),
			),
		);
	}

	/**
	 * Every list with saved filters. Entries a filter malformed are dropped.
	 *
	 * @return array<string,array{area:string,values:callable}>
	 */
	public static function lists() {
		/**
		 * Filter the lists with a "Saved filters" menu.
		 *
		 * @param array $lists List key (the list's dashboard endpoint key) => array{
		 *     @type string   $area   Permission area the list belongs to; its
		 *                            `view` permission is needed to save or delete.
		 *     @type callable $values Takes the unslashed query values of an address
		 *                            and returns the filter, search and sort values
		 *                            the list knows and can use, sanitized, as address
		 *                            key => value. Nothing else is ever saved.
		 * }
		 */
		$filtered = apply_filters( 'storesuite_saved_filter_lists', self::core_lists() );
		$lists    = array();

		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $list ) {
			if ( sanitize_key( $key ) === $key && isset( $list['values'] ) && is_callable( $list['values'] ) ) {
				$lists[ $key ] = array(
					'area'   => isset( $list['area'] ) && is_string( $list['area'] ) ? $list['area'] : '',
					'values' => $list['values'],
				);
			}
		}

		return $lists;
	}

	/**
	 * The filter, search and sort values among an address's query values
	 * that a list knows and can use.
	 *
	 * @param string $list_key List key.
	 * @param array  $query    Unslashed query values.
	 * @return array<string,string> Address key => value, without the empty ones.
	 */
	public static function active_values( $list_key, array $query ) {
		return array_filter( array_map( 'strval', call_user_func( self::lists()[ $list_key ]['values'], $query ) ), 'strlen' );
	}

	/**
	 * The current user's saved filters for a list, as its menu shows them:
	 * oldest first.
	 *
	 * @param string               $list_key List key.
	 * @param array<string,string> $active   The list's active_values().
	 * @return array[] Each with the saved filter's `id`, `name` and `url`, and
	 *                 whether its values are the active ones (`is_active`).
	 */
	public static function menu_items( $list_key, array $active ) {
		$items = array();
		foreach ( self::stored()[ $list_key ] ?? array() as $id => $filter ) {
			$items[] = array(
				'id'        => $id,
				'name'      => $filter['name'],
				'url'       => add_query_arg( array_map( 'rawurlencode', $filter['values'] ), storesuite_get_navigation_url( $list_key ) ),
				// Compared by what the list can still use, since applying ignores the rest.
				'is_active' => $active && self::active_values( $list_key, $filter['values'] ) === $active,
			);
		}

		return $items;
	}

	/**
	 * AJAX: keep the list's values in `filters` under `name` for the current
	 * user. Answers with the saved filter's markup for the menu.
	 *
	 * @return void
	 */
	public function handle_save() {
		$list = self::requested_list();
		check_ajax_referer( self::SAVE_ACTION, 'security' );

		$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$values = self::active_values( $list, isset( $_POST['filters'] ) ? (array) wp_unslash( $_POST['filters'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each list sanitizes its own values.

		if ( '' === $name ) {
			wp_send_json_error( array( 'error' => __( 'Enter a name.', 'storesuite' ) ) );
		}
		if ( ! $values ) {
			wp_send_json_error( array( 'error' => __( 'There is no filter, search or sorting to save.', 'storesuite' ) ) );
		}

		$stored = self::stored();
		$names  = array_map( 'wc_strtolower', wp_list_pluck( $stored[ $list ] ?? array(), 'name' ) );

		if ( in_array( wc_strtolower( $name ), $names, true ) ) {
			wp_send_json_error( array( 'error' => __( 'You already have a saved filter with this name on this list. Choose another name.', 'storesuite' ) ) );
		}
		if ( count( $names ) >= self::LIMIT ) {
			wp_send_json_error(
				array(
					/* translators: %d: how many filters a user can save per list. */
					'error' => sprintf( __( 'You already have %d saved filters on this list. Delete one to save another.', 'storesuite' ), self::LIMIT ),
				)
			);
		}

		$stored[ $list ][ wp_generate_uuid4() ] = array(
			'name'   => $name,
			'values' => $values,
		);
		self::store( $stored );

		$items = self::menu_items( $list, $values );
		ob_start();
		storesuite_get_template_part( 'shared/saved-filter-item', '', array( 'item' => end( $items ) ) );
		wp_send_json_success( array( 'item' => ob_get_clean() ) );
	}

	/**
	 * AJAX: delete the current user's saved filter `id`. One that is gone
	 * already, as after a delete in another tab, is no error.
	 *
	 * @return void
	 */
	public function handle_delete() {
		$list = self::requested_list();
		check_ajax_referer( self::DELETE_ACTION, 'security' );

		$stored = self::stored();
		unset( $stored[ $list ][ isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '' ] );
		self::store( $stored );

		wp_send_json_success();
	}

	/**
	 * The list a request names. Ends the request unless the current user may
	 * view it.
	 *
	 * @return string List key.
	 */
	private static function requested_list() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Decides the permission only; the handlers verify the nonce next.
		$list  = isset( $_POST['list'] ) ? sanitize_key( wp_unslash( $_POST['list'] ) ) : '';
		$lists = self::lists();

		// An unknown list has no area, which only store owners get past.
		storesuite_ajax_require( $lists[ $list ]['area'] ?? '', 'view' );
		if ( ! isset( $lists[ $list ] ) ) {
			wp_send_json_error( array( 'error' => __( 'Invalid request.', 'storesuite' ) ), 400 );
		}

		return $list;
	}

	/**
	 * The current user's saved filters for every list.
	 *
	 * @return array<string,array<string,array{name:string,values:array<string,string>}>> List key => saved filter ID => saved filter.
	 */
	private static function stored() {
		$stored = get_user_meta( get_current_user_id(), self::META, true );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Replace the current user's saved filters.
	 *
	 * @param array $stored As stored() returns them.
	 * @return void
	 */
	private static function store( array $stored ) {
		update_user_meta( get_current_user_id(), self::META, wp_slash( array_filter( $stored ) ) );
	}
}
