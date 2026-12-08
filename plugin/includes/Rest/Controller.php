<?php
/**
 * Base REST controller helpers.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Rest;

use LumoBulkEditorLite\Core\Capabilities;
use LumoBulkEditorLite\Core\Messages;
use LumoBulkEditorLite\Engine\EngineException;

defined( 'ABSPATH' ) || exit;

/**
 * Registration and permission helpers shared by all controllers.
 */
abstract class Controller {

	/**
	 * REST namespace.
	 */
	protected function ns(): string {
		return LUMOBULK_LITE_SLUG . '/v1';
	}

	/**
	 * Register routes.
	 */
	abstract public function register(): void;

	/**
	 * Register one route.
	 *
	 * @param string               $route   Route.
	 * @param string               $methods Methods.
	 * @param callable             $cb      Callback.
	 * @param string               $cap     Plugin capability.
	 * @param array<string, mixed> $args    Args schema.
	 */
	protected function route( string $route, string $methods, callable $cb, string $cap, array $args = array() ): void {
		register_rest_route(
			$this->ns(),
			$route,
			array(
				'methods'             => $methods,
				'callback'            => function ( \WP_REST_Request $request ) use ( $cb, $route ) {
					// Hook: lumobulk/rest/before. Fires before a plugin REST route runs.
					do_action( 'lumobulk/rest/before', $route, $request );
					try {
						$response = call_user_func( $cb, $request );
					} catch ( EngineException $e ) {
						return $this->engine_error( $e );
					}

					// Hook: lumobulk/rest/response. Filter a plugin REST response.
					return apply_filters( 'lumobulk/rest/response', $response, $route, $request );
				},
				'permission_callback' => static function () use ( $cap, $route ) {
					return Capabilities::can( $cap, 'rest:' . $route );
				},
				'args'                => $args,
			)
		);
	}

	/**
	 * Convert an engine error.
	 *
	 * @param EngineException $e Error.
	 */
	protected function engine_error( EngineException $e ): \WP_Error {
		$code   = $e->getMessage();
		$status = 0 === strpos( $code, 'forbidden' ) ? 403 : 400;
		return new \WP_Error( 'lumobulk_' . strtok( $code, ':' ), Messages::get( $code ), array( 'status' => $status, 'code' => $code ) );
	}

	/**
	 * JSON body param as array.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $key     Key.
	 * @return array<mixed>
	 */
	protected function arr( \WP_REST_Request $request, string $key ): array {
		$val = $request->get_param( $key );
		return is_array( $val ) ? $val : array();
	}

	/**
	 * Integer id arg schema.
	 *
	 * @return array<string, mixed>
	 */
	protected function id_arg(): array {
		return array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);
	}
}
