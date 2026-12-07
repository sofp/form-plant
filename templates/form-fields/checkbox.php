<?php
/**
 * Checkbox field template
 *
 * @package Form_Plant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$field_name   = esc_attr( $field['name'] );
$field_id_base = ! empty( $field['custom_id'] ) ? esc_attr( $field['custom_id'] ) : 'fplant-field-' . $field_name;
$layout       = isset( $field['layout'] ) ? $field['layout'] : 'vertical';
$field_class  = 'fplant-field fplant-field-checkbox fplant-layout-' . esc_attr( $layout );
if ( ! empty( $field['class'] ) ) {
	$field_class .= ' ' . esc_attr( $field['class'] );
}
if ( ! empty( $field['custom_class'] ) ) {
	$field_class .= ' ' . esc_attr( $field['custom_class'] );
}
$options = ! empty( $field['options'] ) ? $field['options'] : array();
$values  = is_array( $value ) ? $value : array();

// MW WP Form compatibility mode: each choice gets MW's wrapper span and text
// class, and the choice IDs count from 1 as MW's do.
$fplant_compat    = FPLANT_Field_Manager::is_mwwpform_compat( isset( $form_settings ) ? $form_settings : array() );
$fplant_choice_no = 0;
?>

<div class="<?php echo esc_attr( $field_class ); ?>">
	<?php if ( ! empty( $options ) && is_array( $options ) ) : ?>
		<?php foreach ( $options as $index => $option ) : ?>
			<?php
			$fplant_choice_no++;
			$option_id    = $field_id_base . '-' . ( $fplant_compat ? $fplant_choice_no : $index );
			$option_value = isset( $option['value'] ) ? $option['value'] : '';
			$option_label = isset( $option['label'] ) ? $option['label'] : $option_value;
			?>
			<?php if ( $fplant_compat ) : ?>
				<span class="mwform-checkbox-field <?php echo 'vertical' === $layout ? 'vertical-item' : 'horizontal-item'; ?>">
			<?php endif; ?>
			<label class="fplant-checkbox-label">
				<input
					type="checkbox"
					id="<?php echo esc_attr( $option_id ); ?>"
					name="<?php echo esc_attr( $field_name ); ?>[]"
					value="<?php echo esc_attr( $option_value ); ?>"
					<?php checked( in_array( $option_value, $values, true ) ); ?>
				>
				<span<?php echo $fplant_compat ? ' class="mwform-checkbox-field-text"' : ''; ?>><?php echo esc_html( $option_label ); ?></span>
			</label>
			<?php if ( $fplant_compat ) : ?>
				</span>
			<?php endif; ?>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
