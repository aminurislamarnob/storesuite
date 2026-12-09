/**
 * HistoryLink — a stock row's "View history" action: the movement log
 * filtered to that product or variation. It is a plain link to the log's
 * address, which the app follows in place (useInPlaceViews), so it also
 * opens in a new tab and survives a reload.
 */
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { History } from 'lucide-react';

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
			title={ __( 'View history', 'storesuite' ) }
			className="storesuite-stock-history-link"
		>
			<History size={ 16 } aria-hidden="true" focusable="false" />
		</a>
	);
}
