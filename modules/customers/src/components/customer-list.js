import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { downloadCustomers, fetchCustomers, fetchTags } from '../api';
import { formatDate, formatMoney } from '../util/format';
import { profileUrl } from '../util/navigation';
import { userCan } from '../util/permissions';
import config from '../config';
import CustomerForm from './customer-form';
import Pagination from './pagination';
import TableSkeletonRows from './table-skeleton-rows';
import EmptyState from './empty-state';

const perPage = Number( config.settings.per_page ) || 25;
const headings = [
	__( 'Name', 'storesuite' ),
	__( 'Email', 'storesuite' ),
	__( 'Type', 'storesuite' ),
	__( 'Orders', 'storesuite' ),
	__( 'Total spent', 'storesuite' ),
	__( 'Average order value', 'storesuite' ),
	__( 'Last active', 'storesuite' ),
];

export default function CustomerList( {
	query,
	onQueryChange,
	onOpenProfile,
	onCreate,
	returnCustomerId,
} ) {
	const [ result, setResult ] = useState( { items: [], total: 0 } );
	const [ tags, setTags ] = useState( [] );
	const [ loading, setLoading ] = useState( true );
	const [ exporting, setExporting ] = useState( false );
	const [ exportComplete, setExportComplete ] = useState( false );
	const [ adding, setAdding ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ refresh, setRefresh ] = useState( 0 );
	const [ listError, setListError ] = useState( '' );
	const [ listRetry, setListRetry ] = useState( 0 );
	const { search, type, tag, page } = query;
	const hasFilters = search.trim() || type || tag;
	const showResult = ! loading && ! listError;
	const empty = showResult && ! result.items.length;
	const searchRef = useRef( null );
	const returnLink = useRef( null );
	const restoreFocus = useRef( Boolean( returnCustomerId ) );

	useEffect( () => {
		if ( ! loading && restoreFocus.current ) {
			restoreFocus.current = false;
			( returnLink.current || searchRef.current )?.focus();
		}
	}, [ loading ] );

	useEffect( () => {
		let active = true;
		fetchTags()
			.then( ( items ) => {
				if ( active ) {
					setTags( items );
				}
			} )
			.catch( () => {
				if ( active ) {
					setError(
						__( 'Customer tags could not be loaded.', 'storesuite' )
					);
				}
			} );
		return () => {
			active = false;
		};
	}, [ refresh ] );

	useEffect( () => {
		let active = true;
		setLoading( true );
		setListError( '' );
		const timer = setTimeout( async () => {
			try {
				const data = await fetchCustomers( {
					search,
					type,
					tag: tag || undefined,
					page,
					per_page: perPage,
				} );
				if ( ! active ) {
					return;
				}
				const lastPage = Math.ceil( data.total / perPage );
				if ( lastPage > 0 && page > lastPage ) {
					active = false;
					onQueryChange( { search, type, tag, page: lastPage } );
					return;
				}
				setResult( data );
			} catch ( failure ) {
				if ( active ) {
					setListError(
						failure.message ||
							__( 'Customers could not be loaded.', 'storesuite' )
					);
				}
			} finally {
				if ( active ) {
					setLoading( false );
				}
			}
		}, 250 );
		return () => {
			active = false;
			clearTimeout( timer );
		};
	}, [ search, type, tag, page, refresh, listRetry, onQueryChange ] );

	function update( key, value ) {
		setError( '' );
		onQueryChange( {
			...query,
			[ key ]: value,
			page: key === 'page' ? value : 1,
		} );
	}

	async function sendExport() {
		if ( exporting ) {
			return;
		}
		setExporting( true );
		setExportComplete( false );
		setError( '' );
		try {
			await downloadCustomers( { search, type, tag: tag || undefined } );
			setExportComplete( true );
		} catch ( failure ) {
			setError(
				failure.message ||
					__(
						'The customer CSV could not be downloaded.',
						'storesuite'
					)
			);
		} finally {
			setExporting( false );
		}
	}

	return (
		<section className="storesuite-crm">
			<div className="storesuite-table-header-part storesuite-crm-toolbar">
				<div className="storesuite-table-search-input">
					<span className="storesuite-table-search-icon">
						<svg
							viewBox="0 0 24 24"
							aria-hidden="true"
							focusable="false"
						>
							<path d="M23.707 22.293 17.745 16.331a10 10 0 1 0-1.414 1.414l5.962 5.962a1 1 0 0 0 1.414-1.414ZM2 10a8 8 0 1 1 16 0 8 8 0 0 1-16 0Z" />
						</svg>
					</span>
					<input
						ref={ searchRef }
						type="search"
						aria-label={ __( 'Search customers', 'storesuite' ) }
						placeholder={ __(
							'Search by name or email',
							'storesuite'
						) }
						value={ search }
						onChange={ ( event ) =>
							update( 'search', event.target.value )
						}
					/>
				</div>
				<div className="storesuite-crm-filters">
					{ config.settings.show_guest_customers && (
						<div className="storesuite-crm-select">
							<select
								className="storesuite-form-control"
								aria-label={ __(
									'Customer type',
									'storesuite'
								) }
								value={ type }
								onChange={ ( event ) =>
									update( 'type', event.target.value )
								}
							>
								<option value="">
									{ __( 'All customer types', 'storesuite' ) }
								</option>
								<option value="registered">
									{ __( 'Registered', 'storesuite' ) }
								</option>
								<option value="guest">
									{ __( 'Guest', 'storesuite' ) }
								</option>
							</select>
						</div>
					) }
					<div className="storesuite-crm-select">
						<select
							className="storesuite-form-control"
							aria-label={ __( 'Tag', 'storesuite' ) }
							value={ tag }
							onChange={ ( event ) =>
								update( 'tag', event.target.value )
							}
						>
							<option value="">
								{ __( 'All tags', 'storesuite' ) }
							</option>
							{ tags.map( ( item ) => (
								<option key={ item.id } value={ item.id }>
									{ item.name }
								</option>
							) ) }
						</select>
					</div>
				</div>
				<div className="storesuite-crm-actions">
					{ userCan( 'export' ) && (
						<button
							type="button"
							className="my-storesuite-button my-storesuite-button-light"
							onClick={ sendExport }
							aria-disabled={ exporting }
						>
							{ exporting
								? __( 'Exporting…', 'storesuite' )
								: __( 'Export CSV', 'storesuite' ) }
						</button>
					) }
					{ userCan( 'create' ) && (
						<button
							type="button"
							className="my-storesuite-button"
							onClick={ () => setAdding( true ) }
						>
							<svg
								viewBox="0 0 24 24"
								aria-hidden="true"
								focusable="false"
							>
								<path d="M11 1h2v10h10v2H13v10h-2V13H1v-2h10z" />
							</svg>
							{ __( 'Add customer', 'storesuite' ) }
						</button>
					) }
				</div>
			</div>
			<span className="screen-reader-text" role="status">
				{ exporting && __( 'Preparing CSV download…', 'storesuite' ) }
				{ exportComplete &&
					__( 'CSV download started.', 'storesuite' ) }
			</span>
			{ ( listError || error ) && (
				<Notice
					status="error"
					isDismissible={ ! listError }
					onRemove={ () => setError( '' ) }
					actions={ [
						{
							label: __( 'Retry', 'storesuite' ),
							onClick: () => {
								if ( listError ) {
									setListRetry( ( value ) => value + 1 );
								} else {
									setError( '' );
									setRefresh( ( value ) => value + 1 );
								}
							},
						},
					] }
				>
					{ listError || error }
				</Notice>
			) }
			<p className="storesuite-crm-table-scroll-hint">
				{ __(
					'Scroll horizontally to see all columns.',
					'storesuite'
				) }
			</p>
			<div
				className="storesuite-table-responsive storesuite-crm-table-region storesuite-crm-directory-table"
				aria-busy={ loading }
				tabIndex={ 0 }
				aria-label={ __( 'Customer directory', 'storesuite' ) }
				role="region"
			>
				{ empty ? (
					<EmptyState
						title={
							hasFilters
								? __( 'No matching customers.', 'storesuite' )
								: __( 'No customers yet.', 'storesuite' )
						}
						description={
							hasFilters
								? __(
										'Try a different search or change the filters.',
										'storesuite'
								  )
								: __(
										'Customers who place an order or create an account appear here.',
										'storesuite'
								  )
						}
					/>
				) : (
					<table
						className="my-storesuite-tbl storesuite-list-table"
						role="table"
					>
						<thead>
							<tr>
								{ headings.map( ( label ) => (
									<th key={ label } scope="col">
										{ label }
									</th>
								) ) }
							</tr>
						</thead>
						<tbody>
							{ loading && (
								<TableSkeletonRows
									headings={ headings }
									count={ Math.min( perPage, 4 ) }
									rowClass="storesuite-crm-directory-placeholder"
								/>
							) }
							{ showResult &&
								result.items.map( ( item ) => (
									<tr
										key={ item.id }
										className="storesuite-list-row"
									>
										<td data-title={ headings[ 0 ] }>
											<a
												ref={
													item.id === returnCustomerId
														? returnLink
														: undefined
												}
												href={ profileUrl( item.id ) }
												onClick={ ( event ) => {
													if (
														! event.metaKey &&
														! event.ctrlKey &&
														! event.shiftKey &&
														! event.altKey
													) {
														event.preventDefault();
														onOpenProfile(
															item.id
														);
													}
												} }
											>
												{ item.name || item.email }
											</a>
										</td>
										<td data-title={ headings[ 1 ] }>
											{ item.email }
										</td>
										<td data-title={ headings[ 2 ] }>
											<span
												className={
													item.type === 'guest'
														? 'storesuite-badge'
														: 'storesuite-badge storesuite-badge-info'
												}
											>
												{ item.type === 'guest'
													? __(
															'Guest',
															'storesuite'
													  )
													: __(
															'Registered',
															'storesuite'
													  ) }
											</span>
										</td>
										<td data-title={ headings[ 3 ] }>
											{ item.orders_count }
										</td>
										<td data-title={ headings[ 4 ] }>
											{ formatMoney( item.total_spend ) }
										</td>
										<td data-title={ headings[ 5 ] }>
											{ formatMoney(
												item.avg_order_value
											) }
										</td>
										<td data-title={ headings[ 6 ] }>
											{ formatDate(
												item.date_last_active
											) }
										</td>
									</tr>
								) ) }
						</tbody>
					</table>
				) }
			</div>
			{ ! listError && (
				<Pagination
					loading={ loading }
					page={ page }
					perPage={ perPage }
					total={ result.total }
					onChange={ ( value ) => update( 'page', value ) }
					label={ __( 'Customer pages', 'storesuite' ) }
					summary={
						loading ? (
							<span className="screen-reader-text">
								{ __( 'Loading customers…', 'storesuite' ) }
							</span>
						) : (
							sprintf(
								/* translators: %d: number of matching customers. */
								_n(
									'%d customer',
									'%d customers',
									result.total,
									'storesuite'
								),
								result.total
							)
						)
					}
				/>
			) }
			{ adding && (
				<CustomerForm
					onCancel={ () => setAdding( false ) }
					onSave={ ( customer ) => onCreate( customer.id ) }
				/>
			) }
		</section>
	);
}
