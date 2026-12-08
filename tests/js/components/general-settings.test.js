/* global jest, describe, beforeEach, it, expect */
/**
 * External dependencies
 */
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

/**
 * Internal dependencies
 */
import GeneralSettings from '../../../src/Components/GeneralSettings';
import { useSettings } from '../../../src/context/SettingsContext';
import { useInjectedFields } from '../../../src/hooks/useModuleFields';

jest.mock( '@wordpress/api-fetch', () => jest.fn().mockResolvedValue( [] ) );

jest.mock( '../../../src/context/SettingsContext', () => ( {
	useSettings: jest.fn(),
} ) );

jest.mock( '../../../src/hooks/useModuleFields', () => ( {
	useInjectedFields: jest.fn(),
} ) );

jest.mock( '../../../src/Components/DashboardSidebarImageControl', () => () => (
	<div data-testid="sidebar-image-control" />
) );

const mockSettings = ( overrides = {} ) => {
	const save = jest.fn().mockResolvedValue( true );
	useSettings.mockReturnValue( {
		settings: { ...overrides },
		isSaving: false,
	} );
	useInjectedFields.mockReturnValue( { entries: [], save } );
	return { save };
};

const uninstallToggle = () =>
	screen.getByRole( 'checkbox', { name: 'Delete all data on uninstall' } );

describe( 'GeneralSettings', () => {
	beforeEach( () => {
		jest.clearAllMocks();
	} );

	it( 'keeps Delete all data on uninstall off by default and honors saved value', async () => {
		mockSettings();
		const { unmount } = render( <GeneralSettings /> );
		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 1 ) );
		expect( uninstallToggle() ).not.toBeChecked();
		unmount();

		mockSettings( { storesuite_delete_data_on_uninstall: 'yes' } );
		render( <GeneralSettings /> );
		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 2 ) );
		expect( uninstallToggle() ).toBeChecked();
	} );

	it( 'saves storesuite_delete_data_on_uninstall when toggled and submitted', async () => {
		const user = userEvent.setup();
		const { save } = mockSettings();

		render( <GeneralSettings /> );
		await user.click( uninstallToggle() );
		await user.click(
			screen.getByRole( 'button', { name: 'Save Changes' } )
		);

		expect( save ).toHaveBeenCalledWith(
			expect.objectContaining( {
				storesuite_delete_data_on_uninstall: 'yes',
			} )
		);
	} );
} );
