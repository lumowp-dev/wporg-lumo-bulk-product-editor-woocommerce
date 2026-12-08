import { useState, useEffect, useRef, createPortal } from '@wordpress/element';
import { __, sprintf, _n } from '@wordpress/i18n';
import { get, post, errorText, config } from '../../api';
import { useSchema, toast, useStored, reason } from '../../store';
import { Button, Segmented, Modal, Loading, Empty, Alert } from '../../components/ui';
import FilterBuilder from '../filter/FilterBuilder';
import Composer from '../composer/Composer';
import Grid from './Grid';
import ColumnManager from './ColumnManager';
import { num } from '../../utils/format';
import { announceJob } from '../jobs/JobDrawer';

function defaultColumns( schema ) {
	return schema.columns.filter( ( c ) => c.default && c.key !== 'id' ).map( ( c ) => c.key );
}

function countRules( f ) {
	return ( f.rules || [] ).length + ( f.search ? 1 : 0 );
}

/**
 * Spreadsheet view.
 *
 * @return {JSX.Element} View.
 */
export default function Spreadsheet() {
	const schema = useSchema();
	const limit = Number( config().settings?.general?.rows_per_page ) || 200;
	const [ visible, setVisible ] = useStored( 'sheet-cols', defaultColumns( schema ) );
	const [ frozen, setFrozen ] = useStored( 'sheet-frozen', 3 );
	const [ widths, setWidths ] = useStored( 'sheet-widths', {} );
	const [ density, setDensity ] = useStored( 'sheet-density', config().settings?.general?.density || 'comfortable' );
	const [ filter, setFilter ] = useStored( 'sheet-filter', { match: 'all', rules: [], scope: 'parents' } );
	const [ rows, setRows ] = useState( [] );
	const [ count, setCount ] = useState( null );
	const [ next, setNext ] = useState( 0 );
	const [ more, setMore ] = useState( false );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ dirty, setDirty ] = useState( {} );
	const [ errors, setErrors ] = useState( {} );
	const [ history, setHistory ] = useState( [] );
	const [ expanded, setExpanded ] = useState( {} );
	const [ sort, setSort ] = useState( { key: '', dir: 'asc' } );
	const [ selected, setSelected ] = useState( [] );
	const [ showFilter, setShowFilter ] = useState( false );
	const [ showCols, setShowCols ] = useState( false );
	const [ bulk, setBulk ] = useState( false );
	const [ saving, setSaving ] = useState( false );
	const [ saved, setSaved ] = useState( [] );
	const [ profiles, setProfiles ] = useState( [] );
	const offsetRef = useRef( 0 );

	const columns = [ 'image', 'name', ...visible.filter( ( k ) => ! [ 'image', 'name' ].includes( k ) ) ].map( ( k ) => schema.cols[ k ] ).filter( Boolean );
	const keys = columns.map( ( c ) => c.key );

	const load = ( reset ) => {
		setLoading( true );
		if ( reset ) {
			offsetRef.current = 0;
		}
		post( 'products/query', { filter, columns: keys, after: reset ? 0 : next, limit, sort: sort.key, dir: sort.dir, offset: offsetRef.current, with_count: reset } )
			.then( ( r ) => {
				setRows( ( prev ) => ( reset ? r.rows : [ ...prev, ...r.rows ] ) );
				setNext( r.next );
				setMore( r.more );
				offsetRef.current += r.rows.length;
				if ( r.count ) {
					setCount( r.count );
				}
				setError( '' );
			} )
			.catch( ( e ) => setError( errorText( e ) ) )
			.finally( () => setLoading( false ) );
	};

	useEffect( () => {
		setExpanded( {} );
		setSelected( [] );
		load( true );
	}, [ JSON.stringify( filter ), sort.key, sort.dir, visible.join( ',' ) ] ); // eslint-disable-line react-hooks/exhaustive-deps

	useEffect( () => {
		get( 'presets?kind=filter' ).then( setSaved ).catch( () => {} );
		get( 'presets?kind=columns' ).then( setProfiles ).catch( () => {} );
		const refresh = () => load( true );
		window.addEventListener( 'lbe:job-finished', refresh );
		return () => window.removeEventListener( 'lbe:job-finished', refresh );
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	useEffect( () => {
		const warn = ( e ) => {
			if ( Object.keys( dirty ).length ) {
				e.preventDefault();
				e.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	const pending = Object.values( dirty ).reduce( ( s, d ) => s + Object.keys( d ).length, 0 );

	const onChange = ( list ) => {
		if ( ! list.length ) {
			return;
		}
		setHistory( ( h ) => [ ...h.slice( -99 ), dirty ] );
		setDirty( ( prev ) => {
			const out = { ...prev };
			list.forEach( ( { id, key, value } ) => {
				const row = rows.find( ( r ) => r.id === id );
				const original = row?.values?.[ key ];
				const same = JSON.stringify( original ?? '' ) === JSON.stringify( value ?? '' );
				out[ id ] = { ...( out[ id ] || {} ) };
				if ( same ) {
					delete out[ id ][ key ];
				} else {
					out[ id ][ key ] = value;
				}
				if ( ! Object.keys( out[ id ] ).length ) {
					delete out[ id ];
				}
			} );
			return out;
		} );
		setErrors( ( prev ) => {
			const out = { ...prev };
			list.forEach( ( { id, key, invalid } ) => {
				out[ id ] = { ...( out[ id ] || {} ) };
				if ( invalid ) {
					out[ id ][ key ] = 'invalid_value';
				} else {
					delete out[ id ][ key ];
				}
			} );
			return out;
		} );
	};

	const undoLocal = () => {
		if ( ! history.length ) {
			return;
		}
		setDirty( history[ history.length - 1 ] );
		setHistory( history.slice( 0, -1 ) );
	};

	const save = async () => {
		const invalid = Object.values( errors ).some( ( e ) => Object.keys( e ).length );
		if ( invalid ) {
			toast( __( 'Some cells have values that are not valid. They are marked in red.', 'lumo-bulk-product-editor-woocommerce' ), 'error' );
			return;
		}
		setSaving( true );
		const entries = Object.entries( dirty );
		const jobIds = [];
		let ok = 0;
		let bad = 0;
		const newErrors = {};
		for ( let i = 0; i < entries.length; i += 100 ) {
			const chunk = entries.slice( i, i + 100 ).map( ( [ id, changes ] ) => ( { id: Number( id ), changes, loaded: rows.find( ( r ) => r.id === Number( id ) )?.values?.date_modified || '' } ) );
			try {
				const res = await post( 'products/save', { rows: chunk } );
				jobIds.push( res.job_id );
				res.results.forEach( ( r ) => {
					if ( r.ok ) {
						ok++;
						setRows( ( prev ) => prev.map( ( row ) => ( row.id === r.id ? { ...row, values: { ...row.values, ...r.values } } : row ) ) );
						setDirty( ( prev ) => {
							const out = { ...prev };
							delete out[ r.id ];
							return out;
						} );
					} else {
						bad++;
						const keysFor = Object.keys( dirty[ r.id ] || {} );
						newErrors[ r.id ] = Object.fromEntries( keysFor.map( ( k ) => [ k, r.error ] ) );
					}
				} );
			} catch ( e ) {
				toast( errorText( e ), 'error' );
				break;
			}
		}
		setErrors( newErrors );
		setHistory( [] );
		setSaving( false );
		if ( ok ) {
			toast( sprintf( _n( '%s product saved.', '%s products saved.', ok, 'lumo-bulk-product-editor-woocommerce' ), num( ok ) ), 'success', jobIds.length === 1 ? {
				label: __( 'Undo', 'lumo-bulk-product-editor-woocommerce' ),
				onClick: () => post( `jobs/${ jobIds[ 0 ] }/undo` ).then( announceJob ).catch( ( e ) => toast( errorText( e ), 'error' ) ),
			} : null );
		}
		if ( bad ) {
			toast( sprintf( _n( '%s product could not be saved. Hover the red cells to see why.', '%s products could not be saved. Hover the red cells to see why.', bad, 'lumo-bulk-product-editor-woocommerce' ), num( bad ) ), 'error' );
		}
	};

	const toggle = ( row ) => {
		if ( expanded[ row.id ] ) {
			setExpanded( { ...expanded, [ row.id ]: false } );
			setRows( ( prev ) => prev.filter( ( r ) => r.parent !== row.id ) );
			return;
		}
		get( `products/${ row.id }/children?columns=${ keys.join( ',' ) }` ).then( ( res ) => {
			setExpanded( { ...expanded, [ row.id ]: true } );
			setRows( ( prev ) => {
				const i = prev.findIndex( ( r ) => r.id === row.id );
				return [ ...prev.slice( 0, i + 1 ), ...res.rows, ...prev.slice( i + 1 ) ];
			} );
		} ).catch( ( e ) => toast( errorText( e ), 'error' ) );
	};

	const saveFilter = () => {
		const name = window.prompt( __( 'Name this filter:', 'lumo-bulk-product-editor-woocommerce' ) ); // eslint-disable-line no-alert
		if ( name ) {
			post( 'presets', { kind: 'filter', name, data: filter } ).then( ( p ) => setSaved( [ ...saved, p ] ) ).catch( ( e ) => toast( errorText( e ), 'error' ) );
		}
	};

	const saveBar = document.getElementById( 'lbe-sticky-actions' );
	const headerBar = document.getElementById( 'lbe-header-actions' );
	const actions = pending > 0 && (
		<>
			<span className="lbe-pending">{ sprintf( _n( '%s unsaved change', '%s unsaved changes', pending, 'lumo-bulk-product-editor-woocommerce' ), num( pending ) ) }</span>
			<Button variant="ghost" onClick={ () => { setDirty( {} ); setErrors( {} ); setHistory( [] ); } }>{ __( 'Discard', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
			<Button variant="save" icon="dashicons-saved" disabled={ saving } onClick={ save }>{ saving ? __( 'Saving...', 'lumo-bulk-product-editor-woocommerce' ) : __( 'Save changes', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
		</>
	);

	return (
		<div className="lbe-sheet">
			{ headerBar && actions && createPortal( actions, headerBar ) }
			{ saveBar && actions && createPortal( actions, saveBar ) }
			<div className="lbe-sheet-toolbar">
				<input className="lbe-form-input lbe-sheet-search" value={ filter.search || '' } placeholder={ __( 'Search name, SKU or ID...', 'lumo-bulk-product-editor-woocommerce' ) } onChange={ ( e ) => setFilter( { ...filter, search: e.target.value } ) } aria-label={ __( 'Search products', 'lumo-bulk-product-editor-woocommerce' ) } />
				<Button icon="dashicons-filter" className={ countRules( filter ) ? 'is-active' : '' } onClick={ () => setShowFilter( true ) }>
					{ __( 'Filter', 'lumo-bulk-product-editor-woocommerce' ) }{ countRules( filter ) ? ` (${ num( countRules( filter ) ) })` : '' }
				</Button>
				<div className="lbe-pill-filter lbe-saved-filters">
					{ saved.map( ( p ) => <button type="button" key={ p.id } className="lbe-pill-link" onClick={ () => setFilter( p.data ) }>{ p.name }</button> ) }
					{ countRules( filter ) > 0 && <button type="button" className="lbe-pill-link" onClick={ saveFilter }>{ __( '+ Save filter', 'lumo-bulk-product-editor-woocommerce' ) }</button> }
					{ countRules( filter ) > 0 && <button type="button" className="lbe-pill-link" onClick={ () => setFilter( { match: 'all', rules: [], scope: 'parents' } ) }>{ __( 'Clear', 'lumo-bulk-product-editor-woocommerce' ) }</button> }
				</div>
				<div className="lbe-sheet-tools">
					<Segmented small value={ density } onChange={ setDensity } options={ [ { value: 'comfortable', label: __( 'Roomy', 'lumo-bulk-product-editor-woocommerce' ) }, { value: 'compact', label: __( 'Compact', 'lumo-bulk-product-editor-woocommerce' ) } ] } />
					<Button icon="dashicons-columns" onClick={ () => setShowCols( true ) }>{ __( 'Columns', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
					<Button variant="primary" icon="dashicons-edit-large" disabled={ ! selected.length && ! count?.total } onClick={ () => setBulk( true ) }>
						{ selected.length ? sprintf( __( 'Bulk edit %s selected', 'lumo-bulk-product-editor-woocommerce' ), num( selected.length ) ) : __( 'Bulk edit all', 'lumo-bulk-product-editor-woocommerce' ) }
					</Button>
				</div>
			</div>
			{ count && (
				<p className="lbe-sheet-count" aria-live="polite">
					{ sprintf( __( '%1$s products shown of %2$s. Click a cell to edit, paste from Excel, Ctrl+D fills down, Ctrl+Z undoes.', 'lumo-bulk-product-editor-woocommerce' ), num( rows.filter( ( r ) => r.type !== 'variation' ).length ), num( count.parents ) ) }
				</p>
			) }
			{ error && <Alert type="danger">{ error }</Alert> }
			{ loading && ! rows.length && <Loading /> }
			{ ! loading && ! rows.length && ! error && (
				<Empty icon="dashicons-search" title={ __( 'No products match', 'lumo-bulk-product-editor-woocommerce' ) } text={ __( 'Try a different search or clear the filter.', 'lumo-bulk-product-editor-woocommerce' ) } action={ <Button onClick={ () => setFilter( { match: 'all', rules: [], scope: 'parents' } ) }>{ __( 'Clear filter', 'lumo-bulk-product-editor-woocommerce' ) }</Button> } />
			) }
			{ rows.length > 0 && (
				<Grid
					key={ JSON.stringify( [ filter, sort, keys ] ) }
					rows={ rows }
					columns={ columns }
					widths={ widths }
					frozen={ Math.min( frozen, columns.length ) }
					dirty={ dirty }
					errors={ errors }
					onChange={ onChange }
					onUndo={ undoLocal }
					onToggle={ toggle }
					expanded={ expanded }
					density={ density }
					sort={ sort }
					onSort={ ( key ) => setSort( { key, dir: sort.key === key && sort.dir === 'asc' ? 'desc' : 'asc' } ) }
					onResize={ ( key, w ) => setWidths( { ...widths, [ key ]: w } ) }
					onLoadMore={ () => load( false ) }
					more={ more }
					loading={ loading }
					selectedIds={ selected }
					onSelectIds={ setSelected }
				/>
			) }
			{ Object.keys( errors ).some( ( id ) => Object.keys( errors[ id ] ).length ) && (
				<Alert type="warning">{ __( 'Red cells could not be saved or are not valid:', 'lumo-bulk-product-editor-woocommerce' ) } { [ ...new Set( Object.values( errors ).flatMap( ( e ) => Object.values( e ) ) ) ].map( ( c ) => reason( schema, c ) ).join( ', ' ) }</Alert>
			) }
			{ showFilter && (
				<Modal wide title={ __( 'Filter products', 'lumo-bulk-product-editor-woocommerce' ) } onClose={ () => setShowFilter( false ) } footer={ <Button variant="primary" onClick={ () => setShowFilter( false ) }>{ __( 'Show products', 'lumo-bulk-product-editor-woocommerce' ) }</Button> }>
					<FilterBuilder filter={ filter } onChange={ setFilter } showScope={ false } />
				</Modal>
			) }
			{ showCols && (
				<ColumnManager
					visible={ visible }
					frozen={ frozen }
					onChange={ ( list, f ) => { setVisible( list ); setFrozen( f ); } }
					onClose={ () => setShowCols( false ) }
					profiles={ profiles }
					onSaveProfile={ ( name, list, f ) => post( 'presets', { kind: 'columns', name, data: { columns: list, frozen: f } } ).then( ( p ) => setProfiles( [ ...profiles, p ] ) ).catch( ( e ) => toast( errorText( e ), 'error' ) ) }
					onLoadProfile={ ( p ) => { setVisible( p.data.columns || [] ); setFrozen( p.data.frozen ?? 3 ); } }
				/>
			) }
			{ bulk && (
				<Modal wide title={ __( 'Bulk edit', 'lumo-bulk-product-editor-woocommerce' ) } onClose={ () => setBulk( false ) }>
					<Composer
						initial={ { filter: selected.length ? { match: 'all', rules: [], scope: 'both', include_ids: selected } : { ...filter, scope: 'both' }, ops: [] } }
						title={ selected.length ? sprintf( __( 'Change %s selected products', 'lumo-bulk-product-editor-woocommerce' ), num( selected.length ) ) : __( 'Change all filtered products', 'lumo-bulk-product-editor-woocommerce' ) }
						onBack={ () => setBulk( false ) }
					/>
				</Modal>
			) }
		</div>
	);
}
