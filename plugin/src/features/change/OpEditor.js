import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSchema } from '../../store';
import { config } from '../../api';
import { Picker, Segmented, Pills, TextInput, Button, Switch, Field } from '../../components/ui';
import { NumberInput, DateInput, TermPicker, ProductPicker, ImageInput } from '../../components/inputs';
import { OP_LABELS } from '../../utils/describe';
import { fieldOptions } from '../filter/FilterBuilder';
import { money } from '../../utils/format';

const PCT_OPS = [ 'increase_percent', 'decrease_percent', 'from_regular_minus_percent', 'from_sale_plus_percent' ];
const NO_VALUE = [ 'clear', 'case_upper', 'case_lower', 'case_title', 'case_first', 'clear_sale', 'swap_regular_sale' ];

export function defaultRoundingStep() {
	const code = ( config().currency?.code || '' ).toUpperCase();
	if ( code === 'IRT' ) {
		return '1000';
	}
	if ( code === 'IRR' ) {
		return '10000';
	}
	return '';
}

function Rounding( { value, onChange } ) {
	const r = value || {};
	const code = ( config().currency?.code || '' ).toUpperCase();
	const steps = [ 'IRT', 'IRR' ].includes( code ) ? [ '', '100', '1000', '10000', '100000' ] : [ '', '0.05', '0.1', '1', '10' ];
	return (
		<div className="lbe-rounding">
			<span className="lbe-kicker">{ __( 'Round the result', 'lumo-bulk-product-editor-woocommerce' ) }</span>
			<Pills
				items={ steps.map( ( s ) => ( { value: s, label: s ? money( s ) : __( 'No rounding', 'lumo-bulk-product-editor-woocommerce' ) } ) ) }
				value={ r.step || '' }
				onChange={ ( step ) => onChange( step ? { mode: 'up', ending: '', ...r, step } : null ) }
			/>
			{ r.step && (
				<div className="lbe-inline">
					<Segmented small value={ r.mode || 'up' } onChange={ ( mode ) => onChange( { ...r, mode } ) } options={ [
						{ value: 'up', label: __( 'Round up', 'lumo-bulk-product-editor-woocommerce' ) },
						{ value: 'nearest', label: __( 'Nearest', 'lumo-bulk-product-editor-woocommerce' ) },
						{ value: 'down', label: __( 'Round down', 'lumo-bulk-product-editor-woocommerce' ) },
					] } />
					<NumberInput value={ r.ending || '' } onChange={ ( ending ) => onChange( { ...r, ending } ) } placeholder={ __( 'Ending, e.g. 900', 'lumo-bulk-product-editor-woocommerce' ) } />
				</div>
			) }
		</div>
	);
}

function ValueInput( { col, op, onChange } ) {
	const set = ( value ) => onChange( { ...op, value } );
	const schema = useSchema();
	if ( NO_VALUE.includes( op.op ) ) {
		return null;
	}
	if ( op.op === 'copy_from_field' ) {
		return <Picker value={ op.value } onChange={ set } options={ fieldOptions( schema, ( c ) => c.type === col.type && c.key !== col.key ) } />;
	}
	if ( op.op === 'shift_days' ) {
		return <NumberInput value={ op.value } onChange={ set } suffix={ __( 'days (use minus to go back)', 'lumo-bulk-product-editor-woocommerce' ) } />;
	}
	if ( op.op === 'replace' ) {
		return (
			<div className="lbe-stack">
				<TextInput value={ op.value } onChange={ set } placeholder={ __( 'Find', 'lumo-bulk-product-editor-woocommerce' ) } />
				<TextInput value={ op.value2 } onChange={ ( value2 ) => onChange( { ...op, value2 } ) } placeholder={ __( 'Replace with', 'lumo-bulk-product-editor-woocommerce' ) } />
				<Switch checked={ op.case_sensitive } onChange={ ( v ) => onChange( { ...op, case_sensitive: v } ) } label={ __( 'Match upper and lower case exactly', 'lumo-bulk-product-editor-woocommerce' ) } />
			</div>
		);
	}
	switch ( col.type ) {
		case 'price':
		case 'number':
		case 'int':
			return <NumberInput value={ op.value } onChange={ set } suffix={ PCT_OPS.includes( op.op ) ? '%' : col.type === 'price' ? config().currency?.symbol : '' } />;
		case 'bool':
			return <Segmented value={ op.value ? 'yes' : 'no' } onChange={ ( v ) => set( v === 'yes' ) } options={ [ { value: 'yes', label: __( 'Yes', 'lumo-bulk-product-editor-woocommerce' ) }, { value: 'no', label: __( 'No', 'lumo-bulk-product-editor-woocommerce' ) } ] } />;
		case 'enum':
			return <Picker value={ op.value } onChange={ set } options={ Object.entries( col.options || {} ).map( ( [ value, label ] ) => ( { value, label } ) ) } />;
		case 'terms':
			return <TermPicker taxonomy={ col.taxonomy } value={ op.value } onChange={ set } allowNew={ op.op === 'create_and_add' || op.op === 'set' } />;
		case 'date':
			return <DateInput value={ op.value } onChange={ set } />;
		case 'image':
			return op.op === 'from_url' ? <TextInput value={ op.value } onChange={ set } placeholder="https://" /> : <ImageInput value={ op.value } onChange={ set } />;
		case 'ids':
			return col.key === 'gallery' ? <ImageInput multiple value={ op.value } onChange={ set } /> : <ProductPicker value={ op.value } onChange={ set } />;
		case 'html':
			return <textarea className="lbe-form-input lbe-form-textarea" value={ op.value || '' } onChange={ ( e ) => set( e.target.value ) } rows={ 4 } />;
		default:
			return (
				<Field help={ [ 'set', 'prepend', 'append', 'template' ].includes( op.op ) ? __( 'You can use {title}, {sku}, {parent_title}, {attribute:pa_color}.', 'lumo-bulk-product-editor-woocommerce' ) : '' }>
					<TextInput value={ op.value } onChange={ set } />
				</Field>
			);
	}
}

function OpRow( { op, onChange, onRemove, showAdvanced, index } ) {
	const schema = useSchema();
	const labels = OP_LABELS();
	const special = op.op === 'clear_sale' || op.op === 'swap_regular_sale';
	const col = schema.cols[ op.field ];
	const writable = fieldOptions( schema, ( c ) => ! c.read_only );
	const opOptions = special
		? []
		: ( col?.ops || [] ).map( ( o ) => ( { value: o, label: labels[ o ] || o } ) );
	return (
		<div className="lbe-op">
			<div className="lbe-op-head">
				<span className="lbe-op-num">{ index + 1 }</span>
				{ special ? (
					<strong className="lbe-op-special">{ labels[ op.op ] }</strong>
				) : (
					<>
						<Picker label={ __( 'Field to change', 'lumo-bulk-product-editor-woocommerce' ) } value={ op.field } options={ writable } onChange={ ( field ) => {
							const c = schema.cols[ field ];
							onChange( { field, op: c.ops[ 0 ], value: c.type === 'terms' || c.type === 'ids' ? [] : '', rounding: c.type === 'price' && defaultRoundingStep() ? { step: defaultRoundingStep(), mode: 'up', ending: '' } : null } );
						} } />
						<Picker label={ __( 'How', 'lumo-bulk-product-editor-woocommerce' ) } value={ op.op } options={ opOptions } searchable={ opOptions.length > 8 } onChange={ ( code ) => onChange( { ...op, op: code, value: [ 'terms', 'ids' ].includes( col?.type ) ? op.value : '' } ) } />
					</>
				) }
				<button type="button" className="lbe-btn-icon lbe-danger" onClick={ onRemove } aria-label={ __( 'Remove this change', 'lumo-bulk-product-editor-woocommerce' ) }><span className="dashicons dashicons-trash" /></button>
			</div>
			{ col && ! special && (
				<div className="lbe-op-body">
					<ValueInput col={ col } op={ op } onChange={ onChange } />
					{ col.type === 'price' && ! [ 'clear', 'copy_from_field' ].includes( op.op ) && <Rounding value={ op.rounding } onChange={ ( rounding ) => onChange( { ...op, rounding } ) } /> }
					{ showAdvanced && col.type === 'price' && (
						<div className="lbe-guards">
							<span className="lbe-kicker">{ __( 'Safety limits', 'lumo-bulk-product-editor-woocommerce' ) }</span>
							<div className="lbe-inline lbe-wrap">
								<NumberInput value={ op.guards?.min || '' } onChange={ ( min ) => onChange( { ...op, guards: { ...op.guards, min } } ) } placeholder={ __( 'Never below', 'lumo-bulk-product-editor-woocommerce' ) } />
								<NumberInput value={ op.guards?.max || '' } onChange={ ( max ) => onChange( { ...op, guards: { ...op.guards, max } } ) } placeholder={ __( 'Never above', 'lumo-bulk-product-editor-woocommerce' ) } />
								<Switch checked={ op.guards?.skip_on_sale } onChange={ ( v ) => onChange( { ...op, guards: { ...op.guards, skip_on_sale: v } } ) } label={ __( 'Skip products on sale', 'lumo-bulk-product-editor-woocommerce' ) } />
							</div>
						</div>
					) }
				</div>
			) }
		</div>
	);
}

/**
 * Editor for a list of operations.
 *
 * @param {Object} props Props: ops, onChange.
 * @return {JSX.Element} Editor.
 */
export default function OpEditor( { ops, onChange } ) {
	const [ advanced, setAdvanced ] = useState( false );
	const list = ops || [];
	return (
		<div className="lbe-ops">
			{ list.map( ( op, i ) => (
				<OpRow key={ i } index={ i } op={ op } showAdvanced={ advanced } onChange={ ( o ) => onChange( list.map( ( x, j ) => ( j === i ? o : x ) ) ) } onRemove={ () => onChange( list.filter( ( x, j ) => j !== i ) ) } />
			) ) }
			<div className="lbe-ops-actions">
				<Button icon="dashicons-plus-alt2" onClick={ () => onChange( [ ...list, { field: 'regular_price', op: 'increase_percent', value: '', rounding: defaultRoundingStep() ? { step: defaultRoundingStep(), mode: 'up', ending: '' } : null } ] ) }>{ __( 'Add another change', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
				<Button variant="ghost" icon="dashicons-tag" onClick={ () => onChange( [ ...list, { field: 'sale_price', op: 'clear_sale', value: '' } ] ) }>{ __( 'End the sale', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
				<Switch checked={ advanced } onChange={ setAdvanced } label={ __( 'Advanced options', 'lumo-bulk-product-editor-woocommerce' ) } />
			</div>
		</div>
	);
}