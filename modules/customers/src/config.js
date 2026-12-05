/* global storeSuiteCustomersConfig */

const config =
	typeof storeSuiteCustomersConfig === 'undefined'
		? { settings: {}, countries: {}, states: {}, can: [] }
		: storeSuiteCustomersConfig;

export default config;
