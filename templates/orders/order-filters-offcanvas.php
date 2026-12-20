<?php
/**
 * Order List Filters - Off-Canvas
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PluginizeLab\StoreSuite\Order\OrderManager;

$order_manager   = new OrderManager();
$current_filters = $order_manager->get_filters_from_address( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only filter values, sanitized by the method; no state change.

storesuite_get_template_part(
	'shared/filter-drawer',
	'',
	array(
		'id_prefix'     => 'storesuite-order-filter',
		'title'         => __( 'Filter Orders', 'storesuite' ),
		'apply_label'   => __( 'Apply Filters', 'storesuite' ),
		'reset_url'     => storesuite_get_navigation_url( 'orders' ),
		'render_fields' => static function () use ( $current_filters, $order_manager ) {
			// Keep the active search, so that the filters narrow it.
			foreach ( array( 'search_term', 'search_filter' ) as $filter ) {
				if ( '' !== $current_filters[ $filter ] ) {
					printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( OrderManager::ADDRESS_KEYS[ $filter ] ), esc_attr( $current_filters[ $filter ] ) );
				}
			}
			?>
			<!-- Filter by Order Status -->
			<div class="storesuite-form-group">
				<label for="storesuite-order-filter-status"><?php esc_html_e( 'Order Status', 'storesuite' ); ?></label>
				<select name="order_status" id="storesuite-order-filter-status" class="storesuite-form-control">
					<option value=""><?php esc_html_e( 'All Statuses', 'storesuite' ); ?></option>
					<?php
					$order_statuses = wc_get_order_statuses();
					foreach ( $order_statuses as $status_key => $status_label ) {
						// Remove 'wc-' prefix for value
						$status_value = str_replace( 'wc-', '', $status_key );
						printf(
							'<option value="%s" %s>%s</option>',
							esc_attr( $status_value ),
							selected( $current_filters['order_status'], $status_value, false ),
							esc_html( $status_label )
						);
					}
					?>
				</select>
			</div>

			<!-- Filter by Registered Customer -->
			<div class="storesuite-form-group">
				<label for="storesuite-order-filter-customer"><?php esc_html_e( 'Registered Customer', 'storesuite' ); ?></label>
				<?php
				$user_string = '';
				$user_id     = '';
				if ( $current_filters['_customer_user'] ) {
					$user    = get_userdata( $current_filters['_customer_user'] );
					$user_id = $user->ID;

					$user_string = sprintf(
						/* translators: 1: user display name 2: user ID 3: user email */
						esc_html__( '%1$s (#%2$s &ndash; %3$s)', 'storesuite' ),
						$user->display_name,
						absint( $user->ID ),
						$user->user_email
					);
				}
				?>
				<select class="wc-customer-search storesuite-form-control" name="_customer_user" id="storesuite-order-filter-customer" data-placeholder="<?php esc_attr_e( 'Filter by registered customer', 'storesuite' ); ?>" data-allow_clear="true">
					<option value="<?php echo esc_attr( $user_id ); ?>" selected="selected"><?php echo htmlspecialchars( wp_kses_post( $user_string ), ENT_QUOTES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Note: use of htmlspecialchars (below) is to prevent XSS when rendered by selectWoo. wooCommerce follow the same security rules. ?></option>
				</select>
			</div>

			<!-- Filter by Sales Channel -->
			<div class="storesuite-form-group">
				<label for="storesuite-order-filter-channel"><?php esc_html_e( 'Sales Channel', 'storesuite' ); ?></label>
				<select name="order_channel" id="storesuite-order-filter-channel" class="storesuite-form-control">
					<?php
					$created_via_options = array(
						''                   => __( 'All sales channels', 'storesuite' ),
						'admin'              => __( 'Admin', 'storesuite' ),
						'checkout,store-api' => __( 'Checkout', 'storesuite' ),
						'pos-rest-api'       => __( 'Point of Sale', 'storesuite' ),
					);
					foreach ( $created_via_options as $value => $label ) {
						printf(
							'<option value="%s" %s>%s</option>',
							esc_attr( $value ),
							selected( $current_filters['order_channel'], $value, false ),
							esc_html( $label )
						);
					}
					?>
				</select>
			</div>

			<?php storesuite_get_template_part( 'orders/order-item-filters', '', array( 'current_filters' => $current_filters ) ); ?>

			<!-- Filter by Payment Method -->
			<div class="storesuite-form-group">
				<label for="storesuite-order-filter-payment"><?php esc_html_e( 'Payment Method', 'storesuite' ); ?></label>
				<select name="payment_method" id="storesuite-order-filter-payment" class="storesuite-form-control">
					<option value=""><?php esc_html_e( 'All payment methods', 'storesuite' ); ?></option>
					<?php foreach ( $order_manager->get_payment_method_options() as $payment_id => $payment_label ) : ?>
						<option value="<?php echo esc_attr( $payment_id ); ?>" <?php selected( $current_filters['payment_method'], (string) $payment_id ); ?>><?php echo esc_html( $payment_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<!-- Filter by Creation Date -->
			<div class="storesuite-form-group">
				<label for="storesuite-order-filter-date-from"><?php esc_html_e( 'Created from', 'storesuite' ); ?></label>
				<input type="date" name="date_from" id="storesuite-order-filter-date-from" class="storesuite-form-control" value="<?php echo esc_attr( $current_filters['date_from'] ); ?>">
			</div>
			<div class="storesuite-form-group">
				<label for="storesuite-order-filter-date-to"><?php esc_html_e( 'Created to', 'storesuite' ); ?></label>
				<input type="date" name="date_to" id="storesuite-order-filter-date-to" class="storesuite-form-control" value="<?php echo esc_attr( $current_filters['date_to'] ); ?>">
			</div>
			<?php
		},
	)
);
