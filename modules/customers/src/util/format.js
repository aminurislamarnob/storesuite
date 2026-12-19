import { dateI18n } from '@wordpress/date';
import config from '../config';

export function formatMoney( amount, currency = config.currency ) {
	return new Intl.NumberFormat( document.documentElement.lang || undefined, {
		style: 'currency',
		currency: currency || 'USD',
		...( currency === config.currency &&
		Number.isInteger( config.currencyDecimals )
			? {
					minimumFractionDigits: config.currencyDecimals,
					maximumFractionDigits: config.currencyDecimals,
			  }
			: {} ),
	} ).format( amount || 0 );
}

export function formatDate( value ) {
	return value ? dateI18n( config.dateFormat || 'F j, Y', value ) : '—';
}
