/**
 * ReviewPanel — one review with every reply under it, in a sheet over the
 * reviews list. It loads the review itself (GET reviews/{id}).
 */
import { useState, useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';
import { Pencil, Store, Trash2, User } from 'lucide-react';
import { getReview, createReply, updateReply, deleteReply } from '../lib/api';
import { cn } from '../lib/utils';
import Stars from './Stars';
import { StatusBadge, VerifiedOwner } from './ReviewBadges';
import ModerationButtons from './ModerationButtons';
import { isSpamOrTrash } from '../lib/moderation';
import { userCan } from '../lib/config';
import { authorName } from '../lib/labels';
import { keepOpenForFormEscape } from '../lib/escape';
import useFocusReturn from '../lib/useFocusReturn';
import ReviewEditForm from './ReviewEditForm';
import ReplyForm from './ReplyForm';
import ConfirmDialog from './ConfirmDialog';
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
			<dl className="storesuite-review-facts">
				<div>
					<dt>{ __( 'Product', 'storesuite' ) }</dt>
					<dd>
						<ProductName product={ review.product } />
					</dd>
				</div>
				<div>
					<dt>{ __( 'Date', 'storesuite' ) }</dt>
					<dd>
						<time dateTime={ review.date_gmt }>
							{ review.date }
						</time>
					</dd>
				</div>
			</dl>
			{ children || (
				<p className="storesuite-review-content">{ review.content }</p>
			) }
		</>
	);
}

/**
 * One reply: who wrote it, whether that is the store or a customer, when,
 * its status and its text. Users who hold Reply edit and delete a store
 * reply; users who hold Moderate moderate a customer reply.
 *
 * @param {Object}                                  props             Props.
 * @param {Object}                                  props.reply       A reply, as GET reviews/{id} returns it.
 * @param {(next: Object, message: string) => void} props.onReplied   Called with the review
 *                                                                    and its replies after a reply change.
 * @param {(res: Object) => void}                   props.onModerated Called with the status
 *                                                                    route's response after a moderation action.
 */
function Reply( { reply, onReplied, onModerated } ) {
	const KindIcon = reply.is_store_reply ? Store : User;
	const [ editing, setEditing ] = useState( false );
	// Leaving the form (saved or cancelled) gives focus back to Edit.
	const editButton = useFocusReturn( editing );
	const author = authorName( reply );
	const storeControls = reply.is_store_reply && userCan( 'reply' );

	function save( text ) {
		return updateReply( reply.id, text ).then( ( next ) => {
			setEditing( false );
			onReplied( next, __( 'Reply updated.', 'storesuite' ) );
		} );
	}

	function remove() {
		deleteReply( reply.id )
			.then( ( next ) =>
				onReplied( next, __( 'Reply deleted.', 'storesuite' ) )
			)
			.catch( ( failure ) =>
				toast.error(
					failure?.message ||
						__( 'The reply could not be deleted.', 'storesuite' )
				)
			);
	}

	return (
		<li
			className={ cn(
				'storesuite-review-reply ss:rounded-md ss:border ss:border-border ss:p-3',
				reply.is_store_reply ? 'is-store ss:bg-muted' : 'is-customer'
			) }
		>
			<div className="storesuite-review-reply-meta ss:flex ss:flex-wrap ss:items-center ss:gap-x-2 ss:gap-y-1">
				<span className="storesuite-review-reply-author">
					{ author }
				</span>
				<span className="storesuite-review-reply-kind ss:inline-flex ss:items-center ss:gap-1">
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
				<time dateTime={ reply.date_gmt } className="ss:ms-auto">
					{ reply.date }
				</time>
			</div>
			{ editing ? (
				<div className="ss:mt-3">
					<ReplyForm
						label={ __( 'Edit reply', 'storesuite' ) }
						submitLabel={ __( 'Save reply', 'storesuite' ) }
						busyLabel={ __( 'Saving…', 'storesuite' ) }
						initial={ reply.content }
						focusOnMount
						onSubmit={ save }
						onCancel={ () => setEditing( false ) }
					/>
				</div>
			) : (
				<p className="storesuite-review-reply-text">
					{ reply.content }
				</p>
			) }
			{ ! reply.is_store_reply && userCan( 'moderate' ) && (
				<ModerationButtons
					review={ reply }
					isReply
					onChanged={ onModerated }
					className="ss:mt-3"
				/>
			) }
			{ ! editing && storeControls && (
				<div className="storesuite-review-reply-actions ss:mt-3 ss:flex ss:flex-wrap ss:gap-2">
					<Button
						ref={ editButton }
						type="button"
						variant="outline"
						size="sm"
						aria-label={ sprintf(
							/* translators: %s: reply author name. */
							__( 'Edit the reply by %s', 'storesuite' ),
							author
						) }
						onClick={ () => setEditing( true ) }
					>
						<Pencil aria-hidden="true" focusable="false" />
						{ __( 'Edit', 'storesuite' ) }
					</Button>
					<ConfirmDialog
						title={ __(
							'Delete this reply permanently?',
							'storesuite'
						) }
						description={ sprintf(
							/* translators: %s: reply author name. */
							__(
								'The reply by %s will be deleted. Any reply under it stays in the thread. This cannot be undone.',
								'storesuite'
							),
							author
						) }
						confirmLabel={ __( 'Delete reply', 'storesuite' ) }
						onConfirm={ remove }
					>
						<Button
							type="button"
							variant="outline"
							size="sm"
							className="storesuite-review-delete"
							aria-label={ sprintf(
								/* translators: %s: reply author name. */
								__( 'Delete the reply by %s', 'storesuite' ),
								author
							) }
						>
							<Trash2 aria-hidden="true" focusable="false" />
							{ __( 'Delete', 'storesuite' ) }
						</Button>
					</ConfirmDialog>
				</div>
			) }
		</li>
	);
}

/**
 * Every reply under the review, oldest first.
 *
 * @param {Object}                                  props             Props.
 * @param {Object[]}                                props.replies     Replies.
 * @param {(next: Object, message: string) => void} props.onReplied   Called with the review
 *                                                                    and its replies after a reply change.
 * @param {(res: Object) => void}                   props.onModerated Called with the status
 *                                                                    route's response after a moderation action.
 */
function ReplyList( { replies, onReplied, onModerated } ) {
	return (
		<section className="storesuite-review-replies ss:mt-6 ss:border-t ss:border-border ss:pt-5">
			<h3 className="storesuite-review-replies-title">
				{ __( 'Replies', 'storesuite' ) }
				{ replies.length > 0 && (
					<span className="ss:ms-2">{ replies.length }</span>
				) }
			</h3>
			{ replies.length ? (
				<ol
					className="ss:m-0 ss:flex ss:list-none ss:flex-col ss:gap-3 ss:p-0"
					aria-label={ __( 'Replies', 'storesuite' ) }
				>
					{ replies.map( ( reply ) => (
						<Reply
							key={ reply.id }
							reply={ reply }
							onReplied={ onReplied }
							onModerated={ onModerated }
						/>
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
 * The reply box under the review, for users who hold Reply. A review in
 * Spam or Trash takes no reply.
 *
 * @param {Object}                 props          Props.
 * @param {Object}                 props.review   The review.
 * @param {(next: Object) => void} props.onPosted Called with the review and
 *                                                its replies once posted.
 */
function ReplyBox( { review, onPosted } ) {
	if ( isSpamOrTrash( review.status ) ) {
		return null;
	}

	return (
		<div className="storesuite-review-reply-box ss:mt-5">
			<ReplyForm
				label={ __( 'Your reply', 'storesuite' ) }
				submitLabel={ __( 'Post reply', 'storesuite' ) }
				busyLabel={ __( 'Posting…', 'storesuite' ) }
				clearOnSave
				onSubmit={ ( text ) =>
					createReply( review.id, text ).then( onPosted )
				}
			/>
			{ review.status === 'pending' && (
				<p className="ss:mt-2 ss:text-xs ss:text-muted-foreground">
					{ __(
						'This review is waiting for approval. Replies show on the product page once it is approved.',
						'storesuite'
					) }
				</p>
			) }
		</div>
	);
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
			authorName( review )
		);
	}

	return notFound
		? __( 'Review not found', 'storesuite' )
		: __( 'Review', 'storesuite' );
}

/**
 * The review panel.
 *
 * @param {Object}                   props                Props.
 * @param {number}                   props.reviewId       The review to show, or zero when closed.
 * @param {Object}                   props.returnFocusRef The review button that opened the panel.
 * @param {() => void}               props.onClose        Called when the user closes the panel.
 * @param {(review: Object) => void} [props.onSaved]      Called with the review
 *                                                        after its text or stars were saved.
 * @param {(res: Object) => void}    [props.onModerated]  Called with the route's
 *                                                        response after a status change or a
 *                                                        permanent delete (the review's or a
 *                                                        customer reply's).
 */
export default function ReviewPanel( {
	reviewId,
	returnFocusRef,
	onClose,
	onSaved,
	onModerated,
} ) {
	const [ result, setResult ] = useState( null );
	const [ attempt, setAttempt ] = useState( 0 );
	const [ editing, setEditing ] = useState( false );
	// Leaving the form (saved or cancelled) gives focus back to Edit.
	const editButton = useFocusReturn( editing );
	const open = reviewId > 0;
	// Keep the outgoing review visible during the sheet's exit animation.
	const visibleResult = ! open || result?.id === reviewId ? result : null;
	const { review, failure } = visibleResult || {};
	const loading = ! visibleResult;

	useEffect( () => {
		if ( ! reviewId ) {
			return;
		}

		let active = true;
		setResult( null );
		setEditing( false );
		getReview( reviewId )
			.then(
				( res ) => active && setResult( { id: reviewId, review: res } )
			)
			.catch(
				( error ) =>
					active &&
					setResult( { id: reviewId, failure: error || {} } )
			);
		return () => {
			active = false;
		};
	}, [ reviewId, attempt ] );

	const notFound = !! failure && isNotFound( failure );

	function saved( next ) {
		setResult( { id: reviewId, review: next } );
		setEditing( false );
		toast.success( __( 'Review updated.', 'storesuite' ) );
		onSaved?.( next );
	}

	// A reply change answers with the review and its replies as they are now.
	function replied( next, message ) {
		setResult( { id: reviewId, review: next } );
		toast.success( message );
	}

	// The response carries the review as it is now. A review deleted for
	// good has nothing left to show, so the panel closes.
	function moderated( res, action ) {
		if ( res?.review ) {
			setResult( { id: reviewId, review: res.review } );
		}
		onModerated?.( res );
		if ( action === 'delete' ) {
			onClose();
		}
	}

	return (
		<Sheet
			open={ open }
			onOpenChange={ ( nextOpen ) => ! nextOpen && onClose() }
		>
			<SheetContent
				className="storesuite-review-panel"
				aria-busy={ loading }
				onEscapeKeyDown={ keepOpenForFormEscape }
				onCloseAutoFocus={ ( event ) => {
					const trigger = returnFocusRef.current;
					returnFocusRef.current = null;
					if ( trigger?.isConnected ) {
						event.preventDefault();
						trigger.focus();
					}
				} }
			>
				<SheetHeader className="storesuite-review-panel-header">
					<SheetTitle>{ panelTitle( review, notFound ) }</SheetTitle>
					{ review && (
						<div className="ss:flex ss:flex-wrap ss:items-center ss:gap-x-3 ss:gap-y-2">
							<Stars rating={ review.rating } />
							<StatusBadge status={ review.status } />
							{ review.verified && <VerifiedOwner /> }
						</div>
					) }
					{ review &&
						( userCan( 'moderate' ) || userCan( 'delete' ) ) && (
							<ModerationButtons
								review={ review }
								onChanged={ moderated }
							/>
						) }
				</SheetHeader>
				<SheetBody className="storesuite-review-panel-body">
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
								<div className="ss:mt-3 ss:flex ss:flex-wrap ss:gap-2">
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
							<ReplyList
								replies={ review.replies }
								onReplied={ replied }
								onModerated={ moderated }
							/>
							{ userCan( 'reply' ) && (
								<ReplyBox
									review={ review }
									onPosted={ ( next ) =>
										replied(
											next,
											__( 'Reply posted.', 'storesuite' )
										)
									}
								/>
							) }
						</>
					) }
				</SheetBody>
			</SheetContent>
		</Sheet>
	);
}
