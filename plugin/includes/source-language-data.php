<?php
/** Language catalogue access. @package bulk_product_editor_for_woocommerce */
defined( 'ABSPATH' ) || exit;

/** Read a localized value without changing its content or language-selection rules. */
function bulk_product_editor_for_woocommerce_language_data( $key ) {
    static $values = null;
    if ( null === $values ) {
        $path = __DIR__ . '/languages/source-language-data.php';
        $values = is_readable( $path ) ? ( require $path ) : null;
        if ( ! is_array( $values ) ) {
            throw new \RuntimeException( 'Required language catalogue could not be loaded.' );
        }
    }
    if ( ! array_key_exists( $key, $values ) ) {
        throw new \RuntimeException( 'Required language catalogue entry is missing.' );
    }
    return $values[ $key ];
}

add_action( 'init', static function () {
    load_plugin_textdomain(
        'lumo-bulk-product-editor-woocommerce',
        false,
        dirname( plugin_basename( dirname( __DIR__ ) . '/bulk-product-editor-for-woocommerce.php' ) ) . '/languages'
    );
}, 0 );

$bulk_product_editor_for_woocommerce_language_scripts = static function () {
    static $done = array();
    static $values = null;
    $scripts = wp_scripts();
    foreach ( $scripts->registered as $handle => $dependency ) {
        if ( isset( $done[ $handle ] ) || ! is_string( $dependency->src ) || 0 !== strpos( $dependency->src, LUMOBULK_LITE_URL ) ) {
            continue;
        }
        if ( null === $values ) {
            $path = dirname( __DIR__ ) . '/languages/source-script-data.json';
            $values = is_readable( $path ) ? json_decode( file_get_contents( $path ), true ) : null;
            if ( ! is_array( $values ) ) {
                throw new \RuntimeException( 'Required script language catalogue could not be loaded.' );
            }
        }
        $data = wp_json_encode( $values, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
        if ( false !== $data && wp_add_inline_script( $handle, 'globalThis.bulk_product_editor_for_woocommerceLanguageData = ' . $data . ';', 'before' ) ) {
            $done[ $handle ] = true;
        }
    }
};
foreach ( array( 'admin_enqueue_scripts', 'wp_enqueue_scripts', 'login_enqueue_scripts', 'enqueue_block_assets', 'enqueue_block_editor_assets', 'wp_print_scripts' ) as $bulk_product_editor_for_woocommerce_language_hook ) {
    add_action( $bulk_product_editor_for_woocommerce_language_hook, $bulk_product_editor_for_woocommerce_language_scripts, PHP_INT_MAX );
}
add_action( 'wp_print_footer_scripts', $bulk_product_editor_for_woocommerce_language_scripts, 1 );
unset( $bulk_product_editor_for_woocommerce_language_scripts, $bulk_product_editor_for_woocommerce_language_hook );
