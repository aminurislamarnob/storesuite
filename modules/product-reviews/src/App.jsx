/**
 * Reviews app root — renders the view the `?view=` query arg names. The
 * dashboard sidebar lists the views (Reviews ▸ All reviews, Ratings by
 * product); following those
 * links switches the view in place through React Router instead of loading
 * the page.
 *
 * The page title + breadcrumb are rendered server-side by the dashboard shell
 * (see Module::endpoint_title()); useInPlaceViews() renames them on a switch.
 */
// eslint-disable-next-line import/no-unresolved -- webpack alias to src/Components.
import useInPlaceViews from '@storesuite/components/InPlaceViews';
import { Toaster } from './components/ui/sonner';
import { config } from './lib/config';
import ReviewList from './views/ReviewList';
import RatingsByProduct from './views/RatingsByProduct';

// Every view, as Module::view_labels(); the first is the default.
const views = { list: ReviewList, ratings: RatingsByProduct };

export default function App() {
	const cfg = config();
	const { view, allowed, visit } = useInPlaceViews( {
		endpoint: 'reviews',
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
