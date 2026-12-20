<?php
/**
 * Edit history tests: the Edit History card on the product edit page.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EditHistory;

use PluginizeLab\StoreSuite\Modules\EditHistory\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer as EmployeeInstaller;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\EditHistoryPage;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Sends inline edits and reads them back from the product's edit page, with
 * the Employee Manager's capability grants on, as on a live site.
 */
class ProductCardTest extends StoreSuiteAjaxTestCase {

	use EditHistoryPage;

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		EmployeeInstaller::install();
		Installer::install();
	}

	/**
	 * Switch the module on, and sign in as a store owner.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
		$this->create_dashboard_page();
		$this->switch_module_on();
		$this->create_storesuite_users();
		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * A published product.
	 *
	 * @param string $name Name.
	 * @param string $sku  SKU.
	 * @return int Product ID.
	 */
	private function product( $name = 'Canvas Tote', $sku = 'TOTE-001' ) {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_regular_price( '25' );
		$product->set_sku( $sku );
		$product->save();

		return $product->get_id();
	}

	/**
	 * Save one cell of the Products list.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $field      Field.
	 * @param mixed  $value      New value.
	 */
	private function edit_cell( $product_id, $field, $value ) {
		$response = $this->do_ajax(
			'storesuite_product_inline_edit',
			array(
				'product_id' => $product_id,
				'field'      => $field,
				'value'      => $value,
			)
		);
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
	}

	/**
	 * The Edit History card on a product's edit page.
	 *
	 * @param int $product_id Product ID.
	 * @return array{text:string,links:string[],changes:array[]}|null Its text, link addresses and changes (field, old,
	 *                                                                new, who, when, undone); null without a card.
	 */
	private function card( $product_id ) {
		$html = $this->dashboard_page( 'edit-product', $product_id );
		$this->assertStringContainsString( 'name="save_product"', $html, 'The edit form itself is shown.' );

		return $this->read_card( $html );
	}

	/**
	 * Find the Edit History card in a page.
	 *
	 * @param string $html Page.
	 * @return array|null See card().
	 */
	private function read_card( $html ) {
		$document = new \DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		$xpath = new \DOMXPath( $document );
		$clean = static function ( $text ) {
			return trim( preg_replace( '/\s+/u', ' ', $text ) );
		};

		$card = $xpath->query( '//form//*[contains( @class, "storesuite-card " )][ h3[ normalize-space() = "Edit History" ] ]' )->item( 0 );
		if ( ! $card ) {
			return null;
		}

		$text = static function ( $query, $context ) use ( $xpath, $clean ) {
			$node = $xpath->query( $query, $context )->item( 0 );
			return $node ? $clean( $node->textContent ) : null;
		};

		$changes = array();
		foreach ( $xpath->query( './/li', $card ) as $item ) {
			$changes[] = array(
				'field'  => $text( './/*[contains( @class, "storesuite-history-field" )]', $item ),
				'old'    => $text( './/del', $item ),
				'new'    => $text( './/ins', $item ),
				'who'    => $text( './/*[contains( @class, "storesuite-history-who" )]', $item ),
				'when'   => $text( './/time', $item ),
				'undone' => 'Undone' === $text( './/*[contains( @class, "storesuite-badge" )]', $item ),
			);
		}

		return array(
			'text'    => $clean( $card->textContent ),
			'links'   => array_map(
				static function ( $link ) {
					return $link->getAttribute( 'href' );
				},
				iterator_to_array( $xpath->query( './/a', $card ), false )
			),
			'changes' => $changes,
		);
	}

	public function test_an_inline_edit_is_listed_with_its_values_author_and_time() {
		update_option( 'timezone_string', 'Asia/Dhaka' );
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );
		$product_id = $this->product();

		$before = new \DateTimeImmutable( 'now', new \DateTimeZone( 'Asia/Dhaka' ) );
		$this->edit_cell( $product_id, 'status', 'draft' );

		$card = $this->card( $product_id );
		$this->assertNotNull( $card, 'The edit page has an Edit History card.' );
		$this->assertCount( 1, $card['changes'] );

		$change = $card['changes'][0];
		$this->assertSame( array( 'Status', 'Online', 'Draft' ), array( $change['field'], $change['old'], $change['new'] ) );
		$this->assertSame( wp_get_current_user()->display_name, $change['who'] );
		$this->assertContains(
			$change['when'],
			array( $before->format( 'Y-m-d H:i' ), $before->modify( '+1 minute' )->format( 'Y-m-d H:i' ) )
		);
		$this->assertFalse( $change['undone'] );
	}

	public function test_the_add_form_has_no_card() {
		$html = $this->dashboard_page( 'add-new-product' );

		$this->assertStringContainsString( 'name="save_product"', $html, 'The add form itself is shown.' );
		$this->assertNull( $this->read_card( $html ) );
	}

	public function test_the_card_needs_history_view() {
		$product_id = $this->product();
		$this->edit_cell( $product_id, 'status', 'draft' );

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$this->assertNull( $this->card( $product_id ) );

		$this->sign_in_as_staff( 'products.view', 'products.edit', 'history.view' );
		$this->assertSame( 'Status', $this->card( $product_id )['changes'][0]['field'] );
	}

	public function test_the_card_says_what_it_lists_and_links_to_the_history_page() {
		$product_id  = $this->product();
		$note        = 'Lists inline edits, bulk edits and undos of them only';
		$history_url = storesuite_get_navigation_url( 'edit-history' );

		$card = $this->card( $product_id );
		$this->assertStringContainsString( $note, $card['text'] );
		$this->assertStringContainsString( 'No changes recorded yet.', $card['text'] );
		$this->assertSame( array( $history_url ), $card['links'] );
		$this->assertSame( array(), $card['changes'] );

		$this->edit_cell( $product_id, 'status', 'draft' );
		$card = $this->card( $product_id );
		$this->assertStringContainsString( $note, $card['text'] );
		$this->assertStringNotContainsString( 'No changes recorded yet.', $card['text'] );
		$this->assertSame( array( $history_url ), $card['links'] );
	}

	public function test_a_change_that_was_undone_is_marked() {
		global $wpdb;

		$product_id = $this->product();
		$this->edit_cell( $product_id, 'sku', 'TOTE-002' );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET undone_at = %s', Installer::entries_table(), current_time( 'mysql', true ) ) );
		$this->edit_cell( $product_id, 'status', 'draft' );

		$this->assertSame(
			array(
				'Status' => false,
				'SKU'    => true,
			),
			wp_list_pluck( $this->card( $product_id )['changes'], 'undone', 'field' )
		);
	}

	public function test_only_changes_of_this_product_are_listed() {
		$tote   = $this->product();
		$hoodie = $this->product( 'Hoodie', 'HOOD-001' );
		$this->edit_cell( $hoodie, 'sku', 'HOOD-002' );

		// One edit of both products, as a bulk edit makes.
		do_action( 'storesuite_before_dashboard_edit', 'inline_edit', 'product', array( $hoodie, $tote ) );
		foreach ( array(
			$hoodie => '40',
			$tote   => '30',
		) as $product_id => $price ) {
			$product = wc_get_product( $product_id );
			$product->set_regular_price( $price );
			$product->save();
		}
		do_action( 'storesuite_after_dashboard_edit', 'inline_edit', 'product', array( $hoodie, $tote ) );

		$changes = $this->card( $tote )['changes'];
		$this->assertCount( 1, $changes );
		$this->assertSame( array( 'Regular price', '$25.00', '$30.00' ), array( $changes[0]['field'], $changes[0]['old'], $changes[0]['new'] ) );

		$this->assertSame( array( '$40.00', 'HOOD-002' ), wp_list_pluck( $this->card( $hoodie )['changes'], 'new' ) );
	}

	public function test_the_last_fifty_changes_are_listed_newest_first() {
		$product_id = $this->product();
		for ( $i = 1; $i <= 51; $i++ ) {
			$this->edit_cell( $product_id, 'sku', "SKU-{$i}" );
		}

		$skus = wp_list_pluck( $this->card( $product_id )['changes'], 'new' );
		$this->assertCount( 50, $skus );
		$this->assertSame( 'SKU-51', $skus[0] );
		$this->assertSame( 'SKU-2', $skus[49] );
	}

	public function test_the_cards_styles_load_on_the_edit_page_for_users_who_see_it() {
		$loads = static function ( $endpoint ) {
			$GLOBALS['wp_styles']      = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A new page starts with no styles.
			$GLOBALS['wp']->query_vars = array( $endpoint => '' );
			do_action( 'wp_enqueue_scripts' );

			return wp_style_is( 'storesuite-edit-history' );
		};

		$this->assertTrue( $loads( 'edit-product' ) );
		$this->assertFalse( $loads( 'add-new-product' ) );

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$this->assertFalse( $loads( 'edit-product' ) );
	}
}
