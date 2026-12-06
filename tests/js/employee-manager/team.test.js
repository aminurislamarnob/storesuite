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

jest.mock( '../../../modules/employee-manager/src/config', () => {
	const crud = [ 'view', 'create', 'edit', 'delete' ];
	return {
		__esModule: true,
		default: {
			view: 'employees',
			perPage: 20,
			logPerPage: 30,
			areas: [
				{ key: 'products', label: 'Products', actions: crud },
				{
					key: 'orders',
					label: 'Orders',
					actions: [ ...crud, 'refund' ],
				},
				{ key: 'coupons', label: 'Coupons', actions: crud },
				{ key: 'analytics', label: 'Analytics', actions: [ 'view' ] },
				{ key: 'team', label: 'Team', actions: crud },
				{ key: 'roles', label: 'Roles', actions: crud },
			],
			// The signed-in team lead holds everything but coupons and
			// order add, delete and refund.
			grantable: {
				products: crud,
				orders: [ 'view', 'edit' ],
				analytics: [ 'view' ],
				team: crud,
				roles: crud,
			},
			can: { team: crud, roles: crud },
			activityLogEnabled: true,
			activityUrl: 'https://shop.test/dashboard/employees/?view=activity',
			teamMembers: [
				{ id: 7, name: 'Rina Islam' },
				{ id: 9, name: 'Tomas Packer' },
			],
		},
	};
} );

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
		permissions: { orders: [ 'view', 'edit' ] },
		is_custom: false,
		members: 1,
		assignable: true,
	},
	{
		slug: 'storesuite_coupon_clerk',
		label: 'Coupon Clerk',
		permissions: { coupons: [ 'view' ], analytics: [ 'view' ] },
		is_custom: false,
		members: 0,
		assignable: false,
	},
	{
		slug: 'storesuite_custom_packers',
		label: 'Packers',
		permissions: {
			products: [ 'view', 'create', 'edit', 'delete' ],
			orders: [ 'view', 'edit' ],
		},
		is_custom: true,
		members: 2,
		assignable: true,
	},
	{
		slug: 'storesuite_custom_temps',
		label: 'Temps',
		permissions: {},
		is_custom: true,
		members: 0,
		assignable: true,
	},
	{
		slug: 'storesuite_custom_refunders',
		label: 'Refunders',
		permissions: { orders: [ 'view', 'edit', 'refund' ] },
		is_custom: true,
		members: 0,
		assignable: false,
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

const everything = [ 'view', 'create', 'edit', 'delete' ];

beforeEach( () => {
	jest.clearAllMocks();
	config.activityLogEnabled = true;
	config.can = { team: everything, roles: everything };
	api.fetchRoles.mockResolvedValue( roles );
	api.fetchEmployees.mockResolvedValue( { items: [ rina, me ], total: 2 } );
} );

const rowFor = async ( name ) =>
	( await screen.findByText( name ) ).closest( 'tr' );

// A row menu's items, in order.
const menuItems = ( row ) =>
	within( row )
		.getAllByRole( 'listitem' )
		.map( ( item ) => item.textContent );

const checkbox = ( name ) => screen.getByRole( 'checkbox', { name } );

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
		expect( menuItems( own ) ).toEqual( [
			'View activity',
			'Edit',
			'Resend invite',
		] );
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
		// Roles holding permissions you don't hold are not offered.
		expect(
			within( dialog )
				.getAllByRole( 'option' )
				.map( ( option ) => option.textContent )
		).toEqual( [
			'Choose a role…',
			'Order Fulfiller',
			'Packers',
			'Temps',
		] );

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
			within( row ).getByRole( 'link', { name: 'View activity' } )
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

describe( 'View activity', () => {
	it( 'links to the activity log filtered to the employee', async () => {
		const user = userEvent.setup();
		render( <EmployeeList /> );

		const row = await rowFor( 'Rina Islam' );
		await user.click(
			within( row ).getByRole( 'button', {
				name: 'Actions for Rina Islam',
			} )
		);
		expect(
			within( row ).getByRole( 'link', { name: 'View activity' } )
		).toHaveAttribute(
			'href',
			'https://shop.test/dashboard/employees/?view=activity&employee=7'
		);
	} );
} );

describe( 'EmployeeList without every Team action', () => {
	it( 'shows a read-only list to users holding Team view only', async () => {
		const user = userEvent.setup();
		config.can = { team: [ 'view' ], roles: [] };
		render( <EmployeeList /> );

		const row = await rowFor( 'Rina Islam' );
		expect(
			screen.queryByRole( 'button', { name: 'Add employee' } )
		).not.toBeInTheDocument();
		await user.click(
			within( row ).getByRole( 'button', {
				name: 'Actions for Rina Islam',
			} )
		);
		expect( menuItems( row ) ).toEqual( [ 'View activity' ] );
		expect( api.fetchRoles ).not.toHaveBeenCalled();
	} );

	it( 'offers each row action only with the action it needs', async () => {
		const user = userEvent.setup();
		config.can = { team: [ 'view', 'edit' ], roles: [] };
		render( <EmployeeList /> );

		const row = await rowFor( 'Rina Islam' );
		await user.click(
			within( row ).getByRole( 'button', {
				name: 'Actions for Rina Islam',
			} )
		);
		expect( menuItems( row ) ).toEqual( [
			'View activity',
			'Edit',
			'Resend invite',
			'Suspend',
		] );
		expect(
			screen.queryByRole( 'button', { name: 'Add employee' } )
		).not.toBeInTheDocument();
	} );

	it( 'offers Remove alone to users holding Team delete only', async () => {
		const user = userEvent.setup();
		config.can = { team: [ 'view', 'delete' ], roles: [] };
		render( <EmployeeList /> );

		const row = await rowFor( 'Rina Islam' );
		await user.click(
			within( row ).getByRole( 'button', {
				name: 'Actions for Rina Islam',
			} )
		);
		expect( menuItems( row ) ).toEqual( [ 'View activity', 'Remove' ] );
	} );
} );

describe( 'RoleManager', () => {
	it( 'summarises each role area by area', async () => {
		render( <RoleManager /> );

		expect(
			within( await rowFor( 'Order Fulfiller' ) ).getByText(
				'Orders: view, edit'
			)
		).toBeInTheDocument();
		expect(
			within( await rowFor( 'Packers' ) ).getByText(
				'Products: all · Orders: view, edit'
			)
		).toBeInTheDocument();
		expect(
			within( await rowFor( 'Coupon Clerk' ) ).getByText(
				'Coupons: view · Analytics: view'
			)
		).toBeInTheDocument();
		expect(
			within( await rowFor( 'Refunders' ) ).getByText(
				'Orders: view, edit, refund'
			)
		).toBeInTheDocument();
		expect(
			within( await rowFor( 'Temps' ) ).getByText(
				'Dashboard access only'
			)
		).toBeInTheDocument();
	} );

	it( 'offers actions on custom roles only and opens one in the grid', async () => {
		const user = userEvent.setup();
		render( <RoleManager /> );

		const predefined = await rowFor( 'Order Fulfiller' );
		expect( within( predefined ).queryByRole( 'button' ) ).toBeNull();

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
		expect( checkbox( 'Products: Delete' ) ).toBeChecked();
		expect( checkbox( 'Orders: Edit' ) ).toBeChecked();
		expect( checkbox( 'Orders: Add' ) ).not.toBeChecked();
	} );

	it( 'disables what you do not hold and marks what an area does not offer', async () => {
		render( <RoleManager /> );
		await rowFor( 'Packers' );

		// Not held by the signed-in user.
		expect( checkbox( 'Orders: Refund' ) ).toBeDisabled();
		expect( checkbox( 'Orders: Add' ) ).toBeDisabled();
		expect( checkbox( 'Coupons: View' ) ).toBeDisabled();
		expect( checkbox( 'Orders: Edit' ) ).toBeEnabled();

		// Analytics offers View only.
		const analytics = screen.getByRole( 'rowheader', {
			name: 'Analytics',
		} ).parentElement;
		expect( within( analytics ).getAllByRole( 'checkbox' ) ).toHaveLength(
			1
		);
		expect(
			within( analytics ).getAllByText( 'Not available' )
		).toHaveLength( 4 );
		expect(
			screen.queryByRole( 'checkbox', { name: 'Analytics: Add' } )
		).not.toBeInTheDocument();

		// Delete is Remove on Team.
		expect( checkbox( 'Team: Remove' ) ).toBeEnabled();
		expect(
			screen.queryByRole( 'checkbox', { name: 'Team: Delete' } )
		).not.toBeInTheDocument();
	} );

	it( 'ticks View with any action, clears the row with View, and saves the map', async () => {
		const user = userEvent.setup();
		api.createRole.mockResolvedValue( {
			slug: 'storesuite_custom_leads',
			label: 'Leads',
		} );
		render( <RoleManager /> );
		await rowFor( 'Packers' );

		await user.type( screen.getByLabelText( /Role name/ ), 'Leads' );
		await user.click( checkbox( 'Products: Edit' ) );
		await user.click( checkbox( 'Products: Delete' ) );
		expect( checkbox( 'Products: View' ) ).toBeChecked();

		await user.click( checkbox( 'Products: View' ) );
		expect( checkbox( 'Products: Edit' ) ).not.toBeChecked();
		expect( checkbox( 'Products: Delete' ) ).not.toBeChecked();

		await user.click( checkbox( 'Orders: Edit' ) );
		await user.click( checkbox( 'Team: Remove' ) );
		await user.click( checkbox( 'Team: Remove' ) );
		await user.click( screen.getByRole( 'button', { name: 'Add role' } ) );

		expect( api.createRole ).toHaveBeenCalledWith( {
			label: 'Leads',
			permissions: {
				orders: [ 'view', 'edit' ],
				team: [ 'view' ],
			},
		} );
		expect(
			await findNotice( 'The Leads role was added.' )
		).toBeInTheDocument();
		expect( screen.getByLabelText( /Role name/ ) ).toHaveValue( '' );
	} );

	it( 'keeps what a role holds beyond you when you edit it', async () => {
		const user = userEvent.setup();
		api.updateRole.mockResolvedValue( {
			slug: 'storesuite_custom_refunders',
			label: 'Refunders',
		} );
		render( <RoleManager /> );
		const refunders = await rowFor( 'Refunders' );

		await user.click(
			within( refunders ).getByRole( 'button', {
				name: 'Actions for Refunders',
			} )
		);
		await user.click(
			within( refunders ).getByRole( 'button', { name: 'Edit' } )
		);

		expect( checkbox( 'Orders: Refund' ) ).toBeChecked();
		expect( checkbox( 'Orders: Refund' ) ).toBeDisabled();
		expect( checkbox( 'Orders: View' ) ).toBeDisabled();

		await user.click( checkbox( 'Orders: Edit' ) );
		await user.click(
			screen.getByRole( 'button', { name: 'Save changes' } )
		);

		expect( api.updateRole ).toHaveBeenCalledWith(
			'storesuite_custom_refunders',
			{
				label: 'Refunders',
				permissions: { orders: [ 'view', 'refund' ] },
			}
		);
	} );

	it( 'hides role changes you may not make', async () => {
		config.can = { team: [], roles: [ 'view' ] };
		render( <RoleManager /> );

		const packers = await rowFor( 'Packers' );
		expect( within( packers ).queryByRole( 'button' ) ).toBeNull();
		expect(
			within( packers ).getByText( 'You can’t change roles' )
		).toBeInTheDocument();
		expect(
			screen.queryByRole( 'heading', { name: 'Add custom role' } )
		).not.toBeInTheDocument();
	} );

	it( 'offers only the role actions you hold', async () => {
		const user = userEvent.setup();
		config.can = { team: [], roles: [ 'view', 'create', 'delete' ] };
		render( <RoleManager /> );

		const packers = await rowFor( 'Packers' );
		await user.click(
			within( packers ).getByRole( 'button', {
				name: 'Actions for Packers',
			} )
		);
		expect(
			within( packers )
				.getAllByRole( 'button' )
				.map( ( button ) => button.textContent )
		).toEqual( [ '', 'Delete' ] );
		expect(
			screen.getByRole( 'heading', { name: 'Add custom role' } )
		).toBeInTheDocument();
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

		// The employee filter lists the name too.
		const row = (
			await screen.findByRole( 'cell', { name: 'Rina Islam' } )
		).closest( 'tr' );
		expect( within( row ).getByText( 'Signed in' ) ).toBeInTheDocument();
		expect(
			within( row ).getByText( 'December 2, 2026 10:30 am' )
		).toBeInTheDocument();
		expect( api.fetchActivity ).toHaveBeenCalledWith( {
			page: 1,
			per_page: 30,
		} );
	} );

	it( 'filters by employee and keeps the filter in the address', async () => {
		const user = userEvent.setup();
		window.history.replaceState(
			null,
			'',
			'/dashboard/employees/?view=activity'
		);
		api.fetchActivity.mockResolvedValue( { items: [], total: 0 } );
		render( <ActivityLog /> );

		const filter = screen.getByRole( 'combobox', {
			name: 'Filter by employee',
		} );
		expect(
			within( filter )
				.getAllByRole( 'option' )
				.map( ( option ) => option.textContent )
		).toEqual( [ 'All employees', 'Rina Islam', 'Tomas Packer' ] );

		await user.selectOptions( filter, 'Tomas Packer' );
		await waitFor( () =>
			expect( api.fetchActivity ).toHaveBeenLastCalledWith( {
				page: 1,
				employee: 9,
				per_page: 30,
			} )
		);
		expect( window.location.search ).toBe( '?view=activity&employee=9' );
		expect(
			await screen.findByText( 'No activity by this employee' )
		).toBeInTheDocument();

		await user.selectOptions( filter, 'All employees' );
		await waitFor( () =>
			expect( api.fetchActivity ).toHaveBeenLastCalledWith( {
				page: 1,
				per_page: 30,
			} )
		);
		expect( window.location.search ).toBe( '?view=activity' );
	} );

	it( 'opens filtered by the employee in the address', async () => {
		window.history.replaceState(
			null,
			'',
			'/dashboard/employees/?view=activity&employee=7'
		);
		api.fetchActivity.mockResolvedValue( { items: [], total: 0 } );
		render( <ActivityLog /> );

		expect(
			screen.getByRole( 'combobox', { name: 'Filter by employee' } )
		).toHaveValue( '7' );
		await waitFor( () =>
			expect( api.fetchActivity ).toHaveBeenCalledWith( {
				page: 1,
				employee: 7,
				per_page: 30,
			} )
		);
		window.history.replaceState( null, '', '/' );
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
