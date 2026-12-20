<?php
/**
 * Uses the dashboard's Orders list the way a user does.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Test;

/**
 * Posts the Orders bulk form from a list address, follows the redirect and
 * reads the list it lands on, for test classes that use the
 * StoreSuiteFixtures trait.
 */
trait OrdersListPage {

	/**
	 * Route the dashboard page's addresses. Call it in set_up().
	 */
	protected function set_up_orders_list() {
		$this->set_permalink_structure( '/%postname%/' );
		// The installer stores the page here too; without it WooCommerce takes
		// the `orders` address for a My Account page.
		update_option( 'storesuite_myshopdashboard_page_id', $this->create_dashboard_page() );
		pluginizelab_storesuite()->storesuite_rewrites->add_endpoints();
		flush_rewrite_rules( false );
	}

	/**
	 * Clean up request state. Call it in tear_down().
	 */
	protected function tear_down_orders_list() {
		$_POST                     = array();
		$_GET                      = array();
		$_REQUEST                  = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
	}

	/**
	 * Request an Orders list address.
	 *
	 * @param string $url List address.
	 */
	protected function visit( $url ) {
		$this->go_to( $url );
		$this->assertTrue( storesuite_is_dashboard_page( true ), $url );
	}

	/**
	 * Submit the bulk form from the Orders list.
	 *
	 * @param string $action    Bulk action value.
	 * @param array  $order_ids Submitted order IDs.
	 * @param string $query     Query string of the list the form was submitted from.
	 * @return string The address the browser is sent to.
	 */
	protected function submit_bulk_action( $action, array $order_ids, $query = '' ) {
		$this->visit( storesuite_get_navigation_url( 'orders' ) . ( '' === $query ? '' : '?' . $query ) );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'storesuite_bulk_action_nonce' => wp_create_nonce( 'storesuite_order_bulk_action' ),
			'action'                       => $action,
			'bulk_order_ids'               => $order_ids,
		);

		$redirect = $this->capture_redirect(
			static function () {
				do_action( 'template_redirect' );
			}
		);

		$_POST                     = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$this->assertIsString( $redirect, 'The bulk action returns to the list.' );

		return $redirect;
	}

	/**
	 * Open the Orders list at an address.
	 *
	 * @param string $url List address.
	 * @return string The page's HTML.
	 */
	protected function open_list( $url ) {
		$this->visit( $url );
		return do_shortcode( '[storesuite_dashboard]' );
	}

	/**
	 * The result notice of a rendered list, as a screen reader would read it.
	 *
	 * @param string $html List HTML.
	 * @return string|null Text of the notice, or null when there is none.
	 */
	protected function notice_text( $html ) {
		$document = new \DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();

		$notice = ( new \DOMXPath( $document ) )->query( '//main//*[@role="status"]' )->item( 0 );

		return $notice ? trim( preg_replace( '/\s+/', ' ', $notice->textContent ) ) : null;
	}
}
