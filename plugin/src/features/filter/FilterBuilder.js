import { categoryState, setCategories } from './categoryFilter';
import { __ } from '@wordpress/i18n';
import { useSchema } from '../../store';
import { Picker, Segmented, Pills, TextInput, Button, Switch } from '../../components/ui';
import { NumberInput, DateInput, TermPicker } from '../../components/inputs';

const GROUP_LABELS = () => ( {
	general: __( 'General', 'lumo-bulk-product-editor-woocommerce' ),
	price: __( 'Price', 'lumo-bulk-product-editor-woocommerce' ),
	stock: __( 'Stock', 'lumo-bulk-product-editor-woocommerce' ),
	shipping: __( 'Shipping and tax', 'lumo-bulk-product-editor-woocommerce' ),
	terms: __( 'Categories and tags', 'lumo-bulk-product-editor-woocommerce' ),
	attributes: __( 'Attributes', 'lumo-bulk-product-editor-woocommerce' ),
	content: __( 'Content', 'lumo-bulk-product-editor-woocommerce' ),
	images: __( 'Images', 'lumo-bulk-product-editor-woocommerce' ),
	linked: __( 'Linked products', 'lumo-bulk-product-editor-woocommerce' ),
	downloads: __( 'Downloads', 'lumo-bulk-product-editor-woocommerce' ),
	seo: __( 'SEO', 'lumo-bulk-product-editor-woocommerce' ),
	custom: __( 'Custom fields', 'lumo-bulk-product-editor-woocommerce' ),
	other: __( 'Other', 'lumo-bulk-product-editor-woocommerce' ),
} );

export const OPERATOR_LABELS = () => ( {
	contains: __( 'contains', 'lumo-bulk-product-editor-woocommerce' ),
	not_contains: __( 'does not contain', 'lumo-bulk-product-editor-woocommerce' ),
	equals: __( 'is exactly', 'lumo-bulk-product-editor-woocommerce' ),
	starts: __( 'starts with', 'lumo-bulk-product-editor-woocommerce' ),
	ends: __( 'ends with', 'lumo-bulk-product-editor-woocommerce' ),
	empty: __( 'is empty', 'lumo-bulk-product-editor-woocommerce' ),
	not_empty: __( 'is not empty', 'lumo-bulk-product-editor-woocommerce' ),
	eq: '=',
	ne: '≠',
	gt: '>',
	gte: '≥',
	lt: '<',
	lte: '≤',
	between: __( 'between', 'lumo-bulk-product-editor-woocommerce' ),
	in: __( 'is any of', 'lumo-bulk-product-editor-woocommerce' ),
	not_in: __( 'is none of', 'lumo-bulk-product-editor-woocommerce' ),
	all: __( 'has all of', 'lumo-bulk-product-editor-woocommerce' ),
	is: __( 'is', 'lumo-bulk-product-editor-woocommerce' ),
	before: __( 'before', 'lumo-bulk-product-editor-woocommerce' ),
	after: __( 'after', 'lumo-bulk-product-editor-woocommerce' ),
	last_days: __( 'in the last days', 'lumo-bulk-product-editor-woocommerce' ),
} );

const KIND = { text: 'text', html: 'text', price: 'number', number: 'number', int: 'number', terms: 'terms', enum: 'enum', bool: 'bool', date: 'date', image: 'image' };

export function fieldOptions( schema, filterFn ) {
	const groups = GROUP_LABELS();
	return schema.columns
		.filter( filterFn )
		.sort( ( a, b ) => ( a.group === b.group ? 0 : Object.keys( groups ).indexOf( a.group ) - Object.keys( groups ).indexOf( b.group ) ) )
		.map( ( c ) => ( { value: c.key, label: c.label, group: groups[ c.group ] || c.group, desc: c.help || '' } ) );
}

function ValueEditor( { col, rule, onChange } ) {
	const kind = KIND[ col.type ] || 'text';
	const set = ( v ) => onChange( { ...rule, value: v } );
	if ( [ 'empty', 'not_empty' ].includes( rule.op ) || kind === 'image' ) {
		return null;
	}
	if ( kind === 'number' ) {
		if ( rule.op === 'between' ) {
			const pair = Array.isArray( rule.value ) ? rule.value : [ '', '' ];
			return (
				<div className="lbe-inline">
					<NumberInput value={ pair[ 0 ] } onChange={ ( v ) => set( [ v, pair[ 1 ] ] ) } placeholder={ __( 'From', 'lumo-bulk-product-editor-woocommerce' ) } />
					<NumberInput value={ pair[ 1 ] } onChange={ ( v ) => set( [ pair[ 0 ], v ] ) } placeholder={ __( 'To', 'lumo-bulk-product-editor-woocommerce' ) } />
				</div>
			);
		}
		return <NumberInput value={ rule.value } onChange={ set } />;
	}
	if ( kind === 'terms' ) {
		return (
			<div className="lbe-stack">
				<TermPicker taxonomy={ col.taxonomy } value={ rule.value } onChange={ set } />
				{ col.taxonomy === 'product_cat' && <Switch checked={ rule.children } onChange={ ( v ) => onChange( { ...rule, children: v } ) } label={ __( 'Include subcategories', 'lumo-bulk-product-editor-woocommerce' ) } /> }
			</div>
		);
	}
	if ( kind === 'enum' ) {
		const items = Object.entries( col.options || {} ).map( ( [ value, label ] ) => ( { value, label } ) );
		return <Pills items={ items } value={ Array.isArray( rule.value ) ? rule.value : [] } onChange={ set } multiple />;
	}
	if ( kind === 'bool' ) {
		return <Segmented value={ rule.value === false || rule.value === 'no' ? 'no' : 'yes' } onChange={ set } options={ [ { value: 'yes', label: __( 'Yes', 'lumo-bulk-product-editor-woocommerce' ) }, { value: 'no', label: __( 'No', 'lumo-bulk-product-editor-woocommerce' ) } ] } />;
	}
	if ( kind === 'date' ) {
		if ( rule.op === 'last_days' ) {
			return <NumberInput value={ rule.value } onChange={ set } suffix={ __( 'days', 'lumo-bulk-product-editor-woocommerce' ) } />;
		}
		if ( rule.op === 'between' ) {
			const pair = Array.isArray( rule.value ) ? rule.value : [ '', '' ];
			return (
				<div className="lbe-inline">
					<DateInput value={ pair[ 0 ] } onChange={ ( v ) => set( [ v, pair[ 1 ] ] ) } />
					<DateInput value={ pair[ 1 ] } onChange={ ( v ) => set( [ pair[ 0 ], v ] ) } />
				</div>
			);
		}
		return <DateInput value={ rule.value } onChange={ set } />;
	}
	return <TextInput value={ rule.value } onChange={ set } />;
}

function RuleRow( { rule, onChange, onRemove } ) {
	const schema = useSchema();
	const col = schema.cols[ rule.field ];
	const labels = OPERATOR_LABELS();
	const kind = col ? KIND[ col.type ] || 'text' : 'text';
	const ops = schema.operators[ kind ] || [];
	const presetItems = Object.entries( schema.presets ).map( ( [ value, p ] ) => ( { value, label: p.label, desc: p.help } ) );
	return (
		<div className="lbe-rule">
			<Picker
				label={ __( 'Field', 'lumo-bulk-product-editor-woocommerce' ) }
				value={ rule.field }
				options={ [ { value: '_problem', label: __( 'Find a problem', 'lumo-bulk-product-editor-woocommerce' ), group: __( 'Quick', 'lumo-bulk-product-editor-woocommerce' ) }, ...fieldOptions( schema, ( c ) => c.filterable ) ] }
				onChange={ ( field ) => {
					const c = schema.cols[ field ];
					const k = field === '_problem' ? 'preset' : KIND[ c?.type ] || 'text';
					onChange( { field, op: ( schema.operators[ k ] || [ 'is' ] )[ 0 ], value: k === 'terms' || k === 'enum' ? [] : '' } );
				} }
			/>
			{ rule.field === '_problem' ? (
				<Picker label={ __( 'Problem', 'lumo-bulk-product-editor-woocommerce' ) } value={ rule.value } options={ presetItems } onChange={ ( v ) => onChange( { ...rule, op: 'is', value: v } ) } />
			) : (
				<>
					<Picker label={ __( 'Condition', 'lumo-bulk-product-editor-woocommerce' ) } searchable={ false } value={ rule.op } options={ ops.map( ( o ) => ( { value: o, label: labels[ o ] || o } ) ) } onChange={ ( op ) => onChange( { ...rule, op } ) } />
					<div className="lbe-rule-value">{ col && <ValueEditor col={ col } rule={ rule } onChange={ onChange } /> }</div>
				</>
			) }
			<button type="button" className="lbe-btn-icon lbe-danger" onClick={ onRemove } aria-label={ __( 'Remove condition', 'lumo-bulk-product-editor-woocommerce' ) }><span className="dashicons dashicons-trash" /></button>
		</div>
	);
}

function Group( { group, onChange, depth } ) {
	const rules = group.rules || [];
	const update = ( i, r ) => onChange( { ...group, rules: rules.map( ( x, j ) => ( j === i ? r : x ) ) } );
	const remove = ( i ) => onChange( { ...group, rules: rules.filter( ( x, j ) => j !== i ) } );
	return (
		<div className={ `lbe-group lbe-group-d${ depth }` }>
			{ rules.length > 1 && (
				<div className="lbe-group-match">
					<Segmented small value={ group.match || 'all' } onChange={ ( match ) => onChange( { ...group, match } ) } options={ [ { value: 'all', label: __( 'Match all', 'lumo-bulk-product-editor-woocommerce' ) }, { value: 'any', label: __( 'Match any', 'lumo-bulk-product-editor-woocommerce' ) } ] } />
				</div>
			) }
			{ rules.map( ( r, i ) =>
				r.group ? (
					<div key={ i } className="lbe-subgroup">
						<Group group={ r.group } depth={ depth + 1 } onChange={ ( g ) => update( i, { group: g } ) } />
						<Button variant="ghost" icon="dashicons-trash" onClick={ () => remove( i ) }>{ __( 'Remove group', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
					</div>
				) : (
					<RuleRow key={ i } rule={ r } onChange={ ( nr ) => update( i, nr ) } onRemove={ () => remove( i ) } />
				)
			) }
			<div className="lbe-group-actions">
				<Button icon="dashicons-plus-alt2" onClick={ () => onChange( { ...group, rules: [ ...rules, { field: 'categories', op: 'in', value: [], children: true } ] } ) }>{ __( 'Add condition', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
				{ depth < 2 && <Button variant="ghost" icon="dashicons-networking" onClick={ () => onChange( { ...group, rules: [ ...rules, { group: { match: 'any', rules: [] } } ] } ) }>{ __( 'Add group', 'lumo-bulk-product-editor-woocommerce' ) }</Button> }
			</div>
		</div>
	);
}

/**
 * Filter builder.
 *
 * @param {Object}   props           Props.
 * @param {Object}   props.filter    Filter.
 * @param {Function} props.onChange  Change handler.
 * @param {boolean}  props.showScope Show "apply to" scope.
 * @return {JSX.Element} Builder.
 */
export default function FilterBuilder( { filter, onChange, showScope = true } ) {
	const schema = useSchema();
	const f = filter || {};
	const category = categoryState( f );
	const selected = category.rule?.value || [];
	const statusItems = [
		{ value: 'publish', label: __( 'Published', 'lumo-bulk-product-editor-woocommerce' ) },
		{ value: 'draft', label: __( 'Drafts', 'lumo-bulk-product-editor-woocommerce' ) },
		{ value: 'pending', label: __( 'Pending', 'lumo-bulk-product-editor-woocommerce' ) },
		{ value: 'private', label: __( 'Private', 'lumo-bulk-product-editor-woocommerce' ) },
	];
	const scopeItems = [
		{ value: 'both', label: __( 'Products and variations', 'lumo-bulk-product-editor-woocommerce' ) },
		{ value: 'parents', label: __( 'Products only', 'lumo-bulk-product-editor-woocommerce' ) },
		{ value: 'variations', label: __( 'Variations only', 'lumo-bulk-product-editor-woocommerce' ) },
	];
	return (
		<div className="lbe-filter">
			<section className="lbe-category-select" aria-label={ __( 'Choose categories', 'lumo-bulk-product-editor-woocommerce' ) }>
				<strong className="lbe-form-label"><span className="dashicons dashicons-category" aria-hidden="true" />{ __( 'Choose categories', 'lumo-bulk-product-editor-woocommerce' ) }</strong>
				{ category.supported ? <>
					<p className="lbe-form-help">{ __( 'Choose one or more categories to narrow down the products.', 'lumo-bulk-product-editor-woocommerce' ) }</p>
					<TermPicker taxonomy="product_cat" value={ selected } browse label={ __( 'Choose categories', 'lumo-bulk-product-editor-woocommerce' ) } placeholder={ __( 'Click to choose or search categories', 'lumo-bulk-product-editor-woocommerce' ) } onChange={ ( value ) => onChange( setCategories( f, value, category.rule ? !! category.rule.children : true ) ) } />
					{ selected.length > 0 ? <>
						<p className="lbe-form-help">{ __( 'Products in any selected category are included.', 'lumo-bulk-product-editor-woocommerce' ) }</p>
						<Switch checked={ !! category.rule?.children } onChange={ ( children ) => onChange( setCategories( f, selected, children ) ) } label={ __( 'Include subcategories', 'lumo-bulk-product-editor-woocommerce' ) } />
					</> : <p className="lbe-selection-note">{ __( 'No category selected: all categories are included.', 'lumo-bulk-product-editor-woocommerce' ) }</p> }
				</> : <p className="lbe-form-help">{ __( 'This selection uses advanced category rules. Edit them in More filters below.', 'lumo-bulk-product-editor-woocommerce' ) }</p> }
			</section>
			<div className="lbe-filter-top">
				<label className="lbe-filter-search-label"><span className="lbe-form-label">{ __( 'Search within these products', 'lumo-bulk-product-editor-woocommerce' ) }</span>
					<TextInput className="lbe-search" value={ f.search || '' } onChange={ ( search ) => onChange( { ...f, search } ) } placeholder={ __( 'Product name, SKU, ID or barcode', 'lumo-bulk-product-editor-woocommerce' ) } />
				</label>
			</div>
			<details className="lbe-filter-details" open={ category.advanced || ! category.supported || undefined }>
				<summary>{ __( 'More filters', 'lumo-bulk-product-editor-woocommerce' ) }{ category.advanced && <span className="lbe-filter-active">{ __( 'Active', 'lumo-bulk-product-editor-woocommerce' ) }</span> }</summary>
				<div className="lbe-filter-details-body">
				<p className="lbe-form-help">{ __( 'Filter by price, stock, tags or other conditions.', 'lumo-bulk-product-editor-woocommerce' ) }</p>
				<Group group={ { match: f.match || 'all', rules: f.rules || [] } } depth={ 0 } onChange={ ( g ) => onChange( { ...f, match: g.match, rules: g.rules } ) } />
			<div className="lbe-filter-presets">
				<span className="lbe-kicker">{ __( 'Find product problems', 'lumo-bulk-product-editor-woocommerce' ) }</span>
				<div className="lbe-pill-filter">
					{ Object.entries( schema.presets ).slice( 0, 6 ).map( ( [ id, p ] ) => {
						const on = ( f.rules || [] ).some( ( r ) => r.field === '_problem' && r.value === id );
						return (
							<button type="button" key={ id } className={ `lbe-pill-link${ on ? ' active' : '' }` } title={ p.help } onClick={ () => onChange( { ...f, rules: on ? f.rules.filter( ( r ) => ! ( r.field === '_problem' && r.value === id ) ) : [ ...( f.rules || [] ), { field: '_problem', op: 'is', value: id } ] } ) }>
								{ p.label }
							</button>
						);
					} ) }
				</div>
			</div>
				</div>
			</details>
			{ showScope && (
				<details className="lbe-filter-details">
					<summary>{ __( 'Product type and status', 'lumo-bulk-product-editor-woocommerce' ) }<span className="lbe-filter-scope-summary">{ scopeItems.find( ( item ) => item.value === ( f.scope || 'both' ) )?.label } · { statusItems.filter( ( item ) => ( f.statuses || statusItems.map( ( s ) => s.value ) ).includes( item.value ) ).map( ( item ) => item.label ).join( ' / ' ) || __( 'No statuses selected', 'lumo-bulk-product-editor-woocommerce' ) }</span></summary>
				<div className="lbe-filter-details-body lbe-filter-scope">
					<span className="lbe-kicker">{ __( 'Apply to', 'lumo-bulk-product-editor-woocommerce' ) }</span>
					<Segmented value={ f.scope || 'both' } onChange={ ( scope ) => onChange( { ...f, scope } ) } options={ [
						{ value: 'both', label: __( 'Products and variations', 'lumo-bulk-product-editor-woocommerce' ) },
						{ value: 'parents', label: __( 'Products only', 'lumo-bulk-product-editor-woocommerce' ) },
						{ value: 'variations', label: __( 'Variations only', 'lumo-bulk-product-editor-woocommerce' ) },
					] } />
					<Pills multiple value={ f.statuses || [ 'publish', 'draft', 'pending', 'private' ] } onChange={ ( statuses ) => onChange( { ...f, statuses } ) } items={ [
						{ value: 'publish', label: __( 'Published', 'lumo-bulk-product-editor-woocommerce' ) },
						{ value: 'draft', label: __( 'Drafts', 'lumo-bulk-product-editor-woocommerce' ) },
						{ value: 'pending', label: __( 'Pending', 'lumo-bulk-product-editor-woocommerce' ) },
						{ value: 'private', label: __( 'Private', 'lumo-bulk-product-editor-woocommerce' ) },
					] } />
				</div>
				</details>
			) }
		</div>
	);
}
