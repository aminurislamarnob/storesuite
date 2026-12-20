<?php
/**
 * Column manager tests: each user shows and hides a list's columns (#379, #380).
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ListTable;

use PluginizeLab\StoreSuite\Assets;
use PluginizeLab\StoreSuite\Integration\ShipmentTrackingIntegration;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Sends the "Columns" menu's save request and reads the list the user then
 * gets.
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
	 * Forget the page a test visited, and the attribute it created.
	 */
	public function tear_down() {
		// WooCommerce 11.4 registers a new attribute's taxonomy at once, and WordPress keeps it between tests.
		if ( taxonomy_exists( 'pa_colour' ) ) {
			unregister_taxonomy( 'pa_colour' );
		}
		$GLOBALS['wp_scripts']     = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Standard test-suite reset.
		$GLOBALS['wp']->query_vars = array();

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

		foreach ( array( 'products', 'orders', 'coupons', 'categories', 'tags', 'brands', 'returns' ) as $list ) {
			$this->assertTrue( $this->visit_loads_script( $list ), $list );
		}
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
	 * The lists besides Products that have the menu: list key, template, the
	 * menu's columns in table order (key => header) and the locked one.
	 *
	 * @return array
	 */
	public function provide_lists() {
		return array(
			'orders'     => array(
				'orders',
				'orders/orders',
				array(
					'order'    => 'Order',
					'status'   => 'Status',
					'total'    => 'Order Total',
					'items'    => 'Total Items',
					'customer' => 'Customer',
					'phone'    => 'Billing Phone',
					'date'     => 'Date',
				),
				'order',
			),
			'coupons'    => array(
				'coupons',
				'coupons/coupons',
				array(
					'code'        => 'Code',
					'type'        => 'Type',
					'amount'      => 'Amount',
					'description' => 'Description',
					'usage'       => 'Usage / Limit',
					'expiry'      => 'Expiry Date',
					'status'      => 'Status',
				),
				'code',
			),
			'categories' => array(
				'categories',
				'categories/categories',
				array(
					'image'       => 'Image',
					'name'        => 'Name',
					'description' => 'Description',
					'parent'      => 'Parent',
					'slug'        => 'Slug',
					'count'       => 'Count',
				),
				'name',
			),
			'tags'       => array(
				'tags',
				'tags/tags',
				array(
					'name'        => 'Name',
					'description' => 'Description',
					'slug'        => 'Slug',
					'count'       => 'Count',
				),
				'name',
			),
			'brands'     => array(
				'brands',
				'brands/brands',
				array(
					'image'       => 'Image',
					'name'        => 'Name',
					'description' => 'Description',
					'parent'      => 'Parent',
					'slug'        => 'Slug',
					'count'       => 'Count',
				),
				'name',
			),
		);
	}

	/**
	 * @dataProvider provide_lists
	 *
	 * @param string   $list     List key.
	 * @param string   $template List template.
	 * @param string[] $columns  Column key => header.
	 * @param string   $locked   Key of the column that identifies a row.
	 */
	public function test_every_list_offers_its_own_columns_with_the_identifying_one_locked( $list, $template, array $columns, $locked ) {
		// The Shipment Tracking integration adds a column when its plugin is loaded.
		remove_all_filters( 'storesuite_order_list_columns' );
		$this->create_list_items();
		$page = $this->page( $template );

		$this->assertSame( array_values( $columns ), $this->texts( $page, '//*[@data-list="' . $list . '"]//label' ) );
		$this->assertSame( array( $columns[ $locked ] ), $this->texts( $page, '//*[@data-list="' . $list . '"]//label[.//input[@disabled]]' ) );
		$this->assertSame( array_values( $columns ), $this->texts( $page, '//*[@data-list="' . $list . '"]//label[.//input[@checked]]' ) );
		$this->assertSame(
			array_values( $columns ),
			array_values( array_diff( $this->texts( $page, '//table/thead//th' ), array( '', 'Actions' ) ) ),
			'The menu covers every column but the checkbox and Actions ones.'
		);
		$this->assertSame( array(), $this->hidden_headers( $page ) );
	}

	/**
	 * @dataProvider provide_lists
	 *
	 * @param string   $list     List key.
	 * @param string   $template List template.
	 * @param string[] $columns  Column key => header.
	 * @param string   $locked   Key of the column that identifies a row.
	 */
	public function test_each_column_of_every_list_is_hidden_on_its_own( $list, $template, array $columns, $locked ) {
		$this->create_list_items();

		foreach ( $columns as $key => $header ) {
			$response = $this->save( $list, array( $key ) );
			$page     = $this->page( $template );

			if ( $key === $locked ) {
				$this->assertSame( array(), $response['data']['hidden'] );
				$this->assertSame( array(), $this->hidden_headers( $page ) );
				$this->assertSame( array(), $this->hidden_positions( $page, '//table/tbody/tr[1]/td' ) );
				continue;
			}

			$this->assertSame( array( $key ), $response['data']['hidden'] );
			$this->assertSame( array( $header ), $this->hidden_headers( $page ) );
			$this->assertSame(
				$this->hidden_positions( $page, '//table/thead/tr/th' ),
				$this->hidden_positions( $page, '//table/tbody/tr[1]/td' ),
				$header . ' hides its own cell in a row.'
			);
		}
	}

	public function test_columns_an_extension_adds_to_the_orders_list_can_be_hidden() {
		$this->create_list_items();
		add_filter(
			'storesuite_order_list_columns',
			static function ( $columns ) {
				return $columns + array(
					'shipment_tracking' => 'Shipment Tracking',
					// The same key as the list's own Date column.
					'date'              => 'Delivery Date',
					'giftWrap'          => 'Gift Wrap',
				);
			}
		);

		$page  = $this->page( 'orders/orders' );
		$added = array( 'Shipment Tracking', 'Delivery Date', 'Gift Wrap' );
		$this->assertSame( $added, array_slice( $this->texts( $page, '//*[@data-list="orders"]//label' ), -3 ), 'After the list\'s own columns, as in the table.' );
		$this->assertSame( array( 'Order' ), $this->texts( $page, '//*[@data-list="orders"]//label[.//input[@disabled]]' ) );

		foreach ( array_merge( array( 'Date' ), $added ) as $header ) {
			$this->untick( $page, 'orders', $header );

			$visit = $this->page( 'orders/orders' );
			$this->assertSame( array( $header ), $this->hidden_headers( $visit ) );
			$this->assertSame(
				$this->hidden_positions( $visit, '//table/thead/tr/th' ),
				$this->hidden_positions( $visit, '//table/tbody/tr[1]/td' ),
				$header . ' hides its own cell in a row.'
			);
			$this->assertSame( array( $header ), $this->texts( $visit, '//*[@data-list="orders"]//label[.//input[not(@checked)]]' ) );
		}
	}

	public function test_the_shipment_tracking_column_can_be_hidden() {
		if ( ! ShipmentTrackingIntegration::is_ast_active() ) {
			$this->markTestSkipped( 'Advanced Shipment Tracking is not installed (set AST_DIR).' );
		}
		$this->create_list_items();

		$this->untick( $this->page( 'orders/orders' ), 'orders', 'Shipment Tracking' );

		$visit = $this->page( 'orders/orders' );
		$this->assertSame( array( 'Shipment Tracking' ), $this->hidden_headers( $visit ) );
		$this->assertSame(
			$this->hidden_positions( $visit, '//table/thead/tr/th' ),
			$this->hidden_positions( $visit, '//table/tbody/tr[1]/td' )
		);
	}

	public function test_each_list_keeps_its_own_choice_per_user() {
		$this->create_list_items();

		// Orders and coupons both have a Status column; categories and tags a Slug one.
		$this->save( 'orders', array( 'status', 'phone' ) );
		$this->save( 'coupons', array( 'amount' ) );
		$this->save( 'categories', array( 'slug' ) );

		$choices = array(
			'orders/orders'         => array( 'Status', 'Billing Phone' ),
			'coupons/coupons'       => array( 'Amount' ),
			'categories/categories' => array( 'Slug' ),
			'tags/tags'             => array(),
			'brands/brands'         => array(),
			'products/products'     => array(),
		);
		foreach ( $choices as $template => $hidden ) {
			$this->assertSame( $hidden, $this->hidden_headers( $this->page( $template ) ), $template );
		}

		// Showing one list's columns again leaves the others as they were.
		$this->save( 'orders', array() );
		$this->assertSame( array(), $this->hidden_headers( $this->page( 'orders/orders' ) ) );
		$this->assertSame( array( 'Amount' ), $this->hidden_headers( $this->page( 'coupons/coupons' ) ) );

		wp_set_current_user( $this->admin_id );
		$this->assertSame( array(), $this->hidden_headers( $this->page( 'coupons/coupons' ) ) );
	}

	/**
	 * @dataProvider provide_lists
	 *
	 * @param string   $list     List key, which is also its permission area.
	 * @param string   $template List template.
	 * @param string[] $columns  Column key => header.
	 */
	public function test_staff_save_a_lists_choice_with_view_on_its_area( $list, $template, array $columns ) {
		$this->create_list_items();
		$column = array_key_last( $columns );

		$this->sign_in_as_staff( $list . '.view' );
		$this->assertSame( array( $column ), $this->save( $list, array( $column ) )['data']['hidden'] );
		$this->assertSame( array( $columns[ $column ] ), $this->hidden_headers( $this->page( $template ) ) );

		$every_list = array( 'products.view', 'orders.view', 'coupons.view', 'categories.view', 'tags.view', 'brands.view', 'attributes.view' );
		$this->sign_in_as_staff( ...array_diff( $every_list, array( $list . '.view' ) ) );
		$this->assertSame( 'storesuite_forbidden', $this->save( $list, array( $column ) )['data']['code'] );
	}

	public function test_the_attribute_lists_have_no_menu() {
		wc_create_attribute( array( 'name' => 'Colour' ) );

		$this->assertFalse( $this->save( 'attributes', array( 'slug' ) )['success'] );
		$this->assertStringNotContainsString( 'storesuite-column-manager', $this->markup( 'attributes/attributes' ) );
		$this->assertFalse( $this->visit_loads_script( 'attributes' ) );
		$this->assertFalse( $this->visit_loads_script( 'attribute-terms' ) );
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
	 * Save what the menu's script sends once only the named column is
	 * unticked.
	 *
	 * @param \DOMXPath $page   Page with the menu.
	 * @param string    $list   List key.
	 * @param string    $column The column's name in the menu.
	 */
	private function untick( \DOMXPath $page, $list, $column ) {
		$checkbox = $page->query( '//*[@data-list="' . $list . '"]//label[normalize-space()="' . $column . '"]//input' )->item( 0 );

		$this->assertTrue( $this->save( $list, array( $checkbox->getAttribute( 'value' ) ) )['success'] );
	}

	/**
	 * The Products list as the current user sees it.
	 *
	 * @return \DOMXPath
	 */
	private function products_list() {
		return $this->page( 'products/products' );
	}

	/**
	 * A list as the current user sees it.
	 *
	 * @param string $template List template.
	 * @return \DOMXPath
	 */
	private function page( $template ) {
		return $this->parse( $this->markup( $template ) );
	}

	/**
	 * A list's markup as the current user gets it.
	 *
	 * @param string $template List template.
	 * @return string
	 */
	private function markup( $template ) {
		ob_start();
		storesuite_get_template_part( $template );

		return ob_get_clean();
	}

	/**
	 * A row for each list the Products list's product does not fill.
	 */
	private function create_list_items() {
		$coupon = new \WC_Coupon();
		$coupon->set_code( 'spring10' );
		$coupon->save();

		wc_create_order();
		foreach ( array( 'product_cat', 'product_tag', 'product_brand' ) as $taxonomy ) {
			self::factory()->term->create( array( 'taxonomy' => $taxonomy ) );
		}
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

	/**
	 * Which of the cells in a table row the server hid, counted from 0.
	 *
	 * @param \DOMXPath $page  Page.
	 * @param string    $cells XPath query for the row's cells.
	 * @return int[]
	 */
	private function hidden_positions( \DOMXPath $page, $cells ) {
		$positions = array();
		foreach ( $page->query( $cells ) as $position => $cell ) {
			if ( $cell->hasAttribute( 'hidden' ) ) {
				$positions[] = $position;
			}
		}

		return $positions;
	}
}
