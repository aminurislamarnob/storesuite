<?php

namespace PluginizeLab\StoreSuite\Integration;

defined( 'ABSPATH' ) || exit;

/**
 * The product form's term fields, for the SEO cards that let the merchant
 * pick a primary term among the terms chosen there.
 */
trait ProductTermFields {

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
	 * Why a posted primary term cannot be saved, or null when it can: it
	 * must be one of the terms selected on the form in its taxonomy.
	 *
	 * @param string $taxonomy Taxonomy of the primary term.
	 * @param int    $term_id  Posted primary term ID, 0 for none.
	 * @param array  $data     Sanitized product data.
	 *
	 * @return string|null
	 */
	protected function get_unselected_primary_term_error( string $taxonomy, int $term_id, array $data ) {
		if ( ! $term_id ) {
			return null;
		}

		$form_field = $this->get_term_form_fields()[ $taxonomy ]['field'];
		$selected   = isset( $data[ $form_field ] ) ? array_map( 'absint', (array) $data[ $form_field ] ) : array();

		if ( in_array( $term_id, $selected, true ) ) {
			return null;
		}

		return sprintf(
			/* translators: %s: singular taxonomy name, e.g. "category". */
			__( 'The primary %s must be one of those selected for this product.', 'storesuite' ),
			$this->get_taxonomy_singular_label( $taxonomy )
		);
	}

	/**
	 * Whether a saved product has a term in a taxonomy.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $taxonomy   Taxonomy.
	 * @param int    $term_id    Term ID.
	 *
	 * @return bool
	 */
	protected function product_has_term( int $product_id, string $taxonomy, int $term_id ): bool {
		$assigned = wp_get_post_terms( $product_id, $taxonomy, array( 'fields' => 'ids' ) );

		return ! is_wp_error( $assigned ) && in_array( $term_id, array_map( 'absint', $assigned ), true );
	}

	/**
	 * The terms a product has in a taxonomy, by name, as primary term choices.
	 *
	 * @param int    $product_id Product ID, 0 on the add form.
	 * @param string $taxonomy   Taxonomy.
	 *
	 * @return array<int, string> Term ID => name.
	 */
	protected function get_product_term_choices( int $product_id, string $taxonomy ): array {
		if ( ! $product_id ) {
			return array();
		}

		$assigned = wp_get_post_terms(
			$product_id,
			$taxonomy,
			array(
				'orderby' => 'name',
				'order'   => 'ASC',
			)
		);
		$terms    = array();

		foreach ( is_wp_error( $assigned ) ? array() : $assigned as $term ) {
			$terms[ (int) $term->term_id ] = $term->name;
		}

		return $terms;
	}
}
