/**
 * In-place navigation between the views of one dashboard page.
 *
 * Some module pages host several views on one endpoint, named by `?view=`
 * and each listed in the sidebar (Team: employees, roles, activity log;
 * Inventory: stock list, movement log). A module app rendered inside React
 * Router's `<BrowserRouter>` calls useInPlaceViews() to follow links to those
 * views without a page load, and to keep the server-rendered dashboard shell
 * (sidebar highlight, page title, breadcrumb) in step. The `?view=`
 * addresses stay as they were, so bookmarks and the server's permission
 * checks are unchanged.
 *
 * Module bundles import it as `@storesuite/components/InPlaceViews`.
 */
import {
	startTransition,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { useLocation, useNavigate } from 'react-router-dom';

const trimSlashes = ( path ) => path.replace( /\/+$/, '' );

/**
 * The view a query string names; an unknown one is the first known view,
 * as the server falls back to it.
 *
 * @param {string}   search Query string, with or without the `?`.
 * @param {string[]} known  Every view the page has, default first.
 * @return {string} One of `known`.
 */
export function viewFromSearch( search, known ) {
	const view = new URLSearchParams( search ).get( 'view' );
	return known.includes( view ) ? view : known[ 0 ];
}

/**
 * Where a click on a link goes inside the app, or null when the browser
 * should follow it: a plain click on a link to a view of this page the user
 * may open. Modified clicks, new-tab links, in-page anchors and the
 * expanded sidebar's submenu toggles are left alone.
 *
 * @param {MouseEvent}                event           Click event.
 * @param {Object}                    options
 * @param {string}                    options.baseUrl The page's address.
 * @param {string[]}                  options.known   Every view the page has, default first.
 * @param {(view: string) => boolean} options.canOpen Whether the user may open a view.
 * @return {?Object} `{ pathname, search, hash }`, or null.
 */
export function inAppDestination( event, { baseUrl, known, canOpen } ) {
	if (
		event.defaultPrevented ||
		event.button !== 0 ||
		event.metaKey ||
		event.ctrlKey ||
		event.shiftKey ||
		event.altKey ||
		! baseUrl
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
		base = new URL( baseUrl, window.location.href );
	} catch {
		return null;
	}

	if (
		url.origin !== base.origin ||
		trimSlashes( url.pathname ) !== trimSlashes( base.pathname ) ||
		! canOpen( viewFromSearch( url.search, known ) )
	) {
		return null;
	}

	return { pathname: url.pathname, search: url.search, hash: url.hash };
}

/**
 * Show a view in the server-rendered shell: highlight its sidebar item
 * (DashboardMenu prints `data-endpoint` and `data-view` on view submenus)
 * and name it in the page title and breadcrumb.
 *
 * @param {string} endpoint The page's endpoint.
 * @param {string} view     View key.
 * @param {string} label    View name; nothing is renamed without one.
 */
export function syncShell( endpoint, view, label ) {
	document
		.querySelectorAll(
			`.storesuite-dashboard-menu a[data-endpoint="${ endpoint }"][data-view]`
		)
		.forEach( ( anchor ) =>
			anchor.classList.toggle( 'active', anchor.dataset.view === view )
		);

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
 * After following a link in place: close the off-canvas sidebar it may have
 * been followed from, return to the top and move focus to the page title,
 * so screen readers announce the new view.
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

/**
 * Follow links to the page's views in place and keep the shell in step.
 *
 * Every followed link starts its view afresh (`visit` changes; use it in
 * the view's key), as the page load it replaces did; following the link to
 * the open address adds no history entry. Back and forward to a view the
 * user may not open reload the page, so the server answers as it did for
 * the first one.
 *
 * @param {Object}   options
 * @param {string}   options.endpoint The page's endpoint, as in the sidebar's `data-endpoint`.
 * @param {string}   options.baseUrl  The page's address.
 * @param {string[]} options.known    Every view the page has, default first.
 * @param {Array}    options.views    `{ key, label }` of the views the user may open.
 * @return {{view: string, allowed: boolean, visit: number}} The open view,
 *     whether the user may open it, and how many links were followed.
 */
export default function useInPlaceViews( { endpoint, baseUrl, known, views } ) {
	const location = useLocation();
	const navigate = useNavigate();
	const view = viewFromSearch( location.search, known );
	const openable = views || [];
	const current = openable.find( ( item ) => item.key === view );
	const [ visit, setVisit ] = useState( 0 );
	const followedLink = useRef( false );
	const options = useRef();
	options.current = {
		baseUrl,
		known,
		canOpen: ( key ) => openable.some( ( item ) => item.key === key ),
	};

	useEffect( () => {
		function followInPlace( event ) {
			const destination = inAppDestination( event, options.current );
			if ( ! destination ) {
				return;
			}
			event.preventDefault();
			followedLink.current = true;

			const { pathname, search, hash } = window.location;
			const moves =
				destination.pathname !== pathname ||
				destination.search !== search ||
				destination.hash !== hash;

			// The router applies a new location in a transition; the fresh
			// view must not render before it, or it would start under the
			// old address, so both updates share one.
			startTransition( () => {
				setVisit( ( count ) => count + 1 );
				if ( moves ) {
					navigate( destination );
				}
			} );
		}

		document.addEventListener( 'click', followInPlace );
		return () => document.removeEventListener( 'click', followInPlace );
	}, [ navigate ] );

	const label = current?.label;

	useEffect( () => {
		if ( ! current ) {
			window.location.reload();
			return;
		}
		syncShell( endpoint, view, label );
		if ( followedLink.current ) {
			followedLink.current = false;
			settleAfterNavigation();
		}
	}, [ location, visit, endpoint, view, label, current ] );

	return { view, allowed: !! current, visit };
}
