<?php

namespace PluginizeLab\StoreSuite\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes the temporary CSV file of a PendingExport, and streams it for download.
 *
 * For exporters that extend WooCommerce's `WC_CSV_Batch_Exporter`.
 */
trait TemporaryCsvFile {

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
