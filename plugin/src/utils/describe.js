import { __, sprintf, _n } from '@wordpress/i18n';
import { money, num, date } from './format';

export const OP_LABELS = () => ( {
	set: __( 'Set to', 'lumo-bulk-product-editor-woocommerce' ),
	increase_percent: __( 'Increase by %', 'lumo-bulk-product-editor-woocommerce' ),
	decrease_percent: __( 'Decrease by %', 'lumo-bulk-product-editor-woocommerce' ),
	increase_fixed: __( 'Increase by amount', 'lumo-bulk-product-editor-woocommerce' ),
	decrease_fixed: __( 'Decrease by amount', 'lumo-bulk-product-editor-woocommerce' ),
	from_regular_minus_percent: __( 'Regular price minus %', 'lumo-bulk-product-editor-woocommerce' ),
	from_regular_minus_fixed: __( 'Regular price minus amount', 'lumo-bulk-product-editor-woocommerce' ),
	from_sale_plus_percent: __( 'Sale price plus %', 'lumo-bulk-product-editor-woocommerce' ),
	from_sale_plus_fixed: __( 'Sale price plus amount', 'lumo-bulk-product-editor-woocommerce' ),
	multiply: __( 'Multiply by', 'lumo-bulk-product-editor-woocommerce' ),
	copy_from_field: __( 'Copy from another column', 'lumo-bulk-product-editor-woocommerce' ),
	clear: __( 'Clear', 'lumo-bulk-product-editor-woocommerce' ),
	prepend: __( 'Add text at the start', 'lumo-bulk-product-editor-woocommerce' ),
	append: __( 'Add text at the end', 'lumo-bulk-product-editor-woocommerce' ),
	replace: __( 'Find and replace', 'lumo-bulk-product-editor-woocommerce' ),
	case_upper: __( 'UPPERCASE', 'lumo-bulk-product-editor-woocommerce' ),
	case_lower: __( 'lowercase', 'lumo-bulk-product-editor-woocommerce' ),
	case_title: __( 'Title Case', 'lumo-bulk-product-editor-woocommerce' ),
	case_first: __( 'Capitalize first letter', 'lumo-bulk-product-editor-woocommerce' ),
	template: __( 'Build from a template', 'lumo-bulk-product-editor-woocommerce' ),
	add: __( 'Add', 'lumo-bulk-product-editor-woocommerce' ),
	add_start: __( 'Add at the start', 'lumo-bulk-product-editor-woocommerce' ),
	remove: __( 'Remove', 'lumo-bulk-product-editor-woocommerce' ),
	create_and_add: __( 'Add (create if new)', 'lumo-bulk-product-editor-woocommerce' ),
	shift_days: __( 'Move by days', 'lumo-bulk-product-editor-woocommerce' ),
	from_url: __( 'Set from image address', 'lumo-bulk-product-editor-woocommerce' ),
	clear_sale: __( 'End the sale', 'lumo-bulk-product-editor-woocommerce' ),
	swap_regular_sale: __( 'Swap regular and sale price', 'lumo-bulk-product-editor-woocommerce' ),
} );

/**
 * Short value text for a column.
 *
 * @param {Object} col    Column.
 * @param {any}    value  Value.
 * @param {Object} schema Schema.
 * @return {string} Text.
 */
export function valueText( col, value, schema ) {
	if ( value === null || value === undefined || value === '' ) {
		return '';
	}
	switch ( col?.type ) {
		case 'price':
			return money( value );
		case 'number':
		case 'int':
			return num( value );
		case 'bool':
			return value ? __( 'Yes', 'lumo-bulk-product-editor-woocommerce' ) : __( 'No', 'lumo-bulk-product-editor-woocommerce' );
		case 'enum':
			return col.options?.[ value ] ?? String( value );
		case 'date':
			return date( String( value ) );
		case 'terms': {
			const list = schema?.taxonomies?.[ col.taxonomy ] || [];
			return ( Array.isArray( value ) ? value : [ value ] )
				.map( ( v ) => ( typeof v === 'number' ? list.find( ( t ) => t.id === v )?.name || '#' + v : String( v ) ) )
				.join( ', ' );
		}
		case 'ids':
			return Array.isArray( value ) ? sprintf( _n( '%d item', '%d items', value.length, 'lumo-bulk-product-editor-woocommerce' ), value.length ) : '';
		case 'image':
			return value ? __( 'Image set', 'lumo-bulk-product-editor-woocommerce' ) : '';
		case 'downloads':
			return Array.isArray( value ) ? sprintf( _n( '%d file', '%d files', value.length, 'lumo-bulk-product-editor-woocommerce' ), value.length ) : '';
		default:
			return String( value ).replace( /<[^>]+>/g, '' ).slice( 0, 120 );
	}
}

/**
 * Sentence for one operation.
 *
 * @param {Object} op     Operation.
 * @param {Object} schema Schema.
 * @return {string} Sentence.
 */
export function describeOp( op, schema ) {
	const col = schema.cols[ op.field ];
	const label = col?.label || op.field;
	const v = op.value;
	const isPrice = col?.type === 'price';
	const amount = isPrice ? money( v ) : num( v );
	let s;
	switch ( op.op ) {
		case 'set':
			s = sprintf( __( '%1$s becomes %2$s', 'lumo-bulk-product-editor-woocommerce' ), label, valueText( col, v, schema ) || '""' );
			break;
		case 'increase_percent':
			s = sprintf( __( '%1$s goes up %2$s%%', 'lumo-bulk-product-editor-woocommerce' ), label, num( v ) );
			break;
		case 'decrease_percent':
			s = sprintf( __( '%1$s goes down %2$s%%', 'lumo-bulk-product-editor-woocommerce' ), label, num( v ) );
			break;
		case 'increase_fixed':
			s = sprintf( __( '%1$s goes up by %2$s', 'lumo-bulk-product-editor-woocommerce' ), label, amount );
			break;
		case 'decrease_fixed':
			s = sprintf( __( '%1$s goes down by %2$s', 'lumo-bulk-product-editor-woocommerce' ), label, amount );
			break;
		case 'from_regular_minus_percent':
			s = sprintf( __( '%1$s becomes the regular price minus %2$s%%', 'lumo-bulk-product-editor-woocommerce' ), label, num( v ) );
			break;
		case 'from_regular_minus_fixed':
			s = sprintf( __( '%1$s becomes the regular price minus %2$s', 'lumo-bulk-product-editor-woocommerce' ), label, amount );
			break;
		case 'from_sale_plus_percent':
			s = sprintf( __( '%1$s becomes the sale price plus %2$s%%', 'lumo-bulk-product-editor-woocommerce' ), label, num( v ) );
			break;
		case 'from_sale_plus_fixed':
			s = sprintf( __( '%1$s becomes the sale price plus %2$s', 'lumo-bulk-product-editor-woocommerce' ), label, amount );
			break;
		case 'multiply':
			s = sprintf( __( '%1$s is multiplied by %2$s', 'lumo-bulk-product-editor-woocommerce' ), label, num( v ) );
			break;
		case 'copy_from_field':
			s = sprintf( __( '%1$s is copied from %2$s', 'lumo-bulk-product-editor-woocommerce' ), label, schema.cols[ v ]?.label || v );
			break;
		case 'clear':
			s = sprintf( __( '%s is cleared', 'lumo-bulk-product-editor-woocommerce' ), label );
			break;
		case 'prepend':
			s = sprintf( __( '"%2$s" is added before %1$s', 'lumo-bulk-product-editor-woocommerce' ), label, v );
			break;
		case 'append':
			s = sprintf( __( '"%2$s" is added after %1$s', 'lumo-bulk-product-editor-woocommerce' ), label, v );
			break;
		case 'replace':
			s = sprintf( __( 'In %1$s, "%2$s" is replaced with "%3$s"', 'lumo-bulk-product-editor-woocommerce' ), label, v, op.value2 || '' );
			break;
		case 'add':
		case 'create_and_add':
		case 'add_start':
			s = sprintf( __( '%2$s is added to %1$s', 'lumo-bulk-product-editor-woocommerce' ), label, valueText( col, v, schema ) );
			break;
		case 'remove':
			s = sprintf( __( '%2$s is removed from %1$s', 'lumo-bulk-product-editor-woocommerce' ), label, valueText( col, v, schema ) );
			break;
		case 'shift_days':
			s = sprintf( __( '%1$s moves by %2$s days', 'lumo-bulk-product-editor-woocommerce' ), label, num( v ) );
			break;
		case 'clear_sale':
			s = __( 'Sale prices and sale dates are removed', 'lumo-bulk-product-editor-woocommerce' );
			break;
		case 'swap_regular_sale':
			s = __( 'Regular and sale prices swap places', 'lumo-bulk-product-editor-woocommerce' );
			break;
		default:
			s = sprintf( '%1$s: %2$s', label, OP_LABELS()[ op.op ] || op.op );
	}
	if ( op.rounding?.step ) {
		const mode = { up: __( 'up', 'lumo-bulk-product-editor-woocommerce' ), down: __( 'down', 'lumo-bulk-product-editor-woocommerce' ), nearest: __( 'to the nearest', 'lumo-bulk-product-editor-woocommerce' ) }[ op.rounding.mode || 'nearest' ];
		s += ', ' + sprintf( __( 'then rounded %1$s %2$s', 'lumo-bulk-product-editor-woocommerce' ), mode, money( op.rounding.step ) );
		if ( op.rounding.ending ) {
			s += ' ' + sprintf( __( 'ending in %s', 'lumo-bulk-product-editor-woocommerce' ), num( op.rounding.ending ) );
		}
	}
	return s;
}

/**
 * Sentence for a whole change.
 *
 * @param {Array}  ops    Ops.
 * @param {Object} count  { parents, variations, total }.
 * @param {Object} schema Schema.
 * @return {string} Sentence.
 */
export function describeChange( ops, count, schema ) {
	const who = count
		? sprintf(
			/* translators: 1: products, 2: variations */
			__( '%1$s products and %2$s variations', 'lumo-bulk-product-editor-woocommerce' ),
			num( count.parents ),
			num( count.variations )
		)
		: __( 'The selected products', 'lumo-bulk-product-editor-woocommerce' );
	const what = ops.filter( ( o ) => o.field || o.op === 'clear_sale' ).map( ( o ) => describeOp( o, schema ) ).join( '; ' );
	return what ? `${ who }: ${ what }.` : who;
}
