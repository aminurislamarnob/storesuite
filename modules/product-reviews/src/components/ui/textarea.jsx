/**
 * Textarea — the multi-line sibling of Input: StoreSuite form control look
 * (radius 6px, focus border = primary).
 */
import { forwardRef } from '@wordpress/element';
import { cn } from '../../lib/utils';

const Textarea = forwardRef( ( { className, ...props }, ref ) => {
	return (
		<textarea
			ref={ ref }
			data-slot="textarea"
			className={ cn(
				'ss:min-h-32 ss:w-full ss:rounded-md ss:border ss:border-input ss:bg-background ss:px-3 ss:py-2 ss:text-sm ss:text-foreground ss:outline-none ss:transition-colors ss:placeholder:text-muted-foreground ss:focus:border-primary ss:disabled:opacity-[0.55]',
				className
			) }
			{ ...props }
		/>
	);
} );

export { Textarea };
