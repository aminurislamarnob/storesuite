<?php
/**
 * Column manager tests: each user shows and hides a list's columns (#379).
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ListTable;

use PluginizeLab\StoreSuite\Assets;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Sends the "Columns" menu's save request and reads the Products list the
 * user then gets.
 */
class ColumnManagerTest extends StoreSuiteAjaxTestCase {

	/**
	 * The Products list's columns the menu manages, in table order.
	 */
	const PRODUCT_COLUMNS = array( 'Image', 'Name', 'Category', 'Status', 'SKU', 'Stock', 'Price', 'Type' );

	/**
	 * A product on the list.
	 *
	 * @var int
	 */
	private $product_id;

	/**
	 * Sign in as a store owner with a product to list.
	 */
	public function set_up() {
		parent::set_up();
		$this->create_dashboard_page();
		$this->create_storesuite_users();

		$product = new \WC_Product_Simple();
		$product->set_name( 'Blue Mug' );
		$product->set_sku( 'MUG-1' );
		$product->save();
		$this->product_id = $product->get_id();

		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * Forget the page a test visited.
	 */
	public function tear_down() {
		$this->go_to( home_url( '/' ) );
		storesuite_is_dashboard_page( true );
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Standard test-suite reset.

		parent::tear_down();

		pluginizelab_storesuite()->get_storesuite_query()->init_query_vars();
	}

	public function test_the_menu_lists_every_column_shown_with_the_name_locked() {
		$list = $this->products_list();

		$this->assertSame( self::PRODUCT_COLUMNS, $this->texts( $list, '//*[@data-list="products"]//label' ) );
		$this->assertSame( self::PRODUCT_COLUMNS, $this->texts( $list, '//*[@data-list="products"]//label[.//input[@type="checkbox"][@checked]]' ) );
		$this->assertSame( array( 'Name' ), $this->texts( $list, '//*[@data-list="products"]//label[.//input[@disabled]]' ) );
		$this->assertSame( array(), $this->hidden_headers( $list ) );
		$this->assertSame( array(), $this->hidden_cells( $list ) );
	}

	public function test_hidden_columns_are_rendered_hidden_on_the_next_visit() {
		$response = $this->save( 'products', array( 'sku', 'price' ) );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( array( 'sku', 'price' ), $response['data']['hidden'] );

		$list = $this->products_list();
		$this->assertSame( array( 'SKU', 'Price' ), $this->hidden_headers( $list ) );
		$this->assertSame( array( 'SKU', 'Price' ), $this->hidden_cells( $list ) );
		$this->assertSame( array( 'SKU', 'Price' ), $this->texts( $list, '//*[@data-list="products"]//label[.//input[not(@checked)]]' ) );
	}

	public function test_unknown_and_locked_columns_are_not_saved() {
		$response = $this->save( 'products', array( 'name', 'cb', 'actions', 'sku', 'sku', 'no-such-column' ) );

		$this->assertSame( array( 'sku' ), $response['data']['hidden'] );
		$this->assertSame( array( 'SKU' ), $this->hidden_headers( $this->products_list() ) );
	}

	public function test_an_unknown_list_is_refused() {
		$response = $this->save( 'no-such-list', array( 'sku' ) );

		$this->assertFalse( $response['success'] );
	}

	public function test_saving_no_hidden_column_shows_them_all_again() {
		$this->save( 'products', array( 'sku', 'price' ) );
		$response = $this->save( 'products', array() );

		$this->assertTrue( $response['success'] );
		$this->assertSame( array(), $response['data']['hidden'] );
		$this->assertSame( array(), $this->hidden_headers( $this->products_list() ) );
	}

	public function test_the_choice_is_each_users_own() {
		$this->save( 'products', array( 'sku' ) );

		wp_set_current_user( $this->admin_id );
		$this->assertSame( array(), $this->hidden_headers( $this->products_list() ) );

		$this->save( 'products', array( 'type' ) );
		$this->assertSame( array( 'Type' ), $this->hidden_headers( $this->products_list() ) );

		wp_set_current_user( $this->shop_manager_id );
		$this->assertSame( array( 'SKU' ), $this->hidden_headers( $this->products_list() ) );
	}

	public function test_a_row_redrawn_by_quick_edit_keeps_its_hidden_cells() {
		$this->save( 'products', array( 'sku', 'stock' ) );

		$response = $this->do_ajax(
			'storesuite_product_quick_edit',
			array(
				'data' => array(
					'ID'                           => $this->product_id,
					'post_title'                   => 'Green Mug',
					'post_status'                  => 'publish',
					'chosen_product_cat'           => array( (int) get_option( 'default_product_cat' ) ),
					'woocommerce_quick_edit'       => '1',
					'woocommerce_quick_edit_nonce' => wp_create_nonce( 'woocommerce_quick_edit_nonce' ),
				),
			)
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertStringContainsString( 'Green Mug', $response['data']['row'] );
		$this->assertSame( array( 'SKU', 'Stock' ), $this->hidden_cells( $this->parse( '<table>' . $response['data']['row'] . '</table>' ) ) );
	}

	public function test_the_menus_script_loads_on_every_registered_list() {
		add_filter( 'storesuite_list_columns', array( $this, 'add_vendor_column_and_returns_list' ) );
		add_filter(
			'storesuite_query_var_filter',
			static function ( $query_vars ) {
				return $query_vars + array( 'returns' => 'returns' );
			}
		);
		pluginizelab_storesuite()->get_storesuite_query()->init_query_vars();

		$this->assertTrue( $this->visit_loads_script( 'products' ) );
		$this->assertTrue( $this->visit_loads_script( 'returns' ) );
		$this->assertFalse( $this->visit_loads_script( 'add-new-product' ) );
	}

	public function test_extensions_add_columns_and_lists() {
		add_filter( 'storesuite_list_columns', array( $this, 'add_vendor_column_and_returns_list' ) );

		$this->assertSame(
			array_merge( self::PRODUCT_COLUMNS, array( 'Vendor' ) ),
			$this->texts( $this->products_list(), '//*[@data-list="products"]//label' )
		);
		$this->assertSame( array( 'vendor' ), $this->save( 'products', array( 'vendor' ) )['data']['hidden'] );
		$this->assertSame( array( 'reason' ), $this->save( 'returns', array( 'reason', 'vendor' ) )['data']['hidden'] );

		ob_start();
		storesuite_get_template_part( 'shared/column-manager', '', array( 'list' => 'returns' ) );
		$menu = $this->parse( ob_get_clean() );
		$this->assertSame( array( 'Return', 'Reason' ), $this->texts( $menu, '//*[@data-list="returns"]//label' ) );
		$this->assertSame( array( 'Return' ), $this->texts( $menu, '//label[.//input[@checked]]' ) );
	}

	public function test_an_added_list_is_saved_with_view_on_its_own_area() {
		add_filter( 'storesuite_list_columns', array( $this, 'add_vendor_column_and_returns_list' ) );

		$this->sign_in_as_staff( 'products.view' );
		$this->assertTrue( $this->save( 'products', array( 'sku' ) )['success'] );
		$this->assertSame( 'storesuite_forbidden', $this->save( 'returns', array( 'reason' ) )['data']['code'] );

		$this->sign_in_as_staff( 'orders.view' );
		$this->assertTrue( $this->save( 'returns', array( 'reason' ) )['success'] );
		$this->assertSame( 'storesuite_forbidden', $this->save( 'products', array( 'sku' ) )['data']['code'] );
	}

	public function test_a_stored_column_that_is_gone_or_locked_now_is_ignored() {
		add_filter( 'storesuite_list_columns', array( $this, 'add_vendor_column_and_returns_list' ) );
		$this->save( 'products', array( 'sku', 'price', 'vendor' ) );
		remove_filter( 'storesuite_list_columns', array( $this, 'add_vendor_column_and_returns_list' ) );

		add_filter(
			'storesuite_list_columns',
			static function ( $lists ) {
				$lists['products']['columns']['price']['locked'] = true;
				return $lists;
			}
		);

		$list = $this->products_list();
		$this->assertSame( array( 'SKU' ), $this->hidden_headers( $list ) );
		$this->assertSame( array( 'SKU' ), $this->hidden_cells( $list ) );
		$this->assertSame( array( 'SKU' ), $this->texts( $list, '//*[@data-list="products"]//label[.//input[not(@checked)]]' ) );
	}

	/**
	 * Whether a dashboard page loads the menu's script.
	 *
	 * @param string $endpoint Endpoint key.
	 * @return bool
	 */
	private function visit_loads_script( $endpoint ) {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A new page starts with no scripts.

		$this->go_to( get_permalink( storesuite_get_option_by_key( 'storesuite_dashboard_page_id' ) ) );
		$GLOBALS['wp']->query_vars[ $endpoint ] = '';
		storesuite_is_dashboard_page( true );

		$assets = new Assets();
		$assets->register_all_scripts();
		$assets->enqueue_front_scripts();

		return wp_script_is( 'storesuite_column_manager_script', 'enqueued' );
	}

	/**
	 * An extension's Vendor column on the Products list, and a Returns list
	 * of its own that belongs to the orders area.
	 *
	 * @param array $lists Lists and their columns.
	 * @return array
	 */
	public function add_vendor_column_and_returns_list( $lists ) {
		$lists['products']['columns']['vendor'] = array( 'label' => 'Vendor' );
		$lists['returns']                       = array(
			'area'    => 'orders',
			'columns' => array(
				'return' => array(
					'label'  => 'Return',
					'locked' => true,
				),
				'reason' => array( 'label' => 'Reason' ),
			),
		);

		return $lists;
	}

	/**
	 * Send the menu's save request as the current user.
	 *
	 * @param string   $list   List key.
	 * @param string[] $hidden Keys of the unticked columns.
	 * @return array Decoded response.
	 */
	private function save( $list, array $hidden ) {
		return $this->do_ajax(
			'storesuite_save_list_columns',
			array(
				'list'   => $list,
				'hidden' => $hidden,
			)
		);
	}

	/**
	 * The Products list as the current user sees it.
	 *
	 * @return \DOMXPath
	 */
	private function products_list() {
		ob_start();
		storesuite_get_template_part( 'products/products' );

		return $this->parse( ob_get_clean() );
	}

	/**
	 * Markup to query.
	 *
	 * @param string $html Markup.
	 * @return \DOMXPath
	 */
	private function parse( $html ) {
		$document = new \DOMDocument();
		$errors   = libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $errors );

		return new \DOMXPath( $document );
	}

	/**
	 * The trimmed text of each matching element.
	 *
	 * @param \DOMXPath $page  Page.
	 * @param string    $query XPath query.
	 * @return string[]
	 */
	private function texts( \DOMXPath $page, $query ) {
		$texts = array();
		foreach ( $page->query( $query ) as $node ) {
			$texts[] = trim( $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		}

		return $texts;
	}

	/**
	 * The column headers the server hid.
	 *
	 * @param \DOMXPath $page Page.
	 * @return string[]
	 */
	private function hidden_headers( \DOMXPath $page ) {
		return $this->texts( $page, '//table/thead//th[@hidden]' );
	}

	/**
	 * The columns whose cell the server hid in the product's row.
	 *
	 * @param \DOMXPath $page Page.
	 * @return string[]
	 */
	private function hidden_cells( \DOMXPath $page ) {
		$titles = array();
		foreach ( $page->query( '//tr[@id="product-row-' . $this->product_id . '"]/td[@hidden]/@data-title' ) as $title ) {
			$titles[] = $title->value;
		}

		return $titles;
	}
}
