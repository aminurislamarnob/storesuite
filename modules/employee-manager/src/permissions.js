import { __ } from '@wordpress/i18n';
import config from './config';

/**
 * The grid's main columns, in order. Moderate, Reply, Refund and Export
 * share the Extra column.
 */
export const COLUMNS = [ 'view', 'create', 'edit', 'delete' ];
export const EXTRA = [ 'moderate', 'reply', 'refund', 'export' ];

const labels = {
	view: __( 'View', 'storesuite' ),
	create: __( 'Add', 'storesuite' ),
	edit: __( 'Edit', 'storesuite' ),
	delete: __( 'Delete', 'storesuite' ),
	moderate: __( 'Moderate', 'storesuite' ),
	reply: __( 'Reply', 'storesuite' ),
	refund: __( 'Refund', 'storesuite' ),
	export: __( 'Export', 'storesuite' ),
};

// Lower-case forms for the roles table summary, e.g. "Orders: view, edit".
const summaryLabels = {
	view: __( 'view', 'storesuite' ),
	create: __( 'add', 'storesuite' ),
	edit: __( 'edit', 'storesuite' ),
	delete: __( 'delete', 'storesuite' ),
	moderate: __( 'moderate', 'storesuite' ),
	reply: __( 'reply', 'storesuite' ),
	refund: __( 'refund', 'storesuite' ),
	export: __( 'export', 'storesuite' ),
};

/**
 * The name of an action in an area: Delete is Remove on Team.
 *
 * @param {string} area   Area key.
 * @param {string} action Action key.
 * @return {string} Label.
 */
export function actionLabel( area, action ) {
	if ( area === 'team' && action === 'delete' ) {
		return __( 'Remove', 'storesuite' );
	}
	return labels[ action ] || action;
}

/**
 * Whether the current user may put an area/action into a role: they hold
 * it themselves.
 *
 * @param {string} area   Area key.
 * @param {string} action Action key.
 * @return {boolean} Whether it is grantable.
 */
export function canGrant( area, action ) {
	return ( config.grantable?.[ area ] || [] ).includes( action );
}

/**
 * Whether the current user may take a Team or Roles action.
 *
 * @param {'team'|'roles'} area   Area key.
 * @param {string}         action Action key.
 * @return {boolean} Whether they may.
 */
export function userCan( area, action ) {
	return ( config.can?.[ area ] || [] ).includes( action );
}

/**
 * A role's permissions in a line, area by area in registry order:
 * "Products: all · Orders: view, edit".
 *
 * @param {Object<string,string[]>} permissions Area => actions.
 * @return {string} Summary.
 */
export function summarize( permissions ) {
	const parts = config.areas
		.filter( ( area ) => permissions?.[ area.key ]?.length )
		.map( ( area ) => {
			const held = permissions[ area.key ];
			// "all" only where there is a choice: Analytics offers View alone.
			const all =
				area.actions.length > 1 &&
				area.actions.every( ( action ) => held.includes( action ) );
			const actions = all
				? __( 'all', 'storesuite' )
				: area.actions
						.filter( ( action ) => held.includes( action ) )
						.map( ( action ) =>
							area.key === 'team' && action === 'delete'
								? __( 'remove', 'storesuite' )
								: summaryLabels[ action ]
						)
						.join( ', ' );
			return `${ area.label }: ${ actions }`;
		} );

	return parts.length
		? parts.join( ' · ' )
		: __( 'Dashboard access only', 'storesuite' );
}
