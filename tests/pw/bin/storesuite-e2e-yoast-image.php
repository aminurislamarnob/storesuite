<?php
/**
 * Plugin Name: StoreSuite E2E Yoast image seed
 * Description: Test-only helper installed by tests/pw/bin/e2e-provision.sh when Yoast is provisioned. Stores a URL-only share image so the Playwright suite can save and remove it. Never ship this file.
 */

add_action(
	'wp_ajax_storesuite_e2e_seed_url_image',
	static function () {
		// Hard-coded. A URL posted with the request is ignored.
		$url = 'https://cdn.example/e2e-og.jpg';

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below against the edit-form nonce for the product or the term.
		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';

		if ( '' !== $taxonomy ) {
			storesuite_e2e_seed_term_url_image( $taxonomy, $url );
			return;
		}

		storesuite_e2e_seed_product_url_image( $url );
	}
);

/**
 * Seed a URL-only Open Graph image on a product.
 *
 * The edit form already carries this nonce. The helper does not add one.
 *
 * @param string $url Hard-coded image URL.
 * @return void
 */
function storesuite_e2e_seed_product_url_image( $url ) {
	$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;

	if ( ! $product_id || ! current_user_can( 'edit_post', $product_id ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}

	$nonce = isset( $_POST['nonce'] ) ? sanitize_key( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, '_storesuite_edit_product_' ) ) {
		wp_send_json_error( array( 'message' => 'bad nonce' ), 403 );
	}

	update_post_meta( $product_id, '_yoast_wpseo_opengraph-image', $url );
	delete_post_meta( $product_id, '_yoast_wpseo_opengraph-image-id' );

	wp_send_json_success( array( 'url' => $url ) );
}

/**
 * Seed a URL-only Open Graph image on a category, tag, or brand.
 *
 * Writes Yoast's `wpseo_taxonomy_meta` option with the URL set and the
 * attachment id empty. Authorized by that term form's edit nonce and
 * `manage_woocommerce`.
 *
 * @param string $taxonomy Taxonomy slug from the request.
 * @param string $url      Hard-coded image URL.
 * @return void
 */
function storesuite_e2e_seed_term_url_image( $taxonomy, $url ) {
	$nonce_actions = array(
		'product_cat'   => '_storesuite_edit_product_category_',
		'product_tag'   => '_storesuite_edit_product_tag_',
		'product_brand' => '_storesuite_edit_product_brand_',
	);

	if ( ! isset( $nonce_actions[ $taxonomy ] ) ) {
		wp_send_json_error( array( 'message' => 'bad taxonomy' ), 400 );
	}

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
	}

	$term_id = isset( $_POST['term_id'] ) ? absint( wp_unslash( $_POST['term_id'] ) ) : 0;
	$term    = $term_id ? get_term( $term_id, $taxonomy ) : null;

	if ( ! $term instanceof WP_Term ) {
		wp_send_json_error( array( 'message' => 'bad term' ), 400 );
	}

	$nonce = isset( $_POST['nonce'] ) ? sanitize_key( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, $nonce_actions[ $taxonomy ] ) ) {
		wp_send_json_error( array( 'message' => 'bad nonce' ), 403 );
	}

	$meta = get_option( 'wpseo_taxonomy_meta' );
	if ( ! is_array( $meta ) ) {
		$meta = array();
	}

	if ( ! isset( $meta[ $taxonomy ] ) || ! is_array( $meta[ $taxonomy ] ) ) {
		$meta[ $taxonomy ] = array();
	}

	$stored = array();
	if ( isset( $meta[ $taxonomy ][ $term_id ] ) && is_array( $meta[ $taxonomy ][ $term_id ] ) ) {
		$stored = $meta[ $taxonomy ][ $term_id ];
	}

	$stored['wpseo_opengraph-image']    = $url;
	$stored['wpseo_opengraph-image-id'] = '';
	$meta[ $taxonomy ][ $term_id ]      = $stored;

	update_option( 'wpseo_taxonomy_meta', $meta );

	wp_send_json_success( array( 'url' => $url ) );
}
