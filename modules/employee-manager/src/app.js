// eslint-disable-next-line import/no-unresolved -- webpack alias to src/Components.
import useInPlaceViews from '@storesuite/components/InPlaceViews';
import ActivityLog from './components/activity-log';
import EmployeeList from './components/employee-list';
import RoleManager from './components/role-manager';
import config from './config';

/**
 * Every Team view, as Module::VIEWS; the first is the default.
 */
const views = {
	employees: EmployeeList,
	roles: RoleManager,
	activity: ActivityLog,
};

/**
 * The Team view named by `?view=`. Links to another view the user may open
 * (the sidebar's Team items, the breadcrumb, a row's View activity) switch
 * it in place through React Router instead of loading the page.
 */
export default function App() {
	const { view, allowed, visit } = useInPlaceViews( {
		endpoint: 'employees',
		baseUrl: config.baseUrl,
		known: Object.keys( views ),
		views: config.views,
	} );

	if ( ! allowed ) {
		return null;
	}

	const View = views[ view ];

	return <View key={ `${ view }:${ visit }` } />;
}
