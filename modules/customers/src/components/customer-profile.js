import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { fetchCustomer, fetchCustomerOrders } from '../api';
import { formatDate, formatMoney } from '../util/format';
import config from '../config';
import Card from './card';
import CustomerForm from './customer-form';
import NotesPanel from './notes-panel';
import Pagination from './pagination';
import TableSkeletonRows from './table-skeleton-rows';
import TagsEditor from './tags-editor';
import { userCan } from '../util/permissions';

function AddressCard( { title, address = {} } ) {
	const location = [
		address.city,
		config.states[ address.country ]?.[ address.state ] || address.state,
		address.postcode,
	]
		.filter( Boolean )
		.join( ', ' );
	return (
		<Card title={ title }>
			{ Object.values( address ).some( Boolean ) ? (
				<address className="storesuite-crm-address">
					{ [
						[ address.first_name, address.last_name ]
							.filter( Boolean )
							.join( ' ' ),
						address.company,
						address.address_1,
						address.address_2,
						location,
						config.countries[ address.country ] || address.country,
						address.email,
						address.phone,
					]
						.filter( Boolean )
						.map( ( line, index ) => (
							<div key={ `${ index }-${ line }` }>{ line }</div>
						) ) }
				</address>
			) : (
				<p>{ __( 'No address on file.', 'storesuite' ) }</p>
			) }
		</Card>
	);
}

function OrderTable( { placeholderCount, children } ) {
	const headings = [
		__( 'Order', 'storesuite' ),
		__( 'Status', 'storesuite' ),
		__( 'Order Total', 'storesuite' ),
		__( 'Date', 'storesuite' ),
	];
	const loading = placeholderCount > 0;

	return (
		<div
			className="storesuite-table-responsive storesuite-crm-table-region"
			aria-busy={ loading }
			tabIndex={ loading ? undefined : 0 }
			aria-label={ __( 'Customer orders', 'storesuite' ) }
			role="region"
		>
			<table
				className="my-storesuite-tbl my-storesuite-product-list-table storesuite-list-table"
				role="table"
			>
				<thead>
					<tr>
						{ headings.map( ( label ) => (
							<th scope="col" key={ label }>
								{ label }
							</th>
						) ) }
					</tr>
				</thead>
				<tbody>
					{ loading && (
						<TableSkeletonRows
							headings={ headings }
							count={ placeholderCount }
							rowClass="storesuite-crm-order-placeholder"
						/>
					) }
					{ children }
				</tbody>
			</table>
		</div>
	);
}

function OrderHistory( { customerId } ) {
	const perPage = 10;
	const [ page, setPage ] = useState( 1 );
	const [ history, setHistory ] = useState( { items: [], total: 0 } );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ retry, setRetry ] = useState( 0 );

	useEffect( () => {
		let active = true;
		setLoading( true );
		setError( '' );
		fetchCustomerOrders( customerId, page )
			.then( ( result ) => {
				if ( active ) {
					setHistory( result );
				}
			} )
			.catch( ( failure ) => {
				if ( active ) {
					setError(
						failure.message ||
							__(
								'Order history could not be loaded.',
								'storesuite'
							)
					);
				}
			} )
			.finally( () => {
				if ( active ) {
					setLoading( false );
				}
			} );
		return () => {
			active = false;
		};
	}, [ customerId, page, retry ] );

	const placeholderCount = history.total
		? Math.min(
				perPage,
				Math.max( 1, history.total - ( page - 1 ) * perPage )
		  )
		: 4;

	return (
		<section
			className="storesuite-crm-order-history"
			aria-label={ __( 'Order history', 'storesuite' ) }
		>
			{ error && (
				<Notice
					status="error"
					isDismissible={ false }
					actions={ [
						{
							label: __( 'Retry', 'storesuite' ),
							onClick: () => setRetry( retry + 1 ),
						},
					] }
				>
					{ error }
				</Notice>
			) }
			<span className="screen-reader-text" role="status">
				{ loading && __( 'Loading orders…', 'storesuite' ) }
			</span>
			{ ! error && ! loading && ! history.items.length && (
				<p>{ __( 'No orders yet.', 'storesuite' ) }</p>
			) }
			{ ! error && ( loading || history.items.length > 0 ) && (
				<OrderTable placeholderCount={ loading ? placeholderCount : 0 }>
					{ ! loading &&
						history.items.map( ( order ) => (
							<tr
								key={ order.id }
								className="storesuite-list-row"
							>
								<td data-title={ __( 'Order', 'storesuite' ) }>
									{ order.url ? (
										<a href={ order.url }>
											#{ order.number }
										</a>
									) : (
										`#${ order.number }`
									) }
								</td>
								<td data-title={ __( 'Status', 'storesuite' ) }>
									<span
										className={ `storesuite-badge storesuite-badge-${ order.status_class }` }
									>
										{ order.status }
									</span>
								</td>
								<td
									data-title={ __(
										'Order Total',
										'storesuite'
									) }
								>
									{ formatMoney(
										order.total,
										order.currency
									) }
								</td>
								<td data-title={ __( 'Date', 'storesuite' ) }>
									{ formatDate( order.date ) }
								</td>
							</tr>
						) ) }
				</OrderTable>
			) }
			<Pagination
				loading={ loading }
				page={ page }
				perPage={ perPage }
				total={ history.total }
				onChange={ setPage }
				label={ __( 'Order history pages', 'storesuite' ) }
			/>
		</section>
	);
}

function CustomerProfileSkeleton() {
	return (
		<div className="storesuite-crm-profile-skeleton" aria-hidden="true">
			<div className="storesuite-card storesuite-crm-profile-header">
				<div className="storesuite-crm-profile-skeleton-identity">
					<span className="storesuite-skeleton storesuite-crm-profile-bar" />
					<div className="storesuite-crm-profile-meta">
						<span className="storesuite-skeleton storesuite-crm-profile-bar" />
						<span className="storesuite-skeleton storesuite-crm-profile-bar" />
					</div>
				</div>
				<div className="storesuite-crm-actions">
					<span className="storesuite-skeleton storesuite-crm-profile-bar" />
					<span className="storesuite-skeleton storesuite-crm-profile-bar" />
				</div>
			</div>
			<div className="storesuite-kpi-summary storesuite-crm-stats">
				{ [ 0, 1, 2, 3 ].map( ( index ) => (
					<div key={ index } className="storesuite-kpi-card">
						<span className="storesuite-kpi-label storesuite-skeleton storesuite-crm-profile-bar" />
						<span className="storesuite-kpi-value storesuite-skeleton storesuite-crm-profile-bar" />
					</div>
				) ) }
			</div>
			<div className="storesuite-profile-columns">
				<div className="storesuite-crm-stack storesuite-crm-order-history">
					<OrderTable placeholderCount={ 4 } />
				</div>
				<div className="storesuite-crm-stack">
					{ [ 'billing', 'shipping' ].map( ( type ) => (
						<Card
							key={ type }
							title={
								<span className="storesuite-skeleton storesuite-crm-profile-bar" />
							}
						>
							<div className="storesuite-crm-profile-skeleton-address">
								<span className="storesuite-skeleton storesuite-crm-profile-bar" />
								<span className="storesuite-skeleton storesuite-crm-profile-bar" />
								<span className="storesuite-skeleton storesuite-crm-profile-bar" />
							</div>
						</Card>
					) ) }
				</div>
			</div>
		</div>
	);
}

export default function CustomerProfile( { customerId, onBack } ) {
	const [ customer, setCustomer ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ retry, setRetry ] = useState( 0 );
	const [ editing, setEditing ] = useState( false );
	const [ updated, setUpdated ] = useState( false );
	const headingRef = useRef( null );
	const headingFocused = useRef( false );

	useEffect( () => {
		if ( customer && ! headingFocused.current ) {
			headingFocused.current = true;
			headingRef.current.focus();
		}
	}, [ customer ] );

	useEffect( () => {
		let active = true;
		setError( '' );
		fetchCustomer( customerId )
			.then( ( data ) => {
				if ( active ) {
					setCustomer( data );
				}
			} )
			.catch( ( failure ) => {
				if ( active ) {
					setError(
						failure.message ||
							__(
								'The customer could not be loaded.',
								'storesuite'
							)
					);
				}
			} );
		return () => {
			active = false;
		};
	}, [ customerId, retry ] );

	const guest = customer?.type === 'guest';
	const metrics = customer
		? [
				[
					__( 'Total spent', 'storesuite' ),
					formatMoney( customer.total_spend ),
				],
				[ __( 'Order count', 'storesuite' ), customer.orders_count ],
				[
					__( 'Average order value', 'storesuite' ),
					formatMoney( customer.avg_order_value ),
				],
				[
					__( 'Last order', 'storesuite' ),
					formatDate( customer.date_last_order ),
				],
		  ]
		: [];

	return (
		<section className="storesuite-crm">
			{ error && (
				<Notice
					status="error"
					isDismissible={ false }
					actions={ [
						{
							label: __( 'Retry', 'storesuite' ),
							onClick: () => setRetry( retry + 1 ),
						},
					] }
				>
					{ error }
				</Notice>
			) }
			<span className="screen-reader-text" role="status">
				{ ! customer &&
					! error &&
					__( 'Loading customer…', 'storesuite' ) }
			</span>
			{ ! customer && ! error && <CustomerProfileSkeleton /> }
			{ ! customer && error && (
				<button
					type="button"
					className="my-storesuite-button my-storesuite-button-light"
					onClick={ onBack }
				>
					{ __( 'Back to customers', 'storesuite' ) }
				</button>
			) }
			{ customer && (
				<>
					<header className="storesuite-card storesuite-crm-profile-header">
						<div>
							<h2 ref={ headingRef } tabIndex={ -1 }>
								{ customer.name || customer.email }
							</h2>
							<div className="storesuite-crm-profile-meta">
								<span>{ customer.email }</span>
								<span
									className={
										guest
											? 'storesuite-badge'
											: 'storesuite-badge storesuite-badge-info'
									}
								>
									{ guest
										? __( 'Guest', 'storesuite' )
										: __( 'Registered', 'storesuite' ) }
								</span>
							</div>
						</div>
						<div className="storesuite-crm-actions">
							<button
								type="button"
								className="my-storesuite-button my-storesuite-button-light"
								onClick={ onBack }
							>
								{ __( 'Back to customers', 'storesuite' ) }
							</button>
							{ customer.can_edit && (
								<button
									type="button"
									className="my-storesuite-button"
									onClick={ () => {
										setUpdated( false );
										setEditing( true );
									} }
								>
									{ __( 'Edit customer', 'storesuite' ) }
								</button>
							) }
						</div>
					</header>
					{ updated && (
						<Notice
							status="success"
							onRemove={ () => setUpdated( false ) }
						>
							{ __( 'Customer updated.', 'storesuite' ) }
						</Notice>
					) }
					<dl
						className="storesuite-kpi-summary storesuite-crm-stats"
						aria-label={ __( 'Lifetime metrics', 'storesuite' ) }
					>
						{ metrics.map( ( [ label, value ] ) => (
							<div key={ label } className="storesuite-kpi-card">
								<dt className="storesuite-kpi-label">
									{ label }
								</dt>
								<dd className="storesuite-kpi-value">
									{ value }
								</dd>
							</div>
						) ) }
					</dl>
					<div className="storesuite-profile-columns">
						<div className="storesuite-crm-stack">
							<OrderHistory customerId={ customer.id } />
							<NotesPanel
								customerId={ customer.id }
								canEdit={ userCan( 'edit' ) }
							/>
						</div>
						<div className="storesuite-crm-stack">
							<AddressCard
								title={
									guest
										? __(
												'Latest billing address',
												'storesuite'
										  )
										: __( 'Billing address', 'storesuite' )
								}
								address={ customer.billing }
							/>
							<AddressCard
								title={
									guest
										? __(
												'Latest shipping address',
												'storesuite'
										  )
										: __( 'Shipping address', 'storesuite' )
								}
								address={ customer.shipping }
							/>
							<TagsEditor
								customerId={ customer.id }
								canEdit={ userCan( 'edit' ) }
							/>
						</div>
					</div>
					{ editing && (
						<CustomerForm
							customer={ customer }
							onCancel={ () => setEditing( false ) }
							onSave={ ( data ) => {
								setCustomer( data );
								setUpdated( true );
								setEditing( false );
							} }
						/>
					) }
				</>
			) }
		</section>
	);
}
