import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { addQueryArgs } from '@wordpress/url';
import RowActions from '../../../../src/Components/RowActions';
import {
	fetchEmployees,
	fetchRoles,
	removeEmployee,
	resendInvite,
	updateEmployee,
} from '../api';
import config from '../config';
import usePagedList from '../hooks/use-paged-list';
import { userCan } from '../permissions';
import { rememberTeamMember } from '../team-members';
import ConfirmDialog from './confirm-dialog';
import EmployeeForm from './employee-form';
import EmptyState from './empty-state';
import Pagination from './pagination';
import SearchInput from './search-input';
import TableSkeletonRows from './table-skeleton-rows';

const headings = [
	__( 'Name', 'storesuite' ),
	__( 'Email', 'storesuite' ),
	__( 'Role', 'storesuite' ),
	__( 'Status', 'storesuite' ),
	__( 'Last login', 'storesuite' ),
	__( 'Actions', 'storesuite' ),
];

/**
 * The employees list: search, add, edit, suspend, remove and resend the
 * setup email.
 */
export default function EmployeeList() {
	const [ query, setQuery ] = useState( { search: '', page: 1 } );
	const list = usePagedList( {
		load: fetchEmployees,
		query,
		perPage: config.perPage,
		onPageOutOfRange: ( page ) => setQuery( { ...query, page } ),
		failure: __( 'Employees could not be loaded.', 'storesuite' ),
	} );
	const [ roles, setRoles ] = useState( null );
	const [ rolesError, setRolesError ] = useState( '' );
	const [ notice, setNotice ] = useState( null );
	const [ form, setForm ] = useState( null );
	const [ confirm, setConfirm ] = useState( null );
	const busy = useRef( false );
	const searchRef = useRef( null );
	const focusSearchAfterLoad = useRef( false );

	const canAdd = userCan( 'team', 'create' );
	const canEdit = userCan( 'team', 'edit' );
	const canRemove = userCan( 'team', 'delete' );

	// The role picker is needed only by users who may add or edit.
	useEffect( () => {
		if ( ! canAdd && ! canEdit ) {
			return;
		}
		fetchRoles()
			.then( setRoles )
			.catch( () => {
				setRoles( [] );
				setRolesError(
					__(
						'Roles could not be loaded. Reload the page.',
						'storesuite'
					)
				);
			} );
	}, [ canAdd, canEdit ] );

	useEffect( () => {
		if ( ! list.loading && focusSearchAfterLoad.current ) {
			focusSearchAfterLoad.current = false;
			searchRef.current?.focus();
		}
	}, [ list.loading ] );

	/**
	 * Run a change, report how it went, and reload the list.
	 *
	 * @param {Function} request Sends the change.
	 * @param {string}   success Message when it worked.
	 * @return {Promise<boolean>} Whether it worked.
	 */
	async function run( request, success ) {
		if ( busy.current ) {
			return false;
		}
		busy.current = true;
		setNotice( null );
		try {
			await request();
			setNotice( { status: 'success', message: success } );
			list.reload();
			return true;
		} catch ( failure ) {
			setNotice( {
				status: 'error',
				message:
					failure.message ||
					__( 'Something went wrong. Try again.', 'storesuite' ),
			} );
			return false;
		} finally {
			busy.current = false;
		}
	}

	function setStatus( employee, status ) {
		return run(
			() => updateEmployee( employee.id, { status } ),
			status === 'suspended'
				? sprintf(
						/* translators: %s: employee name. */
						__( '%s is suspended.', 'storesuite' ),
						employee.name
				  )
				: sprintf(
						/* translators: %s: employee name. */
						__( '%s can sign in again.', 'storesuite' ),
						employee.name
				  )
		);
	}

	async function remove( employee ) {
		const removed = await run(
			() => removeEmployee( employee.id ),
			sprintf(
				/* translators: %s: employee name. */
				__( '%s was removed from the team.', 'storesuite' ),
				employee.name
			)
		);
		// The row and its menu are gone; continue from the search box.
		focusSearchAfterLoad.current = removed;
	}

	// Row actions the user may take: View activity comes with Team view, as
	// the list does; Edit, Resend invite, Suspend and Reactivate need Team
	// edit; Remove needs Team delete.
	function rowActions( employee ) {
		const actions = [
			{
				label: __( 'View activity', 'storesuite' ),
				href: addQueryArgs( config.activityUrl, {
					employee: employee.id,
				} ),
			},
		];
		const others = ! employee.is_current_user;
		const canManage = employee.can_manage;

		if ( canEdit && canManage ) {
			actions.push(
				{
					label: __( 'Edit', 'storesuite' ),
					onSelect: () => setForm( { employee } ),
				},
				{
					label: __( 'Resend invite', 'storesuite' ),
					onSelect: () =>
						run(
							() => resendInvite( employee.id ),
							sprintf(
								/* translators: %s: email address. */
								__( 'Setup email sent to %s.', 'storesuite' ),
								employee.email
							)
						),
				}
			);
		}

		if ( canEdit && canManage && others ) {
			actions.push(
				employee.status === 'suspended'
					? {
							label: __( 'Reactivate', 'storesuite' ),
							onSelect: () => setStatus( employee, 'active' ),
					  }
					: {
							label: __( 'Suspend', 'storesuite' ),
							onSelect: () =>
								setConfirm( { kind: 'suspend', employee } ),
					  }
			);
		}

		if ( canRemove && canManage && others ) {
			actions.push( {
				label: __( 'Remove', 'storesuite' ),
				onSelect: () => setConfirm( { kind: 'remove', employee } ),
			} );
		}

		return actions;
	}

	const showRows = list.loaded && ! list.error;
	const empty = showRows && ! list.items.length;
	const searching = query.search.trim() !== '';

	return (
		<section className="storesuite-team">
			<div className="storesuite-table-header-part storesuite-team-toolbar">
				<SearchInput
					ref={ searchRef }
					label={ __( 'Search employees', 'storesuite' ) }
					placeholder={ __(
						'Search by name or email',
						'storesuite'
					) }
					value={ query.search }
					onChange={ ( search ) => setQuery( { search, page: 1 } ) }
				/>
				{ canAdd && (
					<button
						type="button"
						className="my-storesuite-button"
						onClick={ () => setForm( { employee: null } ) }
					>
						<svg
							viewBox="0 0 24 24"
							aria-hidden="true"
							focusable="false"
						>
							<path d="M11 1h2v10h10v2H13v10h-2V13H1v-2h10z" />
						</svg>
						{ __( 'Add employee', 'storesuite' ) }
					</button>
				) }
			</div>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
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
						image="employees"
						title={
							searching
								? __( 'No employees found', 'storesuite' )
								: __( 'No employees yet', 'storesuite' )
						}
						description={
							searching
								? __(
										'Try another name or email address.',
										'storesuite'
								  )
								: __(
										'Add a team member to share the work of running the store.',
										'storesuite'
								  )
						}
					/>
				) : (
					<table className="my-storesuite-tbl storesuite-list-table storesuite-team-employees">
						<thead>
							<tr>
								{ headings.map( ( label, index ) => (
									<th
										key={ label }
										scope="col"
										className={
											index === headings.length - 1
												? 'text-right'
												: undefined
										}
									>
										{ label }
									</th>
								) ) }
							</tr>
						</thead>
						<tbody>
							{ ! list.loaded && (
								<TableSkeletonRows
									headings={ headings }
									count={ 3 }
								/>
							) }
							{ showRows &&
								list.items.map( ( employee ) => (
									<tr
										key={ employee.id }
										className="storesuite-list-row"
									>
										<td data-title={ headings[ 0 ] }>
											{ employee.name }
											{ employee.is_current_user && (
												<span className="storesuite-team-you">
													{ __(
														'(you)',
														'storesuite'
													) }
												</span>
											) }
										</td>
										<td data-title={ headings[ 1 ] }>
											{ employee.email }
										</td>
										<td data-title={ headings[ 2 ] }>
											{ employee.role_label }
										</td>
										<td data-title={ headings[ 3 ] }>
											{ employee.status ===
											'suspended' ? (
												<span className="storesuite-badge storesuite-badge-danger">
													{ __(
														'Suspended',
														'storesuite'
													) }
												</span>
											) : (
												<span className="storesuite-badge storesuite-badge-success">
													{ __(
														'Active',
														'storesuite'
													) }
												</span>
											) }
										</td>
										<td data-title={ headings[ 4 ] }>
											{ employee.last_login_display || (
												<>
													<span aria-hidden="true">
														—
													</span>
													<span className="screen-reader-text">
														{ __(
															'Never',
															'storesuite'
														) }
													</span>
												</>
											) }
										</td>
										<td
											className="text-right"
											data-title={ headings[ 5 ] }
										>
											<RowActions
												label={ employee.name }
												actions={ rowActions(
													employee
												) }
											/>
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
					page={ query.page }
					perPage={ config.perPage }
					total={ list.total }
					onChange={ ( page ) => setQuery( { ...query, page } ) }
					label={ __( 'Employee pages', 'storesuite' ) }
					summary={
						! list.loading &&
						sprintf(
							/* translators: %d: number of employees. */
							_n(
								'%d employee',
								'%d employees',
								list.total,
								'storesuite'
							),
							list.total
						)
					}
				/>
			) }
			{ form && (
				<EmployeeForm
					employee={ form.employee }
					roles={ roles }
					rolesError={ rolesError }
					onCancel={ () => setForm( null ) }
					onSave={ ( saved, created ) => {
						setForm( null );
						rememberTeamMember( saved );
						setNotice( {
							status: 'success',
							message: created
								? sprintf(
										/* translators: %s: email address. */
										__(
											'Employee added. A setup email is on its way to %s.',
											'storesuite'
										),
										saved.email
								  )
								: sprintf(
										/* translators: %s: employee name. */
										__( '%s was updated.', 'storesuite' ),
										saved.name
								  ),
						} );
						if ( created ) {
							setQuery( { search: '', page: 1 } );
						}
						list.reload();
					} }
				/>
			) }
			{ confirm?.kind === 'suspend' && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: employee name. */
						__( 'Suspend %s?', 'storesuite' ),
						confirm.employee.name
					) }
					message={ __(
						'They can’t sign in to the dashboard until you reactivate them.',
						'storesuite'
					) }
					confirmLabel={ __( 'Suspend', 'storesuite' ) }
					onCancel={ () => setConfirm( null ) }
					onConfirm={ () => {
						setConfirm( null );
						setStatus( confirm.employee, 'suspended' );
					} }
				/>
			) }
			{ confirm?.kind === 'remove' && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: employee name. */
						__( 'Remove %s from the team?', 'storesuite' ),
						confirm.employee.name
					) }
					message={ __(
						'Their WordPress account stays, but they lose their staff role and dashboard access.',
						'storesuite'
					) }
					confirmLabel={ __( 'Remove', 'storesuite' ) }
					onCancel={ () => setConfirm( null ) }
					onConfirm={ () => {
						setConfirm( null );
						remove( confirm.employee );
					} }
				/>
			) }
		</section>
	);
}
