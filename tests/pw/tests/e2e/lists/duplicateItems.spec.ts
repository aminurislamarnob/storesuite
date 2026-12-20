import { randomUUID } from 'node:crypto';
import type { APIRequestContext, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { adminAuth, apiContext, parseJson } from '../../../utils/apiUtils';
import { dashboardPath } from '../../../utils/testData';
import { openRowActions } from '../../../utils/listRows';

/**
 * The "Duplicate" row action on products and coupons. Each test duplicates
 * an item of its own and removes it and its copies afterwards, so the seeded
 * rows other specs look up stay unique.
 */

type Kind = 'products' | 'coupons';

/** Create an item and return its ID. */
async function create( api: APIRequestContext, kind: Kind, data: Record< string, unknown > ): Promise< number > {
	const response = await api.post( `/wp-json/wc/v3/${ kind }`, { data } );
	expect( response.ok(), await response.text() ).toBe( true );
	return ( await parseJson< { id: number } >( response ) ).id;
}

/** Choose Duplicate on the one listed row that `match` finds, and return the ID of the copy it opens. */
async function duplicate( page: Page, kind: Kind, match: string ): Promise< number > {
	const editPage = kind === 'products' ? /\/edit-product\/(\d+)/ : /\/edit-coupon\/(\d+)/;
	await page.goto( `${ dashboardPath }/${ kind }/?search_by=${ encodeURIComponent( match ) }` );
	const row = await openRowActions( page, page.getByRole( 'link', { name: match, exact: true } ) );
	await row.getByRole( 'button', { name: 'Duplicate', exact: true } ).click();
	await page.waitForURL( editPage );
	return Number( page.url().match( editPage )?.[ 1 ] );
}

for ( const { who, state } of [
	{ who: 'a store owner', state: MANAGER_STATE },
	{ who: 'Shop Manager staff', state: STAFF_STATES.shopManager },
] ) {
	test.describe( who, () => {
		test.use( { storageState: state } );

		test( 'duplicates a product and lands on the draft copy', async ( { page } ) => {
			const api = await apiContext( adminAuth() );
			const name = `Duplicate ${ randomUUID() }`;
			const sku = `DUP-${ randomUUID() }`;
			const ids = [ await create( api, 'products', { name, sku, type: 'simple', regular_price: '10' } ) ];

			try {
				ids.push( await duplicate( page, 'products', name ) );

				await expect( page.locator( '#product_title' ) ).toHaveValue( `${ name } (Copy)` );
				const copy = await parseJson< { status: string; sku: string; regular_price: string } >(
					await api.get( `/wp-json/wc/v3/products/${ ids[ 1 ] }` )
				);
				expect( copy.status ).toBe( 'draft' );
				expect( copy.regular_price ).toBe( '10' );
				expect( copy.sku ).not.toBe( sku );
			} finally {
				for ( const id of ids ) {
					await api.delete( `/wp-json/wc/v3/products/${ id }?force=true` );
				}
				await api.dispose();
			}
		} );

		test( 'duplicates a coupon twice and gets two codes', async ( { page } ) => {
			const api = await apiContext( adminAuth() );
			const code = `dup-${ randomUUID() }`;
			const ids = [ await create( api, 'coupons', { code, amount: '15', discount_type: 'percent' } ) ];

			try {
				ids.push( await duplicate( page, 'coupons', code ) );
				await expect( page.locator( '#coupon_code' ) ).toHaveValue( `${ code }-copy` );

				ids.push( await duplicate( page, 'coupons', code ) );
				await expect( page.locator( '#coupon_code' ) ).toHaveValue( `${ code }-copy-2` );

				await page.goto( `${ dashboardPath }/coupons/?search_by=${ code }` );
				const copy = page.getByRole( 'row' ).filter( {
					has: page.getByRole( 'link', { name: `${ code }-copy`, exact: true } ),
				} );
				await expect( copy ).toContainText( 'Draft' );
				await expect( copy ).toContainText( '15%' );
			} finally {
				for ( const id of ids ) {
					await api.delete( `/wp-json/wc/v3/coupons/${ id }?force=true` );
				}
				await api.dispose();
			}
		} );
	} );
}

test.describe( 'when the item cannot be duplicated', () => {
	test.use( { storageState: MANAGER_STATE } );

	test( 'the reason is shown and the list stays open', async ( { page } ) => {
		const api = await apiContext( adminAuth() );
		const name = `Duplicate ${ randomUUID() }`;
		const id = await create( api, 'products', { name, type: 'simple', regular_price: '10' } );

		try {
			await page.goto( `${ dashboardPath }/products/?search_by=${ encodeURIComponent( name ) }` );
			const listUrl = page.url();
			const row = await openRowActions( page, page.getByRole( 'link', { name, exact: true } ) );
			// Somebody else deletes the product while the list is open.
			await api.delete( `/wp-json/wc/v3/products/${ id }?force=true` );
			await row.getByRole( 'button', { name: 'Duplicate', exact: true } ).click();

			await expect( page.locator( '.swal2-popup' ) ).toContainText( 'Product not found' );
			await expect( page ).toHaveURL( listUrl );
		} finally {
			await api.delete( `/wp-json/wc/v3/products/${ id }?force=true` );
			await api.dispose();
		}
	} );
} );
