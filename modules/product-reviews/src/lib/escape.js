/**
 * Escape in a form inside the review panel: it leaves the form, and the
 * panel stays open. The panel closes on Escape anywhere else.
 */

const MARK = 'data-cancels-on-escape';

/**
 * Props for a form whose Escape cancels it: Escape anywhere in the form
 * calls `onCancel`, unless the form is busy saving.
 *
 * @param {boolean}    busy     Whether the form is saving.
 * @param {() => void} onCancel Leaves the form.
 * @return {Object} Props to spread on the form.
 */
export function cancelOnEscape( busy, onCancel ) {
	return {
		[ MARK ]: '',
		onKeyDown( event ) {
			if ( event.key === 'Escape' && ! busy ) {
				onCancel();
			}
		},
	};
}

/**
 * The panel's Escape handler (Radix `onEscapeKeyDown`, which runs before the
 * form sees the key): it keeps the panel open when the key comes from a
 * form that cancels on Escape.
 *
 * @param {KeyboardEvent} event The keydown.
 */
export function keepOpenForFormEscape( event ) {
	if ( event.target?.closest?.( `[${ MARK }]` ) ) {
		event.preventDefault();
	}
}
