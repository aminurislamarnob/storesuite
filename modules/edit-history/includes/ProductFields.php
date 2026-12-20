<?php
/**
 * Edit History — the tracked product fields.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

use Automattic\WooCommerce\Internal\CostOfGoodsSold\CostOfGoodsSoldController;
use PluginizeLab\StoreSuite\Product\ProductQuickEdit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, writes back, names and formats the product fields inline and bulk
 * edits can change.
 */
class ProductFields implements TrackedObject {

	/**
	 * The fields that depend on whether the product's stock is managed.
	 */
	const STOCK_FIELDS = array( 'manage_stock', 'stock_quantity', 'stock_status', 'backorders' );

	/**
	 * Field of a variable product with the stock status of one of its
	 * variations: this key, a colon and the variation's ID. WooCommerce sets
	 * the variations' status together with the product's stock.
	 */
	const VARIATION_STOCK = 'variation_stock';

	/**
	 * The dates of a sale. Their value is the time, an @ and the sale price
	 * they go with (see sale_date()).
	 */
	const SALE_DATES = array( 'sale_start', 'sale_end' );

	/**
	 * {@inheritDoc}
	 */
	public function area() {
		return 'products';
	}

	/**
	 * {@inheritDoc}
	 */
	public function snapshot( $id ) {
		$product = wc_get_product( $id );

		return $product ? self::read( $product ) : null;
	}

	/**
	 * The tracked fields of a product object, saved or not.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string,string> Field key => value.
	 */
	private static function read( $product ) {
		$shipping_class = (int) $product->get_shipping_class_id( 'edit' );
		$is_scheduled   = 'future' === $product->get_status( 'edit' );
		$sale_price     = self::number( $product->get_sale_price( 'edit' ) );
		$snapshot       = array(
			'status'             => $product->get_status( 'edit' ),
			// WordPress replaces the date of a scheduled product put online.
			'scheduled_for'      => $is_scheduled ? self::time( $product->get_date_created( 'edit' ) ) : '',
			'regular_price'      => self::number( $product->get_regular_price( 'edit' ) ),
			'sale_price'         => $sale_price,
			// WooCommerce's bulk edit removes the sale dates with each price change.
			'sale_start'         => self::sale_date( $product->get_date_on_sale_from( 'edit' ), $sale_price ),
			'sale_end'           => self::sale_date( $product->get_date_on_sale_to( 'edit' ), $sale_price ),
			'sku'                => $product->get_sku( 'edit' ),
			'stock_quantity'     => self::number( $product->get_stock_quantity( 'edit' ) ),
			'stock_status'       => $product->get_stock_status( 'edit' ),
			'manage_stock'       => wc_bool_to_string( $product->get_manage_stock( 'edit' ) ),
			'backorders'         => $product->get_backorders( 'edit' ),
			'sold_individually'  => wc_bool_to_string( $product->get_sold_individually( 'edit' ) ),
			'tax_status'         => $product->get_tax_status( 'edit' ),
			'tax_class'          => $product->get_tax_class( 'edit' ),
			'weight'             => self::number( $product->get_weight( 'edit' ) ),
			'length'             => self::number( $product->get_length( 'edit' ) ),
			'width'              => self::number( $product->get_width( 'edit' ) ),
			'height'             => self::number( $product->get_height( 'edit' ) ),
			'shipping_class'     => $shipping_class ? (string) $shipping_class : '',
			'catalog_visibility' => $product->get_catalog_visibility( 'edit' ),
			'featured'           => wc_bool_to_string( $product->get_featured( 'edit' ) ),
			'reviews_allowed'    => wc_bool_to_string( $product->get_reviews_allowed( 'edit' ) ),
		);

		// WooCommerce refuses to read the cost while the feature is off.
		if ( wc_get_container()->get( CostOfGoodsSoldController::class )->feature_is_enabled() ) {
			$snapshot['cost_of_goods'] = self::number( $product->get_cogs_value() );
		}

		return $snapshot + self::variation_stock( $product );
	}

	/**
	 * The stored stock status of each variation of a product.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string,string> Field key => stock status; empty unless the product is variable.
	 */
	private static function variation_stock( $product ) {
		$variation_ids = $product instanceof \WC_Product_Variable ? $product->get_children() : array();
		update_meta_cache( 'post', $variation_ids );

		$statuses = array();
		foreach ( $variation_ids as $variation_id ) {
			$status = get_post_meta( $variation_id, '_stock_status', true );

			$statuses[ self::VARIATION_STOCK . ':' . $variation_id ] = $status ? $status : 'instock';
		}

		return $statuses;
	}

	/**
	 * The variation whose stock status a field holds.
	 *
	 * @param string $field Field key.
	 * @return int Variation ID, 0 for any other field.
	 */
	private static function variation_id( $field ) {
		return 0 === strpos( $field, self::VARIATION_STOCK . ':' ) ? (int) substr( $field, strlen( self::VARIATION_STOCK ) + 1 ) : 0;
	}

	/**
	 * A number in one normal form, so `25` and `25.00` are the same value.
	 *
	 * @param string|float|int|null $value Number, or an empty value for none.
	 * @return string
	 */
	private static function number( $value ) {
		return (string) wc_format_decimal( $value, false, true );
	}

	/**
	 * A date as a Unix timestamp.
	 *
	 * @param \WC_DateTime|null $date Date.
	 * @return string Empty for no date.
	 */
	private static function time( $date ) {
		return $date ? (string) $date->getTimestamp() : '';
	}

	/**
	 * A date of a sale, with the price of that sale. An edit can remove the
	 * date and leave the price, and then only this tells whether the sale
	 * running when the edit is undone is still the same one.
	 *
	 * @param \WC_DateTime|null $date       Start or end of the sale.
	 * @param string            $sale_price Sale price, empty for none.
	 * @return string
	 */
	private static function sale_date( $date, $sale_price ) {
		return self::time( $date ) . '@' . $sale_price;
	}

	/**
	 * A value without the sale price that sale_date() adds.
	 *
	 * @param string $field Field key.
	 * @param string $value Value, as in a snapshot.
	 * @return string The time for a date of a sale, the value itself for any other field.
	 */
	private static function without_sale_price( $field, $value ) {
		return in_array( $field, self::SALE_DATES, true ) ? explode( '@', $value )[0] : $value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_change( $field, $old_value, $new_value ) {
		// Another sale price with the same dates is a change of the price only.
		return self::without_sale_price( $field, $old_value ) !== self::without_sale_price( $field, $new_value );
	}

	/**
	 * {@inheritDoc}
	 */
	public function can_restore( array $changes ) {
		return storesuite_current_user_can( $this->area(), 'edit' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo_question( array $changes ) {
		return __( 'Each field goes back to its old value, unless it was changed again since.', 'storesuite' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function restore( $id, array $values ) {
		$product = wc_get_product( $id );
		if ( ! $product || 'trash' === $product->get_status( 'edit' ) ) {
			return;
		}
		if ( ! storesuite_current_user_can( $this->area(), 'edit', $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}

		$current = self::read( $product );
		$values  = self::with_valid_prices( self::with_valid_options( $values, $product ), $current );
		self::set( $product, $values );

		if ( isset( $values['manage_stock'] ) && ! self::has_stock( $product, array_merge( $current, $values ) ) ) {
			$product = wc_get_product( $id );
			self::set( $product, array_diff_key( $values, array_flip( self::STOCK_FIELDS ) ) );
		}

		if ( $product->get_changes() ) {
			$product->save();
		}

		self::restore_variation_stock( $product, $values );
	}

	/**
	 * Put the stock status of variations back. The variable product goes
	 * first, as WooCommerce gives its variations the status of a product that
	 * manages their stock, and works out the status of one that does not from
	 * them.
	 *
	 * @param \WC_Product          $product The variable product, saved.
	 * @param array<string,string> $values  Field key => value; only those of variations are used.
	 * @return void
	 */
	private static function restore_variation_stock( $product, array $values ) {
		$written = false;
		foreach ( $values as $field => $status ) {
			$variation = self::variation_id( $field ) ? wc_get_product( self::variation_id( $field ) ) : null;
			if ( ! $variation || $variation->get_stock_status( 'edit' ) === $status || ! array_key_exists( $status, self::options( 'stock_status' ) ) ) {
				continue;
			}

			$variation->set_stock_status( $status );
			$variation->save();
			$written = true;
		}

		if ( $written && ! $product->get_manage_stock( 'edit' ) ) {
			\WC_Product_Variable::sync_stock_status( $product->get_id() );
		}
	}

	/**
	 * Leave out values that stopped being valid since they were recorded.
	 * WooCommerce would store another value in their place.
	 *
	 * @param array<string,string> $values  Field key => value.
	 * @param \WC_Product          $product The product they are for.
	 * @return array<string,string>
	 */
	private static function with_valid_options( array $values, $product ) {
		// WordPress publishes a product whose scheduled time is not at least a minute away.
		$scheduled_for = $values['scheduled_for'] ?? self::time( $product->get_date_created( 'edit' ) );
		if ( 'future' === ( $values['status'] ?? '' ) && (int) $scheduled_for < time() + MINUTE_IN_SECONDS ) {
			unset( $values['status'] );
		}
		// It also schedules a published product that gets a later date.
		if ( 'future' !== ( $values['status'] ?? '' ) ) {
			unset( $values['scheduled_for'] );
		}

		foreach ( array( 'stock_status', 'backorders', 'tax_class' ) as $field ) {
			if ( isset( $values[ $field ] ) && ! array_key_exists( $values[ $field ], self::options( $field ) ) ) {
				unset( $values[ $field ] );
			}
		}

		if ( ! empty( $values['shipping_class'] ) && ! term_exists( (int) $values['shipping_class'], 'product_shipping_class' ) ) {
			unset( $values['shipping_class'] );
		}

		return $values;
	}

	/**
	 * Leave out the prices when the sale price would not be below the regular
	 * one, as the other price was changed since. WooCommerce would empty the
	 * sale price. Leave out sale dates that go with another sale price than
	 * the one the product then has: they would end or delay a newer sale.
	 *
	 * @param array<string,string> $values  Field key => value.
	 * @param array<string,string> $current The product's fields now.
	 * @return array<string,string>
	 */
	private static function with_valid_prices( array $values, array $current ) {
		$prices = array_merge( $current, $values );
		if ( '' !== $prices['sale_price'] && (float) $prices['sale_price'] >= (float) $prices['regular_price'] ) {
			unset( $values['regular_price'], $values['sale_price'] );
		}

		$sale_price = $values['sale_price'] ?? $current['sale_price'];
		foreach ( self::SALE_DATES as $field ) {
			if ( isset( $values[ $field ] ) && self::without_sale_price( $field, $values[ $field ] ) . '@' . $sale_price !== $values[ $field ] ) {
				unset( $values[ $field ] );
			}
		}

		return $values;
	}

	/**
	 * Whether saving a product whose stock management was switched gives it
	 * the stock it should have. Without management WooCommerce drops the
	 * quantity and the backorders, with it the status follows from the
	 * quantity, also that of variations: either can overwrite a value set
	 * since the edit.
	 *
	 * @param \WC_Product          $product  Product, changed and not saved.
	 * @param array<string,string> $expected The fields it should have.
	 * @return bool
	 */
	private static function has_stock( $product, array $expected ) {
		$product->validate_props();
		$stock      = self::read( $product );
		$variations = array_keys( self::variation_stock( $product ) );

		if ( $product->get_manage_stock( 'edit' ) ) {
			foreach ( $variations as $field ) {
				$has_own_stock = 'yes' === get_post_meta( self::variation_id( $field ), '_manage_stock', true );
				if ( ! $has_own_stock && $expected[ $field ] !== $stock['stock_status'] ) {
					return false;
				}
			}
		} elseif ( $variations ) {
			// The product's status comes from its variations, which are put back after it.
			unset( $expected['stock_status'] );
		}

		return ! array_diff_assoc( array_intersect_key( $expected, array_flip( self::STOCK_FIELDS ) ), $stock );
	}

	/**
	 * Set fields of a product, without saving. Values WooCommerce refuses,
	 * such as an SKU another product uses by now, are left out.
	 *
	 * @param \WC_Product          $product Product.
	 * @param array<string,string> $values  Field key => value, as in a snapshot.
	 * @return void
	 */
	private static function set( $product, array $values ) {
		foreach ( $values as $field => $value ) {
			if ( self::variation_id( $field ) ) {
				continue;
			}

			try {
				self::set_field( $product, $field, $value );
			} catch ( \WC_Data_Exception $e ) {
				continue;
			}
		}
	}

	/**
	 * Set one field of a product, without saving.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $field   Field key.
	 * @param string      $value   Value, as in a snapshot.
	 * @return void
	 */
	private static function set_field( $product, $field, $value ) {
		$value = self::without_sale_price( $field, $value );

		switch ( $field ) {
			case 'scheduled_for':
				$product->set_date_created( $value );
				break;

			case 'sale_start':
				$product->set_date_on_sale_from( $value );
				break;

			case 'sale_end':
				$product->set_date_on_sale_to( $value );
				break;

			case 'shipping_class':
				$product->set_shipping_class_id( (int) $value );
				break;

			case 'cost_of_goods':
				$product->set_cogs_value( '' === $value ? null : (float) $value );
				break;

			default:
				$product->{"set_{$field}"}( $value );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_row( $id ) {
		return ProductQuickEdit::get_product_list_row_html( $id );
	}

	/**
	 * {@inheritDoc}
	 */
	public function preload( array $ids ) {
		_prime_post_caches( $ids, false, false );
	}

	/**
	 * {@inheritDoc}
	 */
	public function name( $id ) {
		$name = (string) get_post_field( 'post_title', $id, 'raw' );

		/* translators: %d: product ID */
		return '' !== $name ? $name : sprintf( __( 'Product #%d', 'storesuite' ), $id );
	}

	/**
	 * {@inheritDoc}
	 */
	public function url( $id ) {
		if ( in_array( get_post_status( $id ), array( false, 'trash' ), true ) || ! storesuite_current_user_can( 'products', 'edit', $id ) ) {
			return '';
		}

		return storesuite_get_navigation_url( 'edit-product' ) . $id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function field_label( $field ) {
		$variation_id = self::variation_id( $field );
		if ( $variation_id ) {
			$attributes = (string) get_post_field( 'post_excerpt', $variation_id, 'raw' );

			/* translators: %s: attributes of a product variation, e.g. "Color: Blue" */
			return sprintf( __( 'Stock status (%s)', 'storesuite' ), '' !== $attributes ? $attributes : '#' . $variation_id );
		}

		$labels = array(
			'status'             => __( 'Status', 'storesuite' ),
			'scheduled_for'      => __( 'Scheduled for', 'storesuite' ),
			'regular_price'      => __( 'Regular price', 'storesuite' ),
			'sale_price'         => __( 'Sale price', 'storesuite' ),
			'sale_start'         => __( 'Sale start', 'storesuite' ),
			'sale_end'           => __( 'Sale end', 'storesuite' ),
			'sku'                => __( 'SKU', 'storesuite' ),
			'stock_quantity'     => __( 'Stock quantity', 'storesuite' ),
			'stock_status'       => __( 'Stock status', 'storesuite' ),
			'manage_stock'       => __( 'Stock management', 'storesuite' ),
			'backorders'         => __( 'Backorders', 'storesuite' ),
			'sold_individually'  => __( 'Sold individually', 'storesuite' ),
			'tax_status'         => __( 'Tax status', 'storesuite' ),
			'tax_class'          => __( 'Tax class', 'storesuite' ),
			'weight'             => __( 'Weight', 'storesuite' ),
			'length'             => __( 'Length', 'storesuite' ),
			'width'              => __( 'Width', 'storesuite' ),
			'height'             => __( 'Height', 'storesuite' ),
			'shipping_class'     => __( 'Shipping class', 'storesuite' ),
			'catalog_visibility' => __( 'Catalog visibility', 'storesuite' ),
			'featured'           => __( 'Featured', 'storesuite' ),
			'cost_of_goods'      => __( 'Cost of goods', 'storesuite' ),
			'reviews_allowed'    => __( 'Reviews allowed', 'storesuite' ),
			self::VARIATION_STOCK => __( 'Variation stock status', 'storesuite' ),
		);

		return $labels[ $field ] ?? $field;
	}

	/**
	 * {@inheritDoc}
	 */
	public function format_value( $field, $value ) {
		if ( self::variation_id( $field ) ) {
			$field = 'stock_status';
		}
		$value = self::without_sale_price( $field, $value );

		// No tax class is WooCommerce's Standard class, not an empty value.
		if ( '' === $value && 'tax_class' !== $field ) {
			return '';
		}

		switch ( $field ) {
			case 'scheduled_for':
			case 'sale_start':
			case 'sale_end':
				return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $value );

			case 'regular_price':
			case 'sale_price':
			case 'cost_of_goods':
				return html_entity_decode( wp_strip_all_tags( wc_price( $value ) ), ENT_QUOTES, 'UTF-8' );

			case 'stock_quantity':
			case 'weight':
			case 'length':
			case 'width':
			case 'height':
				return wc_format_localized_decimal( $value );

			case 'manage_stock':
			case 'sold_individually':
			case 'featured':
			case 'reviews_allowed':
				return 'yes' === $value ? __( 'Yes', 'storesuite' ) : __( 'No', 'storesuite' );

			case 'shipping_class':
				$term = get_term( (int) $value, 'product_shipping_class' );
				return $term instanceof \WP_Term ? $term->name : '#' . $value;
		}

		return self::options( $field )[ $value ] ?? $value;
	}

	/**
	 * The names of the values a choice field can hold.
	 *
	 * @param string $field Field key.
	 * @return array<string,string> Value => name; empty for a field that is not a choice.
	 */
	private static function options( $field ) {
		switch ( $field ) {
			case 'status':
				return storesuite_get_post_status();

			case 'stock_status':
				return wc_get_product_stock_status_options();

			case 'backorders':
				return wc_get_product_backorder_options();

			case 'tax_status':
				return array(
					'taxable'  => __( 'Taxable', 'storesuite' ),
					'shipping' => __( 'Shipping only', 'storesuite' ),
					'none'     => __( 'None', 'storesuite' ),
				);

			case 'tax_class':
				return wc_get_product_tax_class_options();

			case 'catalog_visibility':
				return wc_get_product_visibility_options();
		}

		return array();
	}
}
