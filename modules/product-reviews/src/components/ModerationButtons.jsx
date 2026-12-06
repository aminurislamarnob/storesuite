/**
 * ModerationButtons — the moderation actions that fit a review's status
 * (lib/moderation), used by a list row (icon buttons) and the review panel
 * (labelled buttons). A click changes the status through the REST route,
 * toasts the result and hands the response to `onChanged`.
 *
 * Render it only for users who hold Reviews moderate.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Check, EyeOff, RotateCcw, ShieldAlert, Trash2 } from 'lucide-react';
import { setReviewStatus } from '../lib/api';
import { MODERATION, actionsFor } from '../lib/moderation';
import { cn } from '../lib/utils';
import { Button } from './ui/button';
import { toast } from './ui/sonner';

const ICONS = {
	approve: Check,
	unapprove: EyeOff,
	spam: ShieldAlert,
	trash: Trash2,
	restore: RotateCcw,
};

/**
 * The review's moderation buttons.
 *
 * @param {Object}                props           Props.
 * @param {Object}                props.review    `{ id, author, status }`.
 * @param {boolean}               props.compact   Icon buttons (a list row) instead of
 *                                                labelled ones.
 * @param {(res: Object) => void} props.onChanged Called with the status route's response
 *                                                after a change.
 * @param {string}                props.className Extra classes for the group.
 */
export default function ModerationButtons( {
	review,
	compact = false,
	onChanged,
	className,
} ) {
	const [ busy, setBusy ] = useState( '' );
	const actions = actionsFor( review.status );

	if ( ! actions.length ) {
		return null;
	}

	async function run( action ) {
		setBusy( action );
		try {
			const res = await setReviewStatus( review.id, action );
			toast.success( MODERATION[ action ].done );
			onChanged?.( res, action );
		} catch ( failure ) {
			toast.error(
				failure?.message ||
					__(
						'The review status could not be changed.',
						'storesuite'
					)
			);
		} finally {
			setBusy( '' );
		}
	}

	return (
		<div
			role="group"
			aria-label={ sprintf(
				/* translators: %s: reviewer name. */
				__( 'Moderate the review by %s', 'storesuite' ),
				review.author || __( 'Anonymous', 'storesuite' )
			) }
			className={ cn(
				'storesuite-review-moderation ss:flex ss:flex-wrap ss:items-center',
				compact ? 'ss:gap-1' : 'ss:gap-2',
				className
			) }
		>
			{ actions.map( ( action ) => {
				const Icon = ICONS[ action ];
				const { label } = MODERATION[ action ];

				return (
					<Button
						key={ action }
						type="button"
						variant={ compact ? 'ghost' : 'outline' }
						size={ compact ? 'icon' : 'sm' }
						className={ cn(
							`storesuite-review-${ action }`,
							compact && 'ss:h-8 ss:w-8'
						) }
						aria-label={ compact ? label : undefined }
						title={ compact ? label : undefined }
						disabled={ !! busy }
						onClick={ () => run( action ) }
					>
						<Icon aria-hidden="true" focusable="false" />
						{ ! compact && label }
					</Button>
				);
			} ) }
		</div>
	);
}
