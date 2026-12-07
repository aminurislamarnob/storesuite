/**
 * ReplyForm — the text of a store reply: the reply box under a review, and
 * the form that edits a store reply in place. The parent sends the text; the
 * form shows a refusal under the box and keeps the text until it is saved.
 */
import { useState, useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { cancelOnEscape } from '../lib/escape';
import { Button } from './ui/button';
import { Textarea } from './ui/textarea';

/**
 * The form.
 *
 * @param {Object}                            props                Props.
 * @param {string}                            props.label          The box's name.
 * @param {string}                            props.submitLabel    The send button's name.
 * @param {string}                            props.busyLabel      The send button's name while sending.
 * @param {string}                            [props.initial]      Text to start from.
 * @param {(text: string) => Promise<Object>} props.onSubmit       Sends the text.
 * @param {() => void}                        [props.onCancel]     Shows a Cancel button that calls it;
 *                                                                 Escape in the form calls it too.
 * @param {boolean}                           [props.clearOnSave]  Empty the box once sent.
 * @param {boolean}                           [props.focusOnMount] Focus the box on mount.
 */
export default function ReplyForm( {
	label,
	submitLabel,
	busyLabel,
	initial = '',
	onSubmit,
	onCancel,
	clearOnSave = false,
	focusOnMount = false,
} ) {
	const textId = useId();
	const errorId = useId();
	const [ text, setText ] = useState( initial );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	function submit( event ) {
		event.preventDefault();

		if ( ! text.trim() ) {
			setError( __( 'Write the reply text.', 'storesuite' ) );
			return;
		}

		setSaving( true );
		setError( '' );
		onSubmit( text )
			.then( () => {
				setSaving( false );
				if ( clearOnSave ) {
					setText( '' );
				}
			} )
			.catch( ( failure ) => {
				setSaving( false );
				setError(
					failure?.message ||
						__( 'The reply could not be saved.', 'storesuite' )
				);
			} );
	}

	return (
		<form
			className="storesuite-review-reply-form ss:flex ss:flex-col ss:gap-2"
			aria-label={ label }
			onSubmit={ submit }
			{ ...( onCancel && cancelOnEscape( saving, onCancel ) ) }
			noValidate
		>
			<label htmlFor={ textId } className="ss:text-sm ss:font-medium">
				{ label }
			</label>
			<Textarea
				id={ textId }
				value={ text }
				rows={ 4 }
				className="ss:min-h-24"
				disabled={ saving }
				aria-invalid={ !! error }
				aria-describedby={ error ? errorId : undefined }
				onChange={ ( event ) => setText( event.target.value ) }
				// eslint-disable-next-line jsx-a11y/no-autofocus -- Only when the user asked to edit this text.
				autoFocus={ focusOnMount }
			/>
			{ error && (
				<p
					id={ errorId }
					role="alert"
					className="storesuite-review-edit-error ss:text-sm"
				>
					{ error }
				</p>
			) }
			<div className="ss:flex ss:flex-wrap ss:gap-2">
				<Button type="submit" size="sm" disabled={ saving }>
					{ saving ? busyLabel : submitLabel }
				</Button>
				{ onCancel && (
					<Button
						type="button"
						variant="outline"
						size="sm"
						disabled={ saving }
						onClick={ onCancel }
					>
						{ __( 'Cancel', 'storesuite' ) }
					</Button>
				) }
			</div>
		</form>
	);
}
