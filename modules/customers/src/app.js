import { useEffect, useState } from '@wordpress/element';
import CustomerList from './components/customer-list';
import CustomerProfile from './components/customer-profile';
import { profileUrl } from './util/navigation';

const emptyQuery = { search: '', type: '', tag: '', page: 1 };

function readCustomerId() {
	const id = new URL( window.location.href ).searchParams.get( 'customer' );
	return /^(r-[1-9]\d*|g-[a-f0-9]{64}|[1-9]\d*)$/.test( id ) ? id : '';
}

export default function App() {
	const [ id, setId ] = useState( readCustomerId );
	const [ returnCustomerId, setReturnCustomerId ] = useState( '' );
	const [ query, setQuery ] = useState( emptyQuery );

	useEffect( () => {
		const onPop = () => {
			const customerId = readCustomerId();
			if ( ! customerId ) {
				setReturnCustomerId( id );
			}
			setId( customerId );
		};
		window.addEventListener( 'popstate', onPop );
		return () => window.removeEventListener( 'popstate', onPop );
	}, [ id ] );

	function navigate( customerId ) {
		if ( ! customerId ) {
			setReturnCustomerId( id );
		}
		window.history.pushState( {}, '', profileUrl( customerId ) );
		setId( customerId );
		window.scrollTo( 0, 0 );
	}

	return id ? (
		<CustomerProfile
			key={ id }
			customerId={ id }
			onBack={ () => navigate( '' ) }
		/>
	) : (
		<CustomerList
			returnCustomerId={ returnCustomerId }
			query={ query }
			onQueryChange={ setQuery }
			onOpenProfile={ navigate }
			onCreate={ ( createdId ) => {
				setQuery( emptyQuery );
				navigate( createdId );
			} }
		/>
	);
}
