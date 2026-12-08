import { useState, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { get } from '../api';
import { useSchema } from '../store';
import { useJalali, digits } from '../utils/format';
import { gToJ, jToG, toJalali, jalaliMonthLength, JALALI_MONTHS, toGregorian } from '../utils/jalali';
import { normalizeDigits, cleanNumber } from '../utils/digits';
import { TextInput } from './ui';

/**
 * Number input that accepts Persian digits and thousands separators.
 *
 * @param {Object} props Props.
 * @return {JSX.Element} Input.
 */
export function NumberInput( { value, onChange, placeholder, suffix, id, ...rest } ) {
	return (
		<div className="lbe-num-input">
			<TextInput id={ id } value={ value } inputMode="decimal" placeholder={ placeholder } onChange={ ( v ) => onChange( normalizeDigits( v ).replace( /[^\d.,\-]/g, '' ) ) } onBlur={ () => onChange( cleanNumber( value ) ) } { ...rest } />
			{ suffix && <span className="lbe-num-suffix">{ suffix }</span> }
		</div>
	);
}

/**
 * Date input in Jalali or Gregorian; value is always Gregorian "Y-m-d".
 *
 * @param {Object} props Props.
 * @return {JSX.Element} Date picker.
 */
export function DateInput( { value, onChange, id } ) {
	const jalali = useJalali();
	const [ open, setOpen ] = useState( false );
	const [ text, setText ] = useState( '' );
	const ref = useRef();
	useEffect( () => {
		setText( value ? ( jalali ? gToJ( value ) : value ) : '' );
	}, [ value, jalali ] );
	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		const close = ( e ) => ref.current && ! ref.current.contains( e.target ) && setOpen( false );
		document.addEventListener( 'mousedown', close );
		return () => document.removeEventListener( 'mousedown', close );
	}, [ open ] );
	const commit = ( t ) => {
		const n = normalizeDigits( t ).trim();
		if ( ! n ) {
			onChange( '' );
			return;
		}
		const g = jalali ? jToG( n ) : ( /^\d{4}-\d{2}-\d{2}$/.test( n ) ? n : '' );
		if ( g ) {
			onChange( g );
		}
	};
	const today = new Date();
	const base = value ? value.split( '-' ).map( Number ) : [ today.getFullYear(), today.getMonth() + 1, today.getDate() ];
	const [ cur, setCur ] = useState( null );
	const view = cur || ( jalali ? toJalali( base[ 0 ], base[ 1 ], base[ 2 ] ).slice( 0, 2 ) : [ base[ 0 ], base[ 1 ] ] );
	const days = jalali ? jalaliMonthLength( view[ 0 ], view[ 1 ] ) : new Date( view[ 0 ], view[ 1 ], 0 ).getDate();
	const monthName = jalali ? JALALI_MONTHS[ view[ 1 ] - 1 ] : new Date( view[ 0 ], view[ 1 ] - 1, 1 ).toLocaleString( undefined, { month: 'long' } );
	const move = ( d ) => {
		let [ y, m ] = view;
		m += d;
		if ( m < 1 ) {
			m = 12;
			y -= 1;
		} else if ( m > 12 ) {
			m = 1;
			y += 1;
		}
		setCur( [ y, m ] );
	};
	const pick = ( d ) => {
		const g = jalali ? toGregorian( view[ 0 ], view[ 1 ], d ) : [ view[ 0 ], view[ 1 ], d ];
		const ymd = `${ g[ 0 ] }-${ String( g[ 1 ] ).padStart( 2, '0' ) }-${ String( g[ 2 ] ).padStart( 2, '0' ) }`;
		onChange( ymd );
		setOpen( false );
	};
	return (
		<div className="lbe-date" ref={ ref }>
			<TextInput id={ id } value={ text } placeholder={ jalali ? '1405/01/01' : 'YYYY-MM-DD' } onChange={ setText } onBlur={ () => commit( text ) } onFocus={ () => setOpen( true ) } />
			{ open && (
				<div className="lbe-date-pop" role="dialog" aria-label={ __( 'Choose a date', 'lumo-bulk-product-editor-woocommerce' ) }>
					<div className="lbe-date-head">
						<button type="button" className="lbe-btn-icon" onClick={ () => move( -1 ) } aria-label={ __( 'Previous month', 'lumo-bulk-product-editor-woocommerce' ) }><span className="dashicons dashicons-arrow-left-alt2" /></button>
						<strong>{ monthName } { digits( view[ 0 ] ) }</strong>
						<button type="button" className="lbe-btn-icon" onClick={ () => move( 1 ) } aria-label={ __( 'Next month', 'lumo-bulk-product-editor-woocommerce' ) }><span className="dashicons dashicons-arrow-right-alt2" /></button>
					</div>
					<div className="lbe-date-grid">
						{ Array.from( { length: days }, ( _, i ) => i + 1 ).map( ( d ) => (
							<button type="button" key={ d } className="lbe-date-day" onClick={ () => pick( d ) }>{ digits( d ) }</button>
						) ) }
					</div>
					<button type="button" className="lbe-btn-ghost" onClick={ () => { onChange( '' ); setOpen( false ); } }>{ __( 'Clear date', 'lumo-bulk-product-editor-woocommerce' ) }</button>
				</div>
			) }
		</div>
	);
}

/**
 * Term chips with search; values are term ids (or new names when allowNew).
 *
 * @param {Object} props Props.
 * @return {JSX.Element} Term picker.
 */
export function TermPicker( { taxonomy, value, onChange, allowNew, browse = false, label, placeholder } ) {
	const schema = useSchema();
	const [ pickedNames, setPickedNames ] = useState( {} );
	const [ focused, setFocused ] = useState( false );
	const [ q, setQ ] = useState( '' );
	const [ found, setFound ] = useState( [] );
	const known = schema.taxonomies?.[ taxonomy ] || [];
	const list = Array.isArray( value ) ? value : [];
	useEffect( () => {
		if ( ! q ) {
			setFound( [] );
			return undefined;
		}
		const local = known.filter( ( t ) => t.name.toLowerCase().includes( q.toLowerCase() ) ).slice( 0, 20 );
		setFound( local );
		let active = true;
		const t = setTimeout( () => get( `terms?taxonomy=${ encodeURIComponent( taxonomy ) }&search=${ encodeURIComponent( q ) }` ).then( ( terms ) => { if ( active ) { setFound( terms ); schema.rememberTerms( taxonomy, terms ); } } ).catch( () => {} ), 250 );
		return () => { active = false; clearTimeout( t ); };
	}, [ q, taxonomy ] ); // eslint-disable-line react-hooks/exhaustive-deps
	useEffect( () => {
		schema.resolveTerms( taxonomy, list.filter( ( id ) => typeof id === 'number' ) );
	}, [ taxonomy, JSON.stringify( list ), schema.resolveTerms ] );
	const name = ( v ) => ( typeof v === 'number' ? known.find( ( t ) => t.id === v )?.name || found.find( ( t ) => t.id === v )?.name || pickedNames[ taxonomy + ':' + v ] || '#' + v : v );
	const suggestions = ( q ? found : known ).filter( ( t ) => ! list.includes( t.id ) );
	const add = ( v ) => {
		if ( ! list.includes( v ) ) {
			setPickedNames( ( names ) => ( { ...names, [ taxonomy + ':' + v ]: name( v ) } ) );
			onChange( [ ...list, v ] );
		}
		setQ( '' );
		setFocused( false );
	};
	return (
		<div className="lbe-terms" onFocus={ () => setFocused( true ) } onBlur={ ( e ) => { if ( ! e.currentTarget.contains( e.relatedTarget ) ) setFocused( false ); } }>
			<div className="lbe-chips">
				{ list.map( ( v ) => (
					<span key={ String( v ) } className="lbe-chip">
						{ typeof v === 'string' && <em className="lbe-chip-new">{ __( 'new', 'lumo-bulk-product-editor-woocommerce' ) }</em> }
						{ name( v ) }
						<button type="button" onClick={ () => onChange( list.filter( ( x ) => x !== v ) ) } aria-label={ __( 'Remove', 'lumo-bulk-product-editor-woocommerce' ) }>×</button>
					</span>
				) ) }
				<input className="lbe-chip-input" value={ q } aria-label={ label || __( 'Type to search...', 'lumo-bulk-product-editor-woocommerce' ) } placeholder={ placeholder || ( list.length ? '' : __( 'Type to search...', 'lumo-bulk-product-editor-woocommerce' ) ) } onClick={ () => setFocused( true ) } onChange={ ( e ) => { setQ( e.target.value ); setFocused( true ); } } onKeyDown={ ( e ) => {
					if ( e.key === 'Escape' ) setFocused( false );
					if ( e.key === 'Enter' ) {
						e.preventDefault();
						if ( suggestions[ 0 ] && ( q || browse ) ) {
							add( suggestions[ 0 ].id );
						} else if ( allowNew && q.trim() ) {
							add( q.trim() );
						}
					}
				} } />
			</div>
			{ ( browse ? focused : !! q ) && (
				<div className="lbe-chip-suggest">
					{ suggestions.map( ( t ) => (
						<button type="button" key={ t.id } onMouseDown={ ( e ) => e.preventDefault() } onClick={ () => add( t.id ) }>{ t.parent ? '· ' : '' }{ t.name } <span className="lbe-muted">({ digits( t.count ) })</span></button>
					) ) }
					{ ! suggestions.length && <p className="lbe-form-help">{ __( 'Nothing found', 'lumo-bulk-product-editor-woocommerce' ) }</p> }
					{ allowNew && q.trim() && ! found.some( ( t ) => t.name === q.trim() ) && (
						<button type="button" onMouseDown={ ( e ) => e.preventDefault() } onClick={ () => add( q.trim() ) }>{ __( 'Create', 'lumo-bulk-product-editor-woocommerce' ) } "{ q.trim() }"</button>
					) }
				</div>
			) }
		</div>
	);
}

/**
 * Product picker for linked products.
 *
 * @param {Object} props Props.
 * @return {JSX.Element} Product picker.
 */
export function ProductPicker( { value, onChange } ) {
	const [ q, setQ ] = useState( '' );
	const [ found, setFound ] = useState( [] );
	const [ names, setNames ] = useState( {} );
	const list = Array.isArray( value ) ? value : [];
	useEffect( () => {
		if ( list.length ) {
			get( `products/lookup?include=${ list.join( ',' ) }` ).then( ( r ) => setNames( Object.fromEntries( r.map( ( p ) => [ p.id, p.name ] ) ) ) ).catch( () => {} );
		}
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps
	useEffect( () => {
		if ( q.length < 2 ) {
			setFound( [] );
			return undefined;
		}
		const t = setTimeout( () => get( `products/lookup?search=${ encodeURIComponent( q ) }` ).then( setFound ).catch( () => {} ), 250 );
		return () => clearTimeout( t );
	}, [ q ] );
	return (
		<div className="lbe-terms">
			<div className="lbe-chips">
				{ list.map( ( id ) => (
					<span key={ id } className="lbe-chip">{ names[ id ] || '#' + id }<button type="button" onClick={ () => onChange( list.filter( ( x ) => x !== id ) ) } aria-label={ __( 'Remove', 'lumo-bulk-product-editor-woocommerce' ) }>×</button></span>
				) ) }
				<input className="lbe-chip-input" value={ q } placeholder={ __( 'Search products...', 'lumo-bulk-product-editor-woocommerce' ) } onChange={ ( e ) => setQ( e.target.value ) } />
			</div>
			{ found.length > 0 && (
				<div className="lbe-chip-suggest">
					{ found.map( ( p ) => (
						<button type="button" key={ p.id } onClick={ () => { setNames( { ...names, [ p.id ]: p.name } ); onChange( [ ...list.filter( ( x ) => x !== p.id ), p.id ] ); setQ( '' ); } }>{ p.name } <span className="lbe-muted">{ p.sku }</span></button>
					) ) }
				</div>
			) }
		</div>
	);
}

/**
 * Image chooser using the media library.
 *
 * @param {Object} props Props.
 * @return {JSX.Element} Image field.
 */
export function ImageInput( { value, onChange, multiple } ) {
	const open = () => {
		if ( ! window.wp?.media ) {
			return;
		}
		const frame = window.wp.media( { multiple: !! multiple, library: { type: 'image' } } );
		frame.on( 'select', () => {
			const sel = frame.state().get( 'selection' ).toJSON();
			onChange( multiple ? sel.map( ( a ) => a.id ) : sel[ 0 ]?.id || 0 );
		} );
		frame.open();
	};
	const count = multiple ? ( value || [] ).length : value ? 1 : 0;
	return (
		<div className="lbe-image-picker">
			<button type="button" className="lbe-btn-secondary" onClick={ open }><span className="dashicons dashicons-format-image" />{ multiple ? __( 'Choose images', 'lumo-bulk-product-editor-woocommerce' ) : __( 'Choose image', 'lumo-bulk-product-editor-woocommerce' ) }</button>
			{ count > 0 && <span className="lbe-muted">{ digits( count ) } { __( 'selected', 'lumo-bulk-product-editor-woocommerce' ) }</span> }
		</div>
	);
}
