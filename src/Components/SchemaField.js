/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';
import {
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';

const renderControl = ( field, label, value, onChange ) => {
	const help = field.description || undefined;
	const common = {
		label,
		help,
		__nextHasNoMarginBottom: true,
	};

	switch ( field.type ) {
		case 'toggle':
			return (
				<ToggleControl
					{ ...common }
					// The registry sends toggle values and defaults as booleans.
					checked={ !! value }
					onChange={ onChange }
				/>
			);

		case 'select': {
			const options = Object.entries( field.options || {} ).map(
				( [ optionValue, optionLabel ] ) => ( {
					value: optionValue,
					label: optionLabel,
				} )
			);
			return (
				<SelectControl
					{ ...common }
					value={ value ?? '' }
					options={ options }
					onChange={ onChange }
					__next40pxDefaultSize
				/>
			);
		}

		case 'number':
			return (
				<TextControl
					{ ...common }
					type="number"
					value={ value ?? '' }
					min={ field.min }
					max={ field.max }
					placeholder={ field.placeholder }
					onChange={ onChange }
					__next40pxDefaultSize
				/>
			);

		case 'textarea':
			return (
				<TextareaControl
					{ ...common }
					value={ value ?? '' }
					placeholder={ field.placeholder }
					onChange={ onChange }
				/>
			);

		case 'text':
		default:
			return (
				<TextControl
					{ ...common }
					value={ value ?? '' }
					placeholder={ field.placeholder }
					onChange={ onChange }
					__next40pxDefaultSize
				/>
			);
	}
};

/**
 * One module or integration setting rendered from its PHP schema entry
 * (`toggle`, `select`, `number`, `text` or `textarea`), wrapped in the same
 * `.storesuite-settings-group` row the built-in settings use.
 *
 * @param {Object}   props
 * @param {string}   props.fieldKey Setting key, used when the field has no label.
 * @param {Object}   props.field    Schema entry.
 * @param {*}        props.value    Current value.
 * @param {Function} props.onChange Called with the new value.
 */
const SchemaField = ( { fieldKey, field, value, onChange } ) => (
	<div className="storesuite-settings-group">
		{ renderControl( field, field.label || fieldKey, value, onChange ) }
		{ !! field.link?.url && (
			<a
				className="storesuite-settings-field-link"
				href={ field.link.url }
			>
				{ field.link.label || __( 'Configure', 'storesuite' ) }
			</a>
		) }
	</div>
);

/**
 * Field entries from the settings registry (`{ module_slug, key, field }`),
 * one row each.
 *
 * @param {Object} props
 * @param {Object} props.fields Result of `useModuleFields()` or `useInjectedFields()`.
 */
export const SchemaFields = ( { fields } ) =>
	fields.entries.map( ( entry ) => (
		<SchemaField
			key={ `${ entry.module_slug }:${ entry.key }` }
			fieldKey={ entry.key }
			field={ entry.field }
			value={ fields.getValue( entry ) }
			onChange={ ( next ) => fields.setValue( entry, next ) }
		/>
	) );

export default SchemaField;
