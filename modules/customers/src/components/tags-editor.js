import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice, Spinner } from '@wordpress/components';
import Card from './card';
import Field from './field';
import { fetchCustomerTags, fetchTags, setCustomerTags } from '../api';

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
	const [ allTags, setAllTags ] = useState( [] );
	const [ input, setInput ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ retry, setRetry ] = useState( 0 );
	const [ status, setStatus ] = useState( '' );
	const form = useRef( null );
	const suggestionsId = useId();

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

	useEffect( () => {
		if ( ! canEdit ) {
			return undefined;
		}
		let active = true;
		fetchTags()
			.then( ( list ) => {
				if ( active && Array.isArray( list ) ) {
					setAllTags( list );
				}
			} )
			.catch( () => {} );
		return () => {
			active = false;
		};
	}, [ canEdit, retry ] );

	async function save( names, message ) {
		setError( '' );
		setStatus( '' );
		setSaving( true );
		try {
			const updated = await setCustomerTags( customerId, names );
			setTags( updated );
			setStatus( message );
			fetchTags()
				.then( ( list ) => {
					if ( Array.isArray( list ) ) {
						setAllTags( list );
					}
				} )
				.catch( () => {} );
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

	async function addTagByName( rawName ) {
		const name = rawName.trim().replace( /,$/, '' );
		const existing = tags.map( ( tag ) => tag.name );
		const hasTag = existing.some(
			( item ) => item.toLowerCase() === name.toLowerCase()
		);
		if (
			name &&
			! saving &&
			( hasTag ||
				( await save(
					[ ...existing, name ],
					__( 'Tag added.', 'storesuite' )
				) ) )
		) {
			setInput( '' );
		}
	}

	async function add( event ) {
		event.preventDefault();
		await addTagByName( input );
	}

	const assignedNames = new Set(
		( tags || [] ).map( ( tag ) => tag.name.toLowerCase() )
	);
	const availableTags = allTags.filter(
		( tag ) => ! assignedNames.has( tag.name.toLowerCase() )
	);
	const query = input.trim().toLowerCase();
	const suggestedTags = query
		? availableTags.filter( ( tag ) =>
				tag.name.toLowerCase().includes( query )
			)
		: availableTags;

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
						<>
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
									list={
										availableTags.length
											? suggestionsId
											: undefined
									}
									autoComplete="off"
								/>
								{ availableTags.length > 0 && (
									<datalist id={ suggestionsId }>
										{ availableTags.map( ( tag ) => (
											<option
												key={ tag.id }
												value={ tag.name }
											/>
										) ) }
									</datalist>
								) }
								<button
									className="my-storesuite-button"
									type="submit"
									disabled={ saving || ! input.trim() }
								>
									{ __( 'Add tag', 'storesuite' ) }
								</button>
							</form>
							{ suggestedTags.length > 0 && (
								<div className="storesuite-tags-reuse">
									<p className="storesuite-tags-reuse-label">
										{ __( 'Existing tags', 'storesuite' ) }
									</p>
									<ul
										className="storesuite-tags-suggestions"
										aria-label={ __(
											'Existing tags',
											'storesuite'
										) }
									>
										{ suggestedTags.map( ( tag ) => (
											<li key={ tag.id }>
												<button
													type="button"
													className="storesuite-badge storesuite-tag-suggestion"
													disabled={ saving }
													aria-label={ sprintf(
														/* translators: %s: tag name. */
														__(
															'Add %s tag',
															'storesuite'
														),
														tag.name
													) }
													onClick={ () =>
														addTagByName( tag.name )
													}
												>
													<span aria-hidden="true">
														+
													</span>
													<span>{ tag.name }</span>
												</button>
											</li>
										) ) }
									</ul>
								</div>
							) }
						</>
					) }
				</>
			) }
		</Card>
	);
}
