<?php
/**
 * Edit History — the types of record whose edits are recorded.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps the object type named by the dashboard edit events to its tracker.
 */
class ObjectTypes {

	/**
	 * Every tracked type.
	 *
	 * @return array<string,TrackedObject> Object type => tracker.
	 */
	public static function all() {
		return array(
			'product' => new ProductFields(),
			'order'   => new OrderStatus(),
		);
	}

	/**
	 * The tracker of one type.
	 *
	 * @param string $object_type Object type.
	 * @return TrackedObject|null Null for a type that is not tracked.
	 */
	public static function get( $object_type ) {
		return self::all()[ $object_type ] ?? null;
	}

	/**
	 * The types whose entries the current user may see: those whose records
	 * they may view.
	 *
	 * @return string[] Object types.
	 */
	public static function viewable() {
		$types = array();
		foreach ( self::all() as $object_type => $tracker ) {
			if ( storesuite_current_user_can( $tracker->area() ) ) {
				$types[] = $object_type;
			}
		}

		return $types;
	}
}
