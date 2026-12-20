<?php

namespace PluginizeLab\StoreSuite\ListTable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The columns of the dashboard's lists, and which of them each user hides
 * through the "Columns" menu in a list's toolbar.
 *
 * To put the menu on a list:
 *
 * 1. Register the list's columns in core_lists(), or from an extension
 *    through the `storesuite_list_columns` filter. The list key is the
 *    list's dashboard endpoint key, so the menu's script loads there.
 * 2. Print storesuite_list_column_attrs( $list, $column ) inside each
 *    registered column's `<th>` and `<td>` tag.
 * 3. Load the menu in the list's toolbar: storesuite_get_template_part(
 *    'shared/column-manager', '', array( 'list' => $list ) ).
 *
 * The checkbox and Actions columns always show, so they are not registered.
 * Columns added to the Orders list through `storesuite_order_list_columns`
 * are registered by themselves, under added_order_column_key().
 */
class ColumnManager {

	/**
	 * User meta holding the keys of the columns the user hid, per list:
	 * list key => column keys.
	 */
	const HIDDEN_COLUMNS_META = '_storesuite_hidden_columns';

	/**
	 * The AJAX action that saves a list's hidden columns, and its nonce action.
	 */
	const SAVE_ACTION = 'storesuite_save_list_columns';

	/**
	 * Hidden columns already worked out in this request, since every cell of
	 * a list asks: `{user ID}:{list}` => column keys.
	 *
	 * @var array<string,string[]>
	 */
	private static $hidden = array();

	/**
	 * The constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
	}

	/**
	 * Core's lists and their columns, in table order.
	 *
	 * @return array<string,array>
	 */
	private static function core_lists() {
		$term_columns = array(
			'image'       => array( 'label' => __( 'Image', 'storesuite' ) ),
			'name'        => array(
				'label'  => __( 'Name', 'storesuite' ),
				'locked' => true,
			),
			'description' => array( 'label' => __( 'Description', 'storesuite' ) ),
			'parent'      => array( 'label' => __( 'Parent', 'storesuite' ) ),
			'slug'        => array( 'label' => __( 'Slug', 'storesuite' ) ),
			'count'       => array( 'label' => __( 'Count', 'storesuite' ) ),
		);

		return array(
			'products'   => array(
				'area'    => 'products',
				'columns' => array(
					'image'    => array( 'label' => __( 'Image', 'storesuite' ) ),
					'name'     => array(
						'label'  => __( 'Name', 'storesuite' ),
						'locked' => true,
					),
					'category' => array( 'label' => __( 'Category', 'storesuite' ) ),
					'status'   => array( 'label' => __( 'Status', 'storesuite' ) ),
					'sku'      => array( 'label' => __( 'SKU', 'storesuite' ) ),
					'stock'    => array( 'label' => __( 'Stock', 'storesuite' ) ),
					'price'    => array( 'label' => __( 'Price', 'storesuite' ) ),
					'type'     => array( 'label' => __( 'Type', 'storesuite' ) ),
				),
			),
			'orders'     => array(
				'area'    => 'orders',
				'columns' => array(
					'order'    => array(
						'label'  => __( 'Order', 'storesuite' ),
						'locked' => true,
					),
					'status'   => array( 'label' => __( 'Status', 'storesuite' ) ),
					'total'    => array( 'label' => __( 'Order Total', 'storesuite' ) ),
					'items'    => array( 'label' => __( 'Total Items', 'storesuite' ) ),
					'customer' => array( 'label' => __( 'Customer', 'storesuite' ) ),
					'phone'    => array( 'label' => __( 'Billing Phone', 'storesuite' ) ),
					'date'     => array( 'label' => __( 'Date', 'storesuite' ) ),
				) + self::added_order_columns(),
			),
			'coupons'    => array(
				'area'    => 'coupons',
				'columns' => array(
					'code'        => array(
						'label'  => __( 'Code', 'storesuite' ),
						'locked' => true,
					),
					'type'        => array( 'label' => __( 'Type', 'storesuite' ) ),
					'amount'      => array( 'label' => __( 'Amount', 'storesuite' ) ),
					'description' => array( 'label' => __( 'Description', 'storesuite' ) ),
					'usage'       => array( 'label' => __( 'Usage / Limit', 'storesuite' ) ),
					'expiry'      => array( 'label' => __( 'Expiry Date', 'storesuite' ) ),
					'status'      => array( 'label' => __( 'Status', 'storesuite' ) ),
				),
			),
			'categories' => array(
				'area'    => 'categories',
				'columns' => $term_columns,
			),
			'tags'       => array(
				'area'    => 'tags',
				'columns' => array_diff_key( $term_columns, array_flip( array( 'image', 'parent' ) ) ),
			),
			'brands'     => array(
				'area'    => 'brands',
				'columns' => $term_columns,
			),
		);
	}

	/**
	 * The columns extensions add to the Orders list, such as shipment
	 * tracking.
	 *
	 * @return array<string,array{label:string}>
	 */
	private static function added_order_columns() {
		$columns = array();

		/** This filter is documented in templates/orders/orders.php */
		foreach ( (array) apply_filters( 'storesuite_order_list_columns', array() ) as $key => $label ) {
			$columns[ self::added_order_column_key( $key ) ] = array( 'label' => (string) $label );
		}

		return $columns;
	}

	/**
	 * The key here of a column an extension adds to the Orders list. The
	 * prefix keeps it apart from a column of the list's own with that key,
	 * and the `storesuite_order_list_columns` filter takes any key.
	 *
	 * @param string|int $key The column's key in that filter.
	 * @return string
	 */
	public static function added_order_column_key( $key ) {
		return 'added_' . sanitize_key( $key );
	}

	/**
	 * Every list whose columns can be shown and hidden. Entries a filter
	 * malformed are dropped.
	 *
	 * @return array<string,array{area:string,columns:array<string,array{label:string,locked:bool}>}>
	 */
	public static function lists() {
		/**
		 * Filter the lists with a "Columns" menu and the columns it offers.
		 *
		 * @param array $lists List key (the list's dashboard endpoint key) => array{
		 *     @type string $area    Permission area the list belongs to; its
		 *                           `view` permission is needed to save a choice.
		 *     @type array  $columns Column key => array{
		 *         @type string $label  Name shown in the menu.
		 *         @type bool   $locked Whether the column always shows, as the
		 *                              one that identifies a row does. Default false.
		 *     }
		 * }
		 */
		$filtered = apply_filters( 'storesuite_list_columns', self::core_lists() );
		$lists    = array();

		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $list ) {
			if ( sanitize_key( $key ) !== $key || ! isset( $list['columns'] ) || ! is_array( $list['columns'] ) ) {
				continue;
			}

			$columns = array();
			foreach ( $list['columns'] as $column_key => $column ) {
				if ( sanitize_key( $column_key ) === $column_key && isset( $column['label'] ) && is_string( $column['label'] ) ) {
					$columns[ $column_key ] = array(
						'label'  => $column['label'],
						'locked' => ! empty( $column['locked'] ),
					);
				}
			}

			$lists[ $key ] = array(
				'area'    => isset( $list['area'] ) && is_string( $list['area'] ) ? $list['area'] : '',
				'columns' => $columns,
			);
		}

		return $lists;
	}

	/**
	 * The keys of the columns the current user hid on a list.
	 *
	 * @param string $list_key List key.
	 * @return string[]
	 */
	public static function hidden( $list_key ) {
		$key = get_current_user_id() . ':' . $list_key;

		if ( ! isset( self::$hidden[ $key ] ) ) {
			self::$hidden[ $key ] = self::hideable( $list_key, self::stored()[ $list_key ] ?? array() );
		}

		return self::$hidden[ $key ];
	}

	/**
	 * AJAX: save which columns of a list the current user hides. `hidden`
	 * holds their keys; without any, every column is shown again.
	 *
	 * @return void
	 */
	public function handle_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Decides the permission only; the nonce is verified next.
		$list  = isset( $_POST['list'] ) ? sanitize_key( wp_unslash( $_POST['list'] ) ) : '';
		$lists = self::lists();

		// An unknown list has no area, which only store owners get past.
		storesuite_ajax_require( $lists[ $list ]['area'] ?? '', 'view' );
		check_ajax_referer( self::SAVE_ACTION, 'security' );

		if ( ! isset( $lists[ $list ] ) ) {
			wp_send_json_error( array( 'error' => __( 'Invalid request.', 'storesuite' ) ), 400 );
		}

		$hidden = isset( $_POST['hidden'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['hidden'] ) ) : array();

		$stored          = self::stored();
		$stored[ $list ] = self::hideable( $list, $hidden );
		update_user_meta( get_current_user_id(), self::HIDDEN_COLUMNS_META, array_filter( $stored ) );
		self::$hidden = array();

		wp_send_json_success( array( 'hidden' => $stored[ $list ] ) );
	}

	/**
	 * Only the keys of columns the list has and lets users hide, in the
	 * list's order.
	 *
	 * @param string   $list_key List key.
	 * @param string[] $keys     Column keys.
	 * @return string[]
	 */
	private static function hideable( $list_key, array $keys ) {
		$columns = $keys ? self::lists()[ $list_key ]['columns'] ?? array() : array();

		return array_values( array_intersect( array_keys( wp_list_filter( $columns, array( 'locked' => false ) ) ), $keys ) );
	}

	/**
	 * The current user's stored choice for every list.
	 *
	 * @return array<string,string[]> List key => hidden column keys.
	 */
	private static function stored() {
		$stored = get_user_meta( get_current_user_id(), self::HIDDEN_COLUMNS_META, true );

		return is_array( $stored ) ? array_filter( $stored, 'is_array' ) : array();
	}
}
