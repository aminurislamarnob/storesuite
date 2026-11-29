<?php
/**
 * Tests for the Advanced tab of the Rank Math SEO card on the category, brand and tag forms.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Integration;

use PluginizeLab\StoreSuite\Integration\RankMathSeoTermIntegration;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Canonical URL, robots, advanced robots and breadcrumb title on terms.
 * Rank Math's touch points are faked by `RankMathFakeEnvironment`; saves go
 * through the real core term hooks fired by `wp_insert_term()` /
 * `wp_update_term()` and land in term meta under Rank Math's native keys.
 */
class RankMathSeoTermAdvancedTest extends StoreSuiteTestCase {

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
		$this->tear_down_integrations();

		$_POST = array();

		parent::tear_down();
	}

	/**
	 * Build the integration in a fake Rank Math environment, unhooking any
	 * integration built before so only this one saves.
	 *
	 * @param array $options See `RankMathFakeEnvironment`. By default every
	 *                       taxonomy panel is on and the user may edit the
	 *                       General and Advanced tabs.
	 *
	 * @return RankMathSeoTermIntegration
	 */
	private function make_integration( array $options = array() ): RankMathSeoTermIntegration {
		$this->tear_down_integrations();

		$options = array_merge(
			array(
				'titles.tax_product_cat_add_meta_box'   => true,
				'titles.tax_product_tag_add_meta_box'   => true,
				'titles.tax_product_brand_add_meta_box' => true,
				'__caps'                                => array( 'onpage_general', 'onpage_advanced' ),
			),
			$options
		);

		$integration = new class( $options ) extends RankMathSeoTermIntegration {
			use RankMathFakeEnvironment;
		};

		$this->integrations[] = $integration;

		return $integration;
	}

	/**
	 * Unhook the integrations built so far.
	 *
	 * @return void
	 */
	private function tear_down_integrations(): void {
		foreach ( $this->integrations as $integration ) {
			remove_action( 'created_term', array( $integration, 'save' ), 10 );
			remove_action( 'edit_term', array( $integration, 'save' ), 10 );
			remove_action( 'storesuite_term_form_after_fields', array( $integration, 'render_card' ), 10 );
			remove_action( 'wp_enqueue_scripts', array( $integration, 'enqueue_assets' ), 20 );
			remove_filter( 'storesuite_term_pre_save_validation', array( $integration, 'validate' ), 10 );
		}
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
	 * A full set of explicit Advanced values as the form posts them.
	 *
	 * @return array
	 */
	private function explicit_advanced_fields(): array {
		return array(
			'robots'           => array(
				'mode'      => 'custom',
				'index'     => 'noindex',
				'noarchive' => '1',
			),
			'advanced_robots'  => array(
				'mode'              => 'custom',
				'max-video-preview' => array(
					'enabled' => '1',
					'value'   => '15',
				),
			),
			'canonical_url'    => 'https://example.com/original-archive/',
			'breadcrumb_title' => 'Short crumb',
		);
	}

	/**
	 * @dataProvider provide_taxonomies
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_a_new_term_gets_its_advanced_values_on_its_first_save( string $taxonomy ) {
		$this->make_integration( array( '__breadcrumbs' => true ) );

		$term_id = $this->create_term_from_form( $taxonomy, $this->explicit_advanced_fields() );

		$this->assertSame( array( 'noindex', 'noarchive' ), get_term_meta( $term_id, 'rank_math_robots', true ) );
		$this->assertSame( array( 'max-video-preview' => '15' ), get_term_meta( $term_id, 'rank_math_advanced_robots', true ) );
		$this->assertSame( 'https://example.com/original-archive/', get_term_meta( $term_id, 'rank_math_canonical_url', true ) );
		$this->assertSame( 'Short crumb', get_term_meta( $term_id, 'rank_math_breadcrumb_title', true ) );
	}

	/**
	 * Store explicit Advanced values on a term outside any form.
	 *
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return int Term ID.
	 */
	private function make_term_with_advanced_values( string $taxonomy ): int {
		$term_id = self::factory()->term->create( array( 'taxonomy' => $taxonomy ) );

		foreach ( $this->protected_values() as $key => $value ) {
			update_term_meta( $term_id, $key, $value );
		}

		return $term_id;
	}

	/**
	 * Stored Advanced values a restricted save must not change.
	 *
	 * @return array<string, mixed>
	 */
	private function protected_values(): array {
		return array(
			'rank_math_robots'           => array( 'noindex', 'nofollow' ),
			'rank_math_advanced_robots'  => array( 'max-snippet' => '50' ),
			'rank_math_canonical_url'    => 'https://example.com/original',
			'rank_math_breadcrumb_title' => 'Protected crumb',
		);
	}

	/**
	 * Assert a term still holds the values from make_term_with_advanced_values().
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return void
	 */
	private function assertAdvancedValuesPreserved( int $term_id ): void {
		foreach ( $this->protected_values() as $key => $value ) {
			$this->assertSame( $value, get_term_meta( $term_id, $key, true ), $key );
		}
	}

	/**
	 * @dataProvider provide_taxonomies
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_choosing_the_defaults_on_the_edit_form_clears_the_overrides_so_the_taxonomys_robots_apply( string $taxonomy ) {
		$this->make_integration( array( '__breadcrumbs' => true ) );
		$term_id = $this->make_term_with_advanced_values( $taxonomy );

		$this->update_term_from_form(
			$term_id,
			$taxonomy,
			array(
				'robots'           => array(
					'mode'  => 'default',
					'index' => 'noindex',
				),
				'advanced_robots'  => array( 'mode' => 'default' ),
				'canonical_url'    => '',
				'breadcrumb_title' => '',
			)
		);

		foreach ( array_keys( $this->protected_values() ) as $key ) {
			$this->assertFalse( metadata_exists( 'term', $term_id, $key ), $key );
		}
	}

	public function test_advanced_fields_missing_from_the_edit_form_are_preserved() {
		$this->make_integration( array( '__breadcrumbs' => true ) );
		$term_id = $this->make_term_with_advanced_values( 'product_cat' );

		$this->update_term_from_form( $term_id, 'product_cat', array( 'title' => 'Only the title' ) );

		$this->assertAdvancedValuesPreserved( $term_id );
		$this->assertSame( 'Only the title', get_term_meta( $term_id, 'rank_math_title', true ) );
	}

	/**
	 * Data for the Advanced gates: an editor who may change General values
	 * but not Advanced ones.
	 *
	 * @return array
	 */
	public function provide_restricted_editors(): array {
		return array(
			'no onpage_advanced capability'  => array( array( '__caps' => array( 'onpage_general' ) ) ),
			'Rank Math not in Advanced Mode' => array( array( '__advanced_mode' => false ) ),
		);
	}

	/**
	 * @dataProvider provide_restricted_editors
	 *
	 * @param array $options Integration options.
	 */
	public function test_a_restricted_save_preserves_protected_advanced_values_even_when_they_are_submitted( array $options ) {
		$this->make_integration( array_merge( array( '__breadcrumbs' => true ), $options ) );
		$term_id = $this->make_term_with_advanced_values( 'product_brand' );

		$this->update_term_from_form(
			$term_id,
			'product_brand',
			array(
				'title'            => 'Allowed title',
				'robots'           => array( 'mode' => 'default' ),
				'advanced_robots'  => array(
					'mode'        => 'custom',
					'max-snippet' => array(
						'enabled' => '1',
						'value'   => '1',
					),
				),
				'canonical_url'    => 'https://attacker.example/',
				'breadcrumb_title' => 'Injected',
			)
		);

		$this->assertAdvancedValuesPreserved( $term_id );
		$this->assertSame( 'Allowed title', get_term_meta( $term_id, 'rank_math_title', true ) );
	}

	/**
	 * Run the term forms' pre-save validation the way the term controllers do.
	 *
	 * @param string $taxonomy Taxonomy of the form.
	 * @param string $form     `add` or `edit`.
	 * @param int    $term_id  Term being edited, 0 on the add form.
	 *
	 * @return \WP_Error|null
	 */
	private function validate_form( string $taxonomy, string $form, int $term_id = 0 ) {
		return apply_filters( 'storesuite_term_pre_save_validation', null, $taxonomy, $form, $term_id );
	}

	/**
	 * @dataProvider provide_taxonomies
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_a_canonical_url_that_is_not_a_full_web_address_refuses_the_term_form( string $taxonomy ) {
		$this->make_integration();

		foreach ( array( 'add', 'edit' ) as $form ) {
			$this->post_form( array( 'canonical_url' => 'example.com/archive' ), $taxonomy, $form );
			$error = $this->validate_form( $taxonomy, $form );

			$this->assertInstanceOf( \WP_Error::class, $error, $form );
			$this->assertSame( array( 'The canonical URL must be a full web address starting with https:// or http://.' ), $error->get_error_messages(), $form );
		}
	}

	public function test_a_full_or_empty_canonical_url_passes_the_term_form_validation() {
		$this->make_integration();

		foreach ( array( 'https://example.com/archive/', ' http://example.com/a ', '' ) as $url ) {
			$this->post_form( array( 'canonical_url' => $url ), 'product_cat', 'edit' );
			$this->assertNull( $this->validate_form( 'product_cat', 'edit', 1 ), $url );
		}
	}

	public function test_the_term_form_validation_ignores_forms_without_an_editable_canonical_url() {
		// A restricted editor: the posted canonical URL is never saved, so it is not checked either.
		$this->make_integration( array( '__caps' => array( 'onpage_general' ) ) );
		$this->post_form( array( 'canonical_url' => 'example.com/archive' ), 'product_cat', 'add' );
		$this->assertNull( $this->validate_form( 'product_cat', 'add' ) );

		// Rank Math's panel is off for tags.
		$this->make_integration( array( 'titles.tax_product_tag_add_meta_box' => false ) );
		$this->post_form( array( 'canonical_url' => 'example.com/archive' ), 'product_tag', 'add' );
		$this->assertNull( $this->validate_form( 'product_tag', 'add' ) );

		// No card on the form.
		$this->make_integration();
		$this->post_form( array( 'canonical_url' => 'example.com/archive' ), 'product_cat', 'add' );
		unset( $_POST[ RankMathSeoTermIntegration::FORM_MARKER ] );
		$this->assertNull( $this->validate_form( 'product_cat', 'add' ) );
	}

	public function test_an_invalid_canonical_url_refuses_the_real_category_form_and_keeps_the_stored_value() {
		$this->make_integration();
		$term_id = $this->make_term_with_advanced_values( 'product_cat' );

		$this->post_form( array( 'canonical_url' => 'not a url' ), 'product_cat', 'edit' );
		$error = $this->validate_form( 'product_cat', 'edit', $term_id );

		$this->assertInstanceOf( \WP_Error::class, $error );
		$this->assertSame( 'https://example.com/original', get_term_meta( $term_id, 'rank_math_canonical_url', true ) );
	}

	public function test_a_restricted_add_form_cannot_set_advanced_values_on_a_new_term() {
		$this->make_integration( array( '__caps' => array( 'onpage_general' ) ) );

		$term_id = $this->create_term_from_form( 'product_tag', $this->explicit_advanced_fields() );

		$this->assertFalse( metadata_exists( 'term', $term_id, 'rank_math_robots' ) );
		$this->assertFalse( metadata_exists( 'term', $term_id, 'rank_math_canonical_url' ) );
	}

	/**
	 * Render the card for a taxonomy's form and return its Advanced panel, '' when there is none.
	 *
	 * @param RankMathSeoTermIntegration $integration Integration.
	 * @param string                     $taxonomy    Taxonomy of the form.
	 * @param int                        $term_id     Term being edited, 0 for the add form.
	 *
	 * @return string
	 */
	private function render_advanced_panel( RankMathSeoTermIntegration $integration, string $taxonomy, int $term_id = 0 ): string {
		ob_start();
		$integration->render_card( $taxonomy, $term_id ? get_term( $term_id, $taxonomy ) : null );
		$html = (string) ob_get_clean();

		return preg_match( '/<div[^>]+data-seo-panel="advanced".*/s', $html, $match ) ? $match[0] : '';
	}

	public function test_each_taxonomys_add_form_inherits_its_own_rank_math_robots() {
		$integration = $this->make_integration(
			array(
				// Rank Math's install defaults keep tag archives out of search results.
				'titles.tax_product_tag_custom_robots'   => true,
				'titles.tax_product_tag_robots'          => array( 'noindex' ),
				'titles.tax_product_tag_advanced_robots' => array( 'max-image-preview' => 'standard' ),
				'titles.robots_global'                   => array( 'index', 'noarchive' ),
			)
		);

		$tag      = $this->render_advanced_panel( $integration, 'product_tag' );
		$category = $this->render_advanced_panel( $integration, 'product_cat' );

		$this->assertStringContainsString( "<option value=\"default\" selected='selected'>Default (noindex, follow)</option>", $tag );
		$this->assertStringContainsString( "<option value=\"default\" selected='selected'>Default (max-image-preview:standard)</option>", $tag );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_term_robots\[index\]" value="noindex"\s+checked/', $tag );
		$this->assertStringContainsString( "<option value=\"default\" selected='selected'>Default (index, follow, noarchive)</option>", $category );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_term_robots\[noarchive\]" value="1"\s+checked/', $category );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="storesuite_rank_math_term_canonical_url"[^>]+value=""[^>]+placeholder="https:\/\/"/', $category );
	}

	public function test_the_card_explains_that_rank_math_keeps_empty_archives_out_of_search_results() {
		$on  = $this->render_advanced_panel( $this->make_integration( array( 'titles.noindex_empty_taxonomies' => true ) ), 'product_cat' );
		$off = $this->render_advanced_panel( $this->make_integration( array( 'titles.noindex_empty_taxonomies' => false ) ), 'product_cat' );

		$this->assertStringContainsString( 'no products', $on );
		$this->assertStringNotContainsString( 'no products', $off );
	}

	public function test_the_default_robots_say_noindex_while_rank_math_keeps_the_empty_archive_out_of_search_results() {
		$integration = $this->make_integration( array( 'titles.noindex_empty_taxonomies' => true ) );
		$empty       = (int) self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$filled      = (int) self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$parent      = (int) self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$child       = (int) self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'parent'   => $parent,
			)
		);
		$product     = self::factory()->post->create( array( 'post_type' => 'product' ) );
		wp_set_object_terms( $product, array( $filled, $child ), 'product_cat' );

		$default = "<option value=\"default\" selected='selected'>Default (%s)</option>";

		// A new term has no products yet.
		$this->assertStringContainsString( sprintf( $default, 'noindex, follow' ), $this->render_advanced_panel( $integration, 'product_cat' ) );
		$this->assertStringContainsString( sprintf( $default, 'noindex, follow' ), $this->render_advanced_panel( $integration, 'product_cat', $empty ) );
		$this->assertStringContainsString( sprintf( $default, 'index, follow' ), $this->render_advanced_panel( $integration, 'product_cat', $filled ) );
		// Rank Math keeps an empty term indexed while a child term has products.
		$this->assertStringContainsString( sprintf( $default, 'index, follow' ), $this->render_advanced_panel( $integration, 'product_cat', $parent ) );

		// The custom choices still start from the taxonomy's own robots.
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_term_robots\[index\]" value="index"\s+checked/', $this->render_advanced_panel( $integration, 'product_cat', $empty ) );

		$off = $this->make_integration( array( 'titles.noindex_empty_taxonomies' => false ) );
		$this->assertStringContainsString( sprintf( $default, 'index, follow' ), $this->render_advanced_panel( $off, 'product_cat', $empty ) );
	}

	public function test_an_empty_terms_default_robots_are_what_rank_math_prints_for_it() {
		$empty   = (int) self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$default = "<option value=\"default\" selected='selected'>Default (%s)</option>";

		// Without the taxonomy's own robots Rank Math prints only noindex and its follow default, not the global robots.
		$global = $this->make_integration(
			array(
				'titles.noindex_empty_taxonomies' => true,
				'titles.robots_global'            => array( 'index', 'noarchive' ),
			)
		);
		$this->assertStringContainsString( sprintf( $default, 'noindex, follow' ), $this->render_advanced_panel( $global, 'product_cat', $empty ) );

		// With them, it prints the taxonomy's robots with noindex.
		$custom = $this->make_integration(
			array(
				'titles.noindex_empty_taxonomies'      => true,
				'titles.robots_global'                 => array( 'index', 'noarchive' ),
				'titles.tax_product_cat_custom_robots' => true,
				'titles.tax_product_cat_robots'        => array( 'index', 'nofollow', 'nosnippet' ),
			)
		);
		$this->assertStringContainsString( sprintf( $default, 'noindex, nofollow, nosnippet' ), $this->render_advanced_panel( $custom, 'product_cat', $empty ) );
	}

	/**
	 * @dataProvider provide_taxonomies
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_the_edit_form_shows_the_terms_explicit_advanced_values( string $taxonomy ) {
		$term_id = $this->make_term_with_advanced_values( $taxonomy );
		wp_update_term( $term_id, $taxonomy, array( 'name' => 'Summer Sale' ) );

		$panel = $this->render_advanced_panel( $this->make_integration( array( '__breadcrumbs' => true ) ), $taxonomy, $term_id );

		$this->assertStringContainsString( "<option value=\"custom\" selected='selected'>Custom</option>", $panel );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_term_robots\[index\]" value="noindex"\s+checked/', $panel );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_term_robots\[nofollow\]" value="1"\s+checked/', $panel );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_term_advanced_robots\[max-snippet\]\[value\]" value="50"/', $panel );
		$this->assertStringContainsString( 'value="https://example.com/original"', $panel );
		$this->assertStringContainsString( 'placeholder="' . esc_attr( get_term_link( $term_id, $taxonomy ) ) . '"', $panel );
		$this->assertStringContainsString( 'value="Protected crumb"', $panel );
		$this->assertStringContainsString( 'placeholder="Summer Sale"', $panel );
	}

	public function test_no_advanced_tab_is_offered_to_a_restricted_editor_or_without_breadcrumbs_no_breadcrumb_title() {
		foreach ( $this->provide_restricted_editors() as $label => $options ) {
			$this->assertSame( '', $this->render_advanced_panel( $this->make_integration( $options[0] ), 'product_cat' ), $label );
		}

		$panel = $this->render_advanced_panel( $this->make_integration( array( '__breadcrumbs' => false ) ), 'product_cat' );
		$this->assertStringContainsString( 'storesuite_rank_math_term_canonical_url', $panel );
		$this->assertStringNotContainsString( 'storesuite_rank_math_term_breadcrumb_title', $panel );
	}

	public function test_the_advanced_tab_script_loads_only_for_editors_who_get_the_tab() {
		wp_dequeue_script( 'storesuite_rank_math_advanced_script' );

		$this->make_integration(
			array(
				'__form_taxonomy' => 'product_cat',
				'__caps'          => array( 'onpage_general' ),
			)
		)->enqueue_assets();
		$this->assertFalse( wp_script_is( 'storesuite_rank_math_advanced_script', 'enqueued' ) );

		$this->make_integration( array( '__form_taxonomy' => 'product_cat' ) )->enqueue_assets();
		$this->assertTrue( wp_script_is( 'storesuite_rank_math_advanced_script', 'enqueued' ) );

		wp_dequeue_script( 'storesuite_rank_math_advanced_script' );
		wp_dequeue_script( 'storesuite_term_rank_math_seo_script' );
		wp_dequeue_script( 'storesuite_seo_preview_script' );
	}
}
