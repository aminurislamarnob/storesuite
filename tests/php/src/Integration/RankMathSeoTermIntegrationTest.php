<?php
/**
 * Tests for the Rank Math SEO card on the category, brand and tag forms.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Integration;

use PluginizeLab\StoreSuite\Integration\RankMathSeoTermIntegration;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Rank Math is not installed on CI, so the integration's Rank Math touch
 * points (active check, settings, capabilities, variable resolution) are
 * overridden by a test double. Meta writes fall through to real term meta
 * under Rank Math's native keys, and saves go through the real core term
 * hooks fired by `wp_insert_term()` / `wp_update_term()`.
 */
class RankMathSeoTermIntegrationTest extends StoreSuiteTestCase {

	/**
	 * Form nonce slugs per taxonomy, as the StoreSuite term controllers use them.
	 */
	const NONCE_SLUGS = array(
		'product_cat'   => 'product_category',
		'product_tag'   => 'product_tag',
		'product_brand' => 'product_brand',
	);

	/**
	 * Integrations built by the test, unhooked on tear down.
	 *
	 * @var RankMathSeoTermIntegration[]
	 */
	private $integrations = array();

	/**
	 * Set up the test fixture.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * Tear down the test fixture.
	 *
	 * @return void
	 */
	public function tear_down() {
		foreach ( $this->integrations as $integration ) {
			remove_action( 'created_term', array( $integration, 'save' ), 10 );
			remove_action( 'edit_term', array( $integration, 'save' ), 10 );
			remove_action( 'storesuite_term_form_after_fields', array( $integration, 'render_card' ), 10 );
			remove_action( 'wp_enqueue_scripts', array( $integration, 'enqueue_assets' ), 20 );
			remove_filter( 'storesuite_term_pre_save_validation', array( $integration, 'validate' ), 10 );
		}

		$_POST = array();

		parent::tear_down();
	}

	/**
	 * Build the integration with Rank Math reported as active or inactive.
	 *
	 * @param bool  $active  Whether Rank Math should be the selected editor.
	 * @param array $options Rank Math settings keyed by dotted key (`titles.tax_product_cat_title`),
	 *                       plus `__caps` (granted `rank_math_*` capabilities without the prefix),
	 *                       `__variables` (server-resolved values by name) and
	 *                       `__form_taxonomy` (the dashboard term form being viewed).
	 *
	 * @return RankMathSeoTermIntegration
	 */
	private function make_integration( bool $active = true, array $options = array() ): RankMathSeoTermIntegration {
		$options = array_merge(
			array(
				'titles.tax_product_cat_add_meta_box'   => true,
				'titles.tax_product_tag_add_meta_box'   => true,
				'titles.tax_product_brand_add_meta_box' => true,
				'__caps'                                => array( 'onpage_general' ),
				'__variables'                           => array(),
			),
			$options
		);
		// A null option stands for a Rank Math setting that was never saved.
		$options = array_filter(
			$options,
			function ( $value ) {
				return null !== $value;
			}
		);

		$integration = new class( array( '__active' => $active ) + $options ) extends RankMathSeoTermIntegration {
			use RankMathFakeEnvironment;
		};

		$this->integrations[] = $integration;

		return $integration;
	}

	public function test_hooks_into_the_term_forms_only_when_rank_math_is_the_selected_editor() {
		$active = $this->make_integration( true );
		$this->assertSame( 10, has_action( 'storesuite_term_form_after_fields', array( $active, 'render_card' ) ) );
		$this->assertSame( 10, has_action( 'created_term', array( $active, 'save' ) ) );
		$this->assertSame( 10, has_action( 'edit_term', array( $active, 'save' ) ) );
		$this->assertSame( 10, has_filter( 'storesuite_term_pre_save_validation', array( $active, 'validate' ) ) );
		$this->assertSame( 20, has_action( 'wp_enqueue_scripts', array( $active, 'enqueue_assets' ) ) );

		$inactive = $this->make_integration( false );
		$this->assertFalse( has_action( 'storesuite_term_form_after_fields', array( $inactive, 'render_card' ) ) );
		$this->assertFalse( has_action( 'created_term', array( $inactive, 'save' ) ) );
		$this->assertFalse( has_action( 'edit_term', array( $inactive, 'save' ) ) );
		$this->assertFalse( has_filter( 'storesuite_term_pre_save_validation', array( $inactive, 'validate' ) ) );
		$this->assertFalse( has_action( 'wp_enqueue_scripts', array( $inactive, 'enqueue_assets' ) ) );
	}

	/**
	 * Post a term form the way the dashboard does: the card marker, that
	 * form's nonce and the SEO fields, slashed like real request data.
	 *
	 * @param array  $fields   Field values keyed by Rank Math meta key (without prefix).
	 * @param string $taxonomy Taxonomy the form belongs to.
	 * @param string $form     `add` or `edit`.
	 *
	 * @return void
	 */
	private function post_form( array $fields, string $taxonomy, string $form ): void {
		$slug  = self::NONCE_SLUGS[ $taxonomy ];
		$_POST = array(
			RankMathSeoTermIntegration::FORM_MARKER   => '1',
			'storesuite_' . $form . '_' . $slug . '_nonce' => wp_create_nonce( '_storesuite_' . $form . '_' . $slug . '_' ),
		);

		foreach ( $fields as $key => $value ) {
			$_POST[ RankMathSeoTermIntegration::FIELD_PREFIX . $key ] = wp_slash( $value );
		}
	}

	/**
	 * Create a term the way the add form's controller does, with the form posted.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $fields   Posted SEO fields.
	 *
	 * @return int Term ID.
	 */
	private function create_term_from_form( string $taxonomy, array $fields ): int {
		$this->post_form( $fields, $taxonomy, 'add' );
		$created = wp_insert_term( 'New ' . $taxonomy . ' ' . wp_generate_password( 6, false ), $taxonomy );
		$this->assertIsArray( $created );

		return (int) $created['term_id'];
	}

	/**
	 * Update a term the way the edit form's controller does, with the form posted.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @param array  $fields   Posted SEO fields.
	 *
	 * @return void
	 */
	private function update_term_from_form( int $term_id, string $taxonomy, array $fields ): void {
		$this->post_form( $fields, $taxonomy, 'edit' );
		wp_update_term( $term_id, $taxonomy, array( 'description' => 'Edited on the form' ) );
	}

	/**
	 * Data for the three taxonomies the dashboard edits.
	 *
	 * @return array
	 */
	public function provide_taxonomies(): array {
		return array(
			'category' => array( 'product_cat' ),
			'tag'      => array( 'product_tag' ),
			'brand'    => array( 'product_brand' ),
		);
	}

	/**
	 * @dataProvider provide_taxonomies
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_a_new_term_gets_its_seo_values_on_its_first_save( string $taxonomy ) {
		$this->make_integration();

		$term_id = $this->create_term_from_form(
			$taxonomy,
			array(
				'title'         => 'Cosy <b>hoodies</b> %sep% %sitename%',
				'description'   => 'Warm "fleece" hoodies, it\'s 100% cotton.',
				'focus_keyword' => ' hoodies , fleece,Hoodies,,cotton ',
			)
		);

		$this->assertSame( 'Cosy hoodies %sep% %sitename%', get_term_meta( $term_id, 'rank_math_title', true ) );
		$this->assertSame( 'Warm "fleece" hoodies, it\'s 100% cotton.', get_term_meta( $term_id, 'rank_math_description', true ) );
		$this->assertSame( 'hoodies,fleece,cotton', get_term_meta( $term_id, 'rank_math_focus_keyword', true ) );
	}
	/**
	 * @dataProvider provide_taxonomies
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_editing_a_term_updates_clears_and_preserves_its_seo_values( string $taxonomy ) {
		$this->make_integration();
		$term_id = $this->create_term_from_form(
			$taxonomy,
			array(
				'title'         => 'First title',
				'description'   => 'First description',
				'focus_keyword' => 'first',
			)
		);

		// The description field is not part of this submission, so it stays.
		$this->update_term_from_form(
			$term_id,
			$taxonomy,
			array(
				'title'         => 'Second title',
				'focus_keyword' => ' , ',
			)
		);

		$this->assertSame( 'Second title', get_term_meta( $term_id, 'rank_math_title', true ) );
		$this->assertSame( 'First description', get_term_meta( $term_id, 'rank_math_description', true ) );
		// A cleared override is removed, so Rank Math's template applies again.
		$this->assertFalse( metadata_exists( 'term', $term_id, 'rank_math_focus_keyword' ) );

		$this->update_term_from_form( $term_id, $taxonomy, array( 'description' => '   ' ) );

		$this->assertFalse( metadata_exists( 'term', $term_id, 'rank_math_description' ) );
		$this->assertSame( 'Second title', get_term_meta( $term_id, 'rank_math_title', true ) );
	}

	public function test_focus_keywords_are_capped_at_rank_maths_five() {
		$this->make_integration();

		$term_id = $this->create_term_from_form( 'product_cat', array( 'focus_keyword' => 'one,two,three,four,five,six' ) );

		$this->assertSame( 'one,two,three,four,five', get_term_meta( $term_id, 'rank_math_focus_keyword', true ) );
	}

	/**
	 * Store SEO values on a term outside any form.
	 *
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return int Term ID.
	 */
	private function make_term_with_seo_values( string $taxonomy ): int {
		$term_id = self::factory()->term->create( array( 'taxonomy' => $taxonomy ) );
		update_term_meta( $term_id, 'rank_math_title', 'Protected title' );
		update_term_meta( $term_id, 'rank_math_description', 'Protected description' );
		update_term_meta( $term_id, 'rank_math_focus_keyword', 'protected' );

		return $term_id;
	}

	/**
	 * Assert a term still holds the values from make_term_with_seo_values().
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return void
	 */
	private function assertSeoValuesPreserved( int $term_id ): void {
		$this->assertSame( 'Protected title', get_term_meta( $term_id, 'rank_math_title', true ) );
		$this->assertSame( 'Protected description', get_term_meta( $term_id, 'rank_math_description', true ) );
		$this->assertSame( 'protected', get_term_meta( $term_id, 'rank_math_focus_keyword', true ) );
	}

	/**
	 * Values a restricted or forged submission tries to write.
	 *
	 * @return array
	 */
	private function injected_fields(): array {
		return array(
			'title'         => 'Injected',
			'description'   => '',
			'focus_keyword' => 'injected',
		);
	}

	public function test_an_ordinary_term_save_without_the_card_preserves_its_seo_values() {
		$this->make_integration();
		$term_id = $this->make_term_with_seo_values( 'product_cat' );

		// The form nonce is there, but the card was not shown, e.g. the user may not edit SEO.
		$this->post_form( array(), 'product_cat', 'edit' );
		unset( $_POST[ RankMathSeoTermIntegration::FORM_MARKER ] );
		$_POST[ RankMathSeoTermIntegration::FIELD_PREFIX . 'title' ] = '';
		wp_update_term( $term_id, 'product_cat', array( 'name' => 'Renamed' ) );

		$this->assertSeoValuesPreserved( $term_id );
	}

	/**
	 * Data for the save gates: integration options, acting user, and the
	 * taxonomy and form whose nonce is posted.
	 *
	 * @return array
	 */
	public function provide_denied_saves(): array {
		return array(
			'no onpage_general capability'           => array( array( '__caps' => array( 'onpage_social', 'onpage_advanced' ) ), 'shop_manager', 'product_cat', 'edit' ),
			'category panel switched off'            => array( array( 'titles.tax_product_cat_add_meta_box' => false ), 'shop_manager', 'product_cat', 'edit' ),
			'category panel setting never saved'     => array( array( 'titles.tax_product_cat_add_meta_box' => null ), 'shop_manager', 'product_cat', 'edit' ),
			'user cannot manage the store'           => array( array(), 'customer', 'product_cat', 'edit' ),
			'nonce of another taxonomy form'         => array( array(), 'shop_manager', 'product_tag', 'edit' ),
			'add-form nonce on an edit'              => array( array(), 'shop_manager', 'product_cat', 'add' ),
		);
	}

	/**
	 * @dataProvider provide_denied_saves
	 *
	 * @param array  $options    Integration options.
	 * @param string $user       Fixture user acting.
	 * @param string $nonce_tax  Taxonomy whose form nonce is posted.
	 * @param string $nonce_form Form (`add` or `edit`) whose nonce is posted.
	 */
	public function test_a_save_the_editor_may_not_make_preserves_every_stored_value( array $options, string $user, string $nonce_tax, string $nonce_form ) {
		$term_id = $this->make_term_with_seo_values( 'product_cat' );
		wp_set_current_user( 'customer' === $user ? $this->customer_id : $this->shop_manager_id );
		$this->make_integration( true, $options );

		$this->post_form( $this->injected_fields(), $nonce_tax, $nonce_form );
		wp_update_term( $term_id, 'product_cat', array( 'description' => 'Edited' ) );

		$this->assertSeoValuesPreserved( $term_id );
	}

	public function test_staff_save_seo_values_with_the_term_areas_add_or_edit_permission() {
		$this->make_integration();

		$this->sign_in_as_staff( 'brands.view', 'brands.create' );
		$term_id = $this->create_term_from_form( 'product_brand', array( 'title' => 'Added by staff' ) );
		$this->assertSame( 'Added by staff', get_term_meta( $term_id, 'rank_math_title', true ) );

		$this->update_term_from_form( $term_id, 'product_brand', array( 'title' => 'Edited without edit' ) );
		$this->assertSame( 'Added by staff', get_term_meta( $term_id, 'rank_math_title', true ), 'Add alone does not edit.' );

		$this->sign_in_as_staff( 'brands.view', 'brands.edit' );
		$this->update_term_from_form( $term_id, 'product_brand', array( 'title' => 'Edited by staff' ) );
		$this->assertSame( 'Edited by staff', get_term_meta( $term_id, 'rank_math_title', true ) );
	}

	public function test_terms_outside_the_dashboards_taxonomies_are_never_written() {
		$this->make_integration( true, array( 'titles.tax_post_tag_add_meta_box' => true ) );
		$term_id = self::factory()->term->create( array( 'taxonomy' => 'post_tag' ) );

		$this->post_form( $this->injected_fields(), 'product_tag', 'edit' );
		wp_update_term( $term_id, 'post_tag', array( 'description' => 'Edited' ) );

		$this->assertFalse( metadata_exists( 'term', $term_id, 'rank_math_title' ) );
	}

	public function test_each_taxonomys_panel_setting_only_gates_its_own_terms() {
		$this->make_integration( true, array( 'titles.tax_product_tag_add_meta_box' => false ) );

		$category_id = $this->create_term_from_form( 'product_cat', array( 'title' => 'Category title' ) );
		$tag_id      = $this->create_term_from_form( 'product_tag', array( 'title' => 'Tag title' ) );
		$brand_id    = $this->create_term_from_form( 'product_brand', array( 'title' => 'Brand title' ) );

		$this->assertSame( 'Category title', get_term_meta( $category_id, 'rank_math_title', true ) );
		$this->assertFalse( metadata_exists( 'term', $tag_id, 'rank_math_title' ) );
		$this->assertSame( 'Brand title', get_term_meta( $brand_id, 'rank_math_title', true ) );
	}
	/**
	 * Render the card for a taxonomy's form and return its HTML.
	 *
	 * @param RankMathSeoTermIntegration $integration Integration.
	 * @param string                     $taxonomy    Taxonomy of the form.
	 * @param int                        $term_id     Term being edited, 0 for the add form.
	 *
	 * @return string
	 */
	private function render( RankMathSeoTermIntegration $integration, string $taxonomy, int $term_id = 0 ): string {
		ob_start();
		$integration->render_card( $taxonomy, $term_id ? get_term( $term_id, $taxonomy ) : null );
		return (string) ob_get_clean();
	}

	/**
	 * @dataProvider provide_taxonomies
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_the_add_form_offers_empty_general_fields_that_inherit_rank_maths_defaults( string $taxonomy ) {
		$html = $this->render( $this->make_integration(), $taxonomy );

		$this->assertStringContainsString( 'id="storesuite-rank-math-term-seo"', $html );
		$this->assertStringContainsString( 'SEO (Rank Math)', $html );
		$this->assertStringContainsString( 'name="storesuite_rank_math_term_seo" value="1"', $html );
		// Without a saved template, Rank Math's own term defaults apply (as in its wp-admin panel).
		$this->assertMatchesRegularExpression( '/<input[^>]+name="storesuite_rank_math_term_title"[^>]+value=""[^>]+placeholder="%term% %sep% %sitename%"/', $html );
		$this->assertMatchesRegularExpression( '/<textarea[^>]+name="storesuite_rank_math_term_description"[^>]+placeholder="%term_description%"[^>]*><\/textarea>/', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="storesuite_rank_math_term_focus_keyword"[^>]+value=""/', $html );
		$this->assertStringContainsString( 'storesuite-seo-preview', $html );
	}

	public function test_the_card_shows_the_taxonomys_own_rank_math_templates() {
		$integration = $this->make_integration(
			true,
			array(
				'titles.tax_product_brand_title'       => 'Shop %term% %sep% %sitename%',
				'titles.tax_product_brand_description' => 'All %term% products.',
			)
		);

		$brand    = $this->render( $integration, 'product_brand' );
		$category = $this->render( $integration, 'product_cat' );

		$this->assertStringContainsString( 'placeholder="Shop %term% %sep% %sitename%"', $brand );
		$this->assertStringContainsString( 'placeholder="All %term% products."', $brand );
		$this->assertStringContainsString( 'placeholder="%term% %sep% %sitename%"', $category );
	}

	/**
	 * @dataProvider provide_taxonomies
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_the_edit_form_shows_the_terms_stored_rank_math_values( string $taxonomy ) {
		$term_id = self::factory()->term->create( array( 'taxonomy' => $taxonomy ) );
		update_term_meta( $term_id, 'rank_math_title', 'Stored "title" %sep% %sitename%' );
		update_term_meta( $term_id, 'rank_math_description', 'Stored <description>' );
		update_term_meta( $term_id, 'rank_math_focus_keyword', 'hoodie,fleece' );

		$html = $this->render( $this->make_integration(), $taxonomy, $term_id );

		$this->assertStringContainsString( 'value="Stored &quot;title&quot; %sep% %sitename%"', $html );
		$this->assertStringContainsString( '>Stored &lt;description&gt;</textarea>', $html );
		$this->assertStringContainsString( 'value="hoodie,fleece"', $html );
	}

	public function test_no_card_is_shown_where_rank_math_hides_its_panel_or_the_user_may_not_edit_it() {
		$this->assertSame( '', $this->render( $this->make_integration( true, array( '__caps' => array() ) ), 'product_cat' ) );
		$this->assertSame( '', $this->render( $this->make_integration( true, array( 'titles.tax_product_tag_add_meta_box' => false ) ), 'product_tag' ) );
		$this->assertSame( '', $this->render( $this->make_integration( true, array( 'titles.tax_product_brand_add_meta_box' => null ) ), 'product_brand' ) );
		$this->assertSame( '', $this->render( $this->make_integration( true, array( 'titles.tax_post_tag_add_meta_box' => true ) ), 'post_tag' ) );

		// Hiding one taxonomy's panel leaves the others alone.
		$integration = $this->make_integration( true, array( 'titles.tax_product_tag_add_meta_box' => false ) );
		$this->assertStringContainsString( 'storesuite-rank-math-term-seo', $this->render( $integration, 'product_cat' ) );
	}
	public function test_the_preview_inherits_the_taxonomys_rank_math_templates_and_reads_the_live_form() {
		update_option( 'blogname', 'Hoodie Shop' );
		$integration = $this->make_integration(
			true,
			array(
				'titles.title_separator'         => '|',
				'titles.tax_product_tag_title'   => '%term% tag %sep% %sitename%',
				'titles.tax_product_tag_description' => 'Everything tagged %term%.',
			)
		);

		$category = $integration->get_script_data( 'product_cat' );
		$tag      = $integration->get_script_data( 'product_tag' );

		$this->assertSame( '%term% %sep% %sitename%', $category['titleTemplate'] );
		$this->assertSame( '%term_description%', $category['descTemplate'] );
		$this->assertSame( '%term% tag %sep% %sitename%', $tag['titleTemplate'] );
		$this->assertSame( 'Everything tagged %term%.', $tag['descTemplate'] );
		$this->assertSame( '%', $category['variableDelimiter'] );
		$this->assertSame( '|', $category['replacements']['sep'] );
		$this->assertSame( 'Hoodie Shop', $category['replacements']['sitename'] );
		$this->assertSame(
			array(
				'name'        => '#product_category_name',
				'slug'        => '#product_category_slug',
				'description' => '#product_category_description',
			),
			$category['fields']
		);
		$this->assertSame( '#name', $tag['fields']['name'] );
		$this->assertContains( 'term', wp_list_pluck( $category['variables'], 'name' ) );
		$this->assertContains( 'term_description', wp_list_pluck( $category['variables'], 'name' ) );
	}

	public function test_the_preview_on_the_edit_form_gets_rank_maths_values_for_variables_the_form_cannot_supply() {
		$term_id     = self::factory()->term->create( array( 'taxonomy' => 'product_brand' ) );
		$integration = $this->make_integration(
			true,
			array(
				'titles.tax_product_brand_title' => '%term% %customterm% %sep% %sitename%',
				'__variables'                    => array(
					'customterm' => 'Resolved by Rank Math',
					// Live values come from the form, never from the stored term.
					'term'       => 'Stale stored name',
				),
			)
		);

		$edit = $integration->get_script_data( 'product_brand', get_term( $term_id, 'product_brand' ) );
		$add  = $integration->get_script_data( 'product_brand' );

		$this->assertSame( 'Resolved by Rank Math', $edit['replacements']['customterm'] );
		$this->assertArrayNotHasKey( 'term', $edit['replacements'] );
		$this->assertArrayNotHasKey( 'customterm', $add['replacements'] );
	}
	public function test_the_preview_script_loads_only_on_term_forms_that_show_the_card() {
		wp_dequeue_script( 'storesuite_term_rank_math_seo_script' );
		$this->make_integration()->enqueue_assets();
		$this->assertFalse( wp_script_is( 'storesuite_term_rank_math_seo_script', 'enqueued' ), 'Not on other pages.' );

		$this->make_integration(
			true,
			array(
				'__form_taxonomy'                      => 'product_tag',
				'titles.tax_product_tag_add_meta_box' => false,
			)
		)->enqueue_assets();
		$this->assertFalse( wp_script_is( 'storesuite_term_rank_math_seo_script', 'enqueued' ), 'Not where Rank Math hides its panel.' );

		$this->make_integration( true, array( '__form_taxonomy' => 'product_tag' ) )->enqueue_assets();
		$this->assertTrue( wp_script_is( 'storesuite_term_rank_math_seo_script', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'storesuite_seo_preview_script', 'enqueued' ) );
		$this->assertStringContainsString( 'StoreSuite_TermRankMathSeo', (string) wp_scripts()->get_data( 'storesuite_term_rank_math_seo_script', 'data' ) );

		wp_dequeue_script( 'storesuite_term_rank_math_seo_script' );
		wp_dequeue_script( 'storesuite_seo_preview_script' );
	}

	/**
	 * Create an attachment of the given mime type.
	 *
	 * @param string $mime Mime type.
	 * @param string $file File path relative to the uploads directory.
	 *
	 * @return int
	 */
	private function make_attachment( string $mime, string $file ): int {
		return self::factory()->attachment->create(
			array(
				'post_mime_type' => $mime,
				'file'           => $file,
			)
		);
	}

	/**
	 * @dataProvider provide_taxonomies
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_a_new_term_gets_its_social_overrides_on_its_first_save( string $taxonomy ) {
		$this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) );
		$image = $this->make_attachment( 'image/jpeg', '2026/11/' . $taxonomy . '.jpg' );

		$term_id = $this->create_term_from_form(
			$taxonomy,
			array(
				'facebook_title'       => 'Share <b>%term%</b>',
				'facebook_description' => 'Warm "fleece", it\'s 100% cotton.',
				'facebook_image_id'    => (string) $image,
				'twitter_use_facebook' => 'off',
				'twitter_title'        => 'X title',
				'twitter_description'  => 'X description',
			)
		);

		$this->assertSame( 'Share %term%', get_term_meta( $term_id, 'rank_math_facebook_title', true ) );
		$this->assertSame( 'Warm "fleece", it\'s 100% cotton.', get_term_meta( $term_id, 'rank_math_facebook_description', true ) );
		$this->assertSame( (string) $image, get_term_meta( $term_id, 'rank_math_facebook_image_id', true ) );
		$this->assertSame( wp_get_attachment_url( $image ), get_term_meta( $term_id, 'rank_math_facebook_image', true ) );
		$this->assertSame( 'off', get_term_meta( $term_id, 'rank_math_twitter_use_facebook', true ) );
		$this->assertSame( 'X title', get_term_meta( $term_id, 'rank_math_twitter_title', true ) );
		$this->assertSame( 'X description', get_term_meta( $term_id, 'rank_math_twitter_description', true ) );
	}

	/**
	 * @dataProvider provide_taxonomies
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_clearing_a_terms_social_overrides_restores_rank_maths_fallbacks( string $taxonomy ) {
		$this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) );
		$image   = $this->make_attachment( 'image/jpeg', '2026/11/' . $taxonomy . '-x.jpg' );
		$term_id = $this->create_term_from_form(
			$taxonomy,
			array(
				'facebook_title'       => 'FB title',
				'twitter_use_facebook' => 'off',
				'twitter_image_id'     => (string) $image,
			)
		);

		$this->update_term_from_form(
			$term_id,
			$taxonomy,
			array(
				'facebook_title'       => '',
				'twitter_use_facebook' => 'on',
				'twitter_image_id'     => '',
				'twitter_image_marker' => 'remove',
			)
		);

		foreach ( array( 'facebook_title', 'twitter_use_facebook', 'twitter_image_id', 'twitter_image' ) as $key ) {
			$this->assertFalse( metadata_exists( 'term', $term_id, 'rank_math_' . $key ), $key );
		}
	}

	public function test_a_terms_social_values_survive_a_submission_from_an_editor_without_social_permission() {
		$term_id = self::factory()->term->create( array( 'taxonomy' => 'product_brand' ) );
		update_term_meta( $term_id, 'rank_math_facebook_title', 'Protected FB title' );
		update_term_meta( $term_id, 'rank_math_twitter_use_facebook', 'off' );
		update_term_meta( $term_id, 'rank_math_facebook_image_id', '42' );

		$this->make_integration( true, array( '__caps' => array( 'onpage_general' ) ) );
		$this->update_term_from_form(
			$term_id,
			'product_brand',
			array(
				'title'                 => 'Allowed title',
				'facebook_title'        => '',
				'twitter_use_facebook'  => 'on',
				'facebook_image_id'     => '',
				'facebook_image_marker' => 'remove',
			)
		);

		$this->assertSame( 'Allowed title', get_term_meta( $term_id, 'rank_math_title', true ) );
		$this->assertSame( 'Protected FB title', get_term_meta( $term_id, 'rank_math_facebook_title', true ) );
		$this->assertSame( 'off', get_term_meta( $term_id, 'rank_math_twitter_use_facebook', true ) );
		$this->assertSame( '42', get_term_meta( $term_id, 'rank_math_facebook_image_id', true ) );
	}

	/**
	 * @dataProvider provide_taxonomies
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_the_term_forms_show_a_social_tab_with_the_terms_stored_overrides( string $taxonomy ) {
		$term_id = self::factory()->term->create( array( 'taxonomy' => $taxonomy ) );
		update_term_meta( $term_id, 'rank_math_facebook_title', 'Stored FB title' );
		update_term_meta( $term_id, 'rank_math_twitter_use_facebook', 'off' );
		update_term_meta( $term_id, 'rank_math_twitter_description', 'Stored X <description>' );
		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_general', 'onpage_social' ) ) );

		$edit = $this->render( $integration, $taxonomy, $term_id );
		$add  = $this->render( $integration, $taxonomy );

		$this->assertStringContainsString( 'data-seo-tab="social"', $edit );
		$this->assertStringContainsString( 'value="Stored FB title"', $edit );
		$this->assertStringContainsString( '>Stored X &lt;description&gt;</textarea>', $edit );
		$this->assertDoesNotMatchRegularExpression( '/name="storesuite_rank_math_term_twitter_use_facebook"[^>]+value="on"[^>]+checked/', $edit );
		$this->assertStringContainsString( 'data-social-preview="facebook"', $add );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="storesuite_rank_math_term_facebook_title"[^>]+value=""/', $add );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_term_twitter_use_facebook"[^>]+value="on"[^>]+checked/', $add );

		$this->assertStringNotContainsString( 'data-seo-panel="social"', $this->render( $this->make_integration(), $taxonomy, $term_id ) );
	}

	public function test_the_term_social_previews_get_rank_maths_fallbacks_and_the_media_library() {
		$term_id = self::factory()->term->create( array( 'taxonomy' => 'product_tag' ) );
		update_term_meta( $term_id, 'rank_math_title', 'Stored SEO title' );
		$integration = $this->make_integration(
			true,
			array(
				'__caps'                  => array( 'onpage_social' ),
				'__form_taxonomy'         => 'product_tag',
				'titles.open_graph_image' => 'https://example.com/default.jpg',
			)
		);

		$data = $integration->get_script_data( 'product_tag', get_term( $term_id, 'product_tag' ) );
		$this->assertSame( 'https://example.com/default.jpg', $data['social']['defaultImage'] );
		$this->assertSame( 'Stored SEO title', $data['social']['seoTitle'] );

		// The tag forms do not load the media library themselves.
		$integration->enqueue_assets();
		$this->assertTrue( wp_script_is( 'media-editor', 'enqueued' ) || did_action( 'wp_enqueue_media' ) > 0 );

		wp_dequeue_script( 'storesuite_term_rank_math_seo_script' );
		wp_dequeue_script( 'storesuite_seo_preview_script' );
	}

	public function test_only_a_categorys_facebook_share_falls_back_to_the_term_image() {
		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) );

		// Rank Math's WooCommerce module adds the category image to the Facebook tags only.
		$this->assertSame( '#product_category_thumbnail_url', $integration->get_script_data( 'product_cat' )['termImageField'] );
		$this->assertSame( '', $integration->get_script_data( 'product_brand' )['termImageField'] );
		$this->assertSame( '', $integration->get_script_data( 'product_tag' )['termImageField'] );

		$category = $this->render( $integration, 'product_cat' );
		$this->assertMatchesRegularExpression( '/data-social-network="facebook".*Leave empty to share the category image/s', $category );
		$this->assertMatchesRegularExpression( '/data-social-network="twitter".*Leave empty to share Rank Math’s default share image\./s', $category );
		$this->assertSame( 1, substr_count( $category, 'category image' ) );
		$this->assertStringNotContainsString( 'brand image', $this->render( $integration, 'product_brand' ) );
	}

	/**
	 * An image attachment whose metadata lists a thumbnail and a large size.
	 *
	 * @param string $name File name without extension.
	 *
	 * @return int
	 */
	private function make_sized_image( string $name ): int {
		$id = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'file'           => '2026/11/' . $name . '.jpg',
			)
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'file'   => '2026/11/' . $name . '.jpg',
				'width'  => 1600,
				'height' => 900,
				'sizes'  => array(
					'thumbnail' => array(
						'file'      => $name . '-150x150.jpg',
						'width'     => 150,
						'height'    => 150,
						'mime-type' => 'image/jpeg',
					),
					'large'     => array(
						'file'      => $name . '-1024x576.jpg',
						'width'     => 1024,
						'height'    => 576,
						'mime-type' => 'image/jpeg',
					),
				),
			)
		);

		return $id;
	}

	public function test_the_facebook_preview_shares_the_category_image_at_a_large_size() {
		$image   = $this->make_sized_image( 'jackets' );
		$term_id = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		update_term_meta( $term_id, 'thumbnail_id', $image );

		$data = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) )
			->get_script_data( 'product_cat', get_term( $term_id, 'product_cat' ) );

		$this->assertStringEndsWith( '/2026/11/jackets-1024x576.jpg', $data['social']['shareImages'][ $image ] );
	}

	public function test_the_integration_is_registered_in_the_container() {
		$this->assertInstanceOf(
			RankMathSeoTermIntegration::class,
			\pluginizelab_storesuite()->storesuite_rank_math_seo_term_integration
		);
	}
}
