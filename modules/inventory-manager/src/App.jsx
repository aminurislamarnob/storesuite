/**
 * Inventory app root — renders either the stock list or the movement log,
 * chosen by the `?view=` query arg. The dashboard sidebar lists both
 * (Inventory ▸ Stock list / Movement log); following those links switches
 * the view in place through React Router instead of loading the page.
 *
 * The page title + breadcrumb are rendered server-side by the dashboard shell
 * (see Module::endpoint_title()); useInPlaceViews() renames them on a switch.
 */
// eslint-disable-next-line import/no-unresolved -- webpack alias to src/Components.
import useInPlaceViews from '@storesuite/components/InPlaceViews';
import { Toaster } from './components/ui/sonner';
import StockList from './views/StockList';
import StockLog from './views/StockLog';

const cfg = window.StoreSuiteInventory || {};

// Every view, as Module::view_labels(); the first is the default.
const views = { list: StockList, log: StockLog };

export default function App() {
	const { view, allowed, visit } = useInPlaceViews( {
		endpoint: 'inventory',
		baseUrl: cfg.baseUrl,
		known: Object.keys( views ),
		views: cfg.views,
	} );

	if ( ! allowed ) {
		return null;
	}

	const View = views[ view ];

	return (
		<div className="ss:text-foreground">
			<View key={ `${ view }:${ visit }` } />

			<Toaster />
		</div>
	);
}
