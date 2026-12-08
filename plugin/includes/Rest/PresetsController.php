<?php
/**
 * Saved filters and column profiles.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Rest;

use LumoBulkEditorLite\Core\Capabilities;
use LumoBulkEditorLite\Core\Helper;
use LumoBulkEditorLite\Storage\PresetRepository;

defined( 'ABSPATH' ) || exit;

/**
 * /presets routes including JSON export/import.
 */
final class PresetsController extends Controller {

	public const EXPORT_VERSION = 1;

	/**
	 * Register routes.
	 */
	public function register(): void {
		$this->route( '/presets', 'GET', array( $this, 'index' ), Capabilities::USE_EDITOR );
		$this->route( '/presets', 'POST', array( $this, 'save' ), Capabilities::USE_EDITOR );
		$this->route( '/presets/(?P<id>\d+)', 'DELETE', array( $this, 'delete' ), Capabilities::USE_EDITOR, $this->id_arg() );
		$this->route( '/presets/(?P<id>\d+)/export', 'GET', array( $this, 'export' ), Capabilities::USE_EDITOR, $this->id_arg() );
		$this->route( '/presets/import', 'POST', array( $this, 'import' ), Capabilities::USE_EDITOR );
	}

	/**
	 * Kinds this edition saves and lists.
	 *
	 * @return string[]
	 */
	private static function kinds(): array {
		return array( 'filter', 'columns' );
	}

	/**
	 * Kind from request.
	 *
	 * @param mixed $kind Raw.
	 */
	private function kind( $kind ): string {
		$kind = sanitize_key( (string) $kind );
		return in_array( $kind, self::kinds(), true ) ? $kind : 'filter';
	}

	/**
	 * Whether the user can edit a preset.
	 *
	 * @param array<string, mixed>|null $preset Preset.
	 */
	private function can_edit( $preset ): bool {
		return $preset && ( (int) $preset['user_id'] === get_current_user_id() || Capabilities::can( Capabilities::MANAGE_SETTINGS, 'presets' ) );
	}

	/**
	 * List.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response( PresetRepository::visible( $this->kind( $request->get_param( 'kind' ) ), get_current_user_id() ) );
	}

	/**
	 * Create or update.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save( \WP_REST_Request $request ) {
		$raw  = sanitize_key( (string) $request->get_param( 'kind' ) );
		$kind = $this->kind( $raw );
		$id   = (int) $request->get_param( 'id' );
		if ( '' !== $raw && $raw !== $kind ) {
			return new \WP_Error( 'lumobulk_bad_kind', __( 'This kind of saved item is not available.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( $id ) {
			$existing = PresetRepository::get( $id );
			if ( ! $this->can_edit( $existing ) ) {
				return new \WP_Error( 'lumobulk_forbidden', __( 'You cannot edit this saved item.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 403 ) );
			}
			if ( ! in_array( (string) $existing['kind'], self::kinds(), true ) ) {
				return new \WP_Error( 'lumobulk_bad_kind', __( 'This kind of saved item is not available.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
			}
		}
		$name = mb_substr( sanitize_text_field( (string) $request->get_param( 'name' ) ), 0, 120 );
		if ( '' === $name ) {
			return new \WP_Error( 'lumobulk_name', __( 'Please give it a name.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$shared = (bool) $request->get_param( 'shared' ) && Capabilities::can( Capabilities::MANAGE_SETTINGS, 'presets:share' );
		$data   = $this->arr( $request, 'data' );
		$saved = PresetRepository::save(
			array(
				'id'     => $id,
				'kind'   => $kind,
				'name'   => $name,
				'shared' => $shared,
				'data'   => $data,
			)
		);
		return rest_ensure_response( PresetRepository::get( $saved ) );
	}

	/**
	 * Delete.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete( \WP_REST_Request $request ) {
		$preset = PresetRepository::get( (int) $request['id'] );
		if ( ! $this->can_edit( $preset ) ) {
			return new \WP_Error( 'lumobulk_forbidden', __( 'You cannot delete this saved item.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 403 ) );
		}
		if ( ! in_array( (string) $preset['kind'], self::kinds(), true ) ) {
			return new \WP_Error( 'lumobulk_bad_kind', __( 'This kind of saved item is not available.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		PresetRepository::delete( (int) $request['id'] );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * Export JSON.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function export( \WP_REST_Request $request ) {
		$preset = PresetRepository::get( (int) $request['id'] );
		if ( ! $preset || ! in_array( (string) $preset['kind'], self::kinds(), true ) || ( ! $preset['shared'] && (int) $preset['user_id'] !== get_current_user_id() && ! Capabilities::can( Capabilities::MANAGE_SETTINGS, 'presets' ) ) ) {
			return new \WP_Error( 'lumobulk_not_found', __( 'Not found.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( self::package( $preset['kind'], $preset['name'], $preset['data'] ) );
	}

	/**
	 * Build an export package.
	 *
	 * @param string               $kind Kind.
	 * @param string               $name Name.
	 * @param array<string, mixed> $data Data.
	 * @return array<string, mixed>
	 */
	public static function package( string $kind, string $name, array $data ): array {
		$body = array(
			'plugin'  => 'lumo-bulk-editor',
			'version' => self::EXPORT_VERSION,
			'kind'    => $kind,
			'name'    => $name,
			'data'    => $data,
		);
		$body['checksum'] = hash( 'sha256', Helper::json( array( $body['kind'], $body['name'], $body['data'] ) ) );
		return $body;
	}

	/**
	 * Import JSON.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function import( \WP_REST_Request $request ) {
		$pkg = $this->arr( $request, 'package' );
		$err = self::verify( $pkg );
		if ( $err ) {
			return new \WP_Error( 'lumobulk_bad_package', $err, array( 'status' => 400 ) );
		}
		$request->set_param( 'kind', $pkg['kind'] );
		$request->set_param( 'name', $pkg['name'] );
		$request->set_param( 'data', $pkg['data'] );
		$request->set_param( 'id', 0 );
		return $this->save( $request );
	}

	/**
	 * Verify a package; returns an error message or ''.
	 *
	 * @param array<string, mixed> $pkg Package.
	 */
	public static function verify( array $pkg ): string {
		if ( ( $pkg['plugin'] ?? '' ) !== 'lumo-bulk-editor' || (int) ( $pkg['version'] ?? 0 ) !== self::EXPORT_VERSION ) {
			return __( 'This file was not made by this version of Lumo Bulk Editor.', 'lumo-bulk-product-editor-woocommerce' );
		}
		if ( ! in_array( $pkg['kind'] ?? '', self::kinds(), true ) || ! is_array( $pkg['data'] ?? null ) ) {
			return __( 'This file is not a valid saved item.', 'lumo-bulk-product-editor-woocommerce' );
		}
		$expected = hash( 'sha256', Helper::json( array( $pkg['kind'], (string) ( $pkg['name'] ?? '' ), $pkg['data'] ) ) );
		if ( ! hash_equals( $expected, (string) ( $pkg['checksum'] ?? '' ) ) ) {
			return __( 'This file was changed after it was exported, so it was not imported.', 'lumo-bulk-product-editor-woocommerce' );
		}
		return '';
	}
}
