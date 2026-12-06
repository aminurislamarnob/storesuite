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
			<DialogPrimitive.Overlay className="ss-ui ss:fixed ss:inset-0 ss:z-[100050] ss:bg-[rgba(15,23,42,0.45)]" />
			<DialogPrimitive.Content
				// The title names the sheet; it has no separate description.
				aria-describedby={ undefined }
				className={ cn(
					'ss-ui ss:fixed ss:inset-y-0 ss:right-0 ss:z-[100051] ss:flex ss:h-full ss:w-full ss:max-w-[560px] ss:flex-col ss:border-l ss:border-border ss:bg-background ss:text-foreground ss:shadow-[0_20px_50px_rgba(15,23,42,0.2)] ss:outline-none',
					className
				) }
				{ ...props }
			>
				{ children }
				<DialogPrimitive.Close
					className="ss:absolute ss:right-4 ss:top-4 ss:inline-flex ss:h-8 ss:w-8 ss:items-center ss:justify-center ss:rounded-md ss:text-muted-foreground ss:hover:bg-muted ss:hover:text-foreground"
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

// Rendered via `asChild` as a <div> instead of Radix's default <h2>: the
// dashboard theme styles bare heading tags with rules our scoped utilities
// can't override. Radix still wires up the dialog's aria-labelledby.
const SheetTitle = forwardRef( ( { className, children, ...props }, ref ) => (
	<DialogPrimitive.Title asChild>
		<div
			ref={ ref }
			className={ cn(
				'ss:text-lg ss:font-semibold ss:text-foreground',
				className
			) }
			{ ...props }
		>
			{ children }
		</div>
	</DialogPrimitive.Title>
) );

export { Sheet, SheetClose, SheetContent, SheetHeader, SheetBody, SheetTitle };
