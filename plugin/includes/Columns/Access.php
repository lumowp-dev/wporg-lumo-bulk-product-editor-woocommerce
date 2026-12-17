<?php
/**
 * Read and write column values on WooCommerce products.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Columns;

defined( 'ABSPATH' ) || exit;

/**
 * Normalized values: prices as strings, bools as bool, terms/ids as int[], dates as site-local "Y-m-d".
 */
final class Access {

	/**
	 * Read values for keys.
	 *
	 * @param \WC_Product $p    Product.
	 * @param string[]    $keys Column keys.
	 * @return array<string, mixed>
	 */
	public static function read( \WC_Product $p, array $keys ): array {
		$out = array();
		foreach ( $keys as $key ) {
			$col = Registry::get( $key );
			if ( ! $col ) {
				continue;
			}
			$out[ $key ] = self::get( $p, $col );
		}
		return $out;
	}

	/**
	 * Snapshot for the engine: requested keys plus price context and meta fields.
	 *
	 * @param \WC_Product $p    Product.
	 * @param string[]    $keys Keys needed by the ops.
	 * @param int         $seq  Ordinal in the job.
	 * @return array<string, mixed>
	 */
	public static function snapshot( \WC_Product $p, array $keys, int $seq = 1 ): array {
		$keys = array_unique( array_merge( $keys, array( 'regular_price', 'sale_price', 'sale_from', 'sale_to' ) ) );
		$snap = self::read( $p, $keys );

		$parent = $p->get_parent_id() ? wc_get_product( $p->get_parent_id() ) : null;
		$vars   = array(
			'id'            => $p->get_id(),
			'title'         => $p->get_name(),
			'sku'           => $p->get_sku(),
			'slug'          => $p->get_slug(),
			'regular_price' => $p->get_regular_price(),
			'sale_price'    => $p->get_sale_price(),
			'parent_id'     => $p->get_parent_id(),
			'parent_title'  => $parent ? $parent->get_name() : $p->get_name(),
			'parent_sku'    => $parent ? $parent->get_sku() : $p->get_sku(),
			'n'             => $seq,
		);
		foreach ( $p->get_attributes() as $tax => $attr ) {
			if ( is_string( $attr ) ) {
				$term                            = get_term_by( 'slug', $attr, $tax );
				$vars[ 'attribute:' . $tax ]     = $term ? $term->name : $attr;
			} elseif ( $attr instanceof \WC_Product_Attribute ) {
				$vars[ 'attribute:' . $tax ] = implode( ', ', $attr->is_taxonomy() ? wc_get_product_terms( $p->get_id(), $tax, array( 'fields' => 'names' ) ) : $attr->get_options() );
			}
		}

		// Hook: lumobulk/engine/snapshot. Filter the values the engine sees for a product.
		$snap = (array) apply_filters(
			'lumobulk/engine/snapshot',
			array_merge(
				$snap,
				array(
					'_type'   => $p->get_type(),
					'_frozen' => (bool) $p->get_meta( '_lumobulk_price_freeze', true ),
					'_vars'   => $vars,
					'_seq'    => $seq,
				)
			),
			$p
		);
		return $snap;
	}

	/**
	 * Read one column.
	 *
	 * @param \WC_Product          $p   Product.
	 * @param array<string, mixed> $col Column.
	 * @return mixed
	 */
	public static function get( \WC_Product $p, array $col ) {
		if ( isset( $col['get'] ) && is_callable( $col['get'] ) ) {
			return call_user_func( $col['get'], $p, $col );
		}
		$key = (string) $col['key'];
		switch ( $col['source'] ) {
			case 'computed':
				return self::computed( $p, $key );
			case 'meta':
				$val = $p->get_meta( (string) $col['meta_key'], true );
				return 'bool' === $col['type'] ? (bool) $val : ( is_scalar( $val ) ? (string) $val : $val );
			case 'taxonomy':
				if ( 'product_cat' === $col['taxonomy'] ) {
					return array_map( 'intval', $p->get_category_ids() );
				}
				if ( 'product_tag' === $col['taxonomy'] ) {
					return array_map( 'intval', $p->get_tag_ids() );
				}
				if ( ! taxonomy_exists( (string) $col['taxonomy'] ) ) {
					return array();
				}
				$ids = wp_get_object_terms( $p->get_id(), (string) $col['taxonomy'], array( 'fields' => 'ids' ) );
				return is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
			case 'attribute':
				return self::get_attribute( $p, (string) $col['taxonomy'] );
			case 'image_alt':
				$img = $p->get_image_id();
				return $img ? (string) get_post_meta( $img, '_wp_attachment_image_alt', true ) : '';
		}

		$prop   = (string) $col['prop'];
		$getter = 'get_' . $prop;
		if ( ! is_callable( array( $p, $getter ) ) ) {
			return null;
		}
		$val = $p->{$getter}( 'edit' );
		switch ( $col['type'] ) {
			case 'date':
				return $val instanceof \WC_DateTime ? $val->date_i18n( 'Y-m-d' ) : '';
			case 'bool':
				return (bool) $val;
			case 'ids':
				return array_map( 'intval', (array) $val );
			case 'image':
				return (int) $val;
			case 'int':
				return null === $val || '' === $val ? '' : (string) (int) $val;
			case 'downloads':
				$out = array();
				foreach ( (array) $val as $d ) {
					if ( $d instanceof \WC_Product_Download ) {
						$out[] = array(
							'name' => $d->get_name(),
							'file' => $d->get_file(),
						);
					}
				}
				return $out;
			case 'enum':
				return null === $val ? '' : (string) $val;
		}
		return null === $val ? '' : ( is_scalar( $val ) ? (string) $val : $val );
	}

	/**
	 * Computed read-only values.
	 *
	 * @param \WC_Product $p   Product.
	 * @param string      $key Key.
	 * @return mixed
	 */
	private static function computed( \WC_Product $p, string $key ) {
		switch ( $key ) {
			case 'id':
				return $p->get_id();
			case 'type':
				return $p->get_type();
			case 'price':
				return (string) $p->get_price( 'edit' );
			case 'discount_percent':
				$r = (float) $p->get_regular_price( 'edit' );
				$s = $p->get_sale_price( 'edit' );
				return ( $r > 0 && '' !== $s ) ? (string) round( ( 1 - (float) $s / $r ) * 100, 1 ) : '';
			case 'date_modified':
				$d = $p->get_date_modified( 'edit' );
				return $d ? $d->date_i18n( 'Y-m-d H:i' ) : '';
		}
		return '';
	}

	/**
	 * Attribute term ids of a product or the selected term of a variation.
	 *
	 * @param \WC_Product $p   Product.
	 * @param string      $tax Taxonomy.
	 * @return int[]
	 */
	private static function get_attribute( \WC_Product $p, string $tax ): array {
		if ( $p->is_type( 'variation' ) ) {
			$vals = $p->get_variation_attributes( false );
			$slug = (string) ( $vals[ $tax ] ?? '' );
			if ( '' === $slug ) {
				return array();
			}
			$term = get_term_by( 'slug', $slug, $tax );
			return $term ? array( (int) $term->term_id ) : array();
		}
		$attrs = $p->get_attributes( 'edit' );
		if ( ! isset( $attrs[ $tax ] ) || ! $attrs[ $tax ] instanceof \WC_Product_Attribute ) {
			return array();
		}
		return array_map( 'intval', $attrs[ $tax ]->get_options() );
	}

	/**
	 * Read settings that would otherwise be lost when a parent attribute is removed.
	 *
	 * @param \WC_Product $p   Product.
	 * @param string      $key Attribute column key.
	 * @return array{position: int, visible: bool, variation: bool}|null
	 */
	public static function attribute_settings( \WC_Product $p, string $key ): ?array {
		$col = Registry::get( $key );
		if ( 'attribute' !== ( $col['source'] ?? '' ) || $p->is_type( 'variation' ) ) {
			return null;
		}
		$attribute = $p->get_attributes( 'edit' )[ $col['taxonomy'] ] ?? null;
		if ( ! $attribute instanceof \WC_Product_Attribute ) {
			return null;
		}
		return array(
			'position'  => (int) $attribute->get_position(),
			'visible'   => (bool) $attribute->get_visible(),
			'variation' => (bool) $attribute->get_variation(),
		);
	}

	/**
	 * Apply changes to a product object (not saved). Returns callbacks to run after save.
	 *
	 * @param \WC_Product          $p                  Product.
	 * @param array<string, mixed> $changes            Key => value.
	 * @param int|null             $user_id            Initiating user for background writes.
	 * @param array<string, array> $attribute_settings Historic parent attribute settings by column.
	 * @return array<int, callable>
	 * @throws \RuntimeException On invalid values.
	 */
	public static function apply( \WC_Product $p, array $changes, ?int $user_id = null, array $attribute_settings = array() ): array {
		$after = array();
		foreach ( $changes as $key => $value ) {
			$col = Registry::get( (string) $key );
			if ( ! $col || ! empty( $col['read_only'] ) ) {
				continue;
			}
			if ( isset( $col['set'] ) && is_callable( $col['set'] ) ) {
				$cb = call_user_func( $col['set'], $p, $value, $col, $user_id );
				if ( is_callable( $cb ) ) {
					$after[] = $cb;
				}
				continue;
			}
			$cb = Writer::set( $p, $col, $value, $attribute_settings[ $key ] ?? array() );
			if ( is_callable( $cb ) ) {
				$after[] = $cb;
			}
		}
		return $after;
	}
}
