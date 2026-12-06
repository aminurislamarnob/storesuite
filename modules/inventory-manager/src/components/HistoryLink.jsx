/**
 * HistoryLink — a stock row's "View history" action: the movement log
 * filtered to that product or variation. It is a plain link to the log's
 * address, which the app follows in place (useInPlaceViews), so it also
 * opens in a new tab and survives a reload.
 */
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

const cfg = window.StoreSuiteInventory || {};

export default function HistoryLink( { item } ) {
	return (
		<a
			href={ addQueryArgs( cfg.baseUrl || '', {
				view: 'log',
				product_id: item.id,
			} ) }
			aria-label={ sprintf(
				/* translators: %s: product name */
				__( 'View history of %s', 'storesuite' ),
				item.name
			) }
			className="storesuite-stock-history-link ss:mt-1 ss:block ss:w-fit ss:text-xs ss:text-primary ss:hover:underline"
		>
			{ __( 'View history', 'storesuite' ) }
		</a>
	);
}
