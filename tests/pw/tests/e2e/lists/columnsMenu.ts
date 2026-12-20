import type { Page, Response } from '@playwright/test';
import { dashboardPath } from '../../../utils/testData';

/** Open a list and find its column headers and its "Columns" menu. */
export async function openList( page: Page, endpoint: string, query = '' ) {
	await page.goto( `${ dashboardPath }/${ endpoint }/${ query }` );

	return {
		header: ( name: string ) => page.getByRole( 'columnheader', { name, exact: true } ),
		button: page.getByRole( 'button', { name: 'Columns', exact: true } ),
		menu: page.getByRole( 'group', { name: 'Columns to show' } ),
	};
}

/** Wait for the request that saves the column choice. */
export function columnsSaved( page: Page ): Promise< Response > {
	return page.waitForResponse(
		( response ) =>
			response.url().includes( 'admin-ajax.php' ) &&
			( response.request().postData() ?? '' ).includes( 'storesuite_save_list_columns' )
	);
}

/** Put a list back to showing every column. */
export async function showAllColumns( page: Page, endpoint: string ) {
	const { button, menu } = await openList( page, endpoint );
	const saved = columnsSaved( page );
	await button.click();
	await menu.getByRole( 'button', { name: 'Show all columns' } ).click();
	await saved;
}
