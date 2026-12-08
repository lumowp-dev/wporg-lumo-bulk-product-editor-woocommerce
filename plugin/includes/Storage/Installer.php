<?php
/**
 * Activation, schema and upgrades.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Storage;

use LumoBulkEditorLite\Core\Capabilities;
use LumoBulkEditorLite\Core\Helper;
use LumoBulkEditorLite\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Creates tables with dbDelta and runs migrations.
 */
final class Installer {

	public const DB_OPTION = 'lumobulk_db_version';

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::install_site();
				restore_current_blog();
			}
			return;
		}
		self::install_site();
	}

	/**
	 * Install on the current site.
	 */
	public static function install_site(): void {
		self::create_tables();
		Capabilities::install();
		if ( false === get_option( Settings::OPTION, false ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', false );
		}
		// Never lower a schema version written by another edition.
		if ( version_compare( (string) get_option( self::DB_OPTION, '' ), LUMOBULK_LITE_DB_VERSION, '<' ) ) {
			update_option( self::DB_OPTION, LUMOBULK_LITE_DB_VERSION, false );
		}
		Helper::private_dir();
	}

	/**
	 * Deactivation hook: stop this edition's recurring hooks, keep data and pending jobs.
	 */
	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'lumobulk/history/cleanup' );
		}
		wp_clear_scheduled_hook( 'lumobulk_history_cleanup' );
	}

	/**
	 * Run schema upgrades when the stored version is older.
	 */
	public static function maybe_upgrade(): void {
		$stored = (string) get_option( self::DB_OPTION, '' );
		if ( version_compare( $stored, LUMOBULK_LITE_DB_VERSION, '>=' ) ) {
			return;
		}
		self::install_site();
		Migrator::run( $stored );
	}

	/**
	 * Create or update tables.
	 */
	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix . 'lumobulk_';

		$sql = array();

		$sql[] = "CREATE TABLE {$p}jobs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			type varchar(20) NOT NULL DEFAULT 'bulk',
			status varchar(20) NOT NULL DEFAULT 'draft',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(255) NOT NULL DEFAULT '',
			summary text NULL,
			filter_json longtext NULL,
			ops_json longtext NULL,
			scope varchar(20) NOT NULL DEFAULT 'both',
			options_json longtext NULL,
			total int(10) unsigned NOT NULL DEFAULT 0,
			processed int(10) unsigned NOT NULL DEFAULT 0,
			succeeded int(10) unsigned NOT NULL DEFAULT 0,
			failed int(10) unsigned NOT NULL DEFAULT 0,
			skipped int(10) unsigned NOT NULL DEFAULT 0,
			parent_job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			schedule_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			started_at datetime NULL DEFAULT NULL,
			finished_at datetime NULL DEFAULT NULL,
			heartbeat_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY user_id (user_id),
			KEY created_at (created_at),
			KEY parent_job_id (parent_job_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}job_items (
			job_id bigint(20) unsigned NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			rule_idx smallint(5) NOT NULL DEFAULT -1,
			seq int(10) unsigned NOT NULL DEFAULT 0,
			status tinyint(1) unsigned NOT NULL DEFAULT 0,
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			message varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (job_id,product_id),
			KEY job_status (job_id,status)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}changes (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			product_id bigint(20) unsigned NOT NULL,
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			field_key varchar(100) NOT NULL,
			old_value longtext NULL,
			new_value longtext NULL,
			source varchar(20) NOT NULL DEFAULT 'job',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			changed_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			reverted_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY job_id (job_id),
			KEY product_field (product_id,field_key),
			KEY changed_at (changed_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}presets (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kind varchar(20) NOT NULL,
			name varchar(190) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			shared tinyint(1) unsigned NOT NULL DEFAULT 0,
			data_json longtext NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY kind_user (kind,user_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}schedules (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			recipe_json longtext NULL,
			run_at datetime NULL DEFAULT NULL,
			recurrence varchar(20) NOT NULL DEFAULT 'none',
			revert_at datetime NULL DEFAULT NULL,
			ends_at datetime NULL DEFAULT NULL,
			next_run datetime NULL DEFAULT NULL,
			last_run datetime NULL DEFAULT NULL,
			last_job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY status_next (status,next_run)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}rates (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			currency varchar(10) NOT NULL,
			rate decimal(20,6) NOT NULL DEFAULT 0,
			provider varchar(40) NOT NULL DEFAULT '',
			fetched_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY currency_time (currency,fetched_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$p}import_files (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			path varchar(255) NOT NULL DEFAULT '',
			original_name varchar(190) NOT NULL DEFAULT '',
			rows_count int(10) unsigned NOT NULL DEFAULT 0,
			mapping_json longtext NULL,
			status varchar(20) NOT NULL DEFAULT 'uploaded',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY user_id (user_id)
		) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}
}
