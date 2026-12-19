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

function AddressFields( { type, address, onChange, disabled, emailError } ) {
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
							name={ `${ type }_${ key }` }
							error={ key === 'email' ? emailError : undefined }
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
	const readOnlyEmail = Boolean(
		customer && ! customer.can_edit_login_email
	);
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
	const [ error, setError ] = useState( null );
	const errorSummary = useRef( null );
	const formRef = useRef( null );
	const titleRef = useRef( null );
	const set = ( key ) => ( value ) =>
		setValues( ( previous ) => ( { ...previous, [ key ]: value } ) );

	function validateEmail( event ) {
		const field = event.target;
		if ( field.type !== 'email' ) {
			return;
		}

		event.preventDefault();
		if (
			field !==
			formRef.current.querySelector( 'input[type="email"]:invalid' )
		) {
			return;
		}
		setError( {
			field: field.name,
			message: field.validity.valueMissing
				? __( 'Enter an account email address.', 'storesuite' )
				: __( 'Enter a valid email address.', 'storesuite' ),
		} );
	}

	useLayoutEffect( () => {
		if ( error ) {
			const target = error.field
				? formRef.current.elements.namedItem( error.field )
				: errorSummary.current;
			target?.focus();
		}
	}, [ error ] );

	async function submit( event ) {
		event.preventDefault();
		if ( saving ) {
			return;
		}

		setSaving( true );
		setError( null );
		try {
			const result = customer
				? await updateCustomer( customer.id, values )
				: await createCustomer( values );
			onSave( result );
		} catch ( failure ) {
			const field = {
				storesuite_customer_email_exists: 'email',
				storesuite_invalid_billing_email: 'billing_email',
			}[ failure.code ];
			setError( {
				field,
				message:
					failure.message ||
					__( 'The customer could not be saved.', 'storesuite' ),
			} );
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
		const { body, documentElement } = dialog.ownerDocument;
		body.classList.add( 'storesuite-crm-modal-open' );
		documentElement.classList.add( 'storesuite-crm-modal-open' );
		dialog.showModal();
		titleRef.current.focus( { preventScroll: true } );
		return () => {
			dialog.close();
			body.classList.remove( 'storesuite-crm-modal-open' );
			documentElement.classList.remove( 'storesuite-crm-modal-open' );
			if ( opener?.isConnected ) {
				opener.focus( { preventScroll: true } );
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
					ref={ titleRef }
					tabIndex={ -1 }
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
			<span className="screen-reader-text" role="status">
				{ saving && __( 'Saving customer…', 'storesuite' ) }
			</span>
			<form
				ref={ formRef }
				className="storesuite-product-bulk-edit-form"
				onInvalid={ validateEmail }
				onSubmit={ submit }
			>
				<div className="storesuite-product-bulk-edit-scroll">
					{ error && ! error.field && (
						<div tabIndex={ -1 } ref={ errorSummary }>
							<Notice status="error" isDismissible={ false }>
								{ error.message }
							</Notice>
						</div>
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
									name="email"
									readOnly={ readOnlyEmail }
									required={ ! readOnlyEmail }
									error={
										error?.field === 'email'
											? error.message
											: undefined
									}
									value={ values.email }
									onChange={ ( email ) => {
										if ( error?.field === 'email' ) {
											setError( null );
										}
										set( 'email' )( email );
									} }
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
										emailError={
											error?.field === 'billing_email'
												? error.message
												: undefined
										}
										onChange={ ( billing ) => {
											if (
												error?.field ===
													'billing_email' &&
												billing.email !==
													values.billing.email
											) {
												setError( null );
											}
											set( 'billing' )( billing );
										} }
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
