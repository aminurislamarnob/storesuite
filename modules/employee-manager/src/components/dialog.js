import { useId, useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * A modal `<dialog>` with the dashboard's modal header. Focus moves to the
 * title on open and back to the element that opened it on close.
 *
 * @param {Object}   props
 * @param {string}   props.title     Dialog title.
 * @param {Function} props.onClose   Called by the close button and Escape.
 * @param {boolean}  props.busy      Blocks closing while a request runs.
 * @param {string}   props.className Extra class names.
 * @param {*}        props.children  Body and footer.
 */
export default function Dialog( {
	title,
	onClose,
	busy = false,
	className = '',
	children,
} ) {
	const dialogRef = useRef( null );
	const titleRef = useRef( null );
	const titleId = useId();

	useLayoutEffect( () => {
		const dialog = dialogRef.current;
		const opener = dialog.ownerDocument.activeElement;
		const { body, documentElement } = dialog.ownerDocument;

		body.classList.add( 'storesuite-team-modal-open' );
		documentElement.classList.add( 'storesuite-team-modal-open' );
		dialog.showModal();
		titleRef.current.focus( { preventScroll: true } );

		return () => {
			dialog.close();
			body.classList.remove( 'storesuite-team-modal-open' );
			documentElement.classList.remove( 'storesuite-team-modal-open' );
			if ( opener?.isConnected ) {
				opener.focus( { preventScroll: true } );
			}
		};
	}, [] );

	return (
		<dialog
			ref={ dialogRef }
			className={ `storesuite-product-bulk-modal-dialog storesuite-team-modal ${ className }`.trim() }
			aria-labelledby={ titleId }
			onCancel={ ( event ) => {
				event.preventDefault();
				if ( ! busy ) {
					onClose();
				}
			} }
		>
			<div className="storesuite-product-bulk-modal-header">
				<h2
					ref={ titleRef }
					tabIndex={ -1 }
					id={ titleId }
					className="storesuite-product-bulk-modal-title"
				>
					{ title }
				</h2>
				<button
					type="button"
					aria-label={ __( 'Close', 'storesuite' ) }
					className="storesuite-product-bulk-modal-close my-storesuite-button storesuite-button-ghost"
					disabled={ busy }
					onClick={ onClose }
				>
					<svg
						viewBox="0 0 24 24"
						aria-hidden="true"
						focusable="false"
					>
						<path d="m7 5.6 5 5 5-5L18.4 7l-5 5 5 5L17 18.4l-5-5-5 5L5.6 17l5-5-5-5z" />
					</svg>
				</button>
			</div>
			{ children }
		</dialog>
	);
}
