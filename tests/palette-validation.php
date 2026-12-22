<?php
/**
 * Standalone regression checks for palette and date validation.
 *
 * Run with: php tests/palette-validation.php
 */

define( 'ABSPATH', __DIR__ );

function add_action() {}
function add_filter() {}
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
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) );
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
function wp_get_countries() {
	return array(
		'DE' => 'Germany',
		'FR' => 'France',
	);
}

define( 'EPC_PATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
require EPC_PATH . 'includes/settings.php';
require EPC_PATH . 'includes/acf-fields.php';
require EPC_PATH . 'includes/flags.php';
require EPC_PATH . 'includes/post-types.php';
require EPC_PATH . 'includes/wizard.php';

function epc_test_assert( $condition, $message ) {
	global $epc_test_count;
	++$epc_test_count;
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
		exit( 1 );
	}
}

$epc_test_count = 0;
$defaults = epc_default_settings();
epc_test_assert( epc_is_valid_palette( $defaults ), 'default palette passes the wizard validation' );
epc_test_assert( ! epc_is_valid_palette( array_merge( $defaults, array( 'primary' => '#FFFFFF' ) ) ), 'low-contrast palette fails the wizard validation' );
epc_test_assert( epc_wizard_is_english_language( array( 'locale' => 'en_US' ) ), 'English locale can be the source language' );
epc_test_assert( ! epc_wizard_is_english_language( array( 'locale' => 'fr_FR' ) ), 'non-English locale cannot be the source language' );
epc_test_assert( array( 'fr', 'de' ) === epc_wizard_clean_key_list( array( 'fr', array( 'bad' ), 'de', 'fr' ) ), 'language list input ignores nested values and duplicates' );
epc_test_assert( array( 12 => 'fr' ) === epc_wizard_clean_key_map( array( '12' => 'fr', 'bad' => array( 'de' ) ) ), 'partner language assignments accept only scalar values' );
epc_test_assert( 'fr' === epc_valid_partner_flag_code( 'FR' ), 'ISO country code resolves to a bundled flag asset' );
epc_test_assert( '' === epc_valid_partner_flag_code( '../fr' ), 'invalid path is rejected as a flag code' );
epc_test_assert( isset( epc_partner_flag_choices()['fr'] ), 'flag choices include a localized country label' );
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
epc_test_assert( 'translate' === epc_polylang_acf_default_translation_setting( 'copy_once', array( 'type' => 'textarea' ) ), 'editorial ACF fields default to translation' );
epc_test_assert( 'copy_once' === epc_polylang_acf_default_translation_setting( 'translate', array( 'type' => 'image' ) ), 'ACF image fields default to copy once' );
epc_test_assert( 'keep' === epc_polylang_acf_default_translation_setting( 'keep', array( 'type' => 'unknown' ) ), 'unknown ACF settings remain unchanged' );

$translated_types = epc_polylang_register_content_types( array(), false );
epc_test_assert( 3 === count( $translated_types ), 'all project post types are enabled in Polylang' );
$settings_types = epc_polylang_register_content_types( $translated_types, true );
epc_test_assert( empty( $settings_types ), 'Polylang settings cannot disable the translated post types' );

$json_files = glob( EPC_PATH . 'acf-json' . DIRECTORY_SEPARATOR . '*.json' );
epc_test_assert( 3 === count( $json_files ), 'all ACF groups have Local JSON files' );
$field_keys = array();
foreach ( $json_files as $json_file ) {
	$group = json_decode( file_get_contents( $json_file ), true );
	epc_test_assert( JSON_ERROR_NONE === json_last_error(), basename( $json_file ) . ' contains valid JSON' );
	epc_test_assert( isset( $group['fields'], $group['location'][0][0]['value'] ), basename( $json_file ) . ' contains fields and a post type location' );
	foreach ( $group['fields'] as $field ) {
		epc_test_assert( ! in_array( $field['key'], $field_keys, true ), 'ACF field keys are unique' );
		$field_keys[] = $field['key'];
	}
}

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

echo $epc_test_count . " palette, date, ACF and Polylang checks passed." . PHP_EOL;
