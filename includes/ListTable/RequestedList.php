<?php

namespace PluginizeLab\StoreSuite\ListTable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list an AJAX request of a list's toolbar menu is about.
 *
 * For classes whose lists() returns the lists with that menu, each with the
 * permission area (`area`) it belongs to.
 */
trait RequestedList {

	/**
	 * The list a request names (`list`). Ends the request unless the current
	 * user may view it. Call it first, before the nonce check.
	 *
	 * @return string List key.
	 */
	private static function requested_list() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Decides the permission only; the handlers verify the nonce next.
		$list  = isset( $_POST['list'] ) ? sanitize_key( wp_unslash( $_POST['list'] ) ) : '';
		$lists = self::lists();

		// An unknown list has no area, which only store owners get past.
		storesuite_ajax_require( $lists[ $list ]['area'] ?? '', 'view' );
		if ( ! isset( $lists[ $list ] ) ) {
			wp_send_json_error( array( 'error' => __( 'Invalid request.', 'storesuite' ) ), 400 );
		}

		return $list;
	}
}
