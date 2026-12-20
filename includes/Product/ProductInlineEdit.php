<?php
/**
 * Inline edit of the Products list.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves one cell of one product, changed in place in the Products list, and
 * answers with the product's fresh row.
 *
 * A field needs three things: its current value in editable_values(), which
 * decides when it can be edited, a setter in set_field(), and an editor in
 * assets/frontend/product-inline-edit.js.
 */
class ProductInlineEdit {
	/**
	 * The constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_storesuite_product_inline_edit', array( $this, 'handle_inline_edit_ajax' ) );
	}

	/**
	 * The fields of a product that can be edited in place, and the value each
	 * has now. The list renders these cells as editable, and the request
	 * refuses every other field.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string,mixed> Field key => current value.
	 */
	public static function editable_values( $product ) {
		$values = array();

		// Scheduled is not a status the cell offers, so opening it could only
		// take a product off its schedule.
		if ( ProductManager::is_allowed_status( $product->get_status( 'edit' ) ) ) {
			$values['status'] = $product->get_status( 'edit' );
		}

		if ( wc_product_sku_enabled() ) {
			$values['sku'] = $product->get_sku( 'edit' );
		}

		// A variable or grouped product takes its price from the products in it.
		if ( $product->is_type( array( 'simple', 'external' ) ) ) {
			$values['price'] = array(
				'regular_price' => wc_format_localized_price( $product->get_regular_price( 'edit' ) ),
				'sale_price'    => wc_format_localized_price( $product->get_sale_price( 'edit' ) ),
			);
		}

		// The quantity where the product counts its own stock, else the stock
		// status where WooCommerce keeps one set by hand: it works out that of
		// a variable product, and an external product is always in stock.
		if ( $product->managing_stock() && ! $product->is_type( 'variable' ) ) {
			// Text, as the editor sends it back; '' is no quantity.
			$values['stock_quantity'] = (string) $product->get_stock_quantity( 'edit' );
		} elseif ( ! $product->get_manage_stock() && ! $product->is_type( array( 'variable', 'external' ) ) ) {
			$values['stock_status'] = $product->get_stock_status( 'edit' );
		}

		return $values;
	}

	/**
	 * AJAX: save one field (`field`, `value`) of one product (`product_id`).
	 *
	 * @return void
	 */
	public function handle_inline_edit_ajax() {
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Permission is checked before the nonce, which follows.
		storesuite_ajax_require( 'products', 'edit', $product_id );
		check_ajax_referer( 'storesuite_product_inline_edit', 'security' );

		$field = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
		$value = isset( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field checks and cleans its own value.

		$saved = $this->save( $product_id, $field, $value );
		if ( is_wp_error( $saved ) ) {
			wp_send_json_error( array( 'message' => $saved->get_error_message() ), 400 );
		}

		$response = array(
			'message' => __( 'Product updated.', 'storesuite' ),
			'row'     => ProductQuickEdit::get_product_list_row_html( $product_id ),
		);

		/**
		 * Filter what the dashboard gets back after an edit made on one of its
		 * lists, announced by `storesuite_after_dashboard_edit`. The list's
		 * script passes it on in a `storesuite:dashboard-edit` event.
		 *
		 * @param array  $response    Response data.
		 * @param string $action      Kind of edit, e.g. `inline_edit`.
		 * @param string $object_type Type of the records, e.g. `product`.
		 * @param int[]  $object_ids  IDs of the records.
		 */
		wp_send_json_success( apply_filters( 'storesuite_dashboard_edit_response', $response, 'inline_edit', 'product', array( $product_id ) ) );
	}

	/**
	 * Save one field of one product. Every inline edit is written here.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $field      Field key.
	 * @param mixed  $value      Posted value, unslashed.
	 * @return true|\WP_Error
	 */
	private function save( $product_id, $field, $value ) {
		$product = 'product' === get_post_type( $product_id ) ? wc_get_product( $product_id ) : false;
		if ( ! $product || 'trash' === $product->get_status() ) {
			return new \WP_Error( 'storesuite_inline_edit_not_found', __( 'This product could not be found.', 'storesuite' ) );
		}

		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return new \WP_Error( 'storesuite_inline_edit_forbidden', __( 'You are not allowed to edit this product.', 'storesuite' ) );
		}

		$set = $this->set_field( $product, $field, $value );
		if ( is_wp_error( $set ) ) {
			return $set;
		}

		/**
		 * Fires right before an edit made on a dashboard list is written.
		 * `storesuite_after_dashboard_edit` follows with the same arguments
		 * once it is, so a listener can compare the records before and after.
		 * One edit may change several properties of each record.
		 *
		 * @param string $action      Kind of edit, e.g. `inline_edit`.
		 * @param string $object_type Type of the records, e.g. `product`.
		 * @param int[]  $object_ids  IDs of the records.
		 */
		do_action( 'storesuite_before_dashboard_edit', 'inline_edit', 'product', array( $product_id ) );

		$product->save();

		/**
		 * Fires right after an edit made on a dashboard list was written, with
		 * the arguments of `storesuite_before_dashboard_edit`.
		 *
		 * @param string $action      Kind of edit, e.g. `inline_edit`.
		 * @param string $object_type Type of the records, e.g. `product`.
		 * @param int[]  $object_ids  IDs of the records.
		 */
		do_action( 'storesuite_after_dashboard_edit', 'inline_edit', 'product', array( $product_id ) );

		/**
		 * Fires after a product was updated from the dashboard, as it does
		 * after a save of the product form.
		 *
		 * @param int   $product_id Product ID.
		 * @param array $data       Submitted form data; an inline edit passes the product ID only.
		 */
		do_action( 'storesuite_product_updated', $product_id, array( 'product_id' => $product_id ) );

		return true;
	}

	/**
	 * Check a value and set it on the product, without saving.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $field   Field key.
	 * @param mixed       $value   Posted value.
	 * @return true|\WP_Error
	 */
	private function set_field( $product, $field, $value ) {
		if ( array_key_exists( $field, self::editable_values( $product ) ) ) {
			switch ( $field ) {
				case 'status':
					return $this->set_status( $product, $value );

				case 'sku':
					return $this->set_sku( $product, $value );

				case 'price':
					return $this->set_price( $product, $value );

				case 'stock_quantity':
					return $this->set_stock_quantity( $product, $value );

				case 'stock_status':
					return $this->set_stock_status( $product, $value );
			}
		}

		return new \WP_Error( 'storesuite_inline_edit_invalid', __( 'This field cannot be edited here.', 'storesuite' ) );
	}

	/**
	 * Set the status, one of those the product form allows.
	 *
	 * @param \WC_Product $product Product.
	 * @param mixed       $value   Posted value.
	 * @return true|\WP_Error
	 */
	private function set_status( $product, $value ) {
		if ( ! ProductManager::is_allowed_status( $value ) ) {
			return new \WP_Error( 'storesuite_inline_edit_invalid', __( 'Choose one of the listed statuses.', 'storesuite' ) );
		}

		$product->set_status( $value );

		return true;
	}

	/**
	 * Set the SKU. It may be empty, and no other product may use it.
	 *
	 * @param \WC_Product $product Product.
	 * @param mixed       $value   Posted value.
	 * @return true|\WP_Error
	 */
	private function set_sku( $product, $value ) {
		if ( ! is_string( $value ) ) {
			return new \WP_Error( 'storesuite_inline_edit_invalid', __( 'Enter a valid SKU.', 'storesuite' ) );
		}

		$sku = wc_clean( $value );
		if ( '' !== $sku && ! wc_product_has_unique_sku( $product->get_id(), $sku ) ) {
			return new \WP_Error(
				'storesuite_inline_edit_invalid',
				/* translators: %s: the SKU the user entered. */
				sprintf( __( 'Another product already uses the SKU "%s".', 'storesuite' ), $sku )
			);
		}

		$product->set_sku( $sku );

		return true;
	}

	/**
	 * Set the regular and the sale price together.
	 *
	 * @param \WC_Product $product Product.
	 * @param mixed       $value   Posted `regular_price` and `sale_price`.
	 * @return true|\WP_Error
	 */
	private function set_price( $product, $value ) {
		$regular = $this->read_price( $value['regular_price'] ?? null );
		if ( is_wp_error( $regular ) ) {
			return $regular;
		}

		$sale = $this->read_price( $value['sale_price'] ?? null );
		if ( is_wp_error( $sale ) ) {
			return $sale;
		}

		// Without a regular price there is nothing for a sale price to lower.
		if ( '' !== $sale && (float) $sale >= (float) $regular ) {
			return new \WP_Error( 'storesuite_inline_edit_invalid', __( 'The sale price must be lower than the regular price.', 'storesuite' ) );
		}

		$product->set_regular_price( $regular );
		$product->set_sale_price( $sale );

		return true;
	}

	/**
	 * Read a price as typed, with the store's decimal separator. Anything but
	 * a plain number is refused, as WooCommerce would otherwise drop the
	 * characters it does not know and save what is left.
	 *
	 * @param mixed $price Posted price.
	 * @return string|\WP_Error Decimal string, '' for no price.
	 */
	private function read_price( $price ) {
		if ( ! is_string( $price ) ) {
			return new \WP_Error( 'storesuite_inline_edit_invalid', __( 'Enter a valid price.', 'storesuite' ) );
		}

		$price     = trim( $price );
		$separator = wc_get_price_decimal_separator();
		if ( '' !== $price && ! preg_match( '/^\d*(' . preg_quote( $separator, '/' ) . '\d+)?$/D', $price ) ) {
			return new \WP_Error(
				'storesuite_inline_edit_invalid',
				/* translators: 1: the price the user entered. 2: the store's decimal separator. */
				sprintf( __( '"%1$s" is not a valid price. Use digits only, with "%2$s" before the decimals.', 'storesuite' ), wc_clean( $price ), $separator )
			);
		}

		return wc_format_decimal( $price );
	}

	/**
	 * Set the stock quantity. WooCommerce works out the stock status from it.
	 *
	 * @param \WC_Product $product Product.
	 * @param mixed       $value   Posted value.
	 * @return true|\WP_Error
	 */
	private function set_stock_quantity( $product, $value ) {
		$quantity = is_string( $value ) ? trim( $value ) : '';

		// WooCommerce would cut a quantity down to what the store counts in,
		// such as 2.5 to 2 where it counts whole items.
		if ( ! preg_match( '/^-?\d+(\.\d+)?$/D', $quantity ) || (float) wc_stock_amount( $quantity ) !== (float) $quantity ) {
			return new \WP_Error( 'storesuite_inline_edit_invalid', __( 'Enter a valid stock quantity.', 'storesuite' ) );
		}

		$product->set_stock_quantity( $quantity );

		return true;
	}

	/**
	 * Set the stock status, one of those WooCommerce knows.
	 *
	 * @param \WC_Product $product Product.
	 * @param mixed       $value   Posted value.
	 * @return true|\WP_Error
	 */
	private function set_stock_status( $product, $value ) {
		// WooCommerce would read an unknown status as in stock.
		if ( ! is_string( $value ) || ! array_key_exists( $value, wc_get_product_stock_status_options() ) ) {
			return new \WP_Error( 'storesuite_inline_edit_invalid', __( 'Choose one of the listed stock statuses.', 'storesuite' ) );
		}

		$product->set_stock_status( $value );

		return true;
	}
}
