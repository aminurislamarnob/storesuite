import { __, sprintf } from '@wordpress/i18n';

export default function Pagination( {
	page,
	perPage,
	total,
	onChange,
	label,
	summary,
	loading,
} ) {
	const pages = Math.ceil( total / perPage );

	if ( pages <= 1 && ! summary ) {
		return null;
	}

	const pageNumbers = [ ...new Set( [ 1, page - 1, page, page + 1, pages ] ) ]
		.filter( ( number ) => number > 0 && number <= pages )
		.sort( ( a, b ) => a - b );

	return (
		<div className="storesuite-pagination-wrap storesuite-crm-pagination">
			<div className="storesuite-result-text" aria-live="polite">
				{ pages > 1 && ! loading
					? sprintf(
							/* translators: 1: first result, 2: last result, 3: total results. */
							__( 'Showing %1$d to %2$d of %3$d', 'storesuite' ),
							( page - 1 ) * perPage + 1,
							Math.min( total, page * perPage ),
							total
					  )
					: summary }
			</div>
			{ pages > 1 && (
				<nav aria-label={ label }>
					<span className="screen-reader-text">
						{ sprintf(
							/* translators: 1: current page, 2: total pages. */
							__( 'Page %1$d of %2$d', 'storesuite' ),
							page,
							pages
						) }
					</span>
					<ul className="storesuite-pagination">
						{ page > 1 && (
							<li>
								<button
									type="button"
									className="page-numbers"
									aria-label={ __(
										'Previous',
										'storesuite'
									) }
									onClick={ () => onChange( page - 1 ) }
								>
									←
								</button>
							</li>
						) }
						{ pageNumbers.map( ( number, index ) => (
							<li key={ number }>
								{ number - pageNumbers[ index - 1 ] > 1 && (
									<span className="storesuite-crm-page-gap">
										…
									</span>
								) }
								{ number === page ? (
									<span
										className="current"
										aria-current="page"
									>
										{ number }
									</span>
								) : (
									<button
										type="button"
										className="page-numbers"
										onClick={ () => onChange( number ) }
									>
										{ number }
									</button>
								) }
							</li>
						) ) }
						{ page < pages && (
							<li>
								<button
									type="button"
									className="page-numbers"
									aria-label={ __( 'Next', 'storesuite' ) }
									onClick={ () => onChange( page + 1 ) }
								>
									→
								</button>
							</li>
						) }
					</ul>
				</nav>
			) }
		</div>
	);
}
