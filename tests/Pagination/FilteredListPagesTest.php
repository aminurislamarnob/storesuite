<?php
/**
 * Filtered dashboard lists across pages: following a list's own page links
 * stays inside the filter, search and sort values of the first page.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Pagination;

use PluginizeLab\StoreSuite\Test\StoreSuiteFixtures;
use WP_UnitTestCase;

/**
 * Requests dashboard list pages the way a browser does and renders them.
 */
class FilteredListPagesTest extends WP_UnitTestCase {

	use StoreSuiteFixtures;

	/**
	 * A store owner on a site with pretty permalinks and two rows per page.
	 */
	public function set_up() {
		parent::set_up();
		$this->create_dashboard_page();
		$this->set_permalink_structure( '/%postname%/' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		foreach ( array( 'products', 'orders', 'coupons', 'categories', 'tags', 'brands' ) as $list ) {
			add_filter(
				"storesuite_{$list}_per_page",
				static function () {
					return 2;
				},
				99
			);
		}
	}

	/**
	 * Request a list page and render the list.
	 *
	 * @param string $url      Address to request.
	 * @param string $template List template.
	 * @return string
	 */
	private function visit( $url, $template ) {
		$this->go_to( $url );

		ob_start();
		storesuite_get_template_part( $template );
		return ob_get_clean();
	}

	/**
	 * Names of the rows a rendered list shows, in order.
	 *
	 * @param string $html Rendered list.
	 * @return string[]
	 */
	private function row_names( $html ) {
		preg_match_all( '/aria-label="Actions for ([^"]*)"/', $html, $matches );
		return $matches[1];
	}

	/**
	 * The address behind a page number of a rendered list, as a browser reads it.
	 *
	 * @param string $html        Rendered list.
	 * @param int    $page_number Page number.
	 * @return string
	 */
	private function page_link( $html, $page_number ) {
		$this->assertSame(
			1,
			preg_match( '/<a class="page-numbers" href="([^"]*)">' . $page_number . '<\/a>/', $html, $match ),
			"The list links to page {$page_number}."
		);
		return html_entity_decode( $match[1], ENT_QUOTES );
	}

	/**
	 * The address a browser goes to when a form of a rendered list is submitted.
	 *
	 * @param string $html     Rendered list.
	 * @param string $form     XPath of the form.
	 * @param array  $typed    Field name => value the user enters before submitting.
	 * @return string
	 */
	private function submit_form( $html, $form, array $typed = array() ) {
		$document = new \DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR );
		$xpath = new \DOMXPath( $document );
		$form  = $xpath->query( $form )->item( 0 );
		$this->assertNotNull( $form, 'The form is on the page.' );

		$values = array();
		foreach ( $xpath->query( './/input[@name]', $form ) as $input ) {
			$values[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
		}
		foreach ( $xpath->query( './/select[@name]', $form ) as $select ) {
			$chosen = $xpath->query( './/option[@selected]', $select )->item( 0 ) ?? $xpath->query( './/option', $select )->item( 0 );

			$values[ $select->getAttribute( 'name' ) ] = $chosen->getAttribute( 'value' );
		}

		$action = $form->getAttribute( 'action' );

		return strtok( '' === $action ? home_url( $_SERVER['REQUEST_URI'] ) : $action, '?' ) . '?' . http_build_query( array_merge( $values, $typed ) );
	}

	/**
	 * Enter a text in the toolbar's search field and submit it.
	 *
	 * @param string $html Rendered list.
	 * @param string $text Search text.
	 * @return string The address the browser goes to.
	 */
	private function search( $html, $text ) {
		return $this->submit_form( $html, '//form[contains(@class, "storesuite-search-form")]', array( 'search_by' => $text ) );
	}

	public function test_page_two_of_a_filtered_products_list_shows_only_matching_products() {
		foreach ( array( 'Mug One', 'Mug Two', 'Mug Three' ) as $name ) {
			self::factory()->product->create( array( 'name' => $name ) );
		}
		$sold_out = self::factory()->product->create( array( 'name' => 'Mug Sold Out' ) );
		$sold_out->set_stock_status( 'outofstock' );
		$sold_out->save();
		self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) );

		$page_one = $this->visit( storesuite_get_navigation_url( 'products' ) . '?search_by=mug&stock_status=instock', 'products/products' );
		$page_two = $this->visit( $this->page_link( $page_one, 2 ), 'products/products' );

		$this->assertCount( 2, $this->row_names( $page_one ) );
		$this->assertCount( 1, $this->row_names( $page_two ) );
		$this->assertEqualsCanonicalizing(
			array( 'Mug One', 'Mug Two', 'Mug Three' ),
			array_merge( $this->row_names( $page_one ), $this->row_names( $page_two ) )
		);
	}

	public function test_searching_the_products_list_keeps_its_filters_and_sorting() {
		foreach ( array( 'Mug One', 'Mug Two', 'Cap One', 'Cap Two' ) as $name ) {
			self::factory()->product->create( array( 'name' => $name ) );
		}
		$sold_out = self::factory()->product->create( array( 'name' => 'Mug Sold Out' ) );
		$sold_out->set_stock_status( 'outofstock' );
		$sold_out->save();

		$page_two = $this->visit( storesuite_get_navigation_url( 'products' ) . 'page/2/?stock_status=instock&orderby=title&order=desc', 'products/products' );
		$this->assertSame( array( 'Cap Two', 'Cap One' ), $this->row_names( $page_two ) );

		$found = $this->visit( $this->search( $page_two, 'mug' ), 'products/products' );
		$this->assertSame( array( 'Mug Two', 'Mug One' ), $this->row_names( $found ), 'The search starts at its first page, inside the filter and in the same order.' );

		$cleared = $this->visit( $this->search( $found, '' ), 'products/products' );
		$this->assertSame( array( 'Mug Two', 'Mug One' ), $this->row_names( $cleared ) );
		$this->assertCount( 2, $this->row_names( $this->visit( $this->page_link( $cleared, 2 ), 'products/products' ) ), 'Without the search the filter still applies.' );
	}

	public function test_searching_the_orders_list_keeps_its_filters() {
		$customer_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		$orders      = array();
		foreach ( array( 'Jane', 'Jane', 'Omar', 'Omar' ) as $index => $name ) {
			$order = self::factory()->order->create(
				array(
					'customer_id' => $customer_id,
					'status'      => 1 === $index ? 'completed' : 'processing',
				)
			);
			$order->set_billing_first_name( $name );
			$order->save();
			$orders[] = 'order #' . $order->get_order_number();
		}
		self::factory()->order->create();

		$page_two = $this->visit( storesuite_get_navigation_url( 'orders' ) . 'page/2/?order_status=processing&_customer_user=' . $customer_id, 'orders/orders' );
		$this->assertCount( 1, $this->row_names( $page_two ) );

		$found = $this->visit( $this->search( $page_two, 'Jane' ), 'orders/orders' );
		$this->assertSame( array( $orders[0] ), $this->row_names( $found ), 'The search starts at its first page, inside the filters.' );

		$cleared = $this->visit( $this->search( $found, '' ), 'orders/orders' );
		$listed  = array_merge( $this->row_names( $cleared ), $this->row_names( $this->visit( $this->page_link( $cleared, 2 ), 'orders/orders' ) ) );
		$this->assertEqualsCanonicalizing( array( $orders[0], $orders[2], $orders[3] ), $listed, 'Without the search the filters still apply.' );
	}

	public function test_a_coupon_code_stays_whole_through_the_search_and_page_links_of_the_orders_list() {
		$orders = array();
		foreach ( array( 'Jane', 'Omar', 'Jane', 'Jane' ) as $name ) {
			$item = new \WC_Order_Item_Coupon();
			$item->set_code( '50%cash' );
			$order = self::factory()->order->create();
			$order->set_billing_first_name( $name );
			$order->add_item( $item );
			$order->save();
			$orders[] = 'order #' . $order->get_order_number();
		}
		self::factory()->order->create();

		$list  = $this->visit( storesuite_get_navigation_url( 'orders' ) . '?coupon_code=50%25cash', 'orders/orders' );
		$found = $this->visit( $this->search( $list, 'Jane' ), 'orders/orders' );
		$found = array_merge( $this->row_names( $found ), $this->row_names( $this->visit( $this->page_link( $found, 2 ), 'orders/orders' ) ) );

		$this->assertEqualsCanonicalizing( array( $orders[0], $orders[2], $orders[3] ), $found );
	}

	public function test_applying_the_filter_drawer_starts_at_the_first_page() {
		foreach ( array( 'Mug One', 'Mug Two', 'Mug Three' ) as $name ) {
			self::factory()->product->create( array( 'name' => $name ) );
		}
		$sold_out = self::factory()->product->create( array( 'name' => 'Mug Sold Out' ) );
		$sold_out->set_stock_status( 'outofstock' );
		$sold_out->save();

		$page_two = $this->visit( storesuite_get_navigation_url( 'products' ) . 'page/2/?search_by=mug', 'products/products' );
		$filtered = $this->visit( $this->submit_form( $page_two, '//*[@id="storesuite-filter-offcanvas"]//form', array( 'stock_status' => 'outofstock' ) ), 'products/products' );

		$this->assertSame( array( 'Mug Sold Out' ), $this->row_names( $filtered ) );
	}

	public function test_page_two_of_a_filtered_orders_list_shows_only_matching_orders() {
		$customer_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		$matching    = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$order      = self::factory()->order->create( array( 'customer_id' => $customer_id ) );
			$matching[] = 'order #' . $order->get_order_number();
		}
		self::factory()->order->create(
			array(
				'customer_id' => $customer_id,
				'status'      => 'completed',
			)
		);
		self::factory()->order->create();

		$page_one = $this->visit( storesuite_get_navigation_url( 'orders' ) . '?order_status=processing&_customer_user=' . $customer_id, 'orders/orders' );
		$page_two = $this->visit( $this->page_link( $page_one, 2 ), 'orders/orders' );

		$this->assertCount( 2, $this->row_names( $page_one ) );
		$this->assertCount( 1, $this->row_names( $page_two ) );
		$this->assertEqualsCanonicalizing( $matching, array_merge( $this->row_names( $page_one ), $this->row_names( $page_two ) ) );
	}

	/**
	 * Every list that shares the pagination, with each value its address can hold.
	 *
	 * The month filter of the Orders list is left out: `m` is a WordPress query
	 * variable, so WordPress answers a month with another page than the list.
	 *
	 * @return array[] Endpoint, template, query string.
	 */
	public function lists() {
		return array(
			'products'   => array( 'products', 'products/products', 'search_by=row&product_cat=0&product_type=simple&stock_status=instock&product_brand=0&orderby=name&order=desc' ),
			'orders'     => array( 'orders', 'orders/orders', 'search_by=row&search-filter=all&order_status=processing&_customer_user=0&order_channel=checkout&orderby=date&order=asc' ),
			'coupons'    => array( 'coupons', 'coupons/coupons', 'search_by=row&orderby=name&order=desc' ),
			'categories' => array( 'categories', 'categories/categories', 'search_by=row&orderby=name&order=desc' ),
			'tags'       => array( 'tags', 'tags/tags', 'search_by=row&orderby=name&order=desc' ),
			'brands'     => array( 'brands', 'brands/brands', 'search_by=row&orderby=name&order=desc' ),
		);
	}

	/**
	 * Three rows for a list, all matching the query strings of lists().
	 *
	 * @param string $endpoint List endpoint.
	 */
	private function create_rows( $endpoint ) {
		$taxonomies = array(
			'categories' => 'product_cat',
			'tags'       => 'product_tag',
			'brands'     => 'product_brand',
		);

		foreach ( array( 'Row One', 'Row Two', 'Row Three' ) as $name ) {
			if ( isset( $taxonomies[ $endpoint ] ) ) {
				self::factory()->term->create(
					array(
						'taxonomy' => $taxonomies[ $endpoint ],
						'name'     => $name,
					)
				);
			} elseif ( 'orders' === $endpoint ) {
				$order = self::factory()->order->create( array( 'created_via' => 'checkout' ) );
				$order->set_billing_first_name( $name );
				$order->save();
			} elseif ( 'coupons' === $endpoint ) {
				self::factory()->coupon->create( array( 'code' => $name ) );
			} else {
				self::factory()->product->create( array( 'name' => $name ) );
			}
		}
	}

	/**
	 * @dataProvider lists
	 *
	 * @param string $endpoint List endpoint.
	 * @param string $template List template.
	 * @param string $query    Query string of the request.
	 */
	public function test_the_page_links_of_each_list_carry_every_value_of_the_request( $endpoint, $template, $query ) {
		$this->create_rows( $endpoint );
		$list_url = storesuite_get_navigation_url( $endpoint );

		$page_one = $this->visit( "{$list_url}?{$query}", $template );
		$this->assertSame( "{$list_url}page/2/?{$query}", $this->page_link( $page_one, 2 ) );

		$page_two = $this->visit( "{$list_url}page/2/?{$query}", $template );
		$this->assertSame( "{$list_url}page/1/?{$query}", $this->page_link( $page_two, 1 ) );
	}

	/**
	 * The lists that report a bulk action's result from their address.
	 *
	 * @return array[] Endpoint, template, result values in the address.
	 */
	public function lists_with_a_result_notice() {
		return array(
			'products' => array( 'products', 'products/products', 'updated=2&skipped=1&locked=1&trashed=3&trash_locked=1' ),
			'orders'   => array( 'orders', 'orders/orders', 'updated=2&trashed=3&skipped=1' ),
		);
	}

	/**
	 * @dataProvider lists_with_a_result_notice
	 *
	 * @param string $endpoint List endpoint.
	 * @param string $template List template.
	 * @param string $result   Result values in the address.
	 */
	public function test_the_page_links_leave_out_the_result_of_a_bulk_action( $endpoint, $template, $result ) {
		$this->create_rows( $endpoint );
		$list_url = storesuite_get_navigation_url( $endpoint );

		$page_one = $this->visit( "{$list_url}?search_by=row&{$result}", $template );
		$this->assertStringContainsString( 'storesuite-bulk-edit-feedback', $page_one );
		$this->assertSame( "{$list_url}page/2/?search_by=row", $this->page_link( $page_one, 2 ) );
	}
}
