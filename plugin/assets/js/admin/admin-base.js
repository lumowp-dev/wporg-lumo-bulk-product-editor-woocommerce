/**
 * Lumo Bulk Editor. Admin base JS: toast, sticky action bar, nav rail collapse.
 */
( function () {
	'use strict';

	var toastTimer = null;

	function showToast( message, type, action ) {
		var toast = document.getElementById( 'lbe-toast' );
		if ( ! toast ) {
			return;
		}
		toast.className = 'lbe-toast';
		toast.textContent = message;
		if ( action && action.label && typeof action.onClick === 'function' ) {
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'lbe-toast-action';
			btn.textContent = action.label;
			btn.addEventListener( 'click', function () {
				toast.classList.remove( 'show' );
				action.onClick();
			} );
			toast.appendChild( btn );
		}
		if ( type ) {
			toast.classList.add( type );
		}
		void toast.offsetWidth;
		toast.classList.add( 'show' );
		clearTimeout( toastTimer );
		toastTimer = setTimeout( function () {
			toast.classList.remove( 'show' );
		}, action ? 30000 : 3200 );
	}

	function initStickyBar() {
		var wrap = document.querySelector( '.lbe-settings-wrap' );
		var sentinel = wrap && wrap.querySelector( '.lbe-header-sticky-sentinel' );
		var bar = wrap && wrap.querySelector( '.lbe-sticky-save-bar' );
		if ( ! wrap || ! sentinel || ! bar || typeof IntersectionObserver === 'undefined' ) {
			return;
		}
		var adminBarH = function () {
			return window.matchMedia( '(max-width: 782px)' ).matches ? 46 : 32;
		};
		var observer = null;
		var bind = function () {
			if ( observer ) {
				observer.disconnect();
			}
			observer = new IntersectionObserver(
				function ( entries ) {
					var visible = entries[ 0 ] && ! entries[ 0 ].isIntersecting;
					wrap.classList.toggle( 'lbe-sticky-save-visible', !! visible );
					bar.setAttribute( 'aria-hidden', visible ? 'false' : 'true' );
				},
				{ root: null, threshold: 0, rootMargin: '-' + adminBarH() + 'px 0px 0px 0px' }
			);
			observer.observe( sentinel );
		};
		bind();
		window.addEventListener( 'resize', bind, { passive: true } );
	}

	function initRailToggle() {
		var wrap = document.querySelector( '.lbe-settings-wrap' );
		var btn = wrap && wrap.querySelector( '.lbe-rail-toggle' );
		if ( ! btn ) {
			return;
		}
		var key = 'lbeRailCollapsed';
		var apply = function ( collapsed ) {
			wrap.classList.toggle( 'lbe-rail-collapsed', collapsed );
			btn.setAttribute( 'aria-pressed', collapsed ? 'true' : 'false' );
		};
		var stored = null;
		try {
			stored = window.localStorage.getItem( key );
		} catch ( e ) {}
		apply( stored === null ? wrap.classList.contains( 'lbe-is-sheet' ) : stored === '1' );
		btn.addEventListener( 'click', function () {
			var next = ! wrap.classList.contains( 'lbe-rail-collapsed' );
			apply( next );
			try {
				window.localStorage.setItem( key, next ? '1' : '0' );
			} catch ( e ) {}
			document.cookie = 'lumobulk_rail=' + ( next ? '1' : '0' ) + ';path=/;max-age=31536000;samesite=lax';
		} );
	}

	function api( path, options ) {
		var cfg = window.lumobulkAdmin || {};
		options = options || {};
		options.path = cfg.restNamespace + '/' + path;
		return window.wp.apiFetch( options );
	}

	if ( window.wp && window.wp.apiFetch && window.lumobulkAdmin ) {
		window.wp.apiFetch.use( window.wp.apiFetch.createNonceMiddleware( window.lumobulkAdmin.nonce ) );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initStickyBar();
		initRailToggle();
	} );

	window.lbeShowToast = showToast;
	window.lbeApi = api;
} )();
