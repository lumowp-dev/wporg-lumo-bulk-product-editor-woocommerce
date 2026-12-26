<?php
/**
 * Uninstall cleanup. Data is kept unless the site owner turned off "Keep data on uninstall".
 *
 * @package LumoBulkEditorLite
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// The full edition reads the same tables and settings.
if ( is_multisite() || file_exists( WP_PLUGIN_DIR . '/lumo-bulk-editor/lumo-bulk-editor.php' ) ) {
	return;
}

$lumobulk_lite_settings = get_option( 'lumobulk_settings', array() );
$lumobulk_lite_keep     = ! is_array( $lumobulk_lite_settings ) || ! isset( $lumobulk_lite_settings['safety']['keep_data_on_uninstall'] ) || ! empty( $lumobulk_lite_settings['safety']['keep_data_on_uninstall'] );

if ( $lumobulk_lite_keep ) {
	return;
}

global $wpdb;

foreach ( array( 'jobs', 'job_items', 'changes', 'presets', 'schedules', 'rates', 'import_files' ) as $lumobulk_lite_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are built from the prefix and a fixed list.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}lumobulk_{$lumobulk_lite_table}" );
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", 'lumobulk\_%', '\_transient\_lumobulk\_%', '\_transient\_timeout\_lumobulk\_%' ) );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", '\_lumobulk\_%' ) );

$lumobulk_lite_caps = array( 'lumobulk_use_editor', 'lumobulk_edit_prices', 'lumobulk_edit_stock', 'lumobulk_run_jobs', 'lumobulk_delete_products', 'lumobulk_undo', 'lumobulk_import', 'lumobulk_manage_settings' );
foreach ( wp_roles()->role_objects as $lumobulk_lite_role ) {
	foreach ( $lumobulk_lite_caps as $lumobulk_lite_cap ) {
		$lumobulk_lite_role->remove_cap( $lumobulk_lite_cap );
	}
}

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'lumobulk' );
}

$lumobulk_lite_upload = wp_upload_dir();
$lumobulk_lite_dir    = trailingslashit( $lumobulk_lite_upload['basedir'] ) . 'lumobulk-private';
if ( is_dir( $lumobulk_lite_dir ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();
	global $wp_filesystem;
	if ( $wp_filesystem ) {
		$wp_filesystem->delete( $lumobulk_lite_dir, true );
	}
}
