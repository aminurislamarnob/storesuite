/**
 * Radix confirmation that stacks above the review panel.
 *
 * Overlay + Content render in a portal at <body>, so both carry `ss-ui`.
 */
import { forwardRef } from '@wordpress/element';
import * as AlertDialogPrimitive from '@radix-ui/react-alert-dialog';
import { cn } from '../../lib/utils';
import { buttonVariants } from './button';

const AlertDialog = AlertDialogPrimitive.Root;
const AlertDialogTrigger = AlertDialogPrimitive.Trigger;
const AlertDialogCancel = forwardRef( ( { className, ...props }, ref ) => (
	<AlertDialogPrimitive.Cancel
		ref={ ref }
		data-slot="button"
		className={ cn( buttonVariants( { variant: 'outline' } ), className ) }
		{ ...props }
	/>
) );
// `variant` takes a Button variant, e.g. `destructive`.
const AlertDialogAction = forwardRef(
	( { className, variant, ...props }, ref ) => (
		<AlertDialogPrimitive.Action
			ref={ ref }
			data-slot="button"
			className={ cn( buttonVariants( { variant } ), className ) }
			{ ...props }
		/>
	)
);

function AlertDialogContent( { className, children, ...props } ) {
	return (
		<AlertDialogPrimitive.Portal>
			<AlertDialogPrimitive.Overlay className="ss-ui ss:fixed ss:inset-0 ss:z-[100055] ss:bg-[var(--storesuite-dialog-backdrop)]" />
			<AlertDialogPrimitive.Content
				className={ cn(
					'ss-ui ss:fixed ss:left-1/2 ss:top-1/2 ss:z-[100056] ss:-translate-x-1/2 ss:-translate-y-1/2',
					className
				) }
				{ ...props }
			>
				{ children }
			</AlertDialogPrimitive.Content>
		</AlertDialogPrimitive.Portal>
	);
}

function AlertDialogHeader( { className, ...props } ) {
	return (
		<div
			className={ cn( 'storesuite-review-confirm-header', className ) }
			{ ...props }
		/>
	);
}

function AlertDialogFooter( { className, ...props } ) {
	return (
		<div
			className={ cn(
				'storesuite-review-confirm-footer ss:flex ss:flex-wrap ss:items-center ss:justify-end ss:gap-2',
				className
			) }
			{ ...props }
		/>
	);
}

const AlertDialogTitle = forwardRef( ( { className, ...props }, ref ) => (
	<AlertDialogPrimitive.Title
		ref={ ref }
		className={ cn( 'storesuite-review-confirm-title', className ) }
		{ ...props }
	/>
) );

const AlertDialogDescription = forwardRef( ( { className, ...props }, ref ) => (
	<AlertDialogPrimitive.Description
		ref={ ref }
		className={ cn( 'storesuite-review-confirm-description', className ) }
		{ ...props }
	/>
) );

export {
	AlertDialog,
	AlertDialogTrigger,
	AlertDialogContent,
	AlertDialogHeader,
	AlertDialogFooter,
	AlertDialogTitle,
	AlertDialogDescription,
	AlertDialogAction,
	AlertDialogCancel,
};
