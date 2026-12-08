<?php
/**
 * Small shared helpers.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Static helpers used across modules.
 */
final class Helper {

	/**
	 * Whether the admin locale is right-to-left.
	 */
	public static function is_rtl_locale(): bool {
		$locales = array( get_locale(), determine_locale() );
		foreach ( $locales as $locale ) {
			if ( 0 === strpos( (string) $locale, 'fa' ) || 0 === strpos( (string) $locale, 'ar' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Current GMT datetime for storage.
	 */
	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * JSON encode for storage.
	 *
	 * @param mixed $data Data.
	 */
	public static function json( $data ): string {
		$out = wp_json_encode( $data, JSON_UNESCAPED_UNICODE );
		return false === $out ? '' : $out;
	}

	/**
	 * Decode stored JSON to array.
	 *
	 * @param string|null $json JSON.
	 * @return array<mixed>
	 */
	public static function unjson( $json ): array {
		if ( ! is_string( $json ) || '' === $json ) {
			return array();
		}
		$out = json_decode( $json, true );
		return is_array( $out ) ? $out : array();
	}

	/**
	 * Debug log behind WP_DEBUG only.
	 *
	 * @param string $where   Location label.
	 * @param string $message Message without secrets.
	 */
	public static function log( string $where, string $message ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[Lumo Bulk Editor][' . $where . '] ' . $message );
		}
	}

	/**
	 * Private upload directory, created with deny rules on first use.
	 */
	public static function private_dir(): string {
		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . 'lumobulk-private';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		self::protect_dir( $dir );
		return $dir;
	}

	/**
	 * Drop index.php and .htaccess deny into a directory.
	 *
	 * @param string $dir Directory.
	 */
	public static function protect_dir( string $dir ): void {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			return;
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			$wp_filesystem->put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			$wp_filesystem->put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n", FS_CHMOD_FILE );
		}
	}

	/**
	 * Random token for file names and download links.
	 *
	 * @param int $length Length.
	 */
	public static function token( int $length = 32 ): string {
		return wp_generate_password( $length, false, false );
	}
}
