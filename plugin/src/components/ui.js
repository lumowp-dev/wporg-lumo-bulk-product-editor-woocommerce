import { useState, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { num } from '../utils/format';

export function Section( { icon, title, desc, actions, children, className = '', flush = false } ) {
	return (
		<div className={ `lbe-section ${ className }` }>
			<div className="lbe-section-header lbe-section-header--row">
				{ icon && <span className={ `dashicons ${ icon }` } aria-hidden="true" /> }
				<div className="lbe-section-heading">
					<h2 className="lbe-section-title">{ title }</h2>
					{ desc && <p className="lbe-section-desc">{ desc }</p> }
				</div>
				{ actions && <div className="lbe-section-actions">{ actions }</div> }
			</div>
			<div className={ `lbe-section-content${ flush ? ' lbe-flush' : ' lbe-pad' }` }>{ children }</div>
		</div>
	);
}

export function Loading( { text } ) {
	return (
		<div className="lbe-loading-state" role="status">
			<span className="lbe-spinner" />
			<p>{ text || __( 'Loading...', 'lumo-bulk-product-editor-woocommerce' ) }</p>
		</div>
	);
}

export function Empty( { icon = 'dashicons-search', title, text, action } ) {
	return (
		<div className="lbe-empty-state lbe-empty-rich">
			<span className={ `dashicons ${ icon }` } aria-hidden="true" />
			<strong>{ title }</strong>
			{ text && <p>{ text }</p> }
			{ action }
		</div>
	);
}

export function Button( { variant = 'secondary', icon, children, className = '', ...rest } ) {
	const cls = { primary: 'lbe-btn lbe-btn-primary', secondary: 'lbe-btn-secondary', danger: 'lbe-btn lbe-btn-danger', save: 'lbe-btn-save', ghost: 'lbe-btn-ghost', icon: 'lbe-btn-icon' }[ variant ];
	return (
		<button type="button" className={ `${ cls } ${ className }` } { ...rest }>
			{ icon && <span className={ `dashicons ${ icon }` } aria-hidden="true" /> }
			{ children }
		</button>
	);
}

export function Switch( { checked, onChange, label, desc, disabled } ) {
	return (
		<label className="lbe-switch">
			<input type="checkbox" className="lbe-switch-input" checked={ !! checked } disabled={ disabled } onChange={ ( e ) => onChange( e.target.checked ) } />
			<span className="lbe-switch-slider" />
			{ ( label || desc ) && (
				<span className="lbe-switch-label">
					{ label && <strong>{ label }</strong> }
					{ desc && <span className="lbe-switch-desc">{ desc }</span> }
				</span>
			) }
		</label>
	);
}

export function Segmented( { value, onChange, options, small, label } ) {
	return (
		<div className={ `lbe-segmented${ small ? ' lbe-segmented-small' : '' }` } role="radiogroup" aria-label={ label }>
			{ options.map( ( o ) => (
				<label key={ o.value } title={ o.title || '' }>
					<input type="radio" checked={ value === o.value } onChange={ () => onChange( o.value ) } />
					<span>{ o.label }</span>
				</label>
			) ) }
		</div>
	);
}

export function Pills( { items, value, onChange, multiple } ) {
	const active = ( v ) => ( multiple ? ( value || [] ).includes( v ) : value === v );
	const toggle = ( v ) => {
		if ( ! multiple ) {
			onChange( v );
			return;
		}
		const list = value || [];
		onChange( list.includes( v ) ? list.filter( ( x ) => x !== v ) : [ ...list, v ] );
	};
	return (
		<div className="lbe-pills">
			{ items.map( ( i ) => (
				<label key={ i.value } className="lbe-pill">
					<input type={ multiple ? 'checkbox' : 'radio' } checked={ active( i.value ) } onChange={ () => toggle( i.value ) } />
					<span>{ i.label }</span>
				</label>
			) ) }
		</div>
	);
}

export function StatCards( { cards } ) {
	return (
		<div className="lbe-stat-cards">
			{ cards.map( ( c ) => (
				<div key={ c.label } className={ `lbe-stat-card lbe-stat-${ c.tone || 'blue' }` }>
					<div className="lbe-stat-card-header">
						<p className="lbe-stat-card-title">{ c.label }</p>
						<span className="lbe-stat-card-icon"><span className={ `dashicons dashicons-${ c.icon || 'chart-bar' }` } /></span>
					</div>
					<p className="lbe-stat-card-value">{ typeof c.value === 'number' ? num( c.value ) : c.value }</p>
					{ c.hint && <p className="lbe-stat-card-hint">{ c.hint }</p> }
				</div>
			) ) }
		</div>
	);
}

export function Alert( { type = 'info', children } ) {
	const icon = { info: 'info-outline', success: 'yes-alt', warning: 'warning', danger: 'dismiss' }[ type ];
	return (
		<div className={ `lbe-tip lbe-tip-${ type === 'danger' ? 'warning' : type } lbe-alert-${ type }` } role={ type === 'danger' ? 'alert' : undefined }>
			<span className={ `dashicons dashicons-${ icon }` } aria-hidden="true" />
			<span>{ children }</span>
		</div>
	);
}

export function Field( { label, help, children, htmlFor } ) {
	return (
		<div className="lbe-form-row lbe-field">
			{ label && <label className="lbe-form-label" htmlFor={ htmlFor }>{ label }</label> }
			{ children }
			{ help && <p className="lbe-form-help">{ help }</p> }
		</div>
	);
}

export function TextInput( { value, onChange, placeholder, id, type = 'text', inputMode, className = '', ...rest } ) {
	return (
		<input
			id={ id }
			type={ type }
			className={ `lbe-form-input ${ className }` }
			value={ value ?? '' }
			placeholder={ placeholder }
			inputMode={ inputMode }
			onChange={ ( e ) => onChange( e.target.value ) }
			{ ...rest }
		/>
	);
}

/**
 * Searchable dropdown in the variable-dropdown style (replaces native select).
 *
 * @param {Object} props Props: value, onChange, options [{value,label,desc,group,token}], placeholder, searchable.
 * @return {JSX.Element} Picker.
 */
export function Picker( { value, onChange, options, placeholder, searchable = true, disabled, label, className = '' } ) {
	const [ open, setOpen ] = useState( false );
	const [ q, setQ ] = useState( '' );
	const [ focus, setFocus ] = useState( 0 );
	const ref = useRef();
	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		const close = ( e ) => {
			if ( ref.current && ! ref.current.contains( e.target ) ) {
				setOpen( false );
			}
		};
		document.addEventListener( 'mousedown', close );
		return () => document.removeEventListener( 'mousedown', close );
	}, [ open ] );
	const list = options.filter( ( o ) => ! q || ( o.label + ' ' + ( o.desc || '' ) + ' ' + o.value ).toLowerCase().includes( q.toLowerCase() ) );
	const current = options.find( ( o ) => o.value === value );
	const choose = ( o ) => {
		if ( o.disabled ) {
			return;
		}
		onChange( o.value );
		setOpen( false );
		setQ( '' );
	};
	const onKey = ( e ) => {
		if ( e.key === 'ArrowDown' ) {
			e.preventDefault();
			setFocus( ( f ) => Math.min( list.length - 1, f + 1 ) );
		} else if ( e.key === 'ArrowUp' ) {
			e.preventDefault();
			setFocus( ( f ) => Math.max( 0, f - 1 ) );
		} else if ( e.key === 'Enter' && list[ focus ] ) {
			e.preventDefault();
			choose( list[ focus ] );
		} else if ( e.key === 'Escape' ) {
			setOpen( false );
		}
	};
	let lastGroup = null;
	return (
		<div className={ `lbe-picker ${ className }` } ref={ ref }>
			<button type="button" className="lbe-picker-trigger" aria-haspopup="listbox" aria-expanded={ open } aria-label={ label } disabled={ disabled } onClick={ () => setOpen( ! open ) }>
				<span className={ current ? '' : 'lbe-muted' }>{ current ? current.label : placeholder || __( 'Choose...', 'lumo-bulk-product-editor-woocommerce' ) }</span>
				<span className="dashicons dashicons-arrow-down-alt2" aria-hidden="true" />
			</button>
			{ open && (
				<div className="lbe-var-dropdown open lbe-picker-menu" role="listbox" onKeyDown={ onKey } tabIndex={ -1 }>
					{ searchable && (
						<div className="lbe-var-dropdown-search">
							{ /* eslint-disable-next-line jsx-a11y/no-autofocus */ }
							<input className="lbe-var-search" autoFocus value={ q } placeholder={ __( 'Search...', 'lumo-bulk-product-editor-woocommerce' ) } onChange={ ( e ) => { setQ( e.target.value ); setFocus( 0 ); } } onKeyDown={ onKey } />
						</div>
					) }
					<div className="lbe-var-dropdown-list">
						{ list.length === 0 && <p className="lbe-var-dropdown-empty">{ __( 'Nothing found', 'lumo-bulk-product-editor-woocommerce' ) }</p> }
						{ list.map( ( o, i ) => {
							const head = o.group && o.group !== lastGroup ? <p className="lbe-var-dropdown-label" key={ 'g' + o.group }>{ o.group }</p> : null;
							lastGroup = o.group;
							return [
								head,
								<button type="button" key={ o.value } role="option" aria-selected={ o.value === value } className={ `lbe-var-item${ i === focus ? ' focused' : '' }${ o.disabled ? ' is-disabled' : '' }` } onClick={ () => choose( o ) } onMouseEnter={ () => setFocus( i ) }>
									<span className="lbe-var-item-main"><span className="lbe-var-item-name">{ o.label }</span></span>
									{ o.token && <span className="lbe-var-item-token">{ o.token }</span> }
									{ o.desc && <span className="lbe-var-item-desc">{ o.desc }</span> }
								</button>,
							];
						} ) }
					</div>
				</div>
			) }
		</div>
	);
}

export function Modal( { title, onClose, children, footer, wide } ) {
	useEffect( () => {
		const esc = ( e ) => e.key === 'Escape' && onClose();
		document.addEventListener( 'keydown', esc );
		return () => document.removeEventListener( 'keydown', esc );
	}, [ onClose ] );
	return (
		<div className="lbe-modal-backdrop" role="presentation" onMouseDown={ ( e ) => e.target === e.currentTarget && onClose() }>
			<div className={ `lbe-modal${ wide ? ' lbe-modal--wide' : '' }` } role="dialog" aria-modal="true" aria-label={ title }>
				<div className="lbe-modal-head">
					<h2>{ title }</h2>
					<button type="button" className="lbe-btn-icon" onClick={ onClose } aria-label={ __( 'Close', 'lumo-bulk-product-editor-woocommerce' ) }><span className="dashicons dashicons-no-alt" /></button>
				</div>
				<div className="lbe-modal-body">{ children }</div>
				{ footer && <div className="lbe-modal-foot">{ footer }</div> }
			</div>
		</div>
	);
}

export function Progress( { value, label } ) {
	return (
		<div className="lbe-import-progress" role="progressbar" aria-valuenow={ value } aria-valuemin="0" aria-valuemax="100">
			<div className="lbe-import-bar"><span style={ { width: `${ Math.max( 0, Math.min( 100, value ) ) }%` } } /></div>
			{ label && <p className="lbe-import-status">{ label }</p> }
		</div>
	);
}