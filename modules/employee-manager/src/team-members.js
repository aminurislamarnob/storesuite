/**
 * Whom the activity log's employee filter lists.
 *
 * The server sends the team with the page (`config.teamMembers`, from
 * Assets::team_members()); the views switch without a page load, so an
 * employee added or renamed on the employee list is written back there for
 * the log.
 */
import config from './config';

/**
 * The team, A to Z, plus a former member the address asked for on load.
 *
 * @return {Array<{id: number, name: string}>} Members.
 */
export const getTeamMembers = () => config.teamMembers || [];

/**
 * Add an employee to the list, or update their name.
 *
 * @param {Object} employee      Saved employee.
 * @param {number} employee.id   User ID.
 * @param {string} employee.name Display name.
 */
export function rememberTeamMember( { id, name } ) {
	const others = getTeamMembers().filter( ( member ) => member.id !== id );
	config.teamMembers = [ ...others, { id, name } ].sort( ( a, b ) =>
		a.name.localeCompare( b.name )
	);
}
