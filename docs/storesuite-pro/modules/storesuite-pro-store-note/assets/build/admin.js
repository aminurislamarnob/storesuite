( function ( wp ) {
	'use strict';

	const { Card, CardBody, Notice, Spinner } = wp.components;
	const { createElement, useEffect, useState } = wp.element;
	const { __ } = wp.i18n;
	const slug = 'storesuite-pro-store-note';

	function StoreNoteScreen() {
		const [ note, setNote ] = useState( null );
		const [ error, setError ] = useState( '' );

		useEffect( () => {
			let mounted = true;

			wp.apiFetch( { path: `/storesuite/v1/modules/${ slug }/settings` } )
				.then( ( response ) => {
					if ( mounted ) {
						setNote( response.values.note );
					}
				} )
				.catch( () => {
					if ( mounted ) {
						setError(
							__(
								'The store note could not be loaded.',
								'storesuite-pro'
							)
						);
					}
				} );

			return () => {
				mounted = false;
			};
		}, [] );

		let content;
		if ( error ) {
			content = createElement(
				Notice,
				{ status: 'error', isDismissible: false },
				error
			);
		} else if ( note === null ) {
			content = createElement( Spinner );
		} else {
			content = createElement(
				'p',
				null,
				note || __( 'No handoff note yet.', 'storesuite-pro' )
			);
		}

		return createElement(
			'div',
			{ className: 'storesuite-section storesuite-section--narrow' },
			createElement(
				Card,
				{ className: 'storesuite-form-header-card' },
				createElement(
					CardBody,
					{ className: 'storesuite-form-section-header' },
					createElement(
						'h3',
						{ className: 'storesuite-section-title' },
						__( 'Store Note', 'storesuite-pro' )
					)
				)
			),
			createElement(
				Card,
				null,
				createElement(
					CardBody,
					null,
					content,
					createElement(
						'a',
						{ href: `#/modules/${ slug }`, className: 'button' },
						__( 'Edit note', 'storesuite-pro' )
					)
				)
			)
		);
	}

	wp.hooks.addFilter(
		'storesuite_admin_routes',
		'storesuite-pro/store-note',
		( routes ) => [
			...routes,
			{ path: `/${ slug }`, element: StoreNoteScreen },
		]
	);
} )( window.wp );
