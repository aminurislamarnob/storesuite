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
	 * Taxonomies whose terms the dashboard SEO editors may edit.
	 *
	 * @return string[]
	 */
	protected function get_supported_taxonomies(): array {
		return array( 'product_cat', 'product_tag', 'product_brand' );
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

		if ( 'created_term' !== $action && 'edit_term' !== $action ) {
			return false;
		}

		$slugs = array(
			'product_cat'   => 'product_category',
			'product_tag'   => 'product_tag',
			'product_brand' => 'product_brand',
		);

		if ( ! isset( $slugs[ $taxonomy ] ) ) {
			return false;
		}

		$which        = 'created_term' === $action ? 'add' : 'edit';
		$slug         = $slugs[ $taxonomy ];
		$field        = 'storesuite_' . $which . '_' . $slug . '_nonce';
		$nonce_action = '_storesuite_' . $which . '_' . $slug . '_';

		if ( ! isset( $_POST[ $field ] ) || ! is_string( $_POST[ $field ] ) ) {
			return false;
		}

		return (bool) wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ $field ] ) ), $nonce_action );
	}

	/**
	 * CSS selectors of the form fields that drive the live preview. The
	 * category and brand templates prefix their ids; the tag templates do not.
	 *
	 * @param string $taxonomy Taxonomy of the form's term.
	 *
	 * @return array{name: string, slug: string, description: string}|array
	 */
	protected function get_form_field_selectors( string $taxonomy ): array {
		switch ( $taxonomy ) {
			case 'product_cat':
				return array(
					'name'        => '#product_category_name',
					'slug'        => '#product_category_slug',
					'description' => '#product_category_description',
				);
			case 'product_tag':
				return array(
					'name'        => '#name',
					'slug'        => '#slug',
					'description' => '#description',
				);
			case 'product_brand':
				return array(
					'name'        => '#product_brand_name',
					'slug'        => '#product_brand_slug',
					'description' => '#product_brand_description',
				);
		}

		return array();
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

		$endpoints = array(
			'add-new-category' => 'product_cat',
			'edit-category'    => 'product_cat',
			'add-new-tag'      => 'product_tag',
			'edit-tag'         => 'product_tag',
			'add-new-brand'    => 'product_brand',
			'edit-brand'       => 'product_brand',
		);

		foreach ( $endpoints as $endpoint => $taxonomy ) {
			if ( storesuite_is_endpoint_url( $endpoint ) ) {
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
		foreach ( array( 'edit-category', 'edit-tag', 'edit-brand' ) as $endpoint ) {
			$term_id = absint( get_query_var( $endpoint ) );

			if ( $term_id ) {
				$term = get_term( $term_id, $taxonomy );

				return $term instanceof WP_Term ? $term : null;
			}
		}

		return null;
	}
}
