<?php
/**
 * Plugin capabilities and access checks.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Core;

use LumoBulkEditorLite\Compat\Aioseo;

defined( 'ABSPATH' ) || exit;

/**
 * Custom capabilities layered on top of WooCommerce edit_products.
 */
final class Capabilities {

	public const USE_EDITOR      = 'lumobulk_use_editor';
	public const EDIT_PRICES     = 'lumobulk_edit_prices';
	public const EDIT_STOCK      = 'lumobulk_edit_stock';
	public const RUN_JOBS        = 'lumobulk_run_jobs';
	public const DELETE_PRODUCTS = 'lumobulk_delete_products';
	public const UNDO            = 'lumobulk_undo';
	public const IMPORT          = 'lumobulk_import';
	public const MANAGE_SETTINGS = 'lumobulk_manage_settings';

	/**
	 * All capabilities.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array(
			self::USE_EDITOR,
			self::EDIT_PRICES,
			self::EDIT_STOCK,
			self::RUN_JOBS,
			self::DELETE_PRODUCTS,
			self::UNDO,
			self::IMPORT,
			self::MANAGE_SETTINGS,
		);
	}

	/**
	 * Module boot.
	 */
	public function boot(): void {
		// Administrators always keep full access, even if a role editor removed a cap by mistake.
		add_filter( 'user_has_cap', array( $this, 'grant_admins' ), 10, 3 );
	}

	/**
	 * Grant all plugin caps to users who can manage options.
	 *
	 * @param array<string, bool> $allcaps All caps.
	 * @param string[]            $caps    Requested caps.
	 * @param array<int, mixed>   $args    Args.
	 * @return array<string, bool>
	 */
	public function grant_admins( array $allcaps, array $caps, array $args ): array {
		unset( $args );
		if ( empty( $allcaps['manage_options'] ) ) {
			return $allcaps;
		}
		foreach ( $caps as $cap ) {
			if ( 0 === strpos( (string) $cap, 'lumobulk_' ) ) {
				$allcaps[ $cap ] = true;
			}
		}
		return $allcaps;
	}

	/**
	 * Add caps to default roles on activation.
	 */
	public static function install(): void {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all() as $cap ) {
				$admin->add_cap( $cap );
			}
		}
		$manager = get_role( 'shop_manager' );
		if ( $manager ) {
			foreach ( self::all() as $cap ) {
				if ( self::MANAGE_SETTINGS !== $cap ) {
					$manager->add_cap( $cap );
				}
			}
		}
	}

	/**
	 * Whether the current user has a plugin capability.
	 *
	 * @param string $cap     Capability.
	 * @param string $context Context label passed to the filter.
	 */
	public static function can( string $cap, string $context = '' ): bool {
		if ( ! current_user_can( 'edit_products' ) ) {
			return false;
		}

		// Hook: lumobulk/capability. Filter the capability required in a context.
		$required = (string) apply_filters( 'lumobulk/capability', $cap, $context );

		return current_user_can( $required );
	}

	/**
	 * Column keys hidden or read-only for the current user. Access follows the capabilities above.
	 *
	 * @return array{hidden: string[], readonly: string[]}
	 */
	public static function column_limits(): array {
		return array(
			'hidden'   => array(),
			'readonly' => array(),
		);
	}

	/**
	 * Capability a field write needs, besides run_jobs/use_editor.
	 *
	 * @param string $field_key Column key.
	 */
	public static function field_cap( string $field_key ): string {
		$price = array( 'regular_price', 'sale_price', 'sale_from', 'sale_to', 'cost', 'base_price', 'base_currency', 'price_freeze' );
		$stock = array( 'stock_quantity', 'stock_status', 'manage_stock', 'backorders', 'low_stock_amount' );
		if ( in_array( $field_key, $price, true ) || 0 === strpos( $field_key, 'wholesale_' ) ) {
			return self::EDIT_PRICES;
		}
		if ( in_array( $field_key, $stock, true ) ) {
			return self::EDIT_STOCK;
		}
		return self::USE_EDITOR;
	}

	/**
	 * Whether the current user may write a field.
	 *
	 * @param string $field_key Column key.
	 */
	public static function can_write_field( string $field_key ): bool {
		if ( Aioseo::TITLE_COLUMN === $field_key && ! Aioseo::can_edit() ) {
			return false;
		}

		$limits = self::column_limits();
		if ( in_array( $field_key, $limits['hidden'], true ) || in_array( $field_key, $limits['readonly'], true ) ) {
			return false;
		}
		return self::can( self::field_cap( $field_key ), 'field:' . $field_key );
	}
}
