import { createRoot } from '@wordpress/element';
import '../shared/tokens.css';
import './admin.css';
import { DashboardApp } from './components/DashboardApp';

function mountDashboard() {
	const rootEl = document.getElementById( 'wp-pulse-admin-root' );
	if ( ! rootEl ) {
		return;
	}

	const root = createRoot( rootEl );
	root.render( <DashboardApp /> );
}

if ( typeof document !== 'undefined' ) {
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', mountDashboard );
	} else {
		mountDashboard();
	}
}
