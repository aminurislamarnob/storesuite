/**
 * Customers app: a view-only staff member sees the list, notes and tags but
 * none of the controls that change them, against a mocked REST client.
 */
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import * as api from '../../../modules/customers/src/api';
import config from '../../../modules/customers/src/config';
import CustomerList from '../../../modules/customers/src/components/customer-list';
import NotesPanel from '../../../modules/customers/src/components/notes-panel';
import TagsEditor from '../../../modules/customers/src/components/tags-editor';
import { userCan } from '../../../modules/customers/src/util/permissions';

jest.mock( '../../../modules/customers/src/config', () => ( {
	__esModule: true,
	default: {
		settings: { per_page: 25, show_guest_customers: false },
		countries: {},
		states: {},
		currency: 'USD',
		currencyDecimals: 2,
		can: [ 'view' ],
	},
} ) );

jest.mock( '../../../modules/customers/src/api', () => ( {
	fetchCustomers: jest.fn(),
	fetchTags: jest.fn(),
	downloadCustomers: jest.fn(),
	createCustomer: jest.fn(),
	fetchNotes: jest.fn(),
	addNote: jest.fn(),
	deleteNote: jest.fn(),
	fetchCustomerTags: jest.fn(),
	setCustomerTags: jest.fn(),
} ) );

const customer = {
	id: 7,
	name: 'Ada Lovelace',
	email: 'ada@example.com',
	type: 'registered',
	orders_count: 3,
	total_spend: 120,
	avg_order_value: 40,
	date_last_active: '2026-11-01 10:00:00',
};

beforeEach( () => {
	config.can = [ 'view' ];
	api.fetchCustomers.mockResolvedValue( { items: [ customer ], total: 1 } );
	api.fetchTags.mockResolvedValue( [ { id: 1, name: 'VIP' } ] );
	api.fetchNotes.mockResolvedValue( [
		{
			id: 3,
			note: 'Prefers email.',
			author: 'Sam',
			created_h: '1 day ago',
		},
	] );
	api.fetchCustomerTags.mockResolvedValue( [ { id: 1, name: 'VIP' } ] );
} );

const renderList = () =>
	render(
		<CustomerList
			query={ { search: '', type: '', tag: '', page: 1 } }
			onQueryChange={ jest.fn() }
			onOpenProfile={ jest.fn() }
			onCreate={ jest.fn() }
		/>
	);

describe( 'Customers app for a view-only staff member', () => {
	it( 'reads the actions from the config', () => {
		expect( userCan( 'view' ) ).toBe( true );
		expect( userCan( 'edit' ) ).toBe( false );
	} );

	it( 'lists customers without Add customer or Export', async () => {
		renderList();

		expect( await screen.findByText( 'Ada Lovelace' ) ).toBeVisible();
		expect(
			screen.queryByRole( 'button', { name: /Add customer/ } )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'button', { name: 'Export CSV' } )
		).not.toBeInTheDocument();
	} );

	it( 'shows Add customer and Export only with create and export', async () => {
		config.can = [ 'view', 'create', 'export' ];
		renderList();

		await screen.findByText( 'Ada Lovelace' );
		expect(
			screen.getByRole( 'button', { name: /Add customer/ } )
		).toBeVisible();
		expect(
			screen.getByRole( 'button', { name: 'Export CSV' } )
		).toBeVisible();
	} );

	it( 'shows notes read-only', async () => {
		render( <NotesPanel customerId={ 7 } canEdit={ false } /> );

		expect( await screen.findByText( 'Prefers email.' ) ).toBeVisible();
		expect(
			screen.queryByRole( 'textbox', { name: 'Private note' } )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'button', { name: 'Add note' } )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'button', { name: /Delete note/ } )
		).not.toBeInTheDocument();
	} );

	it( 'lets editors add and delete notes', async () => {
		render( <NotesPanel customerId={ 7 } canEdit /> );

		await screen.findByText( 'Prefers email.' );
		expect(
			screen.getByRole( 'button', { name: 'Add note' } )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: /Delete note/ } )
		).toBeInTheDocument();
	} );

	it( 'shows tags read-only', async () => {
		render( <TagsEditor customerId={ 7 } canEdit={ false } /> );

		expect( await screen.findByText( 'VIP' ) ).toBeVisible();
		expect(
			screen.queryByRole( 'button', { name: 'Remove VIP tag' } )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'button', { name: 'Add tag' } )
		).not.toBeInTheDocument();
	} );

	it( 'lets editors add and remove tags', async () => {
		render( <TagsEditor customerId={ 7 } canEdit /> );

		await screen.findByText( 'VIP' );
		expect(
			screen.getByRole( 'button', { name: 'Remove VIP tag' } )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'Add tag' } )
		).toBeInTheDocument();
	} );

	it( 'offers unassigned existing tags for one-click reuse', async () => {
		const user = userEvent.setup();
		api.fetchTags.mockResolvedValue( [
			{ id: 1, name: 'VIP' },
			{ id: 2, name: 'Wholesale' },
		] );
		api.setCustomerTags.mockResolvedValue( [
			{ id: 1, name: 'VIP' },
			{ id: 2, name: 'Wholesale' },
		] );

		render( <TagsEditor customerId={ 7 } canEdit /> );

		await screen.findByText( 'VIP' );
		const reuseButton = await screen.findByRole( 'button', {
			name: 'Add Wholesale tag',
		} );
		expect(
			screen.queryByRole( 'button', { name: 'Add VIP tag' } )
		).not.toBeInTheDocument();

		await user.click( reuseButton );

		expect( api.setCustomerTags ).toHaveBeenCalledWith( 7, [
			'VIP',
			'Wholesale',
		] );
	} );
} );
