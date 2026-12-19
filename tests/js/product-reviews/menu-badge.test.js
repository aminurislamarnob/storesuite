/**
 * The Reviews sidebar badge follows the pending count a moderation response
 * reports, in place: updated, created when it goes from 0 to 1, removed at 0.
 * The markup is DashboardMenu::render_count()'s.
 */
import { setPendingBadge } from '../../../modules/product-reviews/src/lib/menuBadge';

const chevron = '<svg class="chevron"></svg>';

function sidebar( badge = '' ) {
	document.body.innerHTML = `
		<ul class="storesuite-dashboard-menu">
			<li><a href="/dashboard/orders/"><svg></svg><span>Orders</span></a></li>
			<li class="has-submenu is-open">
				<a href="/dashboard/reviews/" class="active"><svg></svg><span>Reviews</span>${ badge }${ chevron }</a>
				<ul class="submenu">
					<li><a href="/dashboard/reviews/" data-endpoint="reviews" data-view="list"><span>All reviews</span></a></li>
				</ul>
			</li>
		</ul>`;
	return document.querySelector( 'li.has-submenu > a' );
}

const badge = ( count, label ) =>
	` <span class="storesuite-menu-count"><span aria-hidden="true">${ count }</span><span class="screen-reader-text">${ label }</span></span>`;

describe( 'Reviews menu badge', () => {
	it( 'shows the new count and reads it out', () => {
		const item = sidebar( badge( 3, '3 reviews waiting for approval' ) );

		setPendingBadge( 2 );

		const count = item.querySelectorAll( '.storesuite-menu-count' );
		expect( count ).toHaveLength( 1 );
		expect( count[ 0 ].querySelector( '[aria-hidden]' ) ).toHaveTextContent(
			/^2$/
		);
		expect(
			count[ 0 ].querySelector( '.screen-reader-text' )
		).toHaveTextContent( /^2 reviews waiting for approval$/ );
	} );

	it( 'removes the badge when nothing waits for approval', () => {
		const item = sidebar( badge( 1, '1 review waiting for approval' ) );

		setPendingBadge( 0 );

		expect( item.querySelector( '.storesuite-menu-count' ) ).toBeNull();
		expect( item ).toHaveTextContent( /^Reviews$/ );
	} );

	it( 'adds the badge after the title when the first review waits', () => {
		const item = sidebar();

		setPendingBadge( 1 );

		const count = item.querySelector( '.storesuite-menu-count' );
		expect( count.previousElementSibling ).toHaveTextContent( 'Reviews' );
		expect( count.nextElementSibling ).toHaveClass( 'chevron' );
		expect(
			count.querySelector( '[aria-hidden="true"]' )
		).toHaveTextContent( /^1$/ );
		expect(
			count.querySelector( '.screen-reader-text' )
		).toHaveTextContent( /^1 review waiting for approval$/ );
	} );

	it( 'leaves the submenu items alone', () => {
		sidebar( badge( 3, '3 reviews waiting for approval' ) );

		setPendingBadge( 5 );

		expect(
			document.querySelector( '.submenu .storesuite-menu-count' )
		).toBeNull();
	} );

	it( 'does nothing on a page without the Reviews menu', () => {
		document.body.innerHTML = '<ul class="storesuite-dashboard-menu"></ul>';

		expect( () => setPendingBadge( 4 ) ).not.toThrow();
		expect( document.querySelector( '.storesuite-menu-count' ) ).toBeNull();
	} );
} );
