<?php
/**
 * Problem-finder filter presets.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Query;

use LumoBulkEditorLite\Engine\EngineException;

defined( 'ABSPATH' ) || exit;

/**
 * Built-in "find problems" filters.
 */
final class Presets {

	/**
	 * Preset list for the client.
	 *
	 * @return array<string, array{label: string, icon: string, help: string}>
	 */
	public static function all(): array {
		$list = array(
			'no_price'             => array(
				'label' => __( 'No price', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'money-alt',
				'help'  => __( 'Products and variations without a regular price. Shoppers cannot buy them.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'zero_price_variation' => array(
				'label' => __( 'Variations priced 0', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'warning',
				'help'  => __( 'Variations with an empty or zero price.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'no_image'             => array(
				'label' => __( 'No image', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'format-image',
				'help'  => __( 'Products without a featured image.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'negative_stock'       => array(
				'label' => __( 'Negative stock', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'chart-bar',
				'help'  => __( 'Stock below zero, usually from backorders.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'sale_above_regular'   => array(
				'label' => __( 'Sale not below regular', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'tag',
				'help'  => __( 'Sale price equal to or higher than the regular price.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'duplicate_sku'        => array(
				'label' => __( 'Duplicate SKU', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'admin-page',
				'help'  => __( 'SKUs used by more than one product.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'no_category'          => array(
				'label' => __( 'No category', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'category',
				'help'  => __( 'Products with no category or only the default one.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'missing_description'  => array(
				'label' => __( 'No description', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'text',
				'help'  => __( 'Products with neither a description nor a short description.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'out_of_stock'         => array(
				'label' => __( 'Out of stock', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dismiss',
				'help'  => __( 'Everything currently marked out of stock.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'on_sale'              => array(
				'label' => __( 'On sale now', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'megaphone',
				'help'  => __( 'Products and variations with an active sale price.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'missing_seo_meta'     => array(
				'label' => __( 'No SEO description', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'search',
				'help'  => __( 'Products without an SEO meta description.', 'lumo-bulk-product-editor-woocommerce' ),
			),
		);

		// Hook: lumobulk/filters/presets. Filter the problem-finder presets.
		return (array) apply_filters( 'lumobulk/filters/presets', $list );
	}

	/**
	 * SQL for a preset.
	 *
	 * @param string  $id Preset id.
	 * @param Builder $b  Builder.
	 * @throws EngineException On unknown presets.
	 */
	public static function sql( string $id, Builder $b ): string {
		global $wpdb;
		$reg    = $b->meta( '_regular_price' );
		$sale   = $b->meta( '_sale_price' );
		$priced = "(p.post_type = 'product_variation' OR EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tr.object_id = p.ID AND tt.taxonomy = 'product_type' AND t.slug IN ('simple','external')))";

		switch ( $id ) {
			case 'no_price':
				return "({$priced} AND ({$reg} IS NULL OR {$reg} = ''))";
			case 'zero_price_variation':
				return "(p.post_type = 'product_variation' AND ({$reg} IS NULL OR {$reg} = '' OR CAST({$reg} AS DECIMAL(20,6)) = 0))";
			case 'no_image':
				$thumb = $b->meta( '_thumbnail_id' );
				return "(p.post_type = 'product' AND ({$thumb} IS NULL OR {$thumb} = '' OR {$thumb} = '0'))";
			case 'negative_stock':
				return '(l.stock_quantity < 0)';
			case 'sale_above_regular':
				return "({$sale} IS NOT NULL AND {$sale} <> '' AND {$reg} <> '' AND CAST({$sale} AS DECIMAL(20,6)) >= CAST({$reg} AS DECIMAL(20,6)))";
			case 'duplicate_sku':
				return "(l.sku <> '' AND l.sku IN (SELECT d.sku FROM (SELECT sku FROM {$wpdb->prefix}wc_product_meta_lookup WHERE sku <> '' GROUP BY sku HAVING COUNT(*) > 1) d))";
			case 'no_category':
				$default = (int) get_option( 'default_product_cat', 0 );
				$has     = "EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = p.ID AND tt.taxonomy = 'product_cat' AND tt.term_id <> {$default})";
				return "(p.post_type = 'product' AND NOT {$has})";
			case 'missing_description':
				return "(p.post_type = 'product' AND p.post_content = '' AND p.post_excerpt = '')";
			case 'out_of_stock':
				return "(l.stock_status = 'outofstock')";
			case 'on_sale':
				return '(l.onsale = 1)';
			case 'missing_seo_meta':
				$yoast = $b->meta( '_yoast_wpseo_metadesc' );
				$rm    = $b->meta( 'rank_math_description' );
				return "(p.post_type = 'product' AND ({$yoast} IS NULL OR {$yoast} = '') AND ({$rm} IS NULL OR {$rm} = ''))";
		}

		// Hook: lumobulk/filters/preset_sql. Return SQL for a custom preset id.
		$sql = apply_filters( 'lumobulk/filters/preset_sql', '', $id, $b );
		if ( ! is_string( $sql ) || '' === $sql ) {
			throw new EngineException( 'filter_unknown_preset:' . $id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
		}
		return $sql;
	}
}
