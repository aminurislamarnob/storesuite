/**
 * RatingSummary — how the store, or the product the list is filtered by, is
 * rated: the average, the number of approved reviews and a bar per star
 * level, plus the reviews waiting for approval apart. It loads the summary
 * itself (GET reviews/summary) and again whenever `refresh` changes.
 */
import { useState, useEffect } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { getRatingSummary } from '../lib/api';
import { starsLabel } from '../lib/labels';
import Stars from './Stars';
import { Button } from './ui/button';
import { Skeleton } from './ui/skeleton';

// Star levels, as the bars list them.
const LEVELS = [ 5, 4, 3, 2, 1 ];

/**
 * @param {Object} props           Props.
 * @param {number} props.productId The product the list is filtered by; 0 for
 *                                 the whole store.
 * @param {number} props.refresh   Load the summary again when this changes,
 *                                 e.g. the list's reload counter.
 */
export default function RatingSummary( { productId, refresh } ) {
	const [ summary, setSummary ] = useState( null );
	const [ failed, setFailed ] = useState( false );
	const [ attempt, setAttempt ] = useState( 0 );

	// Another product's numbers are not shown while this one's load.
	useEffect( () => {
		setSummary( null );
	}, [ productId ] );

	useEffect( () => {
		let active = true;
		setFailed( false );
		getRatingSummary( productId ? { product_id: productId } : {} )
			.then( ( result ) => active && setSummary( result ) )
			.catch( () => {
				if ( active ) {
					setSummary( null );
					setFailed( true );
				}
			} );
		return () => {
			active = false;
		};
	}, [ productId, refresh, attempt ] );

	const stars = summary ? summary.stars : {};
	const rated = LEVELS.reduce(
		( sum, level ) => sum + ( stars[ level ] || 0 ),
		0
	);

	return (
		<section
			aria-label={ __( 'Rating summary', 'storesuite' ) }
			aria-busy={ ! summary && ! failed }
			className="storesuite-rating-summary ss:mb-6 ss:rounded-lg ss:border ss:border-border ss:bg-card ss:p-5 ss:text-card-foreground ss:shadow-sm"
		>
			{ failed && (
				<p className="ss:flex ss:flex-wrap ss:items-center ss:gap-3 ss:text-sm ss:text-muted-foreground">
					{ __(
						'The rating summary could not be loaded.',
						'storesuite'
					) }
					<Button
						variant="outline"
						size="sm"
						onClick={ () => setAttempt( ( count ) => count + 1 ) }
					>
						{ __( 'Try again', 'storesuite' ) }
					</Button>
				</p>
			) }
			{ ! summary && ! failed && (
				<div className="storesuite-rating-summary-layout ss:grid ss:items-center ss:gap-6 ss:sm:grid-cols-[minmax(160px,auto)_1fr_auto]">
					<div className="storesuite-rating-summary-intro ss:grid ss:gap-2">
						<Skeleton className="storesuite-rating-summary-title ss:h-4 ss:w-24" />
						<div className="storesuite-rating-summary-score ss:grid ss:gap-2">
							<Skeleton className="ss:h-8 ss:w-20" />
							<Skeleton className="ss:h-4 ss:w-full ss:max-w-28" />
						</div>
					</div>
					<div className="storesuite-rating-summary-distribution ss:grid ss:gap-2">
						{ LEVELS.map( ( level ) => (
							<Skeleton
								key={ level }
								className="ss:h-4 ss:w-full"
							/>
						) ) }
					</div>
					<Skeleton className="storesuite-rating-summary-pending ss:h-4 ss:w-36" />
				</div>
			) }
			{ summary && (
				<div className="storesuite-rating-summary-layout ss:grid ss:items-center ss:gap-6 ss:sm:grid-cols-[minmax(160px,auto)_1fr_auto]">
					<div className="storesuite-rating-summary-intro">
						{ /* A <div> with a heading role, not an <h2>: the theme's
						   unlayered global styles size and colour every <h2>,
						   and they beat the layered `ss:` utilities. */ }
						<div
							role="heading"
							aria-level={ 2 }
							className="storesuite-rating-summary-title ss:mb-2 ss:text-sm ss:font-medium ss:text-muted-foreground"
						>
							{ summary.product
								? sprintf(
										/* translators: %s: product name. */
										__( 'Ratings for %s', 'storesuite' ),
										summary.product.name
									)
								: __( 'Store rating', 'storesuite' ) }
						</div>
						<div className="storesuite-rating-summary-score">
							{ rated ? (
								<>
									<div className="ss:flex ss:items-baseline ss:gap-1">
										<span className="storesuite-rating-summary-average ss:text-3xl ss:font-semibold ss:leading-none ss:tabular-nums">
											{ Number( summary.average ).toFixed(
												1
											) }
										</span>
										<span className="storesuite-rating-summary-scale ss:text-sm ss:text-muted-foreground">
											{ __( 'out of 5', 'storesuite' ) }
										</span>
									</div>
									<span
										aria-hidden="true"
										className="storesuite-rating-summary-stars ss:mt-2 ss:block"
									>
										<Stars
											rating={ Math.round(
												summary.average
											) }
										/>
									</span>
								</>
							) : (
								<p className="storesuite-rating-summary-empty ss:text-lg ss:font-medium">
									{ __( 'No ratings yet', 'storesuite' ) }
								</p>
							) }
							<p className="storesuite-rating-summary-approved ss:mt-2 ss:text-sm ss:text-muted-foreground">
								{ sprintf(
									/* translators: %s: number of reviews. */
									_n(
										'%s approved review',
										'%s approved reviews',
										summary.total,
										'storesuite'
									),
									summary.total
								) }
							</p>
						</div>
					</div>

					<ul
						aria-label={ __( 'Reviews by stars', 'storesuite' ) }
						className="storesuite-rating-summary-distribution ss:m-0 ss:grid ss:list-none ss:gap-1.5 ss:p-0"
					>
						{ LEVELS.map( ( level ) => {
							const count = stars[ level ] || 0;
							return (
								<li
									key={ level }
									className="ss:grid ss:grid-cols-[4.5rem_1fr_2.5rem] ss:items-center ss:gap-3 ss:text-sm"
								>
									<span className="ss:whitespace-nowrap">
										{ starsLabel( level ) }
									</span>
									<span
										aria-hidden="true"
										className="storesuite-rating-summary-track ss:h-2 ss:overflow-hidden ss:rounded-full ss:bg-border"
									>
										<span
											className="storesuite-rating-bar-fill ss:block ss:h-full ss:rounded-full"
											style={ {
												width: rated
													? `${ ( count / rated ) * 100 }%`
													: 0,
											} }
										/>
									</span>
									<span className="ss:text-right ss:tabular-nums ss:text-muted-foreground">
										{ count }
									</span>
								</li>
							);
						} ) }
					</ul>

					<p className="storesuite-rating-summary-pending ss:text-sm">
						{ sprintf(
							/* translators: %s: number of reviews. */
							_n(
								'%s review waiting for approval',
								'%s reviews waiting for approval',
								summary.pending,
								'storesuite'
							),
							summary.pending
						) }
					</p>
				</div>
			) }
		</section>
	);
}
