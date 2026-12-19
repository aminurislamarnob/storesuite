/**
 * Give focus back to a button once what it opened closes, e.g. Edit once
 * its form is saved or cancelled.
 */
import { useEffect, useRef } from '@wordpress/element';

/**
 * @param {boolean} open Whether what the button opened is open.
 * @return {Object} A ref for the button.
 */
export default function useFocusReturn( open ) {
	const button = useRef( null );
	const wasOpen = useRef( false );

	useEffect( () => {
		if ( wasOpen.current && ! open ) {
			button.current?.focus();
		}
		wasOpen.current = open;
	}, [ open ] );

	return button;
}
