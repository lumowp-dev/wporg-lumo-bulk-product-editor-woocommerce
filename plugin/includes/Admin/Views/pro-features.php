<?php
/**
 * Tools that come with the Pro edition.
 *
 * @package LumoBulkEditorLite
 */

defined( 'ABSPATH' ) || exit;

$lumobulk_lite_pro_url = 'https://lumowp.com/product/lumo-bulk-editor/';

$lumobulk_lite_pro_groups = array(
	array(
		'title' => __( 'Pricing on autopilot', 'lumo-bulk-product-editor-woocommerce' ),
		'tone'  => 'blue',
		'cards' => array(
			array(
				'icon'  => 'dashicons-money-alt',
				'title' => __( 'Currency and gold pricing', 'lumo-bulk-product-editor-woocommerce' ),
				'text'  => __( 'Price products in dollars, euros or gold grams and update every price when the rate changes.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			array(
				'icon'  => 'dashicons-calendar-alt',
				'title' => __( 'Scheduled changes', 'lumo-bulk-product-editor-woocommerce' ),
				'text'  => __( 'Start a sale on Friday night and have the old prices come back on their own when it ends.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			array(
				'icon'  => 'dashicons-rss',
				'title' => __( 'Supplier feeds', 'lumo-bulk-product-editor-woocommerce' ),
				'text'  => __( 'Read a supplier price list from a web address on a timetable and keep prices and stock in step.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			array(
				'icon'  => 'dashicons-editor-code',
				'title' => __( 'Formulas and patterns', 'lumo-bulk-product-editor-woocommerce' ),
				'text'  => __( 'Set prices from cost with a formula, find and replace with patterns and number SKUs in sequence.', 'lumo-bulk-product-editor-woocommerce' ),
			),
		),
	),
	array(
		'title' => __( 'Bigger jobs, fewer clicks', 'lumo-bulk-product-editor-woocommerce' ),
		'tone'  => 'amber',
		'cards' => array(
			array(
				'icon'  => 'dashicons-media-spreadsheet',
				'title' => __( 'Excel workbook support', 'lumo-bulk-product-editor-woocommerce' ),
				'text'  => __( 'Export and import Excel .xlsx workbooks with the separate Pro plugin.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			array(
				'icon'  => 'dashicons-saved',
				'title' => __( 'Saved recipes', 'lumo-bulk-product-editor-woocommerce' ),
				'text'  => __( 'Save a filter and a change together and run it again next week with one click.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			array(
				'icon'  => 'dashicons-list-view',
				'title' => __( 'Several rules in one run', 'lumo-bulk-product-editor-woocommerce' ),
				'text'  => __( 'Add 10% to phones and a fixed amount to accessories in the same job, with one preview.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			array(
				'icon'  => 'dashicons-screenoptions',
				'title' => __( 'Variation tools', 'lumo-bulk-product-editor-woocommerce' ),
				'text'  => __( 'Create variations from attributes for many products at once and switch simple products to variable.', 'lumo-bulk-product-editor-woocommerce' ),
			),
		),
	),
	array(
		'title' => __( 'Team and integrations', 'lumo-bulk-product-editor-woocommerce' ),
		'tone'  => 'green',
		'cards' => array(
			array(
				'icon'  => 'dashicons-groups',
				'title' => __( 'Access levels per role', 'lumo-bulk-product-editor-woocommerce' ),
				'text'  => __( 'Let staff edit stock without touching prices, and limit which columns each role can change.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			array(
				'icon'  => 'dashicons-email-alt',
				'title' => __( 'Email and Telegram alerts', 'lumo-bulk-product-editor-woocommerce' ),
				'text'  => __( 'Get a message when a bulk job finishes or runs into a problem.', 'lumo-bulk-product-editor-woocommerce' ),
			),
			array(
				'icon'  => 'dashicons-admin-plugins',
				'title' => __( 'Fields from other plugins', 'lumo-bulk-product-editor-woocommerce' ),
				'text'  => __( 'Edit ACF fields, wholesale prices and WPML translations in the same spreadsheet.', 'lumo-bulk-product-editor-woocommerce' ),
			),
		),
	),
);
?>
<div class="lbe-pro">
	<section class="lbe-pro-hero">
		<div class="lbe-pro-hero-text">
			<span class="lbe-pro-badge"><span class="dashicons dashicons-star-filled" aria-hidden="true"></span><?php esc_html_e( 'Pro edition', 'lumo-bulk-product-editor-woocommerce' ); ?></span>
			<h3 class="lbe-pro-hero-title"><?php esc_html_e( 'Everything you use today, plus pricing that runs itself', 'lumo-bulk-product-editor-woocommerce' ); ?></h3>
			<p class="lbe-pro-hero-desc"><?php esc_html_e( 'These additional tools are provided by a separate Pro plugin. Their code is not included in this free plugin. Pro shares your settings and history.', 'lumo-bulk-product-editor-woocommerce' ); ?></p>
			<a class="lbe-pro-cta" href="<?php echo esc_url( $lumobulk_lite_pro_url ); ?>" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'See Lumo Bulk Editor Pro', 'lumo-bulk-product-editor-woocommerce' ); ?>
				<span class="dashicons dashicons-external" aria-hidden="true"></span>
			</a>
		</div>
		<ul class="lbe-pro-hero-stats" aria-label="<?php esc_attr_e( 'Pro at a glance', 'lumo-bulk-product-editor-woocommerce' ); ?>">
			<li><strong>11</strong><span><?php esc_html_e( 'extra tools', 'lumo-bulk-product-editor-woocommerce' ); ?></span></li>
			<li><strong>0</strong><span><?php esc_html_e( 'settings to redo', 'lumo-bulk-product-editor-woocommerce' ); ?></span></li>
			<li><strong>1</strong><span><?php esc_html_e( 'menu for both', 'lumo-bulk-product-editor-woocommerce' ); ?></span></li>
		</ul>
	</section>

	<?php foreach ( $lumobulk_lite_pro_groups as $lumobulk_lite_group ) : ?>
		<section class="lbe-pro-group lbe-pro-group--<?php echo esc_attr( $lumobulk_lite_group['tone'] ); ?>">
			<h3 class="lbe-pro-group-title"><?php echo esc_html( $lumobulk_lite_group['title'] ); ?></h3>
			<div class="lbe-pro-grid lbe-pro-grid--<?php echo (int) count( $lumobulk_lite_group['cards'] ); ?>">
				<?php foreach ( $lumobulk_lite_group['cards'] as $lumobulk_lite_card ) : ?>
					<article class="lbe-pro-card">
						<span class="lbe-pro-card-icon" aria-hidden="true"><span class="dashicons <?php echo esc_attr( $lumobulk_lite_card['icon'] ); ?>"></span></span>
						<h4 class="lbe-pro-card-title"><?php echo esc_html( $lumobulk_lite_card['title'] ); ?></h4>
						<p class="lbe-pro-card-text"><?php echo esc_html( $lumobulk_lite_card['text'] ); ?></p>
					</article>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endforeach; ?>
</div>
