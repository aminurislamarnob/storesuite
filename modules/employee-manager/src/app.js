import config from './config';
import ActivityLog from './components/activity-log';
import EmployeeList from './components/employee-list';
import RoleManager from './components/role-manager';

const views = {
	employees: EmployeeList,
	roles: RoleManager,
	activity: ActivityLog,
};

/**
 * The Team view named by `?view=`; the sidebar links to each one.
 */
export default function App() {
	const View = views[ config.view ] || EmployeeList;

	return <View />;
}
