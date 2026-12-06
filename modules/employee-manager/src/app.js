import { useEffect, useRef, useState } from '@wordpress/element';
import { useLocation, useNavigate } from 'react-router-dom';
import ActivityLog from './components/activity-log';
import EmployeeList from './components/employee-list';
import RoleManager from './components/role-manager';
import {
	canOpenView,
	inAppDestination,
	settleAfterNavigation,
	syncShell,
	viewFromSearch,
} from './navigation';

const views = {
	employees: EmployeeList,
	roles: RoleManager,
	activity: ActivityLog,
};

const sameAddress = ( destination ) =>
	destination.pathname === window.location.pathname &&
	destination.search === window.location.search &&
	destination.hash === window.location.hash;

/**
 * The Team view named by `?view=`. Links to another view the user may open
 * (the sidebar's Team items, the breadcrumb, a row's View activity) switch
 * it in place through the router instead of loading the page; following the
 * link to the open view reloads that view.
 */
export default function App() {
	const location = useLocation();
	const navigate = useNavigate();
	const view = viewFromSearch( location.search );
	const allowed = canOpenView( view );
	const [ visit, setVisit ] = useState( 0 );
	const followedLink = useRef( false );

	useEffect( () => {
		function followInPlace( event ) {
			const destination = inAppDestination( event );
			if ( ! destination ) {
				return;
			}
			event.preventDefault();
			followedLink.current = true;
			if ( sameAddress( destination ) ) {
				setVisit( ( count ) => count + 1 );
			} else {
				navigate( destination );
			}
		}

		document.addEventListener( 'click', followInPlace );
		return () => document.removeEventListener( 'click', followInPlace );
	}, [ navigate ] );

	useEffect( () => {
		// Back or forward to a view the user may not open: let the server
		// answer, as it did for the first page.
		if ( ! allowed ) {
			window.location.reload();
			return;
		}
		syncShell( view );
		if ( followedLink.current ) {
			followedLink.current = false;
			settleAfterNavigation();
		}
	}, [ location, visit, view, allowed ] );

	if ( ! allowed ) {
		return null;
	}

	const View = views[ view ];

	return <View key={ `${ view }:${ visit }` } />;
}
