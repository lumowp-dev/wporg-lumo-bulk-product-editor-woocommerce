<?php
/**
 * Grid data, counts and inline saves.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Rest;

use LumoBulkEditorLite\Columns\Access;
use LumoBulkEditorLite\Columns\Registry;
use LumoBulkEditorLite\Compat\Aioseo;
use LumoBulkEditorLite\Core\Capabilities;
use LumoBulkEditorLite\Jobs\InlineSaver;
use LumoBulkEditorLite\Query\Builder;
use LumoBulkEditorLite\Storage\ChangeRepository;

defined( 'ABSPATH' ) || exit;

/**
 * products/query, products/count, products/save, products/{id}/children, products/lookup, products/{id}/history.
 */
final class ProductsController extends Controller {

	/**
	 * Register routes.
	 */
	public function register(): void {
		$this->route( '/products/query', 'POST', array( $this, 'query' ), Capabilities::USE_EDITOR );
		$this->route( '/products/count', 'POST', array( $this, 'count' ), Capabilities::USE_EDITOR );
		$this->route( '/products/save', 'POST', array( $this, 'save' ), Capabilities::USE_EDITOR );
		$this->route( '/products/(?P<id>\d+)/children', 'GET', array( $this, 'children' ), Capabilities::USE_EDITOR, $this->id_arg() );
		$this->route( '/products/(?P<id>\d+)/history', 'GET', array( $this, 'history' ), Capabilities::USE_EDITOR, $this->id_arg() );
		$this->route(
			'/products/lookup',
			'GET',
			array( $this, 'lookup' ),
			Capabilities::USE_EDITOR,
			array(
				'search'  => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'include' => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
			)
		);
	}

	/**
	 * Allowed column keys from a request.
	 *
	 * @param mixed $cols Requested keys.
	 * @return string[]
	 */
	private function columns( $cols ): array {
		$limits = Capabilities::column_limits();
		$all    = Registry::all();
		$keys   = array();
		foreach ( (array) $cols as $k ) {
			$k = (string) $k;
			if ( isset( $all[ $k ] ) && ! in_array( $k, $limits['hidden'], true ) ) {
				$keys[] = $k;
			}
		}
		if ( ! $keys ) {
			foreach ( $all as $k => $c ) {
				if ( ! empty( $c['default'] ) ) {
					$keys[] = $k;
				}
			}
		}
		return array_values( array_unique( array_merge( $keys, array( 'date_modified' ) ) ) );
	}

	/**
	 * Build rows for ids.
	 *
	 * @param int[]    $ids  Ids.
	 * @param string[] $keys Columns.
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_rows( array $ids, array $keys ): array {
		if ( ! $ids ) {
			return array();
		}
		_prime_post_caches( $ids, false, true );
		Aioseo::prime_titles( $ids, $keys );
		$out = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$out[] = array(
				'id'         => $p->get_id(),
				'parent'     => $p->get_parent_id(),
				'type'       => $p->get_type(),
				'title'      => self::title( $p ),
				'children'   => $p->is_type( 'variable' ) ? count( $p->get_children() ) : 0,
				'thumb'      => $p->get_image_id() ? (string) wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) : '',
				'edit'       => (string) get_edit_post_link( $p->get_parent_id() ? $p->get_parent_id() : $p->get_id(), 'raw' ),
				'permalink'  => (string) $p->get_permalink(),
				'values'     => Access::read( $p, $keys ),
			);
		}
		Aioseo::clear_titles();
		return $out;
	}

	/**
	 * Readable title; variations show their attribute values.
	 *
	 * @param \WC_Product $p Product.
	 */
	public static function title( \WC_Product $p ): string {
		if ( ! $p->is_type( 'variation' ) ) {
			return wp_strip_all_tags( $p->get_name() );
		}
		$parent = wc_get_product( $p->get_parent_id() );
		$parts  = array();
		foreach ( $p->get_variation_attributes( false ) as $tax => $slug ) {
			if ( '' === (string) $slug ) {
				$parts[] = sprintf(
					/* translators: %s: attribute name */
					__( 'Any %s', 'lumo-bulk-product-editor-woocommerce' ),
					wc_attribute_label( $tax )
				);
				continue;
			}
			$term    = taxonomy_exists( $tax ) ? get_term_by( 'slug', (string) $slug, $tax ) : false;
			$parts[] = $term ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : (string) $slug;
		}
		$base = $parent ? wp_strip_all_tags( $parent->get_name() ) : '#' . $p->get_parent_id();
		return $parts ? $base . ': ' . implode( ', ', $parts ) : $base;
	}

	/**
	 * Query rows.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function query( \WP_REST_Request $request ): \WP_REST_Response {
		$filter = $this->arr( $request, 'filter' );
		if ( ! isset( $filter['scope'] ) ) {
			$filter['scope'] = 'parents';
		}
		$builder = new Builder( $filter );
		$limit   = max( 10, min( 1000, (int) ( $request->get_param( 'limit' ) ? $request->get_param( 'limit' ) : 200 ) ) );
		$rows    = $builder->rows( (int) $request->get_param( 'after' ), $limit, sanitize_key( (string) $request->get_param( 'sort' ) ), (string) $request->get_param( 'dir' ), (int) $request->get_param( 'offset' ) );
		$ids     = array_column( $rows, 'id' );
		$keys    = $this->columns( $request->get_param( 'columns' ) );
		$out     = array(
			'rows' => self::build_rows( $ids, $keys ),
			'next' => $rows ? (int) end( $rows )['id'] : 0,
			'more' => count( $rows ) === $limit,
		);
		if ( $request->get_param( 'with_count' ) ) {
			$out['count'] = $builder->count();
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Count.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function count( \WP_REST_Request $request ): \WP_REST_Response {
		$builder = new Builder( $this->arr( $request, 'filter' ) );
		return rest_ensure_response( $builder->count() );
	}

	/**
	 * Variations of a variable product.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function children( \WP_REST_Request $request ) {
		$p = wc_get_product( (int) $request['id'] );
		if ( ! $p || ! $p->is_type( 'variable' ) ) {
			return new \WP_Error( 'lumobulk_not_variable', __( 'This product has no variations.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$ids = array_map( 'intval', $p->get_children() );
		return rest_ensure_response( array( 'rows' => self::build_rows( $ids, $this->columns( explode( ',', (string) $request->get_param( 'columns' ) ) ) ) ) );
	}

	/**
	 * Inline save.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save( \WP_REST_Request $request ) {
		$rows = $this->arr( $request, 'rows' );
		if ( count( $rows ) > InlineSaver::MAX_ROWS ) {
			return new \WP_Error( 'lumobulk_too_many', __( 'Too many rows for one save. Use a bulk change instead.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( InlineSaver::save( $rows ) );
	}

	/**
	 * Product picker search.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function lookup( \WP_REST_Request $request ): \WP_REST_Response {
		$include = array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'include' ) ) ) );
		if ( $include ) {
			$ids = $include;
		} else {
			$builder = new Builder(
				array(
					'scope'  => 'parents',
					'search' => (string) $request->get_param( 'search' ),
				)
			);
			$ids     = array_column( $builder->rows( 0, 20 ), 'id' );
		}
		$out = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( $p ) {
				$out[] = array(
					'id'   => $p->get_id(),
					'name' => self::title( $p ),
					'sku'  => $p->get_sku(),
				);
			}
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Product change history.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function history( \WP_REST_Request $request ): \WP_REST_Response {
		$rows = ChangeRepository::for_product( (int) $request['id'], 100 );
		foreach ( $rows as &$r ) {
			$u              = get_userdata( (int) $r['user_id'] );
			$r['user_name'] = $u ? $u->display_name : '';
		}
		return rest_ensure_response( $rows );
	}
}
