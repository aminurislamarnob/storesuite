<?php

namespace PluginizeLab\StoreSuite\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The temporary CSV file of an export a user started and has not downloaded yet.
 *
 * Each exporter gets its own instance, with its own file-name prefix and its own
 * user meta key. The file name is chosen here, never taken from a request, and
 * stored on the user who started the export; later batches and the download name
 * the export by its opaque ID only.
 */
class PendingExport {

	/**
	 * Seconds after its start in which an export can be continued and downloaded.
	 */
	const LIFETIME = HOUR_IN_SECONDS;

	/**
	 * What follows the CSV file's name in that of a list of the records to export,
	 * for an exporter that looks them up once for all batches.
	 */
	const IDS_ENDING = '.ids';

	/**
	 * Start of every temporary file name, e.g. `storesuite-product-export`.
	 *
	 * @var string
	 */
	private $file_prefix;

	/**
	 * User meta key holding the user's export.
	 *
	 * @var string
	 */
	private $meta_key;

	/**
	 * The constructor.
	 *
	 * @param string $file_prefix Start of the temporary file names, without a trailing dash.
	 * @param string $meta_key    User meta key holding a user's export.
	 */
	public function __construct( $file_prefix, $meta_key ) {
		$this->file_prefix = $file_prefix;
		$this->meta_key    = $meta_key;
	}

	/**
	 * Start an export for a user. It replaces the user's previous one.
	 *
	 * @param int $user_id User ID.
	 * @return array{id:string,filename:string,created:int,ready:bool} The new export.
	 */
	public function start( $user_id ) {
		$this->discard( $user_id, get_user_meta( $user_id, $this->meta_key, true ) );

		$export = array(
			'id'       => wp_generate_password( 24, false, false ),
			'filename' => sprintf( '%s-%d-%s.csv', $this->file_prefix, $user_id, wp_generate_password( 24, false, false ) ),
			'created'  => time(),
			'ready'    => false,
		);
		update_user_meta( $user_id, $this->meta_key, $export );

		return $export;
	}

	/**
	 * Find the export a user is still writing, for its next batch.
	 *
	 * @param int    $user_id   User ID.
	 * @param string $export_id Export ID from the request.
	 * @return array The export, or an empty array.
	 */
	public function resume( $user_id, $export_id ) {
		return $this->resolve( $user_id, $export_id, false );
	}

	/**
	 * Mark an export as fully written, so it can be downloaded.
	 *
	 * @param int   $user_id User ID.
	 * @param array $export  The export, as returned by start() or resume().
	 * @return bool False when the export is no longer the user's current one.
	 */
	public function finish( $user_id, $export ) {
		$ready          = $export;
		$ready['ready'] = true;

		return (bool) update_user_meta( $user_id, $this->meta_key, $ready, $export );
	}

	/**
	 * Take a finished export for download. It can be taken once.
	 *
	 * @param int    $user_id   User ID.
	 * @param string $export_id Export ID from the request.
	 * @return array The export, or an empty array.
	 */
	public function claim( $user_id, $export_id ) {
		$export = $this->resolve( $user_id, $export_id, true );
		if ( ! $export || ! delete_user_meta( $user_id, $this->meta_key, $export ) ) {
			return array();
		}

		return $export;
	}

	/**
	 * Drop an export and delete its temporary files.
	 *
	 * @param int   $user_id User ID.
	 * @param mixed $export  The export, as stored on the user.
	 * @return void
	 */
	public function discard( $user_id, $export ) {
		if ( ! is_array( $export ) || ! delete_user_meta( $user_id, $this->meta_key, $export ) ) {
			return;
		}

		$path = $this->file_path( $user_id, $export );
		if ( '' === $path ) {
			return;
		}

		foreach ( array( $path, $path . '.headers', $path . self::IDS_ENDING ) as $file ) {
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Find the user's export named by an export ID.
	 *
	 * @param int    $user_id       User ID.
	 * @param string $export_id     Export ID from the request.
	 * @param bool   $require_ready Whether the export must be fully written.
	 * @return array The export, or an empty array.
	 */
	private function resolve( $user_id, $export_id, $require_ready ) {
		$export = get_user_meta( $user_id, $this->meta_key, true );
		if ( ! is_array( $export ) || '' === $export_id || $export_id !== ( $export['id'] ?? '' ) || $require_ready !== ( $export['ready'] ?? null ) ) {
			return array();
		}

		if ( empty( $export['created'] ) || ( time() - $export['created'] ) > self::LIFETIME ) {
			$this->discard( $user_id, $export );
			return array();
		}

		$path = $this->file_path( $user_id, $export );

		return '' !== $path && file_exists( $path ) ? $export : array();
	}

	/**
	 * Path of an export's CSV file, if its stored name is one this exporter chose for this user.
	 *
	 * @param int   $user_id User ID.
	 * @param array $export  The export, as stored on the user.
	 * @return string Path, or an empty string.
	 */
	private function file_path( $user_id, $export ) {
		$filename = $export['filename'] ?? '';
		$expected = '/^' . preg_quote( $this->file_prefix . '-' . $user_id . '-', '/' ) . '[A-Za-z0-9]+\.csv$/D';

		return is_string( $filename ) && preg_match( $expected, $filename ) ? trailingslashit( wp_upload_dir()['basedir'] ) . $filename : '';
	}
}
