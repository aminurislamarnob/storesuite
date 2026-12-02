export function profileUrl( id ) {
	const url = new URL( window.location.href );
	if ( id ) {
		url.searchParams.set( 'customer', id );
	} else {
		url.searchParams.delete( 'customer' );
	}
	return url.toString();
}
