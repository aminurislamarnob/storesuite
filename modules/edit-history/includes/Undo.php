<?php
/**
 * Edit History — takes a recorded edit back.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Puts the fields an entry changed back to their old values, and records that
 * as an entry of its own.
 */
class Undo {

	/**
	 * The kind of edit an undo is recorded as.
	 */
	const ACTION = 'undo';

	/**
	 * Whether the current user may undo an entry: they hold what the reverse
	 * changes take by hand, and see the entry on the History page or made it.
	 *
	 * @param object   $entry   Entry row.
	 * @param object[] $changes Its change rows.
	 * @return bool
	 */
	public static function is_allowed( $entry, array $changes ) {
		$tracker = ObjectTypes::get( $entry->object_type );
		if ( ! $tracker || ! $tracker->can_restore( $changes ) ) {
			return false;
		}

		return storesuite_current_user_can( Module::AREA ) || (int) $entry->user_id === get_current_user_id();
	}

	/**
	 * Whether to offer the current user to undo an entry: they may, and it is
	 * not undone yet.
	 *
	 * @param object   $entry   Entry row.
	 * @param object[] $changes Its change rows.
	 * @return bool
	 */
	public static function is_offered( $entry, array $changes ) {
		return null === $entry->undone_at && self::is_allowed( $entry, $changes );
	}

	/**
	 * Undo an entry: each change whose field still holds the value the entry
	 * wrote goes back to its old value, the others are skipped.
	 *
	 * The entry is marked undone before anything is written, so two requests
	 * cannot undo it both. It can be tried again when nothing was put back.
	 *
	 * @param object   $entry   Entry row.
	 * @param object[] $changes Its change rows.
	 * @return array{reverted:int,skipped:int}|\WP_Error Numbers of changes; an error when the entry is undone already.
	 */
	public static function run( $entry, array $changes ) {
		$entry_id = (int) $entry->id;
		if ( ! EntryRepository::mark_undone( $entry_id ) ) {
			return new \WP_Error( 'storesuite_edit_already_undone', __( 'This edit was already undone.', 'storesuite' ) );
		}

		$tracker  = ObjectTypes::get( $entry->object_type );
		$before   = array();
		$after    = array();
		$reverted = 0;

		foreach ( self::by_record( $changes ) as $object_id => $record_changes ) {
			$current = $tracker->snapshot( $object_id );
			$values  = self::unchanged_since( $record_changes, (array) $current );
			if ( ! $values ) {
				continue;
			}

			try {
				$tracker->restore( $object_id, $values );
			} catch ( \Throwable $e ) {
				// The other records can still be put back.
				storesuite_log( sprintf( 'Undo of edit %1$d failed on %2$s %3$d: %4$s', $entry_id, $entry->object_type, $object_id, $e->getMessage() ), 'error' );
			}

			$before[ $object_id ] = $current;
			$after[ $object_id ]  = $tracker->snapshot( $object_id );
			$reverted            += count( array_intersect_assoc( $values, $after[ $object_id ] ) );
		}

		$written = Recorder::differences( $before, $after );
		if ( $written ) {
			self::record( $entry, $tracker, $written );
		} else {
			EntryRepository::clear_undone( $entry_id );
		}

		return array(
			'reverted' => $reverted,
			'skipped'  => count( $changes ) - $reverted,
		);
	}

	/**
	 * The old values of the fields that still hold what the entry wrote.
	 *
	 * @param object[]             $changes Change rows of one record.
	 * @param array<string,string> $current The record's fields now, empty when it is gone.
	 * @return array<string,string> Field key => old value.
	 */
	private static function unchanged_since( array $changes, array $current ) {
		$values = array();
		foreach ( $changes as $change ) {
			if ( isset( $current[ $change->field ] ) && $current[ $change->field ] === $change->new_value ) {
				$values[ $change->field ] = $change->old_value;
			}
		}

		return $values;
	}

	/**
	 * Record what an undo wrote as an entry of its own, and announce it.
	 *
	 * @param object        $entry   The entry undone.
	 * @param TrackedObject $tracker Tracker of the records' type.
	 * @param array[]       $written Changes the undo made.
	 * @return void
	 */
	private static function record( $entry, TrackedObject $tracker, array $written ) {
		$summary = Recorder::summary( $tracker, $written );
		$undo_id = EntryRepository::record( self::ACTION, $entry->object_type, $summary, $written, (int) $entry->id );

		/**
		 * Fires after an edit was undone from the dashboard.
		 *
		 * @param int    $entry_id    The entry that was undone.
		 * @param int    $undo_id     The entry the undo is recorded as, 0 when it could not be stored.
		 * @param string $object_type Type of the records, e.g. `product`.
		 * @param int[]  $object_ids  IDs of the records the undo changed.
		 * @param string $summary     The records by name, as on the History page.
		 */
		do_action( 'storesuite_edit_undone', (int) $entry->id, $undo_id, $entry->object_type, array_values( array_unique( wp_list_pluck( $written, 'object_id' ) ) ), $summary );
	}

	/**
	 * Group changes by the record they were made to.
	 *
	 * @param object[] $changes Change rows.
	 * @return array<int,object[]> Record ID => its change rows.
	 */
	private static function by_record( array $changes ) {
		$records = array();
		foreach ( $changes as $change ) {
			$records[ (int) $change->object_id ][] = $change;
		}

		return $records;
	}
}
