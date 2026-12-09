import { useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import RowActions from '../../../../src/Components/RowActions';
import { deleteRole } from '../api';
import useRoles from '../hooks/use-roles';
import { summarize, userCan } from '../permissions';
import ConfirmDialog from './confirm-dialog';
import TableSkeletonRows from './table-skeleton-rows';

const headings = [
	__( 'Role', 'storesuite' ),
	__( 'Permissions', 'storesuite' ),
	__( 'Employees', 'storesuite' ),
	__( 'Type', 'storesuite' ),
	__( 'Actions', 'storesuite' ),
];

export default function RoleManager( {
	roleType,
	onFilter,
	editorUrl,
	savedNotice,
} ) {
	const { roles, loading, error, reload } = useRoles();
	const [ notice, setNotice ] = useState(
		savedNotice ? { status: 'success', message: savedNotice } : null
	);
	const [ confirm, setConfirm ] = useState( null );
	const tableRef = useRef( null );
	const visibleRoles = roleType
		? roles.filter(
				( role ) => role.is_custom === ( roleType === 'custom' )
			)
		: roles;

	async function remove( role ) {
		setNotice( null );
		try {
			await deleteRole( role.slug );
			// The row and its menu are gone; continue from the table.
			tableRef.current?.focus();
			setNotice( {
				status: 'success',
				message: sprintf(
					/* translators: %s: role name. */
					__( 'The %s role was deleted.', 'storesuite' ),
					role.label
				),
			} );
			reload();
		} catch ( failure ) {
			setNotice( {
				status: 'error',
				message:
					failure.message ||
					__( 'The role could not be deleted.', 'storesuite' ),
			} );
		}
	}

	// Row actions the user may take on a custom role.
	function roleActions( role ) {
		const actions = [];
		if ( userCan( 'roles', 'edit' ) ) {
			actions.push( {
				label: __( 'Edit', 'storesuite' ),
				href: editorUrl( role.slug ),
			} );
		}
		if ( userCan( 'roles', 'delete' ) ) {
			actions.push( {
				label: __( 'Delete', 'storesuite' ),
				onSelect: () => setConfirm( role ),
			} );
		}
		return actions;
	}

	function noActions( reason ) {
		return (
			<>
				<span aria-hidden="true">—</span>
				<span className="screen-reader-text">{ reason }</span>
			</>
		);
	}

	return (
		<section className="storesuite-team storesuite-team-roles">
			<div className="storesuite-table-header-part storesuite-team-toolbar">
				<select
					className="storesuite-form-control storesuite-team-filter"
					aria-label={ __( 'Filter by role type', 'storesuite' ) }
					value={ roleType }
					onChange={ ( event ) => onFilter( event.target.value ) }
				>
					<option value="">
						{ __( 'All roles', 'storesuite' ) }
					</option>
					<option value="custom">
						{ __( 'Custom', 'storesuite' ) }
					</option>
					<option value="predefined">
						{ __( 'Predefined', 'storesuite' ) }
					</option>
				</select>
				{ userCan( 'roles', 'create' ) && (
					<a
						href={ editorUrl( 'new' ) }
						className="my-storesuite-button storesuite-team-add-role"
					>
						<svg
							viewBox="0 0 24 24"
							aria-hidden="true"
							focusable="false"
						>
							<path d="M11 1h2v10h10v2H13v10h-2V13H1v-2h10z" />
						</svg>
						{ __( 'Add custom role', 'storesuite' ) }
					</a>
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
			{ error && (
				<Notice
					status="error"
					isDismissible={ false }
					actions={ [
						{ label: __( 'Retry', 'storesuite' ), onClick: reload },
					] }
				>
					{ error }
				</Notice>
			) }
			<div
				ref={ tableRef }
				className="storesuite-table-responsive"
				aria-busy={ loading }
				aria-label={ __( 'Staff roles', 'storesuite' ) }
				role="region"
				tabIndex={ -1 }
			>
				<table className="my-storesuite-tbl storesuite-list-table">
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
						{ loading && ! roles.length && (
							<TableSkeletonRows
								headings={ headings }
								count={ 4 }
							/>
						) }
						{ ! loading && ! error && ! visibleRoles.length && (
							<tr>
								<td
									colSpan={ headings.length }
									className="text-center"
								>
									{ __(
										'No roles match this filter.',
										'storesuite'
									) }
								</td>
							</tr>
						) }
						{ visibleRoles.map( ( role ) => (
							<tr
								key={ role.slug }
								className="storesuite-list-row"
							>
								<td data-title={ headings[ 0 ] }>
									{ role.label }
								</td>
								<td data-title={ headings[ 1 ] }>
									{ summarize( role.permissions ) }
								</td>
								<td data-title={ headings[ 2 ] }>
									{ role.members }
								</td>
								<td data-title={ headings[ 3 ] }>
									{ role.is_custom ? (
										<span className="storesuite-badge storesuite-badge-info">
											{ __( 'Custom', 'storesuite' ) }
										</span>
									) : (
										<span className="storesuite-badge">
											{ __( 'Predefined', 'storesuite' ) }
										</span>
									) }
								</td>
								<td
									className="text-right"
									data-title={ headings[ 4 ] }
								>
									{ role.is_custom &&
										roleActions( role ).length > 0 && (
											<RowActions
												label={ role.label }
												actions={ roleActions( role ) }
											/>
										) }
									{ role.is_custom &&
										! roleActions( role ).length &&
										noActions(
											__(
												'You can’t change roles',
												'storesuite'
											)
										) }
									{ ! role.is_custom &&
										noActions(
											__(
												'Predefined roles can’t be changed',
												'storesuite'
											)
										) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
			{ confirm && confirm.members > 0 && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: role name. */
						__( 'The %s role is in use', 'storesuite' ),
						confirm.label
					) }
					message={ sprintf(
						/* translators: %d: number of employees with the role. */
						_n(
							'%d employee has this role. Give them another role before you delete it.',
							'%d employees have this role. Give them another role before you delete it.',
							confirm.members,
							'storesuite'
						),
						confirm.members
					) }
					onCancel={ () => setConfirm( null ) }
				/>
			) }
			{ confirm && ! confirm.members && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: role name. */
						__( 'Delete the %s role?', 'storesuite' ),
						confirm.label
					) }
					message={ __( 'This can’t be undone.', 'storesuite' ) }
					confirmLabel={ __( 'Delete role', 'storesuite' ) }
					onCancel={ () => setConfirm( null ) }
					onConfirm={ () => {
						setConfirm( null );
						remove( confirm );
					} }
				/>
			) }
		</section>
	);
}
