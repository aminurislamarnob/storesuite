/**
 * All reviews — a paginated table of product reviews, newest first. The
 * list state (the page, for now) lives in the address; see lib/listState.
 */
import { useState, useEffect } from '@wordpress/element';
import { useLocation, useNavigate } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { BadgeCheck } from 'lucide-react';
import { getReviews } from '../lib/api';
import { readListState, listSearch } from '../lib/listState';
import { Badge } from '../components/ui/badge';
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

// A review status → badge variant + label.
const STATUS = {
	pending: { variant: 'warning', label: __( 'Pending', 'storesuite' ) },
	approved: { variant: 'success', label: __( 'Approved', 'storesuite' ) },
	spam: { variant: 'danger', label: __( 'Spam', 'storesuite' ) },
	trash: { variant: 'neutral', label: __( 'Trash', 'storesuite' ) },
};

function Row( { review } ) {
	const status = STATUS[ review.status ] || {
		variant: 'neutral',
		label: review.status,
	};

	return (
		<TableRow className="storesuite-list-row">
			<TableCell data-title={ HEADINGS.author }>
				<div className="ss:font-medium ss:text-foreground">
					{ review.author }
				</div>
				{ review.verified && (
					<span className="ss:mt-1 ss:inline-flex ss:items-center ss:gap-1 ss:text-xs ss:text-success">
						<BadgeCheck
							aria-hidden="true"
							focusable="false"
							className="ss:h-3.5 ss:w-3.5"
						/>
						{ __( 'Verified owner', 'storesuite' ) }
					</span>
				) }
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
				<Badge variant={ status.variant }>{ status.label }</Badge>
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
							<Row key={ review.id } review={ review } />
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
