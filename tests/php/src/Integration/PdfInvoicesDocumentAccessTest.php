<?php
/**
 * Staff who may view an order download its PDF documents through each invoice
 * plugin's own permission check, and only there.
 *
 * Neither plugin runs in PHPUnit: the filters are called the way each plugin
 * calls them (see tests/pw/tests/e2e/orders/pdfInvoices.spec.ts for the real
 * plugins).
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Integration;

use PluginizeLab\StoreSuite\Integration\PdfInvoicesIntegration;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * @covers \PluginizeLab\StoreSuite\Integration\PdfInvoicesIntegration
 */
class PdfInvoicesDocumentAccessTest extends StoreSuiteTestCase {

	/**
	 * WebToffee's print-link nonce action (its plugin slug).
	 */
	const WEBTOFFEE_NONCE = 'print-invoices-packing-slip-labels-for-woocommerce';

	/**
	 * Integration under test.
	 *
	 * @var PdfInvoicesIntegration
	 */
	private $integration;

	/**
	 * Order the requests ask for.
	 *
	 * @var int
	 */
	private $order_id;

	public function set_up() {
		parent::set_up();

		$this->integration = new PdfInvoicesIntegration();
		$this->order_id    = self::factory()->order->create()->get_id();
	}

	public function tear_down() {
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * Ask the WooCommerce PDF Invoices & Packing Slips filter, as the plugin does
	 * after refusing the request itself.
	 *
	 * @param string $nonce     Value of the plugin's `access_key`.
	 * @param int[]  $order_ids Requested orders.
	 * @return bool
	 */
	private function wpo_allows( $nonce, array $order_ids ) {
		$_REQUEST = array( 'access_key' => $nonce );

		return $this->integration->allow_wpo_document( false, $order_ids );
	}

	public function test_wpo_serves_staff_who_may_view_the_order() {
		$this->sign_in_as_staff( 'orders.view' );
		$nonce = wp_create_nonce( 'generate_wpo_wcpdf' );

		$this->assertTrue( $this->wpo_allows( $nonce, array( $this->order_id ) ) );
		$this->assertFalse( $this->wpo_allows( 'bad-nonce', array( $this->order_id ) ), 'The plugin nonce is required.' );
		$this->assertFalse( $this->wpo_allows( $nonce, array( $this->order_id, 999999 ) ), 'Every requested order must exist.' );
		$this->assertFalse( $this->wpo_allows( $nonce, array() ) );

		$this->sign_in_as_staff( 'products.view' );
		$this->assertFalse( $this->wpo_allows( wp_create_nonce( 'generate_wpo_wcpdf' ), array( $this->order_id ) ), 'Orders view is required.' );

		wp_set_current_user( $this->customer_id );
		$this->assertFalse( $this->wpo_allows( wp_create_nonce( 'generate_wpo_wcpdf' ), array( $this->order_id ) ) );

		wp_set_current_user( 0 );
		$this->assertFalse( $this->wpo_allows( '', array( $this->order_id ) ) );
		$this->assertTrue( $this->integration->allow_wpo_document( true, array( $this->order_id ) ), "The plugin's own yes stands." );
	}

	/**
	 * Ask the WebToffee print-access filter.
	 *
	 * @param array $request  Request parameters.
	 * @param bool  $printing Whether the plugin is handling a print request (it does so on `init`).
	 * @return array Capabilities that may print any order.
	 */
	private function webtoffee_capabilities( array $request, $printing = true ) {
		global $wp_current_filter;

		$_REQUEST = $request;
		if ( $printing ) {
			$wp_current_filter[] = 'init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		$capabilities = $this->integration->allow_webtoffee_print( array( 'manage_options', 'manage_woocommerce' ) );

		if ( $printing ) {
			array_pop( $wp_current_filter );
		}

		return $capabilities;
	}

	/**
	 * A WebToffee print request for the test order.
	 *
	 * @param string $nonce Link nonce.
	 * @return array
	 */
	private function print_request( $nonce ) {
		return array(
			'print_packinglist' => 'true',
			'post'              => (string) $this->order_id,
			'type'              => 'print_invoice',
			'_wpnonce'          => $nonce,
		);
	}

	public function test_webtoffee_prints_for_staff_who_may_view_the_order() {
		$this->sign_in_as_staff( 'orders.view' );
		$owners  = array( 'manage_options', 'manage_woocommerce' );
		$request = $this->print_request( wp_create_nonce( self::WEBTOFFEE_NONCE ) );

		$this->assertSame( array_merge( $owners, array( 'storesuite_orders_view' ) ), $this->webtoffee_capabilities( $request ) );

		$this->assertSame( $owners, $this->webtoffee_capabilities( $this->print_request( 'bad-nonce' ) ), 'The plugin nonce is required.' );
		$this->assertSame( $owners, $this->webtoffee_capabilities( array_merge( $request, array( 'post' => $this->order_id . ',999999' ) ) ), 'Every requested order must exist.' );

		// The same list guards the plugin's settings: nothing changes outside a print request.
		$this->assertSame( $owners, $this->webtoffee_capabilities( $request, false ) );
		$this->assertSame( $owners, $this->webtoffee_capabilities( array_diff_key( $request, array( 'print_packinglist' => true ) ) ) );

		$this->sign_in_as_staff( 'products.view' );
		$this->assertSame( $owners, $this->webtoffee_capabilities( $this->print_request( wp_create_nonce( self::WEBTOFFEE_NONCE ) ) ), 'Orders view is required.' );
	}
}
