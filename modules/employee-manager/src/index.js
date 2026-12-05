import { createRoot } from '@wordpress/element';
import App from './app';
import './style.scss';

const rootElement = document.getElementById( 'storesuite-team-app' );

if ( rootElement ) {
	createRoot( rootElement ).render( <App /> );
}
