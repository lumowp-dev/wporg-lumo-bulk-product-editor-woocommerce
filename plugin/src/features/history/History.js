import { useState, useEffect, Fragment } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get, post, errorText } from '../../api';
import { useSchema, toast, reason } from '../../store';
import { Section, Button, Loading, Empty, Pills, Modal } from '../../components/ui';
import { valueText } from '../../utils/describe';
import { num, gmtDate } from '../../utils/format';
import { announceJob } from '../jobs/JobDrawer';

const TYPE_LABELS = () => ( {
	bulk: __( 'Bulk change', 'lumo-bulk-product-editor-woocommerce' ),
	inline: __( 'Spreadsheet', 'lumo-bulk-product-editor-woocommerce' ),
	revert: __( 'Undo', 'lumo-bulk-product-editor-woocommerce' ),
	import: __( 'Import', 'lumo-bulk-product-editor-woocommerce' ),
	lifecycle: __( 'Add or remove', 'lumo-bulk-product-editor-woocommerce' ),
} );

function Changes( { job, onUndo } ) {
	const schema = useSchema();
	const [ data, setData ] = useState( null );
	const [ offset, setOffset ] = useState( 0 );
	useEffect( () => {
		get( `jobs/${ job.id }/changes?offset=${ offset }` ).then( setData ).catch( () => setData( { rows: [], total: 0 } ) );
	}, [ job.id, offset ] );
	if ( ! data ) {
		return <Loading />;
	}
	if ( ! data.rows.length ) {
		return <p className="lbe-muted lbe-pad">{ __( 'No field changes were recorded for this job.', 'lumo-bulk-product-editor-woocommerce' ) }</p>;
	}
	const label = ( key ) => schema.cols[ key ]?.label || { _lifecycle: __( 'Status', 'lumo-bulk-product-editor-woocommerce' ) }[ key ] || key;
	return (
		<div className="lbe-changes">
			<table className="lbe-table">
				<thead>
					<tr>
						<th>{ __( 'Product', 'lumo-bulk-product-editor-woocommerce' ) }</th>
						<th>{ __( 'Field', 'lumo-bulk-product-editor-woocommerce' ) }</th>
						<th>{ __( 'Before', 'lumo-bulk-product-editor-woocommerce' ) }</th>
						<th>{ __( 'After', 'lumo-bulk-product-editor-woocommerce' ) }</th>
						<th className="lbe-col-actions" />
					</tr>
				</thead>
				<tbody>
					{ data.rows.map( ( c ) => (
						<tr key={ c.id } className={ c.reverted_at ? 'lbe-status-inactive' : '' }>
							<td>{ c.name }</td>
							<td>{ label( c.field_key ) }</td>
							<td>{ valueText( schema.cols[ c.field_key ], c.old_value, schema ) || String( c.old_value ?? '' ) || '·' }</td>
							<td>{ valueText( schema.cols[ c.field_key ], c.new_value, schema ) || String( c.new_value ?? '' ) || '·' }</td>
							<td className="lbe-col-actions">
								{ c.reverted_at ? <span className="lbe-muted">{ __( 'Undone', 'lumo-bulk-product-editor-woocommerce' ) }</span> : (
									<>
										<Button variant="ghost" onClick={ () => onUndo( { change: c } ) }>{ __( 'Undo field', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
										<Button variant="ghost" onClick={ () => onUndo( { product: c.product_id } ) }>{ __( 'Undo product', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
									</>
								) }
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
			{ data.total > 100 && (
				<div className="lbe-pagination">
					<Button disabled={ offset === 0 } onClick={ () => setOffset( Math.max( 0, offset - 100 ) ) }>{ __( 'Previous', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
					<span className="lbe-muted">{ sprintf( __( '%1$s to %2$s of %3$s', 'lumo-bulk-product-editor-woocommerce' ), num( offset + 1 ), num( Math.min( offset + 100, data.total ) ), num( data.total ) ) }</span>
					<Button disabled={ offset + 100 >= data.total } onClick={ () => setOffset( offset + 100 ) }>{ __( 'Next', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
				</div>
			) }
		</div>
	);
}

/**
 * History view.
 *
 * @return {JSX.Element} View.
 */
export default function History() {
	const schema = useSchema();
	const [ jobs, setJobs ] = useState( null );
	const [ page, setPage ] = useState( 1 );
	const [ type, setType ] = useState( '' );
	const [ open, setOpen ] = useState( () => Number( new URLSearchParams( window.location.search ).get( 'job' ) ) || 0 );
	const [ conflict, setConflict ] = useState( null );

	const load = () => get( `jobs?page=${ page }&per_page=20${ type ? '&type=' + type : '' }` ).then( setJobs ).catch( () => setJobs( { items: [], total: 0 } ) );
	useEffect( () => {
		load();
	}, [ page, type ] ); // eslint-disable-line react-hooks/exhaustive-deps
	useEffect( () => {
		const onFinish = ( e ) => {
			load();
			const j = e.detail;
			if ( j.type === 'revert' && j.skip_reasons?.conflict ) {
				setConflict( j );
			}
		};
		window.addEventListener( 'lbe:job-finished', onFinish );
		return () => window.removeEventListener( 'lbe:job-finished', onFinish );
	} );

	const undo = ( job, target = {}, force = false ) => {
		const path = target.change ? `changes/${ target.change.id }/undo` : `jobs/${ job.id }/undo`;
		const data = { force };
		if ( target.product ) {
			data.product_id = target.product;
		}
		post( path, data )
			.then( ( r ) => {
				announceJob( r );
				toast( __( 'Undo started.', 'lumo-bulk-product-editor-woocommerce' ), 'success' );
			} )
			.catch( ( e ) => toast( errorText( e ), 'error' ) );
	};

	const download = ( job ) => post( `jobs/${ job.id }/export-changes` ).then( ( r ) => r.url && ( window.location.href = r.url ) );
	const types = TYPE_LABELS();
	return (
		<>
			<Section icon="dashicons-backup" title={ __( 'Every change, ready to undo', 'lumo-bulk-product-editor-woocommerce' ) } desc={ __( 'Open a change to see each product. Undo keeps edits made later on purpose and tells you about them.', 'lumo-bulk-product-editor-woocommerce' ) } flush>
				<div className="lbe-table-toolbar lbe-pad-x">
					<Pills items={ [ { value: '', label: __( 'All', 'lumo-bulk-product-editor-woocommerce' ) }, ...Object.entries( types ).map( ( [ value, label ] ) => ( { value, label } ) ) ] } value={ type } onChange={ ( v ) => { setType( v ); setPage( 1 ); } } />
				</div>
				{ ! jobs && <Loading /> }
				{ jobs && ! jobs.items.length && <Empty icon="dashicons-backup" title={ __( 'No changes yet', 'lumo-bulk-product-editor-woocommerce' ) } text={ __( 'When you apply a change it appears here with a one-click undo.', 'lumo-bulk-product-editor-woocommerce' ) } /> }
				{ jobs && jobs.items.length > 0 && (
					<table className="lbe-table lbe-history">
						<thead>
							<tr>
								<th>{ __( 'Change', 'lumo-bulk-product-editor-woocommerce' ) }</th>
								<th>{ __( 'Who and when', 'lumo-bulk-product-editor-woocommerce' ) }</th>
								<th>{ __( 'Result', 'lumo-bulk-product-editor-woocommerce' ) }</th>
								<th className="lbe-col-actions" />
							</tr>
						</thead>
						<tbody>
							{ jobs.items.map( ( j ) => (
								<Fragment key={ j.id }>
									<tr className={ open === j.id ? 'is-open' : '' }>
										<td>
											<button type="button" className="lbe-link-btn" onClick={ () => setOpen( open === j.id ? 0 : j.id ) } aria-expanded={ open === j.id }>
												<span className={ `dashicons dashicons-arrow-${ open === j.id ? 'down' : 'right' }-alt2` } aria-hidden="true" />
												<strong>{ j.title || types[ j.type ] }</strong>
											</button>
											{ j.summary && <div className="lbe-muted lbe-history-summary">{ j.summary }</div> }
										</td>
										<td>{ j.user_name || __( 'Automatic', 'lumo-bulk-product-editor-woocommerce' ) }<div className="lbe-muted">{ gmtDate( j.created_at ) }</div></td>
										<td>
											<span className={ `lbe-badge lbe-badge--${ j.status }` }>{ types[ j.type ] }</span>
											<div className="lbe-muted">{ sprintf( __( '%1$s changed · %2$s skipped · %3$s failed', 'lumo-bulk-product-editor-woocommerce' ), num( j.succeeded ), num( j.skipped ), num( j.failed ) ) }</div>
											{ Object.entries( j.skip_reasons || {} ).slice( 0, 2 ).map( ( [ k, v ] ) => <div key={ k } className="lbe-muted">{ num( v ) } · { reason( schema, k ) }</div> ) }
										</td>
										<td className="lbe-col-actions">
											{ j.type !== 'revert' && j.status !== 'reverted' && j.succeeded > 0 && ! [ 'queued', 'running' ].includes( j.status ) && (
												<Button icon="dashicons-undo" onClick={ () => undo( j ) }>{ __( 'Undo', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
											) }
											{ j.status === 'reverted' && <span className="lbe-muted">{ __( 'Undone', 'lumo-bulk-product-editor-woocommerce' ) }</span> }
											<button type="button" className="lbe-btn-icon" title={ __( 'Download before and after', 'lumo-bulk-product-editor-woocommerce' ) } aria-label={ __( 'Download before and after', 'lumo-bulk-product-editor-woocommerce' ) } onClick={ () => download( j ) }><span className="dashicons dashicons-download" /></button>
										</td>
									</tr>
									{ open === j.id && (
										<tr className="lbe-history-detail">
											<td colSpan="4"><Changes job={ j } onUndo={ ( target ) => undo( j, target ) } /></td>
										</tr>
									) }
								</Fragment>
							) ) }
						</tbody>
					</table>
				) }
				{ jobs && jobs.total > 20 && (
					<div className="lbe-pagination">
						<Button disabled={ page === 1 } onClick={ () => setPage( page - 1 ) }>{ __( 'Newer', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
						<Button disabled={ page * 20 >= jobs.total } onClick={ () => setPage( page + 1 ) }>{ __( 'Older', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
					</div>
				) }
			</Section>
			{ conflict && (
				<Modal title={ __( 'Some fields were changed again', 'lumo-bulk-product-editor-woocommerce' ) } onClose={ () => setConflict( null ) } footer={
					<>
						<Button onClick={ () => setConflict( null ) }>{ __( 'Keep the newer values', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
						<Button variant="danger" onClick={ () => { undo( { id: conflict.parent_job_id }, {}, true ); setConflict( null ); } }>{ __( 'Undo them anyway', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
					</>
				}>
					<p>{ sprintf( __( '%s products were edited after this change, so undo left them as they are now. You can keep those newer values, or put the old values back anyway.', 'lumo-bulk-product-editor-woocommerce' ), num( conflict.skip_reasons.conflict ) ) }</p>
				</Modal>
			) }
		</>
	);
}
