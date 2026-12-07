import {
	useEffect,
	useId,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * The "…" disclosure menu of a list row.
 *
 * It wears the dashboard's row-action classes for their look, but its
 * trigger is not `.storesuite-row-actions-trigger`: global.js toggles that
 * one itself, which would undo every toggle React makes.
 *
 * Choosing an action closes the menu and focuses the trigger first, so a
 * dialog the action opens returns focus there.
 *
 * The open menu floats over the page through global.js's
 * `StoreSuiteRowActions.float()`, as the dashboard's own row menus do.
 *
 * @param {Object} props
 * @param {string} props.label     Name of the row, for the trigger's label.
 * @param {Array}  props.actions   `{ label, onSelect, disabled }` items; `{ label, href }` opens a page.
 * @param {Object} props.buttonRef Optional ref for returning focus to the trigger.
 */
export default function RowActions( { label, actions, buttonRef } ) {
	const [ open, setOpen ] = useState( false );
	const menuId = useId();
	const wrapperRef = useRef( null );
	const localTriggerRef = useRef( null );
	const triggerRef = buttonRef || localTriggerRef;
	const menuRef = useRef( null );

	useLayoutEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		return window.StoreSuiteRowActions?.float(
			triggerRef.current,
			menuRef.current
		);
	}, [ open, triggerRef ] );

	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		const closeOutside = ( event ) => {
			if ( ! wrapperRef.current?.contains( event.target ) ) {
				setOpen( false );
			}
		};
		document.addEventListener( 'click', closeOutside );
		return () => document.removeEventListener( 'click', closeOutside );
	}, [ open ] );

	return (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions -- Escape closes the menu from any item inside it.
		<div
			ref={ wrapperRef }
			className="storesuite-dropdown storesuite-row-actions"
			onKeyDown={ ( event ) => {
				if ( event.key === 'Escape' && open ) {
					event.preventDefault();
					event.stopPropagation();
					setOpen( false );
					triggerRef.current.focus();
				}
			} }
		>
			<button
				ref={ triggerRef }
				type="button"
				className="storesuite-dropdown-icon storesuite-react-row-actions-trigger"
				aria-label={ sprintf(
					/* translators: %s: name of the list row. */
					__( 'Actions for %s', 'storesuite' ),
					label
				) }
				aria-expanded={ open }
				aria-controls={ menuId }
				onClick={ () => setOpen( ! open ) }
			>
				<svg
					width="20"
					height="20"
					fill="currentColor"
					aria-hidden="true"
					focusable="false"
				>
					<use href="#storesuite-icon-three-dots" />
				</svg>
			</button>
			<ul
				ref={ menuRef }
				className="storesuite-dropdown-menu"
				id={ menuId }
				hidden={ ! open }
			>
				{ actions.map( ( action ) => (
					<li key={ action.label }>
						{ action.href ? (
							<a href={ action.href } className="dropdown-link">
								{ action.label }
							</a>
						) : (
							<button
								type="button"
								className="inline-button dropdown-link"
								disabled={ action.disabled }
								onClick={ () => {
									triggerRef.current.focus();
									setOpen( false );
									action.onSelect();
								} }
							>
								{ action.label }
							</button>
						) }
					</li>
				) ) }
			</ul>
		</div>
	);
}
