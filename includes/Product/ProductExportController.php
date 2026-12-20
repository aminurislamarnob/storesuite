<?php

namespace PluginizeLab\StoreSuite\Product;

use PluginizeLab\StoreSuite\Export\PendingExport;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Drives WooCommerce's product CSV exporter from the StoreSuite frontend dashboard.
 *
 * Two AJAX endpoints are exposed (both requiring `products.export`):
 *  - `storesuite_product_export`        — runs one batch step, writing rows to a server-chosen temp CSV bound to the current user.
 *  - `storesuite_download_product_csv`  — streams the current user's freshly generated temp CSV and deletes it.
 */
class ProductExportController {

	/**
	 * Nonce action for the batch export request.
	 */
	const EXPORT_NONCE = 'storesuite_product_export';

	/**
	 * Nonce action for the file download request.
	 */
	const DOWNLOAD_NONCE = 'storesuite-download-product-csv';

	/**
	 * User meta key storing the current user's active export file state.
	 */
	const PENDING_EXPORT_META = '_storesuite_pending_product_export';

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
		$this->pending_exports = new PendingExport( 'storesuite-product-export', self::PENDING_EXPORT_META );

		add_action( 'wp_ajax_storesuite_product_export', array( $this, 'handle_product_export' ) );
		add_action( 'wp_ajax_storesuite_download_product_csv', array( $this, 'handle_download' ) );
	}

	/**
	 * AJAX: run a single export batch step.
	 *
	 * @return void
	 */
	public function handle_product_export() {
		storesuite_ajax_require( 'products', 'export' );
		check_ajax_referer( self::EXPORT_NONCE, 'security' );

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

		$exporter = new ProductExporter();
		$exporter->set_filename( $pending['filename'] );

		if ( ! empty( $_POST['columns'] ) ) {
			$exporter->set_column_names( wc_clean( wp_unslash( $_POST['columns'] ) ) );
		}

		if ( ! empty( $_POST['selected_columns'] ) ) {
			$exporter->set_columns_to_export( wc_clean( wp_unslash( $_POST['selected_columns'] ) ) );
		}

		if ( ! empty( $_POST['export_meta'] ) ) {
			$exporter->enable_meta_export( true );
		}

		if ( ! empty( $_POST['export_types'] ) ) {
			$exporter->set_product_types_to_export( wc_clean( wp_unslash( $_POST['export_types'] ) ) );
		}

		if ( ! empty( $_POST['export_category'] ) ) {
			$exporter->set_product_category_to_export( wc_clean( wp_unslash( $_POST['export_category'] ) ) );
		}

		if ( ! empty( $_POST['export_product_ids'] ) ) {
			$product_ids = array_filter( array_map( 'absint', explode( ',', wc_clean( wp_unslash( $_POST['export_product_ids'] ) ) ) ) );
			$exporter->set_product_ids_to_export( $product_ids );
		}

		$exporter->set_page( $step );
		if ( ! $exporter->write_batch() ) {
			$this->pending_exports->discard( $user_id, $pending );
			$this->send_export_error();
		}

		if ( 100 === $exporter->get_percent_complete() ) {
			if ( ! $this->pending_exports->finish( $user_id, $pending ) ) {
				$this->send_export_error();
			}

			wp_send_json_success(
				array(
					'step'       => 'done',
					'percentage' => 100,
					'url'        => add_query_arg(
						array(
							'action'    => 'storesuite_download_product_csv',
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
				'columns'    => $exporter->get_column_names(),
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
		storesuite_ajax_require( 'products', 'export' );

		if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['nonce'] ) ), self::DOWNLOAD_NONCE ) ) {
			wp_die( esc_html__( 'Security verification failed.', 'storesuite' ) );
		}

		$export_id = isset( $_GET['export_id'] ) && is_string( $_GET['export_id'] ) ? sanitize_text_field( wp_unslash( $_GET['export_id'] ) ) : '';
		$pending   = $this->pending_exports->claim( get_current_user_id(), $export_id );
		if ( ! $pending ) {
			wp_die( esc_html__( 'Invalid export file.', 'storesuite' ) );
		}

		$exporter = new ProductExporter();
		$exporter->set_filename( $pending['filename'] );
		$exporter->export( 'storesuite-product-export-' . gmdate( 'Y-m-d' ) . '.csv' );
	}

	/**
	 * Send a failed export response.
	 *
	 * @return void
	 */
	private function send_export_error() {
		wp_send_json_error( array( 'error' => __( 'Unable to finish this export. Please try again.', 'storesuite' ) ), 400 );
	}
}
