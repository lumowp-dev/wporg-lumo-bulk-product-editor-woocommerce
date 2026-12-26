<?php
/**
 * Plugin Name: Lumo Bulk Product Editor for WooCommerce
 * Plugin URI: https://lumowp.com/product/lumo-bulk-editor/
 * Description: Edit WooCommerce products in a spreadsheet. When paired with Lumo Bulk Editor, this plugin handles price calculations and rounding.
 * Version: 1.1.1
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

if ( lumobulk_lite_full_edition_active() ) {
	require_once __DIR__ . '/includes/lumobulk-core-v1.php';
	return;
}

define( 'LUMOBULK_LITE_VERSION', '1.1.1' );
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
