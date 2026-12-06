/**
 * ReviewEditForm — changes a review's text and stars in the review panel
 * (PUT reviews/{id}). Only what the user changed is sent, so a review whose
 * stored text carries markup keeps it when only its stars change.
 */
import { useState, useId } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Star } from 'lucide-react';
import { updateReview } from '../lib/api';
import { cancelOnEscape } from '../lib/escape';
import { cn } from '../lib/utils';
import { Button } from './ui/button';
import { Textarea } from './ui/textarea';

const STARS = [ 1, 2, 3, 4, 5 ];

/**
 * A 1 to 5 star picker: five radio buttons drawn as stars, so arrow keys
 * move the choice as in any radio group.
 *
 * @param {Object}                  props          Props.
 * @param {number|null}             props.value    Chosen stars, or null.
 * @param {(stars: number) => void} props.onChange Called with the new stars.
 * @param {boolean}                 props.disabled Whether it is locked.
 */
function StarPicker( { value, onChange, disabled } ) {
	const name = useId();
	const [ hover, setHover ] = useState( 0 );
	const shown = hover || value || 0;

	return (
		<fieldset className="ss:m-0 ss:flex ss:min-w-0 ss:flex-col ss:gap-2 ss:p-0">
			<legend className="ss:mb-2 ss:p-0 ss:text-sm ss:font-medium">
				{ __( 'Rating', 'storesuite' ) }
			</legend>
			<div
				className="storesuite-review-star-picker ss:inline-flex ss:items-center ss:gap-1"
				onMouseLeave={ () => setHover( 0 ) }
			>
				{ STARS.map( ( star ) => (
					<label
						key={ star }
						htmlFor={ `${ name }-${ star }` }
						className="ss:relative ss:cursor-pointer ss:p-0.5"
						onMouseEnter={ () => ! disabled && setHover( star ) }
					>
						<input
							id={ `${ name }-${ star }` }
							type="radio"
							name={ name }
							value={ star }
							checked={ value === star }
							disabled={ disabled }
							onChange={ () => onChange( star ) }
							className="ss:sr-only"
						/>
						<Star
							aria-hidden="true"
							focusable="false"
							className={ cn(
								'ss:h-6 ss:w-6 ss:rounded-sm',
								star <= shown
									? 'storesuite-review-star-on'
									: 'storesuite-review-star-off'
							) }
							fill={ star <= shown ? 'currentColor' : 'none' }
						/>
						<span className="ss:sr-only">
							{ sprintf(
								/* translators: %d: number of stars, 1 to 5. */
								_n( '%d star', '%d stars', star, 'storesuite' ),
								star
							) }
						</span>
					</label>
				) ) }
			</div>
		</fieldset>
	);
}

/**
 * The edit form.
 *
 * @param {Object}                   props          Props.
 * @param {Object}                   props.review   The review, as GET reviews/{id} returns it.
 * @param {(review: Object) => void} props.onSaved  Called with the saved review.
 * @param {() => void}               props.onCancel Called when the user leaves without saving.
 */
export default function ReviewEditForm( { review, onSaved, onCancel } ) {
	const textId = useId();
	const errorId = useId();
	const [ content, setContent ] = useState( review.content );
	const [ rating, setRating ] = useState( review.rating || null );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	function submit( event ) {
		event.preventDefault();

		if ( ! content.trim() ) {
			setError( __( 'Write the review text.', 'storesuite' ) );
			return;
		}

		const changes = {};
		if ( content !== review.content ) {
			changes.content = content;
		}
		if ( rating && rating !== review.rating ) {
			changes.rating = rating;
		}
		if ( ! Object.keys( changes ).length ) {
			onCancel();
			return;
		}

		setSaving( true );
		setError( '' );
		updateReview( review.id, changes )
			.then( onSaved )
			.catch( ( failure ) => {
				setSaving( false );
				setError(
					failure?.message ||
						__( 'The review could not be saved.', 'storesuite' )
				);
			} );
	}

	return (
		<form
			className="storesuite-review-edit-form ss:mt-5 ss:flex ss:flex-col ss:gap-4"
			aria-label={ __( 'Edit review', 'storesuite' ) }
			onSubmit={ submit }
			{ ...cancelOnEscape( saving, onCancel ) }
			noValidate
		>
			<StarPicker
				value={ rating }
				onChange={ setRating }
				disabled={ saving }
			/>
			<div className="ss:flex ss:flex-col ss:gap-2">
				<label htmlFor={ textId } className="ss:text-sm ss:font-medium">
					{ __( 'Review text', 'storesuite' ) }
				</label>
				<Textarea
					id={ textId }
					value={ content }
					rows={ 6 }
					disabled={ saving }
					aria-invalid={ !! error }
					aria-describedby={ error ? errorId : undefined }
					onChange={ ( event ) => setContent( event.target.value ) }
					// eslint-disable-next-line jsx-a11y/no-autofocus -- The user asked to edit this text.
					autoFocus
				/>
			</div>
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
					{ saving
						? __( 'Saving…', 'storesuite' )
						: __( 'Save changes', 'storesuite' ) }
				</Button>
				<Button
					type="button"
					variant="outline"
					size="sm"
					disabled={ saving }
					onClick={ onCancel }
				>
					{ __( 'Cancel', 'storesuite' ) }
				</Button>
			</div>
		</form>
	);
}
