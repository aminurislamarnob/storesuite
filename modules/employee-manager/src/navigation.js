/**
 * In-place navigation between the Team views.
 *
 * The views share one page (`/employees/`) and are named by `?view=`, as
 * Module::get_current_view() reads it. The app switches between them with
 * React Router; the dashboard shell around it (sidebar highlight, page
 * title, breadcrumb) is server-rendered, so these helpers keep it in step.
 */
import config from './config';

/**
 * The Team endpoint, as Module::ENDPOINT.
 */
const ENDPOINT = 'employees';

/**
 * Every Team view, as Module::VIEWS; the first is the default.
 */
export const VIEWS = [ 'employees', 'roles', 'activity' ];

const trimSlashes = ( path ) => path.replace( /\/+$/, '' );

/**
 * The view a query string names; an unknown one is the employee list, as on
 * the server.
 *
 * @param {string} search Query string, with or without the `?`.
 * @return {string} One of VIEWS.
 */
export function viewFromSearch( search ) {
	const view = new URLSearchParams( search ).get( 'view' );
	return VIEWS.includes( view ) ? view : VIEWS[ 0 ];
}

/**
 * Whether the user may open a view without asking the server again.
 *
 * @param {string} view One of VIEWS.
 * @return {boolean} True when the server listed it in `config.views`.
 */
export function canOpenView( view ) {
	return ( config.views || [] ).some( ( item ) => item.key === view );
}

/**
 * Where a click on a link goes inside the app, or null when the browser
 * should follow it: a plain click on a link to a Team view the user may
 * open. Modified clicks, new-tab links, in-page anchors and the sidebar's
 * submenu toggles are left alone.
 *
 * @param {MouseEvent} event Click event.
 * @return {?Object} `{ pathname, search, hash }`, or null.
 */
export function inAppDestination( event ) {
	if (
		event.defaultPrevented ||
		event.button !== 0 ||
		event.metaKey ||
		event.ctrlKey ||
		event.shiftKey ||
		event.altKey ||
		! config.baseUrl
	) {
		return null;
	}

	const anchor = event.target?.closest?.( 'a[href]' );
	const href = anchor?.getAttribute( 'href' ) || '';
	const target = anchor?.getAttribute( 'target' );

	if (
		! anchor ||
		href.startsWith( '#' ) ||
		( target && target !== '_self' ) ||
		anchor.hasAttribute( 'download' )
	) {
		return null;
	}

	// An expanded sidebar opens a parent item's submenu on click
	// (global.js); only the collapsed one follows the link.
	if (
		anchor.matches( '.storesuite-dashboard-menu li.has-submenu > a' ) &&
		! anchor.closest( '.storesuite-sidebar-collapsed' )
	) {
		return null;
	}

	let url;
	let base;
	try {
		url = new URL( anchor.href, window.location.href );
		base = new URL( config.baseUrl, window.location.href );
	} catch {
		return null;
	}

	if (
		url.origin !== base.origin ||
		trimSlashes( url.pathname ) !== trimSlashes( base.pathname ) ||
		! canOpenView( viewFromSearch( url.search ) )
	) {
		return null;
	}

	return { pathname: url.pathname, search: url.search, hash: url.hash };
}

/**
 * Show a view in the server-rendered shell: highlight its sidebar item and
 * name it in the page title and breadcrumb.
 *
 * @param {string} view One of VIEWS.
 */
export function syncShell( view ) {
	document
		.querySelectorAll(
			`.storesuite-dashboard-menu a[data-endpoint="${ ENDPOINT }"][data-view]`
		)
		.forEach( ( anchor ) =>
			anchor.classList.toggle( 'active', anchor.dataset.view === view )
		);

	const label = ( config.views || [] ).find(
		( item ) => item.key === view
	)?.label;
	if ( ! label ) {
		return;
	}

	const title = document.querySelector( '.storesuite-page-main-title' );
	if ( title ) {
		title.textContent = label;
	}
	const crumb = document.querySelector(
		'.storesuite-dashboard-braedcrumb li:last-child > span'
	);
	if ( crumb ) {
		crumb.textContent = label;
	}
}

/**
 * After an in-place navigation: close the off-canvas sidebar a link in it
 * was followed from, return to the top and move focus to the page title, so
 * screen readers announce the new view.
 */
export function settleAfterNavigation() {
	const container = document.querySelector(
		'.my-storesuite-container.storesuite-sidebar-mobile-open'
	);
	if ( container ) {
		container.classList.remove( 'storesuite-sidebar-mobile-open' );
		document
			.querySelectorAll( '.storesuite-sidebar-trigger' )
			.forEach( ( trigger ) =>
				trigger.setAttribute( 'aria-expanded', 'false' )
			);
	}

	window.scrollTo( 0, 0 );

	const title = document.querySelector( '.storesuite-page-main-title' );
	if ( title ) {
		if ( ! title.hasAttribute( 'tabindex' ) ) {
			title.setAttribute( 'tabindex', '-1' );
		}
		title.focus( { preventScroll: true } );
	}
}
