import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Notice, Spinner } from '@wordpress/components';
import Card from './card';
import Field from './field';
import { addNote, deleteNote, fetchNotes } from '../api';

export default function NotesPanel( { customerId } ) {
	const [ notes, setNotes ] = useState( null );
	const [ draft, setDraft ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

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

	async function save( action ) {
		setBusy( true );
		setError( '' );
		try {
			await action();
			setNotes( await fetchNotes( customerId ) );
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
		}
	}

	return (
		<Card title={ __( 'Internal notes', 'storesuite' ) }>
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			<form
				className="storesuite-crm-note-form"
				onSubmit={ ( event ) => {
					event.preventDefault();
					save( async () => {
						await addNote( customerId, draft );
						setDraft( '' );
					} );
				} }
			>
				<Field
					as="textarea"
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
			{ ! notes && <Spinner /> }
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
								<button
									type="button"
									className="inline-button storesuite-crm-delete-note"
									disabled={ busy }
									onClick={ () =>
										save( () => deleteNote( note.id ) )
									}
								>
									{ __( 'Delete note', 'storesuite' ) }
								</button>
							</div>
						</li>
					) ) }
				</ul>
			) }
		</Card>
	);
}
