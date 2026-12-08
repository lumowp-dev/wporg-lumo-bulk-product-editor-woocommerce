<?php
/**
 * Column definitions.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Columns;

use LumoBulkEditorLite\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Every editable or visible product field with its type and rules.
 */
final class Registry {

	public const ALL_TYPES    = array( 'simple', 'variable', 'variation', 'grouped', 'external' );
	public const PRICED_TYPES = array( 'simple', 'variation', 'external' );

	/**
	 * Request cache.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static $cache = null;

	/**
	 * All columns keyed by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$cols = array();
		foreach ( self::core() as $col ) {
			$cols[ $col['key'] ] = self::normalize( $col );
		}
		foreach ( self::attribute_columns() as $col ) {
			$cols[ $col['key'] ] = self::normalize( $col );
		}

		// Hook: lumobulk/columns/registry. Filter the column registry (key => definition).
		$filtered = apply_filters( 'lumobulk/columns/registry', $cols );
		if ( is_array( $filtered ) ) {
			$cols = array();
			foreach ( $filtered as $key => $col ) {
				if ( is_array( $col ) && ! empty( $col['key'] ) ) {
					$cols[ (string) $col['key'] ] = self::normalize( $col );
				}
			}
		}

		// Hook: lumobulk/columns/registered. Fires after the registry is built.
		do_action( 'lumobulk/columns/registered', $cols );

		self::$cache = $cols;
		return $cols;
	}

	/**
	 * One column.
	 *
	 * @param string $key Key.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $key ): ?array {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Reset cache.
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Definitions for the engine (type, applies_to, options, read_only, decimals).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function engine_fields(): array {
		$out = array();
		foreach ( self::all() as $key => $col ) {
			$out[ $key ] = array(
				'type'       => $col['type'],
				'applies_to' => $col['applies_to'],
				'options'    => $col['options'],
				'read_only'  => $col['read_only'],
				'decimals'   => $col['decimals'],
			);
		}
		return $out;
	}

	/**
	 * Columns for the client, respecting role limits.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_client(): array {
		$limits = Capabilities::column_limits();
		$out    = array();
		foreach ( self::all() as $key => $col ) {
			if ( in_array( $key, $limits['hidden'], true ) ) {
				continue;
			}
			if ( ! $col['read_only'] && ! Capabilities::can_write_field( $key ) ) {
				$col['read_only'] = true;
			}
			unset( $col['get'], $col['set'] );
			$out[] = $col;
		}
		return $out;
	}

	/**
	 * Fill defaults.
	 *
	 * @param array<string, mixed> $col Column.
	 * @return array<string, mixed>
	 */
	private static function normalize( array $col ): array {
		$col = array_merge(
			array(
				'label'      => $col['key'],
				'group'      => 'other',
				'type'       => 'text',
				'source'     => 'prop',
				'prop'       => $col['key'],
				'meta_key'   => '',
				'taxonomy'   => '',
				'applies_to' => array(),
				'read_only'  => false,
				'options'    => array(),
				'decimals'   => null,
				'width'      => 140,
				'filterable' => true,
				'sortable'   => false,
				'default'    => false,
				'help'       => '',
			),
			$col
		);
		$col['ops'] = self::ops_for( (string) $col['type'] );
		return $col;
	}

	/**
	 * Allowed op codes per type (for the client).
	 *
	 * @param string $type Type.
	 * @return string[]
	 */
	public static function ops_for( string $type ): array {
		switch ( $type ) {
			case 'price':
				return array( 'set', 'increase_percent', 'decrease_percent', 'increase_fixed', 'decrease_fixed', 'from_regular_minus_percent', 'from_regular_minus_fixed', 'from_sale_plus_percent', 'from_sale_plus_fixed', 'multiply', 'copy_from_field', 'clear' );
			case 'number':
			case 'int':
				return array( 'set', 'increase_fixed', 'decrease_fixed', 'increase_percent', 'decrease_percent', 'clear' );
			case 'text':
			case 'html':
				return array( 'set', 'prepend', 'append', 'replace', 'case_upper', 'case_lower', 'case_title', 'case_first', 'template', 'clear' );
			case 'enum':
			case 'bool':
				return array( 'set' );
			case 'terms':
				return array( 'add', 'remove', 'replace', 'set', 'create_and_add', 'clear' );
			case 'ids':
				return array( 'add', 'add_start', 'remove', 'set', 'clear' );
			case 'downloads':
				return array( 'add', 'remove', 'set', 'clear' );
			case 'date':
				return array( 'set', 'shift_days', 'clear' );
			case 'image':
				return array( 'set', 'from_url', 'clear' );
		}
		return array();
	}

	/**
	 * Core product columns.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function core(): array {
		$priced   = self::PRICED_TYPES;
		$physical = array( 'simple', 'variable', 'variation' );
		$stock    = array( 'instock' => __( 'In stock', 'lumo-bulk-product-editor-woocommerce' ), 'outofstock' => __( 'Out of stock', 'lumo-bulk-product-editor-woocommerce' ), 'onbackorder' => __( 'On backorder', 'lumo-bulk-product-editor-woocommerce' ) );
		$tax      = array( '' => __( 'Standard', 'lumo-bulk-product-editor-woocommerce' ) );
		if ( class_exists( '\WC_Tax' ) ) {
			foreach ( \WC_Tax::get_tax_class_slugs() as $slug ) {
				$tax[ $slug ] = ucwords( str_replace( '-', ' ', $slug ) );
			}
		}
		$shipping = array( '0' => __( 'No shipping class', 'lumo-bulk-product-editor-woocommerce' ) );
		foreach ( get_terms( array( 'taxonomy' => 'product_shipping_class', 'hide_empty' => false ) ) as $term ) {
			if ( $term instanceof \WP_Term ) {
				$shipping[ (string) $term->term_id ] = $term->name;
			}
		}

		return array(
			array( 'key' => 'id', 'label' => __( 'ID', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'general', 'type' => 'int', 'source' => 'computed', 'read_only' => true, 'width' => 80, 'default' => true, 'sortable' => true ),
			array( 'key' => 'image', 'label' => __( 'Image', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'images', 'type' => 'image', 'prop' => 'image_id', 'width' => 64, 'default' => true, 'filterable' => false ),
			array( 'key' => 'name', 'label' => __( 'Name', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'general', 'type' => 'text', 'width' => 280, 'default' => true, 'sortable' => true, 'applies_to' => array( 'simple', 'variable', 'grouped', 'external' ) ),
			array( 'key' => 'sku', 'label' => __( 'SKU', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'general', 'type' => 'text', 'width' => 140, 'default' => true, 'sortable' => true ),
			array( 'key' => 'type', 'label' => __( 'Type', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'general', 'type' => 'enum', 'source' => 'computed', 'read_only' => true, 'width' => 110, 'default' => true, 'options' => array( 'simple' => __( 'Simple', 'lumo-bulk-product-editor-woocommerce' ), 'variable' => __( 'Variable', 'lumo-bulk-product-editor-woocommerce' ), 'variation' => __( 'Variation', 'lumo-bulk-product-editor-woocommerce' ), 'grouped' => __( 'Grouped', 'lumo-bulk-product-editor-woocommerce' ), 'external' => __( 'External', 'lumo-bulk-product-editor-woocommerce' ) ) ),
			array( 'key' => 'regular_price', 'label' => __( 'Regular price', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'price', 'type' => 'price', 'applies_to' => $priced, 'width' => 140, 'default' => true, 'sortable' => true ),
			array( 'key' => 'sale_price', 'label' => __( 'Sale price', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'price', 'type' => 'price', 'applies_to' => $priced, 'width' => 140, 'default' => true, 'sortable' => true ),
			array( 'key' => 'sale_from', 'label' => __( 'Sale starts', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'price', 'type' => 'date', 'prop' => 'date_on_sale_from', 'applies_to' => $priced, 'width' => 130 ),
			array( 'key' => 'sale_to', 'label' => __( 'Sale ends', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'price', 'type' => 'date', 'prop' => 'date_on_sale_to', 'applies_to' => $priced, 'width' => 130 ),
			array( 'key' => 'price', 'label' => __( 'Current price', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'price', 'type' => 'price', 'source' => 'computed', 'read_only' => true, 'width' => 130 ),
			array( 'key' => 'discount_percent', 'label' => __( 'Discount %', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'price', 'type' => 'number', 'source' => 'computed', 'read_only' => true, 'width' => 100 ),
			array( 'key' => 'stock_status', 'label' => __( 'Stock status', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'stock', 'type' => 'enum', 'options' => $stock, 'width' => 130, 'default' => true, 'applies_to' => $physical ),
			array( 'key' => 'manage_stock', 'label' => __( 'Track stock', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'stock', 'type' => 'bool', 'width' => 100, 'applies_to' => $physical ),
			array( 'key' => 'stock_quantity', 'label' => __( 'Stock', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'stock', 'type' => 'int', 'width' => 100, 'default' => true, 'sortable' => true, 'applies_to' => $physical ),
			array( 'key' => 'backorders', 'label' => __( 'Backorders', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'stock', 'type' => 'enum', 'options' => array( 'no' => __( 'Do not allow', 'lumo-bulk-product-editor-woocommerce' ), 'notify' => __( 'Allow, notify customer', 'lumo-bulk-product-editor-woocommerce' ), 'yes' => __( 'Allow', 'lumo-bulk-product-editor-woocommerce' ) ), 'width' => 140, 'applies_to' => $physical ),
			array( 'key' => 'low_stock_amount', 'label' => __( 'Low stock alert at', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'stock', 'type' => 'int', 'width' => 120, 'applies_to' => $physical ),
			array( 'key' => 'sold_individually', 'label' => __( 'Limit one per order', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'stock', 'type' => 'bool', 'width' => 120, 'applies_to' => array( 'simple', 'variable' ) ),
			array( 'key' => 'weight', 'label' => __( 'Weight', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'shipping', 'type' => 'number', 'width' => 90, 'applies_to' => $physical ),
			array( 'key' => 'length', 'label' => __( 'Length', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'shipping', 'type' => 'number', 'width' => 90, 'applies_to' => $physical ),
			array( 'key' => 'width', 'label' => __( 'Width', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'shipping', 'type' => 'number', 'width' => 90, 'applies_to' => $physical ),
			array( 'key' => 'height', 'label' => __( 'Height', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'shipping', 'type' => 'number', 'width' => 90, 'applies_to' => $physical ),
			array( 'key' => 'shipping_class', 'label' => __( 'Shipping class', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'shipping', 'type' => 'enum', 'prop' => 'shipping_class_id', 'options' => $shipping, 'width' => 140, 'applies_to' => $physical ),
			array( 'key' => 'tax_status', 'label' => __( 'Tax status', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'shipping', 'type' => 'enum', 'options' => array( 'taxable' => __( 'Taxable', 'lumo-bulk-product-editor-woocommerce' ), 'shipping' => __( 'Shipping only', 'lumo-bulk-product-editor-woocommerce' ), 'none' => __( 'None', 'lumo-bulk-product-editor-woocommerce' ) ), 'width' => 120, 'applies_to' => array( 'simple', 'variable', 'external' ) ),
			array( 'key' => 'tax_class', 'label' => __( 'Tax class', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'shipping', 'type' => 'enum', 'options' => $tax, 'width' => 120 ),
			array( 'key' => 'categories', 'label' => __( 'Categories', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'terms', 'type' => 'terms', 'source' => 'taxonomy', 'taxonomy' => 'product_cat', 'width' => 200, 'default' => true, 'applies_to' => array( 'simple', 'variable', 'grouped', 'external' ) ),
			array( 'key' => 'tags', 'label' => __( 'Tags', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'terms', 'type' => 'terms', 'source' => 'taxonomy', 'taxonomy' => 'product_tag', 'width' => 180, 'applies_to' => array( 'simple', 'variable', 'grouped', 'external' ) ),
			array( 'key' => 'brands', 'label' => __( 'Brands', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'terms', 'type' => 'terms', 'source' => 'taxonomy', 'taxonomy' => 'product_brand', 'width' => 160, 'applies_to' => array( 'simple', 'variable', 'grouped', 'external' ) ),
			array( 'key' => 'status', 'label' => __( 'Status', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'general', 'type' => 'enum', 'options' => array( 'publish' => __( 'Published', 'lumo-bulk-product-editor-woocommerce' ), 'draft' => __( 'Draft', 'lumo-bulk-product-editor-woocommerce' ), 'pending' => __( 'Pending review', 'lumo-bulk-product-editor-woocommerce' ), 'private' => __( 'Private', 'lumo-bulk-product-editor-woocommerce' ) ), 'width' => 120, 'default' => true ),
			array( 'key' => 'featured', 'label' => __( 'Featured', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'general', 'type' => 'bool', 'width' => 90, 'applies_to' => array( 'simple', 'variable', 'grouped', 'external' ) ),
			array( 'key' => 'catalog_visibility', 'label' => __( 'Catalog visibility', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'general', 'type' => 'enum', 'options' => array( 'visible' => __( 'Shop and search', 'lumo-bulk-product-editor-woocommerce' ), 'catalog' => __( 'Shop only', 'lumo-bulk-product-editor-woocommerce' ), 'search' => __( 'Search only', 'lumo-bulk-product-editor-woocommerce' ), 'hidden' => __( 'Hidden', 'lumo-bulk-product-editor-woocommerce' ) ), 'width' => 140, 'applies_to' => array( 'simple', 'variable', 'grouped', 'external' ) ),
			array( 'key' => 'menu_order', 'label' => __( 'Sort order', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'general', 'type' => 'int', 'width' => 90 ),
			array( 'key' => 'slug', 'label' => __( 'Slug', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'general', 'type' => 'text', 'width' => 180, 'applies_to' => array( 'simple', 'variable', 'grouped', 'external' ) ),
			array( 'key' => 'short_description', 'label' => __( 'Short description', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'content', 'type' => 'html', 'width' => 240, 'applies_to' => array( 'simple', 'variable', 'grouped', 'external' ) ),
			array( 'key' => 'description', 'label' => __( 'Description', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'content', 'type' => 'html', 'width' => 240 ),
			array( 'key' => 'purchase_note', 'label' => __( 'Purchase note', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'content', 'type' => 'text', 'width' => 200, 'applies_to' => array( 'simple', 'variable', 'external' ) ),
			array( 'key' => 'reviews_allowed', 'label' => __( 'Reviews on', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'content', 'type' => 'bool', 'width' => 100, 'applies_to' => array( 'simple', 'variable', 'grouped', 'external' ) ),
			array( 'key' => 'gallery', 'label' => __( 'Gallery', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'images', 'type' => 'ids', 'prop' => 'gallery_image_ids', 'width' => 150, 'filterable' => false, 'applies_to' => array( 'simple', 'variable', 'grouped', 'external' ) ),
			array( 'key' => 'image_alt', 'label' => __( 'Image alt text', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'images', 'type' => 'text', 'source' => 'image_alt', 'width' => 180, 'filterable' => false ),
			array( 'key' => 'upsells', 'label' => __( 'Upsells', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'linked', 'type' => 'ids', 'prop' => 'upsell_ids', 'width' => 150, 'filterable' => false, 'applies_to' => array( 'simple', 'variable', 'grouped', 'external' ) ),
			array( 'key' => 'cross_sells', 'label' => __( 'Cross-sells', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'linked', 'type' => 'ids', 'prop' => 'cross_sell_ids', 'width' => 150, 'filterable' => false, 'applies_to' => array( 'simple', 'variable' ) ),
			array( 'key' => 'virtual', 'label' => __( 'Virtual', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'downloads', 'type' => 'bool', 'width' => 90, 'applies_to' => array( 'simple', 'variation' ) ),
			array( 'key' => 'downloadable', 'label' => __( 'Downloadable', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'downloads', 'type' => 'bool', 'width' => 110, 'applies_to' => array( 'simple', 'variation' ) ),
			array( 'key' => 'downloads', 'label' => __( 'Download files', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'downloads', 'type' => 'downloads', 'width' => 180, 'filterable' => false, 'applies_to' => array( 'simple', 'variation' ) ),
			array( 'key' => 'download_limit', 'label' => __( 'Download limit', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'downloads', 'type' => 'int', 'width' => 110, 'applies_to' => array( 'simple', 'variation' ) ),
			array( 'key' => 'download_expiry', 'label' => __( 'Download expiry (days)', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'downloads', 'type' => 'int', 'width' => 130, 'applies_to' => array( 'simple', 'variation' ) ),
			array( 'key' => 'date_created', 'label' => __( 'Created', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'general', 'type' => 'date', 'width' => 130, 'sortable' => true ),
			array( 'key' => 'date_modified', 'label' => __( 'Last changed', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'general', 'type' => 'date', 'source' => 'computed', 'read_only' => true, 'width' => 140, 'sortable' => true ),
			array( 'key' => 'price_freeze', 'label' => __( 'Lock price', 'lumo-bulk-product-editor-woocommerce' ), 'group' => 'price', 'type' => 'bool', 'source' => 'meta', 'meta_key' => '_lumobulk_price_freeze', 'width' => 100, 'help' => __( 'Bulk price changes skip products with a locked price.', 'lumo-bulk-product-editor-woocommerce' ) ),
		);
	}

	/**
	 * One column per global attribute.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function attribute_columns(): array {
		$out = array();
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return $out;
		}
		foreach ( wc_get_attribute_taxonomies() as $attr ) {
			$tax   = wc_attribute_taxonomy_name( $attr->attribute_name );
			$out[] = array(
				'key'      => 'attr_' . $tax,
				'label'    => $attr->attribute_label,
				'group'    => 'attributes',
				'type'     => 'terms',
				'source'   => 'attribute',
				'taxonomy' => $tax,
				'width'    => 160,
			);
		}
		return $out;
	}
}
