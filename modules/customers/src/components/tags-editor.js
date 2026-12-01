import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice, Spinner } from '@wordpress/components';
import Card from './card';
import Field from './field';
import { fetchCustomerTags, setCustomerTags } from '../api';

export default function TagsEditor( { customerId } ) {
	const [ tags, setTags ] = useState( null );
	const [ input, setInput ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ retry, setRetry ] = useState( 0 );

	useEffect( () => {
		let active = true;
		fetchCustomerTags( customerId )
			.then( ( list ) => {
				if ( active ) {
					setTags( list );
				}
			} )
			.catch( () => {
				if ( active ) {
					setError( __( 'Tags could not be loaded.', 'storesuite' ) );
				}
			} );
		return () => {
			active = false;
		};
	}, [ customerId, retry ] );

	async function save( names ) {
		setError( '' );
		setSaving( true );
		try {
			setTags( await setCustomerTags( customerId, names ) );
			return true;
		} catch ( failure ) {
			setError(
				failure.message ||
					__( 'Tags could not be saved.', 'storesuite' )
			);
			return false;
		} finally {
			setSaving( false );
		}
	}

	async function add( event ) {
		event.preventDefault();
		const name = input.trim().replace( /,$/, '' );
		const existing = tags.map( ( tag ) => tag.name );
		if (
			name &&
			! saving &&
			( existing.includes( name ) ||
				( await save( [ ...existing, name ] ) ) )
		) {
			setInput( '' );
		}
	}

	return (
		<Card title={ __( 'Manual tags', 'storesuite' ) }>
			{ error && (
				<Notice
					status="error"
					isDismissible={ false }
					actions={
						tags
							? []
							: [
									{
										label: __( 'Retry', 'storesuite' ),
										onClick: () => {
											setError( '' );
											setRetry( retry + 1 );
										},
									},
							  ]
					}
				>
					{ error }
				</Notice>
			) }
			{ ! tags && ! error && <Spinner /> }
			{ tags && (
				<>
					<ul className="storesuite-tags-list">
						{ tags.map( ( tag ) => (
							<li
								key={ tag.id }
								className="storesuite-badge storesuite-tag-pill"
							>
								<span>{ tag.name }</span>
								<button
									type="button"
									disabled={ saving }
									aria-label={ sprintf(
										/* translators: %s: tag name. */
										__( 'Remove %s tag', 'storesuite' ),
										tag.name
									) }
									onClick={ () =>
										save(
											tags
												.filter(
													( item ) =>
														item.id !== tag.id
												)
												.map( ( item ) => item.name )
										)
									}
								>
									×
								</button>
							</li>
						) ) }
					</ul>
					<form className="storesuite-crm-tag-form" onSubmit={ add }>
						<Field
							label={ __( 'New tag', 'storesuite' ) }
							value={ input }
							onChange={ setInput }
							maxLength={ 100 }
						/>
						<button
							className="my-storesuite-button"
							type="submit"
							disabled={ saving || ! input.trim() }
						>
							{ __( 'Add tag', 'storesuite' ) }
						</button>
					</form>
				</>
			) }
		</Card>
	);
}
