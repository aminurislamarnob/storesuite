import { readFile } from 'node:fs/promises';
import type { Locator, Page } from '@playwright/test';
import { dashboardPath } from '../../../utils/testData';

export const inventoryPath = `${ dashboardPath }/inventory/`;

/**
 * Page object for the Inventory Manager screen: the stock list and, under
 * `?view=log`, the movement log.
 */
export class InventoryPage {
	readonly page: Page;
	readonly stockTable: Locator;
	readonly statusFilter: Locator;
	readonly exportButton: Locator;
	readonly log: Locator;
	readonly logProductFilter: Locator;

	constructor( page: Page ) {
		this.page = page;
		this.stockTable = page.getByRole( 'table', { name: 'Inventory stock' } );
		this.statusFilter = page.getByRole( 'combobox', { name: 'Filter by stock status' } );
		this.exportButton = page.getByRole( 'button', { name: 'Export CSV' } );
		// The log view's only table. Its "Movement log" scroll region is
		// there only while the table is wider than the screen.
		this.log = page.getByRole( 'table' );
		this.logProductFilter = page.getByRole( 'group', { name: 'Product filter' } );
	}

	/**
	 * Open the stock list.
	 *
	 * @param query Query args, such as `search_by`.
	 */
	async goto( query: Record< string, string > = {} ): Promise< void > {
		const search = new URLSearchParams( query ).toString();
		await this.page.goto( `${ inventoryPath }${ search ? `?${ search }` : '' }` );
	}

	/**
	 * A product's row in the stock list, found by its name.
	 *
	 * @param name Product name.
	 */
	stockRow( name: string ): Locator {
		return this.stockTable.getByRole( 'row' ).filter( {
			has: this.page.getByRole( 'link', { name, exact: true } ),
		} );
	}

	/** The product names of the stock list, top to bottom. */
	productNames(): Locator {
		return this.stockTable.locator( '.storesuite-stock-product-link' );
	}

	/**
	 * A sortable column heading of the stock list.
	 *
	 * @param name Heading text.
	 */
	sortHeading( name: 'Product' | 'Stock' ): Locator {
		return this.stockTable.getByRole( 'columnheader', { name, exact: true } );
	}

	/**
	 * Open a select and pick one of its options.
	 *
	 * @param select The select's combobox.
	 * @param option The option's text.
	 */
	async pick( select: Locator, option: string ): Promise< void > {
		await select.click();
		await this.page.getByRole( 'option', { name: option, exact: true } ).click();
	}

	/** The movement log's rows, newest first, without the heading row. */
	logRows(): Locator {
		return this.log.getByRole( 'row' ).filter( { has: this.page.getByRole( 'cell' ) } );
	}

	/**
	 * Click Export CSV and read the downloaded file, one array of cells
	 * per line.
	 */
	async exportCsv(): Promise< { filename: string; rows: string[][] } > {
		const download = this.page.waitForEvent( 'download' );
		await this.exportButton.click();
		const file = await download;

		return {
			filename: file.suggestedFilename(),
			rows: parseCsv( await readFile( await file.path(), 'utf8' ) ),
		};
	}
}

/**
 * Split CSV text into rows of cells: comma-separated, double quotes around
 * a cell that holds a comma, quote or line break, a doubled quote inside one.
 *
 * @param text CSV text.
 */
function parseCsv( text: string ): string[][] {
	const rows: string[][] = [];
	let row: string[] = [];
	let cell = '';
	let quoted = false;

	for ( let i = 0; i < text.length; i++ ) {
		const char = text[ i ];
		if ( quoted ) {
			if ( char === '"' && text[ i + 1 ] === '"' ) {
				cell += '"';
				i++;
			} else if ( char === '"' ) {
				quoted = false;
			} else {
				cell += char;
			}
		} else if ( char === '"' ) {
			quoted = true;
		} else if ( char === ',' ) {
			row.push( cell );
			cell = '';
		} else if ( char === '\n' || char === '\r' ) {
			if ( char === '\r' && text[ i + 1 ] === '\n' ) {
				i++;
			}
			row.push( cell );
			rows.push( row );
			row = [];
			cell = '';
		} else {
			cell += char;
		}
	}
	if ( cell !== '' || row.length ) {
		row.push( cell );
		rows.push( row );
	}

	return rows;
}
