<?php
/**
 * Sets normalized values on WooCommerce product objects.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Columns;

defined( 'ABSPATH' ) || exit;

/**
 * One setter per column source. Anything that needs the saved ID returns a callback.
 */
final class Writer {

	/**
	 * Set one column.
	 *
	 * @param \WC_Product          $p                  Product.
	 * @param array<string, mixed> $col                Column.
	 * @param mixed                $value              Value.
	 * @param array<string, mixed> $attribute_settings Historic settings for a restored parent attribute.
	 * @return callable|null Callback to run after save.
	 * @throws \RuntimeException On invalid values.
	 */
	public static function set( \WC_Product $p, array $col, $value, array $attribute_settings = array() ): ?callable {
		switch ( $col['source'] ) {
			case 'meta':
				$meta_key = (string) $col['meta_key'];
				if ( 'bool' === $col['type'] ) {
					if ( $value ) {
						$p->update_meta_data( $meta_key, '1' );
					} else {
						$p->delete_meta_data( $meta_key );
					}
				} elseif ( '' === $value || null === $value ) {
					$p->delete_meta_data( $meta_key );
				} else {
					$p->update_meta_data( $meta_key, is_array( $value ) ? $value : (string) $value );
				}
				return null;
			case 'taxonomy':
				return self::set_terms( $p, (string) $col['taxonomy'], (array) $value );
			case 'attribute':
				return self::set_attribute( $p, (string) $col['taxonomy'], (array) $value, $attribute_settings );
			case 'image_alt':
				return static function ( \WC_Product $saved ) use ( $value ) {
					$img = $saved->get_image_id();
					if ( $img ) {
						update_post_meta( $img, '_wp_attachment_image_alt', sanitize_text_field( (string) $value ) );
					}
				};
		}

		$prop   = (string) $col['prop'];
		$setter = 'set_' . $prop;
		if ( ! is_callable( array( $p, $setter ) ) ) {
			throw new \RuntimeException( 'not_supported:' . $col['key'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
		}

		switch ( $col['type'] ) {
			case 'date':
				if ( '' === $value || null === $value ) {
					$p->{$setter}( null );
				} else {
					$value = (string) $value;
					if ( 'date_on_sale_to' === $prop && 10 === strlen( $value ) ) {
						$value .= ' 23:59:59';
					}
					$p->{$setter}( $value );
				}
				return null;
			case 'image':
				if ( is_string( $value ) && 0 === strpos( $value, 'url:' ) ) {
					$id = self::sideload( substr( $value, 4 ), $p->get_id() );
					$p->{$setter}( $id );
					return null;
				}
				$p->{$setter}( (int) $value );
				return null;
			case 'ids':
				$p->{$setter}( array_values( array_filter( array_map( 'intval', (array) $value ) ) ) );
				return null;
			case 'bool':
				$p->{$setter}( (bool) $value );
				return null;
			case 'downloads':
				$files = array();
				foreach ( (array) $value as $d ) {
					if ( is_array( $d ) && ! empty( $d['file'] ) ) {
						$files[] = array(
							'name' => (string) ( $d['name'] ?? basename( (string) $d['file'] ) ),
							'file' => esc_url_raw( (string) $d['file'] ),
						);
					}
				}
				$p->{$setter}( $files );
				return null;
			case 'int':
				$p->{$setter}( '' === $value || null === $value ? null : (int) $value );
				return null;
			case 'text':
				$value = (string) $value;
				if ( 'sku' === $prop && '' !== $value ) {
					$value = wc_clean( $value );
				} elseif ( 'slug' === $prop ) {
					$value = sanitize_title( $value );
				} else {
					$value = sanitize_text_field( $value );
				}
				$p->{$setter}( $value );
				return null;
			case 'html':
				$p->{$setter}( wp_kses_post( (string) $value ) );
				return null;
			case 'price':
				$p->{$setter}( '' === $value || null === $value ? '' : wc_format_decimal( (string) $value ) );
				return null;
			case 'number':
				$p->{$setter}( '' === $value || null === $value ? '' : wc_format_decimal( (string) $value ) );
				return null;
		}
		$p->{$setter}( is_scalar( $value ) ? (string) $value : $value );
		return null;
	}

	/**
	 * Resolve term ids and names (names are created).
	 *
	 * @param string            $taxonomy Taxonomy.
	 * @param array<int, mixed> $items    Ids or names.
	 * @return int[]
	 */
	public static function resolve_terms( string $taxonomy, array $items ): array {
		$ids = array();
		foreach ( $items as $item ) {
			if ( is_int( $item ) || ctype_digit( (string) $item ) ) {
				$ids[] = (int) $item;
				continue;
			}
			$name = sanitize_text_field( (string) $item );
			if ( '' === $name ) {
				continue;
			}
			$term = get_term_by( 'name', $name, $taxonomy );
			if ( ! $term ) {
				$created = wp_insert_term( $name, $taxonomy );
				if ( is_wp_error( $created ) ) {
					if ( isset( $created->error_data['term_exists'] ) ) {
						$ids[] = (int) $created->error_data['term_exists'];
					}
					continue;
				}
				$ids[] = (int) $created['term_id'];
			} else {
				$ids[] = (int) $term->term_id;
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Categories and tags go through the product object, other taxonomies after save.
	 *
	 * @param \WC_Product       $p        Product.
	 * @param string            $taxonomy Taxonomy.
	 * @param array<int, mixed> $value    Ids or names.
	 */
	private static function set_terms( \WC_Product $p, string $taxonomy, array $value ): ?callable {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			throw new \RuntimeException( 'taxonomy_missing:' . $taxonomy ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
		}
		$ids = self::resolve_terms( $taxonomy, $value );
		if ( 'product_cat' === $taxonomy ) {
			$p->set_category_ids( $ids );
			return null;
		}
		if ( 'product_tag' === $taxonomy ) {
			$p->set_tag_ids( $ids );
			return null;
		}
		return static function ( \WC_Product $saved ) use ( $taxonomy, $ids ) {
			wp_set_object_terms( $saved->get_id(), $ids, $taxonomy, false );
		};
	}

	/**
	 * Attribute terms on a parent product, or the single term of a variation.
	 *
	 * @param \WC_Product          $p                  Product.
	 * @param string               $taxonomy           Attribute taxonomy.
	 * @param array<int, mixed>    $value              Ids or names.
	 * @param array<string, mixed> $attribute_settings Historic settings for a restored parent attribute.
	 */
	private static function set_attribute( \WC_Product $p, string $taxonomy, array $value, array $attribute_settings ): ?callable {
		$ids = self::resolve_terms( $taxonomy, $value );

		if ( $p->is_type( 'variation' ) ) {
			$attrs = $p->get_attributes( 'edit' );
			if ( ! $ids ) {
				$attrs[ $taxonomy ] = '';
				$p->set_attributes( $attrs );
				return null;
			}
			$term = get_term( (int) $ids[0], $taxonomy );
			if ( ! $term instanceof \WP_Term ) {
				throw new \RuntimeException( 'term_missing' );
			}
			$attrs[ $taxonomy ] = $term->slug;
			$p->set_attributes( $attrs );
			$parent_id = $p->get_parent_id();
			return static function () use ( $parent_id, $taxonomy, $term ) {
				$parent = wc_get_product( $parent_id );
				if ( ! $parent ) {
					return;
				}
				$pattrs = $parent->get_attributes( 'edit' );
				if ( isset( $pattrs[ $taxonomy ] ) && $pattrs[ $taxonomy ] instanceof \WC_Product_Attribute ) {
					$opts = array_map( 'intval', $pattrs[ $taxonomy ]->get_options() );
					if ( ! in_array( (int) $term->term_id, $opts, true ) ) {
						$opts[] = (int) $term->term_id;
						$pattrs[ $taxonomy ] = clone $pattrs[ $taxonomy ];
						$pattrs[ $taxonomy ]->set_options( $opts );
						$parent->set_attributes( $pattrs );
						$parent->save();
					}
				}
			};
		}

		$attrs = $p->get_attributes( 'edit' );
		if ( ! $ids ) {
			unset( $attrs[ $taxonomy ] );
			$p->set_attributes( $attrs );
			return null;
		}
		if ( isset( $attrs[ $taxonomy ] ) && $attrs[ $taxonomy ] instanceof \WC_Product_Attribute ) {
			// Preserve the stored object so WooCommerce can detect changed options.
			$attr = clone $attrs[ $taxonomy ];
		} else {
			$attr = new \WC_Product_Attribute();
			$attr->set_id( wc_attribute_taxonomy_id_by_name( $taxonomy ) );
			$attr->set_name( $taxonomy );
			$attr->set_position( count( $attrs ) );
			$attr->set_visible( true );
			$attr->set_variation( false );
		}
		$attr->set_options( $ids );
		if ( $attribute_settings ) {
			$attr->set_position( $attribute_settings['position'] );
			$attr->set_visible( $attribute_settings['visible'] );
			$attr->set_variation( $attribute_settings['variation'] );
		}
		$attrs[ $taxonomy ] = $attr;
		$p->set_attributes( $attrs );
		return null;
	}

	/**
	 * Download an image URL into the media library.
	 *
	 * @param string $url     URL.
	 * @param int    $post_id Parent post.
	 * @throws \RuntimeException When the download fails.
	 */
	public static function sideload( string $url, int $post_id ): int {
		$url = esc_url_raw( $url );
		if ( ! wp_http_validate_url( $url ) ) {
			throw new \RuntimeException( 'invalid_url' );
		}
		$existing = attachment_url_to_postid( $url );
		if ( $existing ) {
			return (int) $existing;
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_sideload_image( $url, $post_id, null, 'id' );
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( 'image_download_failed' );
		}
		return (int) $id;
	}
}
