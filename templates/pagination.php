<?php
/**
 * StoreSuite pagination template
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( $total_pages > 1 ) {
	$start_item = ( $current_page - 1 ) * $per_page + 1;
	$end_item   = min( $total_items, $current_page * $per_page );
	$big_num    = 999999999;

	// The stand-in for the page number must not be part of a value in the address, such as a searched phone number.
	$storesuite_list_link = get_pagenum_link( 1, false );
	while ( false !== strpos( $storesuite_list_link, (string) $big_num ) ) {
		--$big_num;
	}

	$page_links = paginate_links(
		array(
			// Unescaped, so the query string of the request (filters, search, sort) stays whole:
			// in an escaped link the '#' of '&#038;' reads as the start of a fragment.
			// paginate_links() escapes each link it prints.
			'base'      => str_replace( $big_num, '%#%', get_pagenum_link( $big_num, false ) ),
			'format'    => '?page=%#%',
			'add_args'  => false,
			'current'   => $current_page,
			'total'     => $total_pages,
			'type'      => 'array', // list.
			'prev_text' => '&larr;',
			'next_text' => '&rarr;',
			'end_size'  => 3,
			'mid_size'  => 3,
		)
	);

	echo '<div class="storesuite-pagination-wrap">';

	echo '<div class="storesuite-result-text">';
	/* translators: %1$s: Start Item, %2$s: End Item, %3$s: Total Items */
	printf( esc_html__( 'Showing %1$s to %2$s of %3$s', 'storesuite' ), esc_html( $start_item ), esc_html( $end_item ), esc_html( $total_items ) );
	echo '</div>';

	if ( ! empty( $page_links ) ) {
		echo '<ul class="storesuite-pagination"><li>';
		echo wp_kses_post( join( '</li><li>', $page_links ) );
		echo '</li></ul>';
	}
	echo '</div>';
}
