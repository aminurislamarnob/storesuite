/**
 * Ratings by product — a paginated table of the products that have
 * reviews, with the average rating and review count WooCommerce stores on
 * each, most reviews first and sortable by either figure. A product links to
 * the reviews list filtered to it, which the app opens in place. The sort and
 * the page live in the address; see lib/ratingsState.
 */
import { useState, useEffect } from '@wordpress/element';
import { useLocation, useNavigate } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { Notice } from '@wordpress/components';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { getProductRatings } from '../lib/api';
import { SORTS, readRatingsState, ratingsSearch } from '../lib/ratingsState';
import {
	Table,
	TableHeader,
	TableBody,
	TableRow,
	TableHead,
	TableCell,
} from '../components/ui/table';
import { EmptyState } from '../components/EmptyState';
import Pagination from '../components/Pagination';
import TableSkeleton from '../components/TableSkeleton';
import Stars from '../components/Stars';

/**
 * The app config the PHP enqueue provides.
 *
 * @return {Object} Config.
 */
function config() {
	return window.StoreSuiteReviews || {};
}

const HEADINGS = {
	product: __( 'Product', 'storesuite' ),
	rating: __( 'Average rating', 'storesuite' ),
	reviews: __( 'Reviews', 'storesuite' ),
};

// Skeleton widths per column, in HEADINGS order.
const SKELETON_COLUMNS = [
	'ss:h-5 ss:w-40',
	'ss:h-4 ss:w-32',
	'ss:h-5 ss:w-10',
];

/**
 * A column heading that sorts the table by its figure: a first click sorts
 * highest first, the next one lowest first.
 *
 * @param {Object}                 props
 * @param {string}                 props.sort   The column's sort key.
 * @param {Object}                 props.state  Current state.
 * @param {(sort: string) => void} props.onSort Called with the sort key.
 * @return {Element} Heading cell.
 */
function SortableHead( { sort, state, onSort } ) {
	const active = state.sort === sort;
	const ascending = active && state.dir === 'asc';
	let Icon = ArrowUpDown;
	let ariaSort;
	if ( active ) {
		Icon = ascending ? ArrowUp : ArrowDown;
		ariaSort = ascending ? 'ascending' : 'descending';
	}

	return (
		<TableHead scope="col" aria-sort={ ariaSort }>
			<button
				type="button"
				className="storesuite-ratings-sort ss:inline-flex ss:items-center ss:gap-1 ss:p-0 ss:text-foreground"
				onClick={ () => onSort( sort ) }
			>
				{ HEADINGS[ sort ] }
				<Icon
					aria-hidden="true"
					focusable="false"
					className={
						active
							? 'ss:h-3.5 ss:w-3.5'
							: 'ss:h-3.5 ss:w-3.5 ss:text-muted-foreground'
					}
				/>
			</button>
		</TableHead>
	);
}

/**
 * A product's average rating: its stars, rounded, then the figure.
 *
 * @param {Object} props
 * @param {number} props.average Average rating, 0 to 5.
 * @return {Element} The rating.
 */
function AverageRating( { average } ) {
	// Reviews without stars leave a product with no average.
	if ( ! average ) {
		return <Stars rating={ 0 } />;
	}

	return (
		<span className="ss:inline-flex ss:items-center ss:gap-2">
			<span aria-hidden="true" className="ss:inline-flex">
				<Stars rating={ Math.round( average ) } />
			</span>
			<span className="ss:font-medium ss:tabular-nums ss:text-foreground">
				{ Number( average ).toFixed( 2 ) }
			</span>
		</span>
	);
}

export default function RatingsByProduct() {
	const location = useLocation();
	const navigate = useNavigate();
	const state = readRatingsState( location.search );
	const perPage = config().perPage || 20;
	const [ data, setData ] = useState( {
		items: [],
		total: 0,
		total_pages: 0,
	} );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ attempt, setAttempt ] = useState( 0 );

	// Change the state through the address, so back/forward and a reload
	// show the same table.
	function change( patch, { replace = false } = {} ) {
		const search = ratingsSearch( { ...state, ...patch }, location.search );
		if ( search !== location.search ) {
			navigate( { search }, { replace } );
		}
	}

	// A new sort starts again from page 1.
	function sortBy( sort ) {
		const dir =
			sort === state.sort && state.dir === 'desc' ? 'asc' : 'desc';
		change( { sort, dir, page: 1 } );
	}

	const request = {
		page: state.page,
		per_page: perPage,
		orderby: SORTS[ state.sort ],
		order: state.dir,
	};
	const requestKey = JSON.stringify( request );

	useEffect( () => {
		let active = true;
		setLoading( true );
		setError( '' );
		getProductRatings( request )
			.then( ( res ) => {
				if ( ! active ) {
					return;
				}
				// A page past the end (a stale link) shows the last page.
				if ( res.total_pages > 0 && state.page > res.total_pages ) {
					active = false;
					change( { page: res.total_pages }, { replace: true } );
					return;
				}
				setData( res );
			} )
			.catch( ( failure ) => {
				if ( active ) {
					setError(
						failure.message ||
							__(
								'The ratings could not be loaded.',
								'storesuite'
							)
					);
				}
			} )
			.finally( () => active && setLoading( false ) );
		return () => {
			active = false;
		};
		// `request` is rebuilt each render; its key, and retries, drive this.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ requestKey, attempt ] );

	const showResult = ! loading && ! error;

	return (
		<div>
			<p className="ss:mb-4 ss:text-sm ss:text-muted-foreground">
				{ __(
					'Products with at least one approved review. Open a product to read its reviews.',
					'storesuite'
				) }
			</p>

			<span className="screen-reader-text" role="status">
				{ loading && __( 'Loading ratings…', 'storesuite' ) }
			</span>
			{ error && (
				<Notice
					className="storesuite-reviews-notice"
					status="error"
					isDismissible={ false }
					actions={ [
						{
							label: __( 'Retry', 'storesuite' ),
							onClick: () => setAttempt( ( count ) => count + 1 ),
						},
					] }
				>
					{ error }
				</Notice>
			) }

			<Table
				aria-label={ __( 'Ratings by product', 'storesuite' ) }
				aria-busy={ loading }
				className="my-storesuite-tbl storesuite-list-table storesuite-ratings-list"
				scrollLabel={ __( 'Ratings by product', 'storesuite' ) }
			>
				<TableHeader>
					<TableRow>
						<TableHead scope="col">{ HEADINGS.product }</TableHead>
						<SortableHead
							sort="rating"
							state={ state }
							onSort={ sortBy }
						/>
						<SortableHead
							sort="reviews"
							state={ state }
							onSort={ sortBy }
						/>
					</TableRow>
				</TableHeader>
				<TableBody>
					{ loading && (
						<TableSkeleton
							rows={ 8 }
							columns={ SKELETON_COLUMNS }
						/>
					) }
					{ showResult && ! data.items.length && (
						<TableRow>
							<TableCell colSpan={ SKELETON_COLUMNS.length }>
								<EmptyState
									title={ __(
										'No ratings yet',
										'storesuite'
									) }
									description={ __(
										'A product shows up here once it has an approved review.',
										'storesuite'
									) }
								/>
							</TableCell>
						</TableRow>
					) }
					{ showResult &&
						data.items.map( ( product ) => (
							<TableRow
								key={ product.id }
								className="storesuite-list-row"
							>
								<TableCell data-title={ HEADINGS.product }>
									<a
										href={ addQueryArgs(
											config().baseUrl || '',
											{ product_id: product.id }
										) }
										className="storesuite-review-product-link ss:font-medium"
									>
										{ product.name }
									</a>
								</TableCell>
								<TableCell data-title={ HEADINGS.rating }>
									<AverageRating
										average={ product.average_rating }
									/>
								</TableCell>
								<TableCell
									data-title={ HEADINGS.reviews }
									className="ss:tabular-nums"
								>
									{ product.review_count }
								</TableCell>
							</TableRow>
						) ) }
				</TableBody>
			</Table>

			{ showResult && (
				<Pagination
					total={ data.total }
					totalPages={ data.total_pages }
					page={ state.page }
					perPage={ perPage }
					onChange={ ( page ) => change( { page } ) }
				/>
			) }
		</div>
	);
}
