<?php
/**
 * Performance settings tab.
 *
 * @package LumoBulkEditorLite
 */

use LumoBulkEditorLite\Admin\Views\Fields;
use LumoBulkEditorLite\Core\Settings;

defined( 'ABSPATH' ) || exit;

$lumobulk_s = Settings::all()['performance'];
?>
<form class="lbe-settings-form" data-group="performance">
	<?php Fields::section_open( 'dashicons-performance', __( 'Background jobs', 'lumo-bulk-product-editor-woocommerce' ), __( 'Changes run in small batches in the background so your server never times out.', 'lumo-bulk-product-editor-woocommerce' ) ); ?>
		<?php
		Fields::number( 'performance[chunk_size]', __( 'Products per batch', 'lumo-bulk-product-editor-woocommerce' ), (int) $lumobulk_s['chunk_size'], __( 'Leave at 0 for automatic sizing. The editor grows or shrinks batches based on how fast your server responds.', 'lumo-bulk-product-editor-woocommerce' ), 0, 500 );
		Fields::number( 'performance[time_share]', __( 'Time budget per batch (%)', 'lumo-bulk-product-editor-woocommerce' ), (int) $lumobulk_s['time_share'], __( 'Share of the server time limit a batch may use before it hands over to the next one.', 'lumo-bulk-product-editor-woocommerce' ), 20, 90 );
		Fields::number( 'performance[memory_ratio]', __( 'Memory budget (%)', 'lumo-bulk-product-editor-woocommerce' ), (int) $lumobulk_s['memory_ratio'], __( 'A batch stops early when memory use reaches this share of the limit.', 'lumo-bulk-product-editor-woocommerce' ), 40, 90 );
		Fields::segmented(
			'performance[write_mode]',
			array(
				'crud' => __( 'Safe (recommended)', 'lumo-bulk-product-editor-woocommerce' ),
				'fast' => __( 'Fast for prices and stock', 'lumo-bulk-product-editor-woocommerce' ),
			),
			(string) $lumobulk_s['write_mode'],
			__( 'Save method', 'lumo-bulk-product-editor-woocommerce' ),
			__( 'Safe saves every product the standard WooCommerce way, so every other plugin sees the change. Fast writes prices and stock directly and then refreshes WooCommerce data, about ten times quicker.', 'lumo-bulk-product-editor-woocommerce' )
		);
		Fields::tip( 'info', __( 'Closing the browser tab does not stop a running job. You can come back later and watch its progress in the job panel.', 'lumo-bulk-product-editor-woocommerce' ) );
		?>
	<?php Fields::section_close(); ?>
</form>
