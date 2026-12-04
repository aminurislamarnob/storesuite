/**
 * External dependencies
 */
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

/**
 * Internal dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import {
	MODULES_CHANGED_EVENT,
	SettingsProvider,
	useSettings,
} from '../../../src/context/SettingsContext';

jest.mock( '@wordpress/api-fetch' );

const mockCreateSuccessNotice = jest.fn();
const mockCreateErrorNotice = jest.fn();

jest.mock( '@wordpress/data', () => ( {
	useDispatch: () => ( {
		createSuccessNotice: mockCreateSuccessNotice,
		createErrorNotice: mockCreateErrorNotice,
	} ),
} ) );

// Not an installed package — on the dashboard it comes from the wp.* globals.
jest.mock( '@wordpress/notices', () => ( { store: 'core/notices' } ), {
	virtual: true,
} );

const SETTINGS_PATH = '/storesuite/v1/settings';
const SECTIONS_PATH = '/storesuite/v1/settings/sections';
const MODULES_PATH = '/storesuite/v1/modules';

/**
 * Route apiFetch calls by path (and method). Each handler is a value, an
 * Error to reject with, or a function returning either.
 *
 * @param {Object} routes `{ 'GET /path': handler, 'POST /path': handler }`.
 */
const mockApi = ( routes ) => {
	apiFetch.mockImplementation( ( { path, method = 'GET', data } ) => {
		let handler = routes[ `${ method } ${ path }` ];

		if ( typeof handler === 'function' ) {
			handler = handler( data );
		}

		return handler instanceof Error
			? Promise.reject( handler )
			: Promise.resolve( handler );
	} );
};

let lastSaveResult;

/**
 * Probe component exposing the context state so tests can assert on it and
 * trigger saves.
 *
 * @param {Object} props
 * @param {Object} props.saveData    Data passed to saveSettings().
 * @param {string} props.saveMessage Custom success message.
 */
const Probe = ( { saveData, saveMessage } ) => {
	const { settings, registry, modules, isLoading, isSaving, saveSettings } =
		useSettings();

	return (
		<div>
			<span data-testid="loading">{ String( isLoading ) }</span>
			<span data-testid="saving">{ String( isSaving ) }</span>
			<span data-testid="settings">{ JSON.stringify( settings ) }</span>
			<span data-testid="registry">{ JSON.stringify( registry ) }</span>
			<span data-testid="modules">{ JSON.stringify( modules ) }</span>
			<button
				onClick={ async () => {
					lastSaveResult = await saveSettings(
						saveData,
						saveMessage
					);
				} }
			>
				Save
			</button>
		</div>
	);
};

const waitForLoad = () =>
	waitFor( () =>
		expect( screen.getByTestId( 'loading' ) ).toHaveTextContent( 'false' )
	);

const renderWithProvider = ( props = {} ) =>
	render(
		<SettingsProvider>
			<Probe { ...props } />
		</SettingsProvider>
	);

describe( 'SettingsContext', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		lastSaveResult = undefined;
	} );

	it( 'fetches settings on mount and clears the loading state', async () => {
		mockApi( {
			[ `GET ${ SETTINGS_PATH }` ]: { storesuite_product_per_page: '15' },
		} );

		renderWithProvider();

		expect( screen.getByTestId( 'loading' ) ).toHaveTextContent( 'true' );

		await waitFor( () =>
			expect( screen.getByTestId( 'loading' ) ).toHaveTextContent(
				'false'
			)
		);

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/storesuite/v1/settings',
		} );
		expect( screen.getByTestId( 'settings' ) ).toHaveTextContent(
			'"storesuite_product_per_page":"15"'
		);
	} );

	it( 'falls back to an empty settings object when the API returns nothing', async () => {
		mockApi( { [ `GET ${ SETTINGS_PATH }` ]: null } );

		renderWithProvider();

		await waitFor( () =>
			expect( screen.getByTestId( 'loading' ) ).toHaveTextContent(
				'false'
			)
		);

		expect( screen.getByTestId( 'settings' ) ).toHaveTextContent( '{}' );
	} );

	it( 'raises an error notice when the initial fetch fails', async () => {
		mockApi( { [ `GET ${ SETTINGS_PATH }` ]: new Error( 'Forbidden' ) } );

		renderWithProvider();

		await waitFor( () =>
			expect( mockCreateErrorNotice ).toHaveBeenCalledWith(
				'Forbidden',
				expect.objectContaining( { id: 'storesuite-fetch-error' } )
			)
		);
		expect( screen.getByTestId( 'loading' ) ).toHaveTextContent( 'false' );
	} );

	it( 'saves settings, stores the response, and shows a success notice', async () => {
		const user = userEvent.setup();
		mockApi( {
			[ `GET ${ SETTINGS_PATH }` ]: {},
			[ `POST ${ SETTINGS_PATH }` ]: { storesuite_order_per_page: '20' },
		} );

		renderWithProvider( {
			saveData: { storesuite_order_per_page: '20' },
		} );

		await waitFor( () =>
			expect( screen.getByTestId( 'loading' ) ).toHaveTextContent(
				'false'
			)
		);

		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

		await waitFor( () =>
			expect( screen.getByTestId( 'saving' ) ).toHaveTextContent(
				'false'
			)
		);

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/storesuite/v1/settings',
			method: 'POST',
			data: { storesuite_order_per_page: '20' },
		} );
		expect( screen.getByTestId( 'settings' ) ).toHaveTextContent(
			'"storesuite_order_per_page":"20"'
		);
		expect( mockCreateSuccessNotice ).toHaveBeenCalledWith(
			'Settings saved successfully!',
			expect.objectContaining( { id: 'storesuite-save-success' } )
		);
		expect( screen.getByTestId( 'saving' ) ).toHaveTextContent( 'false' );
		expect( lastSaveResult ).toBe( true );
	} );

	it( 'uses the custom message for the success notice when provided', async () => {
		const user = userEvent.setup();
		mockApi( {
			[ `GET ${ SETTINGS_PATH }` ]: {},
			[ `POST ${ SETTINGS_PATH }` ]: {},
		} );

		renderWithProvider( {
			saveData: {},
			saveMessage: 'Module activated.',
		} );

		await waitFor( () =>
			expect( screen.getByTestId( 'loading' ) ).toHaveTextContent(
				'false'
			)
		);

		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

		await waitFor( () =>
			expect( mockCreateSuccessNotice ).toHaveBeenCalledWith(
				'Module activated.',
				expect.anything()
			)
		);
	} );

	it( 'raises an error notice and resets the saving state when a save fails', async () => {
		const user = userEvent.setup();
		mockApi( {
			[ `GET ${ SETTINGS_PATH }` ]: {},
			[ `POST ${ SETTINGS_PATH }` ]: new Error( 'Invalid value' ),
		} );

		renderWithProvider( { saveData: { bad: true } } );

		await waitFor( () =>
			expect( screen.getByTestId( 'loading' ) ).toHaveTextContent(
				'false'
			)
		);

		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

		await waitFor( () =>
			expect( mockCreateErrorNotice ).toHaveBeenCalledWith(
				'Invalid value',
				expect.objectContaining( { id: 'storesuite-save-error' } )
			)
		);
		expect( mockCreateSuccessNotice ).not.toHaveBeenCalled();
		expect( screen.getByTestId( 'saving' ) ).toHaveTextContent( 'false' );
		expect( lastSaveResult ).toBe( false );
	} );

	it( 'loads the module sections registry and the modules list on mount', async () => {
		const registry = {
			module_sections: [
				{ slug: 'customers', label: 'Customers', fields: [] },
			],
			injected_fields: {
				pagination: [
					{ module_slug: 'customers', key: 'per_page', field: {} },
				],
			},
			module_values: { customers: { per_page: 25 } },
		};
		mockApi( {
			[ `GET ${ SETTINGS_PATH }` ]: {},
			[ `GET ${ SECTIONS_PATH }` ]: registry,
			[ `GET ${ MODULES_PATH }` ]: [
				{ slug: 'customers', active: true },
			],
		} );

		renderWithProvider();
		await waitForLoad();

		expect(
			JSON.parse( screen.getByTestId( 'registry' ).textContent )
		).toEqual( registry );
		expect(
			JSON.parse( screen.getByTestId( 'modules' ).textContent )
		).toEqual( [ { slug: 'customers', active: true } ] );
	} );

	it( 'reads the empty `[]` maps PHP sends as empty objects', async () => {
		mockApi( {
			[ `GET ${ SETTINGS_PATH }` ]: {},
			[ `GET ${ SECTIONS_PATH }` ]: {
				module_sections: [],
				injected_fields: [],
				module_values: [],
			},
		} );

		renderWithProvider();
		await waitForLoad();

		expect(
			JSON.parse( screen.getByTestId( 'registry' ).textContent )
		).toEqual( {
			module_sections: [],
			injected_fields: {},
			module_values: {},
		} );
		expect( screen.getByTestId( 'modules' ) ).toHaveTextContent( '[]' );
	} );

	it( 'keeps refreshed module values out of the core settings after a save', async () => {
		const user = userEvent.setup();
		mockApi( {
			[ `GET ${ SETTINGS_PATH }` ]: { storesuite_product_per_page: '10' },
			[ `GET ${ SECTIONS_PATH }` ]: {
				module_sections: [],
				injected_fields: {},
				module_values: { customers: { per_page: 25 } },
			},
			[ `POST ${ SETTINGS_PATH }` ]: {
				storesuite_product_per_page: '10',
				module_values: { customers: { per_page: 100 } },
			},
		} );

		renderWithProvider( {
			saveData: { module_values: { customers: { per_page: 500 } } },
		} );
		await waitForLoad();

		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

		await waitFor( () => expect( lastSaveResult ).toBe( true ) );
		expect( screen.getByTestId( 'settings' ) ).toHaveTextContent(
			'{"storesuite_product_per_page":"10"}'
		);
		expect(
			JSON.parse( screen.getByTestId( 'registry' ).textContent )
				.module_values
		).toEqual( { customers: { per_page: 100 } } );
	} );

	it( 'refreshes the registry when a module is toggled', async () => {
		let sectionsCall = 0;
		mockApi( {
			[ `GET ${ SETTINGS_PATH }` ]: {},
			[ `GET ${ SECTIONS_PATH }` ]: () => {
				sectionsCall++;
				return {
					module_sections:
						sectionsCall === 1
							? [ { slug: 'customers', fields: [] } ]
							: [],
					injected_fields: {},
					module_values: {},
				};
			},
			[ `GET ${ MODULES_PATH }` ]: [],
		} );

		renderWithProvider();
		await waitForLoad();
		expect( screen.getByTestId( 'registry' ) ).toHaveTextContent(
			'customers'
		);

		window.dispatchEvent( new CustomEvent( MODULES_CHANGED_EVENT ) );

		await waitFor( () =>
			expect( screen.getByTestId( 'registry' ) ).not.toHaveTextContent(
				'customers'
			)
		);
	} );

	it( 'throws when useSettings is used outside the provider', () => {
		// Silence React's logging for the expected throw. A plain function is
		// used on purpose: jest.spyOn would return @wordpress/jest-console's
		// existing spy, which still records (and then fails on) the calls.
		const originalError = console.error;
		console.error = () => {};

		try {
			expect( () => render( <Probe /> ) ).toThrow(
				'useSettings must be used within a SettingsProvider'
			);
		} finally {
			console.error = originalError;
		}
	} );
} );
