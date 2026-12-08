import { createContext, useContext, useEffect, useState, useMemo, useCallback, useRef } from '@wordpress/element';
import { get } from './api';
import { __ } from '@wordpress/i18n';

const SchemaContext = createContext( null );

/**
 * Loads /schema once and shares it.
 *
 * @param {Object} props Props.
 * @return {JSX.Element} Provider.
 */
export function SchemaProvider( { children } ) {
	const [ schema, setSchema ] = useState( null );
	const [ error, setError ] = useState( '' );
	const current = useRef( schema );
	const requested = useRef( new Set() );
	current.current = schema;

	const rememberTerms = useCallback( ( taxonomy, terms ) => {
		if ( ! Array.isArray( terms ) || ! terms.length ) return;
		setSchema( ( prev ) => {
			if ( ! prev ) return prev;
			const known = prev.taxonomies?.[ taxonomy ] || [];
			const merged = new Map( known.map( ( term ) => [ term.id, term ] ) );
			let changed = false;
			terms.forEach( ( term ) => {
				if ( ! Number.isInteger( term.id ) || term.id < 1 || typeof term.name !== 'string' ) return;
				if ( JSON.stringify( merged.get( term.id ) ) !== JSON.stringify( term ) ) { merged.set( term.id, term ); changed = true; }
			} );
			return changed ? { ...prev, taxonomies: { ...prev.taxonomies, [ taxonomy ]: [ ...merged.values() ] } } : prev;
		} );
	}, [] );

	const resolveTerms = useCallback( async ( taxonomy, ids ) => {
		const known = new Set( ( current.current?.taxonomies?.[ taxonomy ] || [] ).map( ( term ) => term.id ) );
		const missing = [ ...new Set( ids ) ].filter( ( id ) => Number.isInteger( id ) && id > 0 && ! known.has( id ) && ! requested.current.has( taxonomy + ':' + id ) );
		missing.forEach( ( id ) => requested.current.add( taxonomy + ':' + id ) );
		for ( let offset = 0; offset < missing.length; offset += 50 ) {
			const batch = missing.slice( offset, offset + 50 );
			try {
				const terms = await get( `terms?taxonomy=${ encodeURIComponent( taxonomy ) }&include=${ batch.join( ',' ) }` );
				rememberTerms( taxonomy, terms );
			} catch ( e ) {
				batch.forEach( ( id ) => requested.current.delete( taxonomy + ':' + id ) );
			}
		}
	}, [ rememberTerms ] );

	useEffect( () => {
		get( 'schema' )
			.then( setSchema )
			.catch( ( e ) => setError( e.message || 'Error' ) );
	}, [] );

	const value = useMemo( () => {
		if ( ! schema ) {
			return null;
		}
		const cols = {};
		schema.columns.forEach( ( c ) => {
			cols[ c.key ] = c;
		} );
		return { ...schema, cols, rememberTerms, resolveTerms, reload: () => { requested.current.clear(); return get( 'schema' ).then( setSchema ); } };
	}, [ schema, rememberTerms, resolveTerms ] );

	if ( error ) {
		return <div className="lbe-alert lbe-alert-danger"><span className="dashicons dashicons-warning" />{ error }</div>;
	}
	if ( ! value ) {
		return (
			<div className="lbe-loading-state" role="status" aria-live="polite">
				<span className="lbe-spinner" aria-hidden="true" />
				<p>{ __( 'Preparing information, please wait…', 'lumo-bulk-product-editor-woocommerce' ) }</p>
			</div>
		);
	}
	return <SchemaContext.Provider value={ value }>{ children }</SchemaContext.Provider>;
}

export function useSchema() {
	return useContext( SchemaContext );
}

/**
 * Show the shared toast.
 *
 * @param {string} message Text.
 * @param {string} type    success|error|''.
 * @param {Object} action  { label, onClick }.
 */
export function toast( message, type = '', action = null ) {
	if ( window.lbeShowToast ) {
		window.lbeShowToast( message, type, action );
	}
}

/**
 * Plain text for a machine code.
 *
 * @param {Object} schema Schema.
 * @param {string} code   Code.
 * @return {string} Message.
 */
export function reason( schema, code ) {
	if ( ! code ) {
		return '';
	}
	const base = String( code ).split( ':' )[ 0 ];
	return schema?.messages?.[ code ] || schema?.messages?.[ base ] || code;
}

/**
 * Persist small UI prefs in localStorage.
 *
 * @param {string} key      Key.
 * @param {any}    fallback Default.
 * @return {Array} [value, setValue].
 */
export function useStored( key, fallback ) {
	const full = 'lbe:' + key;
	const [ value, setValue ] = useState( () => {
		try {
			const raw = window.localStorage.getItem( full );
			return raw ? JSON.parse( raw ) : fallback;
		} catch ( e ) {
			return fallback;
		}
	} );
	const set = ( v ) => {
		setValue( ( prev ) => {
			const next = typeof v === 'function' ? v( prev ) : v;
			try {
				window.localStorage.setItem( full, JSON.stringify( next ) );
			} catch ( e ) {}
			return next;
		} );
	};
	return [ value, set ];
}
