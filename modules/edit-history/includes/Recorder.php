<?php
/**
 * Edit History — records dashboard edits.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Listens to the pair of events core fires around an edit on a dashboard
 * list, and records the tracked fields that differ between the two.
 */
class Recorder {

	/**
	 * Longest record name a summary holds, so the summary fits its column.
	 */
	const SUMMARY_NAME_LENGTH = 200;

	/**
	 * Snapshots taken before the edits now being written.
	 *
	 * @var array<string,array<string,array<int,array<string,string>>>> Kind of edit => object type => record ID => field key => value.
	 */
	private $before = array();

	/**
	 * @return void
	 */
	public function register() {
		add_action( 'storesuite_before_dashboard_edit', array( $this, 'before_edit' ), 10, 3 );
		add_action( 'storesuite_after_dashboard_edit', array( $this, 'after_edit' ), 10, 2 );
	}

	/**
	 * Keep the records as they are before the edit.
	 *
	 * @param string $action      Kind of edit.
	 * @param string $object_type Type of the records.
	 * @param int[]  $object_ids  Record IDs.
	 * @return void
	 */
	public function before_edit( $action, $object_type, $object_ids ) {
		$tracker = ObjectTypes::get( $object_type );
		if ( ! $tracker ) {
			return;
		}

		$this->before[ $action ][ $object_type ] = self::snapshots( $tracker, $object_ids );
	}

	/**
	 * Record what the edit changed. Nothing is recorded when it changed no
	 * tracked field.
	 *
	 * @param string $action      Kind of edit.
	 * @param string $object_type Type of the records.
	 * @return void
	 */
	public function after_edit( $action, $object_type ) {
		$tracker = ObjectTypes::get( $object_type );
		$before  = $this->before[ $action ][ $object_type ] ?? null;
		unset( $this->before[ $action ][ $object_type ] );
		if ( ! $tracker || null === $before ) {
			return;
		}

		$changes = self::differences( $tracker, $before, self::snapshots( $tracker, array_keys( $before ) ) );
		if ( $changes ) {
			EntryRepository::record( $action, $object_type, self::summary( $tracker, $changes ), $changes );
		}
	}

	/**
	 * Read the tracked fields of some records.
	 *
	 * @param TrackedObject $tracker    Tracker of the records' type.
	 * @param int[]         $object_ids Record IDs.
	 * @return array<int,array<string,string>> Record ID => field key => value, without the records that do not exist.
	 */
	private static function snapshots( TrackedObject $tracker, array $object_ids ) {
		$snapshots = array();
		foreach ( $object_ids as $object_id ) {
			$snapshots[ (int) $object_id ] = $tracker->snapshot( (int) $object_id );
		}

		return array_filter( $snapshots );
	}

	/**
	 * The fields that differ between two sets of snapshots.
	 *
	 * @param TrackedObject $tracker Tracker of the records' type.
	 * @param array         $before  Record ID => field key => value.
	 * @param array         $after   The same records after the edit; one that is gone is left out.
	 * @return array[] Changes, as EntryRepository::record() takes them.
	 */
	public static function differences( TrackedObject $tracker, array $before, array $after ) {
		$changes = array();
		foreach ( $after as $object_id => $fields ) {
			foreach ( $fields as $field => $new_value ) {
				$old_value = $before[ $object_id ][ $field ] ?? '';
				if ( $tracker->is_change( $field, $old_value, $new_value ) ) {
					$changes[] = compact( 'object_id', 'field', 'old_value', 'new_value' );
				}
			}
		}

		return $changes;
	}

	/**
	 * Name the records an edit changed: the first by name, the rest by count.
	 *
	 * @param TrackedObject $tracker Tracker of the records' type.
	 * @param array[]       $changes Changes of the edit.
	 * @return string
	 */
	public static function summary( TrackedObject $tracker, array $changes ) {
		$object_ids = array_unique( wp_list_pluck( $changes, 'object_id' ) );
		$others     = count( $object_ids ) - 1;
		$name       = mb_substr( $tracker->name( $object_ids[0] ), 0, self::SUMMARY_NAME_LENGTH );

		if ( ! $others ) {
			return $name;
		}

		/* translators: 1: name of a product or other record, 2: number of other records */
		return sprintf( __( '%1$s and %2$s more', 'storesuite' ), $name, number_format_i18n( $others ) );
	}
}
