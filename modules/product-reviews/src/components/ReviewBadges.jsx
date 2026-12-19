/**
 * The marks a review or reply carries in the list and the panel: its status
 * badge and the "Verified owner" mark of a review by a customer who bought
 * the product.
 */
import { __ } from '@wordpress/i18n';
import { BadgeCheck } from 'lucide-react';
import { Badge } from './ui/badge';
import { cn } from '../lib/utils';

// A comment status → badge variant + label.
const STATUS = {
	pending: { variant: 'warning', label: __( 'Pending', 'storesuite' ) },
	approved: { variant: 'success', label: __( 'Approved', 'storesuite' ) },
	spam: { variant: 'danger', label: __( 'Spam', 'storesuite' ) },
	trash: { variant: 'neutral', label: __( 'Trash', 'storesuite' ) },
};

export function StatusBadge( { status, className } ) {
	const { variant, label } = STATUS[ status ] || {
		variant: 'neutral',
		label: status,
	};

	return (
		<Badge variant={ variant } className={ className }>
			{ label }
		</Badge>
	);
}

export function VerifiedOwner( { className } ) {
	return (
		<span
			className={ cn(
				'ss:inline-flex ss:items-center ss:gap-1 ss:text-xs ss:text-success',
				className
			) }
		>
			<BadgeCheck
				aria-hidden="true"
				focusable="false"
				className="ss:h-3.5 ss:w-3.5"
			/>
			{ __( 'Verified owner', 'storesuite' ) }
		</span>
	);
}
