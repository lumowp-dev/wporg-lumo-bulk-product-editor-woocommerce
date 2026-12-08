<?php
/**
 * REST module.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Registers all controllers on rest_api_init.
 */
final class Router {

	/**
	 * Module boot.
	 */
	public function boot(): void {
		add_action( 'rest_api_init', array( $this, 'register' ) );
	}

	/**
	 * Register controllers.
	 */
	public function register(): void {
		$controllers = array(
			new SchemaController(),
			new ProductsController(),
			new JobsController(),
			new PresetsController(),
			new SettingsController(),
			new IoController(),
		);

		// Hook: lumobulk/rest/controllers. Filter REST controller instances.
		$controllers = (array) apply_filters( 'lumobulk/rest/controllers', $controllers );
		foreach ( $controllers as $controller ) {
			if ( $controller instanceof Controller ) {
				$controller->register();
			}
		}
	}
}
