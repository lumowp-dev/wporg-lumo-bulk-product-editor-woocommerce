import { createRoot, render, Suspense, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { SchemaProvider } from './store';
import { Loading } from './components/ui';
import JobDrawer from './features/jobs/JobDrawer';
import Tour from './features/tour/Tour';
import QuickTasks from './features/quick/QuickTasks';
import Spreadsheet from './features/sheet/Spreadsheet';
import History from './features/history/History';
import ImportExport from './features/io/ImportExport';

import './styles/app.css';
import './styles/composer.css';
import './styles/grid.css';
import './styles/overlays.css';

const VIEWS = {
	quick: QuickTasks,
	sheet: Spreadsheet,
	history: History,
	io: ImportExport,
};

function Shortcuts() {
	useEffect( () => {
		const onKey = ( e ) => {
			if ( e.key === '?' && ! [ 'INPUT', 'TEXTAREA' ].includes( document.activeElement?.tagName ) && window.lbeShowToast ) {
				window.lbeShowToast( __( 'Shortcuts: arrows move, Enter edits, Tab next cell, Ctrl+C copy, Ctrl+V paste, Ctrl+D fill down, Ctrl+Z undo, Delete clears.', 'lumo-bulk-product-editor-woocommerce' ) );
			}
		};
		const onClick = ( e ) => {
			if ( e.target.closest?.( '[data-lbe-tour]' ) && window.lbeOpenTour ) {
				window.lbeOpenTour();
			}
		};
		document.addEventListener( 'keydown', onKey );
		document.addEventListener( 'click', onClick );
		return () => {
			document.removeEventListener( 'keydown', onKey );
			document.removeEventListener( 'click', onClick );
		};
	}, [] );
	return null;
}

function App( { view } ) {
	const View = VIEWS[ view ] || QuickTasks;
	return (
		<SchemaProvider>
			<Suspense fallback={ <Loading /> }>
				<View />
			</Suspense>
			<JobDrawer />
			<Tour />
			<Shortcuts />
		</SchemaProvider>
	);
}

const mount = () => {
	const el = document.getElementById( 'lbe-app' );
	if ( ! el ) {
		return;
	}
	const app = <App view={ el.getAttribute( 'data-view' ) } />;
	if ( createRoot ) {
		createRoot( el ).render( app );
	} else {
		render( app, el );
	}
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mount );
} else {
	mount();
}
