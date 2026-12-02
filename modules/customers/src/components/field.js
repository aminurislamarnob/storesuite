import { useId, useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

export default function Field( {
	label,
	value,
	onChange,
	as: Control = 'input',
	children,
	...props
} ) {
	const id = useId();
	const controlRef = useRef( null );
	const changeRef = useRef( onChange );
	const selectRef = useRef( null );

	useLayoutEffect( () => {
		changeRef.current = onChange;
	}, [ onChange ] );

	useLayoutEffect( () => {
		const control = controlRef.current;
		const $ = window.jQuery;
		if ( Control !== 'select' || typeof $?.fn.selectWoo !== 'function' ) {
			return undefined;
		}

		const dialog = control.closest( 'dialog' );
		const dropdownLayer = dialog.querySelector(
			'.storesuite-crm-select-layer'
		);
		const $select = $( control ).selectWoo( {
			dropdownParent: $( dropdownLayer ),
			label,
			minimumResultsForSearch: 0,
			width: '100%',
		} );
		selectRef.current = $select;
		$select.on( 'change.storesuiteCustomer', () => {
			changeRef.current( control.value );
		} );
		$select.on( 'select2:open.storesuiteCustomer', () => {
			// SelectWoo computes the vertical offset in document coordinates.
			dropdownLayer.style.setProperty(
				'--storesuite-crm-dropdown-scroll',
				`${ window.scrollY }px`
			);
			const search = dialog.querySelector(
				'.select2-search--dropdown input'
			);
			search?.setAttribute(
				'aria-label',
				__( 'Search options', 'storesuite' )
			);

			// Let SelectWoo finish focusing its selected result before moving focus to search.
			setTimeout( () => {
				if ( search?.isConnected ) {
					search.focus( { preventScroll: true } );
				}
			}, 20 );
		} );

		return () => {
			$select.off( '.storesuiteCustomer' ).selectWoo( 'destroy' );
			selectRef.current = null;
		};
	}, [ Control, label ] );

	useLayoutEffect( () => {
		selectRef.current?.trigger( 'change.select2' );
	}, [ value ] );

	const control = (
		<Control
			{ ...props }
			ref={ controlRef }
			id={ id }
			className="storesuite-form-control"
			value={ value }
			onChange={ ( event ) => onChange( event.target.value ) }
		>
			{ children }
		</Control>
	);

	return (
		<div className="storesuite-form-group">
			<div className="storesuite-crm-field-label">
				<label htmlFor={ id }>{ label }</label>
				{ props.required && (
					<span className="req" aria-hidden="true">
						*
					</span>
				) }
			</div>
			{ Control === 'select' ? (
				<div className="storesuite-crm-select">{ control }</div>
			) : (
				control
			) }
		</div>
	);
}
