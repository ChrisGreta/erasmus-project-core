<?php
/**
 * Local flag-icons assets for partner records.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_flag_icons_directory() {
	return EPC_PATH . 'assets/flags/4x3';
}

function epc_partner_flag_choices() {
	$choices  = array();
	$countries = function_exists( 'wp_get_countries' ) ? wp_get_countries() : array();
	$files    = glob( epc_flag_icons_directory() . DIRECTORY_SEPARATOR . '*.svg' );

	if ( ! is_array( $files ) ) {
		return $choices;
	}

	foreach ( $files as $file ) {
		$code = strtolower( pathinfo( $file, PATHINFO_FILENAME ) );
		if ( ! preg_match( '/^[a-z]{2}$/', $code ) ) {
			continue;
		}
		$country_code = strtoupper( $code );
		if ( function_exists( 'wp_get_countries' ) && ! isset( $countries[ $country_code ] ) ) {
			continue;
		}
		$choices[ $code ] = isset( $countries[ $country_code ] ) ? $countries[ $country_code ] : $country_code;
	}

	asort( $choices, SORT_NATURAL | SORT_FLAG_CASE );
	return $choices;
}

function epc_load_partner_flag_choices( $field ) {
	$field['choices'] = epc_partner_flag_choices();
	return $field;
}
add_filter( 'acf/load_field/name=flag_code', 'epc_load_partner_flag_choices' );

function epc_valid_partner_flag_code( $value ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}
	$code = strtolower( sanitize_key( (string) $value ) );
	if ( ! preg_match( '/^[a-z]{2}$/', $code ) ) {
		return '';
	}
	return is_file( epc_flag_icons_directory() . DIRECTORY_SEPARATOR . $code . '.svg' ) ? $code : '';
}

function epc_partner_flag_label( $post_id, $code = '' ) {
	$country = function_exists( 'get_field' ) ? get_field( 'country', $post_id ) : '';
	if ( ! is_string( $country ) || '' === trim( $country ) ) {
		$country = get_post_meta( $post_id, '_epc_country', true );
	}
	if ( is_string( $country ) && '' !== trim( $country ) ) {
		return sprintf(
			/* translators: %s: partner country. */
			__( 'Flag of %s', 'erasmus-project-core' ),
			$country
		);
	}

	$countries = function_exists( 'wp_get_countries' ) ? wp_get_countries() : array();
	$name      = $code && isset( $countries[ strtoupper( $code ) ] ) ? $countries[ strtoupper( $code ) ] : '';
	return $name
		? sprintf(
			/* translators: %s: partner country. */
			__( 'Flag of %s', 'erasmus-project-core' ),
			$name
		)
		: __( 'Partner country flag', 'erasmus-project-core' );
}

function epc_partner_flag_shortcode() {
	$post_id = get_the_ID();
	if ( ! $post_id || 'partner' !== get_post_type( $post_id ) ) {
		return '';
	}

	$code = function_exists( 'get_field' ) ? get_field( 'flag_code', $post_id ) : '';
	if ( ! $code ) {
		$code = get_post_meta( $post_id, '_epc_flag_code', true );
	}
	$code = epc_valid_partner_flag_code( $code );
	$label = epc_partner_flag_label( $post_id, $code );

	$override = function_exists( 'get_field' ) ? get_field( 'flag-svg', $post_id ) : '';
	$override_id = 0;
	if ( is_array( $override ) && isset( $override['ID'] ) ) {
		$override_id = absint( $override['ID'] );
	} elseif ( is_numeric( $override ) ) {
		$override_id = absint( $override );
	} elseif ( is_string( $override ) && '' !== $override ) {
		$override_id = absint( attachment_url_to_postid( $override ) );
	}

	if ( $override_id && 'image/svg+xml' === get_post_mime_type( $override_id ) ) {
		return wp_get_attachment_image(
			$override_id,
			'full',
			false,
			array(
				'class'    => 'epc-partner-flag',
				'alt'      => $label,
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		);
	}

	if ( ! $code ) {
		return '';
	}

	$src = plugins_url( 'assets/flags/4x3/' . $code . '.svg', EPC_PATH . 'erasmus-project-core.php' );
	return '<img class="epc-partner-flag" src="' . esc_url( $src ) . '" alt="' . esc_attr( $label ) . '" width="32" height="24" loading="lazy" decoding="async">';
}
add_shortcode( 'epc_partner_flag', 'epc_partner_flag_shortcode' );
