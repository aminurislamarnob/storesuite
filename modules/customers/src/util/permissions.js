import config from '../config';

/**
 * Whether the signed-in user holds a Customers action. The app shows a
 * control only when the user may use it; the REST API checks again.
 *
 * @param {string} action Action key: `view`, `create`, `edit` or `export`.
 * @return {boolean} Whether the user holds it.
 */
export const userCan = ( action ) => ( config.can || [] ).includes( action );
