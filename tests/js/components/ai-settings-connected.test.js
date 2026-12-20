/* global beforeEach, describe, expect, it, jest */
/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

/**
 * Internal dependencies
 */
import { useSettings } from '../../../src/context/SettingsContext';

jest.mock( '../../../src/context/SettingsContext', () => ( {
	useSettings: jest.fn(),
} ) );

// AISettings reads the connection state when it is first loaded, so set it
// before requiring the component: this file covers a site with a provider.
window.storeSuiteAdmin = { aiConnected: true };
const AISettings = require( '../../../src/Components/AISettings' ).default;

const mockSettings = ( settings ) => {
	const context = {
		settings,
		registry: {
			module_sections: [],
			injected_fields: {},
			module_values: {},
		},
		isSaving: false,
		saveSettings: jest.fn().mockResolvedValue( true ),
	};
	useSettings.mockReturnValue( context );
	return context;
};

const productSearch = () =>
	screen.getByRole( 'checkbox', { name: 'AI product search' } );

describe( 'AISettings with an AI provider', () => {
	beforeEach( () => {
		jest.clearAllMocks();
	} );

	it( 'has AI product search on until it is switched off and saved', async () => {
		const user = userEvent.setup();
		const { saveSettings } = mockSettings( {} );

		render( <AISettings /> );
		expect( productSearch() ).toBeChecked();

		await user.click( productSearch() );
		await user.click(
			screen.getByRole( 'button', { name: 'Save Changes' } )
		);

		expect( saveSettings ).toHaveBeenCalledWith(
			expect.objectContaining( {
				storesuite_ai_field_product_search: 'no',
				storesuite_ai_field_title: 'yes',
			} )
		);
	} );

	it( 'shows a saved off as off', () => {
		mockSettings( { storesuite_ai_field_product_search: 'no' } );

		render( <AISettings /> );

		expect( productSearch() ).not.toBeChecked();
	} );
} );
