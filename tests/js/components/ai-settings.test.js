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
// before requiring the component: this file covers a site with no provider.
window.storeSuiteAdmin = {
	aiConnected: false,
	connectorsUrl: 'https://example.test/wp-admin/options-connectors.php',
};
const AISettings = require( '../../../src/Components/AISettings' ).default;

const WRITER_REGISTRY = {
	module_sections: [],
	injected_fields: {
		ai: [
			{
				module_slug: 'writer',
				key: 'tone',
				field: {
					type: 'select',
					label: 'Writing tone',
					default: 'plain',
					options: { plain: 'Plain', playful: 'Playful' },
				},
			},
		],
	},
	module_values: { writer: { tone: 'plain' } },
};

const mockContext = ( registry ) => {
	const context = {
		settings: {},
		registry,
		isSaving: false,
		saveSettings: jest.fn().mockResolvedValue( true ),
	};
	useSettings.mockReturnValue( context );
	return context;
};

describe( 'AISettings without an AI provider', () => {
	beforeEach( () => {
		jest.clearAllMocks();
	} );

	it( 'keeps module fields injected into AI editable and saves only them', async () => {
		const user = userEvent.setup();
		const { saveSettings } = mockContext( WRITER_REGISTRY );

		render( <AISettings /> );

		expect(
			screen.getByRole( 'link', {
				name: 'Connect a provider on the Connectors page',
			} )
		).toBeInTheDocument();
		expect(
			screen.queryByRole( 'checkbox', { name: 'Product Title' } )
		).not.toBeInTheDocument();

		await user.selectOptions(
			screen.getByRole( 'combobox', { name: 'Writing tone' } ),
			'playful'
		);
		await user.click(
			screen.getByRole( 'button', { name: 'Save Changes' } )
		);

		expect( saveSettings ).toHaveBeenCalledTimes( 1 );
		expect( saveSettings ).toHaveBeenCalledWith( {
			module_values: { writer: { tone: 'playful' } },
		} );
	} );

	it( 'shows only the notice when no module adds AI fields', () => {
		mockContext( {
			module_sections: [],
			injected_fields: {},
			module_values: {},
		} );

		render( <AISettings /> );

		expect(
			screen.getByRole( 'link', {
				name: 'Connect a provider on the Connectors page',
			} )
		).toBeInTheDocument();
		expect(
			screen.queryByRole( 'button', { name: 'Save Changes' } )
		).not.toBeInTheDocument();
	} );
} );
