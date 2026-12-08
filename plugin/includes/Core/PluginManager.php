<?php
/**
 * Bootstrap and module wiring.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Core;

use LumoBulkEditorLite\Storage\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Boots every module in a fixed order once requirements are met.
 */
final class PluginManager {

	/**
	 * Singleton.
	 *
	 * @var PluginManager|null
	 */
	private static $instance = null;

	/**
	 * Booted module instances keyed by id.
	 *
	 * @var array<string, object>
	 */
	private $modules = array();

	/**
	 * Get the instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register the entry hooks.
	 */
	private function __construct() {
		add_action( 'before_woocommerce_init', array( $this, 'declare_wc_compatibility' ) );
		add_action( 'plugins_loaded', array( $this, 'check_requirements' ), 20 );
		add_filter( 'plugin_action_links_' . LUMOBULK_LITE_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Declare HPOS and Cart/Checkout Blocks compatibility.
	 */
	public function declare_wc_compatibility(): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LUMOBULK_LITE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', LUMOBULK_LITE_FILE, true );
		}
	}

	/**
	 * Stop early with a notice when WooCommerce or PHP is missing.
	 */
	public function check_requirements(): void {
		if ( ! Requirements::met() ) {
			add_action( 'admin_notices', array( Requirements::class, 'render_notice' ) );
			return;
		}
		Installer::maybe_upgrade();
		add_action( 'init', array( $this, 'boot' ), 5 );
	}

	/**
	 * Boot modules.
	 */
	public function boot(): void {
		// Hook: lumobulk_init. Fires after translations load, before modules boot.
		do_action( 'lumobulk_init' );

		$modules = array(
			'capabilities' => '\LumoBulkEditorLite\Core\Capabilities',
			'rest'         => '\LumoBulkEditorLite\Rest\Router',
			'jobs'         => '\LumoBulkEditorLite\Jobs\Runner',
			'history'      => '\LumoBulkEditorLite\History\Retention',
			'compat'       => '\LumoBulkEditorLite\Compat\Loader',
		);

		if ( is_admin() ) {
			$modules['admin'] = '\LumoBulkEditorLite\Admin\AdminManager';
		}

		foreach ( $modules as $id => $class ) {
			$module = new $class();
			if ( method_exists( $module, 'boot' ) ) {
				$module->boot();
			}
			$this->modules[ $id ] = $module;

			// Hook: lumobulk/{module}/booted. Fires after each module boots.
			do_action( 'lumobulk/' . $id . '/booted', $module );
		}

		// Hook: lumobulk_booted. Fires once every module has booted.
		do_action( 'lumobulk_booted', $this );
	}

	/**
	 * Get a booted module.
	 *
	 * @param string $id Module id.
	 * @return object|null
	 */
	public function module( string $id ) {
		return $this->modules[ $id ] ?? null;
	}

	/**
	 * Settings and editor links on the Plugins screen.
	 *
	 * @param array<int|string, string> $links Links.
	 * @return array<int|string, string>
	 */
	public function add_plugin_action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . LUMOBULK_LITE_SLUG . '&view=settings' ) ),
				esc_html__( 'Settings', 'lumo-bulk-product-editor-woocommerce' )
			),
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . LUMOBULK_LITE_SLUG ) ),
				esc_html__( 'Open editor', 'lumo-bulk-product-editor-woocommerce' )
			)
		);
		return $links;
	}
}
