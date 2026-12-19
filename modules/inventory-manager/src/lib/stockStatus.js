/**
 * WooCommerce's stock statuses, each with its badge variant and label, in
 * the order the screen offers them.
 */
import { __ } from '@wordpress/i18n';

export const STOCK_STATUSES = {
	instock: { variant: 'success', label: __( 'In stock', 'storesuite' ) },
	outofstock: {
		variant: 'danger',
		label: __( 'Out of stock', 'storesuite' ),
	},
	onbackorder: {
		variant: 'warning',
		label: __( 'On backorder', 'storesuite' ),
	},
};

/**
 * The badge for a stock status; one the screen does not know is shown as
 * stored.
 *
 * @param {string} status Stock status slug.
 * @return {{variant: string, label: string}} Badge variant and label.
 */
export function statusBadge( status ) {
	return STOCK_STATUSES[ status ] || { variant: 'neutral', label: status };
}
