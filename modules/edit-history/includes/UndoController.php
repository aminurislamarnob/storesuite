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
	 * The key that names the entry just made in the address of the list an
	 * edit returns to.
	 */
	const QUERY_ARG = 'history_entry';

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
		add_filter( 'storesuite_dashboard_edit_redirect', array( $this, 'offer_undo_in_address' ), 10, 3 );
		add_filter( 'storesuite_one_time_query_args', array( $this, 'register_one_time_query_arg' ) );
		add_action( 'storesuite_order_bulk_notice_actions', array( $this, 'render_order_notice_button' ) );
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
					array(
						'label'   => 'order entry of somebody else',
						'request' => array( 'entry_id' => '@order_edit' ),
						'needs'   => array( 'all' => array( Module::AREA . '.view', 'orders.edit' ) ),
					),
					array(
						'label'   => 'order entry of somebody else, back to Refunded',
						'request' => array( 'entry_id' => '@refunded_edit' ),
						'needs'   => array( 'all' => array( Module::AREA . '.view', 'orders.edit', 'orders.refund' ) ),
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
		$entry = $this->take_recorded( $action, $object_type );
		if ( $entry && is_array( $response ) ) {
			$response['undo'] = array( 'entry_id' => (int) $entry->id );
		}

		return $response;
	}

	/**
	 * Name the entry that undoes the edit just made in the address the
	 * dashboard goes to, for an edit that answers with a redirect.
	 *
	 * @param string $url         Address.
	 * @param string $action      Kind of edit.
	 * @param string $object_type Type of the records.
	 * @return string
	 */
	public function offer_undo_in_address( $url, $action, $object_type ) {
		$entry = $this->take_recorded( $action, $object_type );

		return $entry ? add_query_arg( self::QUERY_ARG, (int) $entry->id, $url ) : $url;
	}

	/**
	 * The entry recorded for an edit during this request, once.
	 *
	 * @param string $action      Kind of edit.
	 * @param string $object_type Type of the records.
	 * @return object|null Entry row, null when there is none the user may undo.
	 */
	private function take_recorded( $action, $object_type ) {
		$entry_id = $this->recorded[ $action . ':' . $object_type ] ?? 0;
		unset( $this->recorded[ $action . ':' . $object_type ] );

		return self::offered_entry( $entry_id );
	}

	/**
	 * An entry, if it can be offered to the current user to undo.
	 *
	 * @param int $entry_id Entry ID, 0 for none.
	 * @return object|null Entry row.
	 */
	private static function offered_entry( $entry_id ) {
		$entry = $entry_id ? EntryRepository::find( $entry_id ) : null;

		return $entry && Undo::is_offered( $entry, EntryRepository::changes_of_entry( $entry_id ) ) ? $entry : null;
	}

	/**
	 * Leave the entry out of the address after one page load.
	 *
	 * @param string[] $keys Query keys.
	 * @return string[]
	 */
	public function register_one_time_query_arg( $keys ) {
		if ( is_array( $keys ) ) {
			$keys[] = self::QUERY_ARG;
		}
		return $keys;
	}

	/**
	 * Offer Undo in the Orders list's result notice, for the entry the address
	 * names. The address may have been edited or reused, so the entry is
	 * checked again.
	 *
	 * @return void
	 */
	public function render_order_notice_button() {
		$entry_id = isset( $_GET[ self::QUERY_ARG ] ) && is_scalar( $_GET[ self::QUERY_ARG ] ) ? absint( $_GET[ self::QUERY_ARG ] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Names the entry to offer; the undo request has its own nonce.
		$entry    = self::offered_entry( $entry_id );
		if ( ! $entry || 'order' !== $entry->object_type ) {
			return;
		}

		$storesuite_undo = array(
			'id'          => $entry_id,
			'object_type' => $entry->object_type,
			'summary'     => $entry->summary,
			'undo_note'   => ObjectTypes::get( $entry->object_type )->undo_note( EntryRepository::changes_of_entry( $entry_id ) ),
		);
		include dirname( __DIR__ ) . '/templates/undo-button.php';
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
		/* translators: %s: number of changes */
		$reverted_text = sprintf( _n( '%s change reverted', '%s changes reverted', $reverted, 'storesuite' ), number_format_i18n( $reverted ) );
		if ( ! $skipped ) {
			/* translators: %s: "3 changes reverted" */
			return sprintf( __( '%s.', 'storesuite' ), $reverted_text );
		}

		return sprintf(
			/* translators: 1: "3 changes reverted", 2: "1 skipped" */
			__( '%1$s, %2$s.', 'storesuite' ),
			$reverted_text,
			/* translators: %s: number of changes */
			sprintf( _n( '%s skipped', '%s skipped', $skipped, 'storesuite' ), number_format_i18n( $skipped ) )
		) . ' ' . __( 'A change is skipped when its value was changed again since, or can no longer be put back.', 'storesuite' );
	}
}
