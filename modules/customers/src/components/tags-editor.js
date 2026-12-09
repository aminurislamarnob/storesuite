import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice, Spinner } from '@wordpress/components';
import Card from './card';
import Field from './field';
import { fetchCustomerTags, setCustomerTags } from '../api';

/**
 * A customer's manual tags. Adding and removing need Customers edit;
 * without it the tags are read-only.
 *
 * @param {Object}  props
 * @param {number}  props.customerId Customer ID.
 * @param {boolean} props.canEdit    Whether the user may change the tags.
 */
export default function TagsEditor( { customerId, canEdit = false } ) {
	const [ tags, setTags ] = useState( null );
	const [ input, setInput ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ retry, setRetry ] = useState( 0 );
	const [ status, setStatus ] = useState( '' );
	const form = useRef( null );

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

	async function save( names, message ) {
		setError( '' );
		setStatus( '' );
		setSaving( true );
		try {
			setTags( await setCustomerTags( customerId, names ) );
			setStatus( message );
			return true;
		} catch ( failure ) {
			setError(
				failure.message ||
					__( 'Tags could not be saved.', 'storesuite' )
			);
			return false;
		} finally {
			setSaving( false );
			form.current?.elements.namedItem( 'tag' )?.focus();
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
				( await save(
					[ ...existing, name ],
					__( 'Tag added.', 'storesuite' )
				) ) )
		) {
			setInput( '' );
		}
	}

	return (
		<Card title={ __( 'Manual tags', 'storesuite' ) }>
			<span className="screen-reader-text" role="status">
				{ ! tags && ! error
					? __( 'Loading tags…', 'storesuite' )
					: status }
			</span>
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
			{ ! tags && ! error && (
				<span aria-hidden="true">
					<Spinner />
				</span>
			) }
			{ tags && (
				<>
					<ul className="storesuite-tags-list">
						{ tags.map( ( tag ) => (
							<li
								key={ tag.id }
								className="storesuite-badge storesuite-tag-pill"
							>
								<span>{ tag.name }</span>
								{ canEdit && (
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
													.map(
														( item ) => item.name
													),
												__(
													'Tag removed.',
													'storesuite'
												)
											)
										}
									>
										×
									</button>
								) }
							</li>
						) ) }
					</ul>
					{ ! canEdit && tags.length === 0 && (
						<p>{ __( 'No tags yet.', 'storesuite' ) }</p>
					) }
					{ canEdit && (
						<form
							ref={ form }
							className="storesuite-crm-tag-form"
							onSubmit={ add }
						>
							<Field
								label={ __( 'New tag', 'storesuite' ) }
								name="tag"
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
					) }
				</>
			) }
		</Card>
	);
}
