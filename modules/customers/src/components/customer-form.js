import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { createCustomer, updateCustomer } from '../api';
import config from '../config';
import Field from './field';

const fields = [
	[ 'first_name', __( 'First name', 'storesuite' ) ],
	[ 'last_name', __( 'Last name', 'storesuite' ) ],
	[ 'company', __( 'Company', 'storesuite' ) ],
	[ 'address_1', __( 'Street address', 'storesuite' ) ],
	[ 'address_2', __( 'Apartment or suite', 'storesuite' ) ],
	[ 'city', __( 'City', 'storesuite' ) ],
	[ 'country', __( 'Country / Region', 'storesuite' ) ],
	[ 'state', __( 'State or region', 'storesuite' ) ],
	[ 'postcode', __( 'Postal code', 'storesuite' ) ],
	[ 'phone', __( 'Phone', 'storesuite' ), 'tel' ],
];

function Options( { values } ) {
	return (
		<>
			<option value="">{ __( 'Select…', 'storesuite' ) }</option>
			{ Object.entries( values ).map( ( [ value, label ] ) => (
				<option key={ value } value={ value }>
					{ label }
				</option>
			) ) }
		</>
	);
}

function AddressFields( { type, address, onChange, disabled } ) {
	const labels =
		type === 'billing'
			? [
					...fields,
					[ 'email', __( 'Billing email', 'storesuite' ), 'email' ],
			  ]
			: fields;
	const states = config.states[ address.country ] || {};
	return (
		<fieldset>
			<legend>
				{ type === 'billing'
					? __( 'Billing address', 'storesuite' )
					: __( 'Shipping address', 'storesuite' ) }
			</legend>
			<div className="storesuite-crm-form-grid">
				{ labels.map( ( [ key, label, inputType ] ) => {
					const value = address[ key ] || '';
					if ( key === 'country' ) {
						return (
							<Field
								key={ key }
								as="select"
								disabled={ disabled }
								label={ label }
								value={ value }
								onChange={ ( country ) =>
									onChange( {
										...address,
										country,
										state: '',
									} )
								}
							>
								<Options values={ config.countries } />
							</Field>
						);
					}
					if ( key === 'state' && Object.keys( states ).length ) {
						return (
							<Field
								key={ `${ key }-${ address.country }` }
								as="select"
								disabled={ disabled }
								label={ label }
								value={ value }
								onChange={ ( state ) =>
									onChange( { ...address, state } )
								}
							>
								<Options values={ states } />
							</Field>
						);
					}
					return (
						<Field
							key={ key }
							label={ label }
							value={ value }
							type={ inputType || 'text' }
							onChange={ ( next ) =>
								onChange( { ...address, [ key ]: next } )
							}
						/>
					);
				} ) }
			</div>
		</fieldset>
	);
}

export default function CustomerForm( { customer, onCancel, onSave } ) {
	const [ values, setValues ] = useState( {
		first_name: customer?.first_name || '',
		last_name: customer?.last_name || '',
		email: customer?.email || '',
		...( customer
			? {
					billing: { ...customer.billing },
					shipping: { ...customer.shipping },
			  }
			: { invite: false } ),
	} );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const set = ( key ) => ( value ) =>
		setValues( ( previous ) => ( { ...previous, [ key ]: value } ) );

	async function submit( event ) {
		event.preventDefault();
		if ( saving ) {
			return;
		}

		setSaving( true );
		setError( '' );
		try {
			const result = customer
				? await updateCustomer( customer.id, values )
				: await createCustomer( values );
			onSave( result );
		} catch ( failure ) {
			setError(
				failure.message ||
					__( 'The customer could not be saved.', 'storesuite' )
			);
		} finally {
			setSaving( false );
		}
	}

	const dialogRef = useRef( null );
	const title = customer
		? __( 'Edit customer', 'storesuite' )
		: __( 'Add customer', 'storesuite' );

	const submitLabel = customer
		? __( 'Save changes', 'storesuite' )
		: __( 'Create customer', 'storesuite' );

	useLayoutEffect( () => {
		const dialog = dialogRef.current;
		const opener = dialog.ownerDocument.activeElement;
		dialog.showModal();
		return () => {
			dialog.close();
			if ( opener?.isConnected ) {
				opener.focus();
			}
		};
	}, [] );

	return (
		<dialog
			ref={ dialogRef }
			className={ `storesuite-product-bulk-modal-dialog storesuite-crm-modal${
				customer ? ' storesuite-crm-modal-edit' : ''
			}` }
			aria-labelledby="storesuite-crm-form-title"
			onCancel={ ( event ) => {
				event.preventDefault();
				if ( ! saving ) {
					onCancel();
				}
			} }
		>
			<div className="storesuite-product-bulk-modal-header">
				<h2
					id="storesuite-crm-form-title"
					className="storesuite-product-bulk-modal-title"
				>
					{ title }
				</h2>
				<button
					type="button"
					aria-label={ __( 'Close', 'storesuite' ) }
					className="storesuite-product-bulk-modal-close my-storesuite-button storesuite-button-ghost"
					disabled={ saving }
					onClick={ onCancel }
				>
					<svg
						viewBox="0 0 24 24"
						aria-hidden="true"
						focusable="false"
					>
						<path d="m7 5.6 5 5 5-5L18.4 7l-5 5 5 5L17 18.4l-5-5-5 5L5.6 17l5-5-5-5z" />
					</svg>
				</button>
			</div>
			<form
				className="storesuite-product-bulk-edit-form"
				onSubmit={ submit }
			>
				<div className="storesuite-product-bulk-edit-scroll">
					{ error && (
						<Notice status="error" isDismissible={ false }>
							{ error }
						</Notice>
					) }
					<div>
						<fieldset disabled={ saving }>
							{ customer && (
								<legend>
									{ __( 'Account details', 'storesuite' ) }
								</legend>
							) }
							<div className="storesuite-crm-form-grid storesuite-crm-account-fields">
								<Field
									label={ __( 'First name', 'storesuite' ) }
									value={ values.first_name }
									onChange={ set( 'first_name' ) }
								/>
								<Field
									label={ __( 'Last name', 'storesuite' ) }
									value={ values.last_name }
									onChange={ set( 'last_name' ) }
								/>
								<Field
									label={ __(
										'Account email',
										'storesuite'
									) }
									type="email"
									required
									value={ values.email }
									onChange={ set( 'email' ) }
								/>
							</div>
						</fieldset>
						<fieldset disabled={ saving }>
							{ customer ? (
								<div className="storesuite-crm-address-fields">
									<AddressFields
										type="billing"
										address={ values.billing }
										disabled={ saving }
										onChange={ set( 'billing' ) }
									/>
									<AddressFields
										type="shipping"
										address={ values.shipping }
										disabled={ saving }
										onChange={ set( 'shipping' ) }
									/>
								</div>
							) : (
								<div className="storesuite-crm-invitation">
									<span className="my-storesuite-checkbox">
										<input
											id="storesuite-crm-invite"
											className="my-storesuite-checkbox-input"
											type="checkbox"
											checked={ values.invite }
											onChange={ ( event ) =>
												set( 'invite' )(
													event.target.checked
												)
											}
										/>
										<span
											className="my-storesuite-checkbox-back"
											aria-hidden="true"
										/>
										<span
											className="my-storesuite-tick"
											aria-hidden="true"
										>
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
									<label htmlFor="storesuite-crm-invite">
										{ __(
											'Send account invitation',
											'storesuite'
										) }
									</label>
								</div>
							) }
						</fieldset>
					</div>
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
						{ saving ? __( 'Saving…', 'storesuite' ) : submitLabel }
					</button>
				</div>
			</form>
			{ customer && <div className="storesuite-crm-select-layer" /> }
		</dialog>
	);
}
