import { useState, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { post, errorText } from '../../api';
import { useSchema, toast, reason } from '../../store';
import { Button, StatCards, Alert } from '../../components/ui';
import FilterBuilder from '../filter/FilterBuilder';
import OpEditor from '../change/OpEditor';
import ReviewModal from '../review/ReviewModal';
import { describeChange, valueText } from '../../utils/describe';
import { num } from '../../utils/format';

function cleanOps( ops ) {
	return ( ops || [] ).filter( ( o ) => o.field || o.op === 'clear_sale' ).map( ( o ) => {
		const c = { ...o };
		if ( ! c.rounding || ! c.rounding.step ) {
			delete c.rounding;
		}
		return c;
	} );
}

export function buildPayload( state ) {
	return { ops: cleanOps( state.ops ) };
}

function Stepper( { step } ) {
	const steps = [ __( 'Choose products', 'lumo-bulk-product-editor-woocommerce' ), __( 'Choose the change', 'lumo-bulk-product-editor-woocommerce' ), __( 'Review and apply', 'lumo-bulk-product-editor-woocommerce' ) ];
	return (
		<ol className="lbe-stepper" aria-label={ __( 'Progress', 'lumo-bulk-product-editor-woocommerce' ) }>
			{ steps.map( ( s, i ) => (
				<li key={ s } className={ i < step ? 'is-done' : i === step ? 'is-current' : '' } aria-current={ i === step ? 'step' : undefined }>
					<span className="lbe-stepper-dot">{ i < step ? <span className="dashicons dashicons-yes" /> : num( i + 1 ) }</span>
					{ s }
				</li>
			) ) }
		</ol>
	);
}

/**
 * The bulk edit composer: these products -> this change -> review.
 *
 * @param {Object}   props         Props.
 * @param {Object}   props.initial Initial state { filter, ops, title }.
 * @param {string}   props.title   Heading.
 * @param {string}   props.desc    Description.
 * @param {Function} props.onBack  Back handler.
 * @return {JSX.Element} Composer.
 */
export default function Composer( { initial, title, desc, onBack } ) {
	const schema = useSchema();
	const [ filter, setFilter ] = useState( initial?.filter || { match: 'all', rules: [], scope: 'both' } );
	const [ ops, setOps ] = useState( initial?.ops || [] );
	const [ sample, setSample ] = useState( null );
	const [ sampleErr, setSampleErr ] = useState( '' );
	const [ loading, setLoading ] = useState( false );
	const [ review, setReview ] = useState( null );
	const [ creating, setCreating ] = useState( false );
	const timer = useRef();

	const payload = buildPayload( { ops } );
	const hasOps = payload.ops.length > 0;

	useEffect( () => {
		let active = true;
		clearTimeout( timer.current );
		setSample( null );
		setSampleErr( '' );
		setLoading( true );
		timer.current = setTimeout( () => {
			const request = hasOps
				? post( 'sample', { filter, ops: payload, limit: 3 } )
				: post( 'products/count', { filter } ).then( ( count ) => ( { rows: [], count } ) );
			request
				.then( ( r ) => {
					if ( ! active ) return;
					setSample( r );
					setSampleErr( '' );
				} )
				.catch( ( e ) => { if ( active ) setSampleErr( errorText( e ) ); } )
				.finally( () => { if ( active ) setLoading( false ); } );
		}, 450 );
		return () => { active = false; clearTimeout( timer.current ); };
	}, [ JSON.stringify( filter ), JSON.stringify( payload ) ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const count = sample?.count;
	const sentence = describeChange( payload.ops, count, schema );
	const step = ! hasOps ? 1 : 2;

	const openReview = () => {
		setCreating( true );
		post( 'jobs', { filter, ops: payload, title: title || __( 'Bulk change', 'lumo-bulk-product-editor-woocommerce' ), summary: sentence } )
			.then( ( job ) => post( `jobs/${ job.id }/preview` ) )
			.then( ( res ) => setReview( res ) )
			.catch( ( e ) => toast( errorText( e ), 'error' ) )
			.finally( () => setCreating( false ) );
	};

	return (
		<div className="lbe-cmp-wrap">
			<div className="lbe-cmp-composer is-editing">
				<div className="lbe-cmp-composer__head">
					<div>
						<p className="lbe-cmp-kicker">{ __( 'Bulk change', 'lumo-bulk-product-editor-woocommerce' ) }</p>
						<h3 className="lbe-cmp-composer__title">{ title }</h3>
						{ desc && <p className="lbe-cmp-composer__desc">{ desc }</p> }
					</div>
					{ onBack && <button type="button" className="lbe-cmp-ghost" onClick={ onBack }>{ __( 'All tasks', 'lumo-bulk-product-editor-woocommerce' ) }</button> }
				</div>
				<div className="lbe-cmp-form">
					<Stepper step={ step } />
					<div className="lbe-cmp-flow lbe-flow">
						<div className="lbe-flow-col">
							<span className="lbe-cmp-label">{ __( '1. Choose products', 'lumo-bulk-product-editor-woocommerce' ) }</span>
							<FilterBuilder filter={ filter } onChange={ setFilter } />
							{ count && (
								<StatCards cards={ [
									{ label: __( 'Matching products', 'lumo-bulk-product-editor-woocommerce' ), value: count.parents, icon: 'products' },
									{ label: __( 'Matching variations', 'lumo-bulk-product-editor-woocommerce' ), value: count.variations, icon: 'networking', tone: 'amber' },
								] } />
							) }
						</div>
						<div className="lbe-cmp-flow__arrow" aria-hidden="true"><span className="dashicons dashicons-arrow-right-alt" /></div>
						<div className="lbe-flow-col">
							<span className="lbe-cmp-label">{ __( '2. This change', 'lumo-bulk-product-editor-woocommerce' ) }</span>
							<OpEditor ops={ ops } onChange={ setOps } />
						</div>
					</div>

					<div className="lbe-sample" aria-live="polite">
						<span className="lbe-cmp-label">{ __( 'Example from your store', 'lumo-bulk-product-editor-woocommerce' ) } { loading && <span className="lbe-spinner lbe-spinner--sm" /> }</span>
						{ sampleErr && <Alert type="warning">{ sampleErr }</Alert> }
						{ hasOps && sample?.rows?.length > 0 && (
							<table className="lbe-table lbe-sample-table">
								<tbody>
									{ sample.rows.map( ( r ) => (
										<tr key={ r.id }>
											<td className="lbe-sample-name">{ r.name }</td>
											<td>
												{ r.fields.length ? r.fields.map( ( f ) => (
													<span key={ f.key } className="lbe-diff">
														<span className="lbe-diff-label">{ schema.cols[ f.key ]?.label }</span>
														<del>{ valueText( schema.cols[ f.key ], f.old, schema ) || '·' }</del>
														<span className="dashicons dashicons-arrow-right-alt" aria-hidden="true" />
														<ins className={ Number( f.new ) < Number( f.old ) ? 'is-drop' : '' }>{ valueText( schema.cols[ f.key ], f.new, schema ) || '·' }</ins>
													</span>
												) ) : <span className="lbe-muted">{ reason( schema, r.skip || r.error ) }</span> }
											</td>
										</tr>
									) ) }
								</tbody>
							</table>
						) }
						{ ! hasOps && <p className="lbe-muted">{ __( 'Choose a change to see how your products will look.', 'lumo-bulk-product-editor-woocommerce' ) }</p> }
					</div>

					<div className="lbe-summary">
						<span className="dashicons dashicons-format-quote" aria-hidden="true" />
						<p>{ sentence }</p>
					</div>
					<div className="lbe-cmp-actions">
						<Button variant="primary" icon="dashicons-visibility" disabled={ ! hasOps || creating || ! count?.total } onClick={ openReview }>
							{ creating ? __( 'Preparing preview...', 'lumo-bulk-product-editor-woocommerce' ) : __( 'Review changes', 'lumo-bulk-product-editor-woocommerce' ) }
						</Button>
						{ count && count.total === 0 && <span className="lbe-muted">{ __( 'No products match these conditions yet.', 'lumo-bulk-product-editor-woocommerce' ) }</span> }
					</div>
				</div>
			</div>
			{ review && <ReviewModal data={ review } sentence={ sentence } onClose={ () => setReview( null ) } onStarted={ () => { setReview( null ); onBack?.(); } } /> }
		</div>
	);
}
