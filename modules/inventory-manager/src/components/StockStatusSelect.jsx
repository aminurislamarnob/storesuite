/**
 * StockStatusSelect — the stock status of a row without stock management,
 * for users with Inventory edit. Picking a status saves it at once; the row
 * is updated in place from the saved item, and a refused change leaves the
 * old status.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { setStockStatus } from '../lib/api';
import { STOCK_STATUSES, statusBadge } from '../lib/stockStatus';
import { toast } from './ui/sonner';
import { Badge } from './ui/badge';
import {
	Select,
	SelectTrigger,
	SelectValue,
	SelectContent,
	SelectItem,
} from './ui/select';

export default function StockStatusSelect( { item, onSaved } ) {
	// The status being saved, shown until the save answers.
	const [ pending, setPending ] = useState( '' );
	const value = pending || item.stock_status;
	const badge = statusBadge( value );

	async function save( status ) {
		if ( status === item.stock_status ) {
			return;
		}
		setPending( status );
		try {
			const res = await setStockStatus( item.id, status );
			onSaved( res.item, res.totals );
			toast.success( res.message );
		} catch ( e ) {
			toast.error(
				e.message || __( 'Something went wrong', 'storesuite' )
			);
		}
		setPending( '' );
	}

	return (
		<Select value={ value } onValueChange={ save } disabled={ !! pending }>
			<SelectTrigger
				aria-label={ __( 'Stock status', 'storesuite' ) }
				className="ss:h-9 ss:w-auto ss:px-2"
			>
				<SelectValue>
					<Badge variant={ badge.variant }>{ badge.label }</Badge>
				</SelectValue>
			</SelectTrigger>
			<SelectContent>
				{ Object.entries( STOCK_STATUSES ).map( ( [ key, status ] ) => (
					<SelectItem key={ key } value={ key }>
						{ status.label }
					</SelectItem>
				) ) }
			</SelectContent>
		</Select>
	);
}
