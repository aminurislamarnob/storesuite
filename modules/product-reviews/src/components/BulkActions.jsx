/**
 * BulkActions — the bulk menu over the reviews list: pick approve,
 * unapprove, spam or trash and apply it to the selected rows (POST
 * reviews/bulk). Toasts how many reviews changed and names each review the
 * change failed on, then hands the response to `onDone`.
 *
 * Render it only for users who hold Reviews moderate.
 */
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { bulkReviewStatus } from '../lib/api';
import { BULK_ACTIONS, MODERATION, bulkDoneMessage } from '../lib/moderation';
import { Button } from './ui/button';
import {
	Select,
	SelectTrigger,
	SelectValue,
	SelectContent,
	SelectItem,
} from './ui/select';
import { toast } from './ui/sonner';

/**
 * Toast what a bulk change did.
 *
 * @param {string}   action  The action applied.
 * @param {Object[]} results One result per review.
 * @param {Object[]} items   The list rows, to name the reviews.
 */
function report( action, results, items ) {
	const done = results.filter( ( result ) => result.success );
	const failed = results.filter( ( result ) => ! result.success );

	if ( done.length ) {
		toast.success( bulkDoneMessage( action, done.length ) );
	}

	if ( failed.length ) {
		const author = ( id ) =>
			items.find( ( item ) => item.id === id )?.author ||
			sprintf(
				/* translators: %d: review ID. */
				__( 'Review #%d', 'storesuite' ),
				id
			);

		toast.error(
			sprintf(
				/* translators: %d: number of reviews */
				_n(
					'%d review could not be changed.',
					'%d reviews could not be changed.',
					failed.length,
					'storesuite'
				),
				failed.length
			),
			{
				description: (
					<ul className="ss:m-0 ss:list-none ss:p-0">
						{ failed.map( ( result ) => (
							<li key={ result.id }>
								{ sprintf(
									/* translators: 1: reviewer name, 2: why the change failed. */
									__( '%1$s: %2$s', 'storesuite' ),
									author( result.id ),
									result.message
								) }
							</li>
						) ) }
					</ul>
				),
			}
		);
	}
}

/**
 * The bulk menu.
 *
 * @param {Object}                props          Props.
 * @param {number[]}              props.selected The selected review IDs.
 * @param {Object[]}              props.items    The rows on the page.
 * @param {(res: Object) => void} props.onDone   Called with the response after a change.
 */
export default function BulkActions( { selected, items, onDone } ) {
	const [ action, setAction ] = useState( '' );
	const [ busy, setBusy ] = useState( false );

	async function apply() {
		setBusy( true );
		try {
			const res = await bulkReviewStatus( selected, action );
			report( action, res.results || [], items );
			setAction( '' );
			onDone?.( res );
		} catch ( failure ) {
			toast.error(
				failure?.message ||
					__( 'The reviews could not be changed.', 'storesuite' )
			);
		} finally {
			setBusy( false );
		}
	}

	return (
		<div className="storesuite-review-bulk ss:flex ss:items-center ss:gap-2">
			<Select value={ action } onValueChange={ setAction }>
				<SelectTrigger
					aria-label={ __( 'Bulk action', 'storesuite' ) }
					className="ss:min-w-0 ss:w-40"
				>
					<SelectValue
						placeholder={ __( 'Bulk actions', 'storesuite' ) }
					/>
				</SelectTrigger>
				<SelectContent>
					{ BULK_ACTIONS.map( ( key ) => (
						<SelectItem key={ key } value={ key }>
							{ MODERATION[ key ].label }
						</SelectItem>
					) ) }
				</SelectContent>
			</Select>
			<Button
				variant="outline"
				disabled={ busy || ! action || ! selected.length }
				onClick={ apply }
			>
				{ __( 'Apply', 'storesuite' ) }
			</Button>
		</div>
	);
}
