import type { Locator, Page } from '@playwright/test';

/**
 * A dashboard list row, found by text in it or by an element it holds.
 *
 * @param page  The page.
 * @param match Text that identifies the row, or a locator inside it.
 */
export function listRow( page: Page, match: Locator | string ): Locator {
	return page.getByRole( 'row' ).filter( typeof match === 'string' ? { hasText: match } : { has: match } );
}

/**
 * Open a list row's action menu and return the row.
 *
 * @param page  The page.
 * @param match Text that identifies the row, or a locator inside it.
 */
export async function openRowActions( page: Page, match: Locator | string ): Promise< Locator > {
	const row = listRow( page, match );
	await row.getByRole( 'button', { name: /^Actions for / } ).click();
	return row;
}
