/* global afterAll, beforeAll, customElements, expect, HTMLElement, it, jest */

beforeAll( () => {
	globalThis.jQuery = jest.fn();
	require( '../../../assets/frontend/seo-preview.js' );
} );

afterAll( () => {
	delete globalThis.jQuery;
	delete window.StoreSuiteSeoPreview;
} );

it( 'extracts text without creating active DOM elements', () => {
	const created = jest.fn();
	customElements.define(
		'storesuite-preview-fixture',
		class extends HTMLElement {
			constructor() {
				super();
				created();
			}
		}
	);

	const result = window.StoreSuiteSeoPreview.stripTags(
		'Before <storesuite-preview-fixture>example</storesuite-preview-fixture> after'
	);

	expect( result ).toBe( 'Before example after' );
	expect( created ).not.toHaveBeenCalled();
} );

it( 'preserves description text, decodes entities and normalizes whitespace', () => {
	expect(
		window.StoreSuiteSeoPreview.stripTags(
			'<p>Available in <strong>red</strong> &amp; blue.</p>\n<p>Shop today.</p>'
		)
	).toBe( 'Available in red & blue. Shop today.' );
} );
