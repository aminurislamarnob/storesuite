/**
 * ProductFilter — a combobox that narrows the reviews list to one product.
 * Typing searches products by name through the module's own product lookup,
 * which needs only Reviews view. The address keeps only the product ID, so
 * the name is looked up again when a page opens with a product filter.
 */
import { useState, useEffect, useRef, useId } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ChevronDown, X } from 'lucide-react';
import { lookupProducts } from '../lib/api';
import { cn } from '../lib/utils';

// Wait this long after the last key before looking products up.
const LOOKUP_DELAY = 250;

/**
 * @param {Object}                      props
 * @param {number}                      props.productId Filtered product ID, 0 for none.
 * @param {(productId: number) => void} props.onChange  Called with the new product ID (0 clears).
 * @param {string}                      props.className Wrapper classes.
 */
export default function ProductFilter( { productId, onChange, className } ) {
	const id = useId();
	const listId = `${ id }-products`;
	const [ name, setName ] = useState( '' );
	const [ text, setText ] = useState( '' );
	const [ open, setOpen ] = useState( false );
	const [ options, setOptions ] = useState( [] );
	const [ loading, setLoading ] = useState( false );
	const [ active, setActive ] = useState( -1 );
	const [ term, setTerm ] = useState( null );
	const request = useRef( 0 );
	// Product ID => name, for the products seen here.
	const names = useRef( new Map() );

	// Name the product the filter holds, e.g. after a reload or back.
	useEffect( () => {
		const label = ( value ) => {
			setName( value );
			setText( value );
		};
		if ( ! productId ) {
			label( '' );
			return;
		}
		if ( names.current.has( productId ) ) {
			label( names.current.get( productId ) );
			return;
		}
		let current = true;
		const fallback = sprintf(
			/* translators: %d: product ID. */
			__( 'Product #%d', 'storesuite' ),
			productId
		);
		lookupProducts( { include: [ productId ] } )
			.then( ( products ) => {
				const product = ( products || [] ).find(
					( item ) => item.id === productId
				);
				if ( product ) {
					names.current.set( product.id, product.name );
				}
				return product ? product.name : fallback;
			} )
			.catch( () => fallback )
			.then( ( value ) => current && label( value ) );
		return () => {
			current = false;
		};
	}, [ productId ] );

	// Look products up while the list is open, a moment after typing stops.
	useEffect( () => {
		if ( term === null ) {
			return;
		}
		const ticket = ++request.current;
		setLoading( true );
		const timer = setTimeout( () => {
			lookupProducts( { search: term } )
				.then( ( products ) => {
					if ( ticket === request.current ) {
						setOptions( products || [] );
						setActive( -1 );
					}
				} )
				.catch( () => ticket === request.current && setOptions( [] ) )
				.finally(
					() => ticket === request.current && setLoading( false )
				);
		}, LOOKUP_DELAY );
		return () => clearTimeout( timer );
	}, [ term ] );

	function show( search ) {
		setOpen( true );
		setTerm( search );
	}

	function close() {
		setOpen( false );
		setTerm( null );
		setActive( -1 );
		request.current++;
		setLoading( false );
	}

	function choose( product ) {
		close();
		names.current.set( product.id, product.name );
		setName( product.name );
		setText( product.name );
		if ( product.id !== productId ) {
			onChange( product.id );
		}
	}

	function clear() {
		close();
		setName( '' );
		setText( '' );
		if ( productId ) {
			onChange( 0 );
		}
	}

	function onKeyDown( event ) {
		if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
			event.preventDefault();
			if ( ! open ) {
				show( '' );
				return;
			}
			const step = event.key === 'ArrowDown' ? 1 : -1;
			setActive( ( index ) =>
				options.length
					? ( index + step + options.length ) % options.length
					: -1
			);
		} else if ( event.key === 'Enter' && open && options[ active ] ) {
			event.preventDefault();
			choose( options[ active ] );
		} else if ( event.key === 'Escape' && open ) {
			event.preventDefault();
			close();
			setText( name );
		}
	}

	function onBlur() {
		close();
		// Emptying the box and leaving it drops the filter.
		if ( ! text.trim() ) {
			clear();
			return;
		}
		setText( name );
	}

	const activeId =
		open && options[ active ] ? `${ id }-${ active }` : undefined;

	return (
		<div className={ cn( 'ss:relative', className ) }>
			<input
				type="text"
				role="combobox"
				aria-label={ __( 'Filter by product', 'storesuite' ) }
				aria-autocomplete="list"
				aria-expanded={ open }
				aria-controls={ listId }
				aria-activedescendant={ activeId }
				autoComplete="off"
				placeholder={ __( 'All products', 'storesuite' ) }
				value={ text }
				onChange={ ( event ) => {
					setText( event.target.value );
					show( event.target.value.trim() );
				} }
				onFocus={ ( event ) => event.target.select() }
				onClick={ () => ! open && show( '' ) }
				onKeyDown={ onKeyDown }
				onBlur={ onBlur }
				className="ss:h-10 ss:w-full ss:rounded-md ss:border ss:border-input ss:bg-background ss:py-2 ss:pl-3 ss:pr-9 ss:text-sm ss:text-foreground ss:outline-none ss:transition-colors ss:placeholder:text-muted-foreground ss:focus:border-primary"
			/>
			{ productId ? (
				<button
					type="button"
					aria-label={ __( 'Clear product filter', 'storesuite' ) }
					onClick={ clear }
					className="ss:absolute ss:right-1 ss:top-1/2 ss:flex ss:h-8 ss:w-8 ss:-translate-y-1/2 ss:items-center ss:justify-center ss:rounded-md ss:text-muted-foreground ss:hover:bg-muted ss:hover:text-foreground"
				>
					<X
						aria-hidden="true"
						focusable="false"
						className="ss:h-4 ss:w-4"
					/>
				</button>
			) : (
				<ChevronDown
					aria-hidden="true"
					focusable="false"
					className="ss:pointer-events-none ss:absolute ss:right-3 ss:top-1/2 ss:h-4 ss:w-4 ss:-translate-y-1/2 ss:opacity-60"
				/>
			) }
			<ul
				id={ listId }
				role="listbox"
				aria-label={ __( 'Products', 'storesuite' ) }
				hidden={ ! open || ! options.length }
				className="ss:absolute ss:left-0 ss:right-0 ss:z-50 ss:mt-1 ss:max-h-72 ss:overflow-y-auto ss:rounded-md ss:border ss:border-input ss:bg-popover ss:p-1 ss:text-popover-foreground ss:shadow-lg"
			>
				{ options.map( ( product, index ) => (
					// The box keeps the focus and handles the keys for its
					// options (aria-activedescendant).
					// eslint-disable-next-line jsx-a11y/click-events-have-key-events
					<li
						key={ product.id }
						id={ `${ id }-${ index }` }
						role="option"
						aria-selected={ product.id === productId }
						// Keep the focus in the box so the click lands.
						onMouseDown={ ( event ) => event.preventDefault() }
						onClick={ () => choose( product ) }
						className={ cn(
							'ss:cursor-pointer ss:select-none ss:rounded-sm ss:px-3 ss:py-1.5 ss:text-sm',
							index === active && 'ss:bg-muted',
							product.id === productId && 'ss:font-medium'
						) }
					>
						{ product.name }
					</li>
				) ) }
			</ul>
			{ open && ! options.length && (
				<div
					role="status"
					className="ss:absolute ss:left-0 ss:right-0 ss:z-50 ss:mt-1 ss:rounded-md ss:border ss:border-input ss:bg-popover ss:px-3 ss:py-2 ss:text-sm ss:text-muted-foreground ss:shadow-lg"
				>
					{ loading
						? __( 'Searching products…', 'storesuite' )
						: __( 'No products found.', 'storesuite' ) }
				</div>
			) }
		</div>
	);
}
