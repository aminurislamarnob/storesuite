/**
 * Drop-in replacement for '@playwright/test'.
 *
 * Every spec imports { test, expect } from here instead of the package, so
 * cross-cutting fixtures (auto-recovery, logging, coverage) can be added in
 * one place later without touching individual specs.
 */
import { test as base, expect } from '@playwright/test';

export const test = base.extend<{ blockHerdWidget: void }>( {
	// Laravel Herd injects its AI widget (/herd-studio/) into every page of a
	// .test site; it is not part of the store and covers the sticky action
	// bars on phone-sized viewports.
	blockHerdWidget: [
		async ( { page }, use ) => {
			await page.route( '**/herd-studio/**', ( route ) => route.abort() );
			await use();
		},
		{ auto: true },
	],
} );

export { expect };
