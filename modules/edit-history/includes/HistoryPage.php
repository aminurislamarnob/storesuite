<?php
/**
 * Edit History — the History page.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One page of the History list, or one entry on its own: the entries the
 * current user may see, turned into what the template prints.
 */
class HistoryPage {

	const PER_PAGE = 20;

	/**
	 * Changes the list prints per entry. A bulk edit can make hundreds, which
	 * the entry shown on its own prints in full.
	 */
	const CHANGES_SHOWN = 50;

	/**
	 * The one entry to show, 0 for the list.
	 *
	 * @var int
	 */
	public $entry_id;

	/**
	 * Object types whose entries the current user may see.
	 *
	 * @var string[]
	 */
	private $object_types;

	/**
	 * Entries the user may see, on all pages.
	 *
	 * @var int
	 */
	public $total_items;

	/**
	 * Number of pages.
	 *
	 * @var int
	 */
	public $total_pages;

	/**
	 * The page shown: the one asked for, or the last when there are fewer.
	 *
	 * @var int
	 */
	public $current_page;

	/**
	 * @param int $page     Requested page number.
	 * @param int $entry_id The one entry to show, 0 for the list.
	 */
	public function __construct( $page, $entry_id = 0 ) {
		$this->entry_id     = $entry_id;
		$this->object_types = ObjectTypes::viewable();
		$this->total_items  = EntryRepository::count( $this->object_types );
		$this->total_pages  = (int) ceil( $this->total_items / self::PER_PAGE );
		$this->current_page = max( 1, min( $page, $this->total_pages ) );
	}

	/**
	 * Whether the user may see any type of entry at all.
	 *
	 * @return bool
	 */
	public function has_viewable_types() {
		return (bool) $this->object_types;
	}

	/**
	 * The entries of this page.
	 *
	 * @return array[] Each with `id`, `object_type`, `action`, `summary`, `who`, `time` (ISO 8601), `when`, `fields`
	 *                 (names of the changed fields), `change_count`, `undone` (whether it was undone), `can_undo`
	 *                 (whether the user may undo it), `undo_note` (what to add to its confirmation), `all_url` (address with all its changes, empty when they are all
	 *                 here), and `objects`: per changed record its `name`, `url` (empty for none) and `changes`
	 *                 (`field`, `old`, `new`).
	 */
	public function rows() {
		$entries = $this->entries();

		// A large entry is read on its own, so that the page never holds all changes of several.
		$small   = wp_list_filter( $entries, array( 'is_large' => false ) );
		$changes = EntryRepository::changes_of( wp_list_pluck( $small, 'id' ) );

		$rows       = array();
		$shown      = array();
		$object_ids = array();
		foreach ( $entries as $entry ) {
			$entry_id      = (int) $entry->id;
			$entry_changes = $changes[ $entry_id ] ?? EntryRepository::changes_of_entry( $entry_id );

			$rows[ $entry_id ]  = self::row( $entry, $entry_changes );
			$shown[ $entry_id ] = $entry->is_large && ! $this->entry_id ? array_slice( $entry_changes, 0, self::CHANGES_SHOWN ) : $entry_changes;
			foreach ( $shown[ $entry_id ] as $change ) {
				$object_ids[ $change->object_type ][] = (int) $change->object_id;
			}
		}
		foreach ( $object_ids as $object_type => $ids ) {
			ObjectTypes::get( $object_type )->preload( array_unique( $ids ) );
		}

		foreach ( $entries as $entry ) {
			$rows[ (int) $entry->id ]['objects'] = self::objects( ObjectTypes::get( $entry->object_type ), $shown[ (int) $entry->id ] );
			$rows[ (int) $entry->id ]['all_url'] = $entry->is_large && ! $this->entry_id ? add_query_arg( 'entry_id', (int) $entry->id, storesuite_get_navigation_url( Module::ENDPOINT ) ) : '';
		}

		return array_values( $rows );
	}

	/**
	 * The entry rows to show, each with `is_large`: whether it made more
	 * changes than the list prints.
	 *
	 * @return object[]
	 */
	private function entries() {
		if ( $this->entry_id ) {
			$entry   = EntryRepository::find( $this->entry_id );
			$entries = $entry && in_array( $entry->object_type, $this->object_types, true ) ? array( $entry ) : array();
		} else {
			$entries = EntryRepository::query( $this->object_types, $this->current_page, self::PER_PAGE );
		}

		foreach ( $entries as $entry ) {
			$entry->is_large = (int) $entry->change_count > self::CHANGES_SHOWN;
		}

		return $entries;
	}

	/**
	 * One entry as the page prints it, without its changes.
	 *
	 * @param object   $entry   Entry row.
	 * @param object[] $changes Its change rows.
	 * @return array See rows().
	 */
	private static function row( $entry, array $changes ) {
		$tracker  = ObjectTypes::get( $entry->object_type );
		$can_undo = Undo::is_offered( $entry, $changes );
		$fields   = array();
		foreach ( array_unique( wp_list_pluck( $changes, 'field' ) ) as $field ) {
			// What follows a colon tells several fields of one kind apart.
			$kind            = strtok( $field, ':' );
			$fields[ $kind ] = $tracker->field_label( $kind );
		}

		return self::byline( $entry ) + array(
			'id'           => (int) $entry->id,
			'object_type'  => $entry->object_type,
			'action'       => self::action_label( $entry->action ),
			'summary'      => $entry->summary,
			'change_count' => (int) $entry->change_count,
			'fields'       => array_values( $fields ),
			'undone'       => null !== $entry->undone_at,
			'can_undo'     => $can_undo,
			'undo_note'    => $can_undo ? $tracker->undo_note( $changes ) : '',
		);
	}

	/**
	 * Some changes of an entry by the record they were made to.
	 *
	 * @param TrackedObject $tracker Tracker of the records' type.
	 * @param object[]      $changes Change rows.
	 * @return array[] The `objects` of rows().
	 */
	private static function objects( TrackedObject $tracker, array $changes ) {
		$objects = array();
		foreach ( $changes as $change ) {
			$object_id = (int) $change->object_id;
			if ( ! isset( $objects[ $object_id ] ) ) {
				$objects[ $object_id ] = array(
					'name'    => $tracker->name( $object_id ),
					'url'     => $tracker->url( $object_id ),
					'changes' => array(),
				);
			}

			$objects[ $object_id ]['changes'][] = self::values( $tracker, $change );
		}

		return array_values( $objects );
	}

	/**
	 * What one change did, as the dashboard shows it.
	 *
	 * @param TrackedObject $tracker Tracker of the record's type.
	 * @param object        $change  Change row.
	 * @return array{field:string,old:string,new:string}
	 */
	public static function values( TrackedObject $tracker, $change ) {
		return array(
			'field' => $tracker->field_label( $change->field ),
			'old'   => $tracker->format_value( $change->field, $change->old_value ),
			'new'   => $tracker->format_value( $change->field, $change->new_value ),
		);
	}

	/**
	 * Who made an edit, and when.
	 *
	 * @param object $entry Row with the entry's `user_id` and `created_at`.
	 * @return array{who:string,time:string,when:string}
	 */
	public static function byline( $entry ) {
		$user      = get_userdata( (int) $entry->user_id );
		$timestamp = strtotime( $entry->created_at . ' UTC' );

		return array(
			'who'  => $user ? $user->display_name : __( 'Unknown user', 'storesuite' ),
			'time' => gmdate( 'c', $timestamp ),
			'when' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ),
		);
	}

	/**
	 * A kind of edit by name.
	 *
	 * @param string $action Kind of edit.
	 * @return string
	 */
	private static function action_label( $action ) {
		$labels = array(
			'inline_edit'        => __( 'Inline edit', 'storesuite' ),
			'bulk_edit'          => __( 'Bulk edit', 'storesuite' ),
			'bulk_status_change' => __( 'Bulk status change', 'storesuite' ),
			Undo::ACTION         => __( 'Undo', 'storesuite' ),
		);

		return $labels[ $action ] ?? $action;
	}
}
