import type { Locator, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { STAFF_STATES } from '../../../utils/authStates';
import { dashboardPath, seed, staff } from '../../../utils/testData';

/**
 * The four ready-made staff roles (Employee Manager): each sees the dashboard
 * areas it may view, only the Add / Edit / Delete / Refund controls it holds,
 * and "Permission denied" on a page it may not open.
 */

type Role = keyof typeof staff;

/** Which list controls a role holds in an area; `false` means no access at all. */
type Controls = false | { add: boolean; edit: boolean; delete: boolean };

const ALL: Controls = { add: true, edit: true, delete: true };
const VIEW: Controls = { add: false, edit: false, delete: false };

const ROLES: Record<
	Role,
	{
		sidebar: string[];
		products: Controls;
		orders: Controls;
		coupons: Controls;
		refund: boolean;
		denied: string[];
	}
> = {
	shopManager: {
		sidebar: [ 'Dashboard', 'Products', 'Orders', 'Coupons', 'Analytics', 'Customers', 'Inventory', 'Team', 'Account', 'Visit Home', 'Logout' ],
		products: ALL,
		orders: ALL,
		coupons: ALL,
		refund: true,
		// The role holds every dashboard permission; notifications stay with store owners.
		denied: [ 'notifications' ],
	},
	productEditor: {
		sidebar: [ 'Dashboard', 'Products', 'Inventory', 'Account', 'Visit Home', 'Logout' ],
		products: ALL,
		orders: false,
		coupons: false,
		refund: false,
		denied: [ 'orders', 'coupons', 'employees' ],
	},
	orderFulfiller: {
		sidebar: [ 'Dashboard', 'Orders', 'Account', 'Visit Home', 'Logout' ],
		products: false,
		orders: { add: false, edit: true, delete: false },
		coupons: false,
		refund: false,
		denied: [ 'products', 'add-new-order', 'coupons' ],
	},
	readOnly: {
		sidebar: [ 'Dashboard', 'Products', 'Orders', 'Coupons', 'Analytics', 'Customers', 'Inventory', 'Account', 'Visit Home', 'Logout' ],
		products: VIEW,
		orders: VIEW,
		coupons: VIEW,
		refund: false,
		denied: [ 'add-new-product', 'add-new-order', 'add-new-coupon', 'employees' ],
	},
};

/**
 * Assert a control is present or absent.
 *
 * @param control The control.
 * @param shown   Whether the role holds it.
 */
async function expectShown( control: Locator, shown: boolean ) {
	if ( shown ) {
		await expect( control ).toBeVisible();
	} else {
		await expect( control ).toHaveCount( 0 );
	}
}

/**
 * Assert a select option is offered or not (options of a closed select are
 * never "visible", so count them).
 *
 * @param option The option.
 * @param shown  Whether the role holds it.
 */
async function expectOffered( option: Locator, shown: boolean ) {
	await expect( option ).toHaveCount( shown ? 1 : 0 );
}

/**
 * Open a row's action menu and return the row.
 *
 * @param page  The page.
 * @param match Text that identifies the row.
 */
async function openRowActions( page: Page, match: Locator | string ) {
	const row = page.getByRole( 'row' ).filter( typeof match === 'string' ? { hasText: match } : { has: match } );
	await row.getByRole( 'button', { name: /^Actions for / } ).click();
	return row;
}

for ( const [ key, role ] of Object.entries( ROLES ) as [ Role, ( typeof ROLES )[ Role ] ][] ) {
	test.describe( `${ staff[ key ].role } staff`, () => {
		test.use( { storageState: STAFF_STATES[ key ] } );

		test( 'see exactly the areas they can view in the sidebar', async ( { page } ) => {
			await page.goto( `${ dashboardPath }/` );

			const sidebar = page.getByRole( 'navigation', { name: 'Store dashboard navigation' } );
			await expect( sidebar.locator( '.storesuite-dashboard-menu > li > a' ) ).toHaveText( role.sidebar );
		} );

		test( 'see only the product, order and coupon controls they hold', async ( { page } ) => {
			const products = role.products;
			if ( products ) {
				const name = seed.products.hoodie.name;
				await page.goto( `${ dashboardPath }/products/?search_by=${ encodeURIComponent( name ) }` );
				await expectShown( page.getByRole( 'link', { name: 'Add Product', exact: true } ), products.add );

				const row = await openRowActions( page, page.getByRole( 'link', { name, exact: true } ) );
				await expect( row.getByRole( 'link', { name: 'View', exact: true } ) ).toBeVisible();
				await expectShown( row.getByRole( 'link', { name: 'Edit', exact: true } ), products.edit );
				await expectShown( row.getByRole( 'button', { name: 'Quick edit', exact: true } ), products.edit );
				await expectShown( row.getByRole( 'button', { name: 'Delete', exact: true } ), products.delete );
			}

			const orders = role.orders;
			if ( orders ) {
				await page.goto( `${ dashboardPath }/orders/?order_status=processing` );
				await expectShown( page.getByRole( 'link', { name: 'Add Order', exact: true } ), orders.add );

				// Status changes need edit; moving to the trash needs delete.
				const bulk = page.getByRole( 'combobox', { name: 'Bulk actions' } );
				await expectOffered( bulk.locator( 'option[value="mark_completed"]' ), orders.edit );
				await expectOffered( bulk.locator( 'option[value="trash"]' ), orders.delete );

				const row = await openRowActions( page, 'Alice Tester' );
				await expect( row.getByRole( 'link', { name: 'View', exact: true } ) ).toBeVisible();
				await expectShown( row.getByRole( 'link', { name: 'Edit', exact: true } ), orders.edit );
			}

			const coupons = role.coupons;
			if ( coupons ) {
				await page.goto( `${ dashboardPath }/coupons/` );
				await expectShown( page.getByRole( 'link', { name: 'Add Coupon', exact: true } ), coupons.add );

				if ( coupons.edit || coupons.delete ) {
					const row = await openRowActions( page, seed.coupon );
					await expectShown( row.getByRole( 'link', { name: 'Edit', exact: true } ), coupons.edit );
					await expectShown( row.getByRole( 'button', { name: 'Delete', exact: true } ), coupons.delete );
				} else {
					// A coupon row has no View action, so there is no menu at all.
					const row = page.getByRole( 'row' ).filter( { hasText: seed.coupon } );
					await expect( row ).toBeVisible();
					await expect( row.getByRole( 'button', { name: /^Actions for / } ) ).toHaveCount( 0 );
				}
			}
		} );

		if ( role.orders && role.orders.edit ) {
			test( `${ role.refund ? 'see' : 'do not see' } Refund on an order they can edit`, async ( { page } ) => {
				await page.goto( `${ dashboardPath }/orders/?order_status=processing` );
				const row = await openRowActions( page, 'Alice Tester' );
				await row.getByRole( 'link', { name: 'Edit', exact: true } ).click();

				await expect( page.locator( '#woocommerce-order-items' ) ).toBeVisible();
				await expectShown( page.getByRole( 'button', { name: 'Refund', exact: true } ), role.refund );
			} );
		}

		test( 'are told "Permission denied" on pages they may not open', async ( { page } ) => {
			for ( const endpoint of role.denied ) {
				await page.goto( `${ dashboardPath }/${ endpoint }/` );

				await expect( page.getByRole( 'heading', { name: 'Permission denied' } ), endpoint ).toBeVisible();
				// The refusal sits inside the dashboard, so the role can move on.
				const sidebar = page.getByRole( 'navigation', { name: 'Store dashboard navigation' } );
				await expect( sidebar.locator( '.storesuite-dashboard-menu > li > a' ), endpoint ).toHaveText( role.sidebar );
			}
		} );
	} );
}
