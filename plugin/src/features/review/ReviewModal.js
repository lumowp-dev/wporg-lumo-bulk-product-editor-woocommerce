import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { post, errorText } from '../../api';
import { useSchema, toast, reason } from '../../store';
import { Modal, Button, StatCards, Alert, TextInput, Progress } from '../../components/ui';
import { valueText } from '../../utils/describe';
import { num } from '../../utils/format';
import { parseNumber } from '../../utils/digits';
import { announceJob } from '../jobs/JobDrawer';

/**
 * Review before applying: totals, diff sample, skipped reasons, typed confirm, dry run.
 *
 * @param {Object} props Props.
 * @return {JSX.Element} Modal.
 */
export default function ReviewModal( { data, sentence, onClose, onStarted } ) {
	const schema = useSchema();
	const job = data.job;
	const [ typed, setTyped ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ dry, setDry ] = useState( null );
	const needTyped = job.total > ( schema.limits?.confirm || 500 );
	const typedOk = ! needTyped || parseNumber( typed ) === job.total;
	const stats = dry || data.sample;

	const runDry = async () => {
		let after = 0;
		const acc = { changed: 0, unchanged: 0, skipped: {}, errors: 0, price_drops: 0, done: 0 };
		setDry( { ...acc, running: true } );
		try {
			for ( let i = 0; i < 1000; i++ ) {
				const r = await post( `jobs/${ job.id }/dry-run`, { after, limit: 200 } );
				acc.changed += r.stats.changed;
				acc.unchanged += r.stats.unchanged;
				acc.errors += r.stats.errors;
				acc.price_drops += r.stats.price_drops;
				Object.entries( r.stats.skipped ).forEach( ( [ k, v ] ) => {
					acc.skipped[ k ] = ( acc.skipped[ k ] || 0 ) + v;
				} );
				acc.done = r.next;
				after = r.next;
				setDry( { ...acc, running: ! r.done } );
				if ( r.done ) {
					break;
				}
			}
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			setDry( { ...acc, running: false } );
		}
	};

	const apply = () => {
		setBusy( true );
		post( `jobs/${ job.id }/start`, { confirm: parseNumber( typed ) || 0 } )
			.then( ( started ) => {
				announceJob( started );
				toast( __( 'Your change is running in the background. You can keep working or close this page.', 'lumo-bulk-product-editor-woocommerce' ), 'success' );
				onStarted( started );
			} )
			.catch( ( e ) => toast( errorText( e ), 'error' ) )
			.finally( () => setBusy( false ) );
	};

	const skipped = Object.entries( stats.skipped || {} );
	return (
		<Modal
			wide
			title={ __( 'Review before applying', 'lumo-bulk-product-editor-woocommerce' ) }
			onClose={ onClose }
			footer={
				<>
					<Button onClick={ onClose }>{ __( 'Back to editing', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
					<Button variant="save" icon="dashicons-yes" disabled={ ! typedOk || busy || job.total === 0 } onClick={ apply }>
						{ busy ? __( 'Starting...', 'lumo-bulk-product-editor-woocommerce' ) : sprintf( __( 'Apply to %s products', 'lumo-bulk-product-editor-woocommerce' ), num( job.total ) ) }
					</Button>
				</>
			}
		>
			<div className="lbe-summary lbe-summary--modal">
				<span className="dashicons dashicons-format-quote" aria-hidden="true" />
				<p>{ sentence }</p>
			</div>
			<StatCards cards={ [
				{ label: __( 'Selected', 'lumo-bulk-product-editor-woocommerce' ), value: job.total, icon: 'products' },
				{ label: dry ? __( 'Will change', 'lumo-bulk-product-editor-woocommerce' ) : __( 'Will change (sample)', 'lumo-bulk-product-editor-woocommerce' ), value: stats.changed, icon: 'yes-alt', tone: 'green' },
				{ label: __( 'Already correct', 'lumo-bulk-product-editor-woocommerce' ), value: stats.unchanged, icon: 'minus' },
				{ label: __( 'Skipped', 'lumo-bulk-product-editor-woocommerce' ), value: skipped.reduce( ( s, [ , v ] ) => s + v, 0 ) + ( stats.errors || 0 ), icon: 'warning', tone: 'amber' },
			] } />
			{ stats.price_drops > 0 && <Alert type="warning">{ sprintf( __( '%s prices will go down. They are marked in red below.', 'lumo-bulk-product-editor-woocommerce' ), num( stats.price_drops ) ) }</Alert> }
			{ skipped.length > 0 && (
				<ul className="lbe-reasons">
					{ skipped.map( ( [ code, n ] ) => (
						<li key={ code }><strong>{ num( n ) }</strong> { reason( schema, code ) }</li>
					) ) }
				</ul>
			) }
			{ ! dry && job.total > data.rows.length && (
				<div className="lbe-dry">
					<p className="lbe-form-help">{ sprintf( __( 'The numbers above come from the first %1$s of %2$s products. Check every product to see exact totals.', 'lumo-bulk-product-editor-woocommerce' ), num( data.rows.length ), num( job.total ) ) }</p>
					<Button icon="dashicons-search" onClick={ runDry }>{ __( 'Check all products first', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
				</div>
			) }
			{ dry?.running && <Progress value={ ( dry.done / Math.max( 1, job.total ) ) * 100 } label={ __( 'Checking without saving anything...', 'lumo-bulk-product-editor-woocommerce' ) } /> }
			<div className="lbe-table-wrap lbe-review-table">
				<table className="lbe-table">
					<thead>
						<tr>
							<th>{ __( 'Product', 'lumo-bulk-product-editor-woocommerce' ) }</th>
							<th>{ __( 'Before', 'lumo-bulk-product-editor-woocommerce' ) }</th>
							<th>{ __( 'After', 'lumo-bulk-product-editor-woocommerce' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ data.rows.map( ( r ) => (
							<tr key={ r.id } className={ r.skip || r.error ? 'lbe-row-skip' : '' }>
								<td>
									<span className="lbe-review-name">{ r.name }</span>
									{ r.sku && <span className="lbe-muted lbe-review-sku">{ r.sku }</span> }
								</td>
								{ r.fields.length ? (
									<>
										<td>{ r.fields.map( ( f ) => <div key={ f.key }><span className="lbe-diff-label">{ schema.cols[ f.key ]?.label }</span> { valueText( schema.cols[ f.key ], f.old, schema ) || '·' }</div> ) }</td>
										<td>{ r.fields.map( ( f ) => <div key={ f.key } className={ f.drop ? 'is-drop' : 'is-new' }>{ valueText( schema.cols[ f.key ], f.new, schema ) || '·' }</div> ) }</td>
									</>
								) : (
									<td colSpan="2" className="lbe-muted">{ reason( schema, r.skip || r.error ) }</td>
								) }
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
			{ needTyped && (
				<div className="lbe-confirm">
					<label className="lbe-form-label" htmlFor="lbe-confirm-count">{ sprintf( __( 'This is a large change. Type %s to confirm.', 'lumo-bulk-product-editor-woocommerce' ), num( job.total ) ) }</label>
					<TextInput id="lbe-confirm-count" value={ typed } onChange={ setTyped } inputMode="numeric" />
				</div>
			) }
		</Modal>
	);
}
