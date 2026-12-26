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

	$src = function_exists( 'epc_asset_url' ) ? epc_asset_url( 'flags/4x3/' . $code . '.svg' ) : plugins_url( 'assets/flags/4x3/' . $code . '.svg', EPC_PATH . 'erasmus-project-core.php' );
	return '<img class="epc-partner-flag" src="' . esc_url( $src ) . '" alt="' . esc_attr( $label ) . '" width="32" height="24" loading="lazy" decoding="async">';
}
add_shortcode( 'epc_partner_flag', 'epc_partner_flag_shortcode' );

/**
 * Returns the local flag-icons SVG file for an ISO country code.
 *
 * @param string $code ISO 3166-1 alpha-2 code.
 * @return string Absolute path, or empty string when unavailable.
 */
function epc_flag_svg_path( $code ) {
	$code = epc_valid_partner_flag_code( $code );
	if ( '' === $code ) {
		return '';
	}
	$path = epc_flag_icons_directory() . DIRECTORY_SEPARATOR . $code . '.svg';
	return is_readable( $path ) ? $path : '';
}

/**
 * Returns the media library attachment holding a local flag SVG, importing it once.
 *
 * @param string $code ISO 3166-1 alpha-2 code.
 * @return int Attachment ID, or 0 on failure.
 */
function epc_flag_svg_attachment_id( $code ) {
	$code = epc_valid_partner_flag_code( $code );
	$path = epc_flag_svg_path( $code );
	if ( '' === $code || '' === $path ) {
		return 0;
	}

	$stored = get_option( 'epc_flag_svg_attachments', array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	if ( ! empty( $stored[ $code ] ) ) {
		$cached = absint( $stored[ $code ] );
		if ( $cached && 'attachment' === get_post_type( $cached ) && 'image/svg+xml' === get_post_mime_type( $cached ) ) {
			return $cached;
		}
	}

	$existing = get_posts(
		array(
			'post_type'        => 'attachment',
			'post_status'      => 'any',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'meta_key'         => '_epc_flag_svg_code',
			'meta_value'       => $code,
			'suppress_filters' => true,
		)
	);
	$id = ! empty( $existing ) ? absint( $existing[0] ) : 0;

	if ( ! $id ) {
		$contents = file_get_contents( $path );
		if ( false === $contents ) {
			return 0;
		}
		$upload = wp_upload_bits( 'flag-' . $code . '.svg', null, $contents );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/svg+xml',
				'post_title'     => sprintf(
					/* translators: %s: ISO country code. */
					__( 'Flag of %s', 'erasmus-project-core' ),
					strtoupper( $code )
				),
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		$id = absint( $id );
		update_post_meta( $id, '_epc_flag_svg_code', $code );
	}

	$stored[ $code ] = $id;
	update_option( 'epc_flag_svg_attachments', $stored, false );
	return $id;
}

/**
 * Normalizes an ACF image value (ID, array, URL) to an attachment ID.
 *
 * @param mixed $value Raw field value.
 * @return int
 */
function epc_partner_flag_svg_value_id( $value ) {
	if ( is_array( $value ) ) {
		$value = isset( $value['ID'] ) ? $value['ID'] : ( isset( $value['id'] ) ? $value['id'] : 0 );
	}
	if ( is_numeric( $value ) ) {
		return absint( $value );
	}
	if ( is_string( $value ) && '' !== trim( $value ) ) {
		return absint( attachment_url_to_postid( trim( $value ) ) );
	}
	return 0;
}

/**
 * Derives an ISO country code from the partner country name when flag_code is empty.
 *
 * @param int $post_id Partner post ID.
 * @return string
 */
function epc_partner_flag_code_from_country( $post_id ) {
	$name = get_post_meta( $post_id, '_epc_country', true );
	if ( ( ! is_string( $name ) || '' === trim( $name ) ) && function_exists( 'get_field' ) ) {
		$name = get_field( 'country', $post_id );
	}
	if ( ! is_string( $name ) || '' === trim( $name ) ) {
		return '';
	}
	$name = trim( $name );
	if ( preg_match( '/^[A-Za-z]{2}$/', $name ) ) {
		return epc_valid_partner_flag_code( strtolower( $name ) );
	}
	$target    = strtolower( remove_accents( $name ) );
	$countries = function_exists( 'wp_get_countries' ) ? wp_get_countries() : array();
	foreach ( $countries as $country_code => $label ) {
		if ( strtolower( remove_accents( (string) $label ) ) === $target ) {
			$found = epc_valid_partner_flag_code( strtolower( (string) $country_code ) );
			if ( $found ) {
				return $found;
			}
		}
	}
	return '';
}

/**
 * Automatically fills the partner "Flag SVG" field from the local flag-icons library.
 *
 * A custom SVG uploaded manually is kept; an empty field, or an SVG previously
 * assigned automatically, follows the partner flag code.
 *
 * @param int    $post_id Partner post ID.
 * @param string $code    Optional ISO country code.
 * @return int Attachment ID assigned, or 0.
 */
function epc_partner_flag_svg_sync( $post_id, $code = '' ) {
	static $running = false;
	$post_id = absint( $post_id );
	if ( ! $post_id || 'partner' !== get_post_type( $post_id ) || $running ) {
		return 0;
	}
	$running = true;

	$code = epc_valid_partner_flag_code( $code );
	if ( '' === $code ) {
		$code = epc_valid_partner_flag_code( get_post_meta( $post_id, '_epc_flag_code', true ) );
	}
	if ( '' === $code && function_exists( 'get_field' ) ) {
		$code = epc_valid_partner_flag_code( get_field( 'flag_code', $post_id, false ) );
	}
	if ( '' === $code ) {
		$code = epc_partner_flag_code_from_country( $post_id );
	}

	$current_id  = epc_partner_flag_svg_value_id( get_post_meta( $post_id, 'flag-svg', true ) );
	$current_auto = $current_id ? (string) get_post_meta( $current_id, '_epc_flag_svg_code', true ) : '';

	if ( '' === $code ) {
		if ( $current_id && '' !== $current_auto ) {
			if ( function_exists( 'update_field' ) ) {
				update_field( 'field_65e732874dea4', '', $post_id );
			} else {
				delete_post_meta( $post_id, 'flag-svg' );
			}
		}
		$running = false;
		return 0;
	}
	if ( $current_id && ( '' === $current_auto || $current_auto === $code ) ) {
		$running = false;
		return $current_id;
	}

	$attachment_id = epc_flag_svg_attachment_id( $code );
	if ( ! $attachment_id ) {
		$running = false;
		return 0;
	}
	if ( function_exists( 'update_field' ) ) {
		update_field( 'field_65e732874dea4', $attachment_id, $post_id );
	} else {
		update_post_meta( $post_id, 'flag-svg', $attachment_id );
	}
	$running = false;
	return $attachment_id;
}

/**
 * Keeps the Flag SVG field aligned after a partner is saved in the WordPress admin.
 *
 * @param int|string $post_id Post ID.
 */
function epc_partner_flag_svg_acf_save( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || 'partner' !== get_post_type( $post_id ) ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	epc_partner_flag_svg_sync( $post_id );
}
add_action( 'acf/save_post', 'epc_partner_flag_svg_acf_save', 20 );

/**
 * Fills the Flag SVG field once for existing partners after a plugin update.
 */
function epc_partner_flag_svg_backfill() {
	if ( get_option( 'epc_flag_svg_backfill_version' ) === EPC_VERSION || ! post_type_exists( 'partner' ) ) {
		return;
	}
	update_option( 'epc_flag_svg_backfill_version', EPC_VERSION, false );
	$ids = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => 'any',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);
	foreach ( $ids as $partner_id ) {
		epc_partner_flag_svg_sync( $partner_id );
	}
}
add_action( 'init', 'epc_partner_flag_svg_backfill', 30 );
