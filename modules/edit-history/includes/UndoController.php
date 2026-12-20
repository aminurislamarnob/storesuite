<?php
/**
 * Edit History — offers and handles Undo on the dashboard.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the entry to undo to the response of a recorded edit, and answers the
 * undo request.
 */
class UndoController {

	/**
	 * The AJAX action, and its nonce's.
	 */
	const AJAX_ACTION = 'storesuite_undo_edit';

	/**
	 * Entries recorded during this request and not offered yet.
	 *
	 * @var array<string,int> Edit key => entry ID.
	 */
	private $recorded = array();

	/**
	 * @return void
	 */
	public function register() {
		add_action( 'storesuite_edit_history_recorded', array( $this, 'remember_entry' ), 10, 3 );
		add_filter( 'storesuite_dashboard_edit_response', array( $this, 'offer_undo' ), 10, 3 );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'handle_undo_ajax' ) );
		add_filter( 'storesuite_ajax_capability_map', array( $this, 'register_capability_area' ) );
		add_filter( 'storesuite_permission_list', array( $this, 'register_permission_list' ) );
	}

	/**
	 * Give staff the WooCommerce capabilities of their permissions while an
	 * edit is undone (see the Employee Manager's PermissionsEnforcer).
	 *
	 * @param array $map AJAX action => area or areas.
	 * @return array
	 */
	public function register_capability_area( $map ) {
		if ( is_array( $map ) ) {
			$map[ self::AJAX_ACTION ] = array_values(
				array_map(
					static function ( TrackedObject $tracker ) {
						return $tracker->area();
					},
					ObjectTypes::all()
				)
			);
		}
		return $map;
	}

	/**
	 * Describe what undoing somebody else's edit needs (see
	 * Permission\PermissionList). Undoing one's own does not need History view.
	 *
	 * @param array $entries Key => entry.
	 * @return array
	 */
	public function register_permission_list( $entries ) {
		if ( is_array( $entries ) ) {
			$entries[ 'ajax:' . self::AJAX_ACTION ] = array(
				'variants' => array(
					array(
						'label'   => 'product entry of somebody else',
						'request' => array( 'entry_id' => '@product_edit' ),
						'needs'   => array( 'all' => array( Module::AREA . '.view', 'products.edit' ) ),
					),
				),
			);
		}
		return $entries;
	}

	/**
	 * Keep the entry of the edit now being made.
	 *
	 * @param int    $entry_id    Entry ID.
	 * @param string $action      Kind of edit.
	 * @param string $object_type Type of the records.
	 * @return void
	 */
	public function remember_entry( $entry_id, $action, $object_type ) {
		$this->recorded[ $action . ':' . $object_type ] = $entry_id;
	}

	/**
	 * Tell the dashboard which entry undoes the edit it just made.
	 *
	 * @param array  $response    Response data.
	 * @param string $action      Kind of edit.
	 * @param string $object_type Type of the records.
	 * @return array
	 */
	public function offer_undo( $response, $action, $object_type ) {
		$entry_id = $this->recorded[ $action . ':' . $object_type ] ?? 0;
		unset( $this->recorded[ $action . ':' . $object_type ] );

		$entry = $entry_id ? EntryRepository::find( $entry_id ) : null;
		if ( $entry && is_array( $response ) && Undo::is_allowed( $entry, EntryRepository::changes_of_entry( $entry_id ) ) ) {
			$response['undo'] = array( 'entry_id' => $entry_id );
		}

		return $response;
	}

	/**
	 * AJAX: undo one entry (`entry_id`). With `rows` the answer carries the
	 * fresh list rows of the entry's records.
	 *
	 * @return void
	 */
	public function handle_undo_ajax() {
		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Permission is checked before the nonce, which follows.
		$entry    = EntryRepository::find( $entry_id );
		$changes  = EntryRepository::changes_of_entry( $entry_id );

		// An entry that is gone is nobody's own, so it takes History view.
		if ( $entry ? ! Undo::is_allowed( $entry, $changes ) : ! storesuite_current_user_can( Module::AREA ) ) {
			storesuite_ajax_forbidden();
		}
		check_ajax_referer( self::AJAX_ACTION, 'security' );

		if ( ! $entry ) {
			wp_send_json_error( array( 'message' => __( 'This edit is no longer in the history.', 'storesuite' ) ), 404 );
		}

		$result = Undo::run( $entry, $changes );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
		}

		$result['message'] = self::result_message( $result['reverted'], $result['skipped'] );
		if ( 'bulk_edit' === $entry->action ) {
			$result['message'] .= ' ' . __( 'Fields that other plugins add to bulk edit are not covered.', 'storesuite' );
		}
		if ( ! empty( $_POST['rows'] ) ) {
			$result['rows'] = self::list_rows( $entry->object_type, $changes );
		}

		wp_send_json_success( $result );
	}

	/**
	 * The list rows of the records some changes were made to.
	 *
	 * @param string   $object_type Type of the records.
	 * @param object[] $changes     Change rows.
	 * @return string[] HTML of each row.
	 */
	private static function list_rows( $object_type, array $changes ) {
		$object_ids = array_unique( array_map( 'intval', wp_list_pluck( $changes, 'object_id' ) ) );

		return array_values( array_filter( array_map( array( ObjectTypes::get( $object_type ), 'list_row' ), $object_ids ) ) );
	}

	/**
	 * What an undo did, in words.
	 *
	 * @param int $reverted Number of changes put back.
	 * @param int $skipped  Number of changes left as they are.
	 * @return string
	 */
	private static function result_message( $reverted, $skipped ) {
		$message = sprintf(
			/* translators: 1: "3 changes reverted", 2: "1 skipped" */
			__( '%1$s, %2$s.', 'storesuite' ),
			/* translators: %s: number of changes */
			sprintf( _n( '%s change reverted', '%s changes reverted', $reverted, 'storesuite' ), number_format_i18n( $reverted ) ),
			/* translators: %s: number of changes */
			sprintf( _n( '%s skipped', '%s skipped', $skipped, 'storesuite' ), number_format_i18n( $skipped ) )
		);

		return $skipped
			? $message . ' ' . __( 'A change is skipped when its value was changed again since, or can no longer be put back.', 'storesuite' )
			: $message;
	}
}
