<?php
/**
 * Integrations settings tab.
 *
 * @package LumoBulkEditorLite
 */

use LumoBulkEditorLite\Admin\Views\Fields;
use LumoBulkEditorLite\Compat\Loader;
use LumoBulkEditorLite\Core\Settings;

defined( 'ABSPATH' ) || exit;

$lumobulk_s        = Settings::all()['integrations'];
$lumobulk_detected = Loader::detected();
?>
<form class="lbe-settings-form" data-group="integrations">
	<?php Fields::section_open( 'dashicons-admin-plugins', __( 'Connected plugins', 'lumo-bulk-product-editor-woocommerce' ), __( 'Columns and actions appear automatically for the plugins found on your site.', 'lumo-bulk-product-editor-woocommerce' ) ); ?>
		<?php
		$lumobulk_cards = array();
		foreach ( $lumobulk_detected as $lumobulk_item ) {
			$lumobulk_cards[] = array(
				'label' => $lumobulk_item['label'],
				'value' => $lumobulk_item['active'] ? __( 'Connected', 'lumo-bulk-product-editor-woocommerce' ) : __( 'Not found', 'lumo-bulk-product-editor-woocommerce' ),
				'tone'  => $lumobulk_item['active'] ? 'green' : 'blue',
				'icon'  => $lumobulk_item['active'] ? 'yes-alt' : 'minus',
			);
		}
		Fields::stat_cards( $lumobulk_cards );
		Fields::switch_field( 'integrations[seo]', __( 'SEO columns', 'lumo-bulk-product-editor-woocommerce' ), __( 'Edit SEO titles, descriptions and focus keywords from Yoast, Rank Math or Lumo Rank Rocket. Edit SEO titles with All in One SEO 4.7.7 or later.', 'lumo-bulk-product-editor-woocommerce' ), (bool) $lumobulk_s['seo'] );
		Fields::switch_field( 'integrations[activity_log]', __( 'Record jobs in Lumo Activity Log', 'lumo-bulk-product-editor-woocommerce' ), __( 'Each finished job adds one entry with its summary.', 'lumo-bulk-product-editor-woocommerce' ), (bool) $lumobulk_s['activity_log'] );
		Fields::switch_field( 'integrations[cache_purge]', __( 'Clear page cache after jobs', 'lumo-bulk-product-editor-woocommerce' ), __( 'So shoppers see new prices right away. Works with LiteSpeed Cache, WP Rocket, W3 Total Cache and WP Super Cache.', 'lumo-bulk-product-editor-woocommerce' ), (bool) $lumobulk_s['cache_purge'] );
		?>
	<?php Fields::section_close(); ?>
</form>
