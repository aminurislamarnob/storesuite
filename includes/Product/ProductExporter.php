<?php

namespace PluginizeLab\StoreSuite\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// WooCommerce loads its exporter only in wp-admin; pull it in for the frontend dashboard.
if ( ! class_exists( '\WC_Product_CSV_Exporter', false ) && defined( 'WC_ABSPATH' ) ) {
	include_once WC_ABSPATH . 'includes/export/class-wc-product-csv-exporter.php';
}

/**
 * Product CSV exporter for the StoreSuite frontend dashboard.
 *
 * Reuses WooCommerce's exporter engine, overriding only the admin-dependent constructor.
 */
class ProductExporter extends \WC_Product_CSV_Exporter {

	/**
	 * Constructor.
	 *
	 * Seeds product types from `wc_get_product_types()` instead of the admin-only
	 * `WC_Admin_Exporters::get_product_types()`.
	 */
	public function __construct() {
		\WC_CSV_Batch_Exporter::__construct();
		$this->set_product_types_to_export( array_merge( array_keys( wc_get_product_types() ), array( 'variation' ) ) );
	}

	/**
	 * Expand the "variable-variation" UI option into both `variable` and `variation`.
	 *
	 * @param array $product_types_to_export Product type slugs selected for export.
	 *
	 * @return void
	 */
	public function set_product_types_to_export( $product_types_to_export ) {
		$variations_with_variable_key = array_search( 'variable-variation', $product_types_to_export, true );

		if ( false !== $variations_with_variable_key ) {
			$product_types_to_export[ $variations_with_variable_key ] = 'variable';
		}

		if ( false !== $variations_with_variable_key && false === array_search( 'variation', $product_types_to_export, true ) ) {
			$product_types_to_export[] = 'variation';
		}

		$this->product_types_to_export = array_map( 'wc_clean', $product_types_to_export );
	}

	/**
	 * Write a batch and verify the files needed for the next step.
	 *
	 * Older WooCommerce versions return void after a successful write.
	 *
	 * @return bool
	 */
	public function write_batch() {
		return false !== $this->generate_file() && is_readable( $this->get_file_path() )
			&& ( 100 !== $this->get_percent_complete() || is_readable( $this->get_headers_row_file_path() ) );
	}

	/**
	 * Stream the generated CSV file, remove temporary files, and terminate via wp_die().
	 *
	 * @param string $download_name Optional browser-facing download filename.
	 * @return void
	 */
	public function export( $download_name = '' ) {
		if ( ! headers_sent() ) {
			$this->send_headers();
			if ( '' !== $download_name ) {
				header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $download_name ) );
			}
		}

		$this->send_content( $this->get_headers_row_file() . $this->get_file() );
		wp_delete_file( $this->get_file_path() );
		wp_delete_file( $this->get_headers_row_file_path() );
		wp_die();
	}
}
