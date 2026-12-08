import apiFetch from '@wordpress/api-fetch';

const cfg = () => window.lumobulkAdmin || {};

/**
 * Call a plugin REST route.
 *
 * @param {string} path    Route without namespace.
 * @param {Object} options apiFetch options (method, data, body).
 * @return {Promise<any>} Response.
 */
export function api( path, options = {} ) {
	return apiFetch( {
		path: `${ cfg().restNamespace }/${ path }`,
		...options,
	} );
}

export const get = ( path ) => api( path );
export const post = ( path, data = {} ) => api( path, { method: 'POST', data } );
export const del = ( path ) => api( path, { method: 'DELETE' } );

/**
 * Upload a file with multipart form data.
 *
 * @param {string} path Route.
 * @param {File}   file File.
 * @return {Promise<any>} Response.
 */
export function upload( path, file ) {
	const body = new window.FormData();
	body.append( 'file', file );
	return api( path, { method: 'POST', body } );
}

/**
 * Human error text from an apiFetch error.
 *
 * @param {any} err Error.
 * @return {string} Message.
 */
export function errorText( err ) {
	if ( ! err ) {
		return '';
	}
	const fallback = ( cfg().strings && cfg().strings.error ) || 'Error';
	if ( err.code === 'internal_server_error' || err.code === 'invalid_json' ) {
		return ( cfg().strings && cfg().strings.serverError ) || fallback;
	}
	const text = String( err.message || '' ).replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).trim();
	return text || fallback;
}

export function config() {
	return cfg();
}

export function hasCap( cap ) {
	return ( cfg().user?.caps || [] ).includes( cap );
}

export function feature( id ) {
	return !! ( cfg().features || {} )[ id ];
}
