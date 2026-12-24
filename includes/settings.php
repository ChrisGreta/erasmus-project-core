<?php
/**
 * Site and network settings.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_default_settings() {
	return array(
		'project_name'       => '',
		'acronym'            => '',
		'agreement_number'   => '',
		'programme'          => '',
		'start_date'         => '',
		'end_date'           => '',
		'project_logo_id'    => 0,
		'eu_logo_url'        => '',
		'eu_disclaimer'      => '',
		'manager_notice'     => '',
		'footer_menu'        => 0,
		'socials_enabled'    => 0,
		'legal_mentions_url' => '',
		'privacy_url'        => '',
		'cookies_url'        => '',
		'primary'            => '#174A7E',
		'secondary'          => '#4A5568',
		'accent'             => '#F2B84B',
		'background'         => '#FFFFFF',
		'background_alt'     => '#F2F6F9',
		'text'               => '#24303D',
	);
}

/**
 * Official Erasmus+ funding disclaimer, used when no custom wording is saved.
 */
function epc_eu_default_disclaimer() {
	return __( 'Funded by the European Union. Views and opinions expressed are however those of the author(s) only and do not necessarily reflect those of the European Union or the European Education and Culture Executive Agency (EACEA). Neither the European Union nor EACEA can be held responsible for them.', 'erasmus-project-core' );
}

function epc_is_valid_date( $value ) {
	if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches ) ) {
		return false;
	}
	return checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] );
}

function epc_get_settings() {
	return wp_parse_args( get_option( 'epc_settings', array() ), epc_default_settings() );
}

function epc_palette_contrast_pairs( $colors ) {
	return array(
		array( $colors['text'], $colors['background'], 4.5 ),
		array( $colors['text'], $colors['background_alt'], 4.5 ),
		array( $colors['primary'], $colors['background'], 4.5 ),
		array( $colors['primary'], $colors['background_alt'], 4.5 ),
		array( $colors['primary'], '#FFFFFF', 4.5 ),
		array( $colors['secondary'], '#FFFFFF', 4.5 ),
		array( $colors['accent'], $colors['secondary'], 3 ),
		array( $colors['accent'], $colors['text'], 4.5 ),
	);
}

function epc_is_valid_palette( $colors ) {
	$keys = array( 'primary', 'secondary', 'accent', 'background', 'background_alt', 'text' );
	if ( ! is_array( $colors ) ) {
		return false;
	}
	foreach ( $keys as $key ) {
		if ( empty( $colors[ $key ] ) || ! sanitize_hex_color( $colors[ $key ] ) ) {
			return false;
		}
	}
	foreach ( epc_palette_contrast_pairs( $colors ) as $pair ) {
		if ( epc_contrast_ratio( $pair[0], $pair[1] ) < $pair[2] ) {
			return false;
		}
	}
	return true;
}

function epc_sanitize_settings( $input ) {
	$input    = is_array( $input ) ? $input : array();
	$defaults = epc_default_settings();
	$output   = array();

	$text_fields = array( 'project_name', 'acronym', 'agreement_number', 'programme', 'start_date', 'end_date' );
	foreach ( $text_fields as $key ) {
		$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
		if ( in_array( $key, array( 'start_date', 'end_date' ), true ) && '' !== $value && ! epc_is_valid_date( $value ) ) {
			$value = '';
			add_settings_error( 'epc_settings', 'epc_invalid_date_' . $key, __( 'A project date was invalid and has been cleared.', 'erasmus-project-core' ), 'error' );
		}
		$output[ $key ] = $value;
	}

	$output['project_logo_id'] = isset( $input['project_logo_id'] ) && is_scalar( $input['project_logo_id'] ) ? absint( $input['project_logo_id'] ) : 0;
	$output['eu_logo_url']     = isset( $input['eu_logo_url'] ) && is_scalar( $input['eu_logo_url'] ) ? esc_url_raw( $input['eu_logo_url'], array( 'http', 'https' ) ) : '';
	$output['eu_disclaimer']   = isset( $input['eu_disclaimer'] ) && is_scalar( $input['eu_disclaimer'] ) ? sanitize_textarea_field( $input['eu_disclaimer'] ) : '';
	$output['manager_notice']  = isset( $input['manager_notice'] ) && is_scalar( $input['manager_notice'] ) ? sanitize_textarea_field( $input['manager_notice'] ) : '';
	$output['footer_menu']    = empty( $input['footer_menu'] ) ? 0 : 1;
	$output['socials_enabled'] = empty( $input['socials_enabled'] ) ? 0 : 1;

	foreach ( array( 'legal_mentions_url', 'privacy_url', 'cookies_url' ) as $key ) {
		$output[ $key ] = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? esc_url_raw( $input[ $key ], array( 'http', 'https' ) ) : '';
	}

	foreach ( array( 'primary', 'secondary', 'accent', 'background', 'background_alt', 'text' ) as $key ) {
		$color          = isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? sanitize_hex_color( $input[ $key ] ) : '';
		$output[ $key ] = $color ? $color : $defaults[ $key ];
	}

	if ( ! epc_is_valid_palette( $output ) ) {
		$previous = epc_get_settings();
		foreach ( array( 'primary', 'secondary', 'accent', 'background', 'background_alt', 'text' ) as $key ) {
			$output[ $key ] = $previous[ $key ];
		}
		add_settings_error( 'epc_settings', 'epc_palette_contrast', __( 'The palette was not saved because one or more colour combinations do not meet the WCAG AA contrast target (4.5:1 for text, 3:1 for social icons). The previous palette was kept.', 'erasmus-project-core' ), 'error' );
	}

	return $output;
}

function epc_contrast_ratio( $first, $second ) {
	$linearize = function ( $channel ) {
		$channel = $channel / 255;
		return $channel <= 0.04045 ? $channel / 12.92 : pow( ( $channel + 0.055 ) / 1.055, 2.4 );
	};
	$luminance = function ( $color ) use ( $linearize ) {
		$color = ltrim( $color, '#' );
		if ( 3 === strlen( $color ) ) {
			$color = $color[0] . $color[0] . $color[1] . $color[1] . $color[2] . $color[2];
		}
		$red   = $linearize( hexdec( substr( $color, 0, 2 ) ) );
		$green = $linearize( hexdec( substr( $color, 2, 2 ) ) );
		$blue  = $linearize( hexdec( substr( $color, 4, 2 ) ) );
		return ( 0.2126 * $red ) + ( 0.7152 * $green ) + ( 0.0722 * $blue );
	};
	$first_luminance  = $luminance( $first );
	$second_luminance = $luminance( $second );
	$lighter          = max( $first_luminance, $second_luminance );
	$darker           = min( $first_luminance, $second_luminance );

	return ( $lighter + 0.05 ) / ( $darker + 0.05 );
}

function epc_register_settings() {
	register_setting(
		'epc_settings_group',
		'epc_settings',
		array( 'sanitize_callback' => 'epc_sanitize_settings' )
	);
}
add_action( 'admin_init', 'epc_register_settings' );

function epc_add_settings_page() {
	add_options_page(
		__( 'Erasmus Project', 'erasmus-project-core' ),
		__( 'Erasmus Project', 'erasmus-project-core' ),
		'manage_options',
		'epc-settings',
		'epc_render_settings_page'
	);
}
add_action( 'admin_menu', 'epc_add_settings_page' );

function epc_settings_sections() {
	add_settings_section( 'epc_identity', __( 'Project identity and footer', 'erasmus-project-core' ), '__return_false', 'epc-settings' );
	$fields = array(
		'project_name'       => __( 'Project name', 'erasmus-project-core' ),
		'acronym'            => __( 'Acronym', 'erasmus-project-core' ),
		'agreement_number'   => __( 'Erasmus+ agreement number', 'erasmus-project-core' ),
		'programme'          => __( 'Programme', 'erasmus-project-core' ),
		'start_date'         => __( 'Start date', 'erasmus-project-core' ),
		'end_date'           => __( 'End date', 'erasmus-project-core' ),
		'project_logo_id'    => __( 'Project logo', 'erasmus-project-core' ),
		'eu_logo_url'        => __( 'EU co-funding logo URL (local override)', 'erasmus-project-core' ),
		'eu_disclaimer'      => __( 'EU funding disclaimer', 'erasmus-project-core' ),
		'manager_notice'     => __( 'Network manager notice (use legally approved wording)', 'erasmus-project-core' ),
		'footer_menu'        => __( 'Show secondary footer navigation', 'erasmus-project-core' ),
		'socials_enabled'    => __( 'Show SEOPress social links', 'erasmus-project-core' ),
		'legal_mentions_url' => __( 'Legal notice URL (local override)', 'erasmus-project-core' ),
		'privacy_url'        => __( 'Privacy policy URL (local override)', 'erasmus-project-core' ),
		'cookies_url'        => __( 'Cookie preferences URL (local override)', 'erasmus-project-core' ),
	);

	foreach ( $fields as $key => $label ) {
		add_settings_field( 'epc_' . $key, $label, 'epc_render_settings_field', 'epc-settings', 'epc_identity', array( 'key' => $key ) );
	}

	add_settings_section( 'epc_palette', __( 'Site colour palette', 'erasmus-project-core' ), '__return_false', 'epc-settings' );
	$colors = array(
		'primary'       => __( 'Primary', 'erasmus-project-core' ),
		'secondary'     => __( 'Secondary', 'erasmus-project-core' ),
		'accent'        => __( 'Accent', 'erasmus-project-core' ),
		'background'    => __( 'Main background', 'erasmus-project-core' ),
		'background_alt'=> __( 'Alternative background', 'erasmus-project-core' ),
		'text'          => __( 'Main text', 'erasmus-project-core' ),
	);
	foreach ( $colors as $key => $label ) {
		add_settings_field( 'epc_color_' . $key, $label, 'epc_render_settings_field', 'epc-settings', 'epc_palette', array( 'key' => $key ) );
	}
}
add_action( 'admin_init', 'epc_settings_sections' );

function epc_render_settings_field( $args ) {
	$settings = epc_get_settings();
	$key      = $args['key'];
	$value    = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
	$name     = 'epc_settings[' . $key . ']';

	if ( in_array( $key, array( 'footer_menu', 'socials_enabled' ), true ) ) {
		echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( 1, (int) $value, false ) . '> ' . esc_html__( 'Enabled', 'erasmus-project-core' ) . '</label>';
	} elseif ( 'eu_disclaimer' === $key || 'manager_notice' === $key ) {
		$placeholder = 'eu_disclaimer' === $key ? epc_eu_default_disclaimer() : '';
		echo '<textarea class="large-text" rows="4" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( $placeholder ) . '">' . esc_textarea( $value ) . '</textarea>';
		if ( 'eu_disclaimer' === $key ) {
			echo '<p class="description">' . esc_html__( 'Leave blank to display the official Erasmus+ funding disclaimer shown as placeholder.', 'erasmus-project-core' ) . '</p>';
		}
	} elseif ( 'project_logo_id' === $key ) {
		$image = $value ? wp_get_attachment_image_url( $value, 'thumbnail' ) : '';
		echo '<input type="hidden" id="epc-project-logo-id" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		echo '<button type="button" class="button" data-epc-media-picker data-target="epc-project-logo-id">' . esc_html__( 'Select image', 'erasmus-project-core' ) . '</button> ';
		echo '<button type="button" class="button" data-epc-media-clear data-target="epc-project-logo-id">' . esc_html__( 'Remove image', 'erasmus-project-core' ) . '</button> ';
		echo '<img id="epc-project-logo-preview" src="' . esc_url( $image ? $image : '' ) . '" alt="" style="max-width:160px;max-height:80px;vertical-align:middle">';
	} elseif ( in_array( $key, array( 'primary', 'secondary', 'accent', 'background', 'background_alt', 'text' ), true ) ) {
		echo '<input type="color" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	} else {
		$type = in_array( $key, array( 'start_date', 'end_date' ), true ) ? 'date' : ( false !== strpos( $key, '_url' ) ? 'url' : 'text' );
		echo '<input class="regular-text" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}
}

function epc_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$network = epc_get_network_settings();
	echo '<div class="wrap"><h1>' . esc_html__( 'Erasmus Project settings', 'erasmus-project-core' ) . '</h1>';
	echo '<p>' . esc_html__( 'These settings affect this site only. Leave a legal URL blank to use the network-wide central URL.', 'erasmus-project-core' ) . '</p>';
	echo '<form method="post" action="options.php">';
	settings_fields( 'epc_settings_group' );
	do_settings_sections( 'epc-settings' );
	submit_button();
	echo '</form><p>';
	if ( ! empty( $network['portal_blog_id'] ) ) {
		echo esc_html(
			sprintf(
				/* translators: %d: network portal site ID. */
				__( 'Network portal site ID configured: %d.', 'erasmus-project-core' ),
				(int) $network['portal_blog_id']
			)
		);
	}
	echo '</p></div>';
}

function epc_enqueue_admin_media( $hook_suffix ) {
	if ( 'settings_page_epc-settings' !== $hook_suffix ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_script( 'epc-admin-media', plugins_url( '../assets/admin-media.js', __FILE__ ), array( 'jquery' ), EPC_VERSION, true );
	wp_localize_script(
		'epc-admin-media',
		'epcMediaL10n',
		array(
			'title'  => __( 'Select project logo', 'erasmus-project-core' ),
			'button' => __( 'Use this image', 'erasmus-project-core' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'epc_enqueue_admin_media' );

function epc_default_network_settings() {
	return array(
		'portal_blog_id' => 0,
		'legal_mentions_url' => '',
		'privacy_url'        => '',
		'cookies_url'        => '',
		'eu_logo_url'        => '',
	);
}

function epc_get_network_settings() {
	return wp_parse_args( get_site_option( 'epc_network_settings', array() ), epc_default_network_settings() );
}

function epc_add_network_settings_page() {
	add_submenu_page(
		'settings.php',
		__( 'Erasmus Project network settings', 'erasmus-project-core' ),
		__( 'Erasmus Project', 'erasmus-project-core' ),
		'manage_network_options',
		'epc-network-settings',
		'epc_render_network_settings_page'
	);
}
add_action( 'network_admin_menu', 'epc_add_network_settings_page' );

function epc_save_network_settings() {
	if ( ! is_multisite() || ! isset( $_POST['epc_save_network_settings'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_network_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to manage network settings.', 'erasmus-project-core' ) );
	}
	check_admin_referer( 'epc_save_network_settings_action', 'epc_network_nonce' );

	$input = isset( $_POST['epc_network'] ) && is_array( $_POST['epc_network'] ) ? wp_unslash( $_POST['epc_network'] ) : array();
	$site_id = isset( $input['portal_blog_id'] ) && is_scalar( $input['portal_blog_id'] ) ? absint( $input['portal_blog_id'] ) : 0;
	if ( $site_id && ! get_blog_details( $site_id ) ) {
		wp_safe_redirect( add_query_arg( 'epc_error', 'portal_site', network_admin_url( 'settings.php?page=epc-network-settings' ) ) );
		exit;
	}

	$settings = array( 'portal_blog_id' => $site_id );
	foreach ( array( 'legal_mentions_url', 'privacy_url', 'cookies_url', 'eu_logo_url' ) as $key ) {
		$settings[ $key ] = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? esc_url_raw( $input[ $key ], array( 'http', 'https' ) ) : '';
	}
	update_site_option( 'epc_network_settings', $settings );
	wp_safe_redirect( add_query_arg( 'updated', '1', network_admin_url( 'settings.php?page=epc-network-settings' ) ) );
	exit;
}
add_action( 'admin_init', 'epc_save_network_settings' );

function epc_render_network_settings_page() {
	if ( ! current_user_can( 'manage_network_options' ) ) {
		return;
	}
	$settings = epc_get_network_settings();
	echo '<div class="wrap"><h1>' . esc_html__( 'Erasmus Project network settings', 'erasmus-project-core' ) . '</h1>';
	echo '<p>' . esc_html__( 'Central defaults are shared by sites in this network. Individual sites can override each legal URL in their local settings.', 'erasmus-project-core' ) . '</p>';
	if ( isset( $_GET['epc_error'] ) && is_string( $_GET['epc_error'] ) && 'portal_site' === sanitize_key( wp_unslash( $_GET['epc_error'] ) ) ) {
		add_settings_error( 'epc_network_settings', 'invalid_portal', __( 'The selected portal site does not exist in this network. The settings were not changed.', 'erasmus-project-core' ), 'error' );
	}
	if ( isset( $_GET['updated'] ) && is_string( $_GET['updated'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['updated'] ) ) ) {
		add_settings_error( 'epc_network_settings', 'saved', __( 'Network settings saved.', 'erasmus-project-core' ), 'success' );
	}
	settings_errors( 'epc_network_settings' );
	echo '<form method="post">';
	wp_nonce_field( 'epc_save_network_settings_action', 'epc_network_nonce' );
	echo '<table class="form-table"><tbody>';
	$fields = array(
		'portal_blog_id'     => array( __( 'Portal site ID', 'erasmus-project-core' ), 'number' ),
		'legal_mentions_url' => array( __( 'Central legal notice URL', 'erasmus-project-core' ), 'url' ),
		'privacy_url'        => array( __( 'Central privacy policy URL', 'erasmus-project-core' ), 'url' ),
		'cookies_url'        => array( __( 'Central cookie preferences URL', 'erasmus-project-core' ), 'url' ),
		'eu_logo_url'        => array( __( 'Central EU co-funding logo URL', 'erasmus-project-core' ), 'url' ),
	);
	foreach ( $fields as $key => $field ) {
		echo '<tr><th scope="row"><label for="epc-network-' . esc_attr( $key ) . '">' . esc_html( $field[0] ) . '</label></th><td><input class="regular-text" type="' . esc_attr( $field[1] ) . '" id="epc-network-' . esc_attr( $key ) . '" name="epc_network[' . esc_attr( $key ) . ']" value="' . esc_attr( $settings[ $key ] ) . '"></td></tr>';
	}
	echo '</tbody></table>';
	echo '<input type="hidden" name="epc_save_network_settings" value="1">';
	submit_button();
	echo '</form></div>';
}

function epc_register_polylang_disclaimer() {
	$settings = epc_get_settings();
	$disclaimer = ! empty( $settings['eu_disclaimer'] ) ? $settings['eu_disclaimer'] : epc_eu_default_disclaimer();
	if ( $disclaimer && function_exists( 'pll_register_string' ) ) {
		pll_register_string( 'epc-eu-disclaimer', $disclaimer, 'Erasmus Project Core' );
	}
}
add_action( 'init', 'epc_register_polylang_disclaimer' );
