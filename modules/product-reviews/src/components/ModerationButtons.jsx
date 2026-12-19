/**
 * ModerationButtons — the actions that fit a review's status and that the
 * user holds (lib/moderation), used by a list row (dropdown) and the
 * review panel (labelled buttons). A click changes the status through the
 * REST route, toasts the result and hands the response to `onChanged`.
 * "Delete permanently" asks for a confirmation first, then deletes the
 * review. A customer reply (`isReply`) gets the status changes only.
 *
 * The row menu also opens the full review from its View action.
 */
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import RowActions from '../../../../src/Components/RowActions';
import {
	Check,
	CircleX,
	EyeOff,
	RotateCcw,
	ShieldAlert,
	Trash2,
} from 'lucide-react';
import { deleteReview, setReviewStatus } from '../lib/api';
import { MODERATION, REPLY_MODERATION, actionsFor } from '../lib/moderation';
import { userCan } from '../lib/config';
import { authorName } from '../lib/labels';
import { cn } from '../lib/utils';
import ConfirmDialog from './ConfirmDialog';
import { Button } from './ui/button';
import { toast } from './ui/sonner';

const ICONS = {
	approve: Check,
	unapprove: EyeOff,
	spam: ShieldAlert,
	trash: Trash2,
	restore: RotateCcw,
	delete: CircleX,
};

/**
 * The review's moderation buttons.
 *
 * @param {Object}                                props           Props.
 * @param {Object}                                props.review    `{ id, author, status }`.
 * @param {(trigger: HTMLElement) => void}        props.onView    Opens the review from the row dropdown.
 * @param {(res: Object, action: string) => void} props.onChanged Called with the route's
 *                                                                response and the action
 *                                                                after a change; `delete`
 *                                                                answers `{ id, deleted,
 *                                                                pending_count }`.
 * @param {string}                                props.className Extra classes for the group.
 * @param {boolean}                               props.isReply   A customer reply instead of a
 *                                                                review: status changes only,
 *                                                                never "Delete permanently".
 */
export default function ModerationButtons( {
	review,
	onView,
	onChanged,
	className,
	isReply = false,
} ) {
	const [ busy, setBusy ] = useState( '' );
	const [ confirming, setConfirming ] = useState( false );
	const menuTrigger = useRef( null );
	const actions = isReply
		? actionsFor(
				review.status,
				userCan( 'moderate' ) ? [ 'moderate' ] : []
			)
		: actionsFor( review.status );

	if ( ! onView && ! actions.length ) {
		return null;
	}

	const name = authorName( review );
	const groupLabel = isReply
		? sprintf(
				/* translators: %s: reply author name. */
				__( 'Moderate the reply by %s', 'storesuite' ),
				name
			)
		: sprintf(
				/* translators: %s: reviewer name. */
				__( 'Moderate the review by %s', 'storesuite' ),
				name
			);

	function failureMessage( action ) {
		if ( action === 'delete' ) {
			return __( 'The review could not be deleted.', 'storesuite' );
		}

		return isReply
			? __( 'The reply status could not be changed.', 'storesuite' )
			: __( 'The review status could not be changed.', 'storesuite' );
	}

	async function run( action ) {
		setBusy( action );
		try {
			const res =
				action === 'delete'
					? await deleteReview( review.id )
					: await setReviewStatus( review.id, action );
			toast.success(
				isReply ? REPLY_MODERATION[ action ] : MODERATION[ action ].done
			);
			onChanged?.( res, action );
		} catch ( failure ) {
			toast.error( failure?.message || failureMessage( action ) );
		} finally {
			setBusy( '' );
		}
	}

	function confirmDelete( trigger ) {
		return (
			<ConfirmDialog
				key="delete"
				title={ __( 'Delete this review permanently?', 'storesuite' ) }
				description={ sprintf(
					/* translators: %s: reviewer name. */
					__(
						'The review by %s and every reply under it will be deleted. This cannot be undone.',
						'storesuite'
					),
					name
				) }
				confirmLabel={ MODERATION.delete.label }
				onConfirm={ () => run( 'delete' ) }
				open={ onView ? confirming : undefined }
				onOpenChange={ onView ? setConfirming : undefined }
				returnFocusRef={ onView ? menuTrigger : undefined }
			>
				{ trigger }
			</ConfirmDialog>
		);
	}

	if ( onView ) {
		return (
			<>
				<RowActions
					label={ name }
					buttonRef={ menuTrigger }
					actions={ [
						{
							label: __( 'View', 'storesuite' ),
							onSelect: () => onView( menuTrigger.current ),
						},
						...actions.map( ( action ) => ( {
							label: MODERATION[ action ].label,
							disabled: !! busy,
							onSelect: () =>
								action === 'delete'
									? setConfirming( true )
									: run( action ),
						} ) ),
					] }
				/>
				{ actions.includes( 'delete' ) && confirmDelete() }
			</>
		);
	}

	return (
		<div
			role="group"
			aria-label={ groupLabel }
			className={ cn(
				'storesuite-review-moderation ss:flex ss:flex-wrap ss:items-center ss:gap-2',
				className
			) }
		>
			{ actions.map( ( action ) => {
				const Icon = ICONS[ action ];
				const { label } = MODERATION[ action ];
				const isDelete = action === 'delete';

				const button = (
					<Button
						key={ action }
						type="button"
						variant="outline"
						size="sm"
						className={ cn(
							`storesuite-review-${ action }`,
							isDelete && 'storesuite-review-delete'
						) }
						disabled={ !! busy }
						// Delete runs from the confirmation dialog instead.
						onClick={ isDelete ? undefined : () => run( action ) }
					>
						<Icon aria-hidden="true" focusable="false" />
						{ label }
					</Button>
				);

				return isDelete ? confirmDelete( button ) : button;
			} ) }
		</div>
	);
}
