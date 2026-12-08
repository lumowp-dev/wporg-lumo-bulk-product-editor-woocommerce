<?php
/**
 * Safety settings tab.
 *
 * @package LumoBulkEditorLite
 */

use LumoBulkEditorLite\Admin\Views\Fields;
use LumoBulkEditorLite\Core\Settings;

defined( 'ABSPATH' ) || exit;

$lumobulk_s = Settings::all()['safety'];
?>
<form class="lbe-settings-form" data-group="safety">
	<?php Fields::section_open( 'dashicons-shield', __( 'Before a change runs', 'lumo-bulk-product-editor-woocommerce' ), __( 'Every change shows a preview with the exact number of products first. These options add extra care for large jobs.', 'lumo-bulk-product-editor-woocommerce' ) ); ?>
		<?php
		Fields::number( 'safety[confirm_threshold]', __( 'Ask to type the count above', 'lumo-bulk-product-editor-woocommerce' ), (int) $lumobulk_s['confirm_threshold'], __( 'For jobs larger than this many products, the Apply button unlocks only after typing the product count.', 'lumo-bulk-product-editor-woocommerce' ), 10, 100000 );
		Fields::segmented(
			'safety[sale_conflict]',
			array(
				'skip'       => __( 'Skip the product', 'lumo-bulk-product-editor-woocommerce' ),
				'clear_sale' => __( 'Remove the sale price', 'lumo-bulk-product-editor-woocommerce' ),
			),
			(string) $lumobulk_s['sale_conflict'],
			__( 'When a sale price would not be lower than the regular price', 'lumo-bulk-product-editor-woocommerce' ),
			__( 'WooCommerce needs sale prices below regular prices. Choose what happens when a change breaks that rule.', 'lumo-bulk-product-editor-woocommerce' )
		);
		?>
	<?php Fields::section_close(); ?>

	<?php Fields::section_open( 'dashicons-backup', __( 'History', 'lumo-bulk-product-editor-woocommerce' ), __( 'Change history powers undo. Older entries are removed automatically.', 'lumo-bulk-product-editor-woocommerce' ) ); ?>
		<?php
		Fields::number( 'safety[history_retention_days]', __( 'Keep history for (days)', 'lumo-bulk-product-editor-woocommerce' ), (int) $lumobulk_s['history_retention_days'], __( 'Changes older than this can no longer be undone.', 'lumo-bulk-product-editor-woocommerce' ), 7, 3650 );
		Fields::switch_field( 'safety[keep_data_on_uninstall]', __( 'Keep data when the plugin is deleted', 'lumo-bulk-product-editor-woocommerce' ), __( 'History, presets and settings stay in the database so you can reinstall later.', 'lumo-bulk-product-editor-woocommerce' ), (bool) $lumobulk_s['keep_data_on_uninstall'] );
		?>
	<?php Fields::section_close(); ?>
</form>
