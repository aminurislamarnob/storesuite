/**
 * ConfirmDialog — asks before a change that cannot be undone, such as
 * deleting a review permanently. The child element opens it; focus goes
 * back to that element when it closes. Cancel (or Escape) closes it and
 * does nothing; the confirm button closes it and calls `onConfirm`.
 */
import { __ } from '@wordpress/i18n';
import {
	AlertDialog,
	AlertDialogTrigger,
	AlertDialogContent,
	AlertDialogHeader,
	AlertDialogFooter,
	AlertDialogTitle,
	AlertDialogDescription,
	AlertDialogAction,
	AlertDialogCancel,
} from './ui/alert-dialog';

/**
 * The confirmation dialog, opened by its child.
 *
 * @param {Object}     props              Props.
 * @param {string}     props.title        The question, e.g. "Delete this review
 *                                        permanently?".
 * @param {string}     props.description  What happens on confirm.
 * @param {string}     props.confirmLabel The confirm button's name.
 * @param {() => void} props.onConfirm    Called after the user confirms.
 * @param {Element}    props.children     The one element that opens the dialog
 *                                        (it must accept a ref, e.g. ui/button).
 */
export default function ConfirmDialog( {
	title,
	description,
	confirmLabel,
	onConfirm,
	children,
} ) {
	return (
		<AlertDialog>
			<AlertDialogTrigger asChild>{ children }</AlertDialogTrigger>
			<AlertDialogContent className="storesuite-review-confirm">
				<AlertDialogHeader>
					<AlertDialogTitle>{ title }</AlertDialogTitle>
					<AlertDialogDescription>
						{ description }
					</AlertDialogDescription>
				</AlertDialogHeader>
				<AlertDialogFooter>
					<AlertDialogCancel>
						{ __( 'Cancel', 'storesuite' ) }
					</AlertDialogCancel>
					<AlertDialogAction
						variant="destructive"
						onClick={ onConfirm }
					>
						{ confirmLabel }
					</AlertDialogAction>
				</AlertDialogFooter>
			</AlertDialogContent>
		</AlertDialog>
	);
}
