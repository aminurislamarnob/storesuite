<?php
/**
 * Link in a dashboard list's column heading that sorts the list by the column.
 *
 * The heading cell itself carries `aria-sort` while the list is sorted by its column.
 *
 * @package StoreSuite
 *
 * @var string $label     Column name.
 * @var string $column    The column's `orderby` value.
 * @var string $direction Direction the list is sorted by this column now: `asc`, `desc`, or '' when it is not.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The address of the first page, with every filter and search value of this request.
$storesuite_sort_url = add_query_arg(
	array(
		'orderby' => $column,
		'order'   => 'asc' === $direction ? 'desc' : 'asc',
	),
	get_pagenum_link( 1, false )
);
?>
<a href="<?php echo esc_url( $storesuite_sort_url ); ?>" class="storesuite-sort-link<?php echo '' !== $direction ? ' is-sorted' : ''; ?>">
	<?php echo esc_html( $label ); ?>
	<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
		<?php if ( 'asc' === $direction ) : ?>
			<path d="M8 15a.5.5 0 0 0 .5-.5V2.707l3.146 3.147a.5.5 0 0 0 .708-.708l-4-4a.5.5 0 0 0-.708 0l-4 4a.5.5 0 1 0 .708.708L7.5 2.707V14.5a.5.5 0 0 0 .5.5"/>
		<?php elseif ( 'desc' === $direction ) : ?>
			<path d="M8 1a.5.5 0 0 1 .5.5v11.793l3.146-3.147a.5.5 0 0 1 .708.708l-4 4a.5.5 0 0 1-.708 0l-4-4a.5.5 0 0 1 .708-.708L7.5 13.293V1.5A.5.5 0 0 1 8 1"/>
		<?php else : ?>
			<path d="M11.5 15a.5.5 0 0 0 .5-.5V2.707l3.146 3.147a.5.5 0 0 0 .708-.708l-4-4a.5.5 0 0 0-.708 0l-4 4a.5.5 0 1 0 .708.708L11 2.707V14.5a.5.5 0 0 0 .5.5m-7-14a.5.5 0 0 1 .5.5v11.793l3.146-3.147a.5.5 0 0 1 .708.708l-4 4a.5.5 0 0 1-.708 0l-4-4a.5.5 0 1 1 .708-.708L4 13.293V1.5a.5.5 0 0 1 .5-.5"/>
		<?php endif; ?>
	</svg>
</a>
