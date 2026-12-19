import { storeSuiteConfig } from '../../config';

/**
 * Whether the signed-in user may open a report. Store owners get every
 * report (`availableReports` is 'all'); staff get the list the server allows.
 * Without a slug there is no report to open.
 *
 * @param {string} [report] Report slug, e.g. 'orders'.
 * @return {boolean} Whether the report opens.
 */
export function isReportAvailable( report ) {
	const allowed = storeSuiteConfig.availableReports;

	return (
		!! report &&
		( ! Array.isArray( allowed ) || allowed.includes( report ) )
	);
}
