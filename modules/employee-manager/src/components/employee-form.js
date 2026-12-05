import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { createEmployee, updateEmployee } from '../api';
import config from '../config';
import Dialog from './dialog';
import Field from './field';

/**
 * The form field each server error code belongs to.
 */
const errorFields = {
	storesuite_invalid_email: 'email',
	storesuite_email_exists: 'email',
	storesuite_invalid_role: 'role',
	storesuite_cannot_grant: 'role',
};

/**
 * The field a failed request points at, if any.
 *
 * @param {Object} failure apiFetch rejection.
 * @return {string|undefined} Field name.
 */
function fieldFor( failure ) {
	if ( failure.code === 'rest_invalid_param' && failure.data?.params ) {
		return Object.keys( failure.data.params )[ 0 ];
	}
	return errorFields[ failure.code ];
}

/**
 * Add an employee, or edit one's name and role, in a dialog.
 *
 * @param {Object}   props
 * @param {Object}   props.employee   Employee to edit; omit to add one.
 * @param {Array}    props.roles      Staff roles, or null while they load.
 * @param {string}   props.rolesError Why the roles did not load.
 * @param {Function} props.onCancel   Called when the dialog closes unsaved.
 * @param {Function} props.onSave     Called with the saved employee.
 */
export default function EmployeeForm( {
	employee,
	roles,
	rolesError,
	onCancel,
	onSave,
} ) {
	const editing = Boolean( employee );
	const ownAccount = Boolean( employee?.is_current_user );
	const [ values, setValues ] = useState( {
		first_name: employee?.first_name || '',
		last_name: employee?.last_name || '',
		email: '',
		role: employee?.role || '',
	} );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( null );
	const formRef = useRef( null );
	const summaryRef = useRef( null );

	// Offer the roles this user may hand out, plus the employee's own role.
	const grantable = new Set( [ ...config.grantable, 'access_dashboard' ] );
	const options = ( roles || [] ).filter(
		( role ) =>
			role.slug === employee?.role ||
			role.areas.every( ( area ) => grantable.has( area ) )
	);

	useEffect( () => {
		if ( ! error ) {
			return;
		}
		const target = error.field
			? formRef.current?.elements.namedItem( error.field )
			: summaryRef.current;
		target?.focus();
	}, [ error ] );

	const set = ( key ) => ( event ) => {
		if ( error?.field === key ) {
			setError( null );
		}
		setValues( { ...values, [ key ]: event.target.value } );
	};

	async function submit( event ) {
		event.preventDefault();
		if ( saving ) {
			return;
		}

		const data = {
			first_name: values.first_name,
			last_name: values.last_name,
		};
		if ( ! ownAccount ) {
			data.role = values.role;
		}

		setSaving( true );
		setError( null );
		try {
			const saved = editing
				? await updateEmployee( employee.id, data )
				: await createEmployee( { ...data, email: values.email } );
			onSave( saved, ! editing );
		} catch ( failure ) {
			setSaving( false );
			setError( {
				field: fieldFor( failure ),
				message:
					failure.message ||
					__( 'The employee could not be saved.', 'storesuite' ),
			} );
		}
	}

	const fieldError = ( key ) =>
		error?.field === key ? error.message : undefined;

	return (
		<Dialog
			title={
				editing
					? sprintf(
							/* translators: %s: employee name. */
							__( 'Edit %s', 'storesuite' ),
							employee.name
					  )
					: __( 'Add employee', 'storesuite' )
			}
			busy={ saving }
			onClose={ onCancel }
			className="storesuite-team-employee-dialog"
		>
			<span className="screen-reader-text" role="status">
				{ saving && __( 'Saving employee…', 'storesuite' ) }
			</span>
			<form
				ref={ formRef }
				className="storesuite-product-bulk-edit-form"
				onSubmit={ submit }
			>
				<div className="storesuite-product-bulk-edit-scroll">
					{ error && ! error.field && (
						<div tabIndex={ -1 } ref={ summaryRef }>
							<Notice status="error" isDismissible={ false }>
								{ error.message }
							</Notice>
						</div>
					) }
					<fieldset disabled={ saving }>
						<div className="storesuite-team-form-grid">
							<Field label={ __( 'First name', 'storesuite' ) }>
								{ ( props ) => (
									<input
										{ ...props }
										name="first_name"
										className="storesuite-form-control"
										autoComplete="off"
										value={ values.first_name }
										onChange={ set( 'first_name' ) }
									/>
								) }
							</Field>
							<Field label={ __( 'Last name', 'storesuite' ) }>
								{ ( props ) => (
									<input
										{ ...props }
										name="last_name"
										className="storesuite-form-control"
										autoComplete="off"
										value={ values.last_name }
										onChange={ set( 'last_name' ) }
									/>
								) }
							</Field>
						</div>
						{ ! editing && (
							<Field
								label={ __( 'Email', 'storesuite' ) }
								required
								help={ __(
									'We’ll email a link to set a password.',
									'storesuite'
								) }
								error={ fieldError( 'email' ) }
							>
								{ ( props ) => (
									<input
										{ ...props }
										name="email"
										type="email"
										className="storesuite-form-control"
										autoComplete="off"
										value={ values.email }
										onChange={ set( 'email' ) }
									/>
								) }
							</Field>
						) }
						<Field
							label={ __( 'Role', 'storesuite' ) }
							required={ ! ownAccount }
							help={
								ownAccount
									? __(
											'You can’t change your own role.',
											'storesuite'
									  )
									: rolesError
							}
							error={ fieldError( 'role' ) }
						>
							{ ( props ) => (
								<select
									{ ...props }
									name="role"
									className="storesuite-form-control"
									disabled={ ownAccount || ! roles }
									value={ values.role }
									onChange={ set( 'role' ) }
								>
									<option value="">
										{ roles
											? __(
													'Choose a role…',
													'storesuite'
											  )
											: __(
													'Loading roles…',
													'storesuite'
											  ) }
									</option>
									{ options.map( ( role ) => (
										<option
											key={ role.slug }
											value={ role.slug }
										>
											{ role.label }
										</option>
									) ) }
								</select>
							) }
						</Field>
					</fieldset>
				</div>
				<div className="storesuite-product-bulk-modal-footer">
					<button
						type="button"
						className="my-storesuite-button storesuite-button-neutral-panel"
						onClick={ onCancel }
						disabled={ saving }
					>
						{ __( 'Cancel', 'storesuite' ) }
					</button>
					<button
						type="submit"
						className="my-storesuite-button"
						disabled={ saving }
					>
						{ saving && __( 'Saving…', 'storesuite' ) }
						{ ! saving &&
							( editing
								? __( 'Save changes', 'storesuite' )
								: __( 'Add employee', 'storesuite' ) ) }
					</button>
				</div>
			</form>
		</Dialog>
	);
}
