import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { fetchRoles } from '../api';

export default function useRoles( enabled = true ) {
	const [ roles, setRoles ] = useState( [] );
	const [ loading, setLoading ] = useState( enabled );
	const [ error, setError ] = useState( '' );
	const [ version, setVersion ] = useState( 0 );

	useEffect( () => {
		if ( ! enabled ) {
			return;
		}

		let active = true;
		setLoading( true );
		setError( '' );
		fetchRoles()
			.then( ( items ) => active && setRoles( items ) )
			.catch( ( failure ) => {
				if ( active ) {
					setError(
						failure.message ||
							__( 'Roles could not be loaded.', 'storesuite' )
					);
				}
			} )
			.finally( () => active && setLoading( false ) );

		return () => {
			active = false;
		};
	}, [ enabled, version ] );

	const reload = () => setVersion( ( value ) => value + 1 );
	return { roles, loading, error, reload };
}
