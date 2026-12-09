/* global storeSuiteTeamConfig */

/**
 * Settings printed by Assets::get_config().
 */
const config =
	typeof storeSuiteTeamConfig === 'undefined'
		? {
				view: 'employees',
				baseUrl: '',
				views: [],
				perPage: 20,
				logPerPage: 30,
				areas: [],
				grantable: {},
				can: { team: [], roles: [] },
				activityLogEnabled: true,
				activityUrl: '',
				teamMembers: [],
				activityActions: [],
				emptyImages: {},
		  }
		: storeSuiteTeamConfig;

export default config;
