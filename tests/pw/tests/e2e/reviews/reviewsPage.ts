import type { Locator, Page } from '@playwright/test';
import { dashboardPath } from '../../../utils/testData';

/**
 * Page object for the dashboard Reviews page (Product Reviews module): the
 * rating summary, the status tabs and filters, the reviews table and the
 * review panel.
 */
export class ReviewsPage {
	readonly page: Page;
	readonly summary: Locator;
	readonly table: Locator;
	readonly productFilter: Locator;

	constructor( page: Page ) {
		this.page = page;
		this.summary = page.getByRole( 'region', { name: 'Rating summary' } );
		this.table = page.getByRole( 'table', { name: 'Product reviews' } );
		this.productFilter = page.getByRole( 'combobox', { name: 'Filter by product' } );
	}

	async goto( query = '' ): Promise< void > {
		await this.page.goto( `${ dashboardPath }/reviews/${ query }` );
	}

	/** Pick a product in the product filter. */
	async filterByProduct( name: string ): Promise< void > {
		await this.productFilter.click();
		await this.productFilter.fill( name );
		await this.page.getByRole( 'listbox', { name: 'Products' } ).getByRole( 'option', { name, exact: true } ).click();
	}

	/** A status tab; its name also carries the tab's count. */
	tab( label: 'All' | 'Pending' | 'Approved' | 'Spam' | 'Trash' ): Locator {
		return this.page.getByRole( 'tab', { name: new RegExp( `^${ label }\\s*\\d*$` ) } );
	}

	/** The list rows (not the header row). */
	rows(): Locator {
		return this.table.locator( 'tbody tr.storesuite-review-row' );
	}

	/** The list row of a review, by reviewer name. */
	row( reviewer: string ): Locator {
		return this.rows().filter( {
			has: this.page.getByRole( 'button', { name: reviewer, exact: true } ),
		} );
	}

	/** The review panel of a review, by reviewer name. */
	panel( reviewer: string ): Locator {
		return this.page.getByRole( 'dialog', { name: `Review by ${ reviewer }` } );
	}

	/** Open a review from its row action dropdown. */
	async openReview( reviewer: string ): Promise< Locator > {
		const row = this.row( reviewer );
		await row.getByRole( 'button', { name: `Actions for ${ reviewer }`, exact: true } ).click();
		await row.getByRole( 'button', { name: 'View', exact: true } ).click();
		const panel = this.panel( reviewer );
		await panel.waitFor( { state: 'visible' } );
		return panel;
	}

	/** Run a moderation action (Approve, Unapprove, Spam, Trash) in the panel. */
	async moderate( reviewer: string, action: string ): Promise< void > {
		await this.panel( reviewer )
			.getByRole( 'group', { name: `Moderate the review by ${ reviewer }` } )
			.getByRole( 'button', { name: action, exact: true } )
			.click();
	}

	/** Post a store reply from the panel's reply box. */
	async reply( reviewer: string, text: string ): Promise< void > {
		const panel = this.panel( reviewer );
		await panel.getByRole( 'textbox', { name: 'Your reply' } ).fill( text );
		await panel.getByRole( 'button', { name: 'Post reply', exact: true } ).click();
	}

	async closePanel( reviewer: string ): Promise< void > {
		await this.panel( reviewer ).getByRole( 'button', { name: 'Close', exact: true } ).click();
	}

	/** The success or error toast with this text. */
	toast( text: string ): Locator {
		return this.page.locator( '[data-sonner-toast]' ).filter( { hasText: text } );
	}

	/** The count beside a star level in the summary's bars. */
	starCount( stars: number ): Locator {
		return this.summary
			.getByRole( 'list', { name: 'Reviews by stars' } )
			.getByRole( 'listitem' )
			.filter( { hasText: new RegExp( `^${ stars } stars?` ) } )
			.locator( 'span' )
			.last();
	}
}
