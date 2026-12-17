<?php
/**
 * SEO plugin columns.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Yoast, Rank Math and Lumo Rank Rocket title/description/focus keyword.
 */
final class Seo {

	/**
	 * Register columns.
	 *
	 * @param array<string, array<string, mixed>> $cols Registry.
	 * @return array<string, array<string, mixed>>
	 */
	public static function columns( array $cols ): array {
		$sets = array();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$sets['yoast'] = array( 'Yoast', '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw' );
		}
		if ( class_exists( '\RankMath' ) ) {
			$sets['rankmath'] = array( 'Rank Math', 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' );
		}
		if ( defined( 'LRR_VERSION' ) ) {
			$sets['rankrocket'] = array( 'Rank Rocket', '_lrr_title', '_lrr_description', '_lrr_focus_keyword' );
		}
		$parents = array( 'simple', 'variable', 'grouped', 'external' );
		foreach ( $sets as $id => $set ) {
			$labels = array(
				1 => __( 'SEO title', 'lumo-bulk-product-editor-woocommerce' ),
				2 => __( 'SEO description', 'lumo-bulk-product-editor-woocommerce' ),
				3 => __( 'Focus keyword', 'lumo-bulk-product-editor-woocommerce' ),
			);
			$keys   = array(
				1 => 'seo_title',
				2 => 'seo_description',
				3 => 'seo_focus',
			);
			foreach ( $labels as $i => $label ) {
				$key          = $keys[ $i ] . '_' . $id;
				$cols[ $key ] = array(
					'key'        => $key,
					'label'      => $label . ' (' . $set[0] . ')',
					'group'      => 'seo',
					'type'       => 'text',
					'source'     => 'meta',
					'meta_key'   => $set[ $i ],
					'applies_to' => $parents,
					'width'      => 2 === $i ? 280 : 200,
				);
			}
		}
		if ( Aioseo::active() ) {
			$cols[ Aioseo::TITLE_COLUMN ] = array(
				'key'        => Aioseo::TITLE_COLUMN,
				'label'      => __( 'SEO title', 'lumo-bulk-product-editor-woocommerce' ) . ' (AIOSEO)',
				'group'      => 'seo',
				'type'       => 'text',
				'source'     => 'custom',
				'applies_to' => $parents,
				'width'      => 200,
				'filterable' => false,
				'help'       => __( 'Clear this field to use the default AIOSEO title.', 'lumo-bulk-product-editor-woocommerce' ),
				'get'        => array( Aioseo::class, 'title' ),
				'set'        => array( Aioseo::class, 'prepare_title' ),
			);
		}
		return $cols;
	}
}
