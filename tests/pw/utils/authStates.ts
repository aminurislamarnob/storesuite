import path from 'path';

/**
 * Storage-state file locations, exported once so specs never rebuild the
 * paths by hand.
 */
export const AUTH_DIR = path.join( __dirname, '..', 'playwright', '.auth' );

export const ADMIN_STATE = path.join( AUTH_DIR, 'admin.json' );
export const MANAGER_STATE = path.join( AUTH_DIR, 'manager.json' );
export const CUSTOMER_STATE = path.join( AUTH_DIR, 'customer.json' );

/**
 * One storage state per ready-made staff role (see `staff` in testData.ts).
 */
export const STAFF_STATES = {
	shopManager: path.join( AUTH_DIR, 'staff-shop-manager.json' ),
	productEditor: path.join( AUTH_DIR, 'staff-product-editor.json' ),
	orderFulfiller: path.join( AUTH_DIR, 'staff-order-fulfiller.json' ),
	analyticsOnly: path.join( AUTH_DIR, 'staff-analytics-only.json' ),
	readOnly: path.join( AUTH_DIR, 'staff-read-only.json' ),
};
