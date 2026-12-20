<?php
/**
 * Pending export tests: the temporary CSV file every dashboard exporter writes
 * to, bound to the user who started the export.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Export;

use PluginizeLab\StoreSuite\Export\PendingExport;
use WP_UnitTestCase;

/**
 * Tests for PluginizeLab\StoreSuite\Export\PendingExport, driven as an exporter
 * other than the product export would: with its own file-name prefix and its own
 * per-user storage key.
 */
class PendingExportTest extends WP_UnitTestCase {

	const PREFIX   = 'storesuite-sample-export';
	const META_KEY = '_storesuite_pending_sample_export';

	/**
	 * Files the tests wrote, removed again afterwards.
	 *
	 * @var string[]
	 */
	private $written = array();

	/**
	 * Remove the files a test left in the uploads folder.
	 */
	public function tear_down() {
		foreach ( $this->written as $path ) {
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
			}
		}
		$this->written = array();
		parent::tear_down();
	}

	/**
	 * Write the temporary files a batch exporter leaves for an export.
	 *
	 * @param array $export Export returned by the store.
	 * @return string Path of the CSV file.
	 */
	private function write_files( array $export ) {
		$path = trailingslashit( wp_upload_dir()['basedir'] ) . $export['filename'];
		foreach ( array( $path, $path . '.headers' ) as $file ) {
			file_put_contents( $file, 'ID,Name' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->written[] = $file;
		}

		return $path;
	}

	public function test_a_started_export_is_resumed_only_by_its_user_with_its_id() {
		$exports = new PendingExport( self::PREFIX, self::META_KEY );
		$user_id = self::factory()->user->create();
		$other   = self::factory()->user->create();

		$export = $exports->start( $user_id );
		$this->write_files( $export );

		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9]{24}$/', $export['id'] );
		$this->assertMatchesRegularExpression(
			'/^storesuite-sample-export-' . $user_id . '-[A-Za-z0-9]{24}\.csv$/',
			$export['filename'],
			'The file name is chosen by the server: prefix, user and a random part.'
		);
		$this->assertStringNotContainsString( $export['id'], $export['filename'], 'The export ID does not reveal the file name.' );

		$this->assertSame( $export, $exports->resume( $user_id, $export['id'] ) );
		$this->assertSame( array(), $exports->resume( $other, $export['id'] ), 'Another user cannot continue this export.' );
		$this->assertSame( array(), $exports->resume( $user_id, 'not-the-export-id' ) );
		$this->assertSame( array(), $exports->resume( $user_id, '' ), 'The export ID is required.' );
	}

	public function test_a_finished_export_is_claimed_once_by_its_user_with_its_id() {
		$exports = new PendingExport( self::PREFIX, self::META_KEY );
		$user_id = self::factory()->user->create();
		$other   = self::factory()->user->create();

		$export = $exports->start( $user_id );
		$this->write_files( $export );

		$this->assertSame( array(), $exports->claim( $user_id, $export['id'] ), 'An export still being written cannot be downloaded.' );

		$this->assertTrue( $exports->finish( $user_id, $export ) );

		$this->assertSame( array(), $exports->resume( $user_id, $export['id'] ), 'A finished export takes no further batch.' );
		$this->assertSame( array(), $exports->claim( $other, $export['id'] ), 'Another user cannot download this export.' );
		$this->assertSame( array(), $exports->claim( $user_id, 'not-the-export-id' ) );
		$this->assertSame( array(), $exports->claim( $user_id, '' ), 'The export ID is required.' );

		$claimed = $exports->claim( $user_id, $export['id'] );
		$this->assertSame( $export['filename'], $claimed['filename'] ?? '' );
		$this->assertSame( array(), $exports->claim( $user_id, $export['id'] ), 'An export is downloaded once.' );
	}

	public function test_a_new_export_replaces_the_previous_one_and_removes_its_files() {
		$exports = new PendingExport( self::PREFIX, self::META_KEY );
		$user_id = self::factory()->user->create();

		$first      = $exports->start( $user_id );
		$first_path = $this->write_files( $first );
		$exports->finish( $user_id, $first );

		$second      = $exports->start( $user_id );
		$second_path = $this->write_files( $second );

		$this->assertNotSame( $first['id'], $second['id'] );
		$this->assertNotSame( $first['filename'], $second['filename'] );
		$this->assertFileDoesNotExist( $first_path );
		$this->assertFileDoesNotExist( $first_path . '.headers' );
		$this->assertSame( array(), $exports->claim( $user_id, $first['id'] ), 'An older export ID cannot take the current export.' );
		$this->assertFalse( $exports->finish( $user_id, $first ), 'A replaced export cannot be finished.' );

		$this->assertSame( $second, $exports->resume( $user_id, $second['id'] ) );
		$this->assertFileExists( $second_path );
	}

	public function test_a_discarded_export_is_gone_with_its_files() {
		$exports = new PendingExport( self::PREFIX, self::META_KEY );
		$user_id = self::factory()->user->create();

		$export = $exports->start( $user_id );
		$path   = $this->write_files( $export );
		$exports->discard( $user_id, $export );

		$this->assertFileDoesNotExist( $path );
		$this->assertFileDoesNotExist( $path . '.headers' );
		$this->assertSame( array(), $exports->resume( $user_id, $export['id'] ) );
	}

	public function test_an_export_expires_after_an_hour() {
		$exports = new PendingExport( self::PREFIX, self::META_KEY );
		$user_id = self::factory()->user->create();

		$export = $exports->start( $user_id );
		$path   = $this->write_files( $export );
		$recent = array( 'created' => time() - HOUR_IN_SECONDS + MINUTE_IN_SECONDS ) + $export;
		update_user_meta( $user_id, self::META_KEY, $recent );
		$this->assertSame( $export['id'], $exports->resume( $user_id, $export['id'] )['id'] ?? '' );

		update_user_meta( $user_id, self::META_KEY, array( 'created' => time() - HOUR_IN_SECONDS - MINUTE_IN_SECONDS ) + $export );
		$this->assertSame( array(), $exports->resume( $user_id, $export['id'] ) );
		$this->assertFileDoesNotExist( $path );
		$this->assertFileDoesNotExist( $path . '.headers' );
		$this->assertSame( '', get_user_meta( $user_id, self::META_KEY, true ) );
	}

	public function test_a_stored_file_name_the_exporter_did_not_choose_is_never_used_or_deleted() {
		$exports = new PendingExport( self::PREFIX, self::META_KEY );
		$user_id = self::factory()->user->create();
		$random  = 'abcdefghijklmnopqrstuvwx';

		foreach (
			array(
				'another exporter' => "storesuite-other-export-{$user_id}-{$random}.csv",
				'another user'     => 'storesuite-sample-export-' . ( $user_id + 1 ) . "-{$random}.csv",
				'another file'     => 'storesuite-sample-upload.csv',
				'a renamed export' => "storesuite-sample-export-{$user_id}-my_copy.csv",
			) as $whose => $filename
		) {
			$export = array( 'filename' => $filename ) + $exports->start( $user_id );
			$path   = $this->write_files( $export );
			update_user_meta( $user_id, self::META_KEY, $export );

			$this->assertSame( array(), $exports->resume( $user_id, $export['id'] ), $whose );
			$exports->discard( $user_id, $export );
			$this->assertFileExists( $path, $whose );
		}
	}

	public function test_two_exporters_keep_a_user_s_exports_apart() {
		$samples = new PendingExport( self::PREFIX, self::META_KEY );
		$others  = new PendingExport( 'storesuite-other-export', '_storesuite_pending_other_export' );
		$user_id = self::factory()->user->create();

		$sample      = $samples->start( $user_id );
		$sample_path = $this->write_files( $sample );
		$other       = $others->start( $user_id );
		$this->write_files( $other );

		$this->assertFileExists( $sample_path, 'An export replaces only one of the same exporter.' );
		$this->assertSame( $sample, $samples->resume( $user_id, $sample['id'] ) );
		$this->assertSame( $other, $others->resume( $user_id, $other['id'] ) );
		$this->assertSame( array(), $others->resume( $user_id, $sample['id'] ), 'An export ID is good for its own exporter only.' );
	}
}
