// Jalali conversion (same algorithm as the PHP Engine\Jalali class).
const BREAKS = [ -61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178 ];
const div = ( a, b ) => ~~( a / b );
const mod = ( a, b ) => a - ~~( a / b ) * b;

function jalCal( jy ) {
	const gy = jy + 621;
	let leapJ = -14;
	let jp = BREAKS[ 0 ];
	let jump = 0;
	for ( let i = 1; i < BREAKS.length; i++ ) {
		const jm = BREAKS[ i ];
		jump = jm - jp;
		if ( jy < jm ) {
			break;
		}
		leapJ += div( jump, 33 ) * 8 + div( mod( jump, 33 ), 4 );
		jp = jm;
	}
	let n = jy - jp;
	leapJ += div( n, 33 ) * 8 + div( mod( n, 33 ) + 3, 4 );
	if ( mod( jump, 33 ) === 4 && jump - n === 4 ) {
		leapJ += 1;
	}
	const leapG = div( gy, 4 ) - div( ( div( gy, 100 ) + 1 ) * 3, 4 ) - 150;
	const march = 20 + leapJ - leapG;
	if ( jump - n < 6 ) {
		n = n - jump + div( jump + 4, 33 ) * 33;
	}
	let leap = mod( mod( n + 1, 33 ) - 1, 4 );
	if ( leap === -1 ) {
		leap = 4;
	}
	return { leap, gy, march };
}

function g2d( gy, gm, gd ) {
	let d = div( ( gy + div( gm - 8, 6 ) + 100100 ) * 1461, 4 ) + div( 153 * mod( gm + 9, 12 ) + 2, 5 ) + gd - 34840408;
	d = d - div( div( gy + 100100 + div( gm - 8, 6 ), 100 ) * 3, 4 ) + 752;
	return d;
}

function d2g( jdn ) {
	let j = 4 * jdn + 139361631;
	j = j + div( div( 4 * jdn + 183187720, 146097 ) * 3, 4 ) * 4 - 3908;
	const i = div( mod( j, 1461 ), 4 ) * 5 + 308;
	const gd = div( mod( i, 153 ), 5 ) + 1;
	const gm = mod( div( i, 153 ), 12 ) + 1;
	const gy = div( j, 1461 ) - 100100 + div( 8 - gm, 6 );
	return [ gy, gm, gd ];
}

export function toJalali( gy, gm, gd ) {
	const jdn = g2d( gy, gm, gd );
	let jy = d2g( jdn )[ 0 ] - 621;
	const r = jalCal( jy );
	let k = jdn - g2d( r.gy, 3, r.march );
	if ( k >= 0 ) {
		if ( k <= 185 ) {
			return [ jy, 1 + div( k, 31 ), mod( k, 31 ) + 1 ];
		}
		k -= 186;
	} else {
		jy -= 1;
		k += 179;
		if ( r.leap === 1 ) {
			k += 1;
		}
	}
	return [ jy, 7 + div( k, 30 ), mod( k, 30 ) + 1 ];
}

export function toGregorian( jy, jm, jd ) {
	const r = jalCal( jy );
	const jdn = g2d( r.gy, 3, r.march ) + ( jm - 1 ) * 31 - div( jm, 7 ) * ( jm - 7 ) + jd - 1;
	return d2g( jdn );
}

export function jalaliMonthLength( jy, jm ) {
	if ( jm <= 6 ) {
		return 31;
	}
	if ( jm <= 11 ) {
		return 30;
	}
	return jalCal( jy ).leap === 0 ? 30 : 29;
}

export const JALALI_MONTHS = [ (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_606f195ef445a95f148c"], (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_85d23ae9bcd2795e368f"], (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_26020bdf0fffdd9663a6"], (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_e666598ef2391956af8e"], (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_73461f2073e0f2048e8a"], (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_88eb449d9d5bff4ab7ac"], (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_8a4bc93ff1da06bc51b3"], (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_2171b57a2e38bd70194a"], (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_ca7ec525a9169d1b1d76"], (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_2ae9c04860c6ef216d4a"], (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_569bd7b0d50ad9a44d60"], (globalThis.bulk_product_editor_for_woocommerceLanguageData || {})["text_fd6af47420441695a2aa"] ];

const pad = ( n ) => String( n ).padStart( 2, '0' );

/**
 * "2026-03-21" -> "1405/01/01".
 *
 * @param {string} ymd Gregorian date.
 * @return {string} Jalali date.
 */
export function gToJ( ymd ) {
	const m = /^(\d{4})-(\d{2})-(\d{2})/.exec( ymd || '' );
	if ( ! m ) {
		return '';
	}
	const [ jy, jm, jd ] = toJalali( +m[ 1 ], +m[ 2 ], +m[ 3 ] );
	return `${ jy }/${ pad( jm ) }/${ pad( jd ) }`;
}

/**
 * "1405/01/01" -> "2026-03-21".
 *
 * @param {string} jdate Jalali date.
 * @return {string} Gregorian date.
 */
export function jToG( jdate ) {
	const m = /^(\d{4})[/-](\d{1,2})[/-](\d{1,2})/.exec( jdate || '' );
	if ( ! m ) {
		return '';
	}
	const [ gy, gm, gd ] = toGregorian( +m[ 1 ], +m[ 2 ], +m[ 3 ] );
	return `${ gy }-${ pad( gm ) }-${ pad( gd ) }`;
}
