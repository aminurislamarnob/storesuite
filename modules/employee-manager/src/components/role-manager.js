import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { deleteRole, fetchRoles } from '../api';
import { summarize, userCan } from '../permissions';
import ConfirmDialog from './confirm-dialog';
import RoleForm from './role-form';
import RowActions from './row-actions';
import TableSkeletonRows from './table-skeleton-rows';

const headings = [
	__( 'Role', 'storesuite' ),
	__( 'Permissions', 'storesuite' ),
	__( 'Employees', 'storesuite' ),
	__( 'Type', 'storesuite' ),
	__( 'Actions', 'storesuite' ),
];

/**
 * The staff roles table and the custom role form.
 */
export default function RoleManager() {
	const [ roles, setRoles ] = useState( [] );
	const [ loading, setLoading ] = useState( true );
	const [ loadError, setLoadError ] = useState( '' );
	const [ version, setVersion ] = useState( 0 );
	const [ notice, setNotice ] = useState( null );
	const [ editing, setEditing ] = useState( null );
	const [ formKey, setFormKey ] = useState( 0 );
	const [ confirm, setConfirm ] = useState( null );
	const tableRef = useRef( null );

	useEffect( () => {
		let active = true;
		setLoading( true );
		setLoadError( '' );
		fetchRoles()
			.then( ( items ) => active && setRoles( items ) )
			.catch(
				( failure ) =>
					active &&
					setLoadError(
						failure.message ||
							__( 'Roles could not be loaded.', 'storesuite' )
					)
			)
			.finally( () => active && setLoading( false ) );
		return () => {
			active = false;
		};
	}, [ version ] );

	const reload = () => setVersion( ( value ) => value + 1 );

	function closeForm() {
		setEditing( null );
		setFormKey( ( value ) => value + 1 );
	}

	async function remove( role ) {
		setNotice( null );
		try {
			await deleteRole( role.slug );
			if ( editing?.slug === role.slug ) {
				closeForm();
			}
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
				onSelect: () => setEditing( role ),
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

	const showForm = editing
		? userCan( 'roles', 'edit' )
		: userCan( 'roles', 'create' );

	return (
		<section className="storesuite-team storesuite-team-roles">
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }
			{ loadError && (
				<Notice
					status="error"
					isDismissible={ false }
					actions={ [
						{ label: __( 'Retry', 'storesuite' ), onClick: reload },
					] }
				>
					{ loadError }
				</Notice>
			) }
			<div className="storesuite-team-roles-layout">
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
							{ roles.length > 0 &&
								roles.map( ( role ) => (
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
													{ __(
														'Custom',
														'storesuite'
													) }
												</span>
											) : (
												<span className="storesuite-badge">
													{ __(
														'Predefined',
														'storesuite'
													) }
												</span>
											) }
										</td>
										<td
											className="text-right"
											data-title={ headings[ 4 ] }
										>
											{ role.is_custom &&
												roleActions( role ).length >
													0 && (
													<RowActions
														label={ role.label }
														actions={ roleActions(
															role
														) }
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
				{ showForm && (
					<RoleForm
						key={ editing ? editing.slug : `new-${ formKey }` }
						role={ editing }
						onCancel={ closeForm }
						onSave={ ( saved, created ) => {
							closeForm();
							setNotice( {
								status: 'success',
								message: created
									? sprintf(
											/* translators: %s: role name. */
											__(
												'The %s role was added.',
												'storesuite'
											),
											saved.label
									  )
									: sprintf(
											/* translators: %s: role name. */
											__(
												'The %s role was updated.',
												'storesuite'
											),
											saved.label
									  ),
							} );
							reload();
						} }
					/>
				) }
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
