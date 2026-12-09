import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice, Spinner } from '@wordpress/components';
import Card from './card';
import Field from './field';
import { addNote, deleteNote, fetchNotes } from '../api';

/**
 * Internal notes on a customer. Adding and deleting need Customers edit;
 * without it the notes are read-only.
 *
 * @param {Object}  props
 * @param {number}  props.customerId Customer ID.
 * @param {boolean} props.canEdit    Whether the user may add and delete notes.
 */
export default function NotesPanel( { customerId, canEdit = false } ) {
	const [ notes, setNotes ] = useState( null );
	const [ draft, setDraft ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ status, setStatus ] = useState( '' );
	const form = useRef( null );

	useEffect( () => {
		let active = true;
		fetchNotes( customerId )
			.then( ( data ) => {
				if ( active ) {
					setNotes( data );
				}
			} )
			.catch( () => {
				if ( active ) {
					setNotes( [] );
					setError(
						__( 'Notes could not be loaded.', 'storesuite' )
					);
				}
			} );
		return () => {
			active = false;
		};
	}, [ customerId ] );

	async function save( action, message ) {
		setBusy( true );
		setError( '' );
		setStatus( '' );
		try {
			await action();
			setNotes( await fetchNotes( customerId ) );
			setStatus( message );
		} catch ( failure ) {
			setError(
				failure.message ||
					__(
						'The note change could not be completed.',
						'storesuite'
					)
			);
		} finally {
			setBusy( false );
			form.current?.elements.namedItem( 'note' )?.focus();
		}
	}

	return (
		<Card title={ __( 'Internal notes', 'storesuite' ) }>
			<span className="screen-reader-text" role="status">
				{ ! notes ? __( 'Loading notes…', 'storesuite' ) : status }
			</span>
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			{ canEdit && (
				<form
					ref={ form }
					className="storesuite-crm-note-form"
					onSubmit={ ( event ) => {
						event.preventDefault();
						save(
							async () => {
								await addNote( customerId, draft );
								setDraft( '' );
							},
							__( 'Note added.', 'storesuite' )
						);
					} }
				>
					<Field
						as="textarea"
						name="note"
						rows={ 3 }
						label={ __( 'Private note', 'storesuite' ) }
						value={ draft }
						onChange={ setDraft }
						maxLength={ 5000 }
					/>
					<button
						className="my-storesuite-button"
						type="submit"
						disabled={ busy || ! draft.trim() }
					>
						{ __( 'Add note', 'storesuite' ) }
					</button>
				</form>
			) }
			{ ! notes && (
				<span aria-hidden="true">
					<Spinner />
				</span>
			) }
			{ notes?.length === 0 && (
				<p>{ __( 'No notes yet.', 'storesuite' ) }</p>
			) }
			{ notes?.length > 0 && (
				<ul className="storesuite-notes-list">
					{ notes.map( ( note ) => (
						<li key={ note.id }>
							<div className="storesuite-note-body">
								{ note.note }
							</div>
							<div className="storesuite-note-meta">
								<span>
									{ note.author } · { note.created_h }
								</span>
								{ canEdit && (
									<button
										type="button"
										className="inline-button storesuite-crm-delete-note"
										aria-label={ sprintf(
											/* translators: %s: excerpt from the note. */
											__(
												'Delete note “%s”',
												'storesuite'
											),
											note.note.trim().slice( 0, 60 )
										) }
										disabled={ busy }
										onClick={ () =>
											save(
												() => deleteNote( note.id ),
												__(
													'Note deleted.',
													'storesuite'
												)
											)
										}
									>
										{ __( 'Delete note', 'storesuite' ) }
									</button>
								) }
							</div>
						</li>
					) ) }
				</ul>
			) }
		</Card>
	);
}
