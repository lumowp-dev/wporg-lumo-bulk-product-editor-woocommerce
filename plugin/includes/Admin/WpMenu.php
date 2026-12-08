<?php
/**
 * Lumo WP parent menu for this plugin only.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the shared Lumo WP parent when needed, then this plugin's submenu.
 */
final class WpMenu {

	public const PARENT_SLUG = 'lumo-wp';

	/**
	 * Queued submenu args.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static $submenus = array();

	/**
	 * Whether admin_menu is hooked.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Queue a submenu under Lumo WP.
	 *
	 * @param array<string, mixed> $args Args.
	 */
	public static function add_submenu( array $args ): void {
		$args = wp_parse_args(
			$args,
			array(
				'page_title' => '',
				'menu_title' => '',
				'capability' => 'manage_options',
				'menu_slug'  => '',
				'callback'   => '__return_null',
			)
		);
		self::$submenus[] = $args;
		if ( ! self::$hooked ) {
			add_action( 'admin_menu', array( __CLASS__, 'build_menu' ), 99 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_menu_assets' ) );
			self::$hooked = true;
		}
	}

	/**
	 * Menu icon assets.
	 */
	public static function enqueue_menu_assets(): void {
		wp_enqueue_style( 'lumo-bulk-editor-admin-menu', LUMOBULK_LITE_URL . 'assets/css/admin/lumo-wp-menu.css', array(), LUMOBULK_LITE_VERSION );
		wp_enqueue_script( 'lumo-bulk-editor-admin-menu', LUMOBULK_LITE_URL . 'assets/js/admin/lumo-wp-menu.js', array(), LUMOBULK_LITE_VERSION, true );
	}

	/**
	 * Build parent (if missing) and submenus.
	 */
	public static function build_menu(): void {
		if ( ! self::parent_exists() ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- add_menu_page() needs a data URI so the icon can be recolored per state.
			$icon = 'data:image/svg+xml;base64,' . base64_encode(
				'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">'
				. '<path fill="#8b5cf6" d="M5 1h10a4 4 0 0 1 4 4v10a4 4 0 0 1-4 4H5a4 4 0 0 1-4-4V5a4 4 0 0 1 4-4Zm0 2A2 2 0 0 0 3 5v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2Z"/>'
				. '<path fill="#8b5cf6" d="M7 5v10h6.5v-2.2H9.2V5Z"/>'
				. '</svg>'
			);
			add_menu_page( 'Lumo WP', 'Lumo WP', 'edit_products', self::PARENT_SLUG, array( __CLASS__, 'redirect_to_first' ), $icon, 58 );
		}

		usort(
			self::$submenus,
			static function ( $a, $b ) {
				return strcasecmp( (string) $a['menu_title'], (string) $b['menu_title'] );
			}
		);
		foreach ( self::$submenus as $sub ) {
			add_submenu_page( self::PARENT_SLUG, $sub['page_title'], $sub['menu_title'], $sub['capability'], $sub['menu_slug'], $sub['callback'] );
		}
		remove_submenu_page( self::PARENT_SLUG, self::PARENT_SLUG );
	}

	/**
	 * Whether another Lumo plugin already registered the parent.
	 */
	private static function parent_exists(): bool {
		global $admin_page_hooks, $menu;
		if ( isset( $admin_page_hooks[ self::PARENT_SLUG ] ) ) {
			return true;
		}
		if ( is_array( $menu ) ) {
			foreach ( $menu as $item ) {
				if ( isset( $item[2] ) && self::PARENT_SLUG === $item[2] ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Fallback parent callback.
	 */
	public static function redirect_to_first(): void {
		if ( ! empty( self::$submenus ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::$submenus[0]['menu_slug'] ) );
			exit;
		}
		wp_die( esc_html__( 'No Lumo plugins are currently active.', 'lumo-bulk-product-editor-woocommerce' ) );
	}

	/**
	 * Hook suffix for this plugin's screen.
	 *
	 * @param string $menu_slug Menu slug.
	 */
	public static function get_hook_suffix( string $menu_slug ): string {
		return self::PARENT_SLUG . '_page_' . $menu_slug;
	}
}
