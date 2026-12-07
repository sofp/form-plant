<?php
/**
 * Confirmation field template - Textarea
 *
 * @package Form_Plant
 * @var array  $field Field configuration
 * @var string $value Field value
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$display_value = ! FPLANT_Field_Manager::is_blank_value( $value ) ? nl2br( esc_html( $value ) ) : esc_html( FPLANT_Field_Manager::confirm_empty_text() );
echo $display_value; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped with nl2br and esc_html
