import { useState, useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get, post, errorText } from '../../api';
import { toast, reason, useSchema } from '../../store';
import { Button, Progress } from '../../components/ui';
import { num } from '../../utils/format';

/**
 * Tell the drawer a job started (from anywhere in the app).
 *
 * @param {Object} job Job.
 */
export function announceJob( job ) {
	window.dispatchEvent( new window.CustomEvent( 'lbe:job', { detail: job } ) );
}

function eta( job, speed ) {
	if ( ! speed || job.processed >= job.total ) {
		return '';
	}
	const secs = Math.round( ( job.total - job.processed ) / speed );
	if ( secs < 60 ) {
		return sprintf( __( 'about %s seconds left', 'lumo-bulk-product-editor-woocommerce' ), num( secs ) );
	}
	return sprintf( __( 'about %s minutes left', 'lumo-bulk-product-editor-woocommerce' ), num( Math.ceil( secs / 60 ) ) );
}

function JobCard( { job, speed, onAction } ) {
	const schema = useSchema();
	const [ failed, setFailed ] = useState( null );
	const running = [ 'queued', 'running' ].includes( job.status );
	const statusText = {
		queued: __( 'Waiting to start', 'lumo-bulk-product-editor-woocommerce' ),
		running: __( 'Working', 'lumo-bulk-product-editor-woocommerce' ),
		paused: __( 'Paused', 'lumo-bulk-product-editor-woocommerce' ),
		done: __( 'Finished', 'lumo-bulk-product-editor-woocommerce' ),
		done_with_errors: __( 'Finished with problems', 'lumo-bulk-product-editor-woocommerce' ),
		failed: __( 'Stopped', 'lumo-bulk-product-editor-woocommerce' ),
		cancelled: __( 'Cancelled', 'lumo-bulk-product-editor-woocommerce' ),
		reverted: __( 'Undone', 'lumo-bulk-product-editor-woocommerce' ),
	}[ job.status ] || job.status;
	const loadFailed = () => get( `jobs/${ job.id }/items?status=failed` ).then( setFailed ).catch( () => {} );
	const log = () => post( `jobs/${ job.id }/export-log` ).then( ( r ) => r.url && ( window.location.href = r.url ) );
	return (
		<div className={ `lbe-job lbe-job--${ job.status }` }>
			<div className="lbe-job-head">
				<strong>{ job.title || __( 'Bulk change', 'lumo-bulk-product-editor-woocommerce' ) }</strong>
				<span className={ `lbe-badge lbe-badge--${ job.status }` }>{ statusText }</span>
			</div>
			<Progress value={ job.progress } label={ sprintf( __( '%1$s of %2$s done', 'lumo-bulk-product-editor-woocommerce' ), num( job.processed ), num( job.total ) ) + ( running && speed ? ' · ' + sprintf( __( '%s per second', 'lumo-bulk-product-editor-woocommerce' ), num( speed.toFixed( 1 ) ) ) + ' · ' + eta( job, speed ) : '' ) } />
			<div className="lbe-import-log lbe-job-log">
				<p className="lbe-log-ok">{ sprintf( __( 'Changed: %s', 'lumo-bulk-product-editor-woocommerce' ), num( job.succeeded ) ) }</p>
				<p>{ sprintf( __( 'Skipped: %s', 'lumo-bulk-product-editor-woocommerce' ), num( job.skipped ) ) }</p>
				{ job.failed > 0 && <p className="lbe-log-error">{ sprintf( __( 'Could not change: %s', 'lumo-bulk-product-editor-woocommerce' ), num( job.failed ) ) }</p> }
				{ Object.entries( job.skip_reasons || {} ).slice( 0, 4 ).map( ( [ k, v ] ) => <p key={ k }>{ num( v ) } · { reason( schema, k ) }</p> ) }
			</div>
			{ failed && failed.length > 0 && (
				<ul className="lbe-failed-list">
					{ failed.slice( 0, 10 ).map( ( f ) => <li key={ f.product_id }>{ f.name }: { reason( schema, f.message ) }</li> ) }
				</ul>
			) }
			<div className="lbe-job-actions">
				{ running && <Button icon="dashicons-controls-pause" onClick={ () => onAction( job, 'pause' ) }>{ __( 'Pause', 'lumo-bulk-product-editor-woocommerce' ) }</Button> }
				{ job.status === 'paused' && <Button icon="dashicons-controls-play" onClick={ () => onAction( job, 'resume' ) }>{ __( 'Resume', 'lumo-bulk-product-editor-woocommerce' ) }</Button> }
				{ ( running || job.status === 'paused' ) && <Button variant="ghost" icon="dashicons-no" onClick={ () => onAction( job, 'cancel' ) }>{ __( 'Cancel', 'lumo-bulk-product-editor-woocommerce' ) }</Button> }
				{ job.failed > 0 && ! running && <Button icon="dashicons-update" onClick={ () => onAction( job, 'retry' ) }>{ __( 'Try failed again', 'lumo-bulk-product-editor-woocommerce' ) }</Button> }
				{ job.failed > 0 && ! failed && <Button variant="ghost" onClick={ loadFailed }>{ __( 'Show problems', 'lumo-bulk-product-editor-woocommerce' ) }</Button> }
				{ ! running && ( job.failed > 0 || job.skipped > 0 ) && <Button variant="ghost" icon="dashicons-download" onClick={ log }>{ __( 'Download report', 'lumo-bulk-product-editor-woocommerce' ) }</Button> }
			</div>
		</div>
	);
}

/**
 * Floating panel with running jobs; restores after a page reload.
 *
 * @return {JSX.Element|null} Drawer.
 */
export default function JobDrawer() {
	const [ jobs, setJobs ] = useState( {} );
	const [ open, setOpen ] = useState( true );
	const speeds = useRef( {} );
	const timer = useRef();

	const upsert = ( job ) => setJobs( ( prev ) => ( { ...prev, [ job.id ]: job } ) );

	const finished = ( job ) => {
		if ( job.type === 'export' || job.type === 'inline' ) {
			return;
		}
		const msg = job.type === 'revert'
			? sprintf( __( 'Undo finished for %s products.', 'lumo-bulk-product-editor-woocommerce' ), num( job.succeeded ) )
			: sprintf( __( 'Applied to %s products.', 'lumo-bulk-product-editor-woocommerce' ), num( job.succeeded ) );
		const canUndo = job.type !== 'revert' && job.succeeded > 0;
		toast( msg, 'success', canUndo ? {
			label: __( 'Undo', 'lumo-bulk-product-editor-woocommerce' ),
			onClick: () => post( `jobs/${ job.id }/undo` ).then( ( r ) => { announceJob( r ); } ).catch( ( e ) => toast( errorText( e ), 'error' ) ),
		} : null );
		window.dispatchEvent( new window.CustomEvent( 'lbe:job-finished', { detail: job } ) );
	};

	const poll = () => {
		const ids = Object.values( jobs ).filter( ( j ) => [ 'queued', 'running' ].includes( j.status ) ).map( ( j ) => j.id );
		if ( ! ids.length ) {
			return;
		}
		Promise.all( ids.map( ( id ) => get( `jobs/${ id }` ).catch( () => null ) ) ).then( ( list ) => {
			list.filter( Boolean ).forEach( ( j ) => {
				const prev = jobs[ j.id ];
				if ( prev && j.processed > prev.processed ) {
					const inst = ( j.processed - prev.processed ) / 2;
					speeds.current[ j.id ] = speeds.current[ j.id ] ? speeds.current[ j.id ] * 0.6 + inst * 0.4 : inst;
				}
				upsert( j );
				if ( prev && [ 'queued', 'running' ].includes( prev.status ) && ! [ 'queued', 'running' ].includes( j.status ) ) {
					finished( j );
				}
			} );
		} );
	};

	useEffect( () => {
		get( 'jobs/active' ).then( ( list ) => list.forEach( upsert ) ).catch( () => {} );
		const onJob = ( e ) => {
			upsert( e.detail );
			setOpen( true );
		};
		window.addEventListener( 'lbe:job', onJob );
		return () => window.removeEventListener( 'lbe:job', onJob );
	}, [] );

	useEffect( () => {
		clearTimeout( timer.current );
		timer.current = setTimeout( poll, 2000 );
		return () => clearTimeout( timer.current );
	} );

	const action = ( job, act ) => {
		post( `jobs/${ job.id }/${ act }` ).then( upsert ).catch( ( e ) => toast( errorText( e ), 'error' ) );
	};

	const list = Object.values( jobs ).filter( ( j ) => j.type !== 'export' ).sort( ( a, b ) => b.id - a.id ).slice( 0, 4 );
	if ( ! list.length ) {
		return null;
	}
	const active = list.filter( ( j ) => [ 'queued', 'running' ].includes( j.status ) ).length;
	return (
		<aside className={ `lbe-drawer${ open ? ' is-open' : '' }` } aria-label={ __( 'Running changes', 'lumo-bulk-product-editor-woocommerce' ) }>
			<button type="button" className="lbe-drawer-toggle" onClick={ () => setOpen( ! open ) } aria-expanded={ open }>
				<span className={ `dashicons ${ active ? 'dashicons-update lbe-spin' : 'dashicons-yes-alt' }` } aria-hidden="true" />
				{ active ? sprintf( __( '%s running', 'lumo-bulk-product-editor-woocommerce' ), num( active ) ) : __( 'Recent changes', 'lumo-bulk-product-editor-woocommerce' ) }
				<span className="dashicons dashicons-arrow-down-alt2" aria-hidden="true" />
			</button>
			{ open && (
				<div className="lbe-drawer-body">
					{ list.map( ( j ) => <JobCard key={ j.id } job={ j } speed={ speeds.current[ j.id ] } onAction={ action } /> ) }
					<Button variant="ghost" onClick={ () => setJobs( Object.fromEntries( Object.entries( jobs ).filter( ( [ , j ] ) => [ 'queued', 'running', 'paused' ].includes( j.status ) ) ) ) }>{ __( 'Clear finished', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
				</div>
			) }
		</aside>
	);
}
