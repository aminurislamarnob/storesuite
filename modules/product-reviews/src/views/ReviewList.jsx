/**
 * All reviews — a paginated table of product reviews, newest first. Clicking
 * a row opens the review in a panel over the list. The list state (the page
 * and the open review, for now) lives in the address; see lib/listState.
 */
import { useState, useEffect } from '@wordpress/element';
import { useLocation, useNavigate } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { getReviews } from '../lib/api';
import { readListState, listSearch } from '../lib/listState';
import { cn } from '../lib/utils';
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
import { StatusBadge, VerifiedOwner } from '../components/ReviewBadges';
import ReviewPanel from '../components/ReviewPanel';

/**
 * The app config the PHP enqueue provides.
 *
 * @return {Object} Config.
 */
function config() {
	return window.StoreSuiteReviews || {};
}

const HEADINGS = {
	author: __( 'Reviewer', 'storesuite' ),
	product: __( 'Product', 'storesuite' ),
	rating: __( 'Rating', 'storesuite' ),
	excerpt: __( 'Review', 'storesuite' ),
	date: __( 'Date', 'storesuite' ),
	status: __( 'Status', 'storesuite' ),
};

// Skeleton widths per column, in HEADINGS order.
const SKELETON_COLUMNS = [
	'ss:h-5 ss:w-28',
	'ss:h-5 ss:w-32',
	'ss:h-4 ss:w-20',
	'ss:h-5 ss:w-56',
	'ss:h-5 ss:w-20',
	'ss:h-6 ss:w-16',
];

// Clicks on these do their own thing instead of opening the review.
const CONTROLS = 'a, button, input, select, textarea, label, [role="checkbox"]';

function Row( { review, isOpen, onOpen } ) {
	// The row is a mouse shortcut; keyboard users open the review with the
	// reviewer button, which is in the row's tab order.
	function openFromRow( event ) {
		// Selecting text in a row is not a click on it.
		const selection = event.currentTarget.ownerDocument.defaultView
			.getSelection()
			.toString();
		if ( event.target.closest( CONTROLS ) || selection ) {
			return;
		}
		onOpen( review.id );
	}

	return (
		<TableRow
			className={ cn(
				'storesuite-list-row storesuite-review-row',
				isOpen && 'is-open'
			) }
			onClick={ openFromRow }
		>
			<TableCell data-title={ HEADINGS.author }>
				<button
					type="button"
					className="storesuite-review-open ss:block ss:p-0 ss:text-left ss:font-medium ss:text-foreground ss:hover:underline"
					aria-haspopup="dialog"
					onClick={ () => onOpen( review.id ) }
				>
					{ review.author || __( 'Anonymous', 'storesuite' ) }
				</button>
				{ review.verified && <VerifiedOwner className="ss:mt-1" /> }
			</TableCell>
			<TableCell data-title={ HEADINGS.product }>
				{ review.product.url ? (
					<a
						href={ review.product.url }
						className="storesuite-review-product-link"
					>
						{ review.product.name }
					</a>
				) : (
					review.product.name
				) }
			</TableCell>
			<TableCell data-title={ HEADINGS.rating }>
				<Stars rating={ review.rating } />
			</TableCell>
			<TableCell
				data-title={ HEADINGS.excerpt }
				className="storesuite-review-excerpt"
			>
				{ review.excerpt }
			</TableCell>
			<TableCell data-title={ HEADINGS.date }>
				<time dateTime={ review.date_gmt }>{ review.date }</time>
			</TableCell>
			<TableCell data-title={ HEADINGS.status }>
				<StatusBadge status={ review.status } />
			</TableCell>
		</TableRow>
	);
}

export default function ReviewList() {
	const location = useLocation();
	const navigate = useNavigate();
	const state = readListState( location.search );
	const perPage = config().perPage || 20;
	const [ data, setData ] = useState( {
		items: [],
		total: 0,
		total_pages: 0,
	} );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ attempt, setAttempt ] = useState( 0 );

	// Change the list state through the address, so back/forward and a
	// reload show the same list.
	function change( patch, { replace = false } = {} ) {
		const search = listSearch( { ...state, ...patch }, location.search );
		if ( search !== location.search ) {
			navigate( { search }, { replace } );
		}
	}

	useEffect( () => {
		let active = true;
		setLoading( true );
		setError( '' );
		getReviews( { page: state.page, per_page: perPage } )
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
								'The reviews could not be loaded.',
								'storesuite'
							)
					);
				}
			} )
			.finally( () => active && setLoading( false ) );
		return () => {
			active = false;
		};
		// `change` reads the current address; the page and retries drive this.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ state.page, perPage, attempt ] );

	// A review saved in the panel: its row takes the saved values of the
	// fields it shows (write routes answer with every row field).
	function updateRow( saved ) {
		setData( ( current ) => ( {
			...current,
			items: current.items.map( ( item ) =>
				item.id === saved.id
					? Object.fromEntries(
							Object.keys( item ).map( ( key ) => [
								key,
								key in saved ? saved[ key ] : item[ key ],
							] )
						)
					: item
			),
		} ) );
	}

	const showResult = ! loading && ! error;

	return (
		<div>
			{ config().reviewsEnabled === false && (
				<Notice
					className="storesuite-reviews-notice"
					status="warning"
					isDismissible={ false }
				>
					{ __(
						'New reviews are switched off in WooCommerce, so customers cannot leave new ones. You can still manage the reviews you have.',
						'storesuite'
					) }
				</Notice>
			) }

			<span className="screen-reader-text" role="status">
				{ loading && __( 'Loading reviews…', 'storesuite' ) }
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
				aria-label={ __( 'Product reviews', 'storesuite' ) }
				aria-busy={ loading }
				className="my-storesuite-tbl storesuite-list-table storesuite-review-list"
				scrollLabel={ __( 'Product reviews', 'storesuite' ) }
			>
				<TableHeader>
					<TableRow>
						{ Object.values( HEADINGS ).map( ( heading ) => (
							<TableHead key={ heading } scope="col">
								{ heading }
							</TableHead>
						) ) }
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
										'No reviews yet',
										'storesuite'
									) }
									description={ __(
										'Reviews customers leave on your products show up here.',
										'storesuite'
									) }
								/>
							</TableCell>
						</TableRow>
					) }
					{ showResult &&
						data.items.map( ( review ) => (
							<Row
								key={ review.id }
								review={ review }
								isOpen={ review.id === state.review }
								onOpen={ ( id ) => change( { review: id } ) }
							/>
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

			{ state.review > 0 && (
				<ReviewPanel
					reviewId={ state.review }
					onClose={ () => change( { review: 0 } ) }
					onChange={ updateRow }
				/>
			) }
		</div>
	);
}
