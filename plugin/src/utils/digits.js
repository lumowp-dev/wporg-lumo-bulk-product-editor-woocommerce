const FA = "\u06f0\u06f1\u06f2\u06f3\u06f4\u06f5\u06f6\u06f7\u06f8\u06f9";
const AR = "\u0660\u0661\u0662\u0663\u0664\u0665\u0666\u0667\u0668\u0669";

/**
 * Persian/Arabic digits and separators to Latin.
 *
 * @param {string} value Input.
 * @return {string} Normalized.
 */
export function normalizeDigits( value ) {
	return String( value ?? '' )
		.replace( /[\u06f0-\u06f9]/g, ( d ) => String( FA.indexOf( d ) ) )
		.replace( /[\u0660-\u0669]/g, ( d ) => String( AR.indexOf( d ) ) )
		.replace( /\u066b/g, '.' )
		.replace( /[\u066c\u060c]/g, ',' );
}

/**
 * Parse a user-typed number; returns null when not numeric.
 *
 * @param {string} value Input.
 * @return {number|null} Number.
 */
export function parseNumber( value ) {
	const s = normalizeDigits( value ).replace( /[,\s\u00a0\u202f]/g, '' ).trim();
	if ( s === '' || s === '-' || s === '.' || isNaN( Number( s ) ) ) {
		return null;
	}
	return Number( s );
}

/**
 * Clean numeric text for storage ("1,250,000" -> "1250000").
 *
 * @param {string} value Input.
 * @return {string} Clean string or ''.
 */
export function cleanNumber( value ) {
	const n = parseNumber( value );
	return n === null ? '' : String( n );
}

/**
 * Latin digits to Persian (display).
 *
 * @param {string} value Input.
 * @return {string} Persian digits.
 */
export function toPersianDigits( value ) {
	return String( value ?? '' ).replace( /\d/g, ( d ) => FA[ Number( d ) ] );
}
