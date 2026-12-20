<?php

namespace PluginizeLab\StoreSuite\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WC_Order;
use Automattic\WooCommerce\Enums\OrderStatus;
use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;
use Automattic\WooCommerce\Utilities\OrderUtil;

/**
 * Plugin order manager class
 */
class OrderManager {

	/**
	 * The address key of each filter and search value, by the key get_all_orders() takes it under.
	 */
	const ADDRESS_KEYS = array(
		'search_term'     => 'search_by',
		'search_filter'   => 'search-filter',
		'order_status'    => 'order_status',
		'_customer_user'  => '_customer_user',
		'order_channel'   => 'order_channel',
		'date_from'       => 'date_from',
		'date_to'         => 'date_to',
		'payment_method'  => 'payment_method',
		'shipping_method' => 'shipping_method',
		'coupon_code'     => 'coupon_code',
	);

	/**
	 * Get all orders.
	 *
	 * @param int   $orders_per_page Number of orders per page.
	 * @param int   $current_page Current page number.
	 * @param array $filters {
	 *     Filter options for orders query.
	 *
	 *     @type string $search_term Search term to filter orders.
	 *     @type string $search_filter Filter type (all, order_id, customer_email, customers, products).
	 *     @type string $order_status Filter by order status.
	 *     @type string $_customer_user Filter by customer user ID (WooCommerce-style).
	 *     @type string $order_channel Filter by sales channel (online, pos).
	 *     @type string $shipping_method Filter by shipping method type, such as flat_rate.
	 *     @type string $coupon_code Filter by the code of a coupon the order used.
	 *     @type string $date_from Filter by creation date: first day (YYYY-MM-DD).
	 *     @type string $date_to Filter by creation date: last day (YYYY-MM-DD).
	 *     @type string $payment_method Filter by payment gateway ID.
	 *     @type string $m WooCommerce-style month filter in YYYYMM format, used when there is no date range.
	 * }
	 * @return object
	 */
	public function get_all_orders( $orders_per_page, $current_page, $filters = array() ) {
		$args = array(
			'type'     => 'shop_order',
			'limit'    => $orders_per_page,
			'page'     => $current_page,
			'paginate' => true,
			'order'    => 'DESC',
			'orderby'  => 'date',
			'return'   => 'objects',
		);

		$filters = $this->get_usable_filters( $filters );

		// Add search parameter if provided.
		if ( '' !== $filters['search_term'] && OrderUtil::custom_orders_table_usage_is_enabled() ) {
			// Follow WooCommerce HPOS search style: always pass the term and selected search filter.
			$args['s']             = $filters['search_term'];
			$args['search_filter'] = $filters['search_filter'];
		} elseif ( '' !== $filters['search_term'] ) {
			$found            = self::search_legacy_orders( $filters['search_term'], $filters['search_filter'] );
			$args['post__in'] = $found ? $found : array( 0 );
		}

		// Filter by order status
		if ( '' !== $filters['order_status'] ) {
			$args['status'] = 'wc-' . $filters['order_status'];
		}

		// Filter by specific customer (WooCommerce-style)
		if ( '' !== $filters['_customer_user'] ) {
			$args['customer'] = $filters['_customer_user'];
		}

		// Filter by creation date.
		if ( $filters['date_from'] && $filters['date_to'] ) {
			$args['date_created'] = $filters['date_from'] . '...' . $filters['date_to'];
		} elseif ( $filters['date_from'] ) {
			$args['date_created'] = '>=' . $filters['date_from'];
		} elseif ( $filters['date_to'] ) {
			$args['date_created'] = '<=' . $filters['date_to'];
		}

		// Filter by payment method.
		if ( '' !== $filters['payment_method'] ) {
			$args['payment_method'] = $filters['payment_method'];
		}

		// Filter by sales channel (using WooCommerce created_via arg; supports comma-separated values)
		if ( '' !== $filters['order_channel'] ) {
			$created_via         = array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $filters['order_channel'] ) ) ) );
			$args['created_via'] = $created_via;
		}

		// Filter by what the order's line items hold: shipping method and coupon used.
		$args = array_merge( $args, OrderItemFilters::get_query_args( $filters ) );

		$orders = wc_get_orders( $args );
		return $orders;
	}

	/**
	 * The orders a search finds on legacy order storage, where an order query
	 * searches the customer notes only and knows no search filter.
	 *
	 * @param string $term          Search text.
	 * @param string $search_filter Where to search: all, order_id, customer_email, customers or products.
	 * @return int[] Order IDs.
	 */
	private static function search_legacy_orders( $term, $search_filter ) {
		global $wpdb;

		if ( 'all' === $search_filter ) {
			return wc_order_search( $term );
		}

		// As on high-performance order storage, an order ID finds the order wherever the search looks.
		$found = is_numeric( $term ) ? array( absint( $term ) ) : array();
		$like  = $wpdb->esc_like( $term ) . '%';

		if ( 'customer_email' === $search_filter ) {
			$more = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_billing_email' AND meta_value LIKE %s", $like ) );
		} elseif ( 'customers' === $search_filter ) {
			$more = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ( '_billing_address_index', '_shipping_address_index', '_billing_last_name', '_billing_email', '_billing_phone' ) AND meta_value LIKE %s", '%' . $like ) );
		} elseif ( 'products' === $search_filter ) {
			$more = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT order_id FROM {$wpdb->prefix}woocommerce_order_items WHERE order_item_name LIKE %s", '%' . $like ) );
		}

		return array_map( 'absint', array_merge( $found, $more ?? array() ) );
	}

	/**
	 * The search text and filters in an Orders list address that the list can use, keyed as get_all_orders() takes them.
	 *
	 * The month of an old link comes back as its date range.
	 *
	 * @param array $query Unslashed query values of the address.
	 * @return array Search and filter values; '' where the address has none the list can use.
	 */
	public function get_filters_from_address( array $query ) {
		$filters = array();
		foreach ( self::ADDRESS_KEYS + array( 'm' => 'm' ) as $filter => $key ) {
			$value = $query[ $key ] ?? '';
			// get_usable_filters() cleans a coupon code as WooCommerce does; sanitize_text_field() would make "50%cash" into "50sh".
			$filters[ $filter ] = 'coupon_code' === $filter && is_string( $value ) ? $value : sanitize_text_field( $value );
		}

		return $this->get_usable_filters( $filters );
	}

	/**
	 * The search text and filters in an Orders list address that the list can use, keyed as in the address.
	 *
	 * @param array $query Unslashed query values of the address.
	 * @return array Address key => value; '' where the address has none.
	 */
	public function get_address_values( array $query ) {
		$values = array();
		foreach ( $this->get_filters_from_address( $query ) as $filter => $value ) {
			$values[ self::ADDRESS_KEYS[ $filter ] ] = $value;
		}

		return $values;
	}

	/**
	 * Blank out the filter values the list cannot use, so a bad or old link still shows a usable list.
	 *
	 * A status, customer, payment method or shipping method can be gone by the
	 * time a link is opened again, and staff filter by customer accounts only.
	 *
	 * @param array $filters Filter values, see get_all_orders().
	 * @return array The same filters without the month, which becomes the date range; '' for each one not in use.
	 */
	private function get_usable_filters( array $filters ) {
		$search         = empty( $filters['search_term'] ) ? '' : $filters['search_term'];
		$search_filter  = $filters['search_filter'] ?? '';
		$order_status   = $filters['order_status'] ?? '';
		$customer_id    = (int) ( $filters['_customer_user'] ?? 0 );
		$payment_method = $filters['payment_method'] ?? '';
		$dates          = $this->get_date_range( $filters );
		$item_args      = OrderItemFilters::get_query_args( $filters );

		if ( ! in_array( $search_filter, array( 'order_id', 'customer_email', 'customers', 'products', 'all' ), true ) ) {
			$search_filter = 'all';
		}

		return array(
			'search_term'     => $search,
			// Where to search means nothing without a search.
			'search_filter'   => '' === $search ? '' : $search_filter,
			'order_status'    => isset( wc_get_order_statuses()[ 'wc-' . $order_status ] ) ? $order_status : '',
			'_customer_user'  => OrderPermissions::can_lookup_customer( $customer_id ) ? $customer_id : '',
			'order_channel'   => empty( $filters['order_channel'] ) ? '' : $filters['order_channel'],
			'date_from'       => $dates['from'],
			'date_to'         => $dates['to'],
			'payment_method'  => is_string( $payment_method ) && isset( $this->get_payment_method_options()[ $payment_method ] ) ? $payment_method : '',
			'shipping_method' => $item_args['storesuite_shipping_method'] ?? '',
			'coupon_code'     => $item_args['storesuite_coupon_code'] ?? '',
		);
	}

	/**
	 * The creation dates the filters ask for.
	 *
	 * An invalid date counts as not given. Without a date range the month of an
	 * old link is used.
	 *
	 * @param array $filters Filter values, see get_all_orders().
	 * @return array{from:string,to:string} First and last day as YYYY-MM-DD, each an empty string when open.
	 */
	private function get_date_range( array $filters ) {
		$from = self::parse_day( $filters['date_from'] ?? '' );
		$to   = self::parse_day( $filters['date_to'] ?? '' );

		if ( ! $from && ! $to && preg_match( '/^(\d{4})(\d{2})$/D', (string) ( $filters['m'] ?? '' ), $month ) ) {
			$from = self::parse_day( $month[1] . '-' . $month[2] . '-01' );
			$to   = $from ? gmdate( 'Y-m-t', strtotime( $from . ' UTC' ) ) : '';
		}

		return array(
			'from' => $from,
			'to'   => $to,
		);
	}

	/**
	 * Read a day from a filter value.
	 *
	 * @param mixed $value Filter value.
	 * @return string The day as YYYY-MM-DD, or an empty string when the value is not one.
	 */
	private static function parse_day( $value ) {
		$is_day = is_string( $value )
			&& preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts )
			&& checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );

		return $is_day ? $value : '';
	}

	/**
	 * Get the payment methods orders can be filtered by: every registered
	 * gateway, since past orders may have used one that is now disabled.
	 *
	 * @return array<string,string> Gateway ID => label.
	 */
	public function get_payment_method_options() {
		$options = array();

		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			$titles         = array( $gateway->get_title(), $gateway->get_method_title(), $id );
			$options[ $id ] = current( array_filter( array_map( 'wp_strip_all_tags', $titles ) ) );
		}

		return $options;
	}

	/**
	 * Get month options for date filter (WooCommerce-style), mirroring core list table.
	 *
	 * The filter drawer now has a date range. This stays for themes that
	 * override its template with the earlier month dropdown.
	 *
	 * @return array
	 */
	public function get_months_filter_options() {
		global $wpdb;

		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$orders_table = esc_sql( OrdersTableDataStore::get_orders_table_name() );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from WooCommerce core; cannot be a placeholder.
			$min_max_months = $wpdb->get_row(
				$wpdb->prepare(
					"
						SELECT MIN( t.date_created_gmt ) as min_date_gmt,
						       MAX( t.date_created_gmt ) as max_date_gmt
						FROM `{$orders_table}` t
						WHERE type = %s
						AND status != %s
					",
					'shop_order',
					OrderStatus::TRASH
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			// Legacy (CPT) storage: orders live in wp_posts.
			$min_max_months = $wpdb->get_row(
				$wpdb->prepare(
					"
						SELECT MIN( p.post_date_gmt ) as min_date_gmt,
						       MAX( p.post_date_gmt ) as max_date_gmt
						FROM {$wpdb->posts} p
						WHERE p.post_type = %s
						AND p.post_status != %s
					",
					'shop_order',
					'trash'
				)
			);
		}

		// Normalize "this month" to first day in site timezone.
		$this_month = new \WC_DateTime( 'now', new \DateTimeZone( 'UTC' ) );
		$this_month->setTimezone( wp_timezone() );
		$this_month->setDate( $this_month->format( 'Y' ), $this_month->format( 'm' ), 1 );
		$this_month->setTime( 0, 0 );

		$options = array();

		if ( isset( $min_max_months ) && ! is_null( $min_max_months->min_date_gmt ) ) {
			$start = new \WC_DateTime( $min_max_months->min_date_gmt, new \DateTimeZone( 'UTC' ) );
			$start->setTimezone( wp_timezone() );
			$start->setDate( $start->format( 'Y' ), $start->format( 'm' ), 1 );
			$start->setTime( 0, 0 );

			$end = new \WC_DateTime( $min_max_months->max_date_gmt, new \DateTimeZone( 'UTC' ) );
			$end->setTimezone( wp_timezone() );
			$end->setDate( $end->format( 'Y' ), $end->format( 'm' ), 1 );
			$end->setTime( 0, 0 );

			if ( $start > $this_month ) {
				$start = $this_month;
			}

			if ( $end < $this_month ) {
				$end = $this_month;
			}

			$intervals = new \DatePeriod( $start, new \DateInterval( 'P1M' ), $end );

			foreach ( $intervals as $interval ) {
				$option        = new \stdClass();
				$option->year  = $interval->format( 'Y' );
				$option->month = $interval->format( 'n' );
				$options[]     = $option;
			}

			$option        = new \stdClass();
			$option->year  = $end->format( 'Y' );
			$option->month = $end->format( 'n' );
			$options[]     = $option;
		}

		if ( count( $options ) < 1 ) {
			$option        = new \stdClass();
			$option->year  = $this_month->format( 'Y' );
			$option->month = $this_month->format( 'n' );
			$options[]     = $option;
		}

		return array_reverse( $options );
	}

	/**
	 * Renders the order number.
	 *
	 * @param WC_Order $order The order object for the current row.
	 *
	 * @return void
	 */
	public function get_order_number_column_value( WC_Order $order ): void {
		echo '<a href="' . esc_url( sprintf( storesuite_get_navigation_url( 'order-details' ) . '%s', $order->get_id() ) ) . '" class="order-view">#' . esc_attr( $order->get_order_number() ) . '</a>';
	}

	/**
	 * Renders the order customer name.
	 *
	 * @param WC_Order $order The order object for the current row.
	 *
	 * @return void
	 */
	public function get_order_customer_column_value( WC_Order $order ): void {
		$buyer = '';

		if ( $order->get_billing_first_name() || $order->get_billing_last_name() ) {
			/* translators: 1: first name 2: last name */
			$buyer = trim( sprintf( _x( '%1$s %2$s', 'full name', 'storesuite' ), $order->get_billing_first_name(), $order->get_billing_last_name() ) );
		} elseif ( $order->get_billing_company() ) {
			$buyer = trim( $order->get_billing_company() );
		} elseif ( $order->get_customer_id() ) {
			$user  = get_user_by( 'id', $order->get_customer_id() );
			$buyer = ucwords( $user->display_name );
		}
		echo esc_html( $buyer );
	}

	/**
	 * Renders order billing information.
	 *
	 * @param WC_Order $order The order object for the current row.
	 *
	 * @return void
	 */
	public function get_billing_address_column_value( WC_Order $order ): void {
		$address = $order->get_formatted_billing_address();

		if ( $address ) {
			echo esc_html( preg_replace( '#<br\s*/?>#i', ', ', $address ) );

			if ( $order->get_payment_method() ) {
				/* translators: %s: payment method */
				echo '<span class="description">' . sprintf( esc_html__( 'via %s', 'storesuite' ), esc_html( $order->get_payment_method_title() ) ) . '</span>';
			}
		} else {
			echo '&ndash;';
		}
	}

	/**
	 * Renders order shipping information.
	 *
	 * @param WC_Order $order The order object for the current row.
	 *
	 * @return void
	 */
	public function get_shipping_address_column_value( WC_Order $order ): void {
		$address = $order->get_formatted_shipping_address();

		if ( $address ) {
			echo '<a target="_blank" href="' . esc_url( $order->get_shipping_address_map_url() ) . '">' . esc_html( preg_replace( '#<br\s*/?>#i', ', ', $address ) ) . '</a>';
			if ( $order->get_shipping_method() ) {
				/* translators: %s: shipping method */
				echo '<span class="description">' . sprintf( esc_html__( 'via %s', 'storesuite' ), esc_html( $order->get_shipping_method() ) ) . '</span>';
			}
		} else {
			echo '&ndash;';
		}
	}

	/**
	 * Get the available order actions for a given order.
	 *
	 * @param WC_Order|null $order The order object or null if no order is available.
	 *
	 * @return array
	 */
	public static function get_available_order_actions_for_order( $order ) {
		$actions = array(
			'send_order_details'              => __( 'Send order details to customer', 'storesuite' ),
			'send_order_details_admin'        => __( 'Resend new order notification', 'storesuite' ),
			'regenerate_download_permissions' => __( 'Regenerate download permissions', 'storesuite' ),
		);

		/**
		 * Filter: woocommerce_order_actions
		 * Allows filtering of the available order actions for an order.
		 *
		 * @param array         $actions The available order actions for the order.
		 * @param WC_Order|null $order   The order object or null if no order is available.
		 */
		return apply_filters( 'woocommerce_order_actions', $actions, $order );
	}

	/**
	 * Renders the order date.
	 *
	 * @param WC_Order $order The order object for the current row.
	 *
	 * @return void
	 */
	public function get_order_date_column_value( WC_Order $order ): void {
		$order_timestamp = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : '';

		if ( ! $order_timestamp ) {
			echo '&ndash;';
			return;
		}

		// Check if the order was created within the last 24 hours, and not in the future.
		if ( $order_timestamp > strtotime( '-1 day', time() ) && $order_timestamp <= time() ) {
			$show_date = sprintf(
			/* translators: %s: human-readable time difference */
				_x( '%s ago', '%s = human-readable time difference', 'storesuite' ),
				human_time_diff( $order->get_date_created()->getTimestamp(), time() )
			);
		} else {
			$show_date = $order->get_date_created()->date_i18n( apply_filters( 'woocommerce_admin_order_date_format', __( 'M j, Y', 'storesuite' ) ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		}
		printf(
			'<time datetime="%1$s" title="%2$s">%3$s</time>',
			esc_attr( $order->get_date_created()->date( 'c' ) ),
			esc_html( $order->get_date_created()->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ),
			esc_html( $show_date )
		);
	}
}
