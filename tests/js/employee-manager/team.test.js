/**
 * Employee Manager Team app: the employees list, the roles editor and the
 * activity log, against a mocked REST client.
 */
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import * as api from '../../../modules/employee-manager/src/api';
import config from '../../../modules/employee-manager/src/config';
import ActivityLog from '../../../modules/employee-manager/src/components/activity-log';
import EmployeeList from '../../../modules/employee-manager/src/components/employee-list';
import RoleManager from '../../../modules/employee-manager/src/components/role-manager';

jest.mock( '../../../modules/employee-manager/src/config', () => ( {
	__esModule: true,
	default: {
		view: 'employees',
		perPage: 20,
		logPerPage: 30,
		areas: [
			{ key: 'access_dashboard', label: 'Access dashboard' },
			{ key: 'orders', label: 'Manage orders' },
			{ key: 'coupons', label: 'Manage coupons' },
			{ key: 'manage_employees', label: 'Manage employees' },
		],
		grantable: [ 'access_dashboard', 'orders', 'manage_employees' ],
		activityLogEnabled: true,
	},
} ) );

jest.mock( '../../../modules/employee-manager/src/api', () => ( {
	fetchEmployees: jest.fn(),
	createEmployee: jest.fn(),
	updateEmployee: jest.fn(),
	removeEmployee: jest.fn(),
	resendInvite: jest.fn(),
	fetchRoles: jest.fn(),
	createRole: jest.fn(),
	updateRole: jest.fn(),
	deleteRole: jest.fn(),
	fetchActivity: jest.fn(),
} ) );

/* global HTMLDialogElement */

// jsdom has <dialog> but not its modal methods.
beforeAll( () => {
	HTMLDialogElement.prototype.showModal = function () {
		this.setAttribute( 'open', '' );
	};
	HTMLDialogElement.prototype.close = function () {
		this.removeAttribute( 'open' );
	};
} );

const roles = [
	{
		slug: 'storesuite_order_fulfiller',
		label: 'Order Fulfiller',
		areas: [ 'access_dashboard', 'orders' ],
		is_custom: false,
		members: 1,
	},
	{
		slug: 'storesuite_coupon_clerk',
		label: 'Coupon Clerk',
		areas: [ 'access_dashboard', 'coupons' ],
		is_custom: false,
		members: 0,
	},
	{
		slug: 'storesuite_custom_packers',
		label: 'Packers',
		areas: [ 'access_dashboard', 'orders' ],
		is_custom: true,
		members: 2,
	},
	{
		slug: 'storesuite_custom_temps',
		label: 'Temps',
		areas: [ 'access_dashboard', 'coupons' ],
		is_custom: true,
		members: 0,
	},
];

const employee = ( fields ) => ( {
	id: 7,
	name: 'Rina Islam',
	first_name: 'Rina',
	last_name: 'Islam',
	email: 'rina@example.test',
	role: 'storesuite_order_fulfiller',
	role_label: 'Order Fulfiller',
	status: 'active',
	last_login: null,
	last_login_display: '',
	is_current_user: false,
	...fields,
} );

const rina = employee();
const me = employee( {
	id: 1,
	name: 'Arnob Owner',
	email: 'owner@example.test',
	is_current_user: true,
} );

beforeEach( () => {
	jest.clearAllMocks();
	config.activityLogEnabled = true;
	api.fetchRoles.mockResolvedValue( roles );
	api.fetchEmployees.mockResolvedValue( { items: [ rina, me ], total: 2 } );
} );

const rowFor = async ( name ) =>
	( await screen.findByText( name ) ).closest( 'tr' );

// Notices are also announced through a live region, which repeats their text.
const findNotice = ( text ) =>
	screen.findByText( text, { selector: '.components-notice__content' } );

describe( 'EmployeeList', () => {
	it( 'lists employees and keeps self-destructive actions off your own row', async () => {
		const user = userEvent.setup();
		render( <EmployeeList /> );

		const own = await rowFor( 'Arnob Owner' );
		expect( within( own ).getByText( '(you)' ) ).toBeInTheDocument();
		expect( screen.getByText( '2 employees' ) ).toBeInTheDocument();

		await user.click(
			within( own ).getByRole( 'button', {
				name: 'Actions for Arnob Owner',
			} )
		);
		expect(
			within( own )
				.getAllByRole( 'button' )
				.map( ( button ) => button.textContent )
		).toEqual( [ '', 'Edit', 'Resend invite' ] );
	} );

	it( 'adds an employee from the dialog and reports it', async () => {
		const user = userEvent.setup();
		api.createEmployee.mockResolvedValue(
			employee( { id: 9, email: 'nia@example.test' } )
		);
		render( <EmployeeList /> );
		await rowFor( 'Rina Islam' );

		await user.click(
			screen.getByRole( 'button', { name: 'Add employee' } )
		);
		const dialog = screen.getByRole( 'dialog', { name: 'Add employee' } );
		expect( dialog ).toHaveAttribute( 'open' );
		// Roles needing areas you don't hold are not offered.
		expect(
			within( dialog )
				.getAllByRole( 'option' )
				.map( ( option ) => option.textContent )
		).toEqual( [ 'Choose a role…', 'Order Fulfiller', 'Packers' ] );

		await user.type(
			within( dialog ).getByLabelText( 'First name' ),
			'Nia'
		);
		await user.type(
			within( dialog ).getByLabelText( /Email/ ),
			'nia@example.test'
		);
		await user.selectOptions(
			within( dialog ).getByLabelText( /Role/ ),
			'Packers'
		);
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Add employee' } )
		);

		expect( api.createEmployee ).toHaveBeenCalledWith( {
			first_name: 'Nia',
			last_name: '',
			role: 'storesuite_custom_packers',
			email: 'nia@example.test',
		} );
		expect(
			await findNotice(
				'Employee added. A setup email is on its way to nia@example.test.'
			)
		).toBeInTheDocument();
		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
		await waitFor( () =>
			expect( api.fetchEmployees ).toHaveBeenCalledTimes( 2 )
		);
	} );

	it( 'shows a server error on the field it belongs to', async () => {
		const user = userEvent.setup();
		api.createEmployee.mockRejectedValue( {
			code: 'storesuite_email_exists',
			message: 'A user with that email already exists.',
		} );
		render( <EmployeeList /> );
		await rowFor( 'Rina Islam' );

		await user.click(
			screen.getByRole( 'button', { name: 'Add employee' } )
		);
		const dialog = screen.getByRole( 'dialog' );
		const email = within( dialog ).getByLabelText( /Email/ );
		await user.type( email, 'rina@example.test' );
		await user.selectOptions(
			within( dialog ).getByLabelText( /Role/ ),
			'Order Fulfiller'
		);
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Add employee' } )
		);

		await waitFor( () => expect( email ).toHaveFocus() );
		expect( email ).toHaveAttribute( 'aria-invalid', 'true' );
		expect( email ).toHaveAccessibleDescription(
			expect.stringContaining( 'A user with that email already exists.' )
		);
	} );

	it( 'closes the row menu on Escape and returns focus to its button', async () => {
		const user = userEvent.setup();
		render( <EmployeeList /> );
		const row = await rowFor( 'Rina Islam' );
		const trigger = within( row ).getByRole( 'button', {
			name: 'Actions for Rina Islam',
		} );

		await user.click( trigger );
		expect( trigger ).toHaveAttribute( 'aria-expanded', 'true' );
		await user.tab();
		expect(
			within( row ).getByRole( 'button', { name: 'Edit' } )
		).toHaveFocus();

		await user.keyboard( '{Escape}' );
		expect( trigger ).toHaveAttribute( 'aria-expanded', 'false' );
		expect( trigger ).toHaveFocus();
	} );

	it( 'asks before suspending and keeps focus on the row', async () => {
		const user = userEvent.setup();
		api.updateEmployee.mockResolvedValue(
			employee( { status: 'suspended' } )
		);
		render( <EmployeeList /> );
		const row = await rowFor( 'Rina Islam' );
		const trigger = within( row ).getByRole( 'button', {
			name: 'Actions for Rina Islam',
		} );

		await user.click( trigger );
		await user.click(
			within( row ).getByRole( 'button', { name: 'Suspend' } )
		);
		const confirm = screen.getByRole( 'dialog', {
			name: 'Suspend Rina Islam?',
		} );
		expect( api.updateEmployee ).not.toHaveBeenCalled();

		await user.click(
			within( confirm ).getByRole( 'button', { name: 'Suspend' } )
		);

		expect( api.updateEmployee ).toHaveBeenCalledWith( 7, {
			status: 'suspended',
		} );
		expect(
			await findNotice( 'Rina Islam is suspended.' )
		).toBeInTheDocument();
		expect( trigger ).toHaveFocus();
	} );

	it( 'removes an employee after confirming and moves focus to the search box', async () => {
		const user = userEvent.setup();
		api.removeEmployee.mockResolvedValue( { deleted: true } );
		render( <EmployeeList /> );
		const row = await rowFor( 'Rina Islam' );

		await user.click(
			within( row ).getByRole( 'button', {
				name: 'Actions for Rina Islam',
			} )
		);
		await user.click(
			within( row ).getByRole( 'button', { name: 'Remove' } )
		);
		api.fetchEmployees.mockResolvedValue( { items: [ me ], total: 1 } );
		await user.click(
			within(
				screen.getByRole( 'dialog', {
					name: 'Remove Rina Islam from the team?',
				} )
			).getByRole( 'button', { name: 'Remove' } )
		);

		expect( api.removeEmployee ).toHaveBeenCalledWith( 7 );
		await waitFor( () =>
			expect( screen.queryByText( 'Rina Islam' ) ).not.toBeInTheDocument()
		);
		await waitFor( () =>
			expect(
				screen.getByRole( 'searchbox', { name: 'Search employees' } )
			).toHaveFocus()
		);
	} );
} );

describe( 'RoleManager', () => {
	it( 'offers actions on custom roles only and edits one in the form', async () => {
		const user = userEvent.setup();
		render( <RoleManager /> );

		const predefined = await rowFor( 'Order Fulfiller' );
		expect( within( predefined ).queryByRole( 'button' ) ).toBeNull();
		expect(
			within( predefined ).getByText( 'Access dashboard, Manage orders' )
		).toBeInTheDocument();

		const packers = await rowFor( 'Packers' );
		await user.click(
			within( packers ).getByRole( 'button', {
				name: 'Actions for Packers',
			} )
		);
		await user.click(
			within( packers ).getByRole( 'button', { name: 'Edit' } )
		);

		expect(
			screen.getByRole( 'heading', { name: 'Edit Packers' } )
		).toBeInTheDocument();
		expect( screen.getByLabelText( /Role name/ ) ).toHaveFocus();
		expect( screen.getByLabelText( /Role name/ ) ).toHaveValue( 'Packers' );
		expect( screen.getByLabelText( 'Manage orders' ) ).toBeChecked();
		// Dashboard access is always on; areas you don't hold can't be given.
		expect( screen.getByLabelText( 'Access dashboard' ) ).toBeDisabled();
		expect( screen.getByLabelText( 'Manage coupons' ) ).toBeDisabled();
		expect( screen.getByLabelText( 'Manage employees' ) ).toBeEnabled();
	} );

	it( 'adds a custom role with dashboard access included', async () => {
		const user = userEvent.setup();
		api.createRole.mockResolvedValue( {
			slug: 'storesuite_custom_leads',
			label: 'Leads',
		} );
		render( <RoleManager /> );
		await rowFor( 'Packers' );

		await user.type( screen.getByLabelText( /Role name/ ), 'Leads' );
		await user.click( screen.getByLabelText( 'Manage employees' ) );
		await user.click( screen.getByRole( 'button', { name: 'Add role' } ) );

		expect( api.createRole ).toHaveBeenCalledWith( {
			label: 'Leads',
			areas: [ 'access_dashboard', 'manage_employees' ],
		} );
		expect(
			await findNotice( 'The Leads role was added.' )
		).toBeInTheDocument();
		expect( screen.getByLabelText( /Role name/ ) ).toHaveValue( '' );
	} );

	it( 'explains instead of deleting a role someone holds', async () => {
		const user = userEvent.setup();
		render( <RoleManager /> );
		const packers = await rowFor( 'Packers' );

		await user.click(
			within( packers ).getByRole( 'button', {
				name: 'Actions for Packers',
			} )
		);
		await user.click(
			within( packers ).getByRole( 'button', { name: 'Delete' } )
		);

		const dialog = screen.getByRole( 'dialog', {
			name: 'The Packers role is in use',
		} );
		expect(
			within( dialog ).getByText(
				'2 employees have this role. Give them another role before you delete it.'
			)
		).toBeInTheDocument();
		expect(
			within( dialog )
				.getAllByRole( 'button' )
				.map( ( button ) => button.textContent )
		).toEqual( [ '', 'Close' ] );
		expect( api.deleteRole ).not.toHaveBeenCalled();
	} );

	it( 'deletes an unused role after confirming', async () => {
		const user = userEvent.setup();
		api.deleteRole.mockResolvedValue( { deleted: true } );
		render( <RoleManager /> );
		const temps = await rowFor( 'Temps' );

		await user.click(
			within( temps ).getByRole( 'button', { name: 'Actions for Temps' } )
		);
		await user.click(
			within( temps ).getByRole( 'button', { name: 'Delete' } )
		);
		await user.click(
			within(
				screen.getByRole( 'dialog', { name: 'Delete the Temps role?' } )
			).getByRole( 'button', { name: 'Delete role' } )
		);

		expect( api.deleteRole ).toHaveBeenCalledWith(
			'storesuite_custom_temps'
		);
		expect(
			await findNotice( 'The Temps role was deleted.' )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'region', { name: 'Staff roles' } )
		).toHaveFocus();
	} );
} );

describe( 'ActivityLog', () => {
	it( 'lists entries with readable actions', async () => {
		api.fetchActivity.mockResolvedValue( {
			items: [
				{
					id: 3,
					user_name: 'Rina Islam',
					action_label: 'Signed in',
					summary: 'signed in',
					created_display: 'December 2, 2026 10:30 am',
				},
			],
			total: 1,
		} );
		render( <ActivityLog /> );

		const row = await rowFor( 'Rina Islam' );
		expect( within( row ).getByText( 'Signed in' ) ).toBeInTheDocument();
		expect(
			within( row ).getByText( 'December 2, 2026 10:30 am' )
		).toBeInTheDocument();
		expect( api.fetchActivity ).toHaveBeenCalledWith( {
			page: 1,
			per_page: 30,
		} );
	} );

	it( 'says when the log is empty or turned off', async () => {
		config.activityLogEnabled = false;
		api.fetchActivity.mockResolvedValue( { items: [], total: 0 } );
		render( <ActivityLog /> );

		expect(
			await screen.findByText( 'No activity yet' )
		).toBeInTheDocument();
		expect(
			await findNotice( /The activity log is turned off/ )
		).toBeInTheDocument();
	} );
} );
