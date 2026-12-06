/**
 * Stock movement log — read-only table of every recorded stock change,
 * filterable by type and by product. Both filters are kept in the address
 * (`type`, `product_id`), so a stock row's "View history" link and a reload
 * open the same history.
 */
import { useState, useEffect } from '@wordpress/element';
import { useNavigate } from 'react-router-dom';
import { __ } from '@wordpress/i18n';
import { X } from 'lucide-react';
import { getLog } from '../lib/api';
import { toast } from '../components/ui/sonner';
import { Badge } from '../components/ui/badge';
import { Button } from '../components/ui/button';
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
import Pagination from '../components/Pagination';
import TableSkeleton from '../components/TableSkeleton';

const cfg = window.StoreSuiteInventory || {};
const PER_PAGE = cfg.logPerPage || 30;
// Every movement type and its name, as StockLog::type_labels().
const TYPES = cfg.logTypes || [];

// Skeleton widths per column: when, product, change, type, reference, by.
const SKELETON_COLUMNS = [
	'ss:h-5 ss:w-28',
	'ss:h-5 ss:w-40',
	'ss:h-5 ss:w-16',
	'ss:h-6 ss:w-20',
	'ss:h-5 ss:w-16',
	'ss:h-5 ss:w-20',
];

// Render "before → after", or just "→ after" when there's no before value.
// A status change has no quantities: it moved between two statuses.
function change( row ) {
	if ( row.status_before && row.status_after ) {
		return `${ row.status_before } → ${ row.status_after }`;
	}
	if ( row.qty_before !== null && row.qty_after !== null ) {
		return `${ row.qty_before } → ${ row.qty_after }`;
	}
	if ( row.qty_after !== null ) {
		return `→ ${ row.qty_after }`;
	}
	return '—';
}

// Read the filters from the address; a type the log does not know is
// dropped, as the REST route would refuse it.
function initialFilters() {
	const q = new URLSearchParams( window.location.search );
	const type = q.get( 'type' ) || '';
	return {
		type: TYPES.some( ( item ) => item.key === type ) ? type : '',
		// `product_id`, not `product`: WooCommerce claims `product`.
		product: Math.max( 0, parseInt( q.get( 'product_id' ), 10 ) || 0 ),
	};
}

// The address for the current filters, or null when it already shows them.
function filtersSearch( filters ) {
	const q = new URLSearchParams( window.location.search );
	q.set( 'view', 'log' );
	if ( filters.type ) {
		q.set( 'type', filters.type );
	} else {
		q.delete( 'type' );
	}
	if ( filters.product ) {
		q.set( 'product_id', filters.product );
	} else {
		q.delete( 'product_id' );
	}
	const search = '?' + q.toString();
	return search === window.location.search ? null : search;
}

export default function StockLog() {
	const [ filters, setFilters ] = useState( initialFilters );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( {
		items: [],
		total: 0,
		total_pages: 0,
		product: null,
	} );
	const [ loading, setLoading ] = useState( true );

	// Reflect the filters in the address (no reload) through the router.
	const navigate = useNavigate();
	useEffect( () => {
		const search = filtersSearch( filters );
		if ( search ) {
			navigate( { search }, { replace: true } );
		}
	}, [ filters, navigate ] );

	useEffect( () => {
		let active = true;
		setLoading( true );
		getLog( {
			type: filters.type,
			product: filters.product,
			page,
			per_page: PER_PAGE,
		} )
			.then( ( res ) => active && setData( res ) )
			.catch( ( e ) =>
				toast.error( e.message || __( 'Something went wrong', 'storesuite' ) )
			)
			.finally( () => active && setLoading( false ) );
		return () => {
			active = false;
		};
	}, [ filters, page ] );

	function update( patch ) {
		setFilters( ( current ) => ( { ...current, ...patch } ) );
		setPage( 1 );
	}

	// The name of the product the log is filtered to, once the log has
	// answered for it.
	const productName =
		filters.product && data.product?.id === filters.product
			? data.product.name
			: '';
	const hasFilters = filters.type || filters.product;

	return (
		<div>
			<div className="ss:mb-4 ss:flex ss:flex-wrap ss:items-center ss:gap-3">
				<Select
					value={ filters.type || 'all' }
					onValueChange={ ( value ) =>
						update( { type: value === 'all' ? '' : value } )
					}
				>
					<SelectTrigger
						aria-label={ __( 'Filter by type', 'storesuite' ) }
						className="ss:w-56"
					>
						<SelectValue />
					</SelectTrigger>
					<SelectContent>
						<SelectItem value="all">
							{ __( 'All types', 'storesuite' ) }
						</SelectItem>
						{ TYPES.map( ( item ) => (
							<SelectItem key={ item.key } value={ item.key }>
								{ item.label }
							</SelectItem>
						) ) }
					</SelectContent>
				</Select>

				{ productName && (
					<div
						role="group"
						aria-label={ __( 'Product filter', 'storesuite' ) }
						className="ss:inline-flex ss:items-center ss:gap-1 ss:rounded-md ss:border ss:border-input ss:bg-muted ss:py-1 ss:pl-3 ss:pr-1 ss:text-sm"
					>
						<span className="ss:text-muted-foreground">
							{ __( 'Product:', 'storesuite' ) }
						</span>
						<span className="ss:font-medium ss:text-foreground">
							{ productName }
						</span>
						<Button
							variant="ghost"
							size="icon"
							className="ss:h-7 ss:w-7"
							aria-label={ __(
								'Clear product filter',
								'storesuite'
							) }
							onClick={ () => update( { product: 0 } ) }
						>
							<X aria-hidden="true" />
						</Button>
					</div>
				) }
			</div>

			<Table
				className="ss:min-w-[36rem]"
				scrollLabel={ __( 'Movement log', 'storesuite' ) }
			>
				<TableHeader>
					<TableRow>
						<TableHead>{ __( 'When', 'storesuite' ) }</TableHead>
						<TableHead>{ __( 'Product', 'storesuite' ) }</TableHead>
						<TableHead>{ __( 'Change', 'storesuite' ) }</TableHead>
						<TableHead>{ __( 'Type', 'storesuite' ) }</TableHead>
						<TableHead>{ __( 'Reference', 'storesuite' ) }</TableHead>
						<TableHead>{ __( 'By', 'storesuite' ) }</TableHead>
					</TableRow>
				</TableHeader>
				<TableBody>
					{ loading ? (
						<TableSkeleton rows={ 8 } columns={ SKELETON_COLUMNS } />
					) : data.items.length === 0 ? (
						<TableRow>
							<TableCell colSpan={ 6 }>
								{ hasFilters
									? __(
											'No stock movements match these filters.',
											'storesuite'
										)
									: __(
											'No stock movements recorded yet.',
											'storesuite'
										) }
							</TableCell>
						</TableRow>
					) : (
						data.items.map( ( row ) => (
							<TableRow key={ row.id }>
								<TableCell>{ row.created_at }</TableCell>
								<TableCell className="ss:text-foreground">
									{ row.product_name }
								</TableCell>
								<TableCell>{ change( row ) }</TableCell>
								<TableCell>
									<Badge className="ss:normal-case">
										{ row.change_type_label }
									</Badge>
								</TableCell>
								<TableCell>{ row.reference || '—' }</TableCell>
								<TableCell>{ row.user_name }</TableCell>
							</TableRow>
						) )
					) }
				</TableBody>
			</Table>

			<Pagination
				total={ data.total }
				totalPages={ data.total_pages }
				page={ page }
				perPage={ PER_PAGE }
				onChange={ setPage }
			/>
		</div>
	);
}
