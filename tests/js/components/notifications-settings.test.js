/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

/**
 * Internal dependencies
 */
import NotificationsSettings from '../../../src/Components/NotificationsSettings';
import { useSettings } from '../../../src/context/SettingsContext';

jest.mock( '../../../src/context/SettingsContext', () => ( {
	useSettings: jest.fn(),
} ) );

const EMPTY_REGISTRY = {
	module_sections: [],
	injected_fields: {},
	module_values: {},
};

const mockContext = ( overrides = {} ) => {
	const context = {
		settings: {},
		registry: EMPTY_REGISTRY,
		isSaving: false,
		saveSettings: jest.fn().mockResolvedValue( true ),
		...overrides,
	};
	useSettings.mockReturnValue( context );
	return context;
};

const stockSwitch = () =>
	screen.getByRole( 'checkbox', { name: 'Low stock and out of stock' } );

describe( 'NotificationsSettings', () => {
	beforeEach( () => {
		jest.clearAllMocks();
	} );

	it( 'shows the stock switch on until it is saved off', () => {
		mockContext();
		const { unmount } = render( <NotificationsSettings /> );
		expect( stockSwitch() ).toBeChecked();
		unmount();

		mockContext( { settings: { storesuite_notification_stock: 'no' } } );
		render( <NotificationsSettings /> );
		expect( stockSwitch() ).not.toBeChecked();
	} );

	it( 'saves the stock switch with the other notice switches', async () => {
		const user = userEvent.setup();
		const { saveSettings } = mockContext();

		render( <NotificationsSettings /> );
		await user.click( stockSwitch() );
		await user.click(
			screen.getByRole( 'button', { name: 'Save Changes' } )
		);

		expect( saveSettings ).toHaveBeenCalledWith( {
			storesuite_notification_new_order: 'yes',
			storesuite_notification_new_customer: 'yes',
			storesuite_notification_product_review: 'yes',
			storesuite_notification_stock: 'no',
		} );
	} );
} );
