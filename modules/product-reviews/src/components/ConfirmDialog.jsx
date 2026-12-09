/**
 * ConfirmDialog — asks before a change that cannot be undone, such as
 * deleting a review permanently. Open it from a button or row menu and
 * return focus to that control when it closes.
 */
import { __ } from '@wordpress/i18n';
import { Trash2 } from 'lucide-react';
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
 * Confirmation for deleting a review or store reply.
 *
 * @param {Object}                  props                Props.
 * @param {string}                  props.title          The question, e.g. "Delete this review
 *                                                       permanently?".
 * @param {string}                  props.description    What happens on confirm.
 * @param {string}                  props.confirmLabel   The confirm button's name.
 * @param {() => void}              props.onConfirm      Called after the user confirms.
 * @param {Element}                 props.children       Optional inline trigger.
 * @param {boolean}                 props.open           Open state when controlled by a menu.
 * @param {(open: boolean) => void} props.onOpenChange   Updates the controlled state.
 * @param {Object}                  props.returnFocusRef Menu trigger to focus on close.
 */
export default function ConfirmDialog( {
	title,
	description,
	confirmLabel,
	onConfirm,
	children,
	open,
	onOpenChange,
	returnFocusRef,
} ) {
	return (
		<AlertDialog open={ open } onOpenChange={ onOpenChange }>
			{ children && (
				<AlertDialogTrigger asChild>{ children }</AlertDialogTrigger>
			) }
			<AlertDialogContent
				className="storesuite-review-confirm"
				onCloseAutoFocus={ ( event ) => {
					if ( returnFocusRef?.current ) {
						event.preventDefault();
						returnFocusRef.current.focus();
					}
				} }
			>
				<AlertDialogHeader>
					<span className="storesuite-review-confirm-icon">
						<Trash2 aria-hidden="true" focusable="false" />
					</span>
					<div>
						<AlertDialogTitle>{ title }</AlertDialogTitle>
						<AlertDialogDescription>
							{ description }
						</AlertDialogDescription>
					</div>
				</AlertDialogHeader>
				<AlertDialogFooter>
					<AlertDialogCancel>
						{ __( 'Cancel', 'storesuite' ) }
					</AlertDialogCancel>
					<AlertDialogAction
						variant="destructive"
						className="storesuite-review-confirm-delete"
						onClick={ onConfirm }
					>
						{ confirmLabel }
					</AlertDialogAction>
				</AlertDialogFooter>
			</AlertDialogContent>
		</AlertDialog>
	);
}
