/* global storeSuiteDashboardConfig */
export const storeSuiteDashboard = {
	dashboardUrl:  '',
	dashboardPath: '',
	analyticsUrl:  '',
	reportsPath:   '',
	assetsPath:    '',
	canViewOrders: true,
	// Area => actions the user holds; null shows everything.
	permissions:   null,
	...( typeof storeSuiteDashboardConfig !== 'undefined' ? storeSuiteDashboardConfig : {} ),
};
