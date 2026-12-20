<?php

namespace PluginizeLab\StoreSuite\Order;

use PluginizeLab\StoreSuite\Export\PendingExport;
use PluginizeLab\StoreSuite\Export\TemporaryCsvFile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// WooCommerce loads its exporters only in wp-admin; pull the batch base in for the frontend dashboard.
if ( ! class_exists( '\WC_CSV_Batch_Exporter', false ) && defined( 'WC_ABSPATH' ) ) {
	include_once WC_ABSPATH . 'includes/export/abstract-wc-csv-batch-exporter.php';
}

/**
 * Order CSV exporter for the StoreSuite frontend dashboard.
 *
 * WooCommerce ships no order exporter, so this builds on the batch CSV base its
 * product exporter uses: batching and formula escaping come from there. The
 * file has one row per order, newest first; refunds are not rows.
 */
class OrderExporter extends \WC_CSV_Batch_Exporter {

	use TemporaryCsvFile {
		write_batch as private write_rows;
	}

	/**
	 * Type of export, used in WooCommerce's filter names.
	 *
	 * @var string
	 */
	protected $export_type = 'order';

	/**
	 * Statuses to export, without the `wc-` prefix. Empty means all.
	 *
	 * @var string[]
	 */
	protected $statuses_to_export = array();

	/**
	 * Timestamps of the first and last second to export. Null means no limit.
	 *
	 * @var array{0:int|null,1:int|null}
	 */
	protected $created_between = array( null, null );

	/**
	 * IDs of the orders to export, whatever their status and date. Empty means no list was given.
	 *
	 * @var int[]
	 */
	protected $order_ids_to_export = array();

	/**
	 * Export only orders with one of these statuses.
	 *
	 * @param array $statuses Order statuses, with or without the `wc-` prefix. Empty means all.
	 * @return bool False, with nothing changed, when one is not an order status of this store.
	 */
	public function set_statuses_to_export( array $statuses ) {
		$known = array_filter( array_map( array( OrderPermissions::class, 'normalize_order_status' ), $statuses ) );
		if ( count( $known ) !== count( $statuses ) ) {
			return false;
		}

		$this->statuses_to_export = array_values( $known );

		return true;
	}

	/**
	 * Export only orders created from one day to another, both included, in the store's time zone.
	 *
	 * @param mixed $from First day as YYYY-MM-DD, or '' for no limit.
	 * @param mixed $to   Last day as YYYY-MM-DD, or '' for no limit.
	 * @return bool False, with nothing changed, when one is not a date.
	 */
	public function set_date_range( $from, $to ) {
		$range = array( null, null );

		foreach ( array( $from, $to ) as $end => $date ) {
			if ( '' === $date ) {
				continue;
			}

			$day = is_string( $date ) ? \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() ) : false;
			if ( ! $day || $day->format( 'Y-m-d' ) !== $date ) {
				return false;
			}

			$range[ $end ] = ( $end ? $day->setTime( 23, 59, 59 ) : $day )->getTimestamp();
		}

		$this->created_between = $range;

		return true;
	}

	/**
	 * Export only the listed orders. The statuses and dates then do not apply.
	 *
	 * @param array $order_ids Order IDs. One that is not an order, such as a refund, is left out of the file.
	 * @return bool False, with nothing changed, when the list is empty or holds something that is not an ID.
	 */
	public function set_order_ids_to_export( array $order_ids ) {
		$ids = filter_var(
			$order_ids,
			FILTER_VALIDATE_INT,
			array(
				'flags'   => FILTER_REQUIRE_ARRAY,
				'options' => array( 'min_range' => 1 ),
			)
		);
		if ( ! $ids || in_array( false, $ids, true ) ) {
			return false;
		}

		$this->order_ids_to_export = $ids;

		return true;
	}

	/**
	 * The columns of the file.
	 *
	 * @return array<string,string> Column ID => header.
	 */
	public function get_default_column_names() {
		$columns = array(
			'order_id'             => __( 'Order ID', 'storesuite' ),
			'order_number'         => __( 'Order number', 'storesuite' ),
			'status'               => __( 'Status', 'storesuite' ),
			'date_created'         => __( 'Date created', 'storesuite' ),
			'date_paid'            => __( 'Date paid', 'storesuite' ),
			'date_completed'       => __( 'Date completed', 'storesuite' ),
			'customer_id'          => __( 'Customer ID', 'storesuite' ),
			'customer_email'       => __( 'Customer email', 'storesuite' ),
			'billing_first_name'   => __( 'Billing first name', 'storesuite' ),
			'billing_last_name'    => __( 'Billing last name', 'storesuite' ),
			'billing_company'      => __( 'Billing company', 'storesuite' ),
			'billing_address_1'    => __( 'Billing address 1', 'storesuite' ),
			'billing_address_2'    => __( 'Billing address 2', 'storesuite' ),
			'billing_city'         => __( 'Billing city', 'storesuite' ),
			'billing_state'        => __( 'Billing state', 'storesuite' ),
			'billing_postcode'     => __( 'Billing postcode', 'storesuite' ),
			'billing_country'      => __( 'Billing country', 'storesuite' ),
			'billing_phone'        => __( 'Billing phone', 'storesuite' ),
			'shipping_first_name'  => __( 'Shipping first name', 'storesuite' ),
			'shipping_last_name'   => __( 'Shipping last name', 'storesuite' ),
			'shipping_company'     => __( 'Shipping company', 'storesuite' ),
			'shipping_address_1'   => __( 'Shipping address 1', 'storesuite' ),
			'shipping_address_2'   => __( 'Shipping address 2', 'storesuite' ),
			'shipping_city'        => __( 'Shipping city', 'storesuite' ),
			'shipping_state'       => __( 'Shipping state', 'storesuite' ),
			'shipping_postcode'    => __( 'Shipping postcode', 'storesuite' ),
			'shipping_country'     => __( 'Shipping country', 'storesuite' ),
			'payment_method_title' => __( 'Payment method', 'storesuite' ),
			'shipping_method'      => __( 'Shipping method', 'storesuite' ),
			'items'                => __( 'Items', 'storesuite' ),
			'item_count'           => __( 'Item count', 'storesuite' ),
			'coupons'              => __( 'Coupons', 'storesuite' ),
			'subtotal'             => __( 'Subtotal', 'storesuite' ),
			'discount_total'       => __( 'Discount total', 'storesuite' ),
			'shipping_total'       => __( 'Shipping total', 'storesuite' ),
			'total_tax'            => __( 'Tax total', 'storesuite' ),
			'total'                => __( 'Order total', 'storesuite' ),
			'currency'             => __( 'Currency', 'storesuite' ),
			'customer_note'        => __( 'Customer note', 'storesuite' ),
			'created_via'          => __( 'Created via', 'storesuite' ),
		);

		/**
		 * Filter the columns of the order export.
		 *
		 * An added column gets its value from `storesuite_order_export_column_{$column_id}`.
		 *
		 * @param array<string,string> $columns Column ID => header.
		 */
		return apply_filters( 'storesuite_order_export_default_columns', $columns );
	}

	/**
	 * Export only these columns. Unknown ones are ignored, and the file keeps the order of get_column_names().
	 *
	 * @param array $columns Column IDs. Empty means all.
	 * @return bool False, with nothing changed, when none of them is known: that must not turn into all columns.
	 */
	public function set_columns_to_export( $columns ) {
		$known = array_intersect( array_keys( $this->get_column_names() ), array_filter( $columns, 'is_string' ) );
		if ( $columns && ! $known ) {
			return false;
		}

		$this->columns_to_export = $known;

		return true;
	}

	/**
	 * Whether a column goes into the file.
	 *
	 * WooCommerce's own check cuts an ID at its first colon and always exports `meta` columns.
	 *
	 * @param string $column_id Column ID.
	 * @return bool
	 */
	public function is_column_exporting( $column_id ) {
		return ! $this->columns_to_export || in_array( $column_id, $this->columns_to_export, true );
	}

	/**
	 * Write a batch.
	 *
	 * The first one also settles which orders the file will hold. Looking them up again for each batch
	 * would lose or repeat rows when an order changes its status or date while the export runs.
	 *
	 * @return bool
	 */
	public function write_batch() {
		$ids_path = $this->get_file_path() . PendingExport::IDS_ENDING;
		if ( 1 === $this->get_page() ) {
			file_put_contents( $ids_path, implode( ',', $this->find_order_ids() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file beside the CSV file, which WooCommerce writes the same way.
		}

		$written = is_readable( $ids_path ) && $this->write_rows();
		if ( $written && 100 === $this->get_percent_complete() ) {
			wp_delete_file( $ids_path );
		}

		return $written;
	}

	/**
	 * Look up the orders to export.
	 *
	 * @return int[] Order IDs, the newest order first.
	 */
	private function find_order_ids() {
		$args = array(
			'type'    => 'shop_order',
			'orderby' => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
		);

		if ( $this->order_ids_to_export ) {
			$args['post__in'] = $this->order_ids_to_export;
		} elseif ( $this->statuses_to_export ) {
			$args['status'] = $this->statuses_to_export;
		}

		list( $from, $to ) = $this->order_ids_to_export ? array( null, null ) : $this->created_between;
		if ( null !== $from && null !== $to ) {
			$args['date_created'] = $from . '...' . $to;
		} elseif ( null !== $from ) {
			$args['date_created'] = '>=' . $from;
		} elseif ( null !== $to ) {
			$args['date_created'] = '<=' . $to;
		}

		/**
		 * Filter which orders are exported. Runs once per export, as it starts.
		 *
		 * @param array $args Arguments for wc_get_orders(), without `limit`, `paginate` and `return`.
		 */
		$args = apply_filters( 'storesuite_order_export_query_args', $args );

		return wc_get_orders(
			array_merge(
				$args,
				array(
					'limit'    => -1,
					'paginate' => false,
					'return'   => 'ids',
				)
			)
		);
	}

	/**
	 * Load the current batch of orders. One deleted since the export started is left out.
	 *
	 * @return void
	 */
	public function prepare_data_to_export() {
		$ids              = array_filter( explode( ',', (string) file_get_contents( $this->get_file_path() . PendingExport::IDS_ENDING ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->total_rows = count( $ids );
		$this->row_data   = array();

		$ids = array_slice( $ids, ( $this->get_page() - 1 ) * $this->get_limit(), $this->get_limit() );
		if ( ! $ids ) {
			return;
		}

		$orders = wc_get_orders(
			array(
				'type'     => 'shop_order',
				'post__in' => $ids,
				'limit'    => -1,
			)
		);
		$places = array_flip( $ids );
		foreach ( $orders as $order ) {
			$this->row_data[ $places[ $order->get_id() ] ] = $this->get_order_row( $order );
		}
		ksort( $this->row_data );
	}

	/**
	 * How much of the export is done, in percent. Goes by the orders looked up, also when some are gone by now.
	 *
	 * @return int
	 */
	public function get_percent_complete() {
		$done = $this->get_page() * $this->get_limit();

		return $done < $this->total_rows ? (int) floor( $done / $this->total_rows * 100 ) : 100;
	}

	/**
	 * Build the row of an order.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<string,mixed> Column ID => value.
	 */
	protected function get_order_row( $order ) {
		$row = array();
		foreach ( array_keys( $this->get_column_names() ) as $column_id ) {
			/**
			 * Filter an order's value for one column.
			 *
			 * The dynamic part is the column ID, e.g. `storesuite_order_export_column_billing_city`.
			 *
			 * @param mixed     $value     Value, before it is made safe for a spreadsheet.
			 * @param \WC_Order $order     Order.
			 * @param string    $column_id Column ID.
			 */
			$row[ $column_id ] = apply_filters( "storesuite_order_export_column_{$column_id}", $this->get_column_value( $column_id, $order ), $order, $column_id );
		}

		/**
		 * Filter the whole row of an order.
		 *
		 * @param array<string,mixed> $row   Column ID => value.
		 * @param \WC_Order           $order Order.
		 */
		return apply_filters( 'storesuite_order_export_row_data', $row, $order );
	}

	/**
	 * Get an order's value for a column.
	 *
	 * @param string    $column_id Column ID.
	 * @param \WC_Order $order     Order.
	 * @return mixed
	 */
	protected function get_column_value( $column_id, $order ) {
		switch ( $column_id ) {
			case 'order_id':
				return $order->get_id();
			case 'order_number':
			case 'shipping_method':
			case 'item_count':
				// Worked out by WooCommerce, not stored: these take no context.
				return $order->{"get_$column_id"}();
			case 'customer_email':
				return $order->get_billing_email( 'edit' );
			case 'date_created':
			case 'date_paid':
			case 'date_completed':
				$date = $order->{"get_$column_id"}( 'edit' );
				return $date ? $date->date( 'Y-m-d H:i:s' ) : '';
			case 'items':
				return $this->implode_values( array_map( array( $this, 'describe_item' ), $order->get_items() ) );
			case 'coupons':
				return $this->implode_values( $order->get_coupon_codes() );
			case 'subtotal':
			case 'discount_total':
			case 'shipping_total':
			case 'total_tax':
			case 'total':
				return wc_format_decimal( $order->{"get_$column_id"}( 'edit' ), wc_get_price_decimals() );
		}

		return is_callable( array( $order, "get_$column_id" ) ) ? $order->{"get_$column_id"}( 'edit' ) : '';
	}

	/**
	 * Describe a line item, e.g. `Blue Mug [MUG-1] × 2`.
	 *
	 * @param \WC_Order_Item_Product $item Line item.
	 * @return string
	 */
	protected function describe_item( $item ) {
		$product = $item->get_product();
		$sku     = $product ? $product->get_sku() : '';

		return $item->get_name() . ( '' !== $sku ? " [$sku]" : '' ) . ' × ' . $item->get_quantity();
	}
}
