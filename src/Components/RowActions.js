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
	const pendingFocusRef = useRef( null );

	function getMenuItems() {
		if ( ! menuRef.current ) {
			return [];
		}
		return Array.from(
			menuRef.current.querySelectorAll( 'a[href], button:not(:disabled)' )
		).filter( ( item ) => ! item.hidden );
	}

	useLayoutEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		const release = window.StoreSuiteRowActions?.float(
			triggerRef.current,
			menuRef.current
		);
		if ( pendingFocusRef.current ) {
			const target = pendingFocusRef.current;
			pendingFocusRef.current = null;
			const items = getMenuItems();
			if ( items.length ) {
				items[ target === 'last' ? items.length - 1 : 0 ].focus();
			}
		}
		return release;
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

	function handleKeyDown( event ) {
		if ( event.key === 'Escape' && open ) {
			event.preventDefault();
			event.stopPropagation();
			setOpen( false );
			triggerRef.current.focus();
			return;
		}

		const isArrowDown = event.key === 'ArrowDown';
		const isArrowUp = event.key === 'ArrowUp';
		const isHome = event.key === 'Home';
		const isEnd = event.key === 'End';
		if ( ! isArrowDown && ! isArrowUp && ! isHome && ! isEnd ) {
			return;
		}

		const onTrigger = event.target === triggerRef.current;
		if ( onTrigger && ( isArrowDown || isArrowUp ) ) {
			event.preventDefault();
			if ( ! open ) {
				pendingFocusRef.current = isArrowDown ? 'first' : 'last';
				setOpen( true );
				return;
			}
			const items = getMenuItems();
			if ( items.length ) {
				items[ isArrowDown ? 0 : items.length - 1 ].focus();
			}
			return;
		}

		if (
			! open ||
			onTrigger ||
			! menuRef.current?.contains( event.target )
		) {
			return;
		}

		const items = getMenuItems();
		if ( ! items.length ) {
			return;
		}

		event.preventDefault();
		const currentIndex = items.indexOf( event.target );
		if ( isHome ) {
			items[ 0 ].focus();
		} else if ( isEnd ) {
			items[ items.length - 1 ].focus();
		} else if ( isArrowDown ) {
			items[ ( currentIndex + 1 ) % items.length ].focus();
		} else if ( isArrowUp ) {
			items[ ( currentIndex - 1 + items.length ) % items.length ].focus();
		}
	}

	return (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions -- Keyboard navigation (Escape, ArrowUp, ArrowDown, Home, End) manages focus across the menu.
		<div
			ref={ wrapperRef }
			className="storesuite-dropdown storesuite-row-actions"
			onKeyDown={ handleKeyDown }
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
