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
			$this->cleanup_pending_export( $user_id );
			$filename = sprintf(
				'storesuite-product-export-%d-%s.csv',
				$user_id,
				wp_generate_password( 24, false, false )
			);
			update_user_meta(
				$user_id,
				self::PENDING_EXPORT_META,
				array(
					'filename' => $filename,
					'created'  => time(),
					'ready'    => false,
				)
			);
		} else {
			$filename = $this->resolve_pending_filename( $user_id, false );
			if ( '' === $filename ) {
				wp_send_json_error(
					array(
						'error' => __( 'Export session expired. Please try again.', 'storesuite' ),
					),
					400
				);
			}
		}

		$exporter = new ProductExporter();
		$exporter->set_filename( $filename );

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
		$exporter->generate_file();

		if ( 100 === $exporter->get_percent_complete() ) {
			update_user_meta(
				$user_id,
				self::PENDING_EXPORT_META,
				array(
					'filename' => $filename,
					'created'  => time(),
					'ready'    => true,
				)
			);

			wp_send_json_success(
				array(
					'step'       => 'done',
					'percentage' => 100,
					'url'        => add_query_arg(
						array(
							'action' => 'storesuite_download_product_csv',
							'nonce'  => wp_create_nonce( self::DOWNLOAD_NONCE ),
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

		$user_id  = get_current_user_id();
		$filename = $this->resolve_pending_filename( $user_id, true );
		if ( '' === $filename ) {
			wp_die( esc_html__( 'Invalid export file.', 'storesuite' ) );
		}

		delete_user_meta( $user_id, self::PENDING_EXPORT_META );

		$exporter = new ProductExporter();
		$exporter->set_filename( $filename );
		$exporter->export( 'storesuite-product-export-' . gmdate( 'Y-m-d' ) . '.csv' );
	}

	/**
	 * Resolve and validate the current user's pending export filename.
	 *
	 * @param int  $user_id       User ID.
	 * @param bool $require_ready Whether the export must have completed.
	 * @return string Server-bound filename in uploads basedir, or `''` if invalid.
	 */
	private function resolve_pending_filename( $user_id, $require_ready ) {
		if ( $user_id <= 0 ) {
			return '';
		}

		$pending = get_user_meta( $user_id, self::PENDING_EXPORT_META, true );
		if ( ! is_array( $pending ) || empty( $pending['filename'] ) || ! is_string( $pending['filename'] ) ) {
			return '';
		}

		if ( $require_ready && empty( $pending['ready'] ) ) {
			return '';
		}

		$created = isset( $pending['created'] ) ? (int) $pending['created'] : 0;
		if ( $created <= 0 || ( time() - $created ) > HOUR_IN_SECONDS ) {
			$this->cleanup_pending_export( $user_id );
			return '';
		}

		$filename = $pending['filename'];
		$prefix   = 'storesuite-product-export-' . $user_id . '-';
		if ( basename( $filename ) !== $filename || 0 !== strpos( $filename, $prefix ) || ! preg_match( '/^storesuite-product-export-\d+-[A-Za-z0-9]+\.csv$/', $filename ) ) {
			return '';
		}

		$full_path = trailingslashit( wp_upload_dir()['basedir'] ) . $filename;
		if ( ! file_exists( $full_path ) ) {
			return '';
		}

		return $filename;
	}

	/**
	 * Delete any previous pending export files recorded for a user.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	private function cleanup_pending_export( $user_id ) {
		if ( $user_id <= 0 ) {
			return;
		}

		$pending = get_user_meta( $user_id, self::PENDING_EXPORT_META, true );
		delete_user_meta( $user_id, self::PENDING_EXPORT_META );

		if ( ! is_array( $pending ) || empty( $pending['filename'] ) || ! is_string( $pending['filename'] ) ) {
			return;
		}

		$filename = $pending['filename'];
		$prefix   = 'storesuite-product-export-' . $user_id . '-';
		if ( basename( $filename ) !== $filename || 0 !== strpos( $filename, $prefix ) || ! preg_match( '/^storesuite-product-export-\d+-[A-Za-z0-9]+\.csv$/', $filename ) ) {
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
