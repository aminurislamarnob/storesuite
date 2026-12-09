import type { Locator, Page } from '@playwright/test';
import { dashboardPath } from '../../../utils/testData';

/**
 * Page object for the dashboard's Analytics app.
 *
 * The app picks its report from `?report=`; links inside it point at
 * wp-admin's `admin.php?page=wc-admin…` and are rerouted in place through
 * WooCommerce's history object, so moving between reports does not reload
 * the page.
 */
export class AnalyticsPage {
	readonly page: Page;
	readonly app: Locator;
	readonly title: Locator;
	readonly description: Locator;
	readonly notFound: Locator;

	constructor( page: Page ) {
		this.page = page;
		this.app = page.locator( '#storesuite-analytics-app' );
		this.title = page.locator( '.storesuite-page-main-title' );
		this.description = this.app.locator(
			'.storesuite-analytics-page-header p'
		);
		this.notFound = this.app.getByText( 'Report not found' );
	}

	async goto( report?: string ): Promise< void > {
		const query = report ? `?report=${ encodeURIComponent( report ) }` : '';
		await this.page.goto( `${ dashboardPath }/analytics/${ query }` );
	}

	/**
	 * The sidebar link of a report.
	 *
	 * @param report Report slug, as in `?report=`.
	 */
	sidebarLink( report: string ): Locator {
		return this.page.locator(
			`.storesuite-dashboard-menu a[data-report="${ report }"]`
		);
	}

	/**
	 * Marks the current document, so a later check can tell an in-app route
	 * change (marker kept) from a full page load (marker gone).
	 */
	async markDocument(): Promise< void > {
		await this.page.evaluate( () => {
			(
				window as unknown as { __ssSameDocument?: boolean }
			 ).__ssSameDocument = true;
		} );
	}

	async isSameDocument(): Promise< boolean > {
		return this.page.evaluate(
			() =>
				( window as unknown as { __ssSameDocument?: boolean } )
					.__ssSameDocument === true
		);
	}
}
