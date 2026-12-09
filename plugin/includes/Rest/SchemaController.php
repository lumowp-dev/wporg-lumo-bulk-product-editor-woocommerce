<?php
/**
 * Schema for the admin app.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Rest;

use LumoBulkEditorLite\Columns\MetaDiscovery;
use LumoBulkEditorLite\Columns\Registry;
use LumoBulkEditorLite\Core\Capabilities;
use LumoBulkEditorLite\Core\Features;
use LumoBulkEditorLite\Core\Messages;
use LumoBulkEditorLite\Core\Settings;
use LumoBulkEditorLite\Engine\EngineException;
use LumoBulkEditorLite\Query\FilterValidator;
use LumoBulkEditorLite\Query\Presets;

defined( 'ABSPATH' ) || exit;

/**
 * GET schema, terms, meta keys.
 */
final class SchemaController extends Controller {

	/**
	 * Register routes.
	 */
	public function register(): void {
		$this->route( '/schema', 'GET', array( $this, 'schema' ), Capabilities::USE_EDITOR );
		$this->route(
			'/terms',
			'GET',
			array( $this, 'terms' ),
			Capabilities::USE_EDITOR,
			array(
				'taxonomy' => array(
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => 'sanitize_key',
				),
				'search'   => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'include'  => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
			)
		);
		$this->route( '/meta-keys', 'GET', array( $this, 'meta_keys' ), Capabilities::USE_EDITOR );
		$this->route( '/meta-columns', 'POST', array( $this, 'save_meta_columns' ), Capabilities::MANAGE_SETTINGS );
	}

	/**
	 * Full schema.
	 */
	public function schema(): \WP_REST_Response {
		$taxonomies = array();
		foreach ( array( 'product_cat', 'product_tag', 'product_brand', 'product_shipping_class' ) as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				$taxonomies[ $tax ] = $this->term_list( $tax, '', array(), 1000 );
			}
		}
		foreach ( Registry::all() as $col ) {
			if ( 'attribute' === $col['source'] && taxonomy_exists( (string) $col['taxonomy'] ) ) {
				$taxonomies[ $col['taxonomy'] ] = $this->term_list( (string) $col['taxonomy'], '', array(), 500 );
			}
		}
		return rest_ensure_response(
			array(
				'columns'    => Registry::for_client(),
				'operators'  => FilterValidator::operators(),
				'presets'    => Presets::all(),
				'messages'   => Messages::all(),
				'features'   => Features::all(),
				'settings'   => Settings::for_client(),
				'taxonomies' => $taxonomies,
				'metaColumns' => MetaDiscovery::saved(),
				'limits'     => array(
					'inlineRows'     => \LumoBulkEditorLite\Jobs\InlineSaver::MAX_ROWS,
					'confirm'        => (int) Settings::get( 'safety', 'confirm_threshold' ),
				),
				'user'       => array(
					'caps'    => array_values(
						array_filter(
							Capabilities::all(),
							static function ( $cap ) {
								return Capabilities::can( $cap, 'schema' );
							}
						)
					),
					'isAdmin' => current_user_can( 'manage_options' ),
				),
			)
		);
	}

	/**
	 * Term search.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function terms( \WP_REST_Request $request ) {
		$tax = (string) $request->get_param( 'taxonomy' );
		if ( ! taxonomy_exists( $tax ) || ! in_array( 'product', (array) get_taxonomy( $tax )->object_type, true ) ) {
			return new \WP_Error( 'lumobulk_taxonomy', __( 'Unknown taxonomy.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$include = array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'include' ) ) ) );
		return rest_ensure_response( $this->term_list( $tax, (string) $request->get_param( 'search' ), $include, 50 ) );
	}

	/**
	 * Term list.
	 *
	 * @param string $tax     Taxonomy.
	 * @param string $search  Search.
	 * @param int[]  $include Ids.
	 * @param int    $limit   Limit.
	 * @return array<int, array{id: int, name: string, parent: int, slug: string, count: int}>
	 */
	private function term_list( string $tax, string $search, array $include, int $limit ): array {
		$args = array(
			'taxonomy'   => $tax,
			'hide_empty' => false,
			'number'     => $limit,
			'orderby'    => 'name',
		);
		if ( '' !== $search ) {
			$args['search'] = $search;
		}
		if ( $include ) {
			$args['include'] = $include;
		}
		$terms = get_terms( $args );
		$out   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			$out[] = array(
				'id'     => (int) $t->term_id,
				'name'   => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
				'parent' => (int) $t->parent,
				'slug'   => $t->slug,
				'count'  => (int) $t->count,
			);
		}
		return $out;
	}

	/**
	 * Discovered meta keys.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function meta_keys( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response( MetaDiscovery::keys( (bool) $request->get_param( 'refresh' ) ) );
	}

	/**
	 * Save custom meta columns.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function save_meta_columns( \WP_REST_Request $request ): \WP_REST_Response {
		$columns = $request->get_param( 'columns' );
		if ( ! is_array( $columns ) ) {
			throw new EngineException( 'invalid_meta_key' );
		}
		return rest_ensure_response( MetaDiscovery::save( $columns ) );
	}
}
