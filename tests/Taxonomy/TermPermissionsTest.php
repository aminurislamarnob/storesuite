<?php
/**
 * Categories, tags, brands and attributes are four separate areas: each
 * request checks its own area's action, and staff see only the controls
 * they can use.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Taxonomy;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Runs the term requests as staff with the Employee Manager's capability
 * grants on, as on a live site.
 */
class TermPermissionsTest extends StoreSuiteAjaxTestCase {

	/**
	 * Whether `manage_woocommerce` was held at each term write.
	 *
	 * @var bool[]
	 */
	private $owner_cap_at_write = array();

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Turn on the grants and record the capability term writes run with.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
		$this->create_dashboard_page();

		$this->owner_cap_at_write = array();
		$record                   = function () {
			$this->owner_cap_at_write[] = current_user_can( 'manage_woocommerce' );
		};
		add_action( 'created_term', $record );
		add_action( 'edited_term', $record );
		add_action( 'delete_term', $record );
	}

	/**
	 * Assert a response is the permission refusal.
	 *
	 * @param array  $response Decoded response.
	 * @param string $message  Failure message.
	 */
	private function assert_refused( $response, $message = '' ) {
		$this->assertSame( 'storesuite_forbidden', $response['data']['code'] ?? null, $message ?: wp_json_encode( $response ) );
	}

	public function test_each_area_checks_its_own_actions_without_the_owner_loan() {
		$this->sign_in_as_staff( 'tags.view', 'tags.create' );
		$added = $this->do_ajax( 'storesuite_add_product_tag', array( 'name' => 'Cotton' ), '_storesuite_add_product_tag_', 'storesuite_add_product_tag_nonce' );
		$this->assertTrue( $added['success'], wp_json_encode( $added ) );
		$tag = get_term_by( 'name', 'Cotton', 'product_tag' );
		$this->assertInstanceOf( \WP_Term::class, $tag );

		$this->assert_refused(
			$this->do_ajax(
				'storesuite_edit_product_tag',
				array(
					'tag_id' => $tag->term_id,
					'name'   => 'Linen',
				),
				'_storesuite_edit_product_tag_',
				'storesuite_edit_product_tag_nonce'
			),
			'Add alone does not edit.'
		);
		$this->assert_refused(
			$this->do_ajax( 'storesuite_add_product_category', array( 'product_category_name' => 'Shirts' ), '_storesuite_add_product_category_', 'storesuite_add_product_category_nonce' ),
			'Tags add does not add categories.'
		);

		$this->sign_in_as_staff( 'tags.view', 'tags.edit' );
		$edited = $this->do_ajax(
			'storesuite_edit_product_tag',
			array(
				'tag_id' => $tag->term_id,
				'name'   => 'Linen',
			),
			'_storesuite_edit_product_tag_',
			'storesuite_edit_product_tag_nonce'
		);
		$this->assertTrue( $edited['success'], wp_json_encode( $edited ) );
		$this->assertSame( 'Linen', get_term( $tag->term_id )->name );
		$this->assert_refused( $this->do_ajax( 'storesuite_delete_product_tag', array( 'id' => $tag->term_id ), '_storesuite_delete_nonce_', 'storesuite_delete_product_tag_nonce' ) );

		$this->sign_in_as_staff( 'tags.view', 'tags.delete' );
		$deleted = $this->do_ajax( 'storesuite_delete_product_tag', array( 'id' => $tag->term_id ), '_storesuite_delete_nonce_', 'storesuite_delete_product_tag_nonce' );
		$this->assertTrue( $deleted['success'], wp_json_encode( $deleted ) );
		$this->assertNull( get_term( $tag->term_id, 'product_tag' ) );

		$this->assertCount( 3, $this->owner_cap_at_write );
		$this->assertNotContains( true, $this->owner_cap_at_write, 'Term areas are no longer lent manage_woocommerce.' );
	}

	public function test_the_shared_list_actions_check_the_lists_area() {
		$brands   = self::factory()->term->create_many( 2, array( 'taxonomy' => 'product_brand' ) );
		$category = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );

		$this->sign_in_as_staff( 'brands.view', 'brands.edit' );
		$form = $this->do_ajax(
			'storesuite_get_list_quick_edit_form',
			array(
				'object_type' => 'brand',
				'id'          => $brands[0],
			),
			'storesuite_list_quick_edit_form'
		);
		$this->assertTrue( $form['success'], wp_json_encode( $form ) );
		$this->assert_refused(
			$this->do_ajax(
				'storesuite_get_list_quick_edit_form',
				array(
					'object_type' => 'category',
					'id'          => $category,
				),
				'storesuite_list_quick_edit_form'
			)
		);

		$saved = $this->do_ajax(
			'storesuite_save_list_quick_edit',
			array(
				'data' => array(
					'object_type' => 'brand',
					'id'          => $brands[0],
					'name'        => 'Northwind',
					'slug'        => 'northwind',
				),
			),
			'storesuite_list_quick_edit'
		);
		$this->assertTrue( $saved['success'], wp_json_encode( $saved ) );
		$this->assertSame( 'Northwind', get_term( $brands[0] )->name );
		$this->assert_refused(
			$this->do_ajax(
				'storesuite_save_list_quick_edit',
				array(
					'data' => array(
						'object_type' => 'category',
						'id'          => $category,
						'name'        => 'Renamed',
					),
				),
				'storesuite_list_quick_edit'
			)
		);
		$this->assert_refused(
			$this->do_ajax( 'storesuite_bulk_delete_terms', array( 'object_type' => 'brand', 'ids' => $brands ), '_storesuite_delete_nonce_' ),
			'Edit alone does not bulk delete.'
		);

		$this->sign_in_as_staff( 'brands.view', 'brands.delete' );
		$this->assert_refused( $this->do_ajax( 'storesuite_bulk_delete_terms', array( 'object_type' => 'category', 'ids' => array( $category ) ), '_storesuite_delete_nonce_' ) );
		$this->assert_refused( $this->do_ajax( 'storesuite_bulk_delete_terms', array( 'object_type' => 'unknown', 'ids' => $brands ), '_storesuite_delete_nonce_' ), 'An unknown list is refused.' );
		$bulk = $this->do_ajax( 'storesuite_bulk_delete_terms', array( 'object_type' => 'brand', 'ids' => $brands ), '_storesuite_delete_nonce_' );
		$this->assertSame( 2, $bulk['data']['deleted'], wp_json_encode( $bulk ) );
		$this->assertNotNull( get_term( $category, 'product_cat' ) );
	}

	public function test_attributes_and_their_terms_check_the_attributes_area() {
		$this->sign_in_as_staff( 'attributes.view', 'attributes.create' );
		$added = $this->do_ajax(
			'storesuite_add_product_attribute',
			array(
				'attribute_label' => 'Size',
				'attribute_name'  => 'size',
			),
			'_storesuite_add_product_attribute_',
			'storesuite_add_product_attribute_nonce'
		);
		$this->assertTrue( $added['success'], wp_json_encode( $added ) );
		$attribute_id = wc_attribute_taxonomy_id_by_name( 'size' );
		$this->assertGreaterThan( 0, $attribute_id );
		register_taxonomy( 'pa_size', 'product' );
		$term = wp_insert_term( 'Large', 'pa_size' );

		$this->sign_in_as_staff( 'attributes.view', 'attributes.edit' );
		$edited = $this->do_ajax(
			'storesuite_edit_product_attribute',
			array(
				'attribute_id'    => $attribute_id,
				'attribute_label' => 'Fit',
				'attribute_name'  => 'size',
			),
			'_storesuite_edit_product_attribute_',
			'storesuite_edit_product_attribute_nonce'
		);
		$this->assertTrue( $edited['success'], wp_json_encode( $edited ) );
		$this->assertSame( 'Fit', wc_get_attribute( $attribute_id )->name );
		$renamed = $this->do_ajax(
			'storesuite_edit_attribute_term',
			array(
				'taxonomy'  => 'pa_size',
				'term_id'   => $term['term_id'],
				'term_name' => 'XL',
			),
			'_storesuite_edit_attribute_term_',
			'storesuite_edit_attribute_term_nonce'
		);
		$this->assertTrue( $renamed['success'], wp_json_encode( $renamed ) );
		$this->assert_refused(
			$this->do_ajax(
				'storesuite_delete_attribute_term',
				array(
					'taxonomy' => 'pa_size',
					'id'       => $term['term_id'],
				),
				'_storesuite_delete_nonce_',
				'storesuite_delete_attribute_term_nonce'
			)
		);

		$this->sign_in_as_staff( 'attributes.view', 'attributes.delete' );
		$removed = $this->do_ajax(
			'storesuite_delete_attribute_term',
			array(
				'taxonomy' => 'pa_size',
				'id'       => $term['term_id'],
			),
			'_storesuite_delete_nonce_',
			'storesuite_delete_attribute_term_nonce'
		);
		$this->assertTrue( $removed['success'], wp_json_encode( $removed ) );
		$gone = $this->do_ajax( 'storesuite_delete_product_attribute', array( 'id' => $attribute_id ), '_storesuite_delete_nonce_', 'storesuite_delete_product_attribute_nonce' );
		$this->assertTrue( $gone['success'], wp_json_encode( $gone ) );
		$this->assertNull( wc_get_attribute( $attribute_id ) );
	}

	public function test_attribute_term_requests_only_reach_attribute_terms() {
		$category = self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Shirts',
			)
		);
		$post_cat = self::factory()->term->create(
			array(
				'taxonomy' => 'category',
				'name'     => 'News',
			)
		);

		$this->owner_cap_at_write = array();

		$this->sign_in_as_staff( 'attributes.view', 'attributes.edit', 'attributes.delete' );

		foreach ( array( 'product_cat' => $category, 'category' => $post_cat ) as $taxonomy => $term_id ) {
			$name    = get_term( $term_id, $taxonomy )->name;
			$renamed = $this->do_ajax(
				'storesuite_edit_attribute_term',
				array(
					'taxonomy'  => $taxonomy,
					'term_id'   => $term_id,
					'term_name' => 'Renamed',
				),
				'_storesuite_edit_attribute_term_',
				'storesuite_edit_attribute_term_nonce'
			);
			$this->assertFalse( $renamed['success'], "Renaming a {$taxonomy} term is refused." );
			$this->assertSame( $name, get_term( $term_id, $taxonomy )->name );

			$removed = $this->do_ajax(
				'storesuite_delete_attribute_term',
				array(
					'taxonomy' => $taxonomy,
					'id'       => $term_id,
				),
				'_storesuite_delete_nonce_',
				'storesuite_delete_attribute_term_nonce'
			);
			$this->assertFalse( $removed['success'], "Deleting a {$taxonomy} term is refused." );
			$this->assertInstanceOf( \WP_Term::class, get_term( $term_id, $taxonomy ) );
		}

		$this->assertSame( array(), $this->owner_cap_at_write, 'Nothing was written.' );
	}

	/**
	 * Each term list and the control that leads to each action.
	 *
	 * @return array
	 */
	public function provide_term_lists() {
		return array(
			'categories' => array( 'categories', 'product_cat', 'categories/categories', 'edit-category', 'add-new-category', 'storesuite-delete-category' ),
			'tags'       => array( 'tags', 'product_tag', 'tags/tags', 'edit-tag', 'add-new-tag', 'storesuite-delete-tag' ),
			'brands'     => array( 'brands', 'product_brand', 'brands/brands', 'edit-brand', 'add-new-brand', 'storesuite-delete-brand' ),
		);
	}

	/**
	 * @dataProvider provide_term_lists
	 *
	 * @param string $area      Permission area.
	 * @param string $taxonomy  Taxonomy.
	 * @param string $template  List template.
	 * @param string $edit_page Edit endpoint.
	 * @param string $add_page  Add endpoint.
	 * @param string $delete    Delete button class.
	 */
	public function test_term_lists_show_each_control_only_with_its_action( $area, $taxonomy, $template, $edit_page, $add_page, $delete ) {
		$id       = self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => 'Plain Name',
			)
		);
		$edit_url = esc_url( storesuite_get_navigation_url( $edit_page ) . $id );
		$add_url  = esc_url( storesuite_get_navigation_url( $add_page ) );

		$this->sign_in_as_staff( $area . '.view' );
		$html = $this->render( $template );
		$this->assertStringContainsString( 'Plain Name', $html );
		$this->assertStringNotContainsString( $edit_url, $html, 'The name shows as plain text.' );
		$this->assertStringNotContainsString( 'storesuite-item-quick-edit', $html );
		$this->assertStringNotContainsString( $delete, $html );
		$this->assertStringNotContainsString( 'storesuite-bulk-action-select', $html );
		$this->assertStringNotContainsString( 'type="checkbox"', $html, 'Nothing to select rows for.' );
		$this->assertStringNotContainsString( $add_url, $html );

		$this->sign_in_as_staff( $area . '.view', $area . '.edit' );
		$html = $this->render( $template );
		$this->assertStringContainsString( $edit_url, $html );
		$this->assertStringContainsString( 'storesuite-item-quick-edit', $html );
		$this->assertStringNotContainsString( $delete, $html );

		$this->sign_in_as_staff( $area . '.view', $area . '.delete', $area . '.create' );
		$html = $this->render( $template );
		$this->assertStringContainsString( $delete, $html );
		$this->assertStringContainsString( 'storesuite-bulk-action-select', $html );
		$this->assertStringContainsString( 'storesuite-bulk-select-all', $html );
		$this->assertStringContainsString( 'storesuite-bulk-cb', $html );
		$this->assertStringContainsString( $add_url, $html );
		$this->assertStringNotContainsString( $edit_url, $html );
	}

	public function test_attribute_screens_show_each_control_only_with_its_action() {
		wc_create_attribute(
			array(
				'name' => 'Colour',
				'slug' => 'colour',
			)
		);
		register_taxonomy( 'pa_colour', 'product' );
		$term = wp_insert_term( 'Teal', 'pa_colour' );

		$this->sign_in_as_staff( 'attributes.view' );
		$list = $this->render( 'attributes/attributes' );
		$this->assertStringContainsString( 'Configure terms', $list, 'The terms list is a view page.' );
		$this->assertStringNotContainsString( 'storesuite-item-quick-edit', $list );
		$this->assertStringNotContainsString( 'storesuite-delete-attribute', $list );
		$this->assertStringNotContainsString( esc_url( storesuite_get_navigation_url( 'add-new-attribute' ) ), $list );

		$_GET['taxonomy'] = 'pa_colour';
		$_GET['term_id']  = $term['term_id'];
		$terms            = $this->render( 'attributes/attribute-terms' );
		$this->assertStringNotContainsString( 'storesuite-edit-attribute-term', $terms, 'No edit form without edit.' );
		$this->assertStringNotContainsString( 'storesuite-add-attribute-term', $terms, 'No add form without add.' );
		$this->assertMatchesRegularExpression( '#<td data-title="Name">\s*Teal\s*</td>#', $terms );
		$this->assertStringNotContainsString( 'storesuite-bulk-action-select', $terms );

		$this->sign_in_as_staff( 'attributes.view', 'attributes.edit' );
		$terms = $this->render( 'attributes/attribute-terms' );
		$this->assertStringContainsString( 'storesuite-edit-attribute-term', $terms );
		$this->assertStringContainsString( 'storesuite-item-quick-edit', $terms );
		$this->assertStringNotContainsString( 'storesuite-delete-attribute-term', $terms );

		$this->sign_in_as_staff( 'attributes.view', 'attributes.create', 'attributes.delete' );
		$terms = $this->render( 'attributes/attribute-terms' );
		$this->assertStringContainsString( 'storesuite-add-attribute-term', $terms, 'Without edit the form adds terms instead.' );
		$this->assertStringContainsString( 'storesuite-delete-attribute-term', $terms );
		$this->assertStringContainsString( 'storesuite-bulk-action-select', $terms );

		unset( $_GET['taxonomy'], $_GET['term_id'] );
	}

	public function test_the_attribute_terms_screen_only_lists_attribute_terms() {
		wp_insert_term( 'Hidden Category', 'product_cat' );
		$this->sign_in_as_staff( 'attributes.view' );

		$_GET['taxonomy'] = 'product_cat';
		$screen           = $this->render( 'attributes/attribute-terms' );
		unset( $_GET['taxonomy'] );

		$this->assertStringContainsString( 'Invalid attribute.', $screen );
		$this->assertStringNotContainsString( 'Hidden Category', $screen );
	}

	/**
	 * A dashboard template as the current user sees it.
	 *
	 * @param string $template Template name.
	 * @return string
	 */
	private function render( $template ) {
		ob_start();
		storesuite_get_template_part( $template );
		return ob_get_clean();
	}
}
