import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { adminAuth, apiContext, createProductViaApi, parseJson } from '../../../utils/apiUtils';
import { dashboardPath, seed } from '../../../utils/testData';

/**
 * The Orders filter drawer's shipping method and coupon fields, both matched
 * through the order's line items.
 */

/**
 * Create a processing order with a shipping line and, when given, a coupon.
 *
 * @param productId Product on the order.
 * @param method    Shipping method ID.
 * @param coupon    Coupon code.
 */
async function createShippedOrder( productId: number, method: string, coupon?: string ): Promise< number > {
	const api = await apiContext( adminAuth() );
	const response = await api.post( '/wp-json/wc/v3/orders', {
		data: {
			status: 'processing',
			billing: { first_name: 'Filter', last_name: 'Check' },
			line_items: [ { product_id: productId, quantity: 1 } ],
			shipping_lines: [ { method_id: method, method_title: 'Delivery', total: '5' } ],
			coupon_lines: coupon ? [ { code: coupon } ] : [],
		},
	} );
	expect( response.ok(), await response.text() ).toBe( true );
	const { id } = await parseJson< { id: number } >( response );
	await api.dispose();

	return id;
}

const orderLink = ( page: Page, id: number ) => page.getByRole( 'link', { name: `#${ id }`, exact: true } );

const openDrawer = async ( page: Page ) => {
	await page.getByRole( 'button', { name: 'Filter', exact: true } ).click();
	const drawer = page.getByRole( 'dialog', { name: 'Filter Orders', exact: true } );

	return {
		shipping: drawer.getByRole( 'combobox', { name: 'Shipping Method', exact: true } ),
		coupon: drawer.getByRole( 'textbox', { name: 'Coupon Used', exact: true } ),
		apply: drawer.getByRole( 'button', { name: 'Apply Filters' } ),
		reset: drawer.getByRole( 'link', { name: 'Reset', exact: true } ),
	};
};

let pickupWithCoupon: number;
let pickup: number;
let flatRateWithCoupon: number;

test.beforeAll( async () => {
	const productId = await createProductViaApi( 'Order filter product' );
	pickupWithCoupon = await createShippedOrder( productId, 'local_pickup', seed.coupon );
	pickup = await createShippedOrder( productId, 'local_pickup' );
	flatRateWithCoupon = await createShippedOrder( productId, 'flat_rate', seed.coupon );
} );

test.describe( 'as a store owner', () => {
	test.use( { storageState: MANAGER_STATE } );

	test( 'the list is narrowed by shipping method and by coupon, and reset', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/` );

		let drawer = await openDrawer( page );
		await drawer.shipping.selectOption( 'local_pickup' );
		await drawer.apply.click();
		await expect( page ).toHaveURL( ( url ) => url.searchParams.get( 'shipping_method' ) === 'local_pickup' );
		await expect( orderLink( page, pickup ) ).toBeVisible();
		await expect( orderLink( page, pickupWithCoupon ) ).toBeVisible();
		await expect( orderLink( page, flatRateWithCoupon ) ).toHaveCount( 0 );

		// The chosen method is still there, and a coupon typed in capitals narrows it further.
		drawer = await openDrawer( page );
		await expect( drawer.shipping ).toHaveValue( 'local_pickup' );
		await drawer.coupon.fill( seed.coupon.toUpperCase() );
		await drawer.apply.click();
		await expect( orderLink( page, pickupWithCoupon ) ).toBeVisible();
		await expect( orderLink( page, pickup ) ).toHaveCount( 0 );
		await expect( orderLink( page, flatRateWithCoupon ) ).toHaveCount( 0 );

		drawer = await openDrawer( page );
		await expect( drawer.coupon ).toHaveValue( seed.coupon );
		await drawer.reset.click();
		await expect( page ).toHaveURL( ( url ) => ! url.searchParams.has( 'coupon_code' ) );
		await expect( orderLink( page, flatRateWithCoupon ) ).toBeVisible();
	} );

	test( 'a part of a coupon code finds nothing', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/` );

		const drawer = await openDrawer( page );
		await drawer.coupon.fill( seed.coupon.slice( 0, -1 ) );
		await drawer.apply.click();
		await expect( page.getByText( 'No order found!' ) ).toBeVisible();
	} );

	test( 'the drawer keeps the active search', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/?search_by=${ pickup }&search-filter=order_id` );

		const drawer = await openDrawer( page );
		await drawer.shipping.selectOption( 'flat_rate' );
		await drawer.apply.click();
		await expect( page ).toHaveURL(
			( url ) =>
				url.searchParams.get( 'search_by' ) === String( pickup ) &&
				url.searchParams.get( 'search-filter' ) === 'order_id' &&
				url.searchParams.get( 'shipping_method' ) === 'flat_rate'
		);
		await expect( page.getByRole( 'textbox', { name: 'Search Order' } ) ).toHaveValue( String( pickup ) );
		await expect( orderLink( page, flatRateWithCoupon ) ).toHaveCount( 0 );
	} );

	test( 'an unknown shipping method and an empty code in the address are ignored', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/?shipping_method=teleport&coupon_code=` );

		await expect( orderLink( page, flatRateWithCoupon ) ).toBeVisible();
		await expect( orderLink( page, pickup ) ).toBeVisible();
	} );
} );

test.describe( 'as staff without Coupons view', () => {
	test.use( { storageState: STAFF_STATES.orderFulfiller } );

	test( 'the coupon filter is a typed code', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/` );

		const drawer = await openDrawer( page );
		await expect( drawer.coupon ).toHaveValue( '' );
		await drawer.coupon.fill( seed.coupon );
		await drawer.apply.click();
		await expect( orderLink( page, pickupWithCoupon ) ).toBeVisible();
		await expect( orderLink( page, pickup ) ).toHaveCount( 0 );
	} );
} );
