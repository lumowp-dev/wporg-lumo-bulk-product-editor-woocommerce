<?php
/**
 * Feature registry for this edition.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Every flag listed here ships and works. Filters may switch a flag off; unknown flags are always off.
 */
final class Features {

	/**
	 * Default flags for this edition.
	 *
	 * @return array<string, bool>
	 */
	public static function defaults(): array {
		return array(
			'grid'       => true,
			'bulk_ops'   => true,
			'preview'    => true,
			'history'    => true,
			'export_csv' => true,
			'seo_basic'  => true,
			'import'     => true,
		);
	}

	/**
	 * Filtered registry.
	 *
	 * @return array<string, bool>
	 */
	public static function all(): array {
		$defaults = self::defaults();

		// Hook: lumobulk/features. Filter the edition feature flags.
		$filtered = apply_filters( 'lumobulk/features', $defaults );
		if ( ! is_array( $filtered ) ) {
			$filtered = $defaults;
		}

		$out = array();
		foreach ( $defaults as $id => $on ) {
			$out[ $id ] = $on && ! empty( $filtered[ $id ] );
		}
		return $out;
	}

	/**
	 * Whether a feature is part of this edition and switched on.
	 *
	 * @param string $feature Feature id.
	 */
	public static function enabled( string $feature ): bool {
		$feature = sanitize_key( $feature );
		$all     = self::all();
		if ( empty( $all[ $feature ] ) ) {
			return false;
		}

		// Hook: lumobulk/feature_enabled. Filter one feature flag.
		return (bool) apply_filters( 'lumobulk/feature_enabled', true, $feature );
	}
}
