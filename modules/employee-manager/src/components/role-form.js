import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { createRole, updateRole } from '../api';
import config from '../config';
import { actionLabel, canGrant, COLUMNS, EXTRA } from '../permissions';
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
 * Add a custom role, or edit one, in the card below the roles table: a name
 * and a grid of areas and actions.
 *
 * @param {Object}   props
 * @param {Object}   props.role     Custom role to edit; omit to add one.
 * @param {Function} props.onSave   Called with the saved role.
 * @param {Function} props.onCancel Leaves edit mode.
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
	const noteId = useId();
	const restricted = config.areas.some( ( area ) =>
		area.actions.some( ( action ) => ! canGrant( area.key, action ) )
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

	/**
	 * Whether a cell can't be changed: the user doesn't hold that permission,
	 * or it is View while the row holds an action the user can't take away
	 * (every action needs View).
	 *
	 * @param {Object} area   Registry area.
	 * @param {string} action Action key.
	 * @return {boolean} Whether the cell is locked.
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
			onSave( saved, ! role );
		} catch ( failure ) {
			setSaving( false );
			setError(
				failure.message ||
					__( 'The role could not be saved.', 'storesuite' )
			);
		}
	}

	function checkbox( area, action, withLabel ) {
		const name = actionLabel( area.key, action );
		const id = `${ noteId }-${ area.key }-${ action }`;
		return (
			<span key={ action } className="storesuite-team-grid-check">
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
				<label
					htmlFor={ id }
					aria-hidden="true"
					className={
						withLabel ? undefined : 'storesuite-team-grid-name'
					}
				>
					{ name }
				</label>
			</span>
		);
	}

	function unavailable( action ) {
		return (
			<span className="storesuite-team-grid-na">
				{ action && (
					<span
						aria-hidden="true"
						className="storesuite-team-grid-name"
					>
						{ actionLabel( '', action ) }
					</span>
				) }
				<span aria-hidden="true">—</span>
				<span className="screen-reader-text">
					{ __( 'Not available', 'storesuite' ) }
				</span>
			</span>
		);
	}

	const columnLabels = [
		...COLUMNS.map( ( action ) => actionLabel( '', action ) ),
		__( 'Extra', 'storesuite' ),
	];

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
							className="storesuite-team-permissions"
							aria-describedby={ noteId }
						>
							<legend>
								{ __( 'Permissions', 'storesuite' ) }
							</legend>
							<table className="storesuite-team-grid">
								<thead>
									<tr>
										<th scope="col">
											{ __( 'Area', 'storesuite' ) }
										</th>
										{ columnLabels.map( ( heading ) => (
											<th key={ heading } scope="col">
												{ heading }
											</th>
										) ) }
									</tr>
								</thead>
								<tbody>
									{ config.areas.map( ( area ) => {
										const extra = EXTRA.filter(
											( action ) =>
												area.actions.includes( action )
										);
										return (
											<tr key={ area.key }>
												<th scope="row">
													{ area.label }
												</th>
												{ COLUMNS.map( ( action ) => (
													<td key={ action }>
														{ area.actions.includes(
															action
														)
															? checkbox(
																	area,
																	action,
																	false
															  )
															: unavailable(
																	action
															  ) }
													</td>
												) ) }
												<td className="storesuite-team-grid-extra">
													{ extra.length
														? extra.map(
																( action ) =>
																	checkbox(
																		area,
																		action,
																		true
																	)
														  )
														: unavailable() }
												</td>
											</tr>
										);
									} ) }
								</tbody>
							</table>
							<small
								id={ noteId }
								className="storesuite-form-text"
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
