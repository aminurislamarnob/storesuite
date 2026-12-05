import { useId } from '@wordpress/element';

/**
 * A labelled form field. `children` renders the control from the props that
 * tie it to its label, help text and error.
 *
 * @param {Object}   props
 * @param {string}   props.label    Visible label.
 * @param {boolean}  props.required Marks the field required.
 * @param {string}   props.help     Help text under the control.
 * @param {string}   props.error    Error message under the control.
 * @param {Function} props.children `( controlProps ) => element`.
 */
export default function Field( { label, required, help, error, children } ) {
	const id = useId();
	const helpId = help ? `${ id }-help` : undefined;
	const errorId = error ? `${ id }-error` : undefined;

	return (
		<div className="storesuite-form-group">
			<label htmlFor={ id }>
				{ label }
				{ required && (
					<span className="req" aria-hidden="true">
						{ ' *' }
					</span>
				) }
			</label>
			{ children( {
				id,
				required,
				'aria-invalid': error ? true : undefined,
				'aria-describedby':
					[ helpId, errorId ].filter( Boolean ).join( ' ' ) ||
					undefined,
			} ) }
			{ help && (
				<small id={ helpId } className="storesuite-form-text">
					{ help }
				</small>
			) }
			{ error && (
				<p id={ errorId } className="storesuite-team-field-error">
					{ error }
				</p>
			) }
		</div>
	);
}
