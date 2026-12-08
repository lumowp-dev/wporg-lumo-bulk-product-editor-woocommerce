import { __ } from '@wordpress/i18n';
import { valueText } from '../../utils/describe';
import { cleanNumber, parseNumber } from '../../utils/digits';
import { clipboardCell, clipboardRows } from '../../utils/sheet-transfer';

/**
 * Whether a cell can be edited.
 *
 * @param {Object} col Column.
 * @param {Object} row Row.
 * @return {boolean} Editable.
 */
export function editable( col, row ) {
	if ( ! col || col.read_only ) {
		return false;
	}
	if ( col.key === 'name' && row.type === 'variation' ) {
		return false;
	}
	return ! col.applies_to?.length || col.applies_to.includes( row.type );
}

export function applicable( col, row ) {
	return ! col.applies_to?.length || col.applies_to.includes( row.type ) || col.key === 'name';
}

/**
 * Display text for a cell.
 *
 * @param {Object} col    Column.
 * @param {Object} row    Row.
 * @param {any}    value  Value.
 * @param {Object} schema Schema.
 * @return {string} Text.
 */
export function display( col, row, value, schema ) {
	if ( col.key === 'name' ) {
		return ( row.type !== 'variation' && value ) || row.title || value || '';
	}
	return valueText( col, value, schema );
}

/**
 * Parse pasted or typed text for a column.
 *
 * @param {Object} col  Column.
 * @param {string} text Text.
 * @param {Object} schema Schema.
 * @return {{ok: boolean, value: any}} Result.
 */
export function parseInput( col, text, schema ) {
	const t = String( text ?? '' ).trim();
	switch ( col.type ) {
		case 'price':
		case 'number':
		case 'int': {
			if ( t === '' ) {
				return { ok: true, value: '' };
			}
			const n = parseNumber( t );
			if ( n === null || ( col.type === 'int' && ! Number.isInteger( n ) ) ) {
				return { ok: false, value: t };
			}
			return { ok: true, value: cleanNumber( t ) };
		}
		case 'bool':
			return { ok: true, value: /^(1|yes|true|on|\u0628\u0644\u0647|y)$/i.test( t ) };
		case 'enum': {
			if ( col.options?.[ t ] !== undefined ) {
				return { ok: true, value: t };
			}
			const hit = Object.entries( col.options || {} ).find( ( [ , label ] ) => String( label ).toLowerCase() === t.toLowerCase() );
			return hit ? { ok: true, value: hit[ 0 ] } : { ok: false, value: t };
		}
		case 'terms': {
			const list = schema.taxonomies?.[ col.taxonomy ] || [];
			const exact = list.find( ( term ) => term.name === t );
			if ( exact ) return { ok: true, value: [ exact.id ] };
			const parts = clipboardRows( t, '|,\u060c' ).flat().map( ( s ) => s.trim() ).filter( Boolean );
			return { ok: true, value: parts.map( ( p ) => list.find( ( x ) => x.name === p )?.id || p ) };
		}
		case 'date':
			return /^\d{4}-\d{2}-\d{2}$/.test( t ) || t === '' ? { ok: true, value: t } : { ok: false, value: t };
		case 'ids':
		case 'downloads':
		case 'image':
			return { ok: false, value: t };
		default:
			return { ok: true, value: t };
	}
}

/**
 * Plain text for copying.
 *
 * @param {Object} col    Column.
 * @param {Object} row    Row.
 * @param {any}    value  Value.
 * @param {Object} schema Schema.
 * @return {string} Text.
 */
export function copyText( col, row, value, schema ) {
	if ( col.key === 'name' && row.type === 'variation' ) return row.title || String( value ?? '' );
	if ( [ 'price', 'number', 'int' ].includes( col.type ) ) {
		return String( value ?? '' );
	}
	if ( col.type === 'bool' ) {
		return value ? 'yes' : 'no';
	}
	if ( [ 'text', 'html', 'date', 'enum' ].includes( col.type ) ) return String( value ?? '' );
	if ( col.type === 'terms' ) {
		const terms = schema.taxonomies?.[ col.taxonomy ] || [];
		return ( Array.isArray( value ) ? value : [ value ] ).filter( ( item ) => item !== null && item !== undefined && item !== '' )
			.map( ( item ) => clipboardCell( typeof item === 'number' ? terms.find( ( term ) => term.id === item )?.name || '#' + item : item, '|,\u060c' ) ).join( ',' );
	}
	return display( col, row, value, schema ).replace( /\t|\n/g, ' ' );
}

export const TYPE_BADGE = () => ( {
	simple: __( 'Simple', 'lumo-bulk-product-editor-woocommerce' ),
	variable: __( 'Variable', 'lumo-bulk-product-editor-woocommerce' ),
	variation: __( 'Variation', 'lumo-bulk-product-editor-woocommerce' ),
	grouped: __( 'Grouped', 'lumo-bulk-product-editor-woocommerce' ),
	external: __( 'External', 'lumo-bulk-product-editor-woocommerce' ),
} );
