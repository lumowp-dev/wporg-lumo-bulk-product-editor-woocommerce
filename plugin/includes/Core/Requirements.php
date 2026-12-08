<?php
/**
 * Runtime requirement checks.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * PHP and WooCommerce checks.
 */
final class Requirements {

	public const MIN_WC = '8.0';

	/**
	 * Whether the plugin can run.
	 */
	public static function met(): bool {
		return version_compare( PHP_VERSION, '7.4', '>=' )
			&& defined( 'WC_VERSION' )
			&& version_compare( WC_VERSION, self::MIN_WC, '>=' );
	}

	/**
	 * Admin notice when requirements fail.
	 */
	public static function render_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		echo esc_html(
			sprintf(
				/* translators: %s: minimum WooCommerce version */
				__( 'Lumo Bulk Editor needs WooCommerce %s or newer. Please install or update WooCommerce.', 'lumo-bulk-product-editor-woocommerce' ),
				self::MIN_WC
			)
		);
		echo '</p></div>';
	}
}
