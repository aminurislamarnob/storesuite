<?php
/**
 * Shared pagination partial tests: the page links of a dashboard list keep the
 * filter, search and sort values of the current request.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Pagination;

use WP_UnitTestCase;

/**
 * Renders templates/pagination.php for a simulated dashboard request.
 */
class PaginationLinksTest extends WP_UnitTestCase {

	/**
	 * Dashboard lists live on pretty permalinks (products/page/2/).
	 */
	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
	}

	/**
	 * What the partial prints for a request to the given address.
	 *
	 * @param string $url          Requested address, with its query string.
	 * @param int    $current_page Page being shown.
	 * @param int    $total_pages  Number of pages.
	 * @return string
	 */
	private function render( $url, $current_page, $total_pages ) {
		$this->go_to( $url );

		ob_start();
		storesuite_get_template_part(
			'pagination',
			'',
			array(
				'total_items'  => $total_pages * 10,
				'total_pages'  => $total_pages,
				'current_page' => $current_page,
				'per_page'     => 10,
			)
		);
		return ob_get_clean();
	}

	/**
	 * The page links the partial prints for a request to the given address.
	 *
	 * @param string $url          Requested address, with its query string.
	 * @param int    $current_page Page being shown.
	 * @param int    $total_pages  Number of pages.
	 * @return string[] The href of each page link, HTML-decoded, in print order.
	 */
	private function page_links( $url, $current_page = 1, $total_pages = 3 ) {
		preg_match_all( '/href="([^"]*)"/', $this->render( $url, $current_page, $total_pages ), $matches );

		return array_map( 'wp_specialchars_decode', $matches[1] );
	}

	public function test_page_links_carry_every_query_value_of_the_request() {
		$links = $this->page_links( home_url( '/storesuite-dashboard/products/?search_by=mug&product_cat=12&stock_status=instock' ) );

		$this->assertSame(
			array(
				home_url( '/storesuite-dashboard/products/page/2/?search_by=mug&product_cat=12&stock_status=instock' ),
				home_url( '/storesuite-dashboard/products/page/3/?search_by=mug&product_cat=12&stock_status=instock' ),
				home_url( '/storesuite-dashboard/products/page/2/?search_by=mug&product_cat=12&stock_status=instock' ),
			),
			$links
		);
	}

	public function test_a_long_number_in_the_search_is_carried_unchanged() {
		$links = $this->page_links( home_url( '/storesuite-dashboard/orders/?search_by=9999999999' ), 1, 2 );

		$this->assertSame( home_url( '/storesuite-dashboard/orders/page/2/?search_by=9999999999' ), $links[0] );
	}

	public function test_a_list_without_query_values_links_to_the_bare_pages() {
		$links = $this->page_links( home_url( '/storesuite-dashboard/products/page/2/' ), 2, 3 );

		$this->assertSame(
			array(
				home_url( '/storesuite-dashboard/products/page/1/' ),
				home_url( '/storesuite-dashboard/products/page/1/' ),
				home_url( '/storesuite-dashboard/products/page/3/' ),
				home_url( '/storesuite-dashboard/products/page/3/' ),
			),
			$links
		);
	}

	public function test_carried_values_are_escaped_in_the_links() {
		$query = 'search_by=%22%3E%3Cscript%3Ealert%281%29%3C%2Fscript%3E&stock_status=in%27stock%26a%3Db';
		$url   = home_url( '/storesuite-dashboard/products/?' . $query );
		$html  = $this->render( $url, 1, 2 );

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '&stock_status', $html, 'The separator is an HTML entity.' );
		$this->assertSame( home_url( '/storesuite-dashboard/products/page/2/?' . $query ), $this->page_links( $url, 1, 2 )[0] );
	}
}
