<?php

namespace PluginizeLab\StoreSuite\Product;

use PluginizeLab\StoreSuite\Export\ExportController;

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
class ProductExportController extends ExportController {

	/**
	 * Nonce action for the batch export request.
	 */
	const EXPORT_NONCE = 'storesuite_product_export';

	/**
	 * Nonce action for the file download request.
	 */
	const DOWNLOAD_NONCE = 'storesuite-download-product-csv';

	/**
	 * AJAX action of the file download.
	 */
	const DOWNLOAD_ACTION = 'storesuite_download_product_csv';

	/**
	 * Start of the file names, on the server and of the download.
	 */
	const FILE_PREFIX = 'storesuite-product-export';

	/**
	 * User meta key storing the current user's active export file state.
	 */
	const PENDING_EXPORT_META = '_storesuite_pending_product_export';

	/**
	 * The constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_storesuite_product_export', array( $this, 'handle_product_export' ) );
		add_action( 'wp_ajax_' . self::DOWNLOAD_ACTION, array( $this, 'handle_download' ) );
	}

	/**
	 * AJAX: run a single export batch step.
	 *
	 * @return void
	 */
	public function handle_product_export() {
		storesuite_ajax_require( 'products', 'export' );
		check_ajax_referer( self::EXPORT_NONCE, 'security' );

		$exporter = new ProductExporter();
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

		$this->send_step( $exporter );
	}

	/**
	 * {@inheritDoc}
	 *
	 * The first batch can add columns, for custom meta.
	 */
	protected function next_step_data( $exporter ) {
		return array( 'columns' => $exporter->get_column_names() );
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

		$this->send_file( new ProductExporter() );
	}
}
