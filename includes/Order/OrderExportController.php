<?php

namespace PluginizeLab\StoreSuite\Order;

use PluginizeLab\StoreSuite\Export\ExportController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exports orders to a CSV file from the Orders list.
 *
 * Two AJAX endpoints are exposed (both requiring `orders.export`):
 *  - `storesuite_order_export`        — runs one batch step, writing rows to a server-chosen temp CSV bound to the current user.
 *  - `storesuite_download_order_csv`  — streams the current user's freshly generated temp CSV and deletes it.
 */
class OrderExportController extends ExportController {

	/**
	 * Nonce action for the batch export request.
	 */
	const EXPORT_NONCE = 'storesuite_order_export';

	/**
	 * Nonce action for the file download request.
	 */
	const DOWNLOAD_NONCE = 'storesuite-download-order-csv';

	/**
	 * AJAX action of the file download.
	 */
	const DOWNLOAD_ACTION = 'storesuite_download_order_csv';

	/**
	 * Start of the file names, on the server and of the download.
	 */
	const FILE_PREFIX = 'storesuite-order-export';

	/**
	 * User meta key storing the current user's active export file state.
	 */
	const PENDING_EXPORT_META = '_storesuite_pending_order_export';

	/**
	 * The constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_storesuite_order_export', array( $this, 'handle_order_export' ) );
		add_action( 'wp_ajax_' . self::DOWNLOAD_ACTION, array( $this, 'handle_download' ) );
	}

	/**
	 * AJAX: run a single export batch step.
	 *
	 * @return void
	 */
	public function handle_order_export() {
		storesuite_ajax_require( 'orders', 'export' );
		check_ajax_referer( self::EXPORT_NONCE, 'security' );

		$exporter  = new OrderExporter();
		$statuses  = isset( $_POST['export_statuses'] ) ? (array) wc_clean( wp_unslash( $_POST['export_statuses'] ) ) : array();
		$date_from = isset( $_POST['date_from'] ) ? wc_clean( wp_unslash( $_POST['date_from'] ) ) : '';
		$date_to   = isset( $_POST['date_to'] ) ? wc_clean( wp_unslash( $_POST['date_to'] ) ) : '';
		// Dropping a choice that cannot be used would export more orders than were asked for.
		if ( isset( $_POST['order_ids'] ) ) {
			// The orders ticked in the list. The statuses and dates do not apply to them.
			$order_ids = is_string( $_POST['order_ids'] ) ? explode( ',', sanitize_text_field( wp_unslash( $_POST['order_ids'] ) ) ) : array();
			if ( ! $exporter->set_order_ids_to_export( $order_ids ) ) {
				$this->send_export_error( __( 'The selected orders cannot be exported. Reload the page and try again.', 'storesuite' ) );
			}
		} elseif ( ! $exporter->set_statuses_to_export( $statuses ) || ! $exporter->set_date_range( $date_from, $date_to ) ) {
			$this->send_export_error( __( 'A chosen order status or date cannot be used. Reload the page and try again.', 'storesuite' ) );
		}

		$columns = isset( $_POST['export_columns'] ) ? (array) wc_clean( wp_unslash( $_POST['export_columns'] ) ) : array();
		if ( ! $exporter->set_columns_to_export( $columns ) ) {
			$this->send_export_error( __( 'A chosen column cannot be used. Reload the page and try again.', 'storesuite' ) );
		}

		$this->send_step( $exporter );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function announce( $exporter ) {
		/**
		 * Fires when an order export's file is complete and ready to download.
		 *
		 * @param int $count Number of orders in the file.
		 */
		do_action( 'storesuite_orders_exported', $exporter->get_total_exported() );
	}

	/**
	 * AJAX: stream the current user's freshly generated CSV file to the browser.
	 *
	 * @return void
	 */
	public function handle_download() {
		storesuite_ajax_require( 'orders', 'export' );

		if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['nonce'] ) ), self::DOWNLOAD_NONCE ) ) {
			wp_die( esc_html__( 'Security verification failed.', 'storesuite' ) );
		}

		$this->send_file( new OrderExporter() );
	}
}
