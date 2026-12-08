<?php
/**
 * Tools tab.
 *
 * @package LumoBulkEditorLite
 */

use LumoBulkEditorLite\Admin\Views\Fields;

defined( 'ABSPATH' ) || exit;

global $wpdb;
$lumobulk_counts = wp_count_posts( 'product' );
?>
<div class="lbe-settings-form lbe-tools" data-group="">
	<?php Fields::section_open( 'dashicons-admin-tools', __( 'Maintenance', 'lumo-bulk-product-editor-woocommerce' ), __( 'Quick fixes if something looks out of date.', 'lumo-bulk-product-editor-woocommerce' ) ); ?>
		<div class="lbe-form-row lbe-tools-row">
			<button type="button" class="lbe-btn-secondary lbe-tool" data-tool="rebuild_meta"><span class="dashicons dashicons-update"></span><?php esc_html_e( 'Find custom fields again', 'lumo-bulk-product-editor-woocommerce' ); ?></button>
			<button type="button" class="lbe-btn-secondary lbe-tool" data-tool="clear_cache"><span class="dashicons dashicons-trash"></span><?php esc_html_e( 'Clear editor cache', 'lumo-bulk-product-editor-woocommerce' ); ?></button>
			<button type="button" class="lbe-btn-secondary lbe-tool" data-tool="release_lock"><span class="dashicons dashicons-unlock"></span><?php esc_html_e( 'Release stuck job lock', 'lumo-bulk-product-editor-woocommerce' ); ?></button>
		</div>
	<?php Fields::section_close(); ?>

	<?php Fields::section_open( 'dashicons-migrate', __( 'Move settings', 'lumo-bulk-product-editor-woocommerce' ), __( 'Copy your settings to another site. Saved passwords and keys are not included.', 'lumo-bulk-product-editor-woocommerce' ) ); ?>
		<div class="lbe-form-row lbe-tools-row">
			<button type="button" class="lbe-btn-secondary lbe-tool" data-tool="export_settings"><span class="dashicons dashicons-download"></span><?php esc_html_e( 'Download settings', 'lumo-bulk-product-editor-woocommerce' ); ?></button>
			<label class="lbe-btn-secondary lbe-tool-upload">
				<span class="dashicons dashicons-upload"></span><?php esc_html_e( 'Upload settings file', 'lumo-bulk-product-editor-woocommerce' ); ?>
				<input type="file" accept="application/json,.json" class="screen-reader-text" id="lbe-settings-file">
			</label>
		</div>
	<?php Fields::section_close(); ?>

	<?php
	// Hook: lumobulk/admin/tools_after. Fires inside the Tools tab to add sections.
	do_action( 'lumobulk/admin/tools_after' );
	?>

	<?php Fields::section_open( 'dashicons-info-outline', __( 'System report', 'lumo-bulk-product-editor-woocommerce' ), __( 'Share this with support if you need help.', 'lumo-bulk-product-editor-woocommerce' ) ); ?>
		<?php
		Fields::stat_cards(
			array(
				array(
					'label' => __( 'Products', 'lumo-bulk-product-editor-woocommerce' ),
					'value' => number_format_i18n( (int) ( $lumobulk_counts->publish ?? 0 ) ),
					'icon'  => 'products',
				),
				array(
					'label' => __( 'PHP time limit', 'lumo-bulk-product-editor-woocommerce' ),
					'value' => (string) ini_get( 'max_execution_time' ) . 's',
					'icon'  => 'clock',
				),
				array(
					'label' => __( 'Memory limit', 'lumo-bulk-product-editor-woocommerce' ),
					'value' => (string) ini_get( 'memory_limit' ),
					'icon'  => 'dashboard',
				),
				array(
					'label' => __( 'WooCommerce', 'lumo-bulk-product-editor-woocommerce' ),
					'value' => defined( 'WC_VERSION' ) ? WC_VERSION : '-',
					'icon'  => 'cart',
				),
			)
		);
		?>
		<div class="lbe-form-row">
			<textarea class="lbe-form-input lbe-form-textarea lbe-system-report" rows="6" readonly><?php
			echo esc_textarea(
				implode(
					"\n",
					array(
						'Plugin: ' . LUMOBULK_LITE_VERSION,
						'WordPress: ' . get_bloginfo( 'version' ),
						'WooCommerce: ' . ( defined( 'WC_VERSION' ) ? WC_VERSION : '-' ),
						'PHP: ' . PHP_VERSION,
						'MySQL: ' . $wpdb->db_version(),
						'Memory: ' . ini_get( 'memory_limit' ),
						'Time limit: ' . ini_get( 'max_execution_time' ),
						'Object cache: ' . ( wp_using_ext_object_cache() ? 'yes' : 'no' ),
						'ZipArchive: ' . ( class_exists( 'ZipArchive' ) ? 'yes' : 'no' ),
						'Locale: ' . get_locale(),
					)
				)
			);
			?></textarea>
		</div>
	<?php Fields::section_close(); ?>
</div>
