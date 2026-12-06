/**
 * ReviewPanel — one review with every reply under it, in a sheet over the
 * reviews list. It loads the review itself (GET reviews/{id}).
 */
import { useState, useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { Pencil, Store, User } from 'lucide-react';
import { getReview } from '../lib/api';
import { cn } from '../lib/utils';
import Stars from './Stars';
import { StatusBadge, VerifiedOwner } from './ReviewBadges';
import ModerationButtons from './ModerationButtons';
import { canDelete, canModerate } from '../lib/moderation';
import ReviewEditForm from './ReviewEditForm';
import { Button } from './ui/button';
import { Skeleton } from './ui/skeleton';
import { toast } from './ui/sonner';
import {
	Sheet,
	SheetContent,
	SheetHeader,
	SheetBody,
	SheetTitle,
} from './ui/sheet';

/**
 * The reviewed product: a link to its dashboard page when the user may edit
 * products (the REST row then carries its `url`), else its name.
 *
 * @param {Object} props         Props.
 * @param {Object} props.product `{ id, name, url }`.
 */
function ProductName( { product } ) {
	if ( ! product.url ) {
		return product.name;
	}

	return (
		<a href={ product.url } className="storesuite-review-product-link">
			{ product.name }
		</a>
	);
}

/**
 * The review itself: product, date and the whole text, or what replaces the
 * text (the edit form) when given.
 *
 * @param {Object}  props          Props.
 * @param {Object}  props.review   The review, as GET reviews/{id} returns it.
 * @param {Element} props.children Shown in place of the text.
 */
function ReviewDetails( { review, children } ) {
	return (
		<>
			<dl className="storesuite-review-facts ss:grid ss:grid-cols-[auto_1fr] ss:gap-x-4 ss:gap-y-2 ss:text-sm">
				<dt className="ss:text-muted-foreground">
					{ __( 'Product', 'storesuite' ) }
				</dt>
				<dd>
					<ProductName product={ review.product } />
				</dd>
				<dt className="ss:text-muted-foreground">
					{ __( 'Date', 'storesuite' ) }
				</dt>
				<dd>
					<time dateTime={ review.date_gmt }>{ review.date }</time>
				</dd>
			</dl>
			{ children || (
				<p className="storesuite-review-content ss:mt-5 ss:whitespace-pre-line ss:break-words">
					{ review.content }
				</p>
			) }
		</>
	);
}

/**
 * One reply: who wrote it, whether that is the store or a customer, when,
 * its status and its text.
 *
 * @param {Object} props       Props.
 * @param {Object} props.reply A reply, as GET reviews/{id} returns it.
 */
function Reply( { reply } ) {
	const KindIcon = reply.is_store_reply ? Store : User;

	return (
		<li
			className={ cn(
				'storesuite-review-reply ss:rounded-md ss:border ss:border-border ss:p-3',
				reply.is_store_reply ? 'is-store ss:bg-muted' : 'is-customer'
			) }
		>
			<div className="ss:flex ss:flex-wrap ss:items-center ss:gap-x-2 ss:gap-y-1 ss:text-sm">
				<span className="ss:font-medium ss:text-foreground">
					{ reply.author || __( 'Anonymous', 'storesuite' ) }
				</span>
				<span className="storesuite-review-reply-kind ss:inline-flex ss:items-center ss:gap-1 ss:text-xs ss:text-muted-foreground">
					<KindIcon
						aria-hidden="true"
						focusable="false"
						className="ss:h-3.5 ss:w-3.5"
					/>
					{ reply.is_store_reply
						? __( 'Store reply', 'storesuite' )
						: __( 'Customer reply', 'storesuite' ) }
				</span>
				<StatusBadge status={ reply.status } />
				<time
					dateTime={ reply.date_gmt }
					className="ss:ml-auto ss:text-xs ss:text-muted-foreground"
				>
					{ reply.date }
				</time>
			</div>
			<p className="ss:mt-2 ss:whitespace-pre-line ss:break-words ss:text-sm">
				{ reply.content }
			</p>
		</li>
	);
}

/**
 * Every reply under the review, oldest first.
 *
 * @param {Object}   props         Props.
 * @param {Object[]} props.replies Replies.
 */
function ReplyList( { replies } ) {
	return (
		<section className="storesuite-review-replies ss:mt-6 ss:border-t ss:border-border ss:pt-5">
			<div className="ss:mb-3 ss:font-semibold ss:text-foreground">
				{ __( 'Replies', 'storesuite' ) }
				{ replies.length > 0 && (
					<span className="ss:ml-2 ss:font-normal ss:text-muted-foreground">
						{ replies.length }
					</span>
				) }
			</div>
			{ replies.length ? (
				<ol
					className="ss:m-0 ss:flex ss:list-none ss:flex-col ss:gap-3 ss:p-0"
					aria-label={ __( 'Replies', 'storesuite' ) }
				>
					{ replies.map( ( reply ) => (
						<Reply key={ reply.id } reply={ reply } />
					) ) }
				</ol>
			) : (
				<p className="ss:text-sm ss:text-muted-foreground">
					{ __( 'No replies yet.', 'storesuite' ) }
				</p>
			) }
		</section>
	);
}

/**
 * Whether the user holds a Reviews action (the app config's `can`).
 *
 * @param {string} action Action key, e.g. `edit`.
 * @return {boolean} True when held.
 */
function userCan( action ) {
	return ( window.StoreSuiteReviews?.can || [] ).includes( action );
}

/**
 * Placeholder lines while the review loads.
 */
function PanelSkeleton() {
	return (
		<div className="ss:flex ss:flex-col ss:gap-3" aria-hidden="true">
			<Skeleton className="ss:h-4 ss:w-40" />
			<Skeleton className="ss:h-4 ss:w-32" />
			<Skeleton className="ss:mt-3 ss:h-4 ss:w-full" />
			<Skeleton className="ss:h-4 ss:w-full" />
			<Skeleton className="ss:h-4 ss:w-2/3" />
		</div>
	);
}

/**
 * Whether a failed request says the review does not exist (or is not a
 * product review).
 *
 * @param {Object} failure The apiFetch rejection.
 * @return {boolean} True for a 404.
 */
function isNotFound( failure ) {
	return (
		failure?.code === 'storesuite_review_not_found' ||
		failure?.data?.status === 404
	);
}

/**
 * The panel title: the reviewer, or what the panel shows instead.
 *
 * @param {Object|null} review   The loaded review.
 * @param {boolean}     notFound Whether the review does not exist.
 * @return {string} Title.
 */
function panelTitle( review, notFound ) {
	if ( review ) {
		return sprintf(
			/* translators: %s: reviewer name. */
			__( 'Review by %s', 'storesuite' ),
			review.author || __( 'Anonymous', 'storesuite' )
		);
	}

	return notFound
		? __( 'Review not found', 'storesuite' )
		: __( 'Review', 'storesuite' );
}

/**
 * The review panel.
 *
 * @param {Object}                   props             Props.
 * @param {number}                   props.reviewId    The review to show.
 * @param {() => void}               props.onClose     Called when the user closes the panel.
 * @param {(review: Object) => void} [props.onChange]  Called with the saved
 *                                                     review after a change made in the panel.
 * @param {(res: Object) => void}    [props.onChanged] Called with the status
 *                                                     route's response after a moderation action.
 */
export default function ReviewPanel( {
	reviewId,
	onClose,
	onChange,
	onChanged,
} ) {
	const [ review, setReview ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ failure, setFailure ] = useState( null );
	const [ attempt, setAttempt ] = useState( 0 );
	const [ editing, setEditing ] = useState( false );
	const editButton = useRef( null );
	const wasEditing = useRef( false );

	// Leaving the form (saved or cancelled) gives focus back to Edit.
	useEffect( () => {
		if ( wasEditing.current && ! editing ) {
			editButton.current?.focus();
		}
		wasEditing.current = editing;
	}, [ editing ] );

	useEffect( () => {
		let active = true;
		setReview( null );
		setFailure( null );
		setEditing( false );
		setLoading( true );
		getReview( reviewId )
			.then( ( res ) => active && setReview( res ) )
			.catch( ( error ) => active && setFailure( error || {} ) )
			.finally( () => active && setLoading( false ) );
		return () => {
			active = false;
		};
	}, [ reviewId, attempt ] );

	const notFound = !! failure && isNotFound( failure );

	function saved( next ) {
		setReview( next );
		setEditing( false );
		toast.success( __( 'Review updated.', 'storesuite' ) );
		onChange?.( next );
	}

	// The response carries the review as it is now. A review deleted for
	// good has nothing left to show, so the panel closes.
	function moderated( res, action ) {
		if ( res?.review ) {
			setReview( res.review );
		}
		onChanged?.( res );
		if ( action === 'delete' ) {
			onClose();
		}
	}

	return (
		<Sheet open onOpenChange={ ( open ) => ! open && onClose() }>
			<SheetContent
				className="storesuite-review-panel"
				aria-busy={ loading }
			>
				<SheetHeader>
					<SheetTitle>{ panelTitle( review, notFound ) }</SheetTitle>
					{ review && (
						<div className="ss:flex ss:flex-wrap ss:items-center ss:gap-x-3 ss:gap-y-2">
							<Stars rating={ review.rating } />
							<StatusBadge status={ review.status } />
							{ review.verified && <VerifiedOwner /> }
						</div>
					) }
					{ review && ( canModerate() || canDelete() ) && (
						<ModerationButtons
							review={ review }
							onChanged={ moderated }
						/>
					) }
				</SheetHeader>
				<SheetBody>
					<span className="screen-reader-text" role="status">
						{ loading && __( 'Loading the review…', 'storesuite' ) }
					</span>
					{ loading && <PanelSkeleton /> }
					{ notFound && (
						<p className="storesuite-review-not-found ss:text-sm">
							{ __(
								'This review does not exist, or it is not a product review. It may have been deleted permanently.',
								'storesuite'
							) }
						</p>
					) }
					{ failure && ! notFound && (
						<Notice
							className="storesuite-reviews-notice"
							status="error"
							isDismissible={ false }
							actions={ [
								{
									label: __( 'Retry', 'storesuite' ),
									onClick: () =>
										setAttempt( ( count ) => count + 1 ),
								},
							] }
						>
							{ failure.message ||
								__(
									'The review could not be loaded.',
									'storesuite'
								) }
						</Notice>
					) }
					{ review && (
						<>
							<ReviewDetails review={ review }>
								{ editing && (
									<ReviewEditForm
										review={ review }
										onSaved={ saved }
										onCancel={ () => setEditing( false ) }
									/>
								) }
							</ReviewDetails>
							{ ! editing && userCan( 'edit' ) && (
								<div className="storesuite-review-actions ss:mt-4 ss:flex ss:flex-wrap ss:gap-2">
									<Button
										ref={ editButton }
										type="button"
										variant="outline"
										size="sm"
										onClick={ () => setEditing( true ) }
									>
										<Pencil
											aria-hidden="true"
											focusable="false"
										/>
										{ __( 'Edit review', 'storesuite' ) }
									</Button>
								</div>
							) }
							<ReplyList replies={ review.replies } />
						</>
					) }
				</SheetBody>
			</SheetContent>
		</Sheet>
	);
}
