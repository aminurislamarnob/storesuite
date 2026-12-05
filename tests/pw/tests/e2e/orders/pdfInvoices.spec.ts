import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { STAFF_STATES } from '../../../utils/authStates';
import { isPluginActive } from '../../../utils/apiUtils';
import { dashboardPath } from '../../../utils/testData';

/**
 * PDF invoice documents for staff who may only view orders (the Read Only
 * role): the Documents card lists each document, and every link is served by
 * the invoice plugin instead of its "not allowed" page. Each plugin's test
 * skips when that plugin is not active.
 */
const PLUGINS = [
	{
		name: 'PDF Invoices & Packing Slips',
		slug: 'woocommerce-pdf-invoices-packing-slips',
		link: 'generate_wpo_wcpdf',
	},
	{
		name: 'WebToffee',
		slug: 'print-invoices-packing-slip-labels-for-woocommerce',
		link: 'print_packinglist',
	},
];

/** Text each plugin prints when it refuses a document request. */
const REFUSALS = /sufficient permissions|not allowed|not yours|Access denied/i;

test.use( { storageState: STAFF_STATES.readOnly } );

/**
 * Open the details page of the seeded "Alice Tester" order.
 *
 * @param page The page.
 */
async function openSeededOrder( page: Page ) {
	await page.goto( `${ dashboardPath }/orders/?order_status=processing` );
	const row = page.getByRole( 'row' ).filter( { hasText: 'Alice Tester' } );
	await row.getByRole( 'button', { name: /^Actions for / } ).click();
	await row.getByRole( 'link', { name: 'View', exact: true } ).click();
}

for ( const plugin of PLUGINS ) {
	test( `view-only staff open every ${ plugin.name } document`, async ( { page } ) => {
		test.skip( ! ( await isPluginActive( plugin.slug ) ), `${ plugin.name } is not active on this site.` );

		await openSeededOrder( page );
		const links = page.locator( `.storesuite-order-documents a[href*="${ plugin.link }"]` );
		await expect( links.first() ).toBeVisible();

		const hrefs = await links.evaluateAll( ( anchors ) => anchors.map( ( a ) => ( a as HTMLAnchorElement ).href ) );
		for ( const href of hrefs ) {
			const response = await page.request.get( href );
			const type = response.headers()[ 'content-type' ] ?? '';

			expect( response.status(), href ).toBe( 200 );
			if ( type.includes( 'pdf' ) ) {
				expect( ( await response.body() ).subarray( 0, 5 ).toString(), href ).toBe( '%PDF-' );
			} else {
				// Print links return a printable HTML page.
				expect( type, href ).toContain( 'text/html' );
				expect( await response.text(), href ).not.toMatch( REFUSALS );
			}
		}
	} );
}
