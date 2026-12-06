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
 * What the team did, newest first, for everyone or one employee. The
 * employee is kept in the address (`employee=<user ID>`), so a filtered log
 * can be bookmarked; each employee row's "View activity" opens it.
 */
export default function ActivityLog() {
	const [ searchParams, setSearchParams ] = useSearchParams();
	const employee = parseInt( searchParams.get( 'employee' ), 10 ) || 0;
	// A page belongs to the filter it was chosen under; another filter,
	// picked here or reached through a link, starts on page 1.
	const [ paging, setPaging ] = useState( { employee, page: 1 } );
	const page = paging.employee === employee ? paging.page : 1;
	const setPage = ( value ) => setPaging( { employee, page: value } );
	const members = getTeamMembers();
	const list = usePagedList( {
		load: fetchActivity,
		query: employee ? { page, employee } : { page },
		perPage: config.logPerPage,
		onPageOutOfRange: setPage,
		failure: __( 'The activity log could not be loaded.', 'storesuite' ),
	} );
	const showRows = list.loaded && ! list.error;
	const empty = showRows && ! list.items.length;

	function filterBy( value ) {
		const id = parseInt( value, 10 ) || 0;
		setSearchParams(
			( current ) => {
				const next = new URLSearchParams( current );
				if ( id ) {
					next.set( 'employee', id );
				} else {
					next.delete( 'employee' );
				}
				return next;
			},
			{ replace: true }
		);
	}

	return (
		<section className="storesuite-team">
			<div className="storesuite-table-header-part storesuite-team-toolbar">
				<select
					className="storesuite-form-control storesuite-team-filter"
					aria-label={ __( 'Filter by employee', 'storesuite' ) }
					value={ employee }
					onChange={ ( event ) => filterBy( event.target.value ) }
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
						title={
							employee
								? __(
										'No activity by this employee',
										'storesuite'
								  )
								: __( 'No activity yet', 'storesuite' )
						}
						description={
							employee
								? __(
										'Choose All employees to see the whole team.',
										'storesuite'
								  )
								: __(
										'Product, order, team, role and sign-in actions by your team appear here.',
										'storesuite'
								  )
						}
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
