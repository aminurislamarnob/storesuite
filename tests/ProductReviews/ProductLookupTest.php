<?php
/**
 * Product Reviews REST tests: the product lookup behind the product filter.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Modules\ProductReviews\RestController;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;
use WP_REST_Request;

/**
 * Tests for GET storesuite/v1/reviews/product-lookup, dispatched through a
 * real REST server.
 */
class ProductLookupTest extends StoreSuiteTestCase {

	/**
	 * Fresh REST server with the reviews routes; signed in as a store owner.
	 */
	public function set_up() {
		parent::set_up();

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		add_action(
			'rest_api_init',
			static function () {
				( new RestController() )->register_routes();
			}
		);

		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * Dispatch a lookup.
	 *
	 * @param array $params Request params.
	 * @return \WP_REST_Response
	 */
	private function lookup( array $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/storesuite/v1/reviews/product-lookup' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Names in a lookup response, in order.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @return string[]
	 */
	private function names( $response ) {
		return array_column( $response->get_data(), 'name' );
	}

	public function test_the_lookup_needs_reviews_view_only() {
		wp_set_current_user( 0 );
		$response = $this->lookup();
		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		$response = $this->lookup();
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'storesuite_forbidden', $response->as_error()->get_error_code() );

		$this->sign_in_as_staff( 'reviews.view' );
		$this->assertSame( 200, $this->lookup()->get_status(), 'Reviews view is enough; Products view is not needed.' );
	}

	public function test_returns_only_the_id_and_name_of_matching_products_by_name() {
		$hoodie = self::factory()->product->create( array( 'name' => 'Blue Hoodie' ) );
		$green  = self::factory()->product->create( array( 'name' => 'Green Hoodie' ) );
		self::factory()->product->create( array( 'name' => 'Cap' ) );

		$response = $this->lookup( array( 'search' => 'hoodie' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'   => $hoodie->get_id(),
					'name' => 'Blue Hoodie',
				),
				array(
					'id'   => $green->get_id(),
					'name' => 'Green Hoodie',
				),
			),
			$response->get_data()
		);
	}

	public function test_without_a_search_it_lists_products_by_name() {
		self::factory()->product->create( array( 'name' => 'Scarf' ) );
		self::factory()->product->create( array( 'name' => 'Cap' ) );
		self::factory()->product->create( array( 'name' => 'Mug' ) );

		$this->assertSame( array( 'Cap', 'Mug', 'Scarf' ), $this->names( $this->lookup() ) );
	}

	public function test_names_are_plain_text() {
		self::factory()->product->create( array( 'name' => 'Tom &amp; Jerry <b>Mug</b>' ) );

		$this->assertSame( array( 'Tom & Jerry Mug' ), $this->names( $this->lookup( array( 'search' => 'jerry' ) ) ) );
	}

	public function test_include_names_the_products_to_return() {
		$cap   = self::factory()->product->create( array( 'name' => 'Cap' ) );
		$mug   = self::factory()->product->create( array( 'name' => 'Mug' ) );
		$scarf = self::factory()->product->create( array( 'name' => 'Scarf' ) );
		$post  = self::factory()->post->create( array( 'post_title' => 'Blog post' ) );

		$this->assertSame(
			array( 'Mug', 'Scarf' ),
			$this->names( $this->lookup( array( 'include' => array( $scarf->get_id(), $mug->get_id(), $post ) ) ) ),
			'Only products; a post ID is ignored.'
		);
		$this->assertNotContains( $cap->get_id(), array_column( $this->lookup( array( 'include' => array( $mug->get_id() ) ) )->get_data(), 'id' ) );
	}

	public function test_lists_products_in_any_status_but_trash_and_never_variations() {
		self::factory()->product->create(
			array(
				'name'   => 'Draft Hoodie',
				'status' => 'draft',
			)
		);
		self::factory()->product->create(
			array(
				'name'   => 'Private Hoodie',
				'status' => 'private',
			)
		);
		$trashed = self::factory()->product->create( array( 'name' => 'Old Hoodie' ) );
		wp_trash_post( $trashed->get_id() );
		self::factory()->post->create( array( 'post_title' => 'Hoodie news' ) );
		$variable  = self::factory()->product->create(
			array(
				'type' => 'variable',
				'name' => 'Sized Hoodie',
			)
		);
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $variable->get_id() );
		$variation->set_name( 'Sized Hoodie - Large' );
		$variation->save();

		$names = $this->names( $this->lookup( array( 'search' => 'hoodie' ) ) );

		$this->assertSame( array( 'Draft Hoodie', 'Private Hoodie', 'Sized Hoodie' ), $names, 'Not trashed products, posts or variations.' );
	}

	public function test_returns_at_most_twenty_products() {
		for ( $i = 1; $i <= 22; $i++ ) {
			self::factory()->product->create( array( 'name' => sprintf( 'Sock %02d', $i ) ) );
		}

		$names = $this->names( $this->lookup( array( 'search' => 'sock' ) ) );

		$this->assertCount( 20, $names );
		$this->assertSame( 'Sock 01', $names[0] );
	}
}
