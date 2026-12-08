import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { config } from '../../api';
import { useSchema } from '../../store';
import { Section, Empty } from '../../components/ui';
import Composer from '../composer/Composer';
import { defaultRoundingStep } from '../change/OpEditor';

const rounding = () => ( defaultRoundingStep() ? { step: defaultRoundingStep(), mode: 'up', ending: '' } : null );
const today = () => new Date().toISOString().slice( 0, 10 );

function tasks( schema ) {
	const seo = schema.columns.find( ( c ) => c.key.startsWith( 'seo_description_' ) );
	return [
		{
			id: 'prices',
			icon: 'chart-line',
			title: __( 'Raise or lower prices', 'lumo-bulk-product-editor-woocommerce' ),
			desc: __( 'By percent or amount, rounded to friendly numbers.', 'lumo-bulk-product-editor-woocommerce' ),
			init: { ops: [ { field: 'regular_price', op: 'increase_percent', value: '10', rounding: rounding() } ] },
		},
		{
			id: 'sale',
			icon: 'megaphone',
			title: __( 'Start a sale', 'lumo-bulk-product-editor-woocommerce' ),
			desc: __( 'Sale price as a discount off the regular price, with start and end dates.', 'lumo-bulk-product-editor-woocommerce' ),
			init: { ops: [ { field: 'sale_price', op: 'from_regular_minus_percent', value: '20', rounding: rounding() }, { field: 'sale_from', op: 'set', value: today() } ] },
		},
		{
			id: 'endsale',
			icon: 'dismiss',
			title: __( 'End all sales', 'lumo-bulk-product-editor-woocommerce' ),
			desc: __( 'Remove sale prices and dates, including on variations.', 'lumo-bulk-product-editor-woocommerce' ),
			init: { filter: { match: 'all', rules: [ { field: '_problem', op: 'is', value: 'on_sale' } ], scope: 'both' }, ops: [ { field: 'sale_price', op: 'clear_sale', value: '' } ] },
		},
		{
			id: 'stock',
			icon: 'archive',
			title: __( 'Update stock', 'lumo-bulk-product-editor-woocommerce' ),
			desc: __( 'Set or adjust quantities and stock status.', 'lumo-bulk-product-editor-woocommerce' ),
			init: { ops: [ { field: 'stock_quantity', op: 'set', value: '' } ] },
		},
		{
			id: 'categories',
			icon: 'category',
			title: __( 'Change categories', 'lumo-bulk-product-editor-woocommerce' ),
			desc: __( 'Add, remove or replace categories and tags.', 'lumo-bulk-product-editor-woocommerce' ),
			init: { ops: [ { field: 'categories', op: 'add', value: [] } ] },
		},
		{
			id: 'problems',
			icon: 'sos',
			title: __( 'Fix product problems', 'lumo-bulk-product-editor-woocommerce' ),
			desc: __( 'Find products with no price, no image, negative stock and more.', 'lumo-bulk-product-editor-woocommerce' ),
			init: { filter: { match: 'all', rules: [ { field: '_problem', op: 'is', value: 'no_price' } ], scope: 'both' }, ops: [ { field: 'regular_price', op: 'set', value: '' } ] },
		},
		seo && {
			id: 'seo',
			icon: 'search',
			title: __( 'Fill SEO descriptions', 'lumo-bulk-product-editor-woocommerce' ),
			desc: __( 'Write meta descriptions from a template for products that have none.', 'lumo-bulk-product-editor-woocommerce' ),
			init: { filter: { match: 'all', rules: [ { field: '_problem', op: 'is', value: 'missing_seo_meta' } ], scope: 'parents' }, ops: [ { field: seo.key, op: 'set', value: '{title}' } ] },
		},
		schema.features.import && {
			id: 'supplier',
			icon: 'upload',
			title: __( 'Update products from a file', 'lumo-bulk-product-editor-woocommerce' ),
			desc: __( 'Match CSV rows by SKU or ID and update product fields, with a dry run first.', 'lumo-bulk-product-editor-woocommerce' ),
			link: 'io',
		},
		{
			id: 'custom',
			icon: 'admin-generic',
			title: __( 'Something else', 'lumo-bulk-product-editor-woocommerce' ),
			desc: __( 'Start from a blank change and pick any field.', 'lumo-bulk-product-editor-woocommerce' ),
			init: { ops: [] },
		},
	].filter( Boolean );
}

/**
 * Quick Tasks view.
 *
 * @return {JSX.Element} View.
 */
export default function QuickTasks() {
	const schema = useSchema();
	const [ active, setActive ] = useState( null );
	const list = tasks( schema );
	if ( active ) {
		return <Composer key={ active.id } initial={ active.init } title={ active.title } desc={ active.desc } onBack={ () => setActive( null ) } />;
	}
	return (
		<>
			<Section icon="dashicons-lightbulb" title={ __( 'What would you like to do?', 'lumo-bulk-product-editor-woocommerce' ) } desc={ __( 'Pick a task. You will choose the products, see an example, and review everything before it is saved.', 'lumo-bulk-product-editor-woocommerce' ) }>
				<div className="lbe-task-grid">
					{ list.map( ( t ) => (
						<button
							type="button"
							key={ t.id }
							className="lbe-type-card lbe-task"
							onClick={ () => ( t.link ? ( window.location.href = `${ config().adminUrl }&view=${ t.link }` ) : setActive( t ) ) }
						>
							<span className="lbe-task-icon"><span className={ `dashicons dashicons-${ t.icon }` } aria-hidden="true" /></span>
							<span className="lbe-task-text">
								<strong>{ t.title }</strong>
								<span>{ t.desc }</span>
							</span>
							<span className="dashicons dashicons-arrow-right-alt2 lbe-task-go" aria-hidden="true" />
						</button>
					) ) }
				</div>
			</Section>
			{ ! list.length && <Empty title={ __( 'No tasks available', 'lumo-bulk-product-editor-woocommerce' ) } /> }
		</>
	);
}
