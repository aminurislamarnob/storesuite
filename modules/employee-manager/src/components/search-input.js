import { forwardRef } from '@wordpress/element';

/**
 * The dashboard's list search box.
 *
 * @param {Object}   props
 * @param {string}   props.label       Accessible name.
 * @param {string}   props.placeholder Placeholder text.
 * @param {string}   props.value       Current search.
 * @param {Function} props.onChange    Called with the new search.
 * @param {Object}   ref               Forwarded to the input.
 */
function SearchInput( { label, placeholder, value, onChange }, ref ) {
	return (
		<div className="storesuite-table-search-input">
			<span className="storesuite-table-search-icon">
				<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
					<path d="M23.707 22.293 17.745 16.331a10 10 0 1 0-1.414 1.414l5.962 5.962a1 1 0 0 0 1.414-1.414ZM2 10a8 8 0 1 1 16 0 8 8 0 0 1-16 0Z" />
				</svg>
			</span>
			<input
				ref={ ref }
				type="search"
				aria-label={ label }
				placeholder={ placeholder }
				value={ value }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
		</div>
	);
}

export default forwardRef( SearchInput );
