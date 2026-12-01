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
	const [ query, setQuery ] = useState( emptyQuery );

	useEffect( () => {
		const onPop = () => setId( readCustomerId() );
		window.addEventListener( 'popstate', onPop );
		return () => window.removeEventListener( 'popstate', onPop );
	}, [] );

	function navigate( customerId ) {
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
