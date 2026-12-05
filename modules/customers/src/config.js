/* global storeSuiteCustomersConfig */

const config =
	typeof storeSuiteCustomersConfig === 'undefined'
		? { settings: {}, countries: {}, states: {}, can: [], emptyImage: '' }
		: storeSuiteCustomersConfig;

export default config;
