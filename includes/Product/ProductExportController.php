<?php

namespace PluginizeLab\StoreSuite\Product;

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
	 * The constructor.
	 */
	public function __construct() {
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
			$this->cleanup_pending_export( $user_id, get_user_meta( $user_id, self::PENDING_EXPORT_META, true ) );
			$pending = array(
				'id'       => wp_generate_password( 24, false, false ),
				'filename' => sprintf( 'storesuite-product-export-%d-%s.csv', $user_id, wp_generate_password( 24, false, false ) ),
				'created'  => time(),
				'ready'    => false,
			);
			update_user_meta( $user_id, self::PENDING_EXPORT_META, $pending );
		} else {
			$export_id = isset( $_POST['export_id'] ) && is_string( $_POST['export_id'] ) ? sanitize_text_field( wp_unslash( $_POST['export_id'] ) ) : '';
			$pending   = $this->resolve_pending_export( $user_id, $export_id, false );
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
		if ( ! $exporter->generate_file() ) {
			$this->cleanup_pending_export( $user_id, $pending );
			$this->send_export_error();
		}

		if ( 100 === $exporter->get_percent_complete() ) {
			$ready          = $pending;
			$ready['ready'] = true;
			if ( ! update_user_meta( $user_id, self::PENDING_EXPORT_META, $ready, $pending ) ) {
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

		$user_id   = get_current_user_id();
		$export_id = isset( $_GET['export_id'] ) && is_string( $_GET['export_id'] ) ? sanitize_text_field( wp_unslash( $_GET['export_id'] ) ) : '';
		$pending   = $this->resolve_pending_export( $user_id, $export_id, true );
		if ( ! $pending || ! delete_user_meta( $user_id, self::PENDING_EXPORT_META, $pending ) ) {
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

	/**
	 * Resolve a file from the active export for this user and request.
	 *
	 * @param int    $user_id User ID.
	 * @param string $export_id Opaque request identifier.
	 * @param bool   $require_ready Whether the export must have completed.
	 * @return array Active export state, or an empty array.
	 */
	private function resolve_pending_export( $user_id, $export_id, $require_ready ) {
		$pending = get_user_meta( $user_id, self::PENDING_EXPORT_META, true );
		if ( ! is_array( $pending ) || '' === $export_id || $export_id !== ( $pending['id'] ?? '' ) || $require_ready !== ( $pending['ready'] ?? null ) ) {
			return array();
		}

		$filename = $this->pending_filename( $user_id, $pending );
		if ( empty( $pending['created'] ) || ( time() - $pending['created'] ) > HOUR_IN_SECONDS ) {
			$this->cleanup_pending_export( $user_id, $pending );
			return array();
		}

		return '' !== $filename && file_exists( trailingslashit( wp_upload_dir()['basedir'] ) . $filename ) ? $pending : array();
	}

	/**
	 * Validate the stored file name.
	 *
	 * @param int   $user_id User ID.
	 * @param mixed $pending Export state read from user metadata.
	 * @return string File name, or an empty string.
	 */
	private function pending_filename( $user_id, $pending ) {
		$filename = $pending['filename'] ?? '';
		$prefix   = 'storesuite-product-export-' . $user_id . '-';

		return is_string( $filename ) && 0 === strpos( $filename, $prefix ) && preg_match( '/^storesuite-product-export-\d+-[A-Za-z0-9]+\.csv$/D', $filename ) ? $filename : '';
	}

	/**
	 * Delete files for an abandoned or replaced user export.
	 *
	 * @param int   $user_id User ID.
	 * @param mixed $pending Export state read from user metadata.
	 * @return void
	 */
	private function cleanup_pending_export( $user_id, $pending ) {
		if ( ! is_array( $pending ) || ! delete_user_meta( $user_id, self::PENDING_EXPORT_META, $pending ) ) {
			return;
		}

		$filename = $this->pending_filename( $user_id, $pending );
		if ( '' === $filename ) {
			return;
		}

		$base_path = trailingslashit( wp_upload_dir()['basedir'] ) . $filename;
		if ( file_exists( $base_path ) ) {
			wp_delete_file( $base_path );
		}
		if ( file_exists( $base_path . '.headers' ) ) {
			wp_delete_file( $base_path . '.headers' );
		}
	}
}
