/**
 * The app config the PHP enqueue provides on `window.StoreSuiteReviews`
 * (Module::get_app_config()), and the Reviews actions it says the user
 * holds. Read on each call, so a change to the config shows on the next
 * render.
 */

/**
 * The app config.
 *
 * @return {Object} Config.
 */
export function config() {
	return window.StoreSuiteReviews || {};
}

/**
 * The Reviews actions the user holds (the config's `can`).
 *
 * @return {string[]} Action keys, e.g. `view`, `moderate`.
 */
export function userActions() {
	return config().can || [];
}

/**
 * Whether the user holds a Reviews action.
 *
 * @param {string} action Action key, e.g. `edit`.
 * @return {boolean} True when held.
 */
export function userCan( action ) {
	return userActions().includes( action );
}
