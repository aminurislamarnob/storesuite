/* global storeSuiteCustomersConfig */

const config =
	typeof storeSuiteCustomersConfig === 'undefined'
		? { settings: {}, countries: {}, states: {} }
		: storeSuiteCustomersConfig;

export default config;
