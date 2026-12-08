import { config } from '../api';
import { toPersianDigits } from './digits';
import { gToJ } from './jalali';

const settings = () => config().settings?.general || {};

export const usePersian = () => settings().digits === 'persian';
export const useJalali = () => settings().date_calendar === 'jalali';

/**
 * Digits in the chosen style.
 *
 * @param {string|number} v Value.
 * @return {string} Display text.
 */
export function digits( v ) {
	const s = String( v ?? '' );
	return usePersian() ? toPersianDigits( s ) : s;
}

/**
 * Group thousands.
 *
 * @param {string|number} v        Value.
 * @param {number}        decimals Decimals to keep (max).
 * @return {string} Grouped number.
 */
export function group( v, decimals = 6 ) {
	if ( v === '' || v === null || v === undefined || isNaN( Number( v ) ) ) {
		return String( v ?? '' );
	}
	const n = Number( v );
	const parts = n.toFixed( Math.min( decimals, 6 ) ).split( '.' );
	// Trim fractional padding only; integer trailing zeros are part of the price.
	if ( parts.length > 1 ) {
		parts[ 1 ] = parts[ 1 ].replace( /0+$/, '' );
		if ( parts[ 1 ] === '' ) {
			parts.pop();
		}
	}
	const sep = config().currency?.thousand || ',';
	parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, sep === '' ? ',' : sep );
	return parts.join( config().currency?.decimal || '.' );
}

/**
 * Number for display.
 *
 * @param {string|number} v Value.
 * @return {string} Display.
 */
export function num( v ) {
	return digits( group( v ) );
}

/**
 * Price with currency label.
 *
 * @param {string|number} v Value.
 * @return {string} Display.
 */
export function money( v ) {
	if ( v === '' || v === null || v === undefined ) {
		return '';
	}
	const c = config().currency || {};
	const text = digits( group( v, c.decimals ?? 2 ) );
	const sym = c.symbol || '';
	return /right/.test( c.position || '' ) ? `${ text } ${ sym }`.trim() : `${ sym } ${ text }`.trim();
}

/**
 * Date for display in the chosen calendar.
 *
 * @param {string} ymd "Y-m-d" or "Y-m-d H:i".
 * @return {string} Display.
 */
export function date( ymd ) {
	if ( ! ymd ) {
		return '';
	}
	const time = ymd.length > 10 ? ymd.slice( 11, 16 ) : '';
	const d = useJalali() ? gToJ( ymd ) : ymd.slice( 0, 10 );
	return digits( time ? `${ d } ${ time }` : d );
}

/**
 * GMT "Y-m-d H:i:s" to local display.
 *
 * @param {string} gmt GMT datetime.
 * @return {string} Display.
 */
export function gmtDate( gmt ) {
	if ( ! gmt ) {
		return '';
	}
	const dt = new Date( gmt.replace( ' ', 'T' ) + 'Z' );
	if ( isNaN( dt.getTime() ) ) {
		return gmt;
	}
	const p = ( n ) => String( n ).padStart( 2, '0' );
	return date( `${ dt.getFullYear() }-${ p( dt.getMonth() + 1 ) }-${ p( dt.getDate() ) } ${ p( dt.getHours() ) }:${ p( dt.getMinutes() ) }` );
}
