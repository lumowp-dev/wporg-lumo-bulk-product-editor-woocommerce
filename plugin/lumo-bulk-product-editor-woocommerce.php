<?php
/**
 * Plugin Name: Lumo Bulk Product Editor for WooCommerce
 * Plugin URI: https://lumowp.com/product/lumo-bulk-editor/
 * Description: Edit WooCommerce product prices, stock and details in bulk with a spreadsheet, a clear preview, background jobs and one-click undo.
 * Version: 1.0.12
 * Author: Lumo WP Group
 * Author URI: https://lumowp.com
 * Text Domain: lumo-bulk-product-editor-woocommerce
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 10.9
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package LumoBulkEditorLite
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/includes/source-language-data.php';


/**
 * The full edition uses the same tables and settings, so only one copy may run.
 *
 * @return bool
 */
function lumobulk_lite_full_edition_active() {
	if ( class_exists( 'LumoBulkEditor\\Core\\PluginManager', false ) ) {
		return true;
	}

	$plugins = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	foreach ( $plugins as $plugin ) {
		if ( strpos( (string) $plugin, 'lumo-bulk-editor/' ) === 0 ) {
			return true;
		}
	}

	return false;
}

/**
 * Explain why this copy is idle.
 *
 * @return void
 */
function lumobulk_lite_idle_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	echo '<div class="notice notice-warning"><p>'
		. esc_html__( 'Lumo Bulk Product Editor for WooCommerce is idle because Lumo Bulk Editor Pro is active. Your settings and history are shared, so you can deactivate this copy.', 'lumo-bulk-product-editor-woocommerce' )
		. '</p></div>';
}

if ( lumobulk_lite_full_edition_active() ) {
	add_action( 'admin_notices', 'lumobulk_lite_idle_notice' );
	return;
}

define( 'LUMOBULK_LITE_VERSION', '1.0.12' );
define( 'LUMOBULK_LITE_DB_VERSION', '1.0.0' );
define( 'LUMOBULK_LITE_FILE', __FILE__ );
define( 'LUMOBULK_LITE_PATH', plugin_dir_path( __FILE__ ) );
define( 'LUMOBULK_LITE_URL', plugins_url( '/', __FILE__ ) );
define( 'LUMOBULK_LITE_BASENAME', plugin_basename( __FILE__ ) );
define( 'LUMOBULK_LITE_SLUG', 'lumo-bulk-product-editor-woocommerce' );

require_once LUMOBULK_LITE_PATH . 'includes/Core/Autoloader.php';
\LumoBulkEditorLite\Core\Autoloader::register();

register_activation_hook( __FILE__, array( '\LumoBulkEditorLite\Storage\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\LumoBulkEditorLite\Storage\Installer', 'deactivate' ) );

\LumoBulkEditorLite\Core\PluginManager::instance();
