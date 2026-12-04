/**
 * WordPress dependencies
 */
import {
	createContext,
	useContext,
	useState,
	useEffect,
	useCallback,
	useMemo,
} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { useDispatch } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';

/**
 * Internal dependencies
 */
import { CheckBadgeIcon, ExclamationCircleIcon } from '../Components/icons';

const SETTINGS_PATH = '/storesuite/v1/settings';
const SECTIONS_PATH = '/storesuite/v1/settings/sections';
export const MODULES_PATH = '/storesuite/v1/modules';

/**
 * Fired on `window` after a module is activated or deactivated, so the
 * Settings sections, injected fields and top navigation refresh in place.
 */
export const MODULES_CHANGED_EVENT = 'storesuite:modules-changed';

const EMPTY_REGISTRY = {
	module_sections: [],
	injected_fields: {},
	module_values: {},
};

// PHP encodes an empty map as `[]`; read both shapes as a plain object.
const asMap = ( value ) =>
	value && typeof value === 'object' && ! Array.isArray( value ) ? value : {};

const normalizeRegistry = ( response ) => ( {
	module_sections: Array.isArray( response?.module_sections )
		? response.module_sections
		: [],
	injected_fields: asMap( response?.injected_fields ),
	module_values: asMap( response?.module_values ),
} );

const SettingsContext = createContext();

export const SettingsProvider = ( { children } ) => {
	const [ settings, setSettings ] = useState( {} );
	const [ registry, setRegistry ] = useState( EMPTY_REGISTRY );
	const [ modules, setModules ] = useState( [] );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ isSaving, setIsSaving ] = useState( false );
	const { createSuccessNotice, createErrorNotice } =
		useDispatch( noticesStore );

	const loadRegistry = useCallback(
		() =>
			Promise.allSettled( [
				apiFetch( { path: SECTIONS_PATH } ),
				apiFetch( { path: MODULES_PATH } ),
			] ).then( ( [ sections, moduleList ] ) => ( {
				registry:
					sections.status === 'fulfilled'
						? normalizeRegistry( sections.value )
						: null,
				modules:
					moduleList.status === 'fulfilled' &&
					Array.isArray( moduleList.value )
						? moduleList.value
						: [],
				error: sections.status === 'rejected' ? sections.reason : null,
			} ) ),
		[]
	);

	const applyRegistry = useCallback(
		( result ) => {
			setRegistry( result.registry ?? EMPTY_REGISTRY );
			setModules( result.modules );

			if ( result.error ) {
				createErrorNotice( result.error.message, {
					type: 'snackbar',
					id: 'storesuite-sections-fetch-error',
				} );
			}
		},
		[ createErrorNotice ]
	);

	useEffect( () => {
		let cancelled = false;

		const fetchSettings = async () => {
			try {
				const response = await apiFetch( { path: SETTINGS_PATH } );

				if ( ! cancelled ) {
					setSettings( response ?? {} );
				}
			} catch ( err ) {
				if ( ! cancelled ) {
					createErrorNotice( err.message, {
						type: 'snackbar',
						id: 'storesuite-fetch-error',
					} );
				}
			}
		};

		Promise.all( [
			fetchSettings(),
			loadRegistry().then( ( result ) => {
				if ( ! cancelled ) {
					applyRegistry( result );
				}
			} ),
		] ).finally( () => {
			if ( ! cancelled ) {
				setIsLoading( false );
			}
		} );

		return () => {
			cancelled = true;
		};
	}, [ createErrorNotice, loadRegistry, applyRegistry ] );

	const refreshRegistry = useCallback(
		() => loadRegistry().then( applyRegistry ),
		[ loadRegistry, applyRegistry ]
	);

	// Module toggles on the Modules screen change which sections and fields
	// exist; refresh without reloading the page.
	useEffect( () => {
		window.addEventListener( MODULES_CHANGED_EVENT, refreshRegistry );

		return () => {
			window.removeEventListener(
				MODULES_CHANGED_EVENT,
				refreshRegistry
			);
		};
	}, [ refreshRegistry ] );

	/**
	 * Save core settings and, under `module_values`, module values keyed by
	 * module slug. Resolves to true when the save succeeded.
	 */
	const saveSettings = useCallback(
		async ( data, customMessage ) => {
			setIsSaving( true );

			try {
				const response = await apiFetch( {
					path: SETTINGS_PATH,
					method: 'POST',
					data,
				} );

				const { module_values: moduleValues, ...savedSettings } =
					response ?? {};

				setSettings( savedSettings );

				if ( moduleValues !== undefined ) {
					setRegistry( ( current ) => ( {
						...current,
						module_values: asMap( moduleValues ),
					} ) );
				}

				createSuccessNotice(
					customMessage ??
						__( 'Settings saved successfully!', 'storesuite' ),
					{
						type: 'snackbar',
						id: 'storesuite-save-success',
						isDismissible: false,
						icon: (
							<CheckBadgeIcon
								style={ {
									width: '24px',
									height: '24px',
									color: 'rgb(16 185 129)',
								} }
							/>
						),
					}
				);

				return true;
			} catch ( err ) {
				createErrorNotice( err.message, {
					type: 'snackbar',
					id: 'storesuite-save-error',
					icon: (
						<ExclamationCircleIcon
							style={ {
								width: '24px',
								height: '24px',
								color: 'rgb(244 63 94)',
							} }
						/>
					),
				} );

				return false;
			} finally {
				setIsSaving( false );
			}
		},
		[ createSuccessNotice, createErrorNotice ]
	);

	const value = useMemo(
		() => ( {
			settings,
			registry,
			modules,
			isLoading,
			isSaving,
			saveSettings,
		} ),
		[ settings, registry, modules, isLoading, isSaving, saveSettings ]
	);

	return (
		<SettingsContext.Provider value={ value }>
			{ children }
		</SettingsContext.Provider>
	);
};

export const useSettings = () => {
	const context = useContext( SettingsContext );

	if ( ! context ) {
		throw new Error( 'useSettings must be used within a SettingsProvider' );
	}

	return context;
};
