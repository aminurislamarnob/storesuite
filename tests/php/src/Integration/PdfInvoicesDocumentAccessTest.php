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

		$this->integration = new class() extends PdfInvoicesIntegration {
			protected function wpo_invoice_exists( \WC_Order $order ): bool {
				return (bool) $order->get_meta( '_test_wpo_invoice' );
			}
		};
		$this->order_id    = self::factory()->order->create()->get_id();
	}

	public function tear_down() {
		$_REQUEST = array();
		$_GET     = array();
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
	private function wpo_allows( $nonce, array $order_ids, $type = 'packing-slip' ) {
		$_REQUEST = array( 'access_key' => $nonce, 'document_type' => $type );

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

	public function test_wpo_6_links_are_checked_against_their_own_document() {
		// PDF Invoices 6 signs each link for its document type, orders, output and context.
		$integration = new class() extends PdfInvoicesIntegration {
			protected function get_wpo_nonce_action( string $type, array $order_ids ): string {
				return 'generate_wpo_wcpdf_' . $type . '_' . implode( 'x', $order_ids ) . '_pdf_';
			}
		};
		$this->sign_in_as_staff( 'orders.view' );
		$allows = function ( $nonce, $type = 'packing-slip' ) use ( $integration ) {
			$_REQUEST = array( 'access_key' => $nonce, 'document_type' => $type );

			return $integration->allow_wpo_document( false, array( $this->order_id ) );
		};

		$this->assertTrue( $allows( wp_create_nonce( 'generate_wpo_wcpdf_packing-slip_' . $this->order_id . '_pdf_' ) ) );
		$this->assertFalse( $allows( wp_create_nonce( 'generate_wpo_wcpdf' ) ), 'A version 5 nonce does not open a version 6 link.' );
		$this->assertFalse( $allows( wp_create_nonce( 'generate_wpo_wcpdf_invoice_' . $this->order_id . '_pdf_' ) ), "Another document's nonce is refused." );
		$this->assertFalse( $allows( wp_create_nonce( 'generate_wpo_wcpdf_packing-slip_999999_pdf_' ) ), "Another order's nonce is refused." );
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
		$_GET     = $request;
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
			'type'              => 'print_packinglist',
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
	public function test_view_only_staff_read_existing_invoices_and_cannot_create_new_ones() {
		$this->sign_in_as_staff( 'orders.view' );
		$owners             = array( 'manage_options', 'manage_woocommerce' );
		$request            = $this->print_request( wp_create_nonce( self::WEBTOFFEE_NONCE ) );
		$request['type']    = 'print_invoice';
		$nonce              = wp_create_nonce( 'generate_wpo_wcpdf' );
		$ids                = array( $this->order_id );
		$this->assertFalse( $this->wpo_allows( $nonce, $ids, 'invoice' ) );
		$this->assertSame( $owners, $this->webtoffee_capabilities( $request ) );

		$order = wc_get_order( $this->order_id );
		$order->update_meta_data( '_test_wpo_invoice', '1' );
		$order->update_meta_data( 'wf_invoice_number', 'INV-1' );
		$order->save_meta_data();
		$this->assertTrue( $this->wpo_allows( $nonce, $ids, 'invoice' ) );
		$this->assertSame( array_merge( $owners, array( 'storesuite_orders_view' ) ), $this->webtoffee_capabilities( $request ) );

		$order->delete_meta_data( '_test_wpo_invoice' );
		$order->delete_meta_data( 'wf_invoice_number' );
		$order->save_meta_data();
		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
		$this->assertTrue( $this->wpo_allows( wp_create_nonce( 'generate_wpo_wcpdf' ), $ids, 'invoice' ) );
		$this->assertSame( array_merge( $owners, array( 'storesuite_orders_view' ) ), $this->webtoffee_capabilities( array_merge( $request, array( '_wpnonce' => wp_create_nonce( self::WEBTOFFEE_NONCE ) ) ) ) );
	}

	/**
	 * Whether WebToffee's print guard lets the request through.
	 *
	 * @param string $action Print action.
	 * @return bool
	 */
	private function webtoffee_guard_passes( $action ) {
		try {
			$this->integration->guard_webtoffee_invoice( array( $this->order_id ), $action );
		} catch ( \WPDieException $e ) {
			return false;
		}

		return true;
	}

	public function test_a_webtoffee_dispatch_label_numbers_the_invoice_so_view_only_staff_print_it_once_the_invoice_exists() {
		$this->integration = new class() extends PdfInvoicesIntegration {
			public $invoice_module = true;

			protected function is_webtoffee_invoice_module_active(): bool {
				return $this->invoice_module;
			}
		};
		$this->sign_in_as_staff( 'orders.view' );
		$owners          = array( 'manage_options', 'manage_woocommerce' );
		$printing        = array_merge( $owners, array( 'storesuite_orders_view' ) );
		$request         = $this->print_request( wp_create_nonce( self::WEBTOFFEE_NONCE ) );
		$request['type'] = 'print_dispatchlabel';

		$this->assertSame( $owners, $this->webtoffee_capabilities( $request ), 'Printing it would number a new invoice.' );
		$this->assertFalse( $this->webtoffee_guard_passes( 'print_dispatchlabel' ) );
		$this->assertTrue( $this->webtoffee_guard_passes( 'print_packinglist' ), 'Other documents number nothing.' );

		$order = wc_get_order( $this->order_id );
		$order->update_meta_data( 'wf_invoice_number', 'INV-2' );
		$order->save_meta_data();
		$this->assertSame( $printing, $this->webtoffee_capabilities( $request ), 'The invoice already has its number.' );
		$this->assertTrue( $this->webtoffee_guard_passes( 'print_dispatchlabel' ) );

		$order->delete_meta_data( 'wf_invoice_number' );
		$order->save_meta_data();
		$this->integration->invoice_module = false;
		$this->assertSame( $printing, $this->webtoffee_capabilities( $request ), 'Without the invoice module a label numbers nothing.' );
		$this->assertTrue( $this->webtoffee_guard_passes( 'print_dispatchlabel' ) );

		$this->integration->invoice_module = true;
		$this->sign_in_as_staff( 'orders.view', 'orders.edit' );
		$request['_wpnonce'] = wp_create_nonce( self::WEBTOFFEE_NONCE );
		$this->assertSame( $printing, $this->webtoffee_capabilities( $request ), 'Orders edit may number the invoice.' );
		$this->assertTrue( $this->webtoffee_guard_passes( 'print_dispatchlabel' ) );
	}

}
