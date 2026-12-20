<?php

namespace PluginizeLab\StoreSuite\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Removes the temporary CSV files of exports nobody downloaded.
 *
 * A PendingExport deletes its file only when the same user exports again, and
 * the file of an order export holds customers' contact details.
 */
class ExportCleanup {

	/**
	 * WP-Cron hook of the hourly job.
	 */
	const HOOK = 'storesuite_export_cleanup';

	/**
	 * Names PendingExport gives the files: `{exporter}-{user ID}-{24 random characters}`.
	 * A downloaded export is named by its date, so a copy of it is never taken for one.
	 */
	const FILE_NAME = '/^storesuite-(product|order)-export-\d+-[A-Za-z0-9]{24}\.csv(\.headers|\.ids)?$/D';

	/**
	 * Listen for the job, and schedule it when it is missing, as it is after an update.
	 * WP-Cron's schedule is loaded with WordPress, so looking takes no query.
	 */
	public function __construct() {
		add_action( self::HOOK, array( $this, 'delete_expired_files' ) );

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	/**
	 * Delete the files of exports that can no longer be continued or downloaded.
	 *
	 * An export writes its file after it has started, so a file older than an
	 * export's lifetime belongs to one that has expired.
	 *
	 * @return void
	 */
	public function delete_expired_files() {
		self::delete_files( time() - PendingExport::LIFETIME );
	}

	/**
	 * Delete export files, whoever started the export. Works without the rest of the plugin.
	 *
	 * @param int $written_before Timestamp; a file written then or later is kept. Default: delete them all.
	 * @return void
	 */
	public static function delete_files( $written_before = PHP_INT_MAX ) {
		$folder = wp_upload_dir()['basedir'];
		$names  = is_dir( $folder ) ? preg_grep( self::FILE_NAME, (array) scandir( $folder ) ) : array();

		foreach ( $names as $name ) {
			$path = trailingslashit( $folder ) . $name;
			if ( filemtime( $path ) < $written_before ) {
				wp_delete_file( $path );
			}
		}
	}
}
