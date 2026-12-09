/**
 * All reviews — a paginated table of product reviews, newest first, with
 * status tabs, a star rating filter, a product filter and a text search.
 * Clicking a row opens the review in a panel over the list. The list state
 * (the filters, the page and the open review) lives in the address; see
 * lib/listState.
 */
import {
	flushSync,
	useState,
	useEffect,
	useId,
	useRef,
} from '@wordpress/element';
import { useLocation, useNavigate } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { Search, X } from 'lucide-react';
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
import { config, userCan } from '../lib/config';
import { authorName, starsLabel } from '../lib/labels';
import { setPendingBadge } from '../lib/menuBadge';
import RatingSummary from '../components/RatingSummary';

const HEADINGS = {
	author: __( 'Reviewer', 'storesuite' ),
	product: __( 'Product', 'storesuite' ),
	rating: __( 'Rating', 'storesuite' ),
	date: __( 'Date', 'storesuite' ),
	status: __( 'Status', 'storesuite' ),
	actions: __( 'Actions', 'storesuite' ),
};

// Skeleton widths per column, in HEADINGS order.
const SKELETON_COLUMNS = [
	'ss:h-5 ss:w-28',
	'ss:h-5 ss:w-32',
	'ss:h-4 ss:w-20',
	'ss:h-5 ss:w-20',
	'ss:h-6 ss:w-16',
	'ss:h-7 ss:w-7',
];

// The checkbox column is visible to users who may moderate.
const CHECK_SKELETON = 'ss:h-4 ss:w-4';

// Clicks on these do their own thing instead of opening the review.
const CONTROLS =
	'a, button, input, select, textarea, label, [role="checkbox"], .storesuite-row-actions';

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

function Row( {
	review,
	isOpen,
	onOpen,
	moderate,
	onChanged,
	selected,
	onSelect,
} ) {
	const reviewButton = useRef( null );
	// The row is a mouse shortcut; keyboard users open the review with the
	// reviewer button, which is in the row's tab order.
	function openFromRow( event ) {
		// Selecting text in a row is not a click on it.
		const selection = event.currentTarget.ownerDocument.defaultView
			.getSelection()
			.toString();
		if (
			! event.currentTarget.contains( event.target ) ||
			event.target.closest( CONTROLS ) ||
			selection
		) {
			return;
		}
		onOpen( review.id, reviewButton.current );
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
							authorName( review )
						) }
						checked={ selected }
						onCheckedChange={ () => onSelect( review.id ) }
					/>
				</TableCell>
			) }
			<TableCell data-title={ HEADINGS.author }>
				<button
					ref={ reviewButton }
					type="button"
					className="storesuite-review-open ss:block ss:p-0 ss:text-left ss:font-medium ss:text-foreground ss:hover:underline"
					aria-haspopup="dialog"
					onClick={ () => onOpen( review.id, reviewButton.current ) }
				>
					{ authorName( review ) }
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
			<TableCell data-title={ HEADINGS.date }>
				<time dateTime={ review.date_gmt }>{ review.date }</time>
			</TableCell>
			<TableCell data-title={ HEADINGS.status }>
				<StatusBadge status={ review.status } />
			</TableCell>
			<TableCell
				className="ss:text-right"
				data-title={ HEADINGS.actions }
			>
				<ModerationButtons
					review={ review }
					onView={ ( trigger ) => onOpen( review.id, trigger ) }
					onChanged={ onChanged }
				/>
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
		counts: null,
	} );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ attempt, setAttempt ] = useState( 0 );
	// Reviews saved in the panel; the rating summary loads again after each.
	const [ saves, setSaves ] = useState( 0 );
	const [ searchText, setSearchText ] = useState( state.search );
	const [ searchOpen, setSearchOpen ] = useState( !! state.search );
	const searchId = useId();
	const searchToggle = useRef( null );
	const searchInput = useRef( null );
	const statusTabs = useRef( null );
	const hasTabCounts = !! data.counts;
	const reviewTrigger = useRef( null );
	const moderate = userCan( 'moderate' );
	// The rows picked for a bulk change, by review ID.
	const [ selected, setSelected ] = useState( [] );
	// A reload after an action keeps the rows on screen until it arrives.
	const quietReload = useRef( false );

	// Load the list and its tab counts again, e.g. after a status change.
	function reload() {
		quietReload.current = true;
		setAttempt( ( count ) => count + 1 );
	}

	// After a status change or a permanent delete (a row or the panel): the
	// sidebar badge takes the new pending count and the list loads again.
	function moderated( res ) {
		if ( typeof res?.pending_count === 'number' ) {
			setPendingBadge( res.pending_count );
		}
		reload();
	}

	// After a bulk change: the same, starting from an empty selection.
	function bulkChanged( res ) {
		setSelected( [] );
		moderated( res );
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

	function toggleSearch() {
		if ( searchOpen ) {
			setSearchOpen( false );
			searchToggle.current?.focus();
			return;
		}

		// Reveal the field before focusing it within the tap or key press.
		flushSync( () => setSearchOpen( true ) );
		searchInput.current?.focus();
	}

	function closeSearchOnEscape( event ) {
		if (
			event.key === 'Escape' &&
			searchOpen &&
			searchToggle.current?.getClientRects().length
		) {
			event.preventDefault();
			toggleSearch();
		}
	}

	// The search box follows the address (back/forward, Clear filters).
	useEffect( () => {
		setSearchText( state.search );
	}, [ state.search ] );

	// Reveal the selected tab on deep links without scrolling the page.
	useEffect( () => {
		const list = statusTabs.current;
		if ( ! list ) {
			return;
		}

		let active = true;
		function revealSelectedTab() {
			if ( ! active || list.scrollWidth <= list.clientWidth ) {
				return;
			}
			const selectedTab = list.querySelector( '[aria-selected="true"]' );
			if ( ! selectedTab ) {
				return;
			}

			const tab = selectedTab.getBoundingClientRect();
			const viewport = list.getBoundingClientRect();
			const { paddingLeft, paddingRight } =
				window.getComputedStyle( list );
			list.scrollBy(
				Math.min(
					0,
					tab.left - viewport.left - parseFloat( paddingLeft )
				) +
					Math.max(
						0,
						tab.right - viewport.right + parseFloat( paddingRight )
					),
				0
			);
		}

		revealSelectedTab();
		if ( document.fonts?.status === 'loading' ) {
			document.fonts.ready.then( revealSelectedTab );
		}
		return () => {
			active = false;
		};
	}, [ state.status, hasTabCounts ] );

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
	const skeletonColumns = [
		...( moderate ? [ CHECK_SKELETON ] : [] ),
		...SKELETON_COLUMNS,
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
					ref={ statusTabs }
					aria-label={ __( 'Review status', 'storesuite' ) }
					className="storesuite-review-status-tabs ss:mb-4"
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
					<div className="storesuite-review-toolbar ss:mb-4 ss:flex ss:flex-wrap ss:items-center ss:gap-3">
						{ moderate && (
							<BulkActions
								selected={ selected }
								items={ data.items }
								onDone={ bulkChanged }
							/>
						) }
						<Button
							ref={ searchToggle }
							type="button"
							variant="outline"
							size="icon"
							className={ cn(
								'storesuite-review-search-toggle ss:hidden ss:size-10 ss:focus-visible:ring-2 ss:focus-visible:ring-ring',
								( searchOpen || searchText ) &&
									'ss:text-primary'
							) }
							aria-controls={ searchId }
							aria-expanded={ searchOpen }
							aria-label={
								searchOpen
									? __( 'Hide review search', 'storesuite' )
									: __( 'Show review search', 'storesuite' )
							}
							onClick={ toggleSearch }
						>
							{ searchOpen ? (
								<X aria-hidden="true" focusable="false" />
							) : (
								<Search aria-hidden="true" focusable="false" />
							) }
						</Button>
						<form
							id={ searchId }
							role="search"
							className="storesuite-review-search ss:relative ss:w-full ss:sm:max-w-[290px]"
							data-expanded={ searchOpen }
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
								ref={ searchInput }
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
								onKeyDown={ closeSearchOnEscape }
								className="ss:pl-9"
							/>
						</form>

						<div className="storesuite-review-filters ss:flex ss:w-full ss:flex-wrap ss:items-center ss:gap-3 ss:sm:ml-auto ss:sm:w-auto">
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
											{ starsLabel( stars ) }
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
						containerClassName="storesuite-review-list-region"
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
								{ Object.values( HEADINGS ).map(
									( heading ) => (
										<TableHead key={ heading } scope="col">
											{ heading }
										</TableHead>
									)
								) }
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
										onOpen={ ( id, trigger ) => {
											reviewTrigger.current = trigger;
											change( { review: id } );
										} }
										moderate={ moderate }
										onChanged={ moderated }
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

			<ReviewPanel
				reviewId={ state.review }
				returnFocusRef={ reviewTrigger }
				onClose={ () => change( { review: 0 } ) }
				onSaved={ updateRow }
				onModerated={ moderated }
			/>
		</div>
	);
}
