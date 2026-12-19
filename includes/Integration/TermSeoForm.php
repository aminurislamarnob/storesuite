<?php

namespace PluginizeLab\StoreSuite\Integration;

defined( 'ABSPATH' ) || exit;

use WP_Term;

/**
 * What the SEO editors on the dashboard's category, tag and brand forms share,
 * whichever SEO plugin they write to: the supported taxonomies, the form
 * nonce check on the core term save hooks, which form is being viewed, and
 * the live form fields and archive URL the snippet preview reads.
 *
 * Every method is protected so tests can override the request-dependent ones.
 */
trait TermSeoForm {

	/**
	 * The dashboard's term forms, by taxonomy: the slug of their AJAX
	 * actions and nonces, their add and edit endpoints, what a term is
	 * called in help texts, the live fields the snippet preview reads (the
	 * category and brand templates prefix their ids; the tag templates do
	 * not), the hidden field holding the term image URL, if any, and the
	 * permission area the form belongs to.
	 *
	 * @return array<string, array{slug: string, add: string, edit: string, label: string, fields: array{name: string, slug: string, description: string}, image: string, area: string}>
	 */
	protected function get_term_forms(): array {
		return array(
			'product_cat'   => array(
				'slug'   => 'product_category',
				'add'    => 'add-new-category',
				'edit'   => 'edit-category',
				'label'  => __( 'category', 'storesuite' ),
				'fields' => array(
					'name'        => '#product_category_name',
					'slug'        => '#product_category_slug',
					'description' => '#product_category_description',
				),
				'image'  => '#product_category_thumbnail_url',
				'area'   => 'categories',
			),
			'product_tag'   => array(
				'slug'   => 'product_tag',
				'add'    => 'add-new-tag',
				'edit'   => 'edit-tag',
				'label'  => __( 'tag', 'storesuite' ),
				'fields' => array(
					'name'        => '#name',
					'slug'        => '#slug',
					'description' => '#description',
				),
				'image'  => '',
				'area'   => 'tags',
			),
			'product_brand' => array(
				'slug'   => 'product_brand',
				'add'    => 'add-new-brand',
				'edit'   => 'edit-brand',
				'label'  => __( 'brand', 'storesuite' ),
				'fields' => array(
					'name'        => '#product_brand_name',
					'slug'        => '#product_brand_slug',
					'description' => '#product_brand_description',
				),
				'image'  => '#product_brand_thumbnail_url',
				'area'   => 'brands',
			),
		);
	}

	/**
	 * Taxonomies whose terms the dashboard SEO editors may edit.
	 *
	 * @return string[]
	 */
	protected function get_supported_taxonomies(): array {
		return array_keys( $this->get_term_forms() );
	}

	/**
	 * What a term of the taxonomy is called in help texts, e.g. "category".
	 *
	 * @param string $taxonomy Taxonomy name.
	 *
	 * @return string
	 */
	protected function get_term_label( string $taxonomy ): string {
		$forms = $this->get_term_forms();

		return isset( $forms[ $taxonomy ] ) ? $forms[ $taxonomy ]['label'] : __( 'term', 'storesuite' );
	}

	/**
	 * Whether the request carries the nonce of this taxonomy's add or edit form.
	 *
	 * `created_term` checks the add nonce. `edit_term` checks the edit nonce.
	 * Any other action fails closed. No new nonce is introduced.
	 *
	 * @param string $taxonomy Taxonomy being saved.
	 *
	 * @return bool
	 */
	protected function verify_term_form_nonce( string $taxonomy ): bool {
		$action = current_action();
		$forms  = $this->get_term_forms();

		if ( ( 'created_term' !== $action && 'edit_term' !== $action ) || ! isset( $forms[ $taxonomy ] ) ) {
			return false;
		}

		$which        = 'created_term' === $action ? 'add' : 'edit';
		$slug         = $forms[ $taxonomy ]['slug'];
		$field        = 'storesuite_' . $which . '_' . $slug . '_nonce';
		$nonce_action = '_storesuite_' . $which . '_' . $slug . '_';

		if ( ! isset( $_POST[ $field ] ) || ! is_string( $_POST[ $field ] ) ) {
			return false;
		}

		return (bool) wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ $field ] ) ), $nonce_action );
	}

	/**
	 * Whether the current user may save the term's SEO values: the add
	 * permission of the term's area on the add form (`created_term`), its
	 * edit permission on the edit form (`edit_term`). Any other action fails
	 * closed.
	 *
	 * @param string $taxonomy Taxonomy being saved.
	 * @param int    $term_id  Term being saved.
	 *
	 * @return bool
	 */
	protected function current_user_can_save_term( string $taxonomy, int $term_id ): bool {
		$action = current_action();
		$forms  = $this->get_term_forms();

		if ( ( 'created_term' !== $action && 'edit_term' !== $action ) || ! isset( $forms[ $taxonomy ] ) ) {
			return false;
		}

		return storesuite_current_user_can( $forms[ $taxonomy ]['area'], 'created_term' === $action ? 'create' : 'edit', $term_id );
	}

	/**
	 * CSS selectors of the form fields that drive the live preview.
	 *
	 * @param string $taxonomy Taxonomy of the form's term.
	 *
	 * @return array{name: string, slug: string, description: string}|array
	 */
	protected function get_form_field_selectors( string $taxonomy ): array {
		$forms = $this->get_term_forms();

		return isset( $forms[ $taxonomy ] ) ? $forms[ $taxonomy ]['fields'] : array();
	}

	/**
	 * The term archive path shown in the Google preview, without the term's
	 * own slug — the script appends the live slug field itself.
	 *
	 * @param string       $taxonomy Taxonomy of the form's term.
	 * @param WP_Term|null $term     Term being edited, null on the add form.
	 *
	 * @return string
	 */
	protected function get_preview_url_base( string $taxonomy, ?WP_Term $term ): string {
		if ( $term ) {
			$link = get_term_link( $term, $taxonomy );

			// With plain permalinks the link is a query URL; fall back below.
			if ( ! is_wp_error( $link ) && false === strpos( $link, '?' ) ) {
				return preg_replace( '#[^/]+/$#', '', trailingslashit( $link ) );
			}
		}

		$taxonomy_object = get_taxonomy( $taxonomy );
		$rewrite         = $taxonomy_object && is_array( $taxonomy_object->rewrite ) && ! empty( $taxonomy_object->rewrite['slug'] )
			? $taxonomy_object->rewrite['slug']
			: $taxonomy;

		return home_url( user_trailingslashit( trailingslashit( ltrim( $rewrite, '/' ) ) ) );
	}

	/**
	 * The taxonomy of the dashboard term add/edit form being viewed, or ''
	 * anywhere else.
	 *
	 * @return string
	 */
	protected function get_form_taxonomy(): string {
		if ( ! storesuite_is_dashboard_page() ) {
			return '';
		}

		foreach ( $this->get_term_forms() as $taxonomy => $form ) {
			if ( storesuite_is_endpoint_url( $form['add'] ) || storesuite_is_endpoint_url( $form['edit'] ) ) {
				return $taxonomy;
			}
		}

		return '';
	}

	/**
	 * The term the current edit form is for, null on the add forms.
	 *
	 * @param string $taxonomy Taxonomy of the form's term.
	 *
	 * @return WP_Term|null
	 */
	protected function get_editing_term( string $taxonomy ): ?WP_Term {
		$forms   = $this->get_term_forms();
		$term_id = isset( $forms[ $taxonomy ] ) ? absint( get_query_var( $forms[ $taxonomy ]['edit'] ) ) : 0;

		if ( ! $term_id ) {
			return null;
		}

		$term = get_term( $term_id, $taxonomy );

		return $term instanceof WP_Term ? $term : null;
	}
}
