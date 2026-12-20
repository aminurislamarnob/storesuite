<?php

namespace PluginizeLab\StoreSuite\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The steps of a CSV export made from a dashboard list, and its download.
 *
 * The script asks for one batch after another until the answer's `step` is
 * `done`, then opens the address it holds. A child checks the permission and
 * the nonce of both requests, sets its exporter up with what the user chose,
 * and hands it over to send_step() or send_file(). It defines the constants
 * EXPORT_NONCE, DOWNLOAD_NONCE, DOWNLOAD_ACTION (AJAX action of the download),
 * FILE_PREFIX (start of the file names) and PENDING_EXPORT_META.
 */
abstract class ExportController {

	/**
	 * The export each user started and has not downloaded yet.
	 *
	 * @return PendingExport
	 */
	private static function pending_exports() {
		return new PendingExport( static::FILE_PREFIX, static::PENDING_EXPORT_META );
	}

	/**
	 * Write the batch the request asks for (`step`, and `export_id` from the
	 * second one on) and answer with the next step, or with the address of
	 * the finished file.
	 *
	 * @param \WC_CSV_Batch_Exporter $exporter Exporter that uses the TemporaryCsvFile trait.
	 * @return void
	 */
	protected function send_step( $exporter ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The child verified the nonce.
		$exports   = self::pending_exports();
		$user_id   = get_current_user_id();
		$step      = isset( $_POST['step'] ) ? max( 1, absint( wp_unslash( $_POST['step'] ) ) ) : 1;
		$export_id = isset( $_POST['export_id'] ) && is_string( $_POST['export_id'] ) ? sanitize_text_field( wp_unslash( $_POST['export_id'] ) ) : '';
		// phpcs:enable

		$pending = 1 === $step ? $exports->start( $user_id ) : $exports->resume( $user_id, $export_id );
		if ( ! $pending ) {
			$this->send_export_error();
		}

		$exporter->set_filename( $pending['filename'] );
		$exporter->set_page( $step );
		if ( ! $exporter->write_batch() ) {
			$exports->discard( $user_id, $pending );
			$this->send_export_error();
		}

		if ( 100 !== $exporter->get_percent_complete() ) {
			wp_send_json_success(
				array_merge(
					array(
						'step'       => $step + 1,
						'percentage' => $exporter->get_percent_complete(),
					),
					$this->next_step_data( $exporter ),
					array( 'export_id' => $pending['id'] )
				)
			);
		}

		if ( ! $exports->finish( $user_id, $pending ) ) {
			$this->send_export_error();
		}
		$this->announce( $exporter );

		wp_send_json_success(
			array(
				'step'       => 'done',
				'percentage' => 100,
				'url'        => add_query_arg(
					array(
						'action'    => static::DOWNLOAD_ACTION,
						'nonce'     => wp_create_nonce( static::DOWNLOAD_NONCE ),
						'export_id' => $pending['id'],
					),
					admin_url( 'admin-ajax.php' )
				),
			)
		);
	}

	/**
	 * What the script has to send with the next step, besides its number and
	 * the export's ID.
	 *
	 * @param \WC_CSV_Batch_Exporter $exporter Exporter that wrote the batch.
	 * @return array
	 */
	protected function next_step_data( $exporter ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- For children.
		return array();
	}

	/**
	 * Tell others that an export's file is complete.
	 *
	 * @param \WC_CSV_Batch_Exporter $exporter Exporter that wrote it.
	 * @return void
	 */
	protected function announce( $exporter ) {} // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- For children.

	/**
	 * Stream the finished file of the export the request names (`export_id`),
	 * which can be downloaded once.
	 *
	 * @param \WC_CSV_Batch_Exporter $exporter Exporter that uses the TemporaryCsvFile trait.
	 * @return void
	 */
	protected function send_file( $exporter ) {
		$export_id = isset( $_GET['export_id'] ) && is_string( $_GET['export_id'] ) ? sanitize_text_field( wp_unslash( $_GET['export_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The child verified the nonce.
		$pending   = self::pending_exports()->claim( get_current_user_id(), $export_id );
		if ( ! $pending ) {
			wp_die( esc_html__( 'Invalid export file.', 'storesuite' ) );
		}

		$exporter->set_filename( $pending['filename'] );
		$exporter->export( static::FILE_PREFIX . '-' . gmdate( 'Y-m-d' ) . '.csv' );
	}

	/**
	 * End a step that cannot be done.
	 *
	 * @param string $message What went wrong. Default: the export could not be finished.
	 * @return void
	 */
	protected function send_export_error( $message = '' ) {
		wp_send_json_error( array( 'error' => '' !== $message ? $message : __( 'Unable to finish this export. Please try again.', 'storesuite' ) ), 400 );
	}
}
