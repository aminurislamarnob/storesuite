/**
 * ProductFilter — the chip naming the one product a view is filtered to (the
 * address's `product_id`), with a button that clears the filter.
 */
import { __ } from '@wordpress/i18n';
import { X } from 'lucide-react';
import { Button } from './ui/button';

export default function ProductFilter( { name, onClear } ) {
	return (
		<div
			role="group"
			aria-label={ __( 'Product filter', 'storesuite' ) }
			className="ss:inline-flex ss:items-center ss:gap-1 ss:rounded-md ss:border ss:border-input ss:bg-muted ss:py-1 ss:pl-3 ss:pr-1 ss:text-sm"
		>
			<span className="ss:text-muted-foreground">
				{ __( 'Product:', 'storesuite' ) }
			</span>
			<span className="ss:font-medium ss:text-foreground">{ name }</span>
			<Button
				variant="ghost"
				size="icon"
				className="ss:h-7 ss:w-7"
				aria-label={ __( 'Clear product filter', 'storesuite' ) }
				onClick={ onClear }
			>
				<X aria-hidden="true" />
			</Button>
		</div>
	);
}
