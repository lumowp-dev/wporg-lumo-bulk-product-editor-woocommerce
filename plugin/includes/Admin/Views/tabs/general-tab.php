<?php
/**
 * General settings tab.
 *
 * @package LumoBulkEditorLite
 */

use LumoBulkEditorLite\Admin\Views\Fields;
use LumoBulkEditorLite\Core\Settings;

defined( 'ABSPATH' ) || exit;

$lumobulk_s = Settings::all()['general'];
?>
<form class="lbe-settings-form" data-group="general">
	<?php Fields::section_open( 'dashicons-editor-table', __( 'Spreadsheet', 'lumo-bulk-product-editor-woocommerce' ), __( 'How the product grid loads and looks.', 'lumo-bulk-product-editor-woocommerce' ) ); ?>
		<?php
		Fields::number( 'general[rows_per_page]', __( 'Rows per page', 'lumo-bulk-product-editor-woocommerce' ), (int) $lumobulk_s['rows_per_page'], __( 'Between 50 and 1,000. The grid only draws the rows on screen, so large pages stay smooth.', 'lumo-bulk-product-editor-woocommerce' ), 50, 1000 );
		Fields::segmented(
			'general[density]',
			array(
				'comfortable' => __( 'Comfortable', 'lumo-bulk-product-editor-woocommerce' ),
				'compact'     => __( 'Compact', 'lumo-bulk-product-editor-woocommerce' ),
			),
			(string) $lumobulk_s['density'],
			__( 'Row height', 'lumo-bulk-product-editor-woocommerce' ),
			__( 'Compact shows more products on screen.', 'lumo-bulk-product-editor-woocommerce' )
		);
		Fields::switch_field( 'general[include_drafts]', __( 'Include drafts and private products', 'lumo-bulk-product-editor-woocommerce' ), __( 'Show and edit products that are not published yet.', 'lumo-bulk-product-editor-woocommerce' ), (bool) $lumobulk_s['include_drafts'] );
		Fields::switch_field( 'general[show_tour]', __( 'Show the welcome tour', 'lumo-bulk-product-editor-woocommerce' ), __( 'A short four-step guide the first time someone opens the editor.', 'lumo-bulk-product-editor-woocommerce' ), (bool) $lumobulk_s['show_tour'] );
		?>
	<?php Fields::section_close(); ?>

	<?php Fields::section_open( 'dashicons-translation', __( 'Dates and numbers', 'lumo-bulk-product-editor-woocommerce' ), __( 'How dates and digits appear in the editor. Stored values are not affected.', 'lumo-bulk-product-editor-woocommerce' ) ); ?>
		<?php
		Fields::segmented(
			'general[date_calendar]',
			array(
				'gregorian' => __( 'Gregorian', 'lumo-bulk-product-editor-woocommerce' ),
				'jalali'    => __( 'Jalali (Persian)', 'lumo-bulk-product-editor-woocommerce' ),
			),
			(string) $lumobulk_s['date_calendar'],
			__( 'Calendar', 'lumo-bulk-product-editor-woocommerce' ),
			__( 'Sale dates and filters use this calendar. Dates are always saved in the standard format.', 'lumo-bulk-product-editor-woocommerce' )
		);
		Fields::segmented(
			'general[digits]',
			array(
				'latin'   => __( 'Latin (123)', 'lumo-bulk-product-editor-woocommerce' ),
				'persian' => __( "Persian (123)", 'lumo-bulk-product-editor-woocommerce' ),
			),
			(string) $lumobulk_s['digits'],
			__( 'Digits', 'lumo-bulk-product-editor-woocommerce' ),
			__( 'You can type in either form. The editor converts Persian and Arabic digits automatically.', 'lumo-bulk-product-editor-woocommerce' )
		);
		?>
	<?php Fields::section_close(); ?>
</form>
