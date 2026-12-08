<?php
/**
 * Settings view: sub-tab pills plus the active tab form.
 *
 * @package LumoBulkEditorLite
 */

use LumoBulkEditorLite\Admin\AdminManager;

defined( 'ABSPATH' ) || exit;

$lumobulk_tab  = AdminManager::current_tab();
$lumobulk_tabs = AdminManager::settings_tabs();
?>
<div class="lbe-table-toolbar lbe-settings-tabs">
	<div class="lbe-pill-filter" role="tablist">
		<?php foreach ( $lumobulk_tabs as $lumobulk_slug => $lumobulk_t ) : ?>
			<a class="lbe-pill-link <?php echo $lumobulk_slug === $lumobulk_tab ? 'active' : ''; ?>" role="tab" aria-selected="<?php echo $lumobulk_slug === $lumobulk_tab ? 'true' : 'false'; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . LUMOBULK_LITE_SLUG . '&view=settings&tab=' . $lumobulk_slug ) ); ?>">
				<?php echo esc_html( $lumobulk_t['label'] ); ?>
			</a>
		<?php endforeach; ?>
	</div>
</div>
<?php
$lumobulk_file = LUMOBULK_LITE_PATH . 'includes/Admin/Views/tabs/' . $lumobulk_tab . '-tab.php';
if ( file_exists( $lumobulk_file ) ) {
	include $lumobulk_file;
}
