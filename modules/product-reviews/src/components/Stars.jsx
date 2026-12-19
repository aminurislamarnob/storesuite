/**
 * Stars — a 1 to 5 star rating, read out as "Rated 4 out of 5". A review
 * without a rating says "No rating".
 */
import { __, sprintf } from '@wordpress/i18n';
import { Star } from 'lucide-react';
import { cn } from '../lib/utils';

export default function Stars( { rating, className } ) {
	if ( ! rating ) {
		return (
			<span className="ss:text-muted-foreground">
				{ __( 'No rating', 'storesuite' ) }
			</span>
		);
	}

	return (
		<span
			role="img"
			aria-label={ sprintf(
				/* translators: %d: star rating, 1 to 5. */
				__( 'Rated %d out of 5', 'storesuite' ),
				rating
			) }
			className={ cn(
				'ss:inline-flex ss:items-center ss:gap-0.5',
				className
			) }
		>
			{ [ 1, 2, 3, 4, 5 ].map( ( star ) => (
				<Star
					key={ star }
					aria-hidden="true"
					focusable="false"
					className={ cn(
						'ss:h-4 ss:w-4',
						star <= rating
							? 'storesuite-review-star-on'
							: 'storesuite-review-star-off'
					) }
					fill={ star <= rating ? 'currentColor' : 'none' }
				/>
			) ) }
		</span>
	);
}
