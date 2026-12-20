<?php
/**
 * Order List Filters - Off-Canvas
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get current filter values.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$current_status        = isset( $_GET['order_status'] ) ? sanitize_text_field( wp_unslash( $_GET['order_status'] ) ) : '';
$current_customer_user = isset( $_GET['_customer_user'] ) ? absint( wp_unslash( $_GET['_customer_user'] ) ) : 0;
$current_channel       = isset( $_GET['order_channel'] ) ? sanitize_text_field( wp_unslash( $_GET['order_channel'] ) ) : '';
$current_payment       = isset( $_GET['payment_method'] ) ? sanitize_text_field( wp_unslash( $_GET['payment_method'] ) ) : '';
$order_manager         = new \PluginizeLab\StoreSuite\Order\OrderManager();
$current_dates         = $order_manager->get_date_range(
	array(
		'date_from' => isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '',
		'date_to'   => isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '',
		'm'         => isset( $_GET['m'] ) ? sanitize_text_field( wp_unslash( $_GET['m'] ) ) : '',
	)
);
// phpcs:enable

storesuite_get_template_part(
	'shared/filter-drawer',
	'',
	array(
		'id_prefix'     => 'storesuite-order-filter',
		'title'         => __( 'Filter Orders', 'storesuite' ),
		'apply_label'   => __( 'Apply Filters', 'storesuite' ),
		'reset_url'     => storesuite_get_navigation_url( 'orders' ),
		'render_fields' => static function () use ( $current_status, $current_customer_user, $current_channel, $current_payment, $current_dates, $order_manager ) {
			// Keep the active search, so that the filters narrow it.
			foreach ( array( 'search_by', 'search-filter' ) as $search_key ) {
				$search_value = isset( $_GET[ $search_key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $search_key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search; no state change.
				if ( '' !== $search_value ) {
					printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( $search_key ), esc_attr( $search_value ) );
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
							selected( $current_status, $status_value, false ),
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
				if ( \PluginizeLab\StoreSuite\Order\OrderPermissions::can_lookup_customer( $current_customer_user ) ) {
					$user    = get_userdata( $current_customer_user );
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
							selected( $current_channel, $value, false ),
							esc_html( $label )
						);
					}
					?>
				</select>
			</div>

			<?php storesuite_get_template_part( 'orders/order-item-filters' ); ?>

			<!-- Filter by Payment Method -->
			<div class="storesuite-form-group">
				<label for="storesuite-order-filter-payment"><?php esc_html_e( 'Payment Method', 'storesuite' ); ?></label>
				<select name="payment_method" id="storesuite-order-filter-payment" class="storesuite-form-control">
					<option value=""><?php esc_html_e( 'All payment methods', 'storesuite' ); ?></option>
					<?php foreach ( $order_manager->get_payment_method_options() as $payment_id => $payment_label ) : ?>
						<option value="<?php echo esc_attr( $payment_id ); ?>" <?php selected( $current_payment, (string) $payment_id ); ?>><?php echo esc_html( $payment_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<!-- Filter by Creation Date -->
			<div class="storesuite-form-group">
				<label for="storesuite-order-filter-date-from"><?php esc_html_e( 'Created from', 'storesuite' ); ?></label>
				<input type="date" name="date_from" id="storesuite-order-filter-date-from" class="storesuite-form-control" value="<?php echo esc_attr( $current_dates['from'] ); ?>">
			</div>
			<div class="storesuite-form-group">
				<label for="storesuite-order-filter-date-to"><?php esc_html_e( 'Created to', 'storesuite' ); ?></label>
				<input type="date" name="date_to" id="storesuite-order-filter-date-to" class="storesuite-form-control" value="<?php echo esc_attr( $current_dates['to'] ); ?>">
			</div>
			<?php
		},
	)
);
