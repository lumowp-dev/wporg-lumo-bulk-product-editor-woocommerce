import { useState, useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get, post, upload, errorText } from '../../api';
import { useSchema, toast, useStored } from '../../store';
import { Section, Button, Segmented, Pills, Picker, Progress, StatCards, Alert } from '../../components/ui';
import { fieldOptions } from '../filter/FilterBuilder';
import { num } from '../../utils/format';
import { announceJob } from '../jobs/JobDrawer';


function Export() {
	const schema = useSchema();
	const [ cols, setCols ] = useState( [ 'name', 'regular_price', 'sale_price', 'stock_quantity', 'stock_status', 'categories' ] );
	const [ filter ] = useStored( 'sheet-filter', { match: 'all', rules: [], scope: 'parents' } );
	const [ useFilter, setUseFilter ] = useState( 'all' );
	const [ job, setJob ] = useState( null );
	useEffect( () => {
		if ( ! job || job.url || [ 'failed', 'cancelled' ].includes( job.status ) ) {
			return undefined;
		}
		const t = setTimeout( () => get( `io/export/${ job.id }` ).then( setJob ).catch( () => {} ), 1500 );
		return () => clearTimeout( t );
	}, [ job ] );
	const start = () => {
		const f = useFilter === 'sheet' ? { ...filter, scope: 'both' } : { match: 'all', rules: [], scope: 'both' };
		post( 'io/export', { filter: f, columns: cols, format: 'csv' } ).then( setJob ).catch( ( e ) => toast( errorText( e ), 'error' ) );
	};
	const items = fieldOptions( schema, ( c ) => ! [ 'id', 'sku', 'type', 'image' ].includes( c.key ) ).map( ( o ) => ( { value: o.value, label: o.label } ) );
	return (
		<Section icon="dashicons-download" title={ __( 'Export products', 'lumo-bulk-product-editor-woocommerce' ) } desc={ __( 'Download a CSV file you can open in any spreadsheet app. ID, SKU and type are always included so you can import it back.', 'lumo-bulk-product-editor-woocommerce' ) }>
			<div className="lbe-stack">
				<div className="lbe-inline lbe-wrap">
					<Segmented value={ useFilter } onChange={ setUseFilter } options={ [ { value: 'all', label: __( 'All products', 'lumo-bulk-product-editor-woocommerce' ) }, { value: 'sheet', label: __( 'Current spreadsheet filter', 'lumo-bulk-product-editor-woocommerce' ) } ] } />
				</div>
				<span className="lbe-kicker">{ __( 'Columns', 'lumo-bulk-product-editor-woocommerce' ) }</span>
				<Pills multiple items={ items } value={ cols } onChange={ setCols } />
				<div>
					<Button variant="primary" icon="dashicons-download" disabled={ !! job && ! job.url && ! [ 'failed', 'cancelled' ].includes( job.status ) } onClick={ start }>{ __( 'Create file', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
				</div>
				{ job && ! job.url && <Progress value={ job.progress } label={ sprintf( __( 'Preparing %1$s of %2$s rows...', 'lumo-bulk-product-editor-woocommerce' ), num( job.processed ), num( job.total ) ) } /> }
				{ job?.url && <Alert type="success">{ __( 'Your file is ready.', 'lumo-bulk-product-editor-woocommerce' ) } <a className="lbe-btn-secondary" href={ job.url }>{ __( 'Download', 'lumo-bulk-product-editor-woocommerce' ) }</a></Alert> }
			</div>
		</Section>
	);
}

function Import() {
	const schema = useSchema();
	const [ file, setFile ] = useState( null );
	const [ info, setInfo ] = useState( null );
	const [ mapping, setMapping ] = useState( {} );
	const [ match, setMatch ] = useState( 'sku' );
	const [ report, setReport ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	if ( ! schema.features.import ) {
		return null;
	}
	const doUpload = () => {
		setBusy( true );
		upload( 'io/import', file ).then( ( r ) => { setInfo( r ); setMapping( r.mapping || {} ); setReport( null ); } ).catch( ( e ) => toast( errorText( e ), 'error' ) ).finally( () => setBusy( false ) );
	};
	const dryRun = async () => {
		setBusy( true );
		try {
			await post( `io/import/${ info.id }/map`, { mapping, match } );
			const acc = { updatable: 0, unchanged: 0, not_found: [], invalid: [], duplicate: [], skipped: [], done: 0, total: 0 };
			let after = 0;
			for ( let i = 0; i < 2000; i++ ) {
				const r = await post( `io/import/${ info.id }/dry-run`, { after } );
				acc.updatable += r.stats.updatable;
				acc.unchanged += r.stats.unchanged;
				[ 'not_found', 'invalid', 'duplicate', 'skipped' ].forEach( ( k ) => acc[ k ].push( ...r.stats[ k ] ) );
				acc.done = r.next;
				acc.total = r.total;
				after = r.next;
				setReport( { ...acc, running: ! r.done } );
				if ( r.done ) {
					break;
				}
			}
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	const start = () => post( `io/import/${ info.id }/start` ).then( ( job ) => { announceJob( job ); toast( __( 'Import started. You can undo it from History.', 'lumo-bulk-product-editor-woocommerce' ), 'success' ); setInfo( null ); setReport( null ); setFile( null ); } ).catch( ( e ) => toast( errorText( e ), 'error' ) );
	const fields = [ { value: '', label: __( 'Do not import', 'lumo-bulk-product-editor-woocommerce' ) }, ...fieldOptions( schema, ( c ) => ! c.read_only && c.ops?.includes( 'set' ) ) ];
	return (
		<Section icon="dashicons-upload" title={ __( 'Update products from a file', 'lumo-bulk-product-editor-woocommerce' ) } desc={ __( 'Upload a CSV file to update editable product fields. Rows are matched to products by SKU or ID. Nothing is saved until you start the import.', 'lumo-bulk-product-editor-woocommerce' ) }>
			<div className="lbe-stack">
				<div className="lbe-inline">
					<input type="file" accept=".csv" onChange={ ( e ) => setFile( e.target.files[ 0 ] ) } aria-label={ __( 'Choose file', 'lumo-bulk-product-editor-woocommerce' ) } />
					<Button icon="dashicons-upload" disabled={ ! file || busy } onClick={ doUpload }>{ __( 'Read file', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
				</div>
				{ info && (
					<>
						<div className="lbe-inline">
							<span className="lbe-form-label">{ __( 'Match products by', 'lumo-bulk-product-editor-woocommerce' ) }</span>
							<Segmented value={ match } onChange={ setMatch } options={ [ { value: 'sku', label: 'SKU' }, { value: 'id', label: 'ID' } ] } />
						</div>
						<table className="lbe-table lbe-map-table">
							<thead><tr><th>{ __( 'Column in your file', 'lumo-bulk-product-editor-woocommerce' ) }</th><th>{ __( 'Example', 'lumo-bulk-product-editor-woocommerce' ) }</th><th>{ __( 'Update this field', 'lumo-bulk-product-editor-woocommerce' ) }</th></tr></thead>
							<tbody>
								{ info.headers.map( ( h, i ) => (
									<tr key={ i }>
										<td><strong>{ h }</strong></td>
										<td className="lbe-muted">{ info.sample?.[ 0 ]?.[ i ] }</td>
										<td><Picker value={ mapping[ i ] || '' } options={ fields } onChange={ ( v ) => setMapping( { ...mapping, [ i ]: v } ) } /></td>
									</tr>
								) ) }
							</tbody>
						</table>
						<div><Button variant="primary" icon="dashicons-search" disabled={ busy } onClick={ dryRun }>{ __( 'Check the file (nothing is saved)', 'lumo-bulk-product-editor-woocommerce' ) }</Button></div>
					</>
				) }
				{ report && (
					<>
						{ report.running && <Progress value={ ( report.done / Math.max( 1, report.total ) ) * 100 } label={ __( 'Checking rows...', 'lumo-bulk-product-editor-woocommerce' ) } /> }
						<StatCards cards={ [
							{ label: __( 'Will update', 'lumo-bulk-product-editor-woocommerce' ), value: report.updatable, tone: 'green', icon: 'yes-alt' },
							{ label: __( 'Already correct', 'lumo-bulk-product-editor-woocommerce' ), value: report.unchanged, icon: 'minus' },
							{ label: __( 'Not found', 'lumo-bulk-product-editor-woocommerce' ), value: report.not_found.length, tone: 'amber', icon: 'search' },
							{ label: __( 'Problems', 'lumo-bulk-product-editor-woocommerce' ), value: report.invalid.length + report.duplicate.length + report.skipped.length, tone: 'red', icon: 'warning' },
						] } />
						{ report.not_found.length > 0 && <Alert type="warning">{ __( 'No product found for rows:', 'lumo-bulk-product-editor-woocommerce' ) } { report.not_found.slice( 0, 30 ).map( num ).join( ', ' ) }{ report.not_found.length > 30 ? '...' : '' }</Alert> }
						{ report.duplicate.length > 0 && <Alert type="warning">{ __( 'These rows repeat a product; only the first one is used:', 'lumo-bulk-product-editor-woocommerce' ) } { report.duplicate.slice( 0, 30 ).map( num ).join( ', ' ) }</Alert> }
						{ report.invalid.length > 0 && <Alert type="warning">{ __( 'Rows with values that are not valid:', 'lumo-bulk-product-editor-woocommerce' ) } { report.invalid.slice( 0, 20 ).map( ( r ) => `${ num( r.row ) } (${ r.fields.map( ( k ) => schema.cols[ k ]?.label || k ).join( ', ' ) })` ).join( '; ' ) }</Alert> }
						{ ! report.running && <div><Button variant="save" icon="dashicons-yes" disabled={ ! report.updatable } onClick={ start }>{ sprintf( __( 'Update %s products', 'lumo-bulk-product-editor-woocommerce' ), num( report.updatable ) ) }</Button></div> }
					</>
				) }
			</div>
		</Section>
	);
}

/**
 * Import & Export view.
 *
 * @return {JSX.Element} View.
 */
export default function ImportExport() {
	return (
		<>
			<Export />
			<Import />
		</>
	);
}
