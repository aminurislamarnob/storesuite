/**
 * Sheet — a Radix dialog that slides in from the right edge, over the page,
 * with the overlay and look of the dashboard's modals. It closes on Escape,
 * on a click outside and from its close button, and gives focus back to what
 * opened it.
 *
 * Overlay + Content render in a portal at <body>, so both carry `ss-ui`.
 */
import { forwardRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import { cn } from '../../lib/utils';

const Sheet = DialogPrimitive.Root;
const SheetClose = DialogPrimitive.Close;

function SheetContent( { className, children, ...props } ) {
	return (
		<DialogPrimitive.Portal>
			<DialogPrimitive.Overlay className="storesuite-review-panel-overlay ss-ui ss:fixed ss:inset-0 ss:z-[100050] ss:bg-[var(--storesuite-dialog-backdrop)]" />
			<DialogPrimitive.Content
				// The title names the sheet; it has no separate description.
				aria-describedby={ undefined }
				className={ cn(
					'ss-ui ss:fixed ss:inset-y-0 ss:end-0 ss:z-[100051] ss:flex ss:h-full ss:w-full ss:max-w-[560px] ss:flex-col ss:border-s ss:border-border ss:bg-background ss:shadow-[var(--storesuite-drawer-shadow)] ss:outline-none',
					className
				) }
				{ ...props }
			>
				{ children }
				<DialogPrimitive.Close
					className="storesuite-review-panel-close ss:absolute ss:right-4 ss:top-4 ss:inline-flex ss:h-8 ss:w-8 ss:items-center ss:justify-center ss:rounded-md ss:hover:bg-muted"
					aria-label={ __( 'Close', 'storesuite' ) }
				>
					<X
						aria-hidden="true"
						focusable="false"
						className="ss:h-4 ss:w-4"
					/>
				</DialogPrimitive.Close>
			</DialogPrimitive.Content>
		</DialogPrimitive.Portal>
	);
}

function SheetHeader( { className, ...props } ) {
	return (
		<div
			className={ cn(
				'ss:flex ss:flex-col ss:gap-2 ss:border-b ss:border-border ss:py-4 ss:pl-6 ss:pr-14',
				className
			) }
			{ ...props }
		/>
	);
}

function SheetBody( { className, ...props } ) {
	return (
		<div
			className={ cn(
				'ss:flex-1 ss:overflow-y-auto ss:px-6 ss:py-5',
				className
			) }
			{ ...props }
		/>
	);
}

const SheetTitle = forwardRef( ( { className, children, ...props }, ref ) => (
	<DialogPrimitive.Title
		ref={ ref }
		className={ cn( 'storesuite-review-panel-title', className ) }
		{ ...props }
	>
		{ children }
	</DialogPrimitive.Title>
) );

export { Sheet, SheetClose, SheetContent, SheetHeader, SheetBody, SheetTitle };
