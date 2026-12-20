<?php
/**
 * Product export request tests: the life of the temporary CSV file between the
 * first batch and the download.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Product\ProductExportController;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Drives the product export and download requests as a store owner. Who may send
 * them is covered by ProductImportExportPermissionsTest.
 */
class ProductExportDownloadTest extends StoreSuiteAjaxTestCase {

	/**
	 * Files the tests left in the uploads folder.
	 *
	 * @var string[]
	 */
	private $files = array();

	/**
	 * Sign in as a store owner with two products to export.
	 */
	public function set_up() {
		parent::set_up();
		$this->create_storesuite_users();
		wp_set_current_user( $this->shop_manager_id );
		self::factory()->product->create( array( 'name' => 'Blue Mug' ) );
		self::factory()->product->create( array( 'name' => 'Red Mug' ) );
	}

	/**
	 * Clear the request and the files.
	 */
	public function tear_down() {
		unset( $_GET['nonce'], $_GET['export_id'], $_REQUEST['nonce'], $_REQUEST['export_id'] );
		array_map( 'wp_delete_file', array_filter( $this->files, 'file_exists' ) );
		$this->files = array();
		parent::tear_down();
	}

	/**
	 * Run one export step.
	 *
	 * @param array $fields Request fields.
	 * @return array Decoded response.
	 */
	private function export_step( array $fields = array() ) {
		$response = $this->do_ajax( 'storesuite_product_export', $fields, ProductExportController::EXPORT_NONCE );
		$this->export_files();

		return $response;
	}

	/**
	 * Paths of the temporary files of the signed-in user's export.
	 *
	 * @return string[] The CSV file and its headers file, or an empty array.
	 */
	private function export_files() {
		$pending = $this->stored_export();
		if ( ! $pending ) {
			return array();
		}

		$path        = trailingslashit( wp_upload_dir()['basedir'] ) . $pending['filename'];
		$files       = array( $path, $path . '.headers' );
		$this->files = array_merge( $this->files, $files );

		return $files;
	}

	/**
	 * The export stored on the signed-in user.
	 *
	 * @return array|string
	 */
	private function stored_export() {
		return get_user_meta( get_current_user_id(), ProductExportController::PENDING_EXPORT_META, true );
	}

	/**
	 * Change the export stored on the signed-in user.
	 *
	 * @param array $changes Values to replace.
	 */
	private function change_stored_export( array $changes ) {
		update_user_meta( get_current_user_id(), ProductExportController::PENDING_EXPORT_META, array_merge( $this->stored_export(), $changes ) );
	}

	/**
	 * Export one product per step, so an export takes two steps.
	 */
	private function export_one_product_per_step() {
		add_filter(
			'woocommerce_product_export_batch_limit',
			static function () {
				return 1;
			}
		);
	}

	/**
	 * Request the download an export answered with.
	 *
	 * @param string $url Download address.
	 * @return array{refused:string,output:string} The refusal message, and what was streamed.
	 */
	private function download( $url ) {
		$query = array();
		wp_parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$_POST                = array();
		$_GET                 = $query;
		$_REQUEST             = $query;
		$this->_last_response = '';
		$refused              = '';

		try {
			$this->_handleAjax( 'storesuite_download_product_csv' );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( \WPAjaxDieStopException $e ) {
			$refused = $e->getMessage();
		}

		return array(
			'refused' => $refused,
			'output'  => $this->_last_response,
		);
	}

	public function test_an_export_in_two_steps_downloads_every_row_and_leaves_no_file() {
		$this->export_one_product_per_step();

		$first = $this->export_step();
		$this->assertTrue( $first['success'], wp_json_encode( $first ) );
		$this->assertSame( array( 'step', 'percentage', 'columns', 'export_id' ), array_keys( $first['data'] ) );
		$this->assertSame( 2, $first['data']['step'] );
		$this->assertSame( 50, $first['data']['percentage'] );

		$second = $this->export_step(
			array(
				'step'      => 2,
				'export_id' => $first['data']['export_id'],
			)
		);
		$this->assertTrue( $second['success'], wp_json_encode( $second ) );
		$this->assertSame( array( 'step', 'percentage', 'url' ), array_keys( $second['data'] ) );
		$this->assertSame( 'done', $second['data']['step'] );
		$this->assertSame( 100, $second['data']['percentage'] );

		$files    = $this->export_files();
		$download = $this->download( $second['data']['url'] );
		$this->assertSame( '', $download['refused'] );
		$this->assertStringContainsString( 'Blue Mug', $download['output'] );
		$this->assertStringContainsString( 'Red Mug', $download['output'] );
		$this->assertStringStartsWith( "\xEF\xBB\xBFID,", $download['output'], 'The header row comes first.' );
		foreach ( $files as $file ) {
			$this->assertFileDoesNotExist( $file );
		}
	}

	public function test_a_later_step_needs_the_export_id_of_the_export_being_written() {
		$this->export_one_product_per_step();
		$first  = $this->export_step();
		$second = array(
			'step'      => 2,
			'export_id' => $first['data']['export_id'],
		);

		foreach ( array( array( 'step' => 2 ), array( 'export_id' => 'unknown' ) + $second, array( 'export_id' => array( $second['export_id'] ) ) + $second ) as $fields ) {
			$refused = $this->export_step( $fields );
			$this->assertFalse( $refused['success'] );
			$this->assertSame( 'Unable to finish this export. Please try again.', $refused['data']['error'] );
		}

		$this->assertSame( 'done', $this->export_step( $second )['data']['step'], 'A refused step leaves the export running.' );
		$this->assertFalse( $this->export_step( $second )['success'], 'A finished export takes no more rows.' );
	}

	public function test_an_export_still_being_written_cannot_be_downloaded() {
		$this->export_one_product_per_step();
		$first = $this->export_step();

		$download = $this->download(
			add_query_arg(
				array(
					'nonce'     => wp_create_nonce( ProductExportController::DOWNLOAD_NONCE ),
					'export_id' => $first['data']['export_id'],
				),
				admin_url( 'admin-ajax.php' )
			)
		);

		$this->assertSame( 'Invalid export file.', $download['refused'] );
		$this->assertSame( '', $download['output'] );
		$this->assertFileExists( $this->export_files()[0], 'The export goes on.' );
	}

	public function test_a_new_export_removes_the_files_of_the_one_it_replaces() {
		$this->export_step();
		$replaced = $this->export_files();
		$this->assertFileExists( $replaced[0] );
		$this->assertFileExists( $replaced[1] );

		$this->assertTrue( $this->export_step()['success'] );

		$this->assertFileDoesNotExist( $replaced[0] );
		$this->assertFileDoesNotExist( $replaced[1] );
		$this->assertFileExists( $this->export_files()[0] );
	}

	public function test_an_export_expires_after_an_hour() {
		$url = $this->export_step()['data']['url'];
		$this->change_stored_export( array( 'created' => time() - HOUR_IN_SECONDS + MINUTE_IN_SECONDS ) );
		$this->assertStringContainsString( 'Blue Mug', $this->download( $url )['output'], 'Within the hour it downloads.' );

		$url   = $this->export_step()['data']['url'];
		$files = $this->export_files();
		$this->change_stored_export( array( 'created' => time() - HOUR_IN_SECONDS - MINUTE_IN_SECONDS ) );

		$download = $this->download( $url );
		$this->assertSame( 'Invalid export file.', $download['refused'] );
		$this->assertSame( '', $download['output'] );
		$this->assertFileDoesNotExist( $files[0] );
		$this->assertFileDoesNotExist( $files[1] );
		$this->assertSame( '', $this->stored_export() );
	}

	public function test_a_stored_file_name_that_is_not_an_export_of_this_user_is_never_sent_or_deleted() {
		$uploads = trailingslashit( wp_upload_dir()['basedir'] );
		$names   = array(
			'storesuite-decoy-upload.csv',
			'storesuite-product-export-' . ( get_current_user_id() + 1 ) . '-abcdefghijklmnopqrstuvwx.csv',
			'storesuite-product-export-' . get_current_user_id() . '-decoy_upload.csv',
		);

		foreach ( $names as $name ) {
			file_put_contents( $uploads . $name, 'KEEP-INTACT' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->files[] = $uploads . $name;

			$url = $this->export_step()['data']['url'];
			$this->change_stored_export( array( 'filename' => $name ) );

			$download = $this->download( $url );
			$this->assertSame( 'Invalid export file.', $download['refused'], $name );
			$this->assertSame( '', $download['output'], $name );

			$this->assertTrue( $this->export_step()['success'], 'A new export still starts.' );
			$this->assertFileExists( $uploads . $name );
		}
	}

	public function test_a_step_that_cannot_write_its_rows_ends_the_export() {
		$this->export_one_product_per_step();
		$first = $this->export_step();
		$file  = $this->export_files()[0];

		// The file disappears between the query and the write.
		$remove = static function ( $rows ) use ( $file ) {
			wp_delete_file( $file );
			return $rows;
		};
		add_filter( 'woocommerce_product_export_rows', $remove );
		$second = $this->export_step(
			array(
				'step'      => 2,
				'export_id' => $first['data']['export_id'],
			)
		);
		remove_filter( 'woocommerce_product_export_rows', $remove );

		$this->assertFalse( $second['success'] );
		$this->assertSame( 'Unable to finish this export. Please try again.', $second['data']['error'] );
		$this->assertSame( '', $this->stored_export() );
	}
}
