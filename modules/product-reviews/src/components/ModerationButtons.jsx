/**
 * ModerationButtons — the actions that fit a review's status and that the
 * user holds (lib/moderation), used by a list row (icon buttons) and the
 * review panel (labelled buttons). A click changes the status through the
 * REST route, toasts the result and hands the response to `onChanged`.
 * "Delete permanently" asks for a confirmation first, then deletes the
 * review. A customer reply (`isReply`) gets the status changes only.
 *
 * Render it only for users who hold Reviews moderate or Reviews delete.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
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
 * @param {boolean}                               props.compact   Icon buttons (a list row) instead of
 *                                                                labelled ones.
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
	compact = false,
	onChanged,
	className,
	isReply = false,
} ) {
	const [ busy, setBusy ] = useState( '' );
	const actions = isReply
		? actionsFor(
				review.status,
				userCan( 'moderate' ) ? [ 'moderate' ] : []
			)
		: actionsFor( review.status );

	if ( ! actions.length ) {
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

	return (
		<div
			role="group"
			aria-label={ groupLabel }
			className={ cn(
				'storesuite-review-moderation ss:flex ss:flex-wrap ss:items-center',
				compact ? 'ss:gap-1' : 'ss:gap-2',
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
						variant={ compact ? 'ghost' : 'outline' }
						size={ compact ? 'icon' : 'sm' }
						className={ cn(
							`storesuite-review-${ action }`,
							compact && 'ss:h-8 ss:w-8',
							isDelete && 'ss:text-destructive'
						) }
						aria-label={ compact ? label : undefined }
						title={ compact ? label : undefined }
						disabled={ !! busy }
						// Delete runs from the confirmation dialog instead.
						onClick={ isDelete ? undefined : () => run( action ) }
					>
						<Icon aria-hidden="true" focusable="false" />
						{ ! compact && label }
					</Button>
				);

				return isDelete ? (
					<ConfirmDialog
						key={ action }
						title={ __(
							'Delete this review permanently?',
							'storesuite'
						) }
						description={ sprintf(
							/* translators: %s: reviewer name. */
							__(
								'The review by %s and every reply under it will be deleted. This cannot be undone.',
								'storesuite'
							),
							name
						) }
						confirmLabel={ label }
						onConfirm={ () => run( action ) }
					>
						{ button }
					</ConfirmDialog>
				) : (
					button
				);
			} ) }
		</div>
	);
}
