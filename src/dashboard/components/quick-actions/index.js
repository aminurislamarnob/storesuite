import { __ } from '@wordpress/i18n';
import {
	ArchiveBoxIcon,
	CubeIcon,
	ClipboardDocumentListIcon,
	DocumentPlusIcon,
	TagIcon,
	ChartBarIcon,
	TicketIcon,
	UserCircleIcon,
} from '@heroicons/react/24/outline';

import { storeSuiteDashboard } from '../../config';

function getActions() {
	const base = storeSuiteDashboard.dashboardUrl || '';
	const adminUrl = ( window.wcSettings?.adminUrl || '' ).replace( /\/$/, '' );

	return [
		{
			label: __( 'All Products', 'storesuite' ),
			icon: ArchiveBoxIcon,
			color: 'purple',
			href: base + '/products/',
			needs: [ 'products', 'view' ],
		},
		{
			label: __( 'Add Product', 'storesuite' ),
			icon: CubeIcon,
			color: 'green',
			href: base + '/add-new-product/',
			needs: [ 'products', 'create' ],
		},
		{
			label: __( 'View Orders', 'storesuite' ),
			icon: ClipboardDocumentListIcon,
			color: 'teal',
			href: base + '/orders/',
			needs: [ 'orders', 'view' ],
		},
		{
			label: __( 'Create Order', 'storesuite' ),
			icon: DocumentPlusIcon,
			color: 'blue',
			href: base + '/add-new-order/',
			needs: [ 'orders', 'create' ],
		},
		{
			label: __( 'Coupons', 'storesuite' ),
			icon: TicketIcon,
			color: 'orange',
			href: base + '/coupons/',
			needs: [ 'coupons', 'view' ],
		},
		{
			label: __( 'Create Coupon', 'storesuite' ),
			icon: TagIcon,
			color: 'pink',
			href: base + '/add-new-coupon/',
			needs: [ 'coupons', 'create' ],
		},
		{
			label: __( 'View Reports', 'storesuite' ),
			icon: ChartBarIcon,
			color: 'amber',
			href: storeSuiteDashboard.analyticsUrl || '#',
			needs: [ 'analytics', 'view' ],
		},
		{
			label: __( 'Account', 'storesuite' ),
			icon: UserCircleIcon,
			color: 'gray',
			href: base + '/edit-account-details/',
		},
	];
}

/**
 * Whether the user holds an area's action. Without a permissions map (store
 * owners on an older page) every action shows.
 *
 * @param {string[]|undefined} needs [ area, action ], or nothing for any user.
 * @return {boolean} Whether to offer the action.
 */
function canUse( needs ) {
	const permissions = storeSuiteDashboard.permissions;
	if ( ! needs || ! permissions ) {
		return true;
	}
	return ( permissions[ needs[ 0 ] ] || [] ).includes( needs[ 1 ] );
}

export default function QuickActions() {
	const actions = getActions().filter( ( action ) => canUse( action.needs ) );

	return (
		<div className="storesuite-quick-actions">
			<h3 className="storesuite-quick-actions__title">
				{ __( 'Quick actions', 'storesuite' ) }
			</h3>
			<div className="storesuite-quick-actions__grid">
				{ actions.map( ( action ) => {
					const Icon = action.icon;
					return (
						<a
							key={ action.label }
							href={ action.href }
							className={ `storesuite-quick-action-item storesuite-quick-action-item--${ action.color }` }
						>
							<span className="storesuite-quick-action-item__icon-wrap">
								<Icon className="storesuite-quick-action-item__icon" />
							</span>
							<span className="storesuite-quick-action-item__label">
								{ action.label }
							</span>
						</a>
					);
				} ) }
			</div>
		</div>
	);
}
