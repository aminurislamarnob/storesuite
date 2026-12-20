<?php
/**
 * Saved filters tests: each user keeps filters, search and sorting under a
 * name and applies them again (#381, #382).
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ListTable;

use PluginizeLab\StoreSuite\Assets;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Sends the "Saved filters" menu's requests and reads the Products or Orders
 * list the user then gets.
 */
class SavedFiltersTest extends StoreSuiteAjaxTestCase {

	/**
	 * The address before the test.
	 *
	 * @var array
	 */
	private $original_get;

	/**
	 * Sign in as a store owner.
	 */
	public function set_up() {
		parent::set_up();
		$this->original_get = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test setup.
		$this->create_dashboard_page();
		$this->set_permalink_structure( '/%postname%/' );
		$this->create_storesuite_users();
		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * Put the address back and forget the page a test visited.
	 */
	public function tear_down() {
		$_GET                      = $this->original_get;
		$GLOBALS['wp_scripts']     = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Standard test-suite reset.
		$GLOBALS['wp']->query_vars = array();
		parent::tear_down();
	}

	public function test_saved_filters_are_listed_in_the_menu_and_open_the_list_with_their_values() {
		$this->assertSame( array(), $this->menu( array() ) );

		$drafts = array(
			'search_by'   => 'mug & "cup" \\ 5',
			'post_status' => 'draft',
			'price_max'   => '0',
			'orderby'     => 'price',
			'order'       => 'desc',
		);
		$this->assertTrue( $this->save( 'Cheap drafts', $drafts )['success'] );
		$this->assertTrue( $this->save( 'New this year', array( 'date_from' => '2026-01-01' ) )['success'] );

		$menu = $this->menu( array() );
		$this->assertSame( array( 'Cheap drafts', 'New this year' ), array_keys( $menu ) );
		$this->assertSame( strtok( storesuite_get_navigation_url( 'products' ), '?' ), strtok( $menu['Cheap drafts']['url'], '?' ) );
		$this->assertSame( $drafts, $this->address_of( $menu['Cheap drafts'] ) );
		$this->assertSame( array( 'date_from' => '2026-01-01' ), $this->address_of( $menu['New this year'] ) );
	}

	public function test_only_values_the_list_knows_and_can_use_are_saved() {
		$this->save(
			'Drafts',
			array(
				'post_status'  => 'draft',
				'price_min'    => 'cheap',
				'product_cat'  => '',
				'stock_status' => array( 'instock' ),
				'paged'        => '3',
				'updated'      => '5',
				'hidden'       => 'sku',
				'role'         => 'administrator',
			)
		);

		$this->assertSame( array( 'post_status' => 'draft' ), $this->address_of( $this->menu( array() )['Drafts'] ) );
	}

	public function test_a_filter_without_a_name_or_a_value_is_refused() {
		$this->assertSame( 'Enter a name.', $this->save( ' ', array( 'post_status' => 'draft' ) )['data']['error'] );
		$this->assertSame( 'There is no filter, search or sorting to save.', $this->save( 'Everything', array( 'post_status' => '' ) )['data']['error'] );
		$this->assertFalse( $this->save( 'Pages', array( 'paged' => '3' ) )['success'] );
		$this->assertSame( array(), $this->menu( array() ) );
	}

	public function test_a_name_is_used_once_per_list() {
		$this->add_returns_list();
		$this->save( 'Drafts', array( 'post_status' => 'draft' ) );

		$taken = 'You already have a saved filter with this name on this list. Choose another name.';
		$this->assertSame( $taken, $this->save( 'Drafts', array( 'post_status' => 'private' ) )['data']['error'] );
		$this->assertSame( $taken, $this->save( ' drafts ', array( 'post_status' => 'private' ) )['data']['error'] );
		$this->assertTrue( $this->save( 'Drafts', array( 'reason' => 'broken' ), 'returns' )['success'] );
		$this->assertTrue( $this->save( 'Old drafts', array( 'post_status' => 'draft' ) )['success'] );

		$menu = $this->menu( array() );
		$this->assertSame( array( 'Drafts', 'Old drafts' ), array_keys( $menu ) );
		$this->assertSame( array( 'post_status' => 'draft' ), $this->address_of( $menu['Drafts'] ) );
	}

	public function test_a_list_holds_twenty_saved_filters_per_user() {
		$this->add_returns_list();
		for ( $number = 1; $number <= 20; $number++ ) {
			$this->assertTrue( $this->save( "Filter $number", array( 'price_min' => (string) $number ) )['success'] );
		}

		$this->assertSame(
			'You already have 20 saved filters on this list. Delete one to save another.',
			$this->save( 'One too many', array( 'price_min' => '21' ) )['data']['error']
		);
		$this->assertCount( 20, $this->menu( array() ) );

		$this->assertTrue( $this->save( 'Broken', array( 'reason' => 'broken' ), 'returns' )['success'], 'Another list has its own twenty.' );
		wp_set_current_user( $this->admin_id );
		$this->assertTrue( $this->save( 'Filter 1', array( 'price_min' => '1' ) )['success'], 'Another user has their own twenty.' );
	}

	/**
	 * Register an extension's Returns list, which belongs to the orders area.
	 */
	private function add_returns_list() {
		add_filter(
			'storesuite_saved_filter_lists',
			static function ( $lists ) {
				$lists['returns'] = array(
					'area'   => 'orders',
					'values' => static function ( $query ) {
						return array( 'reason' => isset( $query['reason'] ) ? sanitize_text_field( $query['reason'] ) : '' );
					},
				);

				return $lists;
			}
		);
	}

	public function test_saving_is_offered_while_a_filter_search_or_sort_value_is_active() {
		$this->assertNull( $this->save_form( array() ) );
		$this->assertNull( $this->save_form( array( 'paged' => '2' ) ), 'A page number is not a filter.' );
		$this->assertNull( $this->save_form( array( 'post_status' => '' ) ), 'The filter drawer sends its empty fields too.' );
		$this->assertNull( $this->save_form( array( 'price_min' => 'cheap' ) ), 'The list ignores this value.' );

		$this->assertSame( array( 'post_status' => 'draft' ), $this->save_form( array( 'post_status' => 'draft' ) ) );
		$this->assertSame( array( 'search_by' => 'mug "blue"' ), $this->save_form( array( 'search_by' => 'mug "blue"' ) ) );
		$this->assertSame(
			array(
				'orderby' => 'price',
				'order'   => 'asc',
			),
			$this->save_form( array( 'orderby' => 'price' ) )
		);
	}

	public function test_a_saved_filter_is_marked_while_its_values_are_active() {
		$drafts = array(
			'post_status' => 'draft',
			'orderby'     => 'price',
			'order'       => 'asc',
		);
		$this->save( 'Drafts by price', $drafts );
		$this->save( 'Drafts', array( 'post_status' => 'draft' ) );

		$this->assertSame( array(), $this->marked( array() ) );
		$this->assertSame( array( 'Drafts by price' ), $this->marked( $drafts ) );
		$this->assertSame( array( 'Drafts by price' ), $this->marked( array_reverse( $drafts ) + array( 'paged' => '2' ) ) );
		$this->assertSame( array( 'Drafts' ), $this->marked( array( 'post_status' => 'draft' ) + array( 'search_by' => '' ) ) );
		$this->assertSame( array(), $this->marked( $drafts + array( 'price_min' => '5' ) ) );
	}

	/**
	 * The values the menu offers to save.
	 *
	 * @param array  $query Query values of the list's address.
	 * @param string $list  List key.
	 * @return array|null Address key => value, or null when saving is not offered.
	 */
	private function save_form( array $query, $list = 'products' ) {
		$page = $this->list_page( $query, $list );
		$form = $page->query( '//*[@data-list="' . $list . '"]//form' )->item( 0 );
		if ( ! $form ) {
			return null;
		}

		$this->assertSame( 'Save current filters', trim( $page->query( './/button[@type="submit"]', $form )->item( 0 )->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		$values = array();
		foreach ( $page->query( './/input[@type="hidden"]', $form ) as $input ) {
			$values[ preg_replace( '/^filters\[(.+)\]$/', '$1', $input->getAttribute( 'name' ) ) ] = $input->getAttribute( 'value' );
		}

		return $values;
	}

	/**
	 * Names of the saved filters marked as active.
	 *
	 * @param array  $query Query values of the list's address.
	 * @param string $list  List key.
	 * @return string[]
	 */
	private function marked( array $query, $list = 'products' ) {
		return array_keys( wp_list_filter( $this->menu( $query, $list ), array( 'active' => true ) ) );
	}

	public function test_saving_answers_with_the_new_menu_item_marked() {
		$this->save( 'Older', array( 'post_status' => 'private' ) );
		$response = $this->save( 'Drafts <now>', array( 'post_status' => 'draft' ) );

		$item = $this->parse( $response['data']['item'] );
		$this->assertSame( 1, $item->query( '//li[@data-saved-filter]' )->length );
		$this->assertSame( 'Drafts', trim( $item->query( '//li/a[@aria-current="true"]' )->item( 0 )->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		$this->assertSame( 'Delete saved filter Drafts', $item->query( '//li/button' )->item( 0 )->getAttribute( 'aria-label' ) );
	}

	public function test_a_saved_filter_can_be_deleted() {
		$this->add_returns_list();
		$this->save( 'Drafts', array( 'post_status' => 'draft' ) );
		$this->save( 'Private', array( 'post_status' => 'private' ) );
		$id = $this->menu( array() )['Drafts']['id'];

		$this->delete( $id, 'returns' );
		$this->assertSame( array( 'Drafts', 'Private' ), array_keys( $this->menu( array() ) ), 'Only its own list can delete it.' );

		$this->assertTrue( $this->delete( $id )['success'] );
		$this->assertSame( array( 'Private' ), array_keys( $this->menu( array() ) ) );
		$this->assertTrue( $this->delete( $id )['success'], 'It is gone, as asked.' );
		$this->assertTrue( $this->save( 'Drafts', array( 'post_status' => 'draft' ) )['success'], 'Its name is free again.' );
	}

	public function test_saved_filters_are_private_to_the_user_who_made_them() {
		$this->save( 'Drafts', array( 'post_status' => 'draft' ) );
		$id = $this->menu( array() )['Drafts']['id'];

		wp_set_current_user( $this->admin_id );
		$this->assertSame( array(), $this->menu( array() ) );
		$this->assertTrue( $this->save( 'Drafts', array( 'post_status' => 'private' ) )['success'], 'Names are per user.' );
		$this->delete( $id );
		$this->assertSame( array( 'post_status' => 'private' ), $this->address_of( $this->menu( array() )['Drafts'] ) );

		wp_set_current_user( $this->shop_manager_id );
		$this->assertSame( array( 'post_status' => 'draft' ), $this->address_of( $this->menu( array() )['Drafts'] ) );
	}

	/**
	 * Delete a saved filter as the current user.
	 *
	 * @param string $id   Saved filter ID.
	 * @param string $list List key.
	 * @return array Decoded response.
	 */
	private function delete( $id, $list = 'products' ) {
		return $this->do_ajax(
			'storesuite_delete_list_filter',
			array(
				'list' => $list,
				'id'   => $id,
			)
		);
	}

	public function test_a_saved_filter_with_values_that_are_gone_opens_the_list_with_the_rest() {
		$category = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$brand    = self::factory()->term->create( array( 'taxonomy' => 'product_brand' ) );
		$mug      = new \WC_Product_Simple();
		$mug->set_props(
			array(
				'name'   => 'Draft Mug',
				'status' => 'draft',
			)
		);
		$mug->save();
		$this->save(
			'Branded drafts',
			array(
				'product_cat'   => (string) $category,
				'product_brand' => (string) $brand,
				'post_status'   => 'draft',
			)
		);
		$this->save( 'Category', array( 'product_cat' => (string) $category ) );
		$this->assertSame( array( 'Category' ), $this->marked( array( 'product_cat' => (string) $category ) ) );

		wp_delete_term( $category, 'product_cat' );
		wp_delete_term( $brand, 'product_brand' );

		$address = $this->address_of( $this->menu( array() )['Branded drafts'] );
		$this->assertSame( 1, $this->list_page( $address )->query( '//tr[@id="product-row-' . $mug->get_id() . '"]' )->length );
		$this->assertSame( array( 'Branded drafts' ), $this->marked( $address ) );
		$this->assertSame( array(), $this->marked( $this->address_of( $this->menu( array() )['Category'] ) ), 'The whole list is no saved filter.' );
	}

	public function test_a_saved_filter_leaves_the_columns_as_they_are() {
		$this->do_ajax(
			'storesuite_save_list_columns',
			array(
				'list'   => 'products',
				'hidden' => array( 'sku' ),
			)
		);
		( new \WC_Product_Simple() )->save();
		$this->save( 'Any price', array( 'orderby' => 'price' ) );
		$this->do_ajax( 'storesuite_save_list_columns', array( 'list' => 'products' ) );

		$list = $this->list_page( $this->address_of( $this->menu( array() )['Any price'] ) );
		$this->assertSame( 1, $list->query( '//th[@data-list-column="products.sku"]' )->length );
		$this->assertSame( 0, $list->query( '//th[@hidden]' )->length );
	}

	public function test_an_added_list_is_used_with_view_on_its_own_area() {
		$this->add_returns_list();

		$this->sign_in_as_staff( 'products.view' );
		$this->assertTrue( $this->save( 'Drafts', array( 'post_status' => 'draft' ) )['success'] );
		$this->assertSame( array( 'Drafts' ), array_keys( $this->menu( array() ) ) );
		$this->assertSame( 'storesuite_forbidden', $this->save( 'Broken', array( 'reason' => 'broken' ), 'returns' )['data']['code'] );
		$this->assertSame( 'storesuite_forbidden', $this->delete( 'any', 'returns' )['data']['code'] );

		$this->sign_in_as_staff( 'orders.view' );
		$this->assertTrue( $this->save( 'Broken', array( 'reason' => 'broken' ), 'returns' )['success'] );
		$this->assertSame( 'storesuite_forbidden', $this->save( 'Drafts', array( 'post_status' => 'draft' ) )['data']['code'] );
	}

	public function test_an_unknown_list_is_refused() {
		$this->assertFalse( $this->save( 'Drafts', array( 'post_status' => 'draft' ), 'no-such-list' )['success'] );
		$this->assertFalse( $this->delete( 'any', 'no-such-list' )['success'] );
	}

	public function test_the_menus_script_loads_on_its_lists_only() {
		$this->assertTrue( $this->visit_loads_script( 'products' ) );
		$this->assertTrue( $this->visit_loads_script( 'orders' ) );
		$this->assertFalse( $this->visit_loads_script( 'add-new-product' ) );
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

		return wp_script_is( 'storesuite_saved_filters_script', 'enqueued' );
	}

	public function test_an_orders_saved_filter_holds_every_order_filter() {
		$values = array(
			'search_by'       => 'mug & "cup" \\ 5',
			'search-filter'   => 'products',
			'order_status'    => 'processing',
			'_customer_user'  => (string) $this->customer_id,
			'order_channel'   => 'checkout,store-api',
			'date_from'       => '2026-01-01',
			'date_to'         => '2026-01-31',
			'payment_method'  => 'cod',
			'shipping_method' => 'flat_rate',
			'coupon_code'     => 'café 50%ab',
		);

		$this->assertSame( $values, $this->save_form( $values, 'orders' ) );
		$this->assertTrue( $this->save( 'January', $values, 'orders' )['success'] );

		$menu = $this->menu( array(), 'orders' );
		$this->assertSame( array( 'January' ), array_keys( $menu ) );
		$this->assertSame( strtok( storesuite_get_navigation_url( 'orders' ), '?' ), strtok( $menu['January']['url'], '?' ) );
		$this->assertSame( $values, $this->address_of( $menu['January'] ) );
		$this->assertSame( array( 'January' ), $this->marked( $values, 'orders' ) );
		$this->assertSame( array(), $this->menu( array() ), 'The Products list has its own saved filters.' );
	}

	public function test_where_to_search_is_kept_with_a_search_only() {
		$this->assertNull( $this->save_form( array( 'search-filter' => 'products' ), 'orders' ), 'The search form always sends it.' );
		$this->assertSame(
			'There is no filter, search or sorting to save.',
			$this->save( 'Products', array( 'search-filter' => 'products' ), 'orders' )['data']['error']
		);
		$processing = array( 'order_status' => 'processing' );
		$this->assertSame( $processing, $this->save_form( $processing + array( 'search-filter' => 'products' ), 'orders' ) );

		$everywhere = array(
			'search_by'     => 'mug',
			'search-filter' => 'all',
		);
		$this->assertSame( $everywhere, $this->save_form( array( 'search_by' => 'mug' ), 'orders' ), 'An address without it searches everywhere.' );
		$this->assertSame( $everywhere, $this->save_form( array( 'search-filter' => 'shoe_size' ) + $everywhere, 'orders' ) );
		$this->assertNull( $this->save_form( array( 'search_by' => '0' ), 'orders' ), 'The list ignores this search.' );
	}

	public function test_a_filter_saved_from_an_old_month_link_keeps_its_days() {
		$february = array(
			'date_from' => '2026-02-01',
			'date_to'   => '2026-02-28',
		);
		$this->assertSame( $february, $this->save_form( array( 'm' => '202602' ), 'orders' ) );
		$this->assertNull( $this->save_form( array( 'm' => '0' ), 'orders' ), 'Every month.' );
		$until_march = array( 'date_to' => '2026-03-05' );
		$this->assertSame( $until_march, $this->save_form( $until_march + array( 'm' => '202602' ), 'orders' ), 'A date range takes the place of the month.' );

		$this->save( 'February', $this->save_form( array( 'm' => '202602' ), 'orders' ), 'orders' );
		$this->assertSame( array( 'February' ), $this->marked( array( 'm' => '202602' ), 'orders' ) );
		$this->assertSame( $february, $this->address_of( $this->menu( array(), 'orders' )['February'] ) );
	}

	public function test_the_name_and_limit_rules_count_the_orders_list_on_its_own() {
		$this->save( 'Mine', array( 'post_status' => 'draft' ) );
		for ( $number = 1; $number <= 20; $number++ ) {
			$this->assertTrue( $this->save( 1 === $number ? 'Mine' : "Filter $number", array( 'search_by' => "Mug $number" ), 'orders' )['success'] );
		}

		$this->assertSame(
			'You already have a saved filter with this name on this list. Choose another name.',
			$this->save( 'mine', array( 'order_status' => 'processing' ), 'orders' )['data']['error']
		);
		$this->assertSame(
			'You already have 20 saved filters on this list. Delete one to save another.',
			$this->save( 'One too many', array( 'order_status' => 'processing' ), 'orders' )['data']['error']
		);
		$this->assertTrue( $this->save( 'Private', array( 'post_status' => 'private' ) )['success'], 'The Products list has room.' );

		$menu = $this->menu( array(), 'orders' );
		$this->assertCount( 20, $menu );
		$this->assertTrue( $this->delete( $menu['Mine']['id'], 'orders' )['success'] );
		$this->assertCount( 19, $this->menu( array(), 'orders' ) );
		$this->assertSame( array( 'Mine', 'Private' ), array_keys( $this->menu( array() ) ) );
	}

	public function test_saving_and_deleting_on_the_orders_list_need_orders_view() {
		$processing = array( 'order_status' => 'processing' );

		$this->sign_in_as_staff( 'orders.view' );
		$this->assertTrue( $this->save( 'Processing', $processing, 'orders' )['success'] );
		$this->assertTrue( $this->delete( $this->menu( array(), 'orders' )['Processing']['id'], 'orders' )['success'] );
		$this->assertSame( array(), $this->menu( array(), 'orders' ) );

		$this->sign_in_as_staff( 'products.view' );
		$this->assertSame( 'storesuite_forbidden', $this->save( 'Processing', $processing, 'orders' )['data']['code'] );
		$this->assertSame( 'storesuite_forbidden', $this->delete( 'any', 'orders' )['data']['code'] );
	}

	public function test_staff_save_and_apply_a_customer_under_the_customer_filters_own_rule() {
		$processing  = array( 'order_status' => 'processing' );
		$by_owner    = array( '_customer_user' => (string) $this->shop_manager_id );
		$by_customer = array( '_customer_user' => (string) $this->customer_id );
		$owners      = $this->create_order( 'processing', $this->shop_manager_id );
		$customers   = $this->create_order( 'processing', $this->customer_id );
		$this->create_order( 'completed', $this->customer_id );

		$this->assertTrue( $this->save( 'Owner', $by_owner, 'orders' )['success'], 'Store owners filter by any account.' );

		$this->sign_in_as_staff( 'orders.view' );
		$this->assertNull( $this->save_form( $by_owner, 'orders' ) );
		$this->assertFalse( $this->save( 'Owner', $by_owner, 'orders' )['success'] );
		$this->save( 'Processing', $processing + $by_owner, 'orders' );
		$this->assertSame( $processing, $this->address_of( $this->menu( array(), 'orders' )['Processing'] ), 'Only a customer account is saved.' );

		$this->save( 'Customer', $processing + $by_customer, 'orders' );
		$address = $this->address_of( $this->menu( array(), 'orders' )['Customer'] );
		$this->assertSame( array( $customers ), $this->listed_orders( $address ) );
		$this->assertSame( array( 'Customer' ), $this->marked( $address, 'orders' ) );

		get_userdata( $this->customer_id )->set_role( 'shop_manager' );
		$this->assertSame( array( $owners, $customers ), $this->listed_orders( $address ), 'The account is not a customer any more.' );
		$this->assertSame( array( 'Processing', 'Customer' ), $this->marked( $address, 'orders' ) );
	}

	public function test_an_orders_saved_filter_with_values_that_are_gone_opens_the_list_with_the_rest() {
		$add_status = static function ( $statuses ) {
			return $statuses + array( 'wc-packed' => 'Packed' );
		};
		add_filter( 'wc_order_statuses', $add_status );
		$order = $this->create_order( 'processing' );
		$this->save( 'Packed', array( 'order_status' => 'packed' ), 'orders' );
		$this->assertSame( array( 'Packed' ), $this->marked( array( 'order_status' => 'packed' ), 'orders' ) );
		$this->save(
			'This year',
			array(
				'order_status'   => 'packed',
				'_customer_user' => (string) $this->customer_id,
				'date_from'      => '2020-01-01',
			),
			'orders'
		);

		remove_filter( 'wc_order_statuses', $add_status );
		wp_delete_user( $this->customer_id );

		$address = $this->address_of( $this->menu( array(), 'orders' )['This year'] );
		$this->assertSame( array( $order ), $this->listed_orders( $address ) );
		$this->assertSame( array( 'This year' ), $this->marked( $address, 'orders' ) );
		$this->assertSame( array( 'date_from' => '2020-01-01' ), $this->save_form( $address, 'orders' ) );
		$this->assertSame( array(), $this->marked( $this->address_of( $this->menu( array(), 'orders' )['Packed'] ), 'orders' ), 'The whole list is no saved filter.' );
	}

	/**
	 * Create an order.
	 *
	 * @param string $status      Its status.
	 * @param int    $customer_id The account it belongs to.
	 * @return int Order ID.
	 */
	private function create_order( $status, $customer_id = 0 ) {
		return wc_create_order(
			array(
				'status'      => $status,
				'customer_id' => $customer_id,
			)
		)->get_id();
	}

	/**
	 * The orders the Orders list shows.
	 *
	 * @param array $query Query values of its address.
	 * @return int[] Order IDs, lowest first.
	 */
	private function listed_orders( array $query ) {
		$orders = array();
		foreach ( $this->list_page( $query, 'orders' )->query( '//a[@class="order-view"]' ) as $link ) {
			$orders[] = (int) ltrim( $link->textContent, '#' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		}
		sort( $orders );

		return $orders;
	}

	/**
	 * Save values of a list as the current user.
	 *
	 * @param string $name   Name for the saved filter.
	 * @param array  $values Address key => value.
	 * @param string $list   List key.
	 * @return array Decoded response.
	 */
	private function save( $name, array $values, $list = 'products' ) {
		return $this->do_ajax(
			'storesuite_save_list_filter',
			wp_slash(
				array(
					'list'    => $list,
					'name'    => $name,
					'filters' => $values,
				)
			)
		);
	}

	/**
	 * The saved filters in a list's menu.
	 *
	 * @param array  $query Query values of the list's address.
	 * @param string $list  List key.
	 * @return array<string,array{url:string,active:bool,id:string}> By name.
	 */
	private function menu( array $query, $list = 'products' ) {
		$page = $this->list_page( $query, $list );
		$menu = array();
		foreach ( $page->query( '//*[@data-list="' . $list . '"]//li[@data-saved-filter]' ) as $item ) {
			$link = $page->query( './/a', $item )->item( 0 );

			$menu[ trim( $link->textContent ) ] = array( // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
				'url'    => $link->getAttribute( 'href' ),
				'active' => 'true' === $link->getAttribute( 'aria-current' ),
				'id'     => $item->getAttribute( 'data-saved-filter' ),
			);
		}

		return $menu;
	}

	/**
	 * The query values in a saved filter's link.
	 *
	 * @param array $item Entry of menu().
	 * @return array
	 */
	private function address_of( array $item ) {
		wp_parse_str( (string) wp_parse_url( $item['url'], PHP_URL_QUERY ), $query );
		return $query;
	}

	/**
	 * A list as the current user sees it.
	 *
	 * @param array  $query Query values of its address.
	 * @param string $list  List key.
	 * @return \DOMXPath
	 */
	private function list_page( array $query, $list = 'products' ) {
		$_GET = wp_slash( $query );
		ob_start();
		storesuite_get_template_part( "$list/$list" );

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
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR );

		return new \DOMXPath( $document );
	}
}
