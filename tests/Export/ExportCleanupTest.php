<?php
/**
 * Export clean-up tests: the job that removes the CSV files of exports nobody
 * downloaded.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Export;

use PluginizeLab\StoreSuite\Export\ExportCleanup;
use PluginizeLab\StoreSuite\Export\PendingExport;
use PluginizeLab\StoreSuite\Order\OrderExportController;
use PluginizeLab\StoreSuite\Product\ProductExportController;
use WP_UnitTestCase;

/**
 * Runs the scheduled job the way WP-Cron does.
 */
class ExportCleanupTest extends WP_UnitTestCase {

	/**
	 * Files the tests wrote, removed again afterwards.
	 *
	 * @var string[]
	 */
	private $written = array();

	/**
	 * Take the job off the schedule; each test says how it got there.
	 */
	public function set_up() {
		parent::set_up();
		wp_clear_scheduled_hook( ExportCleanup::HOOK );
	}

	/**
	 * Remove the files and the job.
	 */
	public function tear_down() {
		array_map( 'wp_delete_file', array_filter( $this->written, 'file_exists' ) );
		$this->written = array();
		wp_clear_scheduled_hook( ExportCleanup::HOOK );
		parent::tear_down();
	}

	/**
	 * Write a file to the uploads folder.
	 *
	 * @param string $name File name.
	 * @param int    $age  Seconds since it was last written.
	 * @return string Path.
	 */
	private function write_file( $name, $age ) {
		$path = trailingslashit( wp_upload_dir()['basedir'] ) . $name;
		file_put_contents( $path, 'Order ID,Billing phone' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		touch( $path, time() - $age ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch
		$this->written[] = $path;

		return $path;
	}

	/**
	 * Start an export for a user and write its files.
	 *
	 * @param PendingExport $exports Exporter.
	 * @param int           $user_id User ID.
	 * @param int           $age     Seconds since the files were last written.
	 * @return string[] Paths of the CSV file and the two files that go with it.
	 */
	private function start_export( PendingExport $exports, $user_id, $age ) {
		$filename = $exports->start( $user_id )['filename'];

		return array(
			$this->write_file( $filename, $age ),
			$this->write_file( $filename . '.headers', $age ),
			$this->write_file( $filename . '.ids', $age ),
		);
	}

	public function test_abandoned_order_and_product_exports_are_removed_whoever_started_them() {
		$orders   = new PendingExport( 'storesuite-order-export', OrderExportController::PENDING_EXPORT_META );
		$products = new PendingExport( 'storesuite-product-export', ProductExportController::PENDING_EXPORT_META );
		$deleted  = self::factory()->user->create();
		$files    = array_merge(
			$this->start_export( $orders, self::factory()->user->create(), HOUR_IN_SECONDS + MINUTE_IN_SECONDS ),
			$this->start_export( $products, self::factory()->user->create(), HOUR_IN_SECONDS + MINUTE_IN_SECONDS ),
			$this->start_export( $orders, $deleted, 30 * DAY_IN_SECONDS )
		);
		// With the user goes the only record of the file's name.
		wp_delete_user( $deleted );

		do_action( ExportCleanup::HOOK );

		foreach ( $files as $file ) {
			$this->assertFileDoesNotExist( $file );
		}
	}

	public function test_an_export_that_can_still_go_on_or_be_downloaded_keeps_its_files() {
		$exports = new PendingExport( 'storesuite-order-export', OrderExportController::PENDING_EXPORT_META );
		$user_id = self::factory()->user->create();
		$files   = $this->start_export( $exports, $user_id, HOUR_IN_SECONDS - MINUTE_IN_SECONDS );

		do_action( ExportCleanup::HOOK );

		foreach ( $files as $file ) {
			$this->assertFileExists( $file );
		}
	}

	public function test_a_file_storesuite_did_not_write_is_kept() {
		$random = 'abcdefghijklmnopqrstuvwx';
		$files  = array();
		foreach (
			array(
				'storesuite-order-export-2026-12-16.csv',
				'storesuite-product-export-2026-12-16.csv',
				"storesuite-order-export-5-{$random}.txt",
				"storesuite-order-export-5-{$random}.csv.bak",
				"storesuite-order-export-{$random}.csv",
				"my-storesuite-order-export-5-{$random}.csv",
				'storesuite-order-export-5-notes.csv',
				'orders.csv',
			) as $name
		) {
			$files[] = $this->write_file( $name, YEAR_IN_SECONDS );
		}

		do_action( ExportCleanup::HOOK );

		foreach ( $files as $file ) {
			$this->assertFileExists( $file );
		}
	}

	public function test_the_job_is_scheduled_without_activating_the_plugin_again() {
		global $wpdb;
		$this->assertFalse( wp_next_scheduled( ExportCleanup::HOOK ) );

		new ExportCleanup();
		$scheduled = wp_next_scheduled( ExportCleanup::HOOK );
		$this->assertIsInt( $scheduled );

		$queries = $wpdb->num_queries;
		new ExportCleanup();
		$this->assertSame( $scheduled, wp_next_scheduled( ExportCleanup::HOOK ), 'It is scheduled once.' );
		$this->assertSame( $queries, $wpdb->num_queries, 'A request that finds it scheduled asks the database nothing.' );
	}

	public function test_a_running_plugin_listens_for_the_job() {
		$this->assertNotNull( pluginizelab_storesuite()->storesuite_export_cleanup );
		$this->assertNotFalse( has_action( ExportCleanup::HOOK ) );
	}
}
