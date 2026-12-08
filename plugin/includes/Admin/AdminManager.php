<?php
/**
 * Admin menu, assets and screens.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Admin;

use LumoBulkEditorLite\Core\Capabilities;
use LumoBulkEditorLite\Core\Features;
use LumoBulkEditorLite\Core\Helper;
use LumoBulkEditorLite\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Bulk Editor screen and loads assets on it only.
 */
final class AdminManager {

	/**
	 * Module boot.
	 */
	public function boot(): void {
		WpMenu::add_submenu(
			array(
				'page_title' => __( 'Lumo Bulk Product Editor for WooCommerce', 'lumo-bulk-product-editor-woocommerce' ),
				'menu_title' => __( 'Bulk Editor', 'lumo-bulk-product-editor-woocommerce' ),
				'capability' => 'edit_products',
				'menu_slug'  => LUMOBULK_LITE_SLUG,
				'callback'   => array( $this, 'render' ),
			)
		);
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'in_admin_header', array( $this, 'suppress_admin_notices' ), 1000 );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );

		// Hook: lumobulk/admin/booted. Fires after admin components register.
		do_action( 'lumobulk/admin/booted' );
	}

	/**
	 * App views shown in the nav rail.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function views(): array {
		$views = array(
			'quick'     => array(
				'label' => __( 'Quick Tasks', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dashicons-lightbulb',
				'meta'  => __( 'Guided changes', 'lumo-bulk-product-editor-woocommerce' ),
				'desc'  => __( 'Pick a common job, choose the products, and review every change before it is saved.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'sheet'     => array(
				'label' => __( 'Spreadsheet', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dashicons-editor-table',
				'meta'  => __( 'Edit in grid', 'lumo-bulk-product-editor-woocommerce' ),
				'desc'  => __( 'Edit products and variations like a spreadsheet: click a cell, paste from Excel, save when ready.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'history'   => array(
				'label' => __( 'History', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dashicons-backup',
				'meta'  => __( 'Undo anything', 'lumo-bulk-product-editor-woocommerce' ),
				'desc'  => __( 'Every change is recorded. Undo a whole job, one product, or a single field.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'io'        => array(
				'label' => __( 'Import & Export', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dashicons-database-export',
				'meta'  => __( 'CSV files', 'lumo-bulk-product-editor-woocommerce' ),
				'desc'  => __( 'Export any selection to CSV, or update prices and stock from a CSV file with a dry run first.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'settings'  => array(
				'label' => __( 'Settings', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dashicons-admin-settings',
				'meta'  => __( 'Defaults & safety', 'lumo-bulk-product-editor-woocommerce' ),
				'desc'  => __( 'Choose defaults, safety limits and integrations.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			'pro'       => array(
				'label' => __( 'Pro features', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dashicons-star-filled',
				'meta'  => __( 'Full edition', 'lumo-bulk-product-editor-woocommerce' ),
				'desc'  => __( 'Tools that come with Lumo Bulk Editor Pro, for stores that run pricing on autopilot.', 'lumo-bulk-product-editor-woocommerce' ),
			),
		);

		// Hook: lumobulk/admin/views. Filter the app views in the nav rail.
		return (array) apply_filters( 'lumobulk/admin/views', $views );
	}

	/**
	 * Settings sub-tabs.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function settings_tabs(): array {
		$tabs = array(
			'general'       => array(
				'label' => __( 'General', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dashicons-admin-generic',
			),
			'performance'   => array(
				'label' => __( 'Performance', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dashicons-performance',
			),
			'safety'        => array(
				'label' => __( 'Safety', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dashicons-shield',
			),
			'integrations'  => array(
				'label' => __( 'Integrations', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dashicons-admin-plugins',
			),
			'tools'         => array(
				'label' => __( 'Tools', 'lumo-bulk-product-editor-woocommerce' ),
				'icon'  => 'dashicons-admin-tools',
			),
		);

		// Hook: lumobulk/admin/settings_tabs. Filter settings sub-tabs.
		return (array) apply_filters( 'lumobulk/admin/settings_tabs', $tabs );
	}

	/**
	 * Current view slug.
	 */
	public static function current_view(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'quick';
		$views = self::views();
		return isset( $views[ $view ] ) ? $view : 'quick';
	}

	/**
	 * Current settings tab.
	 */
	public static function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		$tabs = self::settings_tabs();
		return isset( $tabs[ $tab ] ) ? $tab : 'general';
	}

	/**
	 * Render the screen.
	 */
	public function render(): void {
		if ( ! Capabilities::can( Capabilities::USE_EDITOR, 'screen' ) ) {
			wp_die( esc_html__( 'You do not have permission to use the bulk editor.', 'lumo-bulk-product-editor-woocommerce' ) );
		}
		include LUMOBULK_LITE_PATH . 'includes/Admin/Views/Page.php';
	}

	/**
	 * Whether the current screen is ours.
	 *
	 * @param string $hook Hook suffix.
	 */
	private function is_our_screen( string $hook ): bool {
		return WpMenu::get_hook_suffix( LUMOBULK_LITE_SLUG ) === $hook || 'toplevel_page_' . LUMOBULK_LITE_SLUG === $hook;
	}

	/**
	 * Enqueue assets on our screen.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function enqueue( string $hook ): void {
		if ( ! $this->is_our_screen( $hook ) ) {
			return;
		}
		$v    = LUMOBULK_LITE_VERSION;
		$css  = LUMOBULK_LITE_URL . 'assets/css/admin/';
		$deps = array();
		foreach ( array( 'admin-base', 'admin-layout', 'admin-content', 'admin-rows', 'admin-forms', 'admin-buttons', 'admin-components', 'composer', 'composer-library', 'app-shell' ) as $file ) {
			wp_enqueue_style( 'lumobulk-' . $file, $css . $file . '.css', $deps, $v );
			$deps = array( 'lumobulk-admin-base' );
		}

		$view = self::current_view();
		wp_enqueue_script( 'lumobulk-admin-base', LUMOBULK_LITE_URL . 'assets/js/admin/admin-base.js', array( 'wp-api-fetch' ), $v, true );
		wp_localize_script( 'lumobulk-admin-base', 'lumobulkAdmin', $this->runtime_data() );

		if ( 'settings' === $view ) {
			$tab = self::current_tab();
			if ( file_exists( LUMOBULK_LITE_PATH . 'assets/css/admin/tab-' . $tab . '.css' ) ) {
				wp_enqueue_style( 'lumobulk-tab-' . $tab, $css . 'tab-' . $tab . '.css', array( 'lumobulk-admin-base' ), $v );
			}
			wp_enqueue_script( 'lumobulk-settings', LUMOBULK_LITE_URL . 'assets/js/admin/tab-settings.js', array( 'lumobulk-admin-base' ), $v, true );
			return;
		}
		if ( 'pro' === $view ) {
			wp_enqueue_style( 'lumobulk-pro-features', $css . 'pro-features.css', array( 'lumobulk-admin-base' ), $v );
			return;
		}

		$asset_file = LUMOBULK_LITE_PATH . 'build/index.asset.php';
		$asset      = file_exists( $asset_file ) ? include $asset_file : array(
			'dependencies' => array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ),
			'version'      => $v,
		);
		wp_enqueue_media();
		wp_enqueue_script( 'lumobulk-app', LUMOBULK_LITE_URL . 'build/index.js', array_merge( (array) $asset['dependencies'], array( 'lumobulk-admin-base' ) ), $asset['version'], true );
		if ( file_exists( LUMOBULK_LITE_PATH . 'build/index.css' ) ) {
			wp_enqueue_style( 'lumobulk-app', LUMOBULK_LITE_URL . 'build/index.css', array( 'lumobulk-admin-base' ), $asset['version'] );
		}
		wp_set_script_translations( 'lumobulk-app', LUMOBULK_LITE_SLUG, LUMOBULK_LITE_PATH . 'languages' );

		// Hook: lumobulk/admin/enqueue_assets. Fires after the app assets are enqueued.
		do_action( 'lumobulk/admin/enqueue_assets', $view );
	}

	/**
	 * Data passed to JS.
	 *
	 * @return array<string, mixed>
	 */
	private function runtime_data(): array {
		$features = Features::all();
		$data     = array(
			'restNamespace' => LUMOBULK_LITE_SLUG . '/v1',
			'restRoot'      => esc_url_raw( rest_url() ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'view'          => self::current_view(),
			'adminUrl'      => admin_url( 'admin.php?page=' . LUMOBULK_LITE_SLUG ),
			'features'      => $features,
			'rtl'           => Helper::is_rtl_locale(),
			'locale'        => determine_locale(),
			'settings'      => Settings::for_client(),
			'currency'      => array(
				'code'      => get_woocommerce_currency(),
				'symbol'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'decimals'  => wc_get_price_decimals(),
				'thousand'  => wc_get_price_thousand_separator(),
				'decimal'   => wc_get_price_decimal_separator(),
				'position'  => get_option( 'woocommerce_currency_pos', 'left' ),
			),
			'user'          => array(
				'id'       => get_current_user_id(),
				'tourDone' => (bool) get_user_meta( get_current_user_id(), 'lumobulk_tour_done', true ),
				'caps'     => array_values(
					array_filter(
						Capabilities::all(),
						static function ( $cap ) {
							return Capabilities::can( $cap, 'client' );
						}
					)
				),
			),
			'strings'       => array(
				'saving'      => __( 'Saving...', 'lumo-bulk-product-editor-woocommerce' ),
				'saved'       => __( 'Settings saved.', 'lumo-bulk-product-editor-woocommerce' ),
				'error'       => __( 'Something went wrong. Please try again.', 'lumo-bulk-product-editor-woocommerce' ),
				'serverError' => __( 'The server stopped with an error, so nothing was saved. Please try again. If it keeps happening, check the site error log or contact your host.', 'lumo-bulk-product-editor-woocommerce' ),
			),
		);

		// Hook: lumobulk/runtime_data. Filter data passed to the admin scripts.
		return (array) apply_filters( 'lumobulk/runtime_data', $data );
	}

	/**
	 * Hide third-party notices on our screen.
	 */
	public function suppress_admin_notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( LUMOBULK_LITE_SLUG !== $page ) {
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
	}

	/**
	 * Body class for our screen.
	 *
	 * @param string $classes Classes.
	 */
	public function body_class( string $classes ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( LUMOBULK_LITE_SLUG === $page ) {
			$classes .= ' lbe-screen lbe-view-' . self::current_view();
		}
		return $classes;
	}
}
