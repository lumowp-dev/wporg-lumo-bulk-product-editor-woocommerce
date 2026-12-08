<?php
/**
 * Settings field renderers (same markup as the Lumo standard).
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Admin\Views;

defined( 'ABSPATH' ) || exit;

/**
 * Static renderers for settings rows.
 */
final class Fields {

	/**
	 * Open a section box.
	 *
	 * @param string $icon  Dashicon class.
	 * @param string $title Title.
	 * @param string $desc  Description.
	 */
	public static function section_open( string $icon, string $title, string $desc = '' ): void {
		?>
		<div class="lbe-section">
			<div class="lbe-section-header">
				<span class="dashicons <?php echo esc_attr( $icon ); ?>"></span>
				<div class="lbe-section-heading">
					<h2 class="lbe-section-title"><?php echo esc_html( $title ); ?></h2>
					<?php if ( '' !== $desc ) : ?>
						<p class="lbe-section-desc"><?php echo esc_html( $desc ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="lbe-section-content">
		<?php
	}

	/**
	 * Close a section box.
	 */
	public static function section_close(): void {
		echo '</div></div>';
	}

	/**
	 * Switch row.
	 *
	 * @param string $name  Field name (group[key]).
	 * @param string $label Label.
	 * @param string $desc  Help text.
	 * @param bool   $on    Current value.
	 */
	public static function switch_field( string $name, string $label, string $desc, bool $on ): void {
		?>
		<div class="lbe-form-row lbe-rm-field-row lbe-rm-switch-row">
			<div class="lbe-rm-field-th">
				<span class="lbe-form-label"><?php echo esc_html( $label ); ?></span>
				<?php if ( '' !== $desc ) : ?>
					<p class="lbe-rm-field-desc"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</div>
			<div class="lbe-rm-field-td">
				<label class="lbe-switch lbe-switch-solo">
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
					<input type="checkbox" class="lbe-switch-input" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $on ); ?>>
					<span class="lbe-switch-slider"></span>
					<span class="screen-reader-text"><?php echo esc_html( $label ); ?></span>
				</label>
			</div>
		</div>
		<?php
	}

	/**
	 * Number input row.
	 *
	 * @param string $name  Field name.
	 * @param string $label Label.
	 * @param int    $value Value.
	 * @param string $help  Help text.
	 * @param int    $min   Min.
	 * @param int    $max   Max.
	 */
	public static function number( string $name, string $label, int $value, string $help, int $min, int $max ): void {
		$id = 'lbe-' . sanitize_html_class( str_replace( array( '[', ']' ), '-', $name ) );
		?>
		<div class="lbe-form-row">
			<label class="lbe-form-label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="lbe-form-input" value="<?php echo esc_attr( (string) $value ); ?>" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" inputmode="numeric">
			<?php if ( '' !== $help ) : ?>
				<p class="lbe-form-help"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Text input row.
	 *
	 * @param string $name        Field name.
	 * @param string $label       Label.
	 * @param string $value       Value.
	 * @param string $help        Help text.
	 * @param string $placeholder Placeholder.
	 * @param string $type        Input type.
	 */
	public static function text( string $name, string $label, string $value, string $help = '', string $placeholder = '', string $type = 'text' ): void {
		$id = 'lbe-' . sanitize_html_class( str_replace( array( '[', ']' ), '-', $name ) );
		?>
		<div class="lbe-form-row">
			<label class="lbe-form-label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="lbe-form-input" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="off">
			<?php if ( '' !== $help ) : ?>
				<p class="lbe-form-help"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Segmented control row.
	 *
	 * @param string                $name    Field name.
	 * @param array<string, string> $options Value => label.
	 * @param string                $current Current value.
	 * @param string                $label   Label.
	 * @param string                $help    Help text.
	 */
	public static function segmented( string $name, array $options, string $current, string $label, string $help = '' ): void {
		?>
		<div class="lbe-form-row">
			<span class="lbe-form-label"><?php echo esc_html( $label ); ?></span>
			<div class="lbe-segmented" role="radiogroup" aria-label="<?php echo esc_attr( $label ); ?>">
				<?php foreach ( $options as $value => $text ) : ?>
					<label>
						<input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" <?php checked( $current, (string) $value ); ?>>
						<span><?php echo esc_html( $text ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<?php if ( '' !== $help ) : ?>
				<p class="lbe-form-help"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Tip box.
	 *
	 * @param string $type info|success|warning.
	 * @param string $text Text.
	 */
	public static function tip( string $type, string $text ): void {
		$icons = array(
			'info'    => 'info-outline',
			'success' => 'yes-alt',
			'warning' => 'warning',
		);
		?>
		<div class="lbe-tip lbe-tip-<?php echo esc_attr( $type ); ?>">
			<span class="dashicons dashicons-<?php echo esc_attr( $icons[ $type ] ?? 'info-outline' ); ?>"></span>
			<span><?php echo esc_html( $text ); ?></span>
		</div>
		<?php
	}

	/**
	 * Stat cards row.
	 *
	 * @param array<int, array{label: string, value: string, tone?: string, icon?: string, hint?: string}> $cards Cards.
	 */
	public static function stat_cards( array $cards ): void {
		?>
		<div class="lbe-stat-cards">
			<?php foreach ( $cards as $card ) : ?>
				<div class="lbe-stat-card lbe-stat-<?php echo esc_attr( $card['tone'] ?? 'blue' ); ?>">
					<div class="lbe-stat-card-header">
						<p class="lbe-stat-card-title"><?php echo esc_html( $card['label'] ); ?></p>
						<span class="lbe-stat-card-icon"><span class="dashicons dashicons-<?php echo esc_attr( $card['icon'] ?? 'chart-bar' ); ?>"></span></span>
					</div>
					<p class="lbe-stat-card-value"><?php echo esc_html( $card['value'] ); ?></p>
					<?php if ( ! empty( $card['hint'] ) ) : ?>
						<p class="lbe-stat-card-hint"><?php echo esc_html( $card['hint'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
