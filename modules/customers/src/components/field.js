import { useId } from '@wordpress/element';

export default function Field( {
	label,
	value,
	onChange,
	as: Control = 'input',
	children,
	...props
} ) {
	const id = useId();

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
			<Control
				{ ...props }
				id={ id }
				className="storesuite-form-control"
				value={ value }
				onChange={ ( event ) => onChange( event.target.value ) }
			>
				{ children }
			</Control>
		</div>
	);
}
