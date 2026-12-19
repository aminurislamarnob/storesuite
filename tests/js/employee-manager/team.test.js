/* global afterEach, beforeEach, describe, expect, it, jest */

/**
 * Employee Manager Team app: the employees list, the roles editor and the
 * activity log, against a mocked REST client.
 */
import {
	act,
	fireEvent,
	render,
	screen,
	waitFor,
	within,
} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BrowserRouter } from 'react-router-dom';
import * as api from '../../../modules/employee-manager/src/api';
import App from '../../../modules/employee-manager/src/app';
import config from '../../../modules/employee-manager/src/config';
import ActivityLog from '../../../modules/employee-manager/src/components/activity-log';
import EmployeeList from '../../../modules/employee-manager/src/components/employee-list';

jest.mock( '../../../modules/employee-manager/src/config', () => {
	const crud = [ 'view', 'create', 'edit', 'delete' ];
	return {
		__esModule: true,
		default: {
			view: 'employees',
			baseUrl: 'http://localhost/dashboard/employees/',
			views: [
				{ key: 'employees', label: 'Employees' },
				{ key: 'roles', label: 'Roles' },
				{ key: 'activity', label: 'Activity log' },
			],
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
				{
					key: 'reviews',
					label: 'Reviews',
					actions: [ 'view', 'moderate', 'edit', 'reply', 'delete' ],
				},
				{ key: 'team', label: 'Team', actions: crud },
				{ key: 'roles', label: 'Roles', actions: crud },
			],
			// The signed-in team lead holds everything but coupons and
			// order add, delete and refund.
			grantable: {
				products: crud,
				orders: [ 'view', 'edit' ],
				analytics: [ 'view' ],
				reviews: [ 'view', 'moderate', 'reply' ],
				team: crud,
				roles: crud,
			},
			can: { team: crud, roles: crud },
			activityLogEnabled: true,
			activityUrl: 'https://shop.test/dashboard/employees/?view=activity',
			teamMembers: [],
			activityActions: [
				{ key: 'login', label: 'Signed in' },
				{ key: 'review.approve', label: 'Review approved' },
				{ key: 'review_reply.create', label: 'Reply posted' },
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
	{
		slug: 'storesuite_custom_moderators',
		label: 'Moderators',
		permissions: { reviews: [ 'view', 'moderate', 'reply' ] },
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
	can_manage: true,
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

const allViews = config.views;

beforeEach( () => {
	jest.clearAllMocks();
	config.activityLogEnabled = true;
	config.can = { team: everything, roles: everything };
	config.views = allViews;
	config.teamMembers = [
		{ id: 7, name: 'Rina Islam' },
		{ id: 9, name: 'Tomas Packer' },
	];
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

	it( 'navigates row menu items with ArrowDown, ArrowUp, Home and End', async () => {
		const user = userEvent.setup();
		render( <EmployeeList /> );
		const row = await rowFor( 'Rina Islam' );
		const trigger = within( row ).getByRole( 'button', {
			name: 'Actions for Rina Islam',
		} );

		trigger.focus();
		await user.keyboard( '{ArrowDown}' );
		expect( trigger ).toHaveAttribute( 'aria-expanded', 'true' );
		expect(
			within( row ).getByRole( 'link', { name: 'View activity' } )
		).toHaveFocus();

		await user.keyboard( '{ArrowDown}' );
		expect(
			within( row ).getByRole( 'button', { name: 'Edit' } )
		).toHaveFocus();

		await user.keyboard( '{End}' );
		expect(
			within( row ).getByRole( 'button', { name: 'Remove' } )
		).toHaveFocus();

		await user.keyboard( '{ArrowDown}' );
		expect(
			within( row ).getByRole( 'link', { name: 'View activity' } )
		).toHaveFocus();

		await user.keyboard( '{ArrowUp}' );
		expect(
			within( row ).getByRole( 'button', { name: 'Remove' } )
		).toHaveFocus();

		await user.keyboard( '{Home}' );
		expect(
			within( row ).getByRole( 'link', { name: 'View activity' } )
		).toHaveFocus();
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

	it( 'keeps only activity available for an employee the user cannot manage', async () => {
		const user = userEvent.setup();
		api.fetchEmployees.mockResolvedValue( {
			items: [ employee( { can_manage: false } ) ],
			total: 1,
		} );
		render( <EmployeeList /> );

		const row = await rowFor( 'Rina Islam' );
		await user.click(
			within( row ).getByRole( 'button', {
				name: 'Actions for Rina Islam',
			} )
		);

		expect( menuItems( row ) ).toEqual( [ 'View activity' ] );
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

describe( 'Roles', () => {
	function openRoles( query = '' ) {
		window.history.replaceState(
			null,
			'',
			`/dashboard/employees/?view=roles${ query }`
		);
		return render( <App />, { wrapper: BrowserRouter } );
	}

	beforeEach( () => {
		jest.spyOn( window, 'scrollTo' ).mockImplementation( () => {} );
	} );

	afterEach( () => {
		window.scrollTo.mockRestore();
		window.history.replaceState( null, '', '/' );
	} );

	it( 'summarises each role area by area', async () => {
		openRoles();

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

	it( 'offers Moderate and Reply in the Reviews permissions card', async () => {
		const user = userEvent.setup();
		api.createRole.mockResolvedValue( {
			slug: 'storesuite_custom_answers',
			label: 'Answers',
		} );
		openRoles();

		expect(
			within( await rowFor( 'Moderators' ) ).getByText(
				'Reviews: view, moderate, reply'
			)
		).toBeInTheDocument();

		await user.click(
			screen.getByRole( 'link', { name: 'Add custom role' } )
		);
		const reviews = screen.getByRole( 'group', { name: 'Reviews' } );
		expect(
			within( reviews )
				.getAllByRole( 'checkbox' )
				.map( ( box ) => box.getAttribute( 'aria-label' ) )
		).toEqual( [
			'Reviews: View',
			'Reviews: Moderate',
			'Reviews: Edit',
			'Reviews: Reply',
			'Reviews: Delete',
		] );
		expect( checkbox( 'Reviews: Moderate' ) ).toBeEnabled();
		expect( checkbox( 'Reviews: Edit' ) ).toBeDisabled();
		expect(
			screen.getByText(
				/Moderate, Reply, Refund and Export include View/
			)
		).toBeInTheDocument();

		await user.type( screen.getByLabelText( /Role name/ ), 'Answers' );
		await user.click( checkbox( 'Reviews: Reply' ) );
		expect( checkbox( 'Reviews: View' ) ).toBeChecked();
		await user.click( screen.getByRole( 'button', { name: 'Add role' } ) );

		expect( api.createRole ).toHaveBeenCalledWith( {
			label: 'Answers',
			permissions: { reviews: [ 'view', 'reply' ] },
		} );
	} );

	it( 'offers actions on custom roles only and opens the editor', async () => {
		const user = userEvent.setup();
		openRoles();

		const predefined = await rowFor( 'Order Fulfiller' );
		expect( within( predefined ).queryByRole( 'button' ) ).toBeNull();

		const packers = await rowFor( 'Packers' );
		await user.click(
			within( packers ).getByRole( 'button', {
				name: 'Actions for Packers',
			} )
		);
		await user.click(
			within( packers ).getByRole( 'link', { name: 'Edit' } )
		);

		expect(
			await screen.findByRole( 'heading', { name: 'Edit Packers' } )
		).toBeInTheDocument();
		expect( window.location.search ).toBe(
			'?view=roles&role_editor=storesuite_custom_packers'
		);
		expect(
			screen.queryByRole( 'region', { name: 'Staff roles' } )
		).not.toBeInTheDocument();
		expect( screen.getByLabelText( /Role name/ ) ).toHaveFocus();
		expect( screen.getByLabelText( /Role name/ ) ).toHaveValue( 'Packers' );
		expect( checkbox( 'Products: Delete' ) ).toBeChecked();
		expect( checkbox( 'Orders: Edit' ) ).toBeChecked();
		expect( checkbox( 'Orders: Add' ) ).not.toBeChecked();
	} );

	it( 'groups available permissions by area and disables permissions you do not hold', () => {
		openRoles( '&role_editor=new' );

		// Not held by the signed-in user.
		expect( checkbox( 'Orders: Add' ) ).toBeDisabled();
		expect( checkbox( 'Coupons: View' ) ).toBeDisabled();
		expect( checkbox( 'Orders: Edit' ) ).toBeEnabled();

		// Analytics offers View only.
		const analytics = screen.getByRole( 'group', {
			name: 'Analytics',
		} );
		expect( within( analytics ).getAllByRole( 'checkbox' ) ).toHaveLength(
			1
		);
		expect( within( analytics ).getByText( 'View' ) ).toBeVisible();
		expect(
			screen.queryByRole( 'checkbox', { name: 'Analytics: Add' } )
		).not.toBeInTheDocument();

		const orders = screen.getByRole( 'group', { name: 'Orders' } );
		expect( within( orders ).getByText( 'Refund' ) ).toBeVisible();
		expect(
			within( orders ).getByRole( 'checkbox', { name: 'Orders: Refund' } )
		).toBeDisabled();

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
		openRoles( '&role_type=predefined' );
		await rowFor( 'Order Fulfiller' );

		await user.click(
			screen.getByRole( 'link', { name: 'Add custom role' } )
		);
		expect(
			screen.queryByRole( 'region', { name: 'Staff roles' } )
		).not.toBeInTheDocument();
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
		expect(
			screen.queryByLabelText( /Role name/ )
		).not.toBeInTheDocument();
		expect(
			screen.getByRole( 'combobox', { name: 'Filter by role type' } )
		).toHaveValue( 'custom' );
		await rowFor( 'Packers' );
	} );

	it( 'keeps what a role holds beyond you when you edit it', async () => {
		const user = userEvent.setup();
		api.updateRole.mockResolvedValue( {
			slug: 'storesuite_custom_refunders',
			label: 'Refunders',
		} );
		openRoles();
		const refunders = await rowFor( 'Refunders' );

		await user.click(
			within( refunders ).getByRole( 'button', {
				name: 'Actions for Refunders',
			} )
		);
		await user.click(
			within( refunders ).getByRole( 'link', { name: 'Edit' } )
		);

		await screen.findByRole( 'heading', { name: 'Edit Refunders' } );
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
		expect(
			await findNotice( 'The Refunders role was updated.' )
		).toBeInTheDocument();
	} );

	it( 'hides role changes you may not make', async () => {
		config.can = { team: [], roles: [ 'view' ] };
		openRoles();

		const packers = await rowFor( 'Packers' );
		expect( within( packers ).queryByRole( 'button' ) ).toBeNull();
		expect(
			within( packers ).getByText( 'You can’t change roles' )
		).toBeInTheDocument();
		expect(
			screen.queryByRole( 'link', { name: 'Add custom role' } )
		).not.toBeInTheDocument();
	} );

	it( 'offers only the role actions you hold', async () => {
		const user = userEvent.setup();
		config.can = { team: [], roles: [ 'view', 'create', 'delete' ] };
		openRoles();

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
			screen.getByRole( 'link', { name: 'Add custom role' } )
		).toBeInTheDocument();
	} );

	it( 'filters roles by type and restores the filter after cancelling a new role', async () => {
		const user = userEvent.setup();
		openRoles();
		await rowFor( 'Packers' );

		const filter = screen.getByRole( 'combobox', {
			name: 'Filter by role type',
		} );
		await user.selectOptions( filter, 'custom' );
		expect(
			screen.queryByText( 'Order Fulfiller' )
		).not.toBeInTheDocument();
		expect( screen.getByText( 'Packers' ) ).toBeInTheDocument();
		expect( window.location.search ).toBe( '?view=roles&role_type=custom' );

		await user.click(
			screen.getByRole( 'link', { name: 'Add custom role' } )
		);
		await user.click(
			await screen.findByRole( 'button', { name: 'Cancel' } )
		);
		await rowFor( 'Packers' );
		expect(
			screen.getByRole( 'combobox', { name: 'Filter by role type' } )
		).toHaveValue( 'custom' );

		const restoredFilter = screen.getByRole( 'combobox', {
			name: 'Filter by role type',
		} );
		await user.selectOptions( restoredFilter, 'predefined' );
		expect( screen.queryByText( 'Packers' ) ).not.toBeInTheDocument();
		expect( screen.getByText( 'Order Fulfiller' ) ).toBeInTheDocument();
		await user.selectOptions( restoredFilter, '' );
		expect( screen.getByText( 'Packers' ) ).toBeInTheDocument();
	} );

	it( 'loads a custom role directly from the editor URL', async () => {
		openRoles( '&role_editor=storesuite_custom_packers' );
		expect(
			await screen.findByRole( 'heading', { name: 'Edit Packers' } )
		).toBeInTheDocument();
		expect( screen.getByLabelText( /Role name/ ) ).toHaveValue( 'Packers' );
	} );

	it.each( [
		[ 'new', 'Add custom role' ],
		[ 'storesuite_custom_packers', 'Edit Packers' ],
	] )(
		'returns from the %s title row without saving',
		async ( editor, title ) => {
			const user = userEvent.setup();
			openRoles( `&role_type=custom&role_editor=${ editor }` );
			const heading = await screen.findByRole( 'heading', {
				name: title,
			} );
			await user.type( screen.getByLabelText( /Role name/ ), ' Changed' );
			await user.click(
				within( heading.parentElement ).getByRole( 'button', {
					name: 'Back to roles',
				} )
			);

			await rowFor( 'Packers' );
			expect( window.location.search ).toBe(
				'?view=roles&role_type=custom'
			);
			expect( api.createRole ).not.toHaveBeenCalled();
			expect( api.updateRole ).not.toHaveBeenCalled();
		}
	);

	it( 'rejects direct editor links for predefined roles and restricted users', async () => {
		const predefined = openRoles(
			'&role_editor=storesuite_order_fulfiller'
		);
		expect(
			await findNotice( 'This custom role is unavailable.' )
		).toBeInTheDocument();
		expect(
			screen.queryByLabelText( /Role name/ )
		).not.toBeInTheDocument();
		predefined.unmount();

		config.can = { team: [], roles: [ 'view' ] };
		openRoles( '&role_editor=new' );
		expect(
			await findNotice(
				'You do not have permission to change this role.'
			)
		).toBeInTheDocument();
		expect(
			screen.queryByLabelText( /Role name/ )
		).not.toBeInTheDocument();
	} );

	it( 'explains instead of deleting a role someone holds', async () => {
		const user = userEvent.setup();
		openRoles();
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
		openRoles();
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
		render( <ActivityLog />, { wrapper: BrowserRouter } );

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
		render( <ActivityLog />, { wrapper: BrowserRouter } );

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
		render( <ActivityLog />, { wrapper: BrowserRouter } );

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

	it( 'filters by action, with the employee, and keeps both in the address', async () => {
		const user = userEvent.setup();
		window.history.replaceState(
			null,
			'',
			'/dashboard/employees/?view=activity&employee=7'
		);
		api.fetchActivity.mockResolvedValue( { items: [], total: 0 } );
		render( <ActivityLog />, { wrapper: BrowserRouter } );

		const filter = screen.getByRole( 'combobox', {
			name: 'Filter by action',
		} );
		expect(
			within( filter )
				.getAllByRole( 'option' )
				.map( ( option ) => option.textContent )
		).toEqual( [
			'All actions',
			'Signed in',
			'Review approved',
			'Reply posted',
		] );

		await user.selectOptions( filter, 'Review approved' );
		await waitFor( () =>
			expect( api.fetchActivity ).toHaveBeenLastCalledWith( {
				page: 1,
				employee: 7,
				action: 'review.approve',
				per_page: 30,
			} )
		);
		expect( window.location.search ).toBe(
			'?view=activity&employee=7&action=review.approve'
		);
		expect(
			await screen.findByText( 'No matching activity' )
		).toBeInTheDocument();

		await user.selectOptions(
			screen.getByRole( 'combobox', { name: 'Filter by employee' } ),
			'All employees'
		);
		await waitFor( () =>
			expect( api.fetchActivity ).toHaveBeenLastCalledWith( {
				page: 1,
				action: 'review.approve',
				per_page: 30,
			} )
		);

		await user.selectOptions( filter, 'All actions' );
		await waitFor( () =>
			expect( api.fetchActivity ).toHaveBeenLastCalledWith( {
				page: 1,
				per_page: 30,
			} )
		);
		expect( window.location.search ).toBe( '?view=activity' );
	} );

	it( 'opens filtered by the action in the address, ignoring an unknown one', async () => {
		window.history.replaceState(
			null,
			'',
			'/dashboard/employees/?view=activity&action=review_reply.create'
		);
		api.fetchActivity.mockResolvedValue( { items: [], total: 0 } );
		const { unmount } = render( <ActivityLog />, {
			wrapper: BrowserRouter,
		} );

		expect(
			screen.getByRole( 'combobox', { name: 'Filter by action' } )
		).toHaveValue( 'review_reply.create' );
		await waitFor( () =>
			expect( api.fetchActivity ).toHaveBeenCalledWith( {
				page: 1,
				action: 'review_reply.create',
				per_page: 30,
			} )
		);
		unmount();

		window.history.replaceState(
			null,
			'',
			'/dashboard/employees/?view=activity&action=nope'
		);
		render( <ActivityLog />, { wrapper: BrowserRouter } );
		expect(
			screen.getByRole( 'combobox', { name: 'Filter by action' } )
		).toHaveValue( '' );
		await waitFor( () =>
			expect( api.fetchActivity ).toHaveBeenLastCalledWith( {
				page: 1,
				per_page: 30,
			} )
		);
		window.history.replaceState( null, '', '/' );
	} );

	it( 'says when the log is empty or turned off', async () => {
		config.activityLogEnabled = false;
		api.fetchActivity.mockResolvedValue( { items: [], total: 0 } );
		render( <ActivityLog />, { wrapper: BrowserRouter } );

		expect(
			await screen.findByText( 'No activity yet' )
		).toBeInTheDocument();
		expect(
			await findNotice( /The activity log is turned off/ )
		).toBeInTheDocument();
	} );
} );

describe( 'Team navigation', () => {
	const base = '/dashboard/employees/';
	let shell;

	// The server-rendered dashboard around the app: the sidebar with the
	// Team items (open on a phone), the page title and the breadcrumb.
	beforeEach( () => {
		shell = document.createElement( 'div' );
		shell.className =
			'my-storesuite-container storesuite-sidebar-mobile-open';
		shell.innerHTML = `
			<button class="storesuite-sidebar-trigger" aria-expanded="true">Menu</button>
			<nav aria-label="Sidebar">
				<ul class="storesuite-dashboard-menu">
					<li><a href="/dashboard/products/">Products</a></li>
					<li class="has-submenu is-open">
						<a href="${ base }" class="active">Team</a>
						<ul class="submenu">
							<li><a href="${ base }" class="active" data-endpoint="employees" data-view="employees"><span>Employees</span></a></li>
							<li><a href="${ base }?view=roles" class="" data-endpoint="employees" data-view="roles"><span>Roles</span></a></li>
							<li><a href="${ base }?view=activity" class="" data-endpoint="employees" data-view="activity"><span>Activity log</span></a></li>
						</ul>
					</li>
				</ul>
			</nav>
			<h3 class="storesuite-page-main-title">Employees</h3>
			<nav aria-label="Breadcrumb" class="storesuite-dashboard-braedcrumb">
				<ul>
					<li><a href="/dashboard/">Dashboard</a></li>
					<li><a href="${ base }">Team</a></li>
					<li><span>Employees</span></li>
				</ul>
			</nav>`;
		document.body.appendChild( shell );

		window.scrollTo = jest.fn();
		window.history.replaceState( null, '', base );
		config.activityUrl = `http://localhost${ base }?view=activity`;
		api.fetchActivity.mockResolvedValue( { items: [], total: 0 } );
	} );

	afterEach( () => {
		shell.remove();
		config.activityUrl =
			'https://shop.test/dashboard/employees/?view=activity';
		window.history.replaceState( null, '', '/' );
	} );

	const renderApp = () =>
		render(
			<BrowserRouter>
				<App />
			</BrowserRouter>
		);

	const sidebar = () => screen.getByRole( 'navigation', { name: 'Sidebar' } );
	const sidebarLink = ( name ) =>
		within( sidebar() ).getByRole( 'link', { name } );
	const title = () => document.querySelector( '.storesuite-page-main-title' );
	const crumb = () =>
		document.querySelector(
			'.storesuite-dashboard-braedcrumb li:last-child > span'
		);
	const highlighted = () =>
		[ ...sidebar().querySelectorAll( '.submenu a.active' ) ].map(
			( link ) => link.textContent
		);

	/**
	 * Click a link and tell whether the browser would follow it: false
	 * when the app took it in place. The browser's own navigation is
	 * stopped either way (jsdom does not load pages).
	 *
	 * @param {Element} link Link.
	 * @param {Object}  init Event properties, such as modifier keys.
	 * @return {boolean} Whether the click was left to the browser.
	 */
	const leftToBrowser = ( link, init = {} ) => {
		let prevented = false;
		const watch = ( event ) => {
			prevented = event.defaultPrevented;
			event.preventDefault();
		};
		window.addEventListener( 'click', watch );
		act( () => {
			fireEvent.click( link, init );
		} );
		window.removeEventListener( 'click', watch );
		return ! prevented;
	};

	it( 'switches views from the sidebar without loading the page', async () => {
		renderApp();
		await rowFor( 'Rina Islam' );

		expect( leftToBrowser( sidebarLink( 'Roles' ) ) ).toBe( false );

		expect( await screen.findByText( 'Packers' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Rina Islam' ) ).not.toBeInTheDocument();
		expect( window.location.pathname ).toBe( base );
		expect( window.location.search ).toBe( '?view=roles' );
		expect( title() ).toHaveTextContent( 'Roles' );
		expect( crumb() ).toHaveTextContent( 'Roles' );
		expect( highlighted() ).toEqual( [ 'Roles' ] );

		// The phone's off-canvas sidebar closes, and the new view is
		// announced from the top of the page.
		expect( shell ).not.toHaveClass( 'storesuite-sidebar-mobile-open' );
		expect(
			screen.getByRole( 'button', { name: 'Menu' } )
		).toHaveAttribute( 'aria-expanded', 'false' );
		expect( window.scrollTo ).toHaveBeenCalledWith( 0, 0 );
		expect( title() ).toHaveFocus();
	} );

	it( 'goes back to the previous view with the browser', async () => {
		renderApp();
		await rowFor( 'Rina Islam' );
		leftToBrowser( sidebarLink( 'Activity log' ) );
		expect(
			await screen.findByText( 'No activity yet' )
		).toBeInTheDocument();

		act( () => window.history.back() );

		// The filter lists the name too; the list has it in a cell.
		expect(
			await screen.findByRole( 'cell', { name: 'Rina Islam' } )
		).toBeInTheDocument();
		expect( window.location.search ).toBe( '' );
		expect( title() ).toHaveTextContent( 'Employees' );
		expect( highlighted() ).toEqual( [ 'Employees' ] );
	} );

	it( 'opens an employee’s activity in place, and the whole log from the sidebar', async () => {
		const user = userEvent.setup();
		renderApp();

		const row = await rowFor( 'Rina Islam' );
		await user.click(
			within( row ).getByRole( 'button', {
				name: 'Actions for Rina Islam',
			} )
		);
		expect(
			leftToBrowser(
				within( row ).getByRole( 'link', { name: 'View activity' } )
			)
		).toBe( false );

		const filter = await screen.findByRole( 'combobox', {
			name: 'Filter by employee',
		} );
		expect( filter ).toHaveValue( '7' );
		expect( window.location.search ).toBe( '?view=activity&employee=7' );
		expect( title() ).toHaveTextContent( 'Activity log' );
		await waitFor( () =>
			expect( api.fetchActivity ).toHaveBeenLastCalledWith( {
				page: 1,
				employee: 7,
				per_page: 30,
			} )
		);

		leftToBrowser( sidebarLink( 'Activity log' ) );

		expect( window.location.search ).toBe( '?view=activity' );
		expect(
			screen.getByRole( 'combobox', { name: 'Filter by employee' } )
		).toHaveValue( '0' );
		await waitFor( () =>
			expect( api.fetchActivity ).toHaveBeenLastCalledWith( {
				page: 1,
				per_page: 30,
			} )
		);
	} );

	it( 'reloads the open view when its link is followed again', async () => {
		renderApp();
		await rowFor( 'Rina Islam' );
		const entries = window.history.length;

		expect( leftToBrowser( sidebarLink( 'Employees' ) ) ).toBe( false );

		await waitFor( () =>
			expect( api.fetchEmployees ).toHaveBeenCalledTimes( 2 )
		);
		expect( window.history.length ).toBe( entries );
		expect( title() ).toHaveFocus();
	} );

	it( 'leaves other clicks to the browser', async () => {
		config.views = allViews.filter( ( view ) => view.key !== 'roles' );
		renderApp();
		await rowFor( 'Rina Islam' );

		// A view you may not open gets the server's permission check.
		expect( leftToBrowser( sidebarLink( 'Roles' ) ) ).toBe( true );
		// Another dashboard page.
		expect( leftToBrowser( sidebarLink( 'Products' ) ) ).toBe( true );
		// A new tab or window.
		expect(
			leftToBrowser( sidebarLink( 'Activity log' ), { ctrlKey: true } )
		).toBe( true );
		expect(
			leftToBrowser( sidebarLink( 'Activity log' ), { metaKey: true } )
		).toBe( true );
		// The expanded sidebar's Team item opens its submenu (global.js).
		expect( leftToBrowser( sidebarLink( 'Team' ) ) ).toBe( true );

		expect( window.location.search ).toBe( '' );
		expect( title() ).toHaveTextContent( 'Employees' );
	} );

	it( 'follows the Team item and the breadcrumb in place', async () => {
		window.history.replaceState( null, '', `${ base }?view=roles` );
		shell.classList.add( 'storesuite-sidebar-collapsed' );
		renderApp();
		await screen.findByText( 'Packers' );

		// The collapsed sidebar's Team item is a plain link.
		expect( leftToBrowser( sidebarLink( 'Team' ) ) ).toBe( false );
		expect( await rowFor( 'Rina Islam' ) ).toBeInTheDocument();
		expect( window.location.search ).toBe( '' );

		leftToBrowser( sidebarLink( 'Roles' ) );
		await screen.findByText( 'Packers' );
		expect(
			leftToBrowser(
				within(
					screen.getByRole( 'navigation', { name: 'Breadcrumb' } )
				).getByRole( 'link', { name: 'Team' } )
			)
		).toBe( false );
		expect( await rowFor( 'Rina Islam' ) ).toBeInTheDocument();
	} );

	it( 'lists an employee added in place in the activity log filter', async () => {
		const user = userEvent.setup();
		api.createEmployee.mockResolvedValue(
			employee( {
				id: 11,
				name: 'Nia Rahman',
				email: 'nia@example.test',
			} )
		);
		renderApp();
		await rowFor( 'Rina Islam' );

		await user.click(
			screen.getByRole( 'button', { name: 'Add employee' } )
		);
		const dialog = screen.getByRole( 'dialog', { name: 'Add employee' } );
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
		await findNotice( /Employee added/ );

		leftToBrowser( sidebarLink( 'Activity log' ) );

		const filter = await screen.findByRole( 'combobox', {
			name: 'Filter by employee',
		} );
		expect(
			within( filter )
				.getAllByRole( 'option' )
				.map( ( option ) => option.textContent )
		).toEqual( [
			'All employees',
			'Nia Rahman',
			'Rina Islam',
			'Tomas Packer',
		] );
	} );
} );
