/**
 * Stock list — searchable, filterable table of every published product and
 * variation that carries stock, with inline editing of a stock-managed row's
 * quantity, low-stock amount and backorders, and a bulk update action. Rows
 * without stock management have no quantity. The Product and Stock headings
 * sort the list; the sort lives in the address with the filters.
 */
import { useState, useEffect, useRef } from '@wordpress/element';
import { useNavigate } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import {
	ArrowDown,
	ArrowUp,
	ArrowUpDown,
	Download,
	Search,
} from 'lucide-react';
import { getStock, setStock, bulkUpdate, downloadStock } from '../lib/api';
import { toast } from '../components/ui/sonner';
import { Button } from '../components/ui/button';
import { Input } from '../components/ui/input';
import { Checkbox } from '../components/ui/checkbox';
import { Switch } from '../components/ui/switch';
import { EmptyState } from '../components/EmptyState';
import { Badge } from '../components/ui/badge';
import {
	Select,
	SelectTrigger,
	SelectValue,
	SelectContent,
	SelectItem,
} from '../components/ui/select';
import {
	Table,
	TableHeader,
	TableBody,
	TableRow,
	TableHead,
	TableCell,
} from '../components/ui/table';
import {
	AlertDialog,
	AlertDialogContent,
	AlertDialogHeader,
	AlertDialogFooter,
	AlertDialogTitle,
	AlertDialogDescription,
	AlertDialogAction,
	AlertDialogCancel,
} from '../components/ui/alert-dialog';
import Pagination from '../components/Pagination';
import TableSkeleton from '../components/TableSkeleton';
import HistoryLink from '../components/HistoryLink';
import ProductFilter from '../components/ProductFilter';
import StockStatusSelect from '../components/StockStatusSelect';
import { statusBadge } from '../lib/stockStatus';

const cfg = window.StoreSuiteInventory || {};
const PER_PAGE = cfg.perPage || 20;
/**
 * Whether the user holds an Inventory action: `edit` to change stock (row
 * editing and bulk updates; without it the list is read-only), `export` to
 * download the list as CSV. The REST API checks again.
 *
 * @param {string} action Inventory action.
 * @return {boolean} Whether the user holds it.
 */
function userCan( action ) {
	return ( cfg.can || [] ).includes( action );
}

// Skeleton widths per column: checkbox, product, sku, status, stock,
// threshold, backorders, save.
const SKELETON_COLUMNS = [
	'ss:h-4 ss:w-4',
	'ss:h-5 ss:w-40',
	'ss:h-5 ss:w-16',
	'ss:h-6 ss:w-20',
	'ss:h-9 ss:w-24',
	'ss:h-9 ss:w-20',
	'ss:h-9 ss:w-60',
	'ss:h-9 ss:w-14',
];

// The column headings, each sortable one with the `orderby` of the list
// route it sorts by.
const HEADINGS = [
	{ label: __( 'Product', 'storesuite' ), sort: 'name' },
	{ label: __( 'SKU', 'storesuite' ) },
	{ label: __( 'Status', 'storesuite' ) },
	{ label: __( 'Stock', 'storesuite' ), sort: 'stock' },
	{ label: __( 'Low threshold', 'storesuite' ) },
	{ label: __( 'Backorders', 'storesuite' ) },
];
// The column holding each row's Save button, for users with Inventory edit.
const ACTIONS_HEADING = __( 'Actions', 'storesuite' );
// Every sort the address may name.
const SORTS = HEADINGS.filter( ( heading ) => heading.sort ).map(
	( heading ) => heading.sort
);
const DEFAULT_SORT = { sort: 'name', dir: 'asc' };
const SELECT_ALL_LABEL = __( 'Select all stock rows', 'storesuite' );
// Shown for a value the row does not have.
const NO_VALUE = '—';

// WooCommerce's backorder modes, in the product form's order and wording.
const BACKORDERS = {
	no: __( 'Do not allow', 'storesuite' ),
	notify: __( 'Allow, but notify customer', 'storesuite' ),
	yes: __( 'Allow', 'storesuite' ),
};

// A row's saved values, keyed by the item route's fields: what its inputs
// start from and what a Save compares them with.
function savedValues( item ) {
	return {
		qty: String( item.stock_qty ),
		low_stock_amount: String( item.low_stock_amount ?? '' ),
		backorders: item.backorders,
	};
}

// The fields whose value differs from the saved item: what a Save sends.
function pendingChanges( values, item ) {
	const saved = savedValues( item );
	return Object.fromEntries(
		Object.entries( values ).filter(
			( [ field, value ] ) => value !== saved[ field ]
		)
	);
}

// Read the initial filters from the URL so deep links keep working.
function initialFilters() {
	const q = new URLSearchParams( window.location.search );
	const sort = q.get( 'sort' );
	return {
		search: q.get( 'search_by' ) || '',
		// One product or variation by ID, as the log's filter and the bell's
		// stock notices name it.
		product: Math.max( 0, parseInt( q.get( 'product_id' ), 10 ) || 0 ),
		stock_status: q.get( 'stock_status' ) || '',
		low_only: q.get( 'low_only' ) === '1',
		// `sort` and `dir`, not `orderby` and `order`, which are WordPress
		// public query vars.
		sort: SORTS.includes( sort ) ? sort : DEFAULT_SORT.sort,
		dir: q.get( 'dir' ) === 'desc' ? 'desc' : DEFAULT_SORT.dir,
		// `pg`, not `paged`: WordPress redirects `paged` away on the dashboard.
		page: Math.max( 1, parseInt( q.get( 'pg' ), 10 ) || 1 ),
	};
}

// The address for the current filters, or null when it already shows them.
// A sort at its default (name, A to Z) is left out.
function filtersSearch( filters ) {
	const q = new URLSearchParams( window.location.search );
	q.set( 'view', 'list' );
	filters.search ? q.set( 'search_by', filters.search ) : q.delete( 'search_by' );
	if ( filters.product ) {
		q.set( 'product_id', filters.product );
	} else {
		q.delete( 'product_id' );
	}
	filters.stock_status
		? q.set( 'stock_status', filters.stock_status )
		: q.delete( 'stock_status' );
	filters.low_only ? q.set( 'low_only', '1' ) : q.delete( 'low_only' );
	// Set after the filters, so a sort always follows them in the address.
	q.delete( 'sort' );
	q.delete( 'dir' );
	if ( filters.sort !== DEFAULT_SORT.sort ) {
		q.set( 'sort', filters.sort );
	}
	if ( filters.dir !== DEFAULT_SORT.dir ) {
		q.set( 'dir', filters.dir );
	}
	filters.page > 1 ? q.set( 'pg', filters.page ) : q.delete( 'pg' );
	const search = '?' + q.toString();
	return search === window.location.search ? null : search;
}

// The list route's search, filters and sort for the current filters, which
// the list and its CSV export share.
function stockQuery( filters ) {
	return {
		search: filters.search,
		...( filters.product ? { product: filters.product } : {} ),
		stock_status: filters.stock_status,
		low_only: filters.low_only,
		orderby: filters.sort,
		order: filters.dir,
	};
}

/**
 * A column heading that sorts the list by its column. The current sort shows
 * as an arrow and, for screen readers, as the heading's `aria-sort`.
 *
 * @param {Object}                 props
 * @param {string}                 props.label   Heading text.
 * @param {string}                 props.sort    The column's sort key.
 * @param {Object}                 props.filters Current filters and sort.
 * @param {(sort: string) => void} props.onSort  Called with the sort key.
 * @return {Element} Heading cell.
 */
function SortableHead( { label, sort, filters, onSort } ) {
	const active = filters.sort === sort;
	const ascending = filters.dir === 'asc';
	let Icon = ArrowUpDown;
	let ariaSort;
	if ( active ) {
		Icon = ascending ? ArrowUp : ArrowDown;
		ariaSort = ascending ? 'ascending' : 'descending';
	}

	return (
		<TableHead
			role="columnheader"
			scope="col"
			aria-sort={ ariaSort }
			className="storesuite-stock-sortable"
		>
			<button
				type="button"
				className="storesuite-stock-sort ss:inline-flex ss:items-center ss:gap-1 ss:p-0"
				onClick={ () => onSort( sort ) }
			>
				{ label }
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

// One editable table row. It owns its inputs' values; one Save sends every
// field changed since the last save.
function Row( { item, checked, onToggle, onSaved, canEdit } ) {
	const [ values, setValues ] = useState( () => savedValues( item ) );
	const [ saving, setSaving ] = useState( false );
	const status = statusBadge( item.stock_status );
	const editable = item.managed && canEdit;

	const changes = pendingChanges( values, item );
	const isDirty = Object.keys( changes ).length > 0;

	function change( field, value ) {
		setValues( ( current ) => ( { ...current, [ field ]: value } ) );
	}

	async function save() {
		setSaving( true );
		try {
			const res = await setStock( item.id, changes );
			setValues( savedValues( res.item ) );
			onSaved( res.item, res.totals );
			toast.success( res.message );
		} catch ( e ) {
			toast.error( e.message || __( 'Something went wrong', 'storesuite' ) );
		}
		setSaving( false );
	}

	return (
		<TableRow
			role="row"
			className={ `storesuite-list-row${ item.is_low ? ' ss:bg-warning-bg/40!' : '' }` }
		>
			{ canEdit && (
				<TableCell role="cell" className="check-column ss:w-10">
					<Checkbox
						aria-label={ __( 'Select stock row', 'storesuite' ) }
						checked={ checked }
						onCheckedChange={ () => onToggle( item.id ) }
					/>
				</TableCell>
			) }
			<TableCell role="cell" data-title={ HEADINGS[ 0 ].label }>
				<span className="storesuite-stock-product">
					<a
						href={ item.edit_url }
						className="storesuite-stock-product-link"
					>
						{ item.name }
					</a>
					<HistoryLink item={ item } />
				</span>
			</TableCell>
			<TableCell role="cell" data-title={ HEADINGS[ 1 ].label }>{ item.sku || NO_VALUE }</TableCell>
			<TableCell role="cell" data-title={ HEADINGS[ 2 ].label }>
				{ /* WooCommerce derives a stock-managed row's status from its
				     quantity; only a row without stock management sets it. */ }
				{ ! item.managed && canEdit ? (
					<StockStatusSelect item={ item } onSaved={ onSaved } />
				) : (
					<Badge variant={ status.variant }>{ status.label }</Badge>
				) }
			</TableCell>
			<TableCell role="cell" data-title={ HEADINGS[ 3 ].label } className="storesuite-stock-quantity-cell">
				{ /* No count is kept without stock management. */ }
				{ ! item.managed && NO_VALUE }
				{ editable && (
					<Input
						type="number"
						aria-label={ __( 'Stock quantity', 'storesuite' ) }
						value={ values.qty }
						onChange={ ( e ) => change( 'qty', e.target.value ) }
						className="ss:h-9 ss:w-24 ss:min-w-0"
					/>
				) }
				{ item.managed && ! canEdit && item.stock_qty }
			</TableCell>
			<TableCell role="cell" data-title={ HEADINGS[ 4 ].label }>
				{ ! item.managed && NO_VALUE }
				{ /* Empty: the threshold that applies without an amount of
				     its own (WooCommerce's store-wide one) shows instead. */ }
				{ editable && (
					<Input
						type="number"
						min={ 0 }
						step={ 1 }
						aria-label={ __( 'Low stock amount', 'storesuite' ) }
						value={ values.low_stock_amount }
						placeholder={
							item.low_stock_amount === ''
								? String( item.low_stock )
								: ''
						}
						onChange={ ( e ) =>
							change( 'low_stock_amount', e.target.value )
						}
						className="ss:h-9 ss:w-20 ss:min-w-0"
					/>
				) }
				{ item.managed && ! canEdit && item.low_stock }
			</TableCell>
			{ /* On a phone the select moves below its label when both do
			     not fit on one line. */ }
			<TableCell
				role="cell"
				data-title={ HEADINGS[ 5 ].label }
				className="ss:flex-wrap"
			>
				{ ! item.managed && NO_VALUE }
				{ editable && (
					<Select
						value={ values.backorders }
						onValueChange={ ( v ) => change( 'backorders', v ) }
					>
						<SelectTrigger
							aria-label={ __( 'Backorders', 'storesuite' ) }
							className="ss:h-9 ss:w-60 ss:max-w-full"
						>
							<SelectValue />
						</SelectTrigger>
						<SelectContent>
							{ Object.entries( BACKORDERS ).map(
								( [ mode, label ] ) => (
									<SelectItem key={ mode } value={ mode }>
										{ label }
									</SelectItem>
								)
							) }
						</SelectContent>
					</Select>
				) }
				{ item.managed &&
					! canEdit &&
					( BACKORDERS[ item.backorders ] || item.backorders ) }
			</TableCell>
			{ canEdit && (
				<TableCell role="cell" data-title={ ACTIONS_HEADING }>
					{ editable && (
						<Button
							size="sm"
							variant={ isDirty ? 'default' : 'outline' }
							disabled={ saving || ! isDirty }
							onClick={ save }
						>
							{ __( 'Save', 'storesuite' ) }
						</Button>
					) }
				</TableCell>
			) }
		</TableRow>
	);
}

export default function StockList() {
	const canEdit = userCan( 'edit' );
	const [ filters, setFilters ] = useState( initialFilters );
	const [ searchInput, setSearchInput ] = useState( filters.search );
	const [ data, setData ] = useState( { items: [], total: 0, total_pages: 0, low: 0 } );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ selected, setSelected ] = useState( [] );
	const [ bulkOp, setBulkOp ] = useState( 'none' );
	const [ bulkQty, setBulkQty ] = useState( '' );
	const [ confirmOpen, setConfirmOpen ] = useState( false );
	const [ exporting, setExporting ] = useState( false );
	const [ exportStarted, setExportStarted ] = useState( false );

	// Debounce the search box into the applied filters. Skip the very first
	// run: on mount the search box already matches the applied filter, so
	// re-applying it would trigger a second, redundant fetch (a double skeleton
	// flash) right after the initial load.
	const isFirstSearch = useRef( true );
	useEffect( () => {
		if ( isFirstSearch.current ) {
			isFirstSearch.current = false;
			return;
		}
		const t = setTimeout( () => {
			setFilters( ( f ) => ( { ...f, search: searchInput, page: 1 } ) );
		}, 400 );
		return () => clearTimeout( t );
	}, [ searchInput ] );

	// Reflect the filters in the address (no reload) through the router, so
	// the sidebar's links and back/forward see the same address.
	const navigate = useNavigate();
	useEffect( () => {
		const search = filtersSearch( filters );
		if ( search ) {
			navigate( { search }, { replace: true } );
		}
	}, [ filters, navigate ] );

	// Fetch whenever filters change.
	useEffect( () => {
		let active = true;
		setLoading( true );
		setError( '' );
		getStock( {
			...stockQuery( filters ),
			page: filters.page,
			per_page: PER_PAGE,
		} )
			.then( ( res ) => {
				if ( ! active ) {
					return;
				}
				if ( res.total_pages > 0 && filters.page > res.total_pages ) {
					active = false;
					setFilters( ( current ) => ( {
						...current,
						page: res.total_pages,
					} ) );
					return;
				}
				setData( {
					items: res.items,
					total: res.total,
					total_pages: res.total_pages,
					low: res.totals.low,
					product: res.product,
				} );
				setSelected( [] );
			} )
			.catch( ( failure ) => {
				if ( active ) {
					setError(
						failure.message ||
							__( 'Inventory stock could not be loaded.', 'storesuite' )
					);
				}
			} )
			.finally( () => active && setLoading( false ) );
		return () => {
			active = false;
		};
	}, [ filters ] );

	function update( patch ) {
		setFilters( ( f ) => ( { ...f, ...patch } ) );
	}

	// A heading sorts A to Z or lowest first; clicking it again reverses
	// that. A new sort starts again from page 1.
	function sortBy( sort ) {
		setFilters( ( f ) => ( {
			...f,
			sort,
			dir: f.sort === sort && f.dir === 'asc' ? 'desc' : 'asc',
			page: 1,
		} ) );
	}

	function toggle( id ) {
		setSelected( ( s ) =>
			s.includes( id ) ? s.filter( ( x ) => x !== id ) : [ ...s, id ]
		);
	}

	function toggleAll() {
		const ids = data.items.map( ( i ) => i.id );
		setSelected( ( s ) => ( s.length === ids.length ? [] : ids ) );
	}

	// Patch a single row in place after an inline save, and the low-stock
	// banner from the save's totals; the rows are not reloaded or re-sorted.
	function patchRow( item, totals ) {
		setData( ( d ) => ( {
			...d,
			items: d.items.map( ( i ) => ( i.id === item.id ? item : i ) ),
			low: totals ? totals.low : d.low,
		} ) );
	}

	// Download every item the list's search, filters and sort name, from all
	// pages, so no page is sent.
	async function exportCsv() {
		if ( exporting ) {
			return;
		}
		setExporting( true );
		setExportStarted( false );
		try {
			await downloadStock( stockQuery( filters ) );
			setExportStarted( true );
		} catch ( e ) {
			toast.error(
				e.message ||
					__( 'The stock CSV could not be downloaded.', 'storesuite' )
			);
		}
		setExporting( false );
	}

	async function applyBulk() {
		if ( ! canApplyBulk ) {
			return;
		}
		setConfirmOpen( false );
		try {
			const res = await bulkUpdate( selected, bulkOp, quantity );
			toast.success( res.message );
			update( {} ); // trigger a refetch
		} catch ( e ) {
			toast.error( e.message || __( 'Something went wrong', 'storesuite' ) );
		}
	}

	const showResult = ! loading && ! error;
	const quantity = Number( bulkQty );
	const minQuantity = bulkOp === 'increase' || bulkOp === 'decrease' ? 1 : 0;
	const canApplyBulk =
		showResult &&
		selected.length > 0 &&
		bulkOp !== 'none' &&
		bulkQty !== '' &&
		Number.isSafeInteger( quantity ) &&
		quantity >= minQuantity;
	const hasFilters =
		filters.search.trim() ||
		filters.product ||
		filters.stock_status ||
		filters.low_only;
	// The name of the product the list is filtered to, once the list has
	// answered for it.
	const productName =
		filters.product && data.product?.id === filters.product
			? data.product.name
			: '';
	const allChecked =
		data.items.length > 0 && selected.length === data.items.length;

	return (
		<div>
			{ /* Low-stock banner */ }
			{ showResult && ! filters.low_only && data.low > 0 && (
				<div className="ss:mb-4 ss:flex ss:items-center ss:gap-2 ss:rounded-md ss:border ss:border-border ss:bg-warning-bg/50 ss:px-4 ss:py-3 ss:text-sm">
					<Badge variant="warning">{ data.low }</Badge>
					<span className="ss:text-foreground">
						{ __(
							'product(s) are at or below their low-stock threshold.',
							'storesuite'
						) }
					</span>
					<button
						type="button"
						onClick={ () => update( { low_only: true, page: 1 } ) }
						className="storesuite-stock-low-link ss:bg-transparent ss:font-medium ss:text-primary ss:hover:underline"
					>
						{ __( 'View low stock', 'storesuite' ) }
					</button>
				</div>
			) }

			{ /* Toolbar — mirrors the Products list: bulk group (left),
			     search (middle), filters (right). */ }
			<div className="ss:mb-4 ss:flex ss:flex-wrap ss:items-center ss:gap-2.5">
				{ /* Bulk update group: needs Inventory edit. */ }
				{ canEdit && (
					<>
						<Select value={ bulkOp } onValueChange={ setBulkOp }>
							<SelectTrigger aria-label={ __( 'Bulk action', 'storesuite' ) } className="ss:w-[148px]">
								<SelectValue />
							</SelectTrigger>
							<SelectContent>
								<SelectItem value="none">{ __( 'Bulk actions', 'storesuite' ) }</SelectItem>
								<SelectItem value="set">{ __( 'Set stock to', 'storesuite' ) }</SelectItem>
								<SelectItem value="increase">{ __( 'Increase by', 'storesuite' ) }</SelectItem>
								<SelectItem value="decrease">{ __( 'Decrease by', 'storesuite' ) }</SelectItem>
							</SelectContent>
						</Select>
						<Input
							type="number"
							aria-label={ __( 'Bulk quantity', 'storesuite' ) }
							min={ minQuantity }
							step={ 1 }
							value={ bulkQty }
							onChange={ ( e ) => setBulkQty( e.target.value ) }
							className="ss:w-[68px]"
						/>
						<Button
							disabled={ ! canApplyBulk }
							onClick={ () => setConfirmOpen( true ) }
						>
							{ __( 'Apply', 'storesuite' ) }
						</Button>
					</>
				) }

				{ /* Search box with leading magnifier icon */ }
				<div className="ss:relative ss:w-full ss:sm:w-[220px]">
					<Search className="ss:pointer-events-none ss:absolute ss:left-3 ss:top-1/2 ss:h-4 ss:w-4 ss:-translate-y-1/2 ss:text-muted-foreground" />
					<Input
						type="text"
						value={ searchInput }
						onChange={ ( e ) => setSearchInput( e.target.value ) }
						placeholder={ __( 'Search product or SKU', 'storesuite' ) }
						className="ss:pl-9"
					/>
				</div>

				{ productName && (
					<ProductFilter
						name={ productName }
						onClear={ () => update( { product: 0, page: 1 } ) }
					/>
				) }

				{ /* Filters (pushed right) */ }
				<div className="ss:ml-auto ss:flex ss:flex-wrap ss:items-center ss:gap-2.5">
					<Select
						value={ filters.stock_status || 'all' }
						onValueChange={ ( v ) =>
							update( { stock_status: v === 'all' ? '' : v, page: 1 } )
						}
					>
						<SelectTrigger
							aria-label={ __(
								'Filter by stock status',
								'storesuite'
							) }
							className="ss:w-44"
						>
							<SelectValue />
						</SelectTrigger>
						<SelectContent>
							<SelectItem value="all">{ __( 'All stock statuses', 'storesuite' ) }</SelectItem>
							<SelectItem value="instock">{ __( 'In stock', 'storesuite' ) }</SelectItem>
							<SelectItem value="outofstock">{ __( 'Out of stock', 'storesuite' ) }</SelectItem>
							<SelectItem value="onbackorder">{ __( 'On backorder', 'storesuite' ) }</SelectItem>
						</SelectContent>
					</Select>
					<label className="ss:flex ss:items-center ss:gap-2 ss:whitespace-nowrap ss:text-sm ss:text-foreground ss:cursor-pointer">
						<Switch
							checked={ filters.low_only }
							onCheckedChange={ ( c ) => update( { low_only: !! c, page: 1 } ) }
						/>
						{ __( 'Low stock', 'storesuite' ) }
					</label>
					{ /* Needs Inventory export. */ }
					{ userCan( 'export' ) && (
						<Button
							variant="outline"
							aria-disabled={ exporting }
							onClick={ exportCsv }
						>
							<Download aria-hidden="true" focusable="false" />
							{ exporting
								? __( 'Exporting…', 'storesuite' )
								: __( 'Export', 'storesuite' ) }
						</Button>
					) }
				</div>
			</div>

			<span className="screen-reader-text" role="status">
				{ loading && __( 'Loading stock…', 'storesuite' ) }
				{ exporting && __( 'Preparing CSV download…', 'storesuite' ) }
				{ exportStarted && __( 'CSV download started.', 'storesuite' ) }
			</span>
			{ error && (
				<Notice
					className="storesuite-inventory-read-notice"
					status="error"
					isDismissible={ false }
					actions={ [
						{
							label: __( 'Retry', 'storesuite' ),
							onClick: () => update( {} ),
						},
					] }
				>
					{ error }
				</Notice>
			) }
			<Table
				role="table"
				aria-label={ __( 'Inventory stock', 'storesuite' ) }
				aria-busy={ loading }
				className="my-storesuite-tbl storesuite-list-table storesuite-stock-list"
				containerClassName="storesuite-stock-list-region"
			>
				<TableHeader role="rowgroup">
					<TableRow role="row">
						{ canEdit && (
							<TableHead role="columnheader" scope="col" className="ss:w-10">
								<label className="ss:flex ss:items-center ss:gap-2">
									<Checkbox
										aria-label={ SELECT_ALL_LABEL }
										checked={ showResult && allChecked }
										disabled={ ! showResult || ! data.items.length }
										onCheckedChange={ toggleAll }
									/>
									<span className="storesuite-stock-select-all-label">{ SELECT_ALL_LABEL }</span>
								</label>
							</TableHead>
						) }
						{ HEADINGS.map( ( heading ) =>
							heading.sort ? (
								<SortableHead
									key={ heading.label }
									label={ heading.label }
									sort={ heading.sort }
									filters={ filters }
									onSort={ sortBy }
								/>
							) : (
								<TableHead
									key={ heading.label }
									role="columnheader"
									scope="col"
								>
									{ heading.label }
								</TableHead>
							)
						) }
						{ canEdit && (
							<TableHead role="columnheader" scope="col">
								{ ACTIONS_HEADING }
							</TableHead>
						) }
					</TableRow>
				</TableHeader>
				<TableBody role="rowgroup">
					{ loading && (
						<TableSkeleton
							rows={ 8 }
							columns={
								canEdit
									? SKELETON_COLUMNS
									: SKELETON_COLUMNS.slice( 1, -1 )
							}
						/>
					) }
					{ showResult && ! data.items.length && (
						<TableRow>
							<TableCell
								colSpan={
									HEADINGS.length + ( canEdit ? 2 : 0 )
								}
							>
								<EmptyState
									title={
										hasFilters
											? __( 'No matching products.', 'storesuite' )
											: __( 'No products yet.', 'storesuite' )
									}
									description={
										hasFilters
											? __( 'Try a different search or change the filters.', 'storesuite' )
											: __( 'Published products appear here with their stock.', 'storesuite' )
									}
								/>
							</TableCell>
						</TableRow>
					) }
					{ showResult &&
						data.items.map( ( item ) => (
							<Row
								// Include qty so the row remounts (resetting its
								// input) when the value changes via bulk/refetch.
								key={ `${ item.id }-${ item.stock_qty }` }
								item={ item }
								checked={ selected.includes( item.id ) }
								onToggle={ toggle }
								onSaved={ patchRow }
								canEdit={ canEdit }
							/>
						) ) }
				</TableBody>
			</Table>

			{ showResult && (
				<Pagination
					total={ data.total }
					totalPages={ data.total_pages }
					page={ filters.page }
					perPage={ PER_PAGE }
					onChange={ ( p ) => update( { page: p } ) }
				/>
			) }

			{ /* Bulk confirm */ }
			<AlertDialog open={ confirmOpen } onOpenChange={ setConfirmOpen }>
				<AlertDialogContent>
					<AlertDialogHeader>
						<AlertDialogTitle>
							{ __( 'Apply stock change?', 'storesuite' ) }
						</AlertDialogTitle>
						<AlertDialogDescription>
							{ __(
								'This stock change will be applied to the selected products.',
								'storesuite'
							) }
						</AlertDialogDescription>
					</AlertDialogHeader>
					<AlertDialogFooter>
						<AlertDialogCancel>{ __( 'Cancel', 'storesuite' ) }</AlertDialogCancel>
						<AlertDialogAction disabled={ ! canApplyBulk } onClick={ applyBulk }>
							{ __( 'Apply', 'storesuite' ) }
						</AlertDialogAction>
					</AlertDialogFooter>
				</AlertDialogContent>
			</AlertDialog>
		</div>
	);
}
