/**
 * All reviews — a paginated table of product reviews, newest first, with
 * status tabs, a star rating filter, a product filter and a text search.
 * Clicking a row opens the review in a panel over the list. The list state
 * (the filters, the page and the open review) lives in the address; see
 * lib/listState.
 */
import { useState, useEffect, useRef } from '@wordpress/element';
import { useLocation, useNavigate } from 'react-router-dom';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { Search } from 'lucide-react';
import { getReviews } from '../lib/api';
import {
	STATUSES,
	filterArgs,
	readListState,
	listSearch,
} from '../lib/listState';
import { cn } from '../lib/utils';
import { Button } from '../components/ui/button';
import { Input } from '../components/ui/input';
import {
	Select,
	SelectTrigger,
	SelectValue,
	SelectContent,
	SelectItem,
} from '../components/ui/select';
import {
	Tabs,
	TabsList,
	TabsTrigger,
	TabsContent,
} from '../components/ui/tabs';
import ProductFilter from '../components/ProductFilter';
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
import ModerationButtons from '../components/ModerationButtons';
import BulkActions from '../components/BulkActions';
import { Checkbox } from '../components/ui/checkbox';
import { canDelete, canModerate } from '../lib/moderation';
import { setPendingBadge } from '../lib/menuBadge';
import RatingSummary from '../components/RatingSummary';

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

// The checkbox column, for users who may moderate, and the actions column,
// for users who may moderate or delete.
const ACTIONS_HEADING = __( 'Actions', 'storesuite' );
const ACTIONS_SKELETON = 'ss:h-8 ss:w-24';
const CHECK_SKELETON = 'ss:h-4 ss:w-4';

// Clicks on these do their own thing instead of opening the review.
const CONTROLS = 'a, button, input, select, textarea, label, [role="checkbox"]';

// Status tab → label; "All" is pending plus approved.
const TAB_LABELS = {
	all: __( 'All', 'storesuite' ),
	pending: __( 'Pending', 'storesuite' ),
	approved: __( 'Approved', 'storesuite' ),
	spam: __( 'Spam', 'storesuite' ),
	trash: __( 'Trash', 'storesuite' ),
};

// Wait this long after the last key before searching.
const SEARCH_DELAY = 400;

// The star rating filter: any, then 5 down to 1.
const RATINGS = [ 5, 4, 3, 2, 1 ];

function ratingLabel( stars ) {
	return sprintf(
		/* translators: %d: number of stars, 1 to 5. */
		_n( '%d star', '%d stars', stars, 'storesuite' ),
		stars
	);
}

/**
 * The name a review goes by in labels.
 *
 * @param {Object} review Row.
 * @return {string} Reviewer name.
 */
function reviewer( review ) {
	return review.author || __( 'Anonymous', 'storesuite' );
}

function Row( {
	review,
	isOpen,
	onOpen,
	moderate,
	actions,
	onChanged,
	selected,
	onSelect,
} ) {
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
			{ moderate && (
				<TableCell className="check-column ss:w-10">
					<Checkbox
						aria-label={ sprintf(
							/* translators: %s: reviewer name. */
							__( 'Select the review by %s', 'storesuite' ),
							reviewer( review )
						) }
						checked={ selected }
						onCheckedChange={ () => onSelect( review.id ) }
					/>
				</TableCell>
			) }
			<TableCell data-title={ HEADINGS.author }>
				<button
					type="button"
					className="storesuite-review-open ss:block ss:p-0 ss:text-left ss:font-medium ss:text-foreground ss:hover:underline"
					aria-haspopup="dialog"
					onClick={ () => onOpen( review.id ) }
				>
					{ reviewer( review ) }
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
			{ actions && (
				<TableCell data-title={ ACTIONS_HEADING }>
					<ModerationButtons
						review={ review }
						compact
						onChanged={ onChanged }
					/>
				</TableCell>
			) }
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
		counts: null,
	} );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ attempt, setAttempt ] = useState( 0 );
	// Reviews saved in the panel; the rating summary loads again after each.
	const [ saves, setSaves ] = useState( 0 );
	const [ searchText, setSearchText ] = useState( state.search );
	const moderate = canModerate();
	const actions = moderate || canDelete();
	// The rows picked for a bulk change, by review ID.
	const [ selected, setSelected ] = useState( [] );
	// A reload after an action keeps the rows on screen until it arrives.
	const quietReload = useRef( false );

	// Load the list and its tab counts again, e.g. after a status change.
	function reload() {
		quietReload.current = true;
		setAttempt( ( count ) => count + 1 );
	}

	// After a change on one review (a row or the panel): the sidebar badge
	// takes the new pending count and the list loads again.
	function changed( res ) {
		if ( typeof res?.pending_count === 'number' ) {
			setPendingBadge( res.pending_count );
		}
		reload();
	}

	// After a bulk change: the same, starting from an empty selection.
	function bulkChanged( res ) {
		setSelected( [] );
		changed( res );
	}

	function toggle( id ) {
		setSelected( ( ids ) =>
			ids.includes( id )
				? ids.filter( ( other ) => other !== id )
				: [ ...ids, id ]
		);
	}

	function toggleAll() {
		setSelected( ( ids ) =>
			ids.length === data.items.length
				? []
				: data.items.map( ( item ) => item.id )
		);
	}

	// Change the list state through the address, so back/forward and a
	// reload show the same list.
	function change( patch, { replace = false } = {} ) {
		const search = listSearch( { ...state, ...patch }, location.search );
		if ( search !== location.search ) {
			navigate( { search }, { replace } );
		}
	}

	// A delayed search applies to the address as it is by then.
	const latestChange = useRef( change );
	latestChange.current = change;

	// A filter change starts again from page 1.
	function filter( patch, options ) {
		change( { ...patch, page: 1 }, options );
	}

	// The search box follows the address (back/forward, Clear filters).
	useEffect( () => {
		setSearchText( state.search );
	}, [ state.search ] );

	// Search a moment after typing stops. Typing replaces the address
	// entry instead of adding one per pause.
	useEffect( () => {
		if ( searchText === state.search ) {
			return;
		}
		const timer = setTimeout(
			() =>
				latestChange.current(
					{ search: searchText, page: 1 },
					{ replace: true }
				),
			SEARCH_DELAY
		);
		return () => clearTimeout( timer );
		// Only typing starts a search; `state.search` is read to skip echoes.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ searchText ] );

	const filters = filterArgs( state );
	const request = { page: state.page, per_page: perPage, ...filters };
	const requestKey = JSON.stringify( request );

	useEffect( () => {
		let active = true;
		if ( ! quietReload.current ) {
			setLoading( true );
		}
		quietReload.current = false;
		setError( '' );
		getReviews( request )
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
				// Only rows still on the page stay selected.
				setSelected( ( ids ) =>
					ids.filter( ( id ) =>
						res.items.some( ( item ) => item.id === id )
					)
				);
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
		// `request` is rebuilt each render; its key, and retries, drive this.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ requestKey, attempt ] );

	// A review saved in the panel: its row takes the saved values of the
	// fields it shows (write routes answer with every row field).
	function updateRow( saved ) {
		setSaves( ( count ) => count + 1 );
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
	const hasFilters = Object.keys( filters ).length > 0;
	const headings = Object.values( HEADINGS ).concat(
		actions ? [ ACTIONS_HEADING ] : []
	);
	const skeletonColumns = [
		...( moderate ? [ CHECK_SKELETON ] : [] ),
		...SKELETON_COLUMNS,
		...( actions ? [ ACTIONS_SKELETON ] : [] ),
	];
	const pageSelection = data.items.filter( ( item ) =>
		selected.includes( item.id )
	).length;
	let allSelected = false;
	if ( pageSelection ) {
		allSelected =
			pageSelection === data.items.length ? true : 'indeterminate';
	}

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

			<RatingSummary
				productId={ state.product }
				refresh={ attempt + saves }
			/>

			<Tabs
				value={ state.status }
				onValueChange={ ( status ) => filter( { status } ) }
				activationMode="manual"
			>
				<TabsList
					aria-label={ __( 'Review status', 'storesuite' ) }
					className="ss:mb-4"
				>
					{ STATUSES.map( ( status ) => (
						<TabsTrigger key={ status } value={ status }>
							{ TAB_LABELS[ status ] }
							{ data.counts && (
								<span className="storesuite-review-tab-count ss:min-w-5 ss:rounded-full ss:bg-muted ss:px-1.5 ss:py-0.5 ss:text-center ss:text-xs ss:leading-none ss:tabular-nums ss:text-foreground ss:group-data-[state=active]:bg-primary-foreground/20 ss:group-data-[state=active]:text-primary-foreground">
									{ data.counts[ status ] ?? 0 }
								</span>
							) }
						</TabsTrigger>
					) ) }
				</TabsList>

				<TabsContent value={ state.status }>
					<div className="ss:mb-4 ss:flex ss:flex-wrap ss:items-center ss:gap-3">
						{ moderate && (
							<BulkActions
								selected={ selected }
								items={ data.items }
								onDone={ bulkChanged }
							/>
						) }
						<form
							role="search"
							className="ss:relative ss:w-full ss:sm:max-w-[290px]"
							onSubmit={ ( event ) => {
								event.preventDefault();
								filter(
									{ search: searchText },
									{ replace: true }
								);
							} }
						>
							<Search
								aria-hidden="true"
								focusable="false"
								className="ss:pointer-events-none ss:absolute ss:left-3 ss:top-1/2 ss:h-4 ss:w-4 ss:-translate-y-1/2 ss:text-muted-foreground"
							/>
							<Input
								type="search"
								aria-label={ __(
									'Search reviews',
									'storesuite'
								) }
								placeholder={ __(
									'Search text, name or email',
									'storesuite'
								) }
								value={ searchText }
								onChange={ ( event ) =>
									setSearchText( event.target.value )
								}
								className="ss:pl-9"
							/>
						</form>

						<div className="ss:flex ss:w-full ss:flex-wrap ss:items-center ss:gap-3 ss:sm:ml-auto ss:sm:w-auto">
							<ProductFilter
								productId={ state.product }
								onChange={ ( product ) =>
									filter( { product } )
								}
								className="ss:w-full ss:sm:w-60"
							/>
							<Select
								value={
									state.rating
										? String( state.rating )
										: 'all'
								}
								onValueChange={ ( value ) =>
									filter( {
										rating:
											value === 'all'
												? 0
												: Number( value ),
									} )
								}
							>
								<SelectTrigger
									aria-label={ __(
										'Filter by rating',
										'storesuite'
									) }
									className="ss:w-full ss:sm:w-40"
								>
									<SelectValue />
								</SelectTrigger>
								<SelectContent>
									<SelectItem value="all">
										{ __( 'All ratings', 'storesuite' ) }
									</SelectItem>
									{ RATINGS.map( ( stars ) => (
										<SelectItem
											key={ stars }
											value={ String( stars ) }
										>
											{ ratingLabel( stars ) }
										</SelectItem>
									) ) }
								</SelectContent>
							</Select>
						</div>
					</div>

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
									onClick: () =>
										setAttempt( ( count ) => count + 1 ),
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
								{ moderate && (
									<TableHead
										scope="col"
										className="check-column ss:w-10"
									>
										<Checkbox
											aria-label={ __(
												'Select all reviews on this page',
												'storesuite'
											) }
											checked={
												showResult && allSelected
											}
											disabled={
												! showResult ||
												! data.items.length
											}
											onCheckedChange={ toggleAll }
										/>
									</TableHead>
								) }
								{ headings.map( ( heading ) => (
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
									columns={ skeletonColumns }
								/>
							) }
							{ showResult && ! data.items.length && (
								<TableRow>
									<TableCell
										colSpan={ skeletonColumns.length }
									>
										{ hasFilters ? (
											<EmptyState
												title={ __(
													'No reviews match these filters',
													'storesuite'
												) }
												description={ __(
													'Try another search, or clear the filters to see every review.',
													'storesuite'
												) }
											>
												<Button
													variant="outline"
													onClick={ () =>
														filter( {
															status: 'all',
															rating: 0,
															product: 0,
															search: '',
														} )
													}
												>
													{ __(
														'Clear filters',
														'storesuite'
													) }
												</Button>
											</EmptyState>
										) : (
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
										) }
									</TableCell>
								</TableRow>
							) }
							{ showResult &&
								data.items.map( ( review ) => (
									<Row
										key={ review.id }
										review={ review }
										isOpen={ review.id === state.review }
										onOpen={ ( id ) =>
											change( { review: id } )
										}
										moderate={ moderate }
										actions={ actions }
										onChanged={ changed }
										selected={ selected.includes(
											review.id
										) }
										onSelect={ toggle }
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
				</TabsContent>
			</Tabs>

			{ state.review > 0 && (
				<ReviewPanel
					reviewId={ state.review }
					onClose={ () => change( { review: 0 } ) }
					onChange={ updateRow }
					onChanged={ changed }
				/>
			) }
		</div>
	);
}
