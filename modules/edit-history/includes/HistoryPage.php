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
 * One page of the History list: the entries the current user may see, turned
 * into what the template prints.
 */
class HistoryPage {

	const PER_PAGE = 20;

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
	 * @param int $page Requested page number.
	 */
	public function __construct( $page ) {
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
	 * @return array[] Each with `id`, `object_type`, `action`, `summary`, `who`, `time` (ISO 8601), `when`, `fields` (names of the
	 *                 changed fields), `change_count`, `undone` (whether it was undone), `can_undo` (whether the user may
	 *                 undo it), and `objects`: per changed record its `name`, `url` (empty for none) and `changes`
	 *                 (`field`, `old`, `new`).
	 */
	public function rows() {
		$entries = EntryRepository::query( $this->object_types, $this->current_page, self::PER_PAGE );
		$changes = EntryRepository::changes_of( wp_list_pluck( $entries, 'id' ) );

		$object_ids = array();
		foreach ( array_merge( ...array_values( $changes ) ) as $change ) {
			$object_ids[ $change->object_type ][] = (int) $change->object_id;
		}
		foreach ( $object_ids as $object_type => $ids ) {
			ObjectTypes::get( $object_type )->preload( array_unique( $ids ) );
		}

		$rows = array();
		foreach ( $entries as $entry ) {
			$rows[] = self::row( $entry, $changes[ (int) $entry->id ] ?? array() );
		}

		return $rows;
	}

	/**
	 * One entry as the page prints it.
	 *
	 * @param object   $entry   Entry row.
	 * @param object[] $changes Its change rows.
	 * @return array See rows().
	 */
	private static function row( $entry, array $changes ) {
		$tracker = ObjectTypes::get( $entry->object_type );
		$objects = array();
		$fields  = array();

		foreach ( $changes as $change ) {
			$object_id = (int) $change->object_id;
			if ( ! isset( $objects[ $object_id ] ) ) {
				$objects[ $object_id ] = array(
					'name'    => $tracker->name( $object_id ),
					'url'     => $tracker->url( $object_id ),
					'changes' => array(),
				);
			}

			$values                             = self::values( $tracker, $change );
			$fields[ $change->field ]           = $values['field'];
			$objects[ $object_id ]['changes'][] = $values;
		}

		return self::byline( $entry ) + array(
			'id'           => (int) $entry->id,
			'object_type'  => $entry->object_type,
			'action'       => self::action_label( $entry->action ),
			'summary'      => $entry->summary,
			'change_count' => (int) $entry->change_count,
			'fields'       => array_values( $fields ),
			'undone'       => null !== $entry->undone_at,
			'can_undo'     => Undo::is_offered( $entry, $changes ),
			'objects'      => array_values( $objects ),
		);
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
			'bulk_status_change' => __( 'Bulk status change', 'storesuite' ),
			Undo::ACTION         => __( 'Undo', 'storesuite' ),
		);

		return $labels[ $action ] ?? $action;
	}
}
