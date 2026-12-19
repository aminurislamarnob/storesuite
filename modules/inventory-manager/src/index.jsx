/**
 * Inventory Manager — React entry point.
 *
 * Mounts the app into the shell template's `#storesuite-inventory-app` div,
 * under React Router, which switches between its views in place.
 */
import { createRoot } from '@wordpress/element';
import { BrowserRouter } from 'react-router-dom';
import './styles/app.css';
import App from './App';

const mount = document.getElementById( 'storesuite-inventory-app' );

if ( mount ) {
	createRoot( mount ).render(
		<BrowserRouter>
			<App />
		</BrowserRouter>
	);
}
