import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { post, config } from '../../api';
import { useStored } from '../../store';
import { Button } from '../../components/ui';
import { num } from '../../utils/format';

/**
 * Four-step welcome tour, shown once per browser (and remembered per user).
 *
 * @return {JSX.Element|null} Tour.
 */
export default function Tour() {
	const [ done, setDone ] = useStored( 'tour-done', false );
	const [ step, setStep ] = useState( 0 );
	const [ open, setOpen ] = useState( () => ! done && ! config().user?.tourDone && !! config().settings?.general?.show_tour );
	const steps = [
		{ icon: 'filter', title: __( 'Choose the products', 'lumo-bulk-product-editor-woocommerce' ), text: __( 'Pick a category, a price range, or a quick filter like "No image". You always see how many products are included.', 'lumo-bulk-product-editor-woocommerce' ) },
		{ icon: 'edit-large', title: __( 'Choose the change', 'lumo-bulk-product-editor-woocommerce' ), text: __( 'Raise prices by a percent, start a sale, update stock, and round prices to friendly numbers.', 'lumo-bulk-product-editor-woocommerce' ) },
		{ icon: 'visibility', title: __( 'Review before saving', 'lumo-bulk-product-editor-woocommerce' ), text: __( 'Every change shows before and after values first. Nothing is saved until you press Apply.', 'lumo-bulk-product-editor-woocommerce' ) },
		{ icon: 'undo', title: __( 'Undo any time', 'lumo-bulk-product-editor-woocommerce' ), text: __( 'Changes run in the background and are all kept in History, ready to undo with one click.', 'lumo-bulk-product-editor-woocommerce' ) },
	];
	const close = () => {
		setDone( true );
		setOpen( false );
		post( 'tour' ).catch( () => {} );
	};
	window.lbeOpenTour = () => {
		setStep( 0 );
		setOpen( true );
	};
	if ( ! open ) {
		return null;
	}
	const s = steps[ step ];
	return (
		<div className="lbe-modal-backdrop lbe-tour" role="presentation">
			<div className="lbe-modal lbe-tour-card" role="dialog" aria-modal="true" aria-label={ __( 'Welcome', 'lumo-bulk-product-editor-woocommerce' ) }>
				<div className="lbe-tour-icon"><span className={ `dashicons dashicons-${ s.icon }` } aria-hidden="true" /></div>
				<p className="lbe-cmp-kicker">{ sprintf( __( 'Step %1$s of %2$s', 'lumo-bulk-product-editor-woocommerce' ), num( step + 1 ), num( steps.length ) ) }</p>
				<h2>{ s.title }</h2>
				<p>{ s.text }</p>
				<div className="lbe-tour-dots" aria-hidden="true">{ steps.map( ( x, i ) => <span key={ i } className={ i === step ? 'is-on' : '' } /> ) }</div>
				<div className="lbe-modal-foot">
					<Button variant="ghost" onClick={ close }>{ __( 'Skip', 'lumo-bulk-product-editor-woocommerce' ) }</Button>
					{ step > 0 && <Button onClick={ () => setStep( step - 1 ) }>{ __( 'Back', 'lumo-bulk-product-editor-woocommerce' ) }</Button> }
					{ step < steps.length - 1 ? <Button variant="primary" onClick={ () => setStep( step + 1 ) }>{ __( 'Next', 'lumo-bulk-product-editor-woocommerce' ) }</Button> : <Button variant="save" onClick={ close }>{ __( 'Get started', 'lumo-bulk-product-editor-woocommerce' ) }</Button> }
				</div>
			</div>
		</div>
	);
}
