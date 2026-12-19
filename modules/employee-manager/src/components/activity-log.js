import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { useSearchParams } from 'react-router-dom';
import { fetchActivity } from '../api';
import config from '../config';
import usePagedList from '../hooks/use-paged-list';
import { getTeamMembers } from '../team-members';
import EmptyState from './empty-state';
import Pagination from './pagination';
import TableSkeletonRows from './table-skeleton-rows';

const headings = [
	__( 'When', 'storesuite' ),
	__( 'Employee', 'storesuite' ),
	__( 'Action', 'storesuite' ),
	__( 'Details', 'storesuite' ),
];

/**
 * The action the address asks for, when the log can be filtered by it.
 *
 * @param {string|null} value The `action` query arg.
 * @return {string} The action key, or '' for every action.
 */
function knownAction( value ) {
	return ( config.activityActions || [] ).some(
		( action ) => action.key === value
	)
		? value
		: '';
}

/**
 * What the team did, newest first, for everyone or one employee, and for
 * every action or one. Both filters are kept in the address
 * (`employee=<user ID>`, `action=<action key>`), so a filtered log can be
 * bookmarked; each employee row's "View activity" opens it.
 */
export default function ActivityLog() {
	const [ searchParams, setSearchParams ] = useSearchParams();
	const employee = parseInt( searchParams.get( 'employee' ), 10 ) || 0;
	const action = knownAction( searchParams.get( 'action' ) );
	const filter = `${ employee }:${ action }`;
	// A page belongs to the filters it was chosen under; other filters,
	// picked here or reached through a link, start on page 1.
	const [ paging, setPaging ] = useState( { filter, page: 1 } );
	const page = paging.filter === filter ? paging.page : 1;
	const setPage = ( value ) => setPaging( { filter, page: value } );
	const members = getTeamMembers();
	const query = { page };
	if ( employee ) {
		query.employee = employee;
	}
	if ( action ) {
		query.action = action;
	}
	const list = usePagedList( {
		load: fetchActivity,
		query,
		perPage: config.logPerPage,
		onPageOutOfRange: setPage,
		failure: __( 'The activity log could not be loaded.', 'storesuite' ),
	} );
	const showRows = list.loaded && ! list.error;
	const empty = showRows && ! list.items.length;

	/**
	 * Keep one filter in the address; an empty value drops it.
	 *
	 * @param {string}        key   Query arg.
	 * @param {string|number} value Its new value.
	 */
	function filterBy( key, value ) {
		setSearchParams(
			( current ) => {
				const next = new URLSearchParams( current );
				if ( value ) {
					next.set( key, value );
				} else {
					next.delete( key );
				}
				return next;
			},
			{ replace: true }
		);
	}

	let emptyTitle = __( 'No activity yet', 'storesuite' );
	let emptyDescription = __(
		'Product, order, review, team, role and sign-in actions by your team appear here.',
		'storesuite'
	);
	if ( action ) {
		emptyTitle = __( 'No matching activity', 'storesuite' );
		emptyDescription = __(
			'Choose All actions to see every kind of action.',
			'storesuite'
		);
	} else if ( employee ) {
		emptyTitle = __( 'No activity by this employee', 'storesuite' );
		emptyDescription = __(
			'Choose All employees to see the whole team.',
			'storesuite'
		);
	}

	return (
		<section className="storesuite-team">
			<div className="storesuite-table-header-part storesuite-team-toolbar storesuite-team-filters">
				<select
					className="storesuite-form-control storesuite-team-filter"
					aria-label={ __( 'Filter by employee', 'storesuite' ) }
					value={ employee }
					onChange={ ( event ) =>
						filterBy(
							'employee',
							parseInt( event.target.value, 10 ) || 0
						)
					}
				>
					<option value={ 0 }>
						{ __( 'All employees', 'storesuite' ) }
					</option>
					{ members.map( ( member ) => (
						<option key={ member.id } value={ member.id }>
							{ member.name }
						</option>
					) ) }
				</select>
				<select
					className="storesuite-form-control storesuite-team-filter"
					aria-label={ __( 'Filter by action', 'storesuite' ) }
					value={ action }
					onChange={ ( event ) =>
						filterBy( 'action', event.target.value )
					}
				>
					<option value="">
						{ __( 'All actions', 'storesuite' ) }
					</option>
					{ ( config.activityActions || [] ).map( ( option ) => (
						<option key={ option.key } value={ option.key }>
							{ option.label }
						</option>
					) ) }
				</select>
			</div>
			{ ! config.activityLogEnabled && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'The activity log is turned off, so new actions are not recorded. An administrator can turn it on in StoreSuite → Settings → Team.',
						'storesuite'
					) }
				</Notice>
			) }
			{ list.error && (
				<Notice
					status="error"
					isDismissible={ false }
					actions={ [
						{
							label: __( 'Retry', 'storesuite' ),
							onClick: list.reload,
						},
					] }
				>
					{ list.error }
				</Notice>
			) }
			<div
				className="storesuite-table-responsive"
				aria-busy={ list.loading }
			>
				{ empty ? (
					<EmptyState
						image="activity"
						title={ emptyTitle }
						description={ emptyDescription }
					/>
				) : (
					<table className="my-storesuite-tbl storesuite-list-table">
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
							{ ! list.loaded && (
								<TableSkeletonRows
									headings={ headings }
									count={ 5 }
								/>
							) }
							{ showRows &&
								list.items.map( ( entry ) => (
									<tr
										key={ entry.id }
										className="storesuite-list-row"
									>
										<td data-title={ headings[ 0 ] }>
											{ entry.created_display }
										</td>
										<td data-title={ headings[ 1 ] }>
											{ entry.user_name }
										</td>
										<td data-title={ headings[ 2 ] }>
											<span className="storesuite-badge">
												{ entry.action_label }
											</span>
										</td>
										<td data-title={ headings[ 3 ] }>
											{ entry.summary }
										</td>
									</tr>
								) ) }
						</tbody>
					</table>
				) }
			</div>
			{ ! list.error && (
				<Pagination
					loading={ list.loading }
					page={ page }
					perPage={ config.logPerPage }
					total={ list.total }
					onChange={ setPage }
					label={ __( 'Activity log pages', 'storesuite' ) }
					summary={
						! list.loading &&
						sprintf(
							/* translators: %d: number of log entries. */
							_n(
								'%d entry',
								'%d entries',
								list.total,
								'storesuite'
							),
							list.total
						)
					}
				/>
			) }
		</section>
	);
}
