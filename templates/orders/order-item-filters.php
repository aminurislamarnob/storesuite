<?php
/**
 * Order list filter fields matched through the order's line items: shipping
 * method and coupon used.
 *
 * @package StoreSuite
 *
 * @var array $current_filters The list's filter values, see OrderManager::get_filters_from_address().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PluginizeLab\StoreSuite\Order\OrderItemFilters;
?>
<!-- Filter by Shipping Method -->
<div class="storesuite-form-group">
	<label for="storesuite-order-filter-shipping-method"><?php esc_html_e( 'Shipping Method', 'storesuite' ); ?></label>
	<select name="shipping_method" id="storesuite-order-filter-shipping-method" class="storesuite-form-control">
		<option value=""><?php esc_html_e( 'All shipping methods', 'storesuite' ); ?></option>
		<?php foreach ( OrderItemFilters::get_shipping_methods() as $method_id => $method_title ) : ?>
			<option value="<?php echo esc_attr( $method_id ); ?>" <?php selected( $current_filters['shipping_method'], $method_id ); ?>><?php echo esc_html( $method_title ); ?></option>
		<?php endforeach; ?>
	</select>
</div>

<!-- Filter by Coupon Used: typed, so that it never reveals the store's coupons -->
<div class="storesuite-form-group">
	<label for="storesuite-order-filter-coupon"><?php esc_html_e( 'Coupon Used', 'storesuite' ); ?></label>
	<input type="text" name="coupon_code" id="storesuite-order-filter-coupon" class="storesuite-form-control" value="<?php echo esc_attr( $current_filters['coupon_code'] ); ?>" placeholder="<?php esc_attr_e( 'Enter the full coupon code', 'storesuite' ); ?>" autocomplete="off">
</div>
