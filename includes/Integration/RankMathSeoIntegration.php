<?php

namespace PluginizeLab\StoreSuite\Integration;

defined( 'ABSPATH' ) || exit;

use WC_Product;

/**
 * Lets shop managers edit a product's Rank Math SEO settings from the
 * StoreSuite product add/edit form.
 *
 * Renders a tabbed "SEO (Rank Math)" card on the generic
 * `storesuite_product_form_after_main_cards` hook and writes Rank Math's
 * native `rank_math_*` post meta once the product has been saved, so values
 * round-trip with Rank Math's own editor in wp-admin.
 */
class RankMathSeoIntegration extends RankMathSeoBase {

	/**
	 * Prefix of the form field names this integration owns.
	 */
	const FIELD_PREFIX = 'storesuite_rank_math_';

	/**
	 * Hidden marker posted by the SEO card.
	 */
	const FORM_MARKER = 'storesuite_rank_math_seo';

	/**
	 * Constructor. Bails unless Rank Math is the selected dashboard SEO editor.
	 */
	public function __construct() {
		if ( ! $this->is_rank_math_active() ) {
			return;
		}

		add_action( 'storesuite_product_form_after_main_cards', array( $this, 'render_card' ), 10, 2 );
		add_action( 'storesuite_new_product_added', array( $this, 'save' ) );
		add_action( 'storesuite_product_updated', array( $this, 'save' ) );
		add_filter( 'storesuite_product_pre_save_validation', array( $this, 'validate' ), 10, 2 );
		// Priority 20: after Assets has enqueued the product form script this one depends on.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_field_prefix(): string {
		return self::FIELD_PREFIX;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_form_marker(): string {
		return self::FORM_MARKER;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key       Meta key without the prefix.
	 * @param int    $object_id Product ID.
	 *
	 * @return mixed
	 */
	protected function get_meta( string $key, int $object_id ) {
		return get_post_meta( $object_id, self::META_PREFIX . $key, true );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key       Meta key without the prefix.
	 * @param mixed  $value     Sanitized value.
	 * @param int    $object_id Product ID.
	 *
	 * @return void
	 */
	protected function set_meta( string $key, $value, int $object_id ): void {
		if ( '' === $value || array() === $value || null === $value ) {
			delete_post_meta( $object_id, self::META_PREFIX . $key );
			return;
		}

		update_post_meta( $object_id, self::META_PREFIX . $key, wp_slash( $value ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Products add Rank Math's product-only General controls: the primary
	 * term, when Rank Math has a primary taxonomy for products, and Pillar Content.
	 *
	 * @return array<string, array>
	 */
	protected function get_general_fields(): array {
		$fields = parent::get_general_fields();

		if ( ! $fields ) {
			return $fields;
		}

		$taxonomy = $this->get_primary_taxonomy();

		if ( '' !== $taxonomy ) {
			$fields[ 'primary_' . $taxonomy ] = array(
				'type'     => 'primary_term',
				'tab'      => 'general',
				'taxonomy' => $taxonomy,
			);
		}

		$fields['pillar_content'] = array(
			'type' => 'toggle',
			'tab'  => 'general',
		);

		return $fields;
	}

	/**
	 * Product form fields that assign terms, by taxonomy: the posted field
	 * name (also the key in the sanitized product data) and the form control.
	 *
	 * A primary term can only be chosen for these taxonomies, since the
	 * form must show which terms are being assigned.
	 *
	 * @return array<string, array{field: string, selector: string}>
	 */
	protected function get_term_form_fields(): array {
		return array(
			'product_cat'   => array(
				'field'    => 'product_category',
				'selector' => '#product_category',
			),
			'product_tag'   => array(
				'field'    => 'product_tags',
				'selector' => '#product_tags',
			),
			'product_brand' => array(
				'field'    => 'product_brand',
				'selector' => '#product_brand',
			),
		);
	}

	/**
	 * The taxonomy Rank Math picks a primary term from on products, or '' when
	 * the primary term feature is off or the taxonomy is not on the product form.
	 *
	 * @return string
	 */
	protected function get_primary_taxonomy(): string {
		/** This filter is documented in Rank Math's `Common::reorder_the_terms()`. */
		if ( true === apply_filters( 'rank_math/admin/disable_primary_term', false ) ) { // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Rank Math's own filter.
			return '';
		}

		$taxonomy = $this->get_rank_math_setting( 'titles.pt_product_primary_taxonomy', false );

		if ( ! is_string( $taxonomy ) || ! isset( $this->get_term_form_fields()[ $taxonomy ] ) || ! is_object_in_taxonomy( 'product', $taxonomy ) ) {
			return '';
		}

		return $taxonomy;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $field  Field definition.
	 * @param mixed $posted Unslashed posted value.
	 *
	 * @return mixed|null
	 */
	protected function sanitize_field_value( array $field, $posted ) {
		if ( 'toggle' === $field['type'] ) {
			// Rank Math reads only `on`; an unticked toggle is removed.
			return is_string( $posted ) && 'on' === $posted ? 'on' : '';
		}

		if ( 'primary_term' === $field['type'] ) {
			// "None" (0 or empty) removes it; whether the term is assigned is checked after saving.
			return is_scalar( $posted ) && absint( $posted ) ? absint( $posted ) : '';
		}

		return parent::sanitize_field_value( $field, $posted );
	}

	/**
	 * Rank Math's SEO title template for products, used when the override is empty.
	 *
	 * @return string
	 */
	protected function get_title_template(): string {
		return (string) $this->get_rank_math_setting( 'titles.pt_product_title', '%title% %sep% %sitename%' );
	}

	/**
	 * Rank Math's meta description template for products. Rank Math uses the
	 * product's short description before this template.
	 *
	 * @return string
	 */
	protected function get_description_template(): string {
		return (string) $this->get_rank_math_setting( 'titles.pt_product_description', '' );
	}

	/**
	 * Render the "SEO (Rank Math)" card on the product add/edit form.
	 *
	 * Nothing is rendered when Rank Math hides its panel on products or the
	 * current user may not edit any of the card's tabs.
	 *
	 * @param WC_Product|null $product      Product being edited, null on the add form.
	 * @param bool            $is_edit_mode Whether this is the edit form.
	 *
	 * @return void
	 */
	public function render_card( $product, $is_edit_mode ) {
		if ( ! $this->is_panel_enabled() ) {
			return;
		}

		$tabs = $this->get_tabs();

		if ( ! $tabs ) {
			return;
		}

		$post_id = $product instanceof WC_Product ? $product->get_id() : 0;

		storesuite_get_template_part(
			'common/seo-rank-math',
			'',
			array(
				'product'                => $product,
				'is_edit_mode'           => (bool) $is_edit_mode,
				'card_id'                => 'storesuite-rank-math-seo',
				'form_marker'            => self::FORM_MARKER,
				'field_prefix'           => self::FIELD_PREFIX,
				'seo_tabs'               => $tabs,
				'seo_fields'             => $this->get_fields(),
				'seo_values'             => $this->get_values( $post_id ),
				'advanced_panel'         => $this->get_advanced_card_args(
					'pt_product',
					$post_id ? (string) get_permalink( $post_id ) : '',
					$post_id ? get_the_title( $post_id ) : ''
				),
				'object_label'           => __( 'product', 'storesuite' ),
				'title_template'         => $this->get_title_template(),
				'desc_template'          => $this->get_description_template(),
				'desc_help'              => __( 'Leave blank to use the product’s short description, or Rank Math’s description template for products when there is none.', 'storesuite' ),
				// Primary term and Pillar Content, at the end of the General tab.
				'general_after_template' => 'products/rank-math-general',
				'primary_term'           => $this->get_primary_term_choice( $post_id ),
			)
		);
	}

	/**
	 * What the primary term select offers: the terms the product has in
	 * Rank Math's primary taxonomy. The product form script keeps the
	 * choices in step with the term field while the merchant edits it.
	 *
	 * @param int $product_id Product ID, 0 on the add form.
	 *
	 * @return array|null Null when the primary term cannot be set here.
	 */
	protected function get_primary_term_choice( int $product_id ) {
		$primary = $this->get_primary_term_field();

		if ( null === $primary ) {
			return null;
		}

		list( $key, $field ) = $primary;
		$taxonomy            = get_taxonomy( $field['taxonomy'] );
		$terms               = array();

		if ( $product_id ) {
			$assigned = wp_get_post_terms(
				$product_id,
				$field['taxonomy'],
				array(
					'orderby' => 'name',
					'order'   => 'ASC',
				)
			);

			foreach ( is_wp_error( $assigned ) ? array() : $assigned as $term ) {
				$terms[ (int) $term->term_id ] = $term->name;
			}
		}

		$stored = $product_id ? absint( $this->get_meta( $key, $product_id ) ) : 0;

		return array(
			'name'     => self::FIELD_PREFIX . $key,
			'label'    => sprintf(
				/* translators: %s: singular taxonomy name, e.g. "Category". */
				__( 'Primary %s', 'storesuite' ),
				$this->get_taxonomy_singular_label( $field['taxonomy'] )
			),
			'help'     => sprintf(
				/* translators: %s: plural taxonomy name, e.g. "product categories". */
				__( 'Rank Math uses it in the product’s breadcrumbs. Choose from the %s selected for this product; with None, Rank Math uses the first one.', 'storesuite' ),
				$taxonomy ? mb_strtolower( $taxonomy->labels->name ) : $field['taxonomy']
			),
			'source'   => $this->get_term_form_fields()[ $field['taxonomy'] ]['selector'],
			'terms'    => $terms,
			'selected' => isset( $terms[ $stored ] ) ? $stored : 0,
		);
	}

	/**
	 * Persist the posted SEO fields once the product has been created or updated.
	 *
	 * The product controller has already verified the form nonce and the
	 * `manage_woocommerce` capability before these actions fire. This also
	 * requires the card marker, Rank Math's product panel to be enabled and
	 * permission to edit this product; each field is then gated by its
	 * Rank Math capability through the field registry.
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return void
	 */
	public function save( $product_id ) {
		$product_id = absint( $product_id );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by ProductController before the save actions fire.
		if ( ! $product_id || empty( $_POST[ self::FORM_MARKER ] ) ) {
			return;
		}

		if ( ! $this->is_panel_enabled() || ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}

		$this->save_fields( $product_id );
		$this->remove_unassigned_primary_term( $product_id );
	}

	/**
	 * The primary term field when the current user may set it, as
	 * `[ meta key without prefix, definition ]`, or null.
	 *
	 * @return array|null
	 */
	protected function get_primary_term_field() {
		foreach ( $this->get_fields() as $key => $field ) {
			if ( 'primary_term' === $field['type'] ) {
				return array( $key, $field );
			}
		}

		return null;
	}

	/**
	 * Refuse a product form save the card cannot store as posted: a canonical
	 * URL that is not a full web address, or a primary term that is not one
	 * of the terms selected on the form for Rank Math's primary taxonomy.
	 *
	 * Runs on `storesuite_product_pre_save_validation`, after the product
	 * controller's nonce and capability checks and before anything is written.
	 *
	 * @param \WP_Error|null $error Result of earlier validation.
	 * @param array          $data  Sanitized product data.
	 *
	 * @return \WP_Error|null
	 */
	public function validate( $error, $data ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by ProductController before validation runs.
		if ( empty( $_POST[ self::FORM_MARKER ] ) || ! $this->is_panel_enabled() ) {
			return $error;
		}

		$errors = $this->get_posted_field_errors();
		$term   = $this->get_primary_term_error( is_array( $data ) ? $data : array() );

		if ( null !== $term ) {
			$errors['storesuite_rank_math_primary_term'] = $term;
		}

		return $this->add_validation_errors( $error, $errors );
	}

	/**
	 * Why the posted primary term cannot be saved, or null when it can.
	 *
	 * @param array $data Sanitized product data.
	 *
	 * @return string|null
	 */
	protected function get_primary_term_error( array $data ) {
		$primary = $this->get_primary_term_field();

		if ( null === $primary ) {
			return null;
		}

		list( $key, $field ) = $primary;
		$name                = self::FIELD_PREFIX . $key;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by ProductController; sanitized as a term ID.
		$term_id = isset( $_POST[ $name ] ) ? $this->sanitize_field_value( $field, wp_unslash( $_POST[ $name ] ) ) : '';

		if ( ! $term_id ) {
			return null;
		}

		$form_field = $this->get_term_form_fields()[ $field['taxonomy'] ]['field'];
		$selected   = isset( $data[ $form_field ] ) ? array_map( 'absint', (array) $data[ $form_field ] ) : array();

		if ( in_array( $term_id, $selected, true ) ) {
			return null;
		}

		return sprintf(
			/* translators: %s: singular taxonomy name, e.g. "category". */
			__( 'The primary %s must be one of those selected for this product.', 'storesuite' ),
			$this->get_taxonomy_singular_label( $field['taxonomy'] )
		);
	}

	/**
	 * Remove a primary term that the saved product does not have in Rank Math's
	 * primary taxonomy, e.g. because the term was removed from the product.
	 *
	 * Only when the form posted the primary term, so a value the user may not
	 * edit is preserved; Rank Math ignores an unassigned primary term anyway.
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return void
	 */
	protected function remove_unassigned_primary_term( int $product_id ): void {
		$primary = $this->get_primary_term_field();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by ProductController before the save actions fire.
		if ( null === $primary || ! isset( $_POST[ self::FIELD_PREFIX . $primary[0] ] ) ) {
			return;
		}

		list( $key, $field ) = $primary;
		$term_id             = absint( $this->get_meta( $key, $product_id ) );

		if ( ! $term_id ) {
			return;
		}

		$assigned = wp_get_post_terms( $product_id, $field['taxonomy'], array( 'fields' => 'ids' ) );

		if ( is_wp_error( $assigned ) || ! in_array( $term_id, array_map( 'absint', $assigned ), true ) ) {
			$this->set_meta( $key, '', $product_id );
		}
	}

	/**
	 * Lowercase singular name of a taxonomy, e.g. "category", for messages.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 *
	 * @return string
	 */
	protected function get_taxonomy_singular_label( string $taxonomy ): string {
		$object = get_taxonomy( $taxonomy );

		return $object ? mb_strtolower( $object->labels->singular_name ) : $taxonomy;
	}

	/**
	 * Whether Rank Math shows its SEO panel on products, as its own metabox decides.
	 *
	 * @return bool
	 */
	protected function is_panel_enabled(): bool {
		/** This filter is documented in Rank Math's `Helper::get_allowed_post_types()`. */
		return false !== apply_filters( 'rank_math/metabox/add_seo_metabox', $this->get_rank_math_setting( 'titles.pt_product_add_meta_box', true ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Rank Math's own filter.
	}

	/**
	 * Whether the current request is the dashboard's product add/edit form.
	 *
	 * @return bool
	 */
	protected function is_product_form_page(): bool {
		return storesuite_is_dashboard_page()
			&& ( storesuite_is_endpoint_url( 'add-new-product' ) || storesuite_is_endpoint_url( 'edit-product' ) );
	}

	/**
	 * ID of the product being edited, 0 on the add form.
	 *
	 * @return int
	 */
	protected function get_editing_product_id(): int {
		return absint( get_query_var( 'edit-product' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * The product adapter reads these from the title, short and long
	 * description, SKU and focus keyword fields.
	 *
	 * @return string[]
	 */
	protected function get_live_variable_names(): array {
		return array( 'title', 'seo_title', 'excerpt', 'seo_description', 'focuskw', 'keywords', 'wc_sku', 'wc_shortdesc', 'id' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array{recommended: array<string, string>, others: array<string, string>}
	 */
	protected function get_variable_menu(): array {
		return array(
			'recommended' => array(
				'title'    => __( 'Title', 'storesuite' ),
				'sep'      => __( 'Separator', 'storesuite' ),
				'sitename' => __( 'Site title', 'storesuite' ),
			),
			'others'      => array(
				'excerpt'      => __( 'Excerpt', 'storesuite' ),
				'focuskw'      => __( 'Focus keyword', 'storesuite' ),
				'wc_shortdesc' => __( 'Product short description', 'storesuite' ),
				'wc_sku'       => __( 'Product SKU', 'storesuite' ),
				'wc_price'     => __( 'Product price', 'storesuite' ),
				'wc_brand'     => __( 'Product brand', 'storesuite' ),
				'sitedesc'     => __( 'Tagline', 'storesuite' ),
				'currentdate'  => __( 'Current date', 'storesuite' ),
				'currentday'   => __( 'Current day', 'storesuite' ),
				'currentmonth' => __( 'Current month', 'storesuite' ),
				'currentyear'  => __( 'Current year', 'storesuite' ),
			),
		);
	}

	/**
	 * Rank Math's value of one variable for a stored product.
	 *
	 * Rank Math only sets up its variable replacer on the front end at `wp`
	 * and in wp-admin, so it is set up here if needed.
	 *
	 * @param string $name      Variable name without the percent signs.
	 * @param int    $object_id Product ID.
	 *
	 * @return string|null
	 */
	protected function resolve_variable( string $name, int $object_id ) {
		$post = get_post( $object_id );

		if ( ! $post || ! class_exists( '\RankMath\Helper' ) || ! function_exists( 'rank_math' ) ) {
			return null;
		}

		$rank_math = rank_math();

		if ( empty( $rank_math->variables ) ) {
			return null;
		}

		$rank_math->variables->setup();

		return (string) \RankMath\Helper::replace_vars( '%' . $name . '%', $post );
	}

	/**
	 * Data localized for the snippet preview script.
	 *
	 * @return array
	 */
	public function get_script_data(): array {
		return $this->get_preview_config(
			$this->get_title_template(),
			$this->get_description_template(),
			$this->get_editing_product_id()
		);
	}

	/**
	 * Load the snippet preview script on the product add/edit form only.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! $this->is_product_form_page() || ! $this->is_panel_enabled() || ! $this->get_tabs() ) {
			return;
		}

		$this->enqueue_preview_script(
			'storesuite_product_rank_math_seo_script',
			'product-seo-rank-math.js',
			array( 'storesuite_product_script' ),
			'StoreSuite_ProductRankMathSeo',
			$this->get_script_data()
		);
	}
}
