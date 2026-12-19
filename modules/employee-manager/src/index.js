import { createRoot } from '@wordpress/element';
import { BrowserRouter } from 'react-router-dom';
import App from './app';
import './style.scss';

const rootElement = document.getElementById( 'storesuite-team-app' );

if ( rootElement ) {
	createRoot( rootElement ).render(
		<BrowserRouter>
			<App />
		</BrowserRouter>
	);
}
