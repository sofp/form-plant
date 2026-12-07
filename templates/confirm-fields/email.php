<?php
/**
 * Confirmation field template - Email
 *
 * @package Form_Plant
 * @var array  $field Field configuration
 * @var string $value Field value
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$display_value = ! FPLANT_Field_Manager::is_blank_value( $value ) ? $value : FPLANT_Field_Manager::confirm_empty_text();
echo esc_html( $display_value );
