<?php
/**
 * Tests for the primary term on the Yoast SEO product card.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Integration;

use PluginizeLab\StoreSuite\Integration\YoastSeoIntegration;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Yoast SEO is not installed on CI, so its active check and options are
 * faked. Products are saved through the real product form AJAX actions and
 * the primary term is read from Yoast's native `_yoast_wpseo_primary_<taxonomy>`
 * post meta.
 *
 * @covers \PluginizeLab\StoreSuite\Integration\YoastSeoIntegration
 * @group storesuite-ajax
 */
class YoastSeoPrimaryTermTest extends StoreSuiteAjaxTestCase {

	/**
	 * Category term IDs by name.
	 *
	 * @var array<string, int>
	 */
	private $categories = array();

	/**
	 * Set up the test fixture.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		foreach ( array( 'Hoodies', 'Jackets', 'Sale' ) as $name ) {
			$this->categories[ $name ] = (int) self::factory()->term->create(
				array(
					'taxonomy' => 'product_cat',
					'name'     => $name,
				)
			);
		}
	}

	/**
	 * Tear down the test fixture.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_POST = array();

		parent::tear_down();
	}

	/**
	 * Build the integration with Yoast reported as the selected editor.
	 *
	 * @return YoastSeoIntegration
	 */
	private function make_integration(): YoastSeoIntegration {
		return new class() extends YoastSeoIntegration {

			/**
			 * Yoast is the selected editor.
			 *
			 * @return bool
			 */
			protected function is_yoast_active(): bool {
				return true;
			}

			/**
			 * Yoast's options at their defaults.
			 *
			 * @param string $key      Option name.
			 * @param mixed  $fallback Value when the option is unknown.
			 *
			 * @return mixed
			 */
			protected function get_yoast_option( string $key, $fallback = null ) {
				return $fallback;
			}
		};
	}

	/**
	 * The card's fields as the product form posts them.
	 *
	 * @param array $fields Card field values keyed by field name without the prefix.
	 *
	 * @return array Posted fields including the card marker.
	 */
	private function card( array $fields ): array {
		$posted = array( YoastSeoIntegration::FORM_MARKER => '1' );

		foreach ( $fields as $key => $value ) {
			$posted[ YoastSeoIntegration::FIELD_PREFIX . $key ] = $value;
		}

		return $posted;
	}

	/**
	 * Submit the add-product form as a shop manager.
	 *
	 * @param array $fields Posted product fields.
	 *
	 * @return array Decoded response.
	 */
	private function add_product( array $fields ): array {
		$this->_setRole( 'shop_manager' );

		return $this->do_ajax(
			'storesuite_add_product_action',
			array_merge( array( 'product_title' => 'Blue Hoodie' ), $fields ),
			'_storesuite_add_product_',
			'storesuite_add_product_nonce'
		);
	}

	/**
	 * Submit the edit-product form as a shop manager.
	 *
	 * @param int   $product_id Product to edit.
	 * @param array $fields     Posted product fields.
	 *
	 * @return array Decoded response.
	 */
	private function edit_product( int $product_id, array $fields ): array {
		$this->_setRole( 'shop_manager' );

		return $this->do_ajax(
			'storesuite_edit_product_action',
			array_merge(
				array(
					'product_id'    => $product_id,
					'product_title' => 'Blue Hoodie',
				),
				$fields
			),
			'_storesuite_edit_product_',
			'storesuite_edit_product_nonce'
		);
	}

	/**
	 * ID of the product the last add-product response created.
	 *
	 * @param array $response Decoded response.
	 *
	 * @return int
	 */
	private function created_id( array $response ): int {
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$products = get_posts(
			array(
				'post_type'   => 'product',
				'post_status' => 'any',
				'title'       => 'Blue Hoodie',
				'fields'      => 'ids',
			)
		);
		$this->assertCount( 1, $products );

		return (int) $products[0];
	}

	/**
	 * A stored product in Hoodies and Sale, with Sale as its primary category.
	 *
	 * @return int
	 */
	private function product_with_primary_sale(): int {
		$id = self::factory()->post->create( array( 'post_type' => 'product' ) );
		wp_set_object_terms( $id, array( $this->categories['Hoodies'], $this->categories['Sale'] ), 'product_cat' );
		update_post_meta( $id, '_yoast_wpseo_primary_product_cat', (string) $this->categories['Sale'] );

		return $id;
	}

	/**
	 * Render the card for a product.
	 *
	 * @param int $id Product ID.
	 *
	 * @return string
	 */
	private function render( int $id ): string {
		ob_start();
		$this->make_integration()->render_card( wc_get_product( $id ), true );

		return (string) ob_get_clean();
	}

	public function test_the_card_offers_the_products_categories_as_primary_category() {
		$html = $this->render( $this->product_with_primary_sale() );

		$this->assertMatchesRegularExpression( '/<select[^>]+name="storesuite_yoast_primary_product_cat"[^>]+data-primary-term-source="#product_category"/', $html );
		$this->assertStringContainsString( '>Hoodies</option>', $html );
		$this->assertMatchesRegularExpression( '/value="' . $this->categories['Sale'] . '"\s+selected=\'selected\'>Sale</', $html );
		$this->assertStringNotContainsString( '>Jackets</option>', $html, 'Only the product’s own categories are offered.' );
	}

	public function test_the_primary_taxonomies_are_yoasts_hierarchical_ones_on_the_form() {
		$html = $this->render( $this->product_with_primary_sale() );

		$this->assertStringContainsString( 'name="storesuite_yoast_primary_product_brand"', $html );
		$this->assertStringNotContainsString( 'name="storesuite_yoast_primary_product_tag"', $html, 'Tags are flat, so Yoast offers no primary tag.' );
	}

	public function test_yoasts_filter_decides_which_taxonomies_have_a_primary_term() {
		$only_categories = function ( $taxonomies ) {
			return array_intersect_key( $taxonomies, array( 'product_cat' => true ) );
		};
		add_filter( 'wpseo_primary_term_taxonomies', $only_categories );

		$html = $this->render( $this->product_with_primary_sale() );

		remove_filter( 'wpseo_primary_term_taxonomies', $only_categories );

		$this->assertStringContainsString( 'name="storesuite_yoast_primary_product_cat"', $html );
		$this->assertStringNotContainsString( 'name="storesuite_yoast_primary_product_brand"', $html );
	}

	public function test_a_new_product_keeps_the_primary_category_chosen_from_its_selected_categories() {
		$this->make_integration();

		$id = $this->created_id(
			$this->add_product(
				array_merge(
					array( 'product_category' => array( $this->categories['Hoodies'], $this->categories['Sale'] ) ),
					$this->card( array( 'primary_product_cat' => (string) $this->categories['Sale'] ) )
				)
			)
		);

		$this->assertSame( (string) $this->categories['Sale'], get_post_meta( $id, '_yoast_wpseo_primary_product_cat', true ) );
	}

	public function test_a_primary_category_the_product_is_not_given_is_refused_before_anything_is_saved() {
		$this->make_integration();
		$id = $this->product_with_primary_sale();

		$response = $this->edit_product(
			$id,
			array_merge(
				array( 'product_category' => array( $this->categories['Hoodies'] ) ),
				$this->card( array( 'primary_product_cat' => (string) $this->categories['Jackets'] ) )
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertSame( array( 'The primary category must be one of those selected for this product.' ), $response['data']['errors'] );
		$this->assertSame( (string) $this->categories['Sale'], get_post_meta( $id, '_yoast_wpseo_primary_product_cat', true ) );
	}

	public function test_choosing_none_clears_the_primary_category_as_yoast_does() {
		$this->make_integration();
		$id = $this->product_with_primary_sale();

		$response = $this->edit_product(
			$id,
			array_merge(
				array( 'product_category' => array( $this->categories['Hoodies'], $this->categories['Sale'] ) ),
				$this->card( array( 'primary_product_cat' => '0' ) )
			)
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( '', get_post_meta( $id, '_yoast_wpseo_primary_product_cat', true ) );
	}

	public function test_a_primary_term_that_does_not_end_up_assigned_is_not_kept() {
		$this->make_integration();
		$id = $this->product_with_primary_sale();

		// Posted with the form's categories, but the product only keeps Hoodies.
		add_action(
			'storesuite_product_updated',
			function ( $product_id ) {
				wp_set_object_terms( $product_id, array( $this->categories['Hoodies'] ), 'product_cat' );
			},
			5
		);

		$this->edit_product(
			$id,
			array_merge(
				array( 'product_category' => array( $this->categories['Hoodies'], $this->categories['Sale'] ) ),
				$this->card( array( 'primary_product_cat' => (string) $this->categories['Sale'] ) )
			)
		);

		$this->assertSame( '', get_post_meta( $id, '_yoast_wpseo_primary_product_cat', true ) );
	}

	public function test_a_save_without_the_primary_field_leaves_the_stored_primary_term_alone() {
		$this->make_integration();
		$id = $this->product_with_primary_sale();

		$this->edit_product(
			$id,
			array_merge(
				array( 'product_category' => array( $this->categories['Hoodies'], $this->categories['Sale'] ) ),
				$this->card( array( 'title' => 'Hoodie title' ) )
			)
		);

		$this->assertSame( (string) $this->categories['Sale'], get_post_meta( $id, '_yoast_wpseo_primary_product_cat', true ) );
	}
}
