<?php
/**
 * Screen shell: header banner, sticky bar, nav rail, tab hero, content, toast.
 *
 * @package LumoBulkEditorLite
 */

use LumoBulkEditorLite\Admin\AdminManager;
use LumoBulkEditorLite\Core\Helper;

defined( 'ABSPATH' ) || exit;

$lumobulk_view    = AdminManager::current_view();
$lumobulk_views   = AdminManager::views();
$lumobulk_active  = $lumobulk_views[ $lumobulk_view ];
$lumobulk_is_rtl  = Helper::is_rtl_locale();
$lumobulk_mascot  = LUMOBULK_LITE_PATH . 'assets/images/mascot.png';
$lumobulk_has_img = file_exists( $lumobulk_mascot );
$lumobulk_rail    = isset( $_COOKIE['lumobulk_rail'] ) ? sanitize_key( wp_unslash( $_COOKIE['lumobulk_rail'] ) ) : '';
$lumobulk_folded  = '' === $lumobulk_rail ? 'sheet' === $lumobulk_view : '1' === $lumobulk_rail;
$lumobulk_classes = ( 'sheet' === $lumobulk_view ? ' lbe-is-sheet' : '' ) . ( $lumobulk_folded ? ' lbe-rail-collapsed' : '' );
?>
<div class="lbe-settings-wrap lbe-app-wrap<?php echo esc_attr( $lumobulk_classes ); ?>" <?php echo $lumobulk_is_rtl ? 'dir="rtl"' : ''; ?> data-view="<?php echo esc_attr( $lumobulk_view ); ?>">
	<div class="lbe-header-banner">
		<div class="lbe-header-content">
			<div class="lbe-header-left">
				<div class="lbe-plugin-mascot<?php echo $lumobulk_has_img ? '' : ' lbe-plugin-mascot--badge'; ?>" aria-hidden="true">
					<?php if ( $lumobulk_has_img ) : ?>
						<img class="lbe-plugin-mascot-img" src="<?php echo esc_url( LUMOBULK_LITE_URL . 'assets/images/mascot.png?ver=' . rawurlencode( LUMOBULK_LITE_VERSION ) ); ?>" alt="" decoding="async" />
					<?php else : ?>
						<div class="lbe-plugin-icon"><span class="dashicons dashicons-editor-table"></span></div>
					<?php endif; ?>
				</div>
				<div class="lbe-header-info">
					<h1 class="lbe-plugin-title">
						<?php echo esc_html__( 'Bulk Product Editor', 'lumo-bulk-product-editor-woocommerce' ); ?>
						<span class="lbe-plugin-title-accent"><?php echo esc_html__( 'for WooCommerce', 'lumo-bulk-product-editor-woocommerce' ); ?></span>
					</h1>
					<p class="lbe-plugin-description"><?php esc_html_e( 'Change hundreds of products safely: choose, preview, apply, and undo any time.', 'lumo-bulk-product-editor-woocommerce' ); ?></p>
				</div>
			</div>
			<div class="lbe-header-right">
				<div class="lbe-status-container">
					<span class="lbe-status-badge">
						<span class="lbe-status-dot"></span>
						<?php esc_html_e( 'Active', 'lumo-bulk-product-editor-woocommerce' ); ?>
					</span>
				</div>
				<div class="lbe-header-actions" id="lbe-header-actions">
					<?php if ( 'settings' === $lumobulk_view ) : ?>
						<button type="button" id="lbe-save-all-settings" class="lbe-btn-save">
							<span class="dashicons dashicons-saved"></span>
							<?php esc_html_e( 'Save Changes', 'lumo-bulk-product-editor-woocommerce' ); ?>
						</button>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>

	<div class="lbe-header-sticky-sentinel" aria-hidden="true"></div>

	<div class="lbe-sticky-save-bar" aria-hidden="true">
		<span class="lbe-sticky-save-title">
			<?php echo esc_html__( 'Bulk Product Editor', 'lumo-bulk-product-editor-woocommerce' ); ?>
			<span class="lbe-sticky-save-title-accent"><?php echo esc_html__( 'for WooCommerce', 'lumo-bulk-product-editor-woocommerce' ); ?></span>
		</span>
		<div class="lbe-sticky-actions" id="lbe-sticky-actions">
			<?php if ( 'settings' === $lumobulk_view ) : ?>
				<button type="button" class="lbe-btn-save lbe-sticky-save-trigger">
					<span class="dashicons dashicons-saved"></span>
					<?php esc_html_e( 'Save Changes', 'lumo-bulk-product-editor-woocommerce' ); ?>
				</button>
			<?php endif; ?>
		</div>
	</div>

	<div class="lbe-admin-container">
		<nav class="lbe-nav-rail" aria-label="<?php esc_attr_e( 'Bulk Editor sections', 'lumo-bulk-product-editor-woocommerce' ); ?>">
			<?php foreach ( $lumobulk_views as $lumobulk_slug => $lumobulk_item ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . LUMOBULK_LITE_SLUG . '&view=' . $lumobulk_slug ) ); ?>"
					class="lbe-nav-item <?php echo $lumobulk_slug === $lumobulk_view ? 'active' : ''; ?><?php echo 'pro' === $lumobulk_slug ? ' lbe-nav-item--pro' : ''; ?>"
					title="<?php echo esc_attr( $lumobulk_item['label'] ); ?>">
					<span class="dashicons <?php echo esc_attr( $lumobulk_item['icon'] ); ?>"></span>
					<div class="lbe-nav-label">
						<?php echo esc_html( $lumobulk_item['label'] ); ?>
						<div class="lbe-nav-meta"><?php echo esc_html( $lumobulk_item['meta'] ); ?></div>
					</div>
				</a>
			<?php endforeach; ?>
			<button type="button" class="lbe-rail-toggle" aria-pressed="false">
				<span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>
				<span class="lbe-rail-toggle-label"><?php esc_html_e( 'Collapse menu', 'lumo-bulk-product-editor-woocommerce' ); ?></span>
			</button>
		</nav>

		<main class="lbe-main-content">
			<div class="lbe-tab-content active">
				<div class="lbe-tab-hero">
					<div class="lbe-tab-hero-icon" aria-hidden="true">
						<span class="dashicons <?php echo esc_attr( $lumobulk_active['icon'] ); ?>"></span>
					</div>
					<div class="lbe-tab-hero-text">
						<h2 class="lbe-tab-hero-title"><?php echo esc_html( $lumobulk_active['label'] ); ?></h2>
						<p class="lbe-tab-hero-desc"><?php echo esc_html( $lumobulk_active['desc'] ); ?></p>
					</div>
					<?php if ( ! in_array( $lumobulk_view, array( 'settings', 'pro' ), true ) ) : ?>
						<button type="button" class="lbe-btn-secondary lbe-hero-help" data-lbe-tour>
							<span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
							<?php esc_html_e( 'Welcome tour', 'lumo-bulk-product-editor-woocommerce' ); ?>
						</button>
					<?php endif; ?>
				</div>

				<?php
				if ( 'settings' === $lumobulk_view ) {
					include LUMOBULK_LITE_PATH . 'includes/Admin/Views/settings.php';
				} elseif ( 'pro' === $lumobulk_view ) {
					include LUMOBULK_LITE_PATH . 'includes/Admin/Views/pro-features.php';
				} else {
					?>
					<div id="lbe-app" class="lbe-app" data-view="<?php echo esc_attr( $lumobulk_view ); ?>">
						<div class="lbe-loading-state">
							<span class="lbe-spinner"></span>
							<p><?php esc_html_e( 'Loading...', 'lumo-bulk-product-editor-woocommerce' ); ?></p>
						</div>
					</div>
					<?php
				}
				?>
			</div>
		</main>
	</div>

	<div id="lbe-toast" class="lbe-toast" aria-live="polite"></div>
</div>
