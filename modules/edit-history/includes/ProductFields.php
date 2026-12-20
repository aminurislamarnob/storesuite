<?php
/**
 * Edit History — the tracked product fields.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

use Automattic\WooCommerce\Internal\CostOfGoodsSold\CostOfGoodsSoldController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, names and formats the product fields inline and bulk edits can
 * change.
 */
class ProductFields implements TrackedObject {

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
		if ( ! $product ) {
			return null;
		}

		$shipping_class = (int) $product->get_shipping_class_id( 'edit' );
		$snapshot       = array(
			'status'             => $product->get_status( 'edit' ),
			'regular_price'      => self::number( $product->get_regular_price( 'edit' ) ),
			'sale_price'         => self::number( $product->get_sale_price( 'edit' ) ),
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

		return $snapshot;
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
		$labels = array(
			'status'             => __( 'Status', 'storesuite' ),
			'regular_price'      => __( 'Regular price', 'storesuite' ),
			'sale_price'         => __( 'Sale price', 'storesuite' ),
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
		);

		return $labels[ $field ] ?? $field;
	}

	/**
	 * {@inheritDoc}
	 */
	public function format_value( $field, $value ) {
		// No tax class is WooCommerce's Standard class, not an empty value.
		if ( '' === $value && 'tax_class' !== $field ) {
			return '';
		}

		switch ( $field ) {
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
