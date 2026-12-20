<?php
/**
 * Edit history tests: the History page itself.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EditHistory;

use PluginizeLab\StoreSuite\Modules\EditHistory\EntryRepository;
use PluginizeLab\StoreSuite\Modules\EditHistory\Installer;
use PluginizeLab\StoreSuite\Test\EditHistoryPage;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Who sees which entries, in what order, and how the list is paged.
 */
class HistoryPageTest extends StoreSuiteTestCase {

	use EditHistoryPage;

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Switch the module on, and sign in as a store owner.
	 */
	public function set_up() {
		parent::set_up();
		$this->create_dashboard_page();
		$this->switch_module_on();
		wp_set_current_user( $this->shop_manager_id );
		pluginizelab_storesuite()->get_storesuite_query()->init_query_vars();
	}

	/**
	 * Forget the History page's address again.
	 */
	public function tear_down() {
		parent::tear_down();
		pluginizelab_storesuite()->get_storesuite_query()->init_query_vars();
	}

	/**
	 * Create a product and make one dashboard edit on it.
	 *
	 * @param string $name Product name.
	 * @return int Product ID.
	 */
	private function edited_product( $name ) {
		$product = self::factory()->product->create( array( 'name' => $name ) );

		do_action( 'storesuite_before_dashboard_edit', 'inline_edit', 'product', array( $product->get_id() ) );
		$product->set_status( 'draft' );
		$product->save();
		do_action( 'storesuite_after_dashboard_edit', 'inline_edit', 'product', array( $product->get_id() ) );

		return $product->get_id();
	}

	public function test_the_page_is_refused_without_history_view() {
		$this->edited_product( 'Beanie' );

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$html = $this->history_page();

		$this->assertStringContainsString( 'Permission denied', $html );
		$this->assertStringNotContainsString( 'Beanie', $html );
	}

	public function test_product_entries_show_only_with_products_view() {
		$this->edited_product( 'Beanie' );

		$this->sign_in_as_staff( 'history.view', 'orders.view' );
		$this->assertStringNotContainsString( 'Beanie', $this->history_page() );

		$this->sign_in_as_staff( 'history.view', 'coupons.view' );
		$html = $this->history_page();
		$this->assertStringNotContainsString( 'Beanie', $html );
		$this->assertStringContainsString( 'Your role does not include viewing the products or orders these edits are about.', $html );

		$this->sign_in_as_staff( 'history.view', 'products.view' );
		$this->assertSame( 'Beanie', $this->history_entries()[0]['summary'] );
	}

	public function test_product_names_link_to_the_edit_page_for_users_who_may_edit() {
		$product_id = $this->edited_product( 'Beanie' );
		$edit_url   = storesuite_get_navigation_url( 'edit-product' ) . $product_id;

		$this->assertStringContainsString( 'href="' . esc_url( $edit_url ) . '"', $this->history_page() );

		$this->sign_in_as_staff( 'history.view', 'products.view' );
		$html = $this->history_page();
		$this->assertStringNotContainsString( esc_url( $edit_url ), $html );
		$this->assertSame( 'Beanie', $this->history_entries( $html )[0]['changes'][0][0] );
	}

	public function test_an_entry_outlives_its_product_and_its_author() {
		$author     = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		$product_id = null;
		wp_set_current_user( $author );
		$product_id = $this->edited_product( 'Beanie' );
		wp_delete_post( $product_id, true );
		wp_set_current_user( $this->shop_manager_id );
		wp_delete_user( $author );

		$html  = $this->history_page();
		$entry = $this->history_entries( $html )[0];

		$this->assertSame( 'Beanie', $entry['summary'] );
		$this->assertSame( 'Unknown user', $entry['who'] );
		$this->assertSame( 'Product #' . $product_id, $entry['changes'][0][0] );
		$this->assertStringNotContainsString( storesuite_get_navigation_url( 'edit-product' ) . $product_id, $html );
	}

	public function test_the_page_says_what_it_lists() {
		$note = 'This page lists inline edits, bulk edits and undos of them only.';
		$this->assertStringContainsString( $note, $this->history_page() );
		$this->assertStringContainsString( 'No edits yet', $this->history_page() );

		$this->edited_product( 'Beanie' );
		$this->assertStringContainsString( $note, $this->history_page() );
		$this->assertStringNotContainsString( 'No edits yet', $this->history_page() );
	}

	public function test_undo_says_what_it_does_to_a_product() {
		$this->edited_product( 'Beanie' );

		$this->assertStringContainsString( 'data-question="Each field goes back to its old value, unless it was changed again since."', $this->history_page() );
	}

	public function test_times_are_in_the_site_timezone() {
		update_option( 'timezone_string', 'Asia/Dhaka' );
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );

		$before = new \DateTimeImmutable( 'now', new \DateTimeZone( 'Asia/Dhaka' ) );
		$this->edited_product( 'Beanie' );

		$this->assertContains(
			$this->history_entries()[0]['when'],
			array( $before->format( 'Y-m-d H:i' ), $before->modify( '+1 minute' )->format( 'Y-m-d H:i' ) )
		);
	}

	public function test_entries_are_listed_newest_first_twenty_to_a_page() {
		global $wp_rewrite;

		for ( $i = 1; $i <= 21; $i++ ) {
			$this->edited_product( "Product {$i}" );
		}

		$kept_rules = $wp_rewrite->extra_rules_top;
		$this->set_permalink_structure( '/%postname%/' );
		$module = require STORESUITE_DIR . '/modules/edit-history/module.php';
		$module->register_endpoint();
		$wp_rewrite->flush_rules( false );

		$this->go_to( storesuite_get_navigation_url( 'edit-history' ) );
		$page_one = do_shortcode( '[storesuite_dashboard]' );
		$names    = wp_list_pluck( $this->history_entries( $page_one ), 'summary' );
		$this->assertCount( 20, $names );
		$this->assertSame( 'Product 21', $names[0] );
		$this->assertSame( 'Product 2', $names[19] );
		$this->assertStringContainsString( 'Showing 1 to 20 of 21', $page_one );

		$this->assertSame( 1, preg_match( '/<a class="page-numbers" href="([^"]*)">2<\/a>/', $page_one, $link ) );
		$this->go_to( html_entity_decode( $link[1], ENT_QUOTES ) );
		$page_two = do_shortcode( '[storesuite_dashboard]' );
		$this->assertSame( array( 'Product 1' ), wp_list_pluck( $this->history_entries( $page_two ), 'summary' ) );

		$wp_rewrite->extra_rules_top = $kept_rules;
	}

	/**
	 * Record an edit of the status and the weight of 30 products.
	 *
	 * @return int Entry ID.
	 */
	private function record_large_edit() {
		$changes = array();
		for ( $id = 900001; $id <= 900030; $id++ ) {
			$changes[] = array(
				'object_id' => $id,
				'field'     => 'status',
				'old_value' => 'publish',
				'new_value' => 'draft',
			);
			$changes[] = array(
				'object_id' => $id,
				'field'     => 'weight',
				'old_value' => '',
				'new_value' => '2',
			);
		}

		return EntryRepository::record( 'bulk_edit', 'product', 'Product #900001 and 29 more', $changes );
	}

	public function test_a_large_entry_lists_its_first_changes_and_links_to_all_of_them() {
		$entry_id = $this->record_large_edit();
		$this->edited_product( 'Beanie' );

		$html = $this->history_page();

		list( $small, $large ) = $this->history_entries( $html );
		$this->assertCount( 1, $small['changes'] );
		$this->assertSame( '60 changes: Status, Weight', $large['heading'] );
		$this->assertCount( 50, $large['changes'] );
		$this->assertSame( array( 'Product #900001', 'Status', 'Online', 'Draft' ), $large['changes'][0] );
		$this->assertSame( 1, substr_count( $html, 'Showing the first 50 of 60 changes.' ) );

		$link = esc_url( add_query_arg( 'entry_id', $entry_id, storesuite_get_navigation_url( 'edit-history' ) ) );
		$this->assertStringContainsString( 'href="' . $link . '"', $html );

		$_GET['entry_id'] = (string) $entry_id;
		$html             = $this->history_page();
		unset( $_GET['entry_id'] );

		$entries = $this->history_entries( $html );
		$this->assertCount( 1, $entries );
		$this->assertCount( 60, $entries[0]['changes'] );
		$this->assertSame( array( 'Product #900030', 'Weight', '—', '2' ), $entries[0]['changes'][59] );
		$this->assertSame( (string) $entry_id, $entries[0]['undo'] );
		$this->assertStringNotContainsString( 'Showing the first', $html );
		$this->assertSame( 1, preg_match( '/<details[^>]* open>/', $html ), 'Its changes are open.' );
		$this->assertStringContainsString( '<a class="storesuite-history-link" href="' . esc_url( storesuite_get_navigation_url( 'edit-history' ) ) . '">', $html );
	}

	public function test_the_address_of_an_entry_shows_only_what_the_user_may_see() {
		$_GET['entry_id'] = (string) $this->record_large_edit();

		$this->sign_in_as_staff( 'history.view', 'orders.view' );
		$this->assertSame( array(), $this->history_entries() );

		$this->sign_in_as_staff( 'history.view', 'products.view' );
		$this->assertCount( 1, $this->history_entries() );

		$_GET['entry_id'] = '987654';
		$this->assertSame( 1, substr_count( $this->history_page(), 'This edit is no longer in the history.' ) );
		unset( $_GET['entry_id'] );
	}

	/**
	 * Whether a dashboard page loads the Undo script.
	 *
	 * @param string $endpoint Endpoint key.
	 * @return bool
	 */
	private function visit_loads_undo( $endpoint ) {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A new page starts with no scripts.

		$this->go_to( get_permalink( storesuite_get_option_by_key( 'storesuite_dashboard_page_id' ) ) );
		$GLOBALS['wp']->query_vars[ $endpoint ] = '';
		storesuite_is_dashboard_page( true );
		do_action( 'wp_enqueue_scripts' );

		return wp_script_is( 'storesuite-edit-history', 'enqueued' );
	}

	public function test_the_undo_script_loads_where_an_edit_can_be_undone() {
		$this->assertTrue( $this->visit_loads_undo( 'edit-history' ) );
		$this->assertTrue( $this->visit_loads_undo( 'products' ) );
		$this->assertTrue( $this->visit_loads_undo( 'orders' ) );
		$this->assertFalse( $this->visit_loads_undo( 'coupons' ) );

		$this->sign_in_as_staff( 'products.view', 'products.edit', 'orders.view' );
		$this->assertTrue( $this->visit_loads_undo( 'products' ) );
		$this->assertFalse( $this->visit_loads_undo( 'orders' ) );

		$this->sign_in_as_staff( 'orders.view', 'orders.edit', 'products.view' );
		$this->assertTrue( $this->visit_loads_undo( 'orders' ) );
		$this->assertFalse( $this->visit_loads_undo( 'products' ) );
	}
}
