<?php
/**
 * Plugin Name: StoreSuite E2E Yoast image seed
 * Description: Test-only helper installed by tests/pw/bin/e2e-provision.sh when Yoast is provisioned. Stores a URL-only share image so the Playwright suite can save and remove it. Never ship this file.
 */

add_action(
	'wp_ajax_storesuite_e2e_seed_url_image',
	static function () {
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;

		if ( ! $product_id || ! current_user_can( 'edit_post', $product_id ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}

		// The edit form already carries this nonce. The helper does not add one.
		$nonce = isset( $_POST['nonce'] ) ? sanitize_key( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, '_storesuite_edit_product_' ) ) {
			wp_send_json_error( array( 'message' => 'bad nonce' ), 403 );
		}

		$url = 'https://cdn.example/e2e-og.jpg';
		update_post_meta( $product_id, '_yoast_wpseo_opengraph-image', $url );
		delete_post_meta( $product_id, '_yoast_wpseo_opengraph-image-id' );

		wp_send_json_success( array( 'url' => $url ) );
	}
);
