<?php
/**
 * Confirmation screen template
 *
 * This template displays the confirmation screen before final submission.
 *
 * @package Form_Plant
 * @var array  $form             Form configuration
 * @var array  $fields           Form fields
 * @var array  $values           Submitted values
 * @var string $fields_html      Rendered all fields HTML (from all_fields.php template)
 * @var array  $settings         Form settings
 * @var string $title            Confirmation title
 * @var string $message          Confirmation message
 * @var string $back_text        Back button text
 * @var string $back_class       Back button CSS class
 * @var string $back_id          Back button ID
 * @var string $submit_text      Submit button text
 * @var string $submit_class     Submit button CSS class
 * @var string $submit_id        Submit button ID
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="fplant-confirmation-header">
	<h3><?php echo esc_html( $title ); ?></h3>
	<p><?php echo esc_html( $message ); ?></p>
</div>
<div class="fplant-confirmation-body">
	<?php echo wp_kses( $fields_html, fplant_get_allowed_form_html() ); ?>
</div>
<div class="fplant-confirmation-footer">
	<?php
	// The tag (<button> or <input type="submit">) follows the button_tag form setting.
	echo wp_kses(
		FPLANT_Field_Manager::render_button(
			'back',
			$back_text,
			$settings,
			array(
				'class' => $back_class,
				'id'    => $back_id,
			)
		),
		fplant_get_allowed_form_html()
	);
	echo wp_kses(
		FPLANT_Field_Manager::render_button(
			'confirm_submit',
			$submit_text,
			$settings,
			array(
				'class' => $submit_class,
				'id'    => $submit_id,
			)
		),
		fplant_get_allowed_form_html()
	);
	?>
</div>
