<?php
/**
 * Settings and maintenance tools.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Rest;

use LumoBulkEditorLite\Columns\MetaDiscovery;
use LumoBulkEditorLite\Columns\Registry;
use LumoBulkEditorLite\Core\Capabilities;
use LumoBulkEditorLite\Core\Settings;
use LumoBulkEditorLite\Jobs\Lock;

defined( 'ABSPATH' ) || exit;

/**
 * /settings, /tools/{tool}.
 */
final class SettingsController extends Controller {

	/**
	 * Register routes.
	 */
	public function register(): void {
		$this->route( '/settings', 'GET', array( $this, 'get' ), Capabilities::MANAGE_SETTINGS );
		$this->route( '/settings', 'POST', array( $this, 'update' ), Capabilities::MANAGE_SETTINGS );
		$this->route( '/tools/(?P<tool>[a-z_]+)', 'POST', array( $this, 'tool' ), Capabilities::MANAGE_SETTINGS );
		$this->route( '/tour', 'POST', array( $this, 'tour_done' ), Capabilities::USE_EDITOR );
	}

	/**
	 * Get settings.
	 */
	public function get(): \WP_REST_Response {
		return rest_ensure_response( Settings::for_client() );
	}

	/**
	 * Update settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update( \WP_REST_Request $request ) {
		$res = Settings::update( self::editable( $this->arr( $request, 'settings' ) ) );
		return is_wp_error( $res ) ? $res : rest_ensure_response( Settings::for_client() );
	}

	/**
	 * Drop groups this edition has no screen for, so their stored values stay untouched.
	 *
	 * @param array<string, mixed> $input Raw settings.
	 * @return array<string, mixed>
	 */
	private static function editable( array $input ): array {
		unset( $input['permissions'], $input['notifications'], $input['rates'] );
		if ( isset( $input['integrations'] ) && is_array( $input['integrations'] ) ) {
			unset( $input['integrations']['custom_fields'], $input['integrations']['wpml_sync'] );
		}
		if ( isset( $input['safety'] ) && is_array( $input['safety'] ) ) {
			unset( $input['safety']['snapshot_threshold'] );
		}
		return $input;
	}

	/**
	 * Mark the welcome tour as seen for the current user.
	 */
	public function tour_done(): \WP_REST_Response {
		update_user_meta( get_current_user_id(), 'lumobulk_tour_done', 1 );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Maintenance tools.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function tool( \WP_REST_Request $request ) {
		switch ( (string) $request['tool'] ) {
			case 'rebuild_meta':
				$keys = MetaDiscovery::keys( true );
				return rest_ensure_response(
					array(
						/* translators: %d: number of custom fields */
						'message' => sprintf( __( 'Found %d custom fields.', 'lumo-bulk-product-editor-woocommerce' ), count( $keys ) ),
					)
				);
			case 'clear_cache':
				delete_transient( MetaDiscovery::TRANSIENT );
				wp_cache_flush_group( 'lumobulk' );
				Registry::flush();
				return rest_ensure_response( array( 'message' => __( 'Editor cache cleared.', 'lumo-bulk-product-editor-woocommerce' ) ) );
			case 'release_lock':
				Lock::release( 0, true );
				return rest_ensure_response( array( 'message' => __( 'Job lock released.', 'lumo-bulk-product-editor-woocommerce' ) ) );
			case 'export_settings':
				$all = Settings::all();
				foreach ( Settings::schema() as $group => $fields ) {
					foreach ( $fields as $key => $def ) {
						if ( 'secret' === $def['type'] ) {
							unset( $all[ $group ][ $key ] );
						}
					}
				}
				return rest_ensure_response(
					array(
						'message' => __( 'Settings file ready.', 'lumo-bulk-product-editor-woocommerce' ),
						'data'    => array(
							'plugin'   => 'lumo-bulk-editor',
							'settings' => $all,
						),
					)
				);
			case 'import_settings':
				$data = $this->arr( $request, 'settings' );
				if ( ( $data['plugin'] ?? '' ) !== 'lumo-bulk-editor' || ! is_array( $data['settings'] ?? null ) ) {
					return new \WP_Error( 'lumobulk_bad_file', __( 'This is not a Lumo Bulk Editor settings file.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
				}
				$res = Settings::update( self::editable( $data['settings'] ) );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				return rest_ensure_response( array( 'message' => __( 'Settings imported.', 'lumo-bulk-product-editor-woocommerce' ) ) );
		}
		return new \WP_Error( 'lumobulk_unknown_tool', __( 'Unknown tool.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
	}
}
