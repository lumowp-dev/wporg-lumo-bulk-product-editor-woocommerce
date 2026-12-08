<?php
/**
 * PSR-4 autoloader for the plugin namespace.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Maps LumoBulkEditorLite\Foo\Bar to includes/Foo/Bar.php.
 */
final class Autoloader {

	/**
	 * Register the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load a class file.
	 *
	 * @param string $class Fully qualified class name.
	 */
	public static function load( string $class ): void {
		$prefix = substr( __NAMESPACE__, 0, -4 );
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$file     = LUMOBULK_LITE_PATH . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
