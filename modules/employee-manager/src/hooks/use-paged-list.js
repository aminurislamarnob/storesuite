import { useEffect, useRef, useState } from '@wordpress/element';

/**
 * Load one page of a list whenever the query changes, after a short pause so
 * typing in a search box sends one request.
 *
 * Rows stay on screen while a later page loads (`loaded` stays true), so a
 * reload after an edit keeps the row, and the focus inside it, in place.
 *
 * @param {Object}   options
 * @param {Function} options.load             Resolves to `{ items, total }` for a query.
 * @param {Object}   options.query            Query; must include `page`.
 * @param {number}   options.perPage          Rows per page.
 * @param {Function} options.onPageOutOfRange Called with the last page when `page` is past it.
 * @param {string}   options.failure          Message when the request fails without one.
 * @return {Object} `{ items, total, loading, loaded, error, reload }`.
 */
export default function usePagedList( {
	load,
	query,
	perPage,
	onPageOutOfRange,
	failure,
} ) {
	const [ result, setResult ] = useState( { items: [], total: 0 } );
	const [ loading, setLoading ] = useState( true );
	const [ loaded, setLoaded ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ version, setVersion ] = useState( 0 );
	const callbacks = useRef( {} );
	callbacks.current = { load, onPageOutOfRange, failure };
	const key = JSON.stringify( query );

	useEffect( () => {
		let active = true;
		const current = JSON.parse( key );
		setLoading( true );
		setError( '' );

		const timer = setTimeout( async () => {
			try {
				const data = await callbacks.current.load( {
					...current,
					per_page: perPage,
				} );
				if ( ! active ) {
					return;
				}
				const lastPage = Math.max(
					1,
					Math.ceil( data.total / perPage )
				);
				if ( current.page > lastPage ) {
					active = false;
					callbacks.current.onPageOutOfRange( lastPage );
					return;
				}
				setResult( data );
			} catch ( caught ) {
				if ( active ) {
					setError( caught.message || callbacks.current.failure );
				}
			} finally {
				if ( active ) {
					setLoading( false );
					setLoaded( true );
				}
			}
		}, 200 );

		return () => {
			active = false;
			clearTimeout( timer );
		};
	}, [ key, perPage, version ] );

	return {
		...result,
		loading,
		loaded,
		error,
		reload: () => setVersion( ( value ) => value + 1 ),
	};
}
