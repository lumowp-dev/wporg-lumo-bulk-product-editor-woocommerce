/**
 * Lumo Bulk Editor. Settings view: save and tools.
 */
( function () {
	'use strict';

	var cfg = window.lumobulkAdmin || {};
	var s = cfg.strings || {};

	function toast( msg, type ) {
		if ( window.lbeShowToast ) {
			window.lbeShowToast( msg, type );
		}
	}

	// Turns group[key][sub][] names into a nested object.
	function serialize( form ) {
		var out = {};
		var fd = new window.FormData( form );
		fd.forEach( function ( value, name ) {
			var parts = name.replace( /\]/g, '' ).split( '[' );
			var node = out;
			for ( var i = 0; i < parts.length; i++ ) {
				var key = parts[ i ];
				var last = i === parts.length - 1;
				if ( key === '' ) {
					continue;
				}
				var nextIsList = parts[ i + 1 ] === '';
				if ( last || ( nextIsList && i + 1 === parts.length - 1 ) ) {
					if ( nextIsList ) {
						node[ key ] = node[ key ] || [];
						if ( value !== '' ) {
							node[ key ].push( value );
						}
					} else {
						node[ key ] = value;
					}
					break;
				}
				node[ key ] = node[ key ] || {};
				node = node[ key ];
			}
		} );
		return out;
	}

	function save() {
		var form = document.querySelector( '.lbe-settings-form[data-group]' );
		if ( ! form || ! form.getAttribute( 'data-group' ) ) {
			return;
		}
		toast( s.saving || 'Saving...' );
		window.lbeApi( 'settings', { method: 'POST', data: { settings: serialize( form ) } } )
			.then( function () {
				toast( s.saved || 'Saved.', 'success' );
			} )
			.catch( function ( err ) {
				toast( ( err && err.message ) || s.error, 'error' );
			} );
	}

	function download( name, text ) {
		var blob = new window.Blob( [ text ], { type: 'application/json' } );
		var a = document.createElement( 'a' );
		a.href = window.URL.createObjectURL( blob );
		a.download = name;
		document.body.appendChild( a );
		a.click();
		a.remove();
	}

	document.addEventListener( 'click', function ( e ) {
		var el = e.target.closest( '#lbe-save-all-settings, .lbe-sticky-save-trigger' );
		if ( el ) {
			e.preventDefault();
			save();
			return;
		}
		var tool = e.target.closest( '.lbe-tool' );
		if ( tool ) {
			e.preventDefault();
			var name = tool.getAttribute( 'data-tool' );
			window.lbeApi( 'tools/' + name, { method: 'POST' } )
				.then( function ( r ) {
					if ( name === 'export_settings' && r.data ) {
						download( 'lumo-bulk-editor-settings.json', JSON.stringify( r.data, null, 2 ) );
					}
					toast( r.message || s.saved, 'success' );
				} )
				.catch( function ( err ) {
					toast( ( err && err.message ) || s.error, 'error' );
				} );
		}
	} );

	document.addEventListener( 'change', function ( e ) {
		if ( e.target && e.target.id === 'lbe-settings-file' && e.target.files[ 0 ] ) {
			var reader = new window.FileReader();
			reader.onload = function () {
				var data;
				try {
					data = JSON.parse( reader.result );
				} catch ( err ) {
					toast( s.error, 'error' );
					return;
				}
				window.lbeApi( 'tools/import_settings', { method: 'POST', data: { settings: data } } )
					.then( function ( r ) {
						toast( r.message, 'success' );
						window.setTimeout( function () {
							window.location.reload();
						}, 800 );
					} )
					.catch( function ( err ) {
						toast( ( err && err.message ) || s.error, 'error' );
					} );
			};
			reader.readAsText( e.target.files[ 0 ] );
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( ( e.ctrlKey || e.metaKey ) && e.key === 's' && document.querySelector( '.lbe-settings-form[data-group]' ) ) {
			e.preventDefault();
			save();
		}
	} );
} )();
