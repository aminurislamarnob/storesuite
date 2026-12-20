import type { Locator } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { STAFF_STATES } from '../../../utils/authStates';
import { dashboardPath, seed, staff } from '../../../utils/testData';
import { listRow, openRowActions } from '../../../utils/listRows';

/**
 * The four ready-made staff roles (Employee Manager): each sees the dashboard
 * areas it may view, only the Add / Edit / Delete / Refund controls it holds,
 * and "Permission denied" on a page it may not open.
 *
 * Customers has no control on its list (its edit controls are on a customer's
 * profile), so it is covered by the sidebar and the denied pages only.
 */

type Role = Exclude<keyof typeof staff, 'analyticsOnly'>;

/** Which list controls a role holds in an area; `false` means no access at all. */
type Controls = false | { add: boolean; edit: boolean; delete: boolean };

const ALL: Controls = { add: true, edit: true, delete: true };
const VIEW: Controls = { add: false, edit: false, delete: false };

/** Sidebar item titles, without a count badge such as the reviews waiting for approval. */
const MENU_TITLES = '.storesuite-dashboard-menu > li > a > span:not(.storesuite-menu-count)';

/** The term and attribute lists: page, Add button, and a row that is always there. */
const TERM_LISTS = [
	{ area: 'categories', endpoint: 'categories', add: 'Add Category', row: 'Uncategorized' },
	{ area: 'tags', endpoint: 'tags', add: 'Add Tag', row: '' },
	{ area: 'brands', endpoint: 'brands', add: 'Add Brand', row: '' },
	{ area: 'attributes', endpoint: 'attributes', add: 'Add Attribute', row: '' },
] as const;

const ROLES: Record<
	Role,
	{
		sidebar: string[];
		products: Controls;
		orders: Controls;
		coupons: Controls;
		/** Categories, tags, brands and attributes: every ready-made role holds the same on all four. */
		terms: Controls;
		/** `null` means no access; otherwise whether the role may change stock. */
		inventoryEdit: boolean | null;
		/** `null` means no access; otherwise whether the role may add employees. */
		teamAdd: boolean | null;
		refund: boolean;
		/** Whether the role may export orders. */
		orderExport: boolean;
		denied: string[];
	}
> = {
	shopManager: {
		sidebar: [ 'Dashboard', 'Products', 'Orders', 'Coupons', 'Reviews', 'Analytics', 'Customers', 'Inventory', 'History', 'Team', 'Account', 'Visit Home', 'Logout' ],
		products: ALL,
		orders: ALL,
		coupons: ALL,
		terms: ALL,
		inventoryEdit: true,
		teamAdd: true,
		refund: true,
		orderExport: true,
		// The role holds every dashboard permission; notifications stay with store owners.
		denied: [ 'notifications' ],
	},
	productEditor: {
		sidebar: [ 'Dashboard', 'Products', 'Reviews', 'Inventory', 'Account', 'Visit Home', 'Logout' ],
		products: ALL,
		orders: false,
		coupons: false,
		terms: ALL,
		inventoryEdit: true,
		teamAdd: null,
		refund: false,
		orderExport: false,
		denied: [ 'orders', 'coupons', 'edit-history', 'employees' ],
	},
	orderFulfiller: {
		sidebar: [ 'Dashboard', 'Orders', 'Account', 'Visit Home', 'Logout' ],
		products: false,
		orders: { add: false, edit: true, delete: false },
		coupons: false,
		terms: false,
		inventoryEdit: null,
		teamAdd: null,
		refund: false,
		orderExport: false,
		denied: [ 'products', 'categories', 'attributes', 'inventory', 'reviews', 'edit-history', 'add-new-order', 'coupons' ],
	},
	readOnly: {
		sidebar: [ 'Dashboard', 'Products', 'Orders', 'Coupons', 'Reviews', 'Analytics', 'Customers', 'Inventory', 'History', 'Account', 'Visit Home', 'Logout' ],
		products: VIEW,
		orders: VIEW,
		coupons: VIEW,
		terms: VIEW,
		inventoryEdit: false,
		teamAdd: null,
		refund: false,
		orderExport: false,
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

for ( const [ key, role ] of Object.entries( ROLES ) as [ Role, ( typeof ROLES )[ Role ] ][] ) {
	test.describe( `${ staff[ key ].role } staff`, () => {
		test.use( { storageState: STAFF_STATES[ key ] } );

		test( 'see exactly the areas they can view in the sidebar', async ( { page } ) => {
			await page.goto( `${ dashboardPath }/` );

			const sidebar = page.getByRole( 'navigation', { name: 'Store dashboard navigation' } );
			await expect( sidebar.locator( MENU_TITLES ) ).toHaveText( role.sidebar );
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
				await expectShown( row.getByRole( 'button', { name: 'Duplicate', exact: true } ), products.add );
				await expectShown( row.getByRole( 'button', { name: 'Delete', exact: true } ), products.delete );

				const exportButton = page.getByRole( 'button', { name: 'Export', exact: true } );
				await expectShown( exportButton, products.edit );
				if ( products.edit ) {
					await exportButton.click();
					await expect( page.getByRole( 'dialog', { name: 'Export products to a CSV file' } ) ).toBeVisible();
				}
			}

			const orders = role.orders;
			if ( orders ) {
				await page.goto( `${ dashboardPath }/orders/?order_status=processing` );
				await expectShown( page.getByRole( 'link', { name: 'Add Order', exact: true } ), orders.add );
				await expectShown( page.getByRole( 'button', { name: 'Export', exact: true } ), role.orderExport );

				// Status changes need edit; moving to the trash needs delete; the
				// export needs export. With none of them there is no bulk menu and
				// nothing to select rows for.
				const hasBulk = orders.edit || orders.delete || role.orderExport;
				const bulk = page.getByRole( 'combobox', { name: 'Bulk actions' } );
				await expectShown( bulk, hasBulk );
				await expectOffered( bulk.locator( 'option', { hasText: 'Change status to completed' } ), orders.edit );
				await expectOffered( bulk.locator( 'option', { hasText: 'Move to Trash' } ), orders.delete );
				await expectOffered( bulk.locator( 'option', { hasText: 'Export' } ), role.orderExport );
				await expectShown( listRow( page, seed.orderCustomer ).getByRole( 'checkbox' ), hasBulk );

				const row = await openRowActions( page, seed.orderCustomer );
				await expect( row.getByRole( 'link', { name: 'View', exact: true } ) ).toBeVisible();
				await expectShown( row.getByRole( 'link', { name: 'Edit', exact: true } ), orders.edit );
			}

			const coupons = role.coupons;
			if ( coupons ) {
				await page.goto( `${ dashboardPath }/coupons/` );
				await expectShown( page.getByRole( 'link', { name: 'Add Coupon', exact: true } ), coupons.add );
				await expectShown( page.getByRole( 'combobox', { name: 'Bulk actions' } ), coupons.edit || coupons.delete );
				await expectShown( listRow( page, seed.coupon ).getByRole( 'checkbox' ), coupons.edit || coupons.delete );
				// Edit, Duplicate and Delete are a coupon row's only actions, so view-only has no column for them.
				const hasRowActions = coupons.add || coupons.edit || coupons.delete;
				await expectShown( page.getByRole( 'columnheader', { name: 'Actions', exact: true } ), hasRowActions );

				if ( hasRowActions ) {
					const row = await openRowActions( page, seed.coupon );
					await expectShown( row.getByRole( 'link', { name: 'Edit', exact: true } ), coupons.edit );
					await expectShown( row.getByRole( 'button', { name: 'Duplicate', exact: true } ), coupons.add );
					await expectShown( row.getByRole( 'button', { name: 'Delete', exact: true } ), coupons.delete );
				} else {
					// A coupon row has no View action, so there is no menu at all.
					const row = listRow( page, seed.coupon );
					await expect( row ).toBeVisible();
					await expect( row.getByRole( 'button', { name: /^Actions for / } ) ).toHaveCount( 0 );
				}
			}
		} );

		if ( role.orders && role.orders.edit ) {
			test( `${ role.refund ? 'see' : 'do not see' } Refund on an order they can edit`, async ( { page } ) => {
				await page.goto( `${ dashboardPath }/orders/?order_status=processing` );
				const row = await openRowActions( page, seed.orderCustomer );
				await row.getByRole( 'link', { name: 'Edit', exact: true } ).click();

				await expect( page.getByRole( 'button', { name: 'Update Order', exact: true } ) ).toBeVisible();
				await expectShown( page.getByRole( 'button', { name: 'Refund', exact: true } ), role.refund );
			} );
		}

		if ( role.terms ) {
			const terms = role.terms;

			test( 'see only the category, tag, brand and attribute controls they hold', async ( { page } ) => {
				for ( const list of TERM_LISTS ) {
					await page.goto( `${ dashboardPath }/${ list.endpoint }/` );
					await expect( page.getByRole( 'table' ), list.area ).toBeVisible();
					await expectShown( page.getByRole( 'link', { name: list.add, exact: true } ), terms.add );

					if ( list.row ) {
						// The name opens the edit form only with edit; delete brings the bulk menu.
						const row = listRow( page, list.row );
						await expect( row, list.area ).toBeVisible();
						await expectShown( row.getByRole( 'link', { name: list.row, exact: true } ), terms.edit );
						await expectShown( page.getByRole( 'combobox', { name: 'Bulk actions' } ), terms.delete );
						await expectShown( row.getByRole( 'checkbox' ), terms.delete );
					}
				}
			} );
		}

		if ( role.inventoryEdit !== null ) {
			const canEdit = role.inventoryEdit;

			test( `${ canEdit ? 'can' : 'cannot' } change stock on the inventory list`, async ( { page } ) => {
				await page.goto( `${ dashboardPath }/inventory/?search_by=${ seed.products.hoodie.sku }` );

				const row = listRow( page, seed.products.hoodie.sku );
				await expect( row ).toBeVisible();
				await expectShown( row.getByRole( 'spinbutton', { name: 'Stock quantity' } ), canEdit );
				await expectShown( row.getByRole( 'button', { name: 'Save', exact: true } ), canEdit );
				await expectShown( page.getByRole( 'combobox', { name: 'Bulk action' } ), canEdit );
			} );
		}

		if ( role.teamAdd !== null ) {
			const canAdd = role.teamAdd;

			test( `${ canAdd ? 'can' : 'cannot' } add employees on the Team page`, async ( { page } ) => {
				await page.goto( `${ dashboardPath }/employees/` );

				await expect( listRow( page, staff[ key ].username ) ).toBeVisible();
				await expectShown( page.getByRole( 'button', { name: 'Add employee', exact: true } ), canAdd );
			} );
		}

		test( 'are told "Permission denied" on pages they may not open', async ( { page } ) => {
			for ( const endpoint of role.denied ) {
				await page.goto( `${ dashboardPath }/${ endpoint }/` );

				await expect( page.getByRole( 'heading', { name: 'Permission denied' } ), endpoint ).toBeVisible();
				// The refusal sits inside the dashboard, so the role can move on.
				const sidebar = page.getByRole( 'navigation', { name: 'Store dashboard navigation' } );
				await expect( sidebar.locator( MENU_TITLES ), endpoint ).toHaveText( role.sidebar );
			}
		} );
	} );
}


test.describe( 'Analytics Only staff', () => {
	test.use( { storageState: STAFF_STATES.analyticsOnly } );

	test( 'see only aggregate Analytics tabs', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/analytics/` );
		const navigation = page.getByRole( 'navigation', { name: 'Store dashboard navigation' } );
		await expect( navigation.locator( 'a[href*="report=overview"]' ) ).toHaveCount( 1 );
		await expect( navigation.locator( 'a[href*="report=revenue"]' ) ).toHaveCount( 1 );

		for ( const report of [ 'customers', 'orders', 'coupons', 'downloads' ] ) {
			await expect( navigation.locator( `a[href*="report=${ report }"]` ) ).toHaveCount( 0 );
		}
	} );
	test( 'see only aggregate leaderboards on the dashboard and in Analytics', async ( { page } ) => {
		for ( const url of [ `${ dashboardPath }/`, `${ dashboardPath }/analytics/` ] ) {
			await page.goto( url );
			await expect( page.getByRole( 'heading', { name: /Top products - Items sold/i } ) ).toBeVisible();
			await expect( page.getByRole( 'heading', { name: /Top categories - Items sold/i } ) ).toBeVisible();
			await expect( page.getByRole( 'heading', { name: /Top customers - Total Spend/i } ) ).toHaveCount( 0 );
			await expect( page.getByRole( 'heading', { name: /Top coupons - Number of Orders/i } ) ).toHaveCount( 0 );
		}
	} );

} );
