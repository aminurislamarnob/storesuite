import { __ } from '@wordpress/i18n';
import Dialog from './dialog';

/**
 * Ask before a change that is hard to undo. Without `confirmLabel` the
 * dialog only explains why the change can't happen and offers Close.
 *
 * @param {Object}   props
 * @param {string}   props.title        Question or heading.
 * @param {string}   props.message      Consequences, in a sentence or two.
 * @param {string}   props.confirmLabel Label of the button that goes ahead.
 * @param {Function} props.onConfirm    Called when the user goes ahead.
 * @param {Function} props.onCancel     Called on Cancel, Close or Escape.
 */
export default function ConfirmDialog( {
	title,
	message,
	confirmLabel,
	onConfirm,
	onCancel,
} ) {
	return (
		<Dialog
			title={ title }
			onClose={ onCancel }
			className="storesuite-team-confirm"
		>
			<div className="storesuite-product-bulk-edit-scroll">
				<p>{ message }</p>
			</div>
			<div className="storesuite-product-bulk-modal-footer">
				<button
					type="button"
					className="my-storesuite-button storesuite-button-neutral-panel"
					onClick={ onCancel }
				>
					{ confirmLabel
						? __( 'Cancel', 'storesuite' )
						: __( 'Close', 'storesuite' ) }
				</button>
				{ confirmLabel && (
					<button
						type="button"
						className="my-storesuite-button"
						onClick={ onConfirm }
					>
						{ confirmLabel }
					</button>
				) }
			</div>
		</Dialog>
	);
}
