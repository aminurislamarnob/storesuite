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
$current_month         = isset( $_GET['m'] ) ? sanitize_text_field( wp_unslash( $_GET['m'] ) ) : '0';
// phpcs:enable

// Build WooCommerce-style month options.
$order_manager  = isset( $orders_obj ) ? $orders_obj : new \PluginizeLab\StoreSuite\Order\OrderManager();
$months_options = method_exists( $order_manager, 'get_months_filter_options' ) ? $order_manager->get_months_filter_options() : array();
global $wp_locale;

storesuite_get_template_part(
	'shared/filter-drawer',
	'',
	array(
		'id_prefix'     => 'storesuite-order-filter',
		'title'         => __( 'Filter Orders', 'storesuite' ),
		'apply_label'   => __( 'Apply Filters', 'storesuite' ),
		'reset_url'     => '?',
		'render_fields' => static function () use ( $current_status, $current_customer_user, $current_channel, $current_month, $months_options, $wp_locale ) {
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

			<!-- Filter by Date (WooCommerce month dropdown: m=YYYYMM) -->
			<div class="storesuite-form-group">
				<label for="filter-by-date"><?php esc_html_e( 'Date', 'storesuite' ); ?></label>
				<select name="m" id="filter-by-date" class="storesuite-form-control">
					<option value="0" <?php selected( (int) $current_month, 0, true ); ?>><?php esc_html_e( 'All dates', 'storesuite' ); ?></option>
					<?php
					foreach ( $months_options as $option ) {
						$month           = zeroise( $option->month, 2 );
						$month_year_text = sprintf(
							/* translators: 1: Month name, 2: 4-digit year. */
							esc_html_x( '%1$s %2$d', 'order dates dropdown', 'storesuite' ),
							$wp_locale->get_month( $month ),
							$option->year
						);
						$value = $option->year . $month;
						printf(
							'<option %1$s value="%2$s">%3$s</option>' . "\n",
							selected( $current_month, $value, false ),
							esc_attr( $value ),
							esc_html( $month_year_text )
						);
					}
					?>
				</select>
			</div>
			<?php
		},
	)
);
