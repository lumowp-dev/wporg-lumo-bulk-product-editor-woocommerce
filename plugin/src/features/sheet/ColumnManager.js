import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { get, post, errorText } from '../../api';
import { useSchema, toast } from '../../store';
import { Modal, Button, TextInput, Picker, Segmented } from '../../components/ui';
import { fieldOptions } from '../filter/FilterBuilder';

function MetaColumns( { onSaved } ) {
	const schema = useSchema();
	const [ keys, setKeys ] = useState( null );
	const [ list, setList ] = useState( schema.metaColumns || [] );
	const [ pick, setPick ] = useState( '' );
	const [ newKey, setNewKey ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	useEffect( () => {
		get( 'meta-keys' ).then( setKeys ).catch( () => setKeys( [] ) );
	}, [] );
	if ( ! schema.user?.isAdmin ) {
		return null;
	}
	const add = ( rawKey, clear ) => {
		const key = rawKey.trim();
		if ( ! /^[A-Za-z0-9_\-:.]{1,120}$/.test( key ) ) {
			toast( __( 'Enter a custom field key using 1 to 120 letters, numbers, underscores, hyphens, periods or colons, without brackets.', 'lumo-bulk-product-editor-woocommerce' ), 'error' );
			return;
		}
		if ( list.some( ( item ) => item.key === key ) ) {
			toast( __( 'This custom field has already been added.', 'lumo-bulk-product-editor-woocommerce' ), 'error' );
			return;
		}
		setList( [ ...list, { key, label: key, type: 'text' } ] );
		clear( '' );
	};
	const save = () => {
		setSaving( true );
		post( 'meta-columns', { columns: list } )
			.then( () => onSaved() )
			.then( () => toast( __( 'Custom columns saved.', 'lumo-bulk-product-editor-woocommerce' ), 'success' ) )
			.catch( ( e ) => toast( errorText( e ), 'error' ) )
			.finally( () => setSaving( false ) );
	};
	return (
		<div className="lbe-meta-cols">
			<span className="lbe-kicker">{ __( 'Add a custom field as a column', 'lumo-bulk-product-editor-woocommerce' ) }</span>
			<div className="lbe-inline">
				<Picker value={ pick } onChange={ setPick } placeholder={ __( 'Choose a custom field...', 'lumo-bulk-product-editor-woocommerce' ) } options={ ( keys || [] ).map( ( k ) => ( { value: k.key, label: k.key, desc: k.sample } ) ) } />
				<Button icon="dashicons-plus-alt2" disabled={ saving || ! pick } onClick={ () => add( pick, setPick ) }>{ __( 'Add', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
			</div>
			<label className="lbe-form-label" htmlFor="lbe-new-meta-key">{ __( 'New custom field key', 'lumo-bulk-product-editor-woocommerce' ) }</label>
			<div className="lbe-inline">
				<TextInput id="lbe-new-meta-key" value={ newKey } onChange={ setNewKey } placeholder="custom_field_key" dir="ltr" autoComplete="off" spellCheck={ false } maxLength={ 120 } disabled={ saving } onKeyDown={ ( event ) => { if ( event.key === 'Enter' ) { event.preventDefault(); add( newKey, setNewKey ); } } } />
				<Button icon="dashicons-plus-alt2" disabled={ saving || ! newKey.trim() } onClick={ () => add( newKey, setNewKey ) }>{ __( 'Add field', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
			</div>
			<p className="lbe-form-help">{ __( 'Enter the exact meta key without brackets. This stores product data without adding a visible product attribute.', 'lumo-bulk-product-editor-woocommerce' ) }</p>
			{ list.map( ( m, i ) => (
				<div key={ m.key } className="lbe-inline lbe-meta-row">
					<code>{ m.key }</code>
					<TextInput value={ m.label } disabled={ saving } onChange={ ( label ) => setList( list.map( ( x, j ) => ( j === i ? { ...x, label } : x ) ) ) } />
					<Segmented small value={ m.type } onChange={ ( type ) => { if ( ! saving ) setList( list.map( ( x, j ) => ( j === i ? { ...x, type } : x ) ) ); } } options={ [ { value: 'text', label: __( 'Text', 'lumo-bulk-product-editor-woocommerce' ) }, { value: 'number', label: __( 'Number', 'lumo-bulk-product-editor-woocommerce' ) }, { value: 'price', label: __( 'Price', 'lumo-bulk-product-editor-woocommerce' ) }, { value: 'bool', label: __( 'Yes/No', 'lumo-bulk-product-editor-woocommerce' ) } ] } />
					<button type="button" className="lbe-btn-icon lbe-danger" disabled={ saving } onClick={ () => setList( list.filter( ( x, j ) => j !== i ) ) } aria-label={ __( 'Remove', 'lumo-bulk-product-editor-woocommerce' ) }><span className="dashicons dashicons-trash" /></button>
				</div>
			) ) }
			<Button disabled={ saving } onClick={ save }>{ __( 'Save custom columns', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
		</div>
	);
}

/**
 * Show, hide, reorder and freeze columns; save profiles.
 *
 * @param {Object} props Props.
 * @return {JSX.Element} Modal.
 */
export default function ColumnManager( { visible, frozen, onChange, onClose, profiles, onSaveProfile, onLoadProfile } ) {
	const schema = useSchema();
	const [ list, setList ] = useState( visible );
	const [ freeze, setFreeze ] = useState( frozen );
	const [ name, setName ] = useState( '' );
	const options = fieldOptions( schema, ( c ) => ! list.includes( c.key ) );
	const moveItem = ( i, d ) => {
		const j = i + d;
		if ( j < 0 || j >= list.length ) {
			return;
		}
		const next = [ ...list ];
		[ next[ i ], next[ j ] ] = [ next[ j ], next[ i ] ];
		setList( next );
	};
	return (
		<Modal title={ __( 'Columns', 'lumo-bulk-product-editor-woocommerce' ) } onClose={ onClose } footer={
			<>
				<Button onClick={ onClose }>{ __( 'Cancel', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
				<Button variant="primary" onClick={ () => { onChange( list, freeze ); onClose(); } }>{ __( 'Apply', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
			</>
		}>
			<div className="lbe-colman">
				<div className="lbe-inline">
					<Picker value="" onChange={ ( k ) => setList( [ ...list, k ] ) } options={ options } placeholder={ __( 'Add a column...', 'lumo-bulk-product-editor-woocommerce' ) } />
				</div>
				<ol className="lbe-colman-list">
					{ list.map( ( k, i ) => (
						<li key={ k } className={ i < freeze ? 'is-frozen' : '' }>
							<span className="lbe-colman-name">{ schema.cols[ k ]?.label || k }</span>
							<button type="button" className="lbe-btn-icon" onClick={ () => moveItem( i, -1 ) } aria-label={ __( 'Move up', 'lumo-bulk-product-editor-woocommerce' ) }><span className="dashicons dashicons-arrow-up-alt2" /></button>
							<button type="button" className="lbe-btn-icon" onClick={ () => moveItem( i, 1 ) } aria-label={ __( 'Move down', 'lumo-bulk-product-editor-woocommerce' ) }><span className="dashicons dashicons-arrow-down-alt2" /></button>
							<button type="button" className="lbe-btn-icon lbe-danger" onClick={ () => setList( list.filter( ( x ) => x !== k ) ) } aria-label={ __( 'Hide column', 'lumo-bulk-product-editor-woocommerce' ) }><span className="dashicons dashicons-hidden" /></button>
						</li>
					) ) }
				</ol>
				<div className="lbe-inline">
					<span className="lbe-form-label">{ __( 'Keep visible while scrolling sideways', 'lumo-bulk-product-editor-woocommerce' ) }</span>
					<Segmented small value={ String( freeze ) } onChange={ ( v ) => setFreeze( Number( v ) ) } options={ [ 0, 1, 2, 3, 4 ].map( ( n ) => ( { value: String( n ), label: n === 0 ? __( 'None', 'lumo-bulk-product-editor-woocommerce' ) : String( n ) } ) ) } />
				</div>
				<div className="lbe-colman-profiles">
					<span className="lbe-kicker">{ __( 'Saved column sets', 'lumo-bulk-product-editor-woocommerce' ) }</span>
					<div className="lbe-pill-filter">
						{ profiles.map( ( p ) => <button type="button" key={ p.id } className="lbe-pill-link" onClick={ () => { onLoadProfile( p ); onClose(); } }>{ p.name }</button> ) }
					</div>
					<div className="lbe-inline">
						<TextInput value={ name } onChange={ setName } placeholder={ __( 'Name this column set', 'lumo-bulk-product-editor-woocommerce' ) } />
						<Button disabled={ ! name } onClick={ () => { onSaveProfile( name, list, freeze ); setName( '' ); } }>{ __( 'Save set', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
					</div>
				</div>
				<MetaColumns onSaved={ schema.reload } />
			</div>
		</Modal>
	);
}
