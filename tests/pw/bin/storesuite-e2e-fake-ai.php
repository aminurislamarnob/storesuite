<?php
/**
 * Plugin Name: StoreSuite E2E fake AI generator
 * Description: Test-only helper installed by tests/pw/bin/e2e-provision.sh. Supplies a deterministic text generator so the Playwright suite can exercise AI Generate and the AI product search without a real provider. Never ship this file.
 */

add_action(
	'wp_footer',
	static function () {
		echo '<script>window.StoreSuiteE2EFakeAI=true;</script>';
	}
);

add_filter(
	'storesuite_ai_text_generator',
	function () {
		return function ( $prompt, $instruction, $field ) {
			if ( 'product_search' === $field ) {
				return storesuite_e2e_product_search_answer( $prompt );
			}

			// Regenerate asks for something different from the previous attempt.
			$attempt = false !== strpos( $prompt, '<avoid>' ) ? 2 : 1;

			return sprintf( 'E2E generated %s #%d', str_replace( array( 'yoast_', '_', '-' ), array( '', ' ', ' ' ), $field ), $attempt );
		};
	}
);

/**
 * What the fake model answers to an AI product search: the filters for the
 * few phrases the specs use, wrapped in text and a code fence as real models
 * do, together with a key and a status the list does not know.
 *
 * @param string $sentence What the user typed.
 * @return string|WP_Error
 */
function storesuite_e2e_product_search_answer( $sentence ) {
	if ( false !== strpos( $sentence, 'provider is down' ) ) {
		return new WP_Error( 'storesuite_e2e_ai_down', 'E2E provider failure' );
	}

	$filters = array(
		'vendor'      => 'E2E',
		'post_status' => 'trash',
	);

	if ( preg_match( '/"([^"]+)"/', $sentence, $match ) ) {
		$filters['search_by'] = $match[1];
	}
	if ( false !== strpos( $sentence, 'out-of-stock' ) ) {
		$filters['stock_status'] = 'outofstock';
	}
	if ( preg_match( '/under (\$\d+)/', $sentence, $match ) ) {
		$filters['price_max'] = $match[1];
	}
	if ( false !== strpos( $sentence, 'cheapest first' ) ) {
		$filters['orderby'] = 'price';
		$filters['order']   = 'asc';
	}

	return "Here are the filters:\n```json\n" . wp_json_encode( $filters ) . "\n```";
}
