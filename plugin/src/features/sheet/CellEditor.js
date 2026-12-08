import { createPortal, useState, useEffect, useLayoutEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSchema } from '../../store';
import { Button, Segmented } from '../../components/ui';
import { DateInput, TermPicker, ProductPicker, ImageInput } from '../../components/inputs';
import { normalizeDigits } from '../../utils/digits';

/**
 * Inline editor for text and number cells.
 *
 * @param {Object} props Props.
 * @return {JSX.Element} Input.
 */
export function InlineInput( { col, initial, onCommit, onCancel } ) {
	const [ v, setV ] = useState( initial ?? '' );
	const ref = useRef();
	useEffect( () => {
		ref.current?.focus();
		if ( ref.current && typeof initial === 'string' ) {
			const len = ref.current.value.length;
			ref.current.setSelectionRange( len, len );
		}
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps
	const numeric = [ 'price', 'number', 'int' ].includes( col.type );
	return (
		<input
			ref={ ref }
			className="lbe-cell-input"
			value={ v }
			inputMode={ numeric ? 'decimal' : undefined }
			onChange={ ( e ) => setV( numeric ? normalizeDigits( e.target.value ) : e.target.value ) }
			onKeyDown={ ( e ) => {
				if ( e.key === 'Enter' ) {
					e.preventDefault();
					onCommit( v, e.shiftKey ? 'up' : 'down' );
				} else if ( e.key === 'Tab' ) {
					e.preventDefault();
					onCommit( v, e.shiftKey ? 'left' : 'right' );
				} else if ( e.key === 'Escape' ) {
					e.preventDefault();
					onCancel();
				}
				e.stopPropagation();
			} }
			onBlur={ () => onCommit( v, null ) }
			aria-label={ col.label }
		/>
	);
}

/**
 * Popover editor for choice, list, date, image and long text cells.
 *
 * @param {Object} props Props.
 * @return {JSX.Element} Popover.
 */
export function PopoverEditor( { col, value, onCommit, onCancel, getAnchor } ) {
	const schema = useSchema();
	const [ v, setV ] = useState( value );
	const ref = useRef();
	const anchorRef = useRef( getAnchor );
	const cancelRef = useRef( onCancel );
	const [ position, setPosition ] = useState( null );
	anchorRef.current = getAnchor;
	cancelRef.current = onCancel;
	useLayoutEffect( () => {
		const popover = ref.current;
		const cell = anchorRef.current?.();
		if ( ! popover || ! cell ) { cancelRef.current(); return undefined; }
		const computed = window.getComputedStyle( cell );
		Array.from( computed ).filter( ( key ) => key.startsWith( '--lbe-' ) ).forEach( ( key ) => popover.style.setProperty( key, computed.getPropertyValue( key ) ) );
		[ 'fontFamily', 'fontSize', 'fontFeatureSettings', 'lineHeight', 'color' ].forEach( ( key ) => { popover.style[ key ] = computed[ key ]; } );
		popover.dir = computed.direction;
		let frame = 0;
		const place = () => {
			frame = 0;
			const anchor = anchorRef.current?.();
			if ( ! anchor?.isConnected ) { cancelRef.current(); return; }
			const rect = anchor.getBoundingClientRect();
			const grid = anchor.closest( '.lbe-grid-box' );
			const bounds = grid?.getBoundingClientRect();
			const viewport = window.visualViewport;
			const leftEdge = ( viewport?.offsetLeft || 0 ) + 8;
			const rightEdge = ( viewport?.offsetLeft || 0 ) + ( viewport?.width || document.documentElement.clientWidth ) - 8;
			const adminBottom = document.getElementById( 'wpadminbar' )?.getBoundingClientRect().bottom || 0;
			const topEdge = Math.max( ( viewport?.offsetTop || 0 ) + 8, adminBottom + 8 );
			const bottomEdge = ( viewport?.offsetTop || 0 ) + ( viewport?.height || window.innerHeight ) - 8;
			const headerBottom = grid?.querySelector( '.lbe-grid-head' )?.getBoundingClientRect().bottom || 0;
			if ( rect.bottom <= Math.max( bounds?.top || 0, headerBottom, topEdge ) || rect.top >= Math.min( bounds?.bottom || bottomEdge, bottomEdge ) || rect.right <= Math.max( bounds?.left || leftEdge, leftEdge ) || rect.left >= Math.min( bounds?.right || rightEdge, rightEdge ) ) { cancelRef.current(); return; }
			popover.style.maxHeight = Math.max( 40, bottomEdge - topEdge ) + 'px';
			const size = popover.getBoundingClientRect();
			const left = Math.max( leftEdge, Math.min( computed.direction === 'rtl' ? rect.right - size.width : rect.left, rightEdge - size.width ) );
			const below = rect.bottom + 4;
			const above = rect.top - size.height - 4;
			const top = Math.max( topEdge, Math.min( below + size.height <= bottomEdge ? below : above >= topEdge ? above : below, bottomEdge - size.height ) );
			setPosition( ( previous ) => previous?.left === left && previous?.top === top ? previous : { left, top } );
		};
		const schedule = () => { if ( ! frame ) frame = window.requestAnimationFrame( place ); };
		place();
		popover.querySelector( 'input, textarea, button' )?.focus( { preventScroll: true } );
		window.addEventListener( 'scroll', schedule, true );
		window.addEventListener( 'resize', schedule );
		window.visualViewport?.addEventListener( 'resize', schedule );
		window.visualViewport?.addEventListener( 'scroll', schedule );
		const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver( schedule ) : null;
		[ popover, cell, cell.closest( '.lbe-grid-box' ) ].filter( Boolean ).forEach( ( element ) => observer?.observe( element ) );
		return () => {
			window.cancelAnimationFrame( frame );
			window.removeEventListener( 'scroll', schedule, true );
			window.removeEventListener( 'resize', schedule );
			window.visualViewport?.removeEventListener( 'resize', schedule );
			window.visualViewport?.removeEventListener( 'scroll', schedule );
			observer?.disconnect();
		};
	}, [] );
	useEffect( () => {
		const close = ( e ) => ref.current && ! ref.current.contains( e.target ) && ! e.target.closest( '.media-modal' ) && onCancel();
		const esc = ( e ) => e.key === 'Escape' && onCancel();
		document.addEventListener( 'mousedown', close );
		document.addEventListener( 'keydown', esc );
		return () => {
			document.removeEventListener( 'mousedown', close );
			document.removeEventListener( 'keydown', esc );
		};
	}, [ onCancel ] );
	const style = { ...position, visibility: position ? 'visible' : 'hidden' };
	let body;
	switch ( col.type ) {
		case 'enum':
			body = (
				<div className="lbe-pop-list" role="listbox">
					{ Object.entries( col.options || {} ).map( ( [ k, label ] ) => (
						<button type="button" role="option" aria-selected={ String( v ) === k } key={ k } className={ String( v ) === k ? 'is-on' : '' } onClick={ () => onCommit( k ) }>{ label }</button>
					) ) }
				</div>
			);
			break;
		case 'bool':
			body = <Segmented value={ v ? 'yes' : 'no' } onChange={ ( x ) => onCommit( x === 'yes' ) } options={ [ { value: 'yes', label: __( 'Yes', 'lumo-bulk-product-editor-woocommerce' ) }, { value: 'no', label: __( 'No', 'lumo-bulk-product-editor-woocommerce' ) } ] } />;
			break;
		case 'terms':
			body = <TermPicker taxonomy={ col.taxonomy } value={ v } onChange={ setV } allowNew />;
			break;
		case 'date':
			body = <DateInput value={ v } onChange={ setV } />;
			break;
		case 'ids':
			body = col.key === 'gallery' ? <ImageInput multiple value={ v } onChange={ setV } /> : <ProductPicker value={ v } onChange={ setV } />;
			break;
		case 'image':
			body = <ImageInput value={ v } onChange={ ( id ) => onCommit( id ) } />;
			break;
		case 'html':
			body = <textarea className="lbe-form-input lbe-form-textarea" rows={ 8 } value={ v || '' } onChange={ ( e ) => setV( e.target.value ) } />;
			break;
		default:
			body = <textarea className="lbe-form-input lbe-form-textarea" rows={ 4 } value={ v || '' } onChange={ ( e ) => setV( e.target.value ) } />;
	}
	const needsSave = ! [ 'enum', 'bool', 'image' ].includes( col.type );
	void schema;
	return createPortal(
		<div className="lbe-pop" style={ style } ref={ ref } role="dialog" aria-label={ col.label }>
			<div className="lbe-pop-head">{ col.label }</div>
			{ body }
			{ needsSave && (
				<div className="lbe-pop-foot">
					<Button onClick={ onCancel }>{ __( 'Cancel', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
					<Button variant="primary" onClick={ () => onCommit( v ) }>{ __( 'Done', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
				</div>
			) }
		</div>, document.body
	);
}
