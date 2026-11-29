<?php
/**
 * Tests for the pre-save validation filter of the category, tag and brand forms.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test;

/**
 * `storesuite_term_pre_save_validation` lets integrations refuse a term form
 * save before the term is created or updated.
 *
 * @covers \PluginizeLab\StoreSuite\ProductCategory\CategoryController
 * @covers \PluginizeLab\StoreSuite\ProductTag\TagController
 * @covers \PluginizeLab\StoreSuite\ProductBrand\BrandController
 * @group storesuite-taxonomy
 * @group storesuite-ajax
 */
class TermPreSaveValidationTest extends StoreSuiteAjaxTestCase {

	/**
	 * Each term form: taxonomy => [ AJAX/nonce slug, name field, edit ID field ].
	 *
	 * @return array
	 */
	public function forms(): array {
		return array(
			'category' => array( 'product_cat', 'product_category', 'product_category_name', 'category_id' ),
			'tag'      => array( 'product_tag', 'product_tag', 'name', 'tag_id' ),
			'brand'    => array( 'product_brand', 'product_brand', 'product_brand_name', 'brand_id' ),
		);
	}

	/**
	 * Refuse every save with two messages, recording what the filter was given.
	 *
	 * @param array $calls Filled with the filter arguments of each call.
	 *
	 * @return void
	 */
	private function refuse_saves( array &$calls ): void {
		add_filter(
			'storesuite_term_pre_save_validation',
			function ( $error, $taxonomy, $context, $term_id ) use ( &$calls ) {
				$calls[] = array( $taxonomy, $context, $term_id );
				$error   = new \WP_Error( 'first', 'First problem.' );
				$error->add( 'second', 'Second problem.' );

				return $error;
			},
			10,
			4
		);
	}

	/**
	 * @dataProvider forms
	 *
	 * @param string $taxonomy   Taxonomy.
	 * @param string $slug       AJAX action and nonce slug.
	 * @param string $name_field Posted name field.
	 */
	public function test_a_refused_add_form_creates_no_term( string $taxonomy, string $slug, string $name_field ) {
		$this->_setRole( 'shop_manager' );
		$calls = array();
		$this->refuse_saves( $calls );

		$response = $this->do_ajax(
			'storesuite_add_' . $slug,
			array( $name_field => 'Refused' ),
			'_storesuite_add_' . $slug . '_',
			'storesuite_add_' . $slug . '_nonce'
		);

		$this->assertFalse( $response['success'] );
		$this->assertSame( array( 'First problem.', 'Second problem.' ), $response['data']['errors'] );
		$this->assertFalse( get_term_by( 'name', 'Refused', $taxonomy ) );
		$this->assertSame( array( array( $taxonomy, 'add', 0 ) ), $calls );
	}

	/**
	 * @dataProvider forms
	 *
	 * @param string $taxonomy   Taxonomy.
	 * @param string $slug       AJAX action and nonce slug.
	 * @param string $name_field Posted name field.
	 * @param string $id_field   Posted term ID field.
	 */
	public function test_a_refused_edit_form_leaves_the_term_unchanged( string $taxonomy, string $slug, string $name_field, string $id_field ) {
		$this->_setRole( 'shop_manager' );
		$term  = wp_insert_term( 'Original', $taxonomy );
		$calls = array();
		$this->refuse_saves( $calls );

		$response = $this->do_ajax(
			'storesuite_edit_' . $slug,
			array(
				$id_field   => $term['term_id'],
				$name_field => 'Renamed',
			),
			'_storesuite_edit_' . $slug . '_',
			'storesuite_edit_' . $slug . '_nonce'
		);

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'First problem. Second problem.', $response['data']['error'] );
		$this->assertSame( 'Original', get_term( $term['term_id'], $taxonomy )->name );
		$this->assertSame( array( array( $taxonomy, 'edit', (int) $term['term_id'] ) ), $calls );
	}

	/**
	 * @dataProvider forms
	 *
	 * @param string $taxonomy   Taxonomy.
	 * @param string $slug       AJAX action and nonce slug.
	 * @param string $name_field Posted name field.
	 */
	public function test_a_single_problem_is_the_error_message_itself( string $taxonomy, string $slug, string $name_field ) {
		$this->_setRole( 'shop_manager' );
		add_filter(
			'storesuite_term_pre_save_validation',
			function () {
				return new \WP_Error( 'only', 'The only problem.' );
			}
		);

		$response = $this->do_ajax(
			'storesuite_add_' . $slug,
			array( $name_field => 'Refused' ),
			'_storesuite_add_' . $slug . '_',
			'storesuite_add_' . $slug . '_nonce'
		);

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'The only problem.', $response['data']['error'] );
		$this->assertFalse( get_term_by( 'name', 'Refused', $taxonomy ) );
	}
}
