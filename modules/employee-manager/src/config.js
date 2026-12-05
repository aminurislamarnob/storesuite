/* global storeSuiteTeamConfig */

/**
 * Settings printed by Assets::get_config().
 */
const config =
	typeof storeSuiteTeamConfig === 'undefined'
		? {
				view: 'employees',
				perPage: 20,
				logPerPage: 30,
				areas: [],
				grantable: [],
				activityLogEnabled: true,
		  }
		: storeSuiteTeamConfig;

export default config;
