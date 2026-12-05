import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { createRole, updateRole } from '../api';
import config from '../config';
import Field from './field';

const DASHBOARD = 'access_dashboard';

/**
 * Add a custom role, or edit one, in the card beside the roles table.
 *
 * @param {Object}   props
 * @param {Object}   props.role     Custom role to edit; omit to add one.
 * @param {Function} props.onSave   Called with the saved role.
 * @param {Function} props.onCancel Leaves edit mode.
 */
export default function RoleForm( { role, onSave, onCancel } ) {
	const [ label, setLabel ] = useState( role?.label || '' );
	const [ areas, setAreas ] = useState(
		() => new Set( [ DASHBOARD, ...( role?.areas || [] ) ] )
	);
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const labelRef = useRef( null );
	const errorRef = useRef( null );
	const noteId = useId();
	const grantable = new Set( config.grantable );
	const restricted = config.areas.some(
		( area ) => area.key !== DASHBOARD && ! grantable.has( area.key )
	);

	// Opening a role for editing puts the cursor in its name.
	useEffect( () => {
		if ( role ) {
			labelRef.current.focus();
		}
	}, [ role ] );

	useEffect( () => {
		if ( error ) {
			errorRef.current?.focus();
		}
	}, [ error ] );

	function toggle( key ) {
		const next = new Set( areas );
		if ( next.has( key ) ) {
			next.delete( key );
		} else {
			next.add( key );
		}
		setAreas( next );
	}

	async function submit( event ) {
		event.preventDefault();
		if ( saving ) {
			return;
		}

		const data = { label, areas: [ ...areas ] };
		setSaving( true );
		setError( '' );
		try {
			const saved = role
				? await updateRole( role.slug, data )
				: await createRole( data );
			setSaving( false );
			onSave( saved, ! role );
		} catch ( failure ) {
			setSaving( false );
			setError(
				failure.message ||
					__( 'The role could not be saved.', 'storesuite' )
			);
		}
	}

	return (
		<div className="storesuite-card storesuite-card-with-header storesuite-team-role-form">
			<h3 className="storesuite-card-title">
				{ role
					? sprintf(
							/* translators: %s: role name. */
							__( 'Edit %s', 'storesuite' ),
							role.label
					  )
					: __( 'Add custom role', 'storesuite' ) }
			</h3>
			<div className="storesuite-card-content">
				<form onSubmit={ submit }>
					{ error && (
						<div tabIndex={ -1 } ref={ errorRef }>
							<Notice status="error" isDismissible={ false }>
								{ error }
							</Notice>
						</div>
					) }
					<fieldset disabled={ saving }>
						<Field
							label={ __( 'Role name', 'storesuite' ) }
							required
						>
							{ ( props ) => (
								<input
									{ ...props }
									ref={ labelRef }
									name="label"
									className="storesuite-form-control"
									autoComplete="off"
									maxLength={ 100 }
									value={ label }
									onChange={ ( event ) =>
										setLabel( event.target.value )
									}
								/>
							) }
						</Field>
						<fieldset
							className="storesuite-team-areas"
							aria-describedby={ noteId }
						>
							<legend>
								{ __( 'Permissions', 'storesuite' ) }
							</legend>
							{ config.areas.map( ( area ) => {
								const locked = area.key === DASHBOARD;
								const id = `${ noteId }-${ area.key }`;
								return (
									<div
										key={ area.key }
										className="storesuite-form-group storesuite-form-switch"
									>
										<input
											type="checkbox"
											className="storesuite-form-control"
											id={ id }
											checked={
												locked || areas.has( area.key )
											}
											disabled={
												locked ||
												! grantable.has( area.key )
											}
											onChange={ () =>
												toggle( area.key )
											}
										/>
										<label htmlFor={ id }>
											{ area.label }
										</label>
									</div>
								);
							} ) }
							<small
								id={ noteId }
								className="storesuite-form-text"
							>
								{ __(
									'Dashboard access is always on, so the role can sign in.',
									'storesuite'
								) }
								{ restricted &&
									' ' +
										__(
											'You can only give permissions you have yourself.',
											'storesuite'
										) }
							</small>
						</fieldset>
					</fieldset>
					<div className="storesuite-team-form-actions">
						{ role && (
							<button
								type="button"
								className="my-storesuite-button my-storesuite-button-light"
								onClick={ onCancel }
								disabled={ saving }
							>
								{ __( 'Cancel', 'storesuite' ) }
							</button>
						) }
						<button
							type="submit"
							className="my-storesuite-button"
							disabled={ saving }
						>
							{ saving && __( 'Saving…', 'storesuite' ) }
							{ ! saving &&
								( role
									? __( 'Save changes', 'storesuite' )
									: __( 'Add role', 'storesuite' ) ) }
						</button>
					</div>
				</form>
			</div>
		</div>
	);
}
