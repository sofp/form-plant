<?php
/**
 * Submit button template
 *
 * Override this template by copying it to your theme:
 * wp-content/themes/<your-theme>/form-plant/form-fields/submit.php
 *
 * @package Form_Plant
 *
 * @var string $submit_text  Button label text.
 * @var string $submit_class Button CSS class (in addition to fplant-submit-button).
 * @var string $submit_id    Button ID attribute value.
 * @var array  $settings     Form settings (since 1.6.0).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// The tag (<button> or <input type="submit">) follows the button_tag form setting.
echo wp_kses(
	FPLANT_Field_Manager::render_button(
		'submit',
		$submit_text,
		isset( $settings ) ? $settings : array(),
		array(
			'class' => $submit_class,
			'id'    => $submit_id,
		)
	),
	fplant_get_allowed_form_html()
);
