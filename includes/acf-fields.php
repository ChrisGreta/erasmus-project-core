<?php
/**
 * ACF Local JSON and translation integration.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_acf_json_save_point( $path ) {
	return EPC_PATH . 'acf-json';
}
add_filter( 'acf/settings/save_json', 'epc_acf_json_save_point' );

function epc_acf_json_load_points( $paths ) {
	$path = EPC_PATH . 'acf-json';
	if ( ! in_array( $path, $paths, true ) ) {
		$paths[] = $path;
	}
	return $paths;
}
add_filter( 'acf/settings/load_json', 'epc_acf_json_load_points' );

function epc_polylang_acf_default_translation_setting( $default_setting, $field ) {
	if ( ! isset( $field['type'] ) ) {
		return $default_setting;
	}

	if ( in_array( $field['type'], array( 'text', 'textarea', 'wysiwyg', 'url', 'email' ), true ) ) {
		return 'translate';
	}

	if ( in_array( $field['type'], array( 'date_picker', 'file', 'image', 'select', 'post_object' ), true ) ) {
		return 'copy_once';
	}

	return $default_setting;
}
add_filter( 'pll_acf_default_translation_setting', 'epc_polylang_acf_default_translation_setting', 10, 2 );
