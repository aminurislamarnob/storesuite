<?php

namespace PluginizeLab\StoreSuite\Order;

use PluginizeLab\StoreSuite\Export\PendingExport;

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
class OrderExportController {

	/**
	 * Nonce action for the batch export request.
	 */
	const EXPORT_NONCE = 'storesuite_order_export';

	/**
	 * Nonce action for the file download request.
	 */
	const DOWNLOAD_NONCE = 'storesuite-download-order-csv';

	/**
	 * User meta key storing the current user's active export file state.
	 */
	const PENDING_EXPORT_META = '_storesuite_pending_order_export';

	/**
	 * The export each user started and has not downloaded yet.
	 *
	 * @var PendingExport
	 */
	private $pending_exports;

	/**
	 * The constructor.
	 */
	public function __construct() {
		$this->pending_exports = new PendingExport( 'storesuite-order-export', self::PENDING_EXPORT_META );

		add_action( 'wp_ajax_storesuite_order_export', array( $this, 'handle_order_export' ) );
		add_action( 'wp_ajax_storesuite_download_order_csv', array( $this, 'handle_download' ) );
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

		$user_id = get_current_user_id();
		$step    = isset( $_POST['step'] ) ? max( 1, absint( wp_unslash( $_POST['step'] ) ) ) : 1;

		if ( 1 === $step ) {
			$pending = $this->pending_exports->start( $user_id );
		} else {
			$export_id = isset( $_POST['export_id'] ) && is_string( $_POST['export_id'] ) ? sanitize_text_field( wp_unslash( $_POST['export_id'] ) ) : '';
			$pending   = $this->pending_exports->resume( $user_id, $export_id );
			if ( ! $pending ) {
				$this->send_export_error();
			}
		}

		$exporter->set_start_time( $pending['created'] );
		$exporter->set_filename( $pending['filename'] );
		$exporter->set_page( $step );
		if ( ! $exporter->write_batch() ) {
			$this->pending_exports->discard( $user_id, $pending );
			$this->send_export_error();
		}

		if ( 100 === $exporter->get_percent_complete() ) {
			if ( ! $this->pending_exports->finish( $user_id, $pending ) ) {
				$this->send_export_error();
			}

			/**
			 * Fires when an order export's file is complete and ready to download.
			 *
			 * @param int $count Number of orders in the file.
			 */
			do_action( 'storesuite_orders_exported', $exporter->get_total_exported() );

			wp_send_json_success(
				array(
					'step'       => 'done',
					'percentage' => 100,
					'url'        => add_query_arg(
						array(
							'action'    => 'storesuite_download_order_csv',
							'nonce'     => wp_create_nonce( self::DOWNLOAD_NONCE ),
							'export_id' => $pending['id'],
						),
						admin_url( 'admin-ajax.php' )
					),
				)
			);
		}

		wp_send_json_success(
			array(
				'step'       => ++$step,
				'percentage' => $exporter->get_percent_complete(),
				'export_id'  => $pending['id'],
			)
		);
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

		$export_id = isset( $_GET['export_id'] ) && is_string( $_GET['export_id'] ) ? sanitize_text_field( wp_unslash( $_GET['export_id'] ) ) : '';
		$pending   = $this->pending_exports->claim( get_current_user_id(), $export_id );
		if ( ! $pending ) {
			wp_die( esc_html__( 'Invalid export file.', 'storesuite' ) );
		}

		$exporter = new OrderExporter();
		$exporter->set_filename( $pending['filename'] );
		$exporter->export( 'storesuite-order-export-' . gmdate( 'Y-m-d' ) . '.csv' );
	}

	/**
	 * Send a failed export response.
	 *
	 * @param string $message What went wrong. Default: the export could not be finished.
	 * @return void
	 */
	private function send_export_error( $message = '' ) {
		wp_send_json_error( array( 'error' => '' !== $message ? $message : __( 'Unable to finish this export. Please try again.', 'storesuite' ) ), 400 );
	}
}
