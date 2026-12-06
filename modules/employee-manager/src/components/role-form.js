import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { createRole, updateRole } from '../api';
import config from '../config';
import { actionLabel, canGrant } from '../permissions';
import Field from './field';

/**
 * A role's permissions as area key => Set of actions.
 *
 * @param {Object<string,string[]>} permissions Area => actions.
 * @return {Object<string,Set<string>>} Working copy.
 */
function toSets( permissions ) {
	return Object.fromEntries(
		config.areas.map( ( area ) => [
			area.key,
			new Set( permissions?.[ area.key ] || [] ),
		] )
	);
}

/**
 * The permissions map the REST API takes, in registry order, leaving out
 * areas with nothing ticked.
 *
 * @param {Object<string,Set<string>>} sets Working copy.
 * @return {Object<string,string[]>} Area => actions.
 */
function toMap( sets ) {
	const map = {};
	config.areas.forEach( ( area ) => {
		const held = area.actions.filter( ( action ) =>
			sets[ area.key ].has( action )
		);
		if ( held.length ) {
			map[ area.key ] = held;
		}
	} );
	return map;
}

/**
 * Add or edit a custom role using a name and permissions grouped by area.
 *
 * @param {Object}                                   props
 * @param {Object}                                   props.role     Custom role to edit; omit to add one.
 * @param {(role: Object, created: boolean) => void} props.onSave   Called with the saved role.
 * @param {() => void}                               props.onCancel Returns to the roles list.
 */
export default function RoleForm( { role, onSave, onCancel } ) {
	const [ label, setLabel ] = useState( role?.label || '' );
	const [ permissions, setPermissions ] = useState( () =>
		toSets( role?.permissions )
	);
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const labelRef = useRef( null );
	const errorRef = useRef( null );
	const mounted = useRef( false );
	const permissionsId = useId();
	const noteId = `${ permissionsId }-note`;
	const restricted = config.areas.some( ( area ) =>
		area.actions.some( ( action ) => ! canGrant( area.key, action ) )
	);

	useEffect( () => {
		mounted.current = true;
		return () => {
			mounted.current = false;
		};
	}, [] );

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

	/**
	 * View stays locked when the role holds an action the user cannot remove.
	 * Every other permission is editable only if the user holds it.
	 *
	 * @param {Object} area   Registry area.
	 * @param {string} action Action key.
	 * @return {boolean} Whether the permission is locked.
	 */
	function locked( area, action ) {
		if ( ! canGrant( area.key, action ) ) {
			return true;
		}
		return (
			action === 'view' &&
			area.actions.some(
				( other ) =>
					other !== 'view' &&
					permissions[ area.key ].has( other ) &&
					! canGrant( area.key, other )
			)
		);
	}

	// Any action ticks View; unticking View clears what can be cleared.
	function toggle( area, action ) {
		const held = new Set( permissions[ area.key ] );
		if ( held.has( action ) ) {
			if ( action === 'view' ) {
				area.actions
					.filter( ( other ) => canGrant( area.key, other ) )
					.forEach( ( other ) => held.delete( other ) );
			} else {
				held.delete( action );
			}
		} else {
			held.add( action );
			held.add( 'view' );
		}
		setPermissions( { ...permissions, [ area.key ]: held } );
	}

	async function submit( event ) {
		event.preventDefault();
		if ( saving ) {
			return;
		}

		const data = { label, permissions: toMap( permissions ) };
		setSaving( true );
		setError( '' );
		try {
			const saved = role
				? await updateRole( role.slug, data )
				: await createRole( data );
			setSaving( false );
			if ( mounted.current ) {
				onSave( saved, ! role );
			}
		} catch ( failure ) {
			setSaving( false );
			setError(
				failure.message ||
					__( 'The role could not be saved.', 'storesuite' )
			);
		}
	}

	function checkbox( area, action ) {
		const name = actionLabel( area.key, action );
		const id = `${ permissionsId }-${ area.key }-${ action }`;
		return (
			<label
				key={ action }
				htmlFor={ id }
				className="storesuite-team-permission-option"
			>
				<span className="my-storesuite-checkbox">
					<input
						type="checkbox"
						id={ id }
						className="my-storesuite-checkbox-input"
						aria-label={ sprintf(
							/* translators: 1: area name, 2: action name. */
							__( '%1$s: %2$s', 'storesuite' ),
							area.label,
							name
						) }
						checked={ permissions[ area.key ].has( action ) }
						disabled={ locked( area, action ) }
						onChange={ () => toggle( area, action ) }
					/>
					<span
						className="my-storesuite-checkbox-back"
						aria-hidden="true"
					/>
					<span className="my-storesuite-tick" aria-hidden="true">
						<svg
							width="16"
							height="16"
							viewBox="0 0 16 16"
							fill="currentColor"
							focusable="false"
						>
							<path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z" />
						</svg>
					</span>
				</span>
				{ name }
			</label>
		);
	}

	return (
		<form className="storesuite-team-role-form" onSubmit={ submit }>
			<fieldset
				disabled={ saving }
				className="storesuite-team-role-fields"
			>
				<div className="storesuite-card storesuite-card-with-header storesuite-team-role-details">
					<div className="storesuite-card-title storesuite-team-role-header">
						<h3>
							{ role
								? sprintf(
										/* translators: %s: role name. */
										__( 'Edit %s', 'storesuite' ),
										role.label
									)
								: __( 'Add custom role', 'storesuite' ) }
						</h3>
						<button
							type="button"
							className="my-storesuite-button my-storesuite-button-light"
							onClick={ onCancel }
						>
							{ __( 'Back to roles', 'storesuite' ) }
						</button>
					</div>
					<div className="storesuite-card-content">
						{ error && (
							<div tabIndex={ -1 } ref={ errorRef }>
								<Notice status="error" isDismissible={ false }>
									{ error }
								</Notice>
							</div>
						) }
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
					</div>
				</div>
				<div
					role="group"
					aria-labelledby={ permissionsId }
					aria-describedby={ noteId }
				>
					<h3
						id={ permissionsId }
						className="storesuite-team-permissions-title"
					>
						{ __( 'Permissions', 'storesuite' ) }
					</h3>
					<p
						id={ noteId }
						className="storesuite-team-permissions-note"
					>
						{ __(
							'Add, Edit, Delete, Moderate, Reply, Refund and Export include View. Every role can sign in to the dashboard.',
							'storesuite'
						) }
						{ restricted &&
							' ' +
								__(
									'You can only give permissions you have yourself.',
									'storesuite'
								) }
					</p>
					<div className="storesuite-team-permission-cards">
						{ config.areas.map( ( area ) => {
							const areaId = `${ permissionsId }-${ area.key }`;
							return (
								<div
									key={ area.key }
									className="storesuite-team-permission-card"
									role="group"
									aria-labelledby={ areaId }
								>
									<h4 id={ areaId }>{ area.label }</h4>
									<div className="storesuite-team-permission-options">
										{ area.actions.map( ( action ) =>
											checkbox( area, action )
										) }
									</div>
								</div>
							);
						} ) }
					</div>
				</div>
			</fieldset>
			<div className="storesuite-team-form-actions">
				<button
					type="button"
					className="my-storesuite-button my-storesuite-button-light"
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
						( role
							? __( 'Save changes', 'storesuite' )
							: __( 'Add role', 'storesuite' ) ) }
				</button>
			</div>
		</form>
	);
}
