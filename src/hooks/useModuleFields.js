/**
 * WordPress dependencies
 */
import { useCallback, useMemo, useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { useSettings } from '../context/SettingsContext';

const NO_ENTRIES = [];

/**
 * Edit state for registry field entries (`{ module_slug, key, field }`).
 *
 * Unedited fields read the saved value from the registry, so fields that
 * appear after a module is activated show their saved value straight away.
 * `save( data )` saves `data` (core settings) together with the entries'
 * values under `module_values` in one request, then clears the edits.
 *
 * @param {Array} entries Field entries to edit.
 * @return {Object} `{ entries, getValue, setValue, save }`.
 */
export const useModuleFields = ( entries = NO_ENTRIES ) => {
	const { registry, saveSettings } = useSettings();
	const savedValues = registry?.module_values;
	const [ edits, setEdits ] = useState( {} );

	const getValue = useCallback(
		( entry ) => {
			const edited = edits[ entry.module_slug ];
			if ( edited && entry.key in edited ) {
				return edited[ entry.key ];
			}

			const saved = savedValues?.[ entry.module_slug ];
			if ( saved && entry.key in saved ) {
				return saved[ entry.key ];
			}

			return entry.field?.default;
		},
		[ edits, savedValues ]
	);

	const setValue = useCallback( ( entry, value ) => {
		setEdits( ( current ) => ( {
			...current,
			[ entry.module_slug ]: {
				...current[ entry.module_slug ],
				[ entry.key ]: value,
			},
		} ) );
	}, [] );

	const save = useCallback(
		async ( data = {} ) => {
			const payload = { ...data };

			if ( entries.length > 0 ) {
				payload.module_values = {};
				entries.forEach( ( entry ) => {
					payload.module_values[ entry.module_slug ] = {
						...payload.module_values[ entry.module_slug ],
						[ entry.key ]: getValue( entry ),
					};
				} );
			}

			const saved = await saveSettings( payload );
			if ( saved ) {
				setEdits( {} );
			}
			return saved;
		},
		[ entries, getValue, saveSettings ]
	);

	return { entries, getValue, setValue, save };
};

/**
 * Module fields injected into a built-in Settings section.
 *
 * @param {string} section Built-in section slug (`general`, `pagination`, `ai`, `notifications`).
 * @return {Object} See `useModuleFields()`.
 */
export const useInjectedFields = ( section ) => {
	const { registry } = useSettings();
	const injected = registry?.injected_fields?.[ section ];
	const entries = useMemo(
		() => ( Array.isArray( injected ) ? injected : NO_ENTRIES ),
		[ injected ]
	);

	return useModuleFields( entries );
};
