<?php
/**
 * Standalone regression checks for palette and date validation.
 *
 * Run with: php tests/palette-validation.php
 */

define( 'ABSPATH', __DIR__ );

function add_action() {}
function register_setting() {}
function get_option( $key, $default = false ) {
	return $default;
}
function wp_parse_args( $args, $defaults ) {
	return array_merge( $defaults, is_array( $args ) ? $args : array() );
}
function sanitize_text_field( $value ) {
	return trim( strip_tags( $value ) );
}
function sanitize_textarea_field( $value ) {
	return trim( $value );
}
function sanitize_hex_color( $value ) {
	return is_string( $value ) && preg_match( '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value ) ? $value : null;
}
function esc_url_raw( $value, $protocols = array() ) {
	return is_string( $value ) ? $value : '';
}
function absint( $value ) {
	return abs( (int) $value );
}
function add_settings_error( $setting, $code, $message, $type = 'error' ) {
	global $epc_test_errors;
	$epc_test_errors[] = $code;
}
function __( $text ) {
	return $text;
}

require dirname( __DIR__ ) . '/includes/settings.php';

function epc_test_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
		exit( 1 );
	}
}

$defaults = epc_default_settings();
epc_test_assert( epc_contrast_ratio( $defaults['text'], $defaults['background'] ) >= 4.5, 'default text/background contrast' );
epc_test_assert( epc_contrast_ratio( $defaults['text'], $defaults['background_alt'] ) >= 4.5, 'default text/alternate background contrast' );
epc_test_assert( epc_contrast_ratio( $defaults['primary'], $defaults['background'] ) >= 4.5, 'default primary/background contrast' );
epc_test_assert( epc_contrast_ratio( $defaults['primary'], $defaults['background_alt'] ) >= 4.5, 'default primary/alternate background contrast' );
epc_test_assert( epc_contrast_ratio( $defaults['primary'], '#FFFFFF' ) >= 4.5, 'default primary/white contrast' );
epc_test_assert( epc_contrast_ratio( $defaults['secondary'], '#FFFFFF' ) >= 4.5, 'default secondary/white contrast' );
epc_test_assert( epc_contrast_ratio( $defaults['accent'], $defaults['secondary'] ) >= 3, 'default accent/social icon contrast' );
epc_test_assert( epc_contrast_ratio( $defaults['accent'], $defaults['text'] ) >= 4.5, 'default accent/text contrast' );
epc_test_assert( epc_is_valid_date( '2024-02-29' ), 'valid leap day' );
epc_test_assert( ! epc_is_valid_date( '2025-02-29' ), 'invalid leap day' );
epc_test_assert( epc_contrast_ratio( '#fff', '#24303D' ) >= 4.5, 'short hexadecimal colour' );

$epc_test_errors = array();
$invalid = epc_sanitize_settings(
	array(
		'primary'    => '#FFFFFF',
		'start_date' => '2025-02-29',
	)
);
epc_test_assert( $invalid['primary'] === $defaults['primary'], 'reject low-contrast palette and preserve previous defaults' );
epc_test_assert( '' === $invalid['start_date'], 'clear invalid project date' );
epc_test_assert( in_array( 'epc_palette_contrast', $epc_test_errors, true ), 'explain rejected palette' );

echo "11 palette/date validation checks passed." . PHP_EOL;
