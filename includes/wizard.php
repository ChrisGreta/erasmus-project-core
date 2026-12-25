<?php
/**
 * Network project-site setup wizard.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_wizard_mode() {
	return is_network_admin() ? 'network' : 'site';
}

function epc_wizard_state_key() {
	if ( 'site' === epc_wizard_mode() ) {
		return 'epc_site_wizard_blog_' . absint( get_current_blog_id() );
	}
	return 'epc_site_wizard_' . absint( get_current_network_id() );
}

function epc_wizard_user_can_run() {
	if ( 'network' === epc_wizard_mode() ) {
		return current_user_can( 'manage_network_options' );
	}
	return current_user_can( 'manage_options' ) && is_user_member_of_blog( get_current_user_id(), get_current_blog_id() );
}

function epc_site_wizard_url() {
	return admin_url( 'options-general.php?page=epc-site-wizard' );
}

function epc_wizard_done_url( $args = array() ) {
	$base = 'network' === epc_wizard_mode()
		? network_admin_url( 'sites.php?page=epc-project-wizard' )
		: epc_site_wizard_url();
	return empty( $args ) ? $base : add_query_arg( $args, $base );
}

function epc_wizard_get_state() {
	$state = get_user_meta( get_current_user_id(), epc_wizard_state_key(), true );
	return is_array( $state ) ? $state : array();
}

function epc_add_network_wizard_page() {
	add_submenu_page(
		'sites.php',
		__( 'Create project site', 'erasmus-project-core' ),
		__( 'Create project site', 'erasmus-project-core' ),
		'manage_network_options',
		'epc-project-wizard',
		'epc_render_network_wizard'
	);
}
add_action( 'network_admin_menu', 'epc_add_network_wizard_page' );

function epc_add_site_wizard_page() {
	add_options_page(
		__( 'Erasmus Project setup assistant', 'erasmus-project-core' ),
		__( 'Setup assistant', 'erasmus-project-core' ),
		'manage_options',
		'epc-site-wizard',
		'epc_render_site_wizard'
	);
}
add_action( 'admin_menu', 'epc_add_site_wizard_page' );

function epc_wizard_enqueue_assets( $hook_suffix ) {
	if ( ! in_array( $hook_suffix, array( 'sites_page_epc-project-wizard', 'settings_page_epc-site-wizard' ), true ) ) {
		return;
	}
	wp_enqueue_script( 'epc-project-wizard', plugins_url( '../assets/wizard.js', __FILE__ ), array(), EPC_VERSION, true );
}
add_action( 'admin_enqueue_scripts', 'epc_wizard_enqueue_assets' );

function epc_handle_network_wizard_step() {
	$mode = epc_wizard_mode();
	if ( ! epc_wizard_user_can_run() ) {
		wp_die( esc_html__( 'You are not allowed to configure this project site.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}

	$step = isset( $_POST['epc_step'] ) ? absint( $_POST['epc_step'] ) : 0;
	if ( $step < 1 || $step > 6 ) {
		wp_die( esc_html__( 'Invalid wizard step.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	check_admin_referer( 'epc_wizard_step_' . $step );

	$state = epc_wizard_get_state();
	if ( 'network' === $mode && 1 === $step && ! empty( $state ) ) {
		wp_die( esc_html__( 'A project-site wizard is already in progress for your account.', 'erasmus-project-core' ), '', array( 'response' => 409 ) );
	}
	if ( $step > 1 && ( empty( $state['step'] ) || (int) $state['step'] !== $step ) ) {
		wp_die( esc_html__( 'This wizard step is out of date. Reload the page and continue from the current step.', 'erasmus-project-core' ), '', array( 'response' => 409 ) );
	}

	$completed_site_id = 0;
	$import_stats      = array();
	switch ( $step ) {
		case 1:
			if ( 'site' === $mode ) {
				epc_wizard_save_site_project();
			} else {
				epc_wizard_create_project_site();
			}
			break;
		case 2:
			if ( 'site' === $mode ) {
				epc_wizard_site_partners_continue();
			} else {
				epc_wizard_save_partners();
			}
			break;
		case 3:
			epc_wizard_save_languages();
			break;
		case 4:
			epc_wizard_assign_partner_accounts();
			break;
		case 5:
			epc_wizard_finalize_site();
			break;
		case 6:
			$import_result = epc_wizard_import_and_finish();
			$completed_site_id = isset( $import_result['site_id'] ) ? absint( $import_result['site_id'] ) : 0;
			$import_stats      = isset( $import_result['stats'] ) && is_array( $import_result['stats'] ) ? $import_result['stats'] : array();
			break;
	}

	$redirect_args = array( 'updated' => 1 );
	if ( $completed_site_id ) {
		$redirect_args['completed'] = 1;
		$redirect_args['site_id']   = $completed_site_id;
		if ( ! empty( $import_stats ) ) {
			$redirect_args['epc_handbook_imported'] = 1;
			$redirect_args['epc_project_created']   = isset( $import_stats['project_created'] ) ? (int) $import_stats['project_created'] : 0;
			$redirect_args['epc_project_updated']   = isset( $import_stats['project_updated'] ) ? (int) $import_stats['project_updated'] : 0;
			$redirect_args['epc_partners_created']  = isset( $import_stats['partners_created'] ) ? (int) $import_stats['partners_created'] : 0;
			$redirect_args['epc_partners_updated']  = isset( $import_stats['partners_updated'] ) ? (int) $import_stats['partners_updated'] : 0;
			$redirect_args['epc_deliv_created']     = isset( $import_stats['deliverables_created'] ) ? (int) $import_stats['deliverables_created'] : 0;
			$redirect_args['epc_deliv_updated']     = isset( $import_stats['deliverables_updated'] ) ? (int) $import_stats['deliverables_updated'] : 0;
			$redirect_args['epc_cards_created']     = isset( $import_stats['cards_created'] ) ? (int) $import_stats['cards_created'] : 0;
			$redirect_args['epc_cards_updated']     = isset( $import_stats['cards_updated'] ) ? (int) $import_stats['cards_updated'] : 0;
			$redirect_args['epc_cards_skipped']     = isset( $import_stats['cards_skipped'] ) ? (int) $import_stats['cards_skipped'] : 0;
		}
	}
	$redirect = epc_wizard_done_url( $redirect_args );
	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_epc_network_wizard', 'epc_handle_network_wizard_step' );
add_action( 'admin_post_epc_resume_project_setup', 'epc_wizard_resume_project_setup' );

function epc_wizard_current_project_id() {
	$ids = get_posts(
		array(
			'post_type'        => 'epc_project',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	return $ids ? absint( $ids[0] ) : 0;
}

function epc_wizard_site_partner_ids() {
	$ids = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'   => 200,
			'fields'           => 'ids',
			'orderby'          => 'title',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	return array_map( 'absint', $ids );
}

function epc_wizard_current_field( $post_id, $key ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return '';
	}
	if ( function_exists( 'get_field' ) ) {
		$value = get_field( $key, $post_id );
		if ( is_string( $value ) && '' !== $value ) {
			return $value;
		}
		if ( is_numeric( $value ) && $value ) {
			return (string) $value;
		}
	}
	$value = get_post_meta( $post_id, '_epc_' . $key, true );
	return is_string( $value ) ? $value : '';
}

function epc_wizard_save_site_project() {
	$input = isset( $_POST['epc_project'] ) && is_array( $_POST['epc_project'] ) ? wp_unslash( $_POST['epc_project'] ) : array();
	$name  = isset( $input['project_name'] ) && is_scalar( $input['project_name'] ) ? sanitize_text_field( $input['project_name'] ) : '';
	if ( '' === $name ) {
		wp_die( esc_html__( 'Enter a project name.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	$fields = array(
		'acronym'          => epc_wizard_clean_text( $input, 'acronym' ),
		'agreement_number' => epc_wizard_clean_text( $input, 'agreement_number' ),
		'programme'        => epc_wizard_clean_text( $input, 'programme' ),
		'start_date'       => epc_wizard_clean_text( $input, 'start_date' ),
		'end_date'         => epc_wizard_clean_text( $input, 'end_date' ),
		'coordinator'      => epc_wizard_clean_text( $input, 'coordinator' ),
	);
	$funding = isset( $input['funding'] ) && is_scalar( $input['funding'] ) ? sanitize_textarea_field( $input['funding'] ) : '';
	$summary = isset( $input['summary'] ) && is_scalar( $input['summary'] ) ? sanitize_textarea_field( $input['summary'] ) : '';
	if ( '' !== $fields['start_date'] && ! epc_is_valid_date( $fields['start_date'] ) ) {
		wp_die( esc_html__( 'Enter a valid project start date.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	if ( '' !== $fields['end_date'] && ! epc_is_valid_date( $fields['end_date'] ) ) {
		wp_die( esc_html__( 'Enter a valid project end date.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	if ( $fields['start_date'] && $fields['end_date'] && $fields['end_date'] < $fields['start_date'] ) {
		wp_die( esc_html__( 'The project end date cannot be earlier than its start date.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}

	$project_id = epc_wizard_current_project_id();
	if ( $project_id ) {
		$result = wp_update_post(
			array(
				'ID'           => $project_id,
				'post_title'   => $name,
				'post_excerpt' => $summary,
				'post_content' => $funding,
			),
			true
		);
	} else {
		$result = wp_insert_post(
			array(
				'post_type'    => 'epc_project',
				'post_status'  => 'draft',
				'post_title'   => $name,
				'post_excerpt' => $summary,
				'post_content' => $funding,
				'post_author'  => get_current_user_id(),
			),
			true
		);
	}
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 500 ) );
	}
	$project_id = absint( $result );
	foreach ( $fields as $key => $value ) {
		epc_wizard_update_field( $project_id, $key, $value );
	}
	epc_wizard_update_field( $project_id, 'funding', $funding );

	$settings                 = array_merge( epc_get_settings(), $fields );
	$settings['project_name'] = $name;
	$settings['funding']      = $funding;
	update_option( 'epc_settings', epc_sanitize_settings( $settings ) );
	update_option( 'blogname', $name );

	$state = array(
		'mode'        => 'site',
		'step'        => 2,
		'site_id'     => absint( get_current_blog_id() ),
		'project_id'  => $project_id,
		'partner_ids' => epc_wizard_site_partner_ids(),
		'project'     => array_merge(
			array(
				'project_name' => $name,
				'funding'      => $funding,
				'summary'      => $summary,
			),
			$fields
		),
	);
	update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );
}

function epc_wizard_clean_text( $data, $key ) {
	return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? sanitize_text_field( $data[ $key ] ) : '';
}

function epc_wizard_clean_key_list( $values ) {
	$clean = array();
	if ( ! is_array( $values ) ) {
		return $clean;
	}
	foreach ( $values as $value ) {
		if ( is_scalar( $value ) ) {
			$clean[] = sanitize_key( (string) $value );
		}
	}
	return array_values( array_unique( $clean ) );
}

function epc_wizard_clean_key_map( $values ) {
	$clean = array();
	if ( ! is_array( $values ) ) {
		return $clean;
	}
	foreach ( $values as $key => $value ) {
		if ( is_scalar( $value ) ) {
			$clean[ absint( $key ) ] = sanitize_key( (string) $value );
		}
	}
	return $clean;
}

function epc_wizard_clean_language_map( $values ) {
	$clean = array();
	if ( ! is_array( $values ) ) {
		return $clean;
	}
	foreach ( $values as $key => $value ) {
		$list = is_array( $value ) ? $value : array( $value );
		$languages = epc_sanitize_language_list( $list );
		if ( ! empty( $languages ) ) {
			$clean[ absint( $key ) ] = $languages;
		}
	}
	return $clean;
}

function epc_wizard_resume_project_setup() {
	if ( ! current_user_can( 'manage_network_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to resume project-site setup.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'epc_resume_project_setup' );
	$state = epc_wizard_get_state();
	if ( empty( $state['site_id'] ) || 1 !== (int) $state['step'] ) {
		wp_die( esc_html__( 'There is no incomplete site setup to resume.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	$result = epc_wizard_prepare_site( absint( $state['site_id'] ), $state['project'] );
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 500 ) );
	}
	$state['step']       = 2;
	$state['project_id'] = absint( $result );
	update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );
	wp_safe_redirect( network_admin_url( 'sites.php?page=epc-project-wizard&updated=1' ) );
	exit;
}

function epc_wizard_create_project_site() {
	if ( ! is_multisite() || ! defined( 'SUBDOMAIN_INSTALL' ) || ! SUBDOMAIN_INSTALL ) {
		wp_die( esc_html__( 'The project-site wizard requires a WordPress Multisite network using subdomains.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	if ( ! function_exists( 'wpmu_create_blog' ) ) {
		require_once ABSPATH . 'wp-admin/includes/ms.php';
	}

	$input   = isset( $_POST['epc_project'] ) && is_array( $_POST['epc_project'] ) ? wp_unslash( $_POST['epc_project'] ) : array();
	$name    = isset( $input['project_name'] ) && is_scalar( $input['project_name'] ) ? sanitize_text_field( $input['project_name'] ) : '';
	$slug    = isset( $input['site_slug'] ) && is_scalar( $input['site_slug'] ) ? sanitize_title( $input['site_slug'] ) : '';
	$summary = isset( $input['summary'] ) && is_scalar( $input['summary'] ) ? sanitize_textarea_field( $input['summary'] ) : '';
	$start_date = isset( $input['start_date'] ) && is_scalar( $input['start_date'] ) ? sanitize_text_field( $input['start_date'] ) : '';
	$end_date   = isset( $input['end_date'] ) && is_scalar( $input['end_date'] ) ? sanitize_text_field( $input['end_date'] ) : '';

	if ( '' === $name || '' === $slug || strlen( $slug ) > 63 || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) ) {
		wp_die( esc_html__( 'Enter a project name and a valid subdomain slug.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	if ( '' !== $start_date && ! epc_is_valid_date( $start_date ) ) {
		wp_die( esc_html__( 'Enter a valid project start date.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	if ( '' !== $end_date && ! epc_is_valid_date( $end_date ) ) {
		wp_die( esc_html__( 'Enter a valid project end date.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	if ( $start_date && $end_date && $end_date < $start_date ) {
		wp_die( esc_html__( 'The project end date cannot be earlier than its start date.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}

	$network = get_network();
	if ( ! $network ) {
		wp_die( esc_html__( 'The current network could not be determined.', 'erasmus-project-core' ), '', array( 'response' => 500 ) );
	}
	$domain  = $slug . '.' . $network->domain;
	$site_id = wpmu_create_blog( $domain, '/', $name, get_current_user_id(), array( 'public' => 0 ), (int) $network->id );
	if ( is_wp_error( $site_id ) ) {
		wp_die( esc_html( $site_id->get_error_message() ), '', array( 'response' => 400 ) );
	}

	$state = array(
		'step'       => 1,
		'site_id'    => absint( $site_id ),
		'project'    => array(
			'project_name'     => $name,
			'site_slug'        => $slug,
			'acronym'          => epc_wizard_clean_text( $input, 'acronym' ),
			'agreement_number' => epc_wizard_clean_text( $input, 'agreement_number' ),
			'programme'        => epc_wizard_clean_text( $input, 'programme' ),
			'start_date'       => $start_date,
			'end_date'         => $end_date,
			'coordinator'      => epc_wizard_clean_text( $input, 'coordinator' ),
			'funding'          => isset( $input['funding'] ) && is_scalar( $input['funding'] ) ? sanitize_textarea_field( $input['funding'] ) : '',
			'summary'          => $summary,
			'cri_project_id'   => epc_wizard_clean_text( $input, 'cri_project_id' ),
		),
	);
	update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );

	$result = epc_wizard_prepare_site( $site_id, $state['project'] );
	if ( is_wp_error( $result ) ) {
		wp_die(
			esc_html(
				sprintf(
					/* translators: %1$s: error message, %2$d: created site ID. */
					__( 'The site was created but setup could not finish: %1$s. The private site ID is %2$d; resume or repair setup before continuing.', 'erasmus-project-core' ),
					$result->get_error_message(),
					$site_id
				)
			),
			'',
			array( 'response' => 500 )
		);
	}

	$state['step']       = 2;
	$state['project_id'] = absint( $result );
	update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );
}

function epc_wizard_prepare_site( $site_id, $project ) {
	switch_to_blog( $site_id );

	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( ! is_plugin_active_for_network( EPC_PLUGIN_FILE ) && ! is_plugin_active( EPC_PLUGIN_FILE ) ) {
		$activation = activate_plugin( EPC_PLUGIN_FILE, '', false, true );
		if ( is_wp_error( $activation ) ) {
			restore_current_blog();
			return $activation;
		}
	}

	$theme = wp_get_theme( 'erasmus-project-universal' );
	if ( ! $theme->exists() || ! $theme->is_allowed() ) {
		restore_current_blog();
		return new WP_Error( 'epc_theme_missing', __( 'Install Erasmus Project Universal and enable it for this network before creating project sites.', 'erasmus-project-core' ) );
	}

	switch_theme( 'erasmus-project-universal' );
	update_option( 'blog_public', 0 );
	update_option( 'epc_setup_pending', 1 );
	update_option( 'epc_project_languages', array() );
	update_option( 'epc_project_source_language', '' );

	$settings = epc_default_settings();
	foreach ( array( 'project_name', 'acronym', 'agreement_number', 'programme', 'start_date', 'end_date' ) as $key ) {
		$settings[ $key ] = $project[ $key ];
	}
	$settings['manager_notice'] = '';
	$settings['eu_disclaimer']  = '';
	update_option( 'epc_settings', $settings );
	update_option( 'blogname', $project['project_name'] );

	$project_id = wp_insert_post(
		array(
			'post_type'    => 'epc_project',
			'post_status'  => 'draft',
			'post_title'   => $project['project_name'],
			'post_excerpt' => $project['summary'],
			'post_content' => $project['funding'],
			'post_author'  => get_current_user_id(),
		),
		true
	);
	if ( is_wp_error( $project_id ) ) {
		restore_current_blog();
		return $project_id;
	}

	epc_wizard_update_field( $project_id, 'acronym', $project['acronym'] );
	epc_wizard_update_field( $project_id, 'agreement_number', $project['agreement_number'] );
	epc_wizard_update_field( $project_id, 'programme', $project['programme'] );
	epc_wizard_update_field( $project_id, 'start_date', $project['start_date'] );
	epc_wizard_update_field( $project_id, 'end_date', $project['end_date'] );
	epc_wizard_update_field( $project_id, 'coordinator', $project['coordinator'] );
	epc_wizard_update_field( $project_id, 'funding', $project['funding'] );
	epc_wizard_update_field( $project_id, 'website', '' );
	if ( ! empty( $project['cri_project_id'] ) ) {
		update_post_meta( $project_id, '_epc_cri_project_id', absint( $project['cri_project_id'] ) );
	}

	restore_current_blog();
	return $project_id;
}

function epc_wizard_update_field( $post_id, $field_name, $value ) {
	if ( function_exists( 'update_field' ) ) {
		$field_keys = array(
			'partner' => array(
				'account'       => 'field_65e718f4f42e6',
				'contact-name'  => 'field_65e7192dc2ff7',
				'function'      => 'field_65e71d06bf391',
				'contact_mail'  => 'field_65e71950c2ff8',
				'website'       => 'field_65e71990c2ff9',
				'facebook_page' => 'field_65e71cf0bf390',
				'country'       => 'field_epc_partner_country',
				'flag_code'        => 'field_epc_partner_flag_code',
				'flag-svg'         => 'field_65e732874dea4',
			),
			'epc_project' => array(
				'acronym'          => 'field_epc_project_acronym',
				'agreement_number' => 'field_epc_project_agreement',
				'programme'        => 'field_epc_project_programme',
				'start_date'       => 'field_epc_project_start',
				'end_date'         => 'field_epc_project_end',
				'coordinator'      => 'field_epc_project_coordinator',
				'funding'          => 'field_epc_project_funding',
				'website'          => 'field_epc_project_website',
			),
		);
		$post_type = get_post_type( $post_id );
		$field_key = isset( $field_keys[ $post_type ][ $field_name ] ) ? $field_keys[ $post_type ][ $field_name ] : $field_name;
		update_field( $field_key, $value, $post_id );
	} else {
		update_post_meta( $post_id, '_epc_' . $field_name, $value );
	}
}

function epc_wizard_save_partners() {
	$state = epc_wizard_get_state();
	$rows  = isset( $_POST['partners'] ) && is_array( $_POST['partners'] ) ? wp_unslash( $_POST['partners'] ) : array();
	$valid = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$name  = isset( $row['name'] ) && is_scalar( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
		$email = isset( $row['email'] ) && is_scalar( $row['email'] ) ? sanitize_email( $row['email'] ) : '';
		$raw_flag_code = isset( $row['flag_code'] ) && is_scalar( $row['flag_code'] ) ? sanitize_text_field( $row['flag_code'] ) : '';
		$flag_code = epc_valid_partner_flag_code( $raw_flag_code );
		if ( '' === $name && '' === $email ) {
			continue;
		}
		$contact_email = isset( $row['email'] ) && is_scalar( $row['email'] ) ? sanitize_email( $row['email'] ) : '';
		if ( '' === $name || ! is_email( $contact_email ) ) {
			wp_die( esc_html__( 'Each partner needs a name and a valid email address.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
		}
		if ( '' !== $raw_flag_code && ! $flag_code ) {
			wp_die( esc_html__( 'Select a supported country flag for each partner.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
		}
		$valid[] = array(
			'partner_id'    => isset( $row['partner_id'] ) ? absint( $row['partner_id'] ) : 0,
			'name'          => $name,
			'email'         => $contact_email,
			'contact_name'  => isset( $row['contact_name'] ) && is_scalar( $row['contact_name'] ) ? sanitize_text_field( $row['contact_name'] ) : '',
			'function'      => isset( $row['function'] ) && is_scalar( $row['function'] ) ? sanitize_text_field( $row['function'] ) : '',
			'country'       => isset( $row['country'] ) && is_scalar( $row['country'] ) ? sanitize_text_field( $row['country'] ) : '',
			'flag_code'     => $flag_code,
			'website'       => isset( $row['website'] ) && is_scalar( $row['website'] ) ? esc_url_raw( $row['website'], array( 'http', 'https' ) ) : '',
			'facebook_page' => isset( $row['facebook_page'] ) && is_scalar( $row['facebook_page'] ) ? esc_url_raw( $row['facebook_page'], array( 'http', 'https' ) ) : '',
		);
	}

	if ( empty( $valid ) || empty( $state['site_id'] ) ) {
		wp_die( esc_html__( 'Add at least one partner before continuing.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	$emails = array_map( 'strtolower', array_column( $valid, 'email' ) );
	if ( count( array_unique( $emails ) ) !== count( $emails ) ) {
		wp_die( esc_html__( 'Each partner must use a unique email address in this project.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}

	switch_to_blog( absint( $state['site_id'] ) );
	$created = isset( $state['partner_ids'] ) && is_array( $state['partner_ids'] ) ? array_map( 'absint', $state['partner_ids'] ) : array();
		foreach ( $valid as $partner ) {
		$partner_id = 0;
		if ( ! empty( $partner['partner_id'] ) && 'partner' === get_post_type( $partner['partner_id'] ) ) {
			$partner_id = absint( $partner['partner_id'] );
		}
		if ( ! $partner_id ) {
		$existing = get_posts(
			array(
				'post_type'        => 'partner',
				'post_status'      => array( 'draft', 'publish', 'pending', 'private' ),
				'posts_per_page'   => 2,
				'fields'           => 'ids',
				'meta_key'         => '_epc_wizard_email',
				'meta_value'       => strtolower( $partner['email'] ),
				'suppress_filters' => true,
			)
		);
		if ( count( $existing ) > 1 ) {
			restore_current_blog();
			wp_die( esc_html__( 'Duplicate partner records were found for an email address. Resolve them before continuing.', 'erasmus-project-core' ), '', array( 'response' => 409 ) );
		}
		$partner_id = ! empty( $existing ) ? absint( $existing[0] ) : wp_insert_post(
			array(
				'post_type'    => 'partner',
				'post_status'  => 'draft',
				'post_title'   => $partner['name'],
				'post_content' => '',
				'post_author'  => get_current_user_id(),
			),
			true
		);
				if ( is_wp_error( $partner_id ) ) {
			restore_current_blog();
			wp_die( esc_html( $partner_id->get_error_message() ), '', array( 'response' => 500 ) );
		}
		$partner_id = absint( $partner_id );
		}
		if ( get_the_title( $partner_id ) !== $partner['name'] ) {
			wp_update_post( array( 'ID' => $partner_id, 'post_title' => $partner['name'] ) );
		}
		if ( ! in_array( $partner_id, $created, true ) ) {
			$created[] = $partner_id;
		}
		update_post_meta( $partner_id, '_epc_wizard_email', strtolower( $partner['email'] ) );
		epc_wizard_update_field( $partner_id, 'contact-name', $partner['contact_name'] );
		epc_wizard_update_field( $partner_id, 'function', $partner['function'] );
		epc_wizard_update_field( $partner_id, 'contact_mail', $partner['email'] );
		epc_wizard_update_field( $partner_id, 'country', $partner['country'] );
		epc_wizard_update_field( $partner_id, 'flag_code', $partner['flag_code'] );
		epc_partner_flag_svg_sync( $partner_id, $partner['flag_code'] );
		epc_wizard_update_field( $partner_id, 'website', $partner['website'] );
		epc_wizard_update_field( $partner_id, 'facebook_page', $partner['facebook_page'] );
		$state['partner_ids'] = $created;
		update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );
	}
	restore_current_blog();

	$state['partner_ids'] = $created;
	$state['step']        = 3;
	update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );
}

/**
 * Reads the Polylang language configuration of a project site from its own database.
 *
 * Works from Network Admin even when Polylang is activated on the subsite only and
 * its PHP functions are therefore not loaded.
 *
 * @param int $site_id Project site ID.
 * @return array|WP_Error
 */
function epc_wizard_languages_for_site( $site_id ) {
	global $wpdb;
	switch_to_blog( absint( $site_id ) );

	$settings = get_option( 'polylang' );
	$default  = is_array( $settings ) && ! empty( $settings['default_lang'] ) ? sanitize_key( (string) $settings['default_lang'] ) : '';

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT t.slug, t.name, t.term_group, tt.description FROM {$wpdb->terms} AS t INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s ORDER BY t.term_group ASC, t.term_id ASC",
			'language'
		)
	);
	restore_current_blog();

	$languages = array();
	if ( is_array( $rows ) ) {
		foreach ( $rows as $row ) {
			$slug = sanitize_key( (string) $row->slug );
			if ( '' === $slug ) {
				continue;
			}
			$meta   = maybe_unserialize( (string) $row->description );
			$locale = is_array( $meta ) && ! empty( $meta['locale'] ) ? sanitize_text_field( (string) $meta['locale'] ) : $slug;
			$languages[ $slug ] = array(
				'name'   => sanitize_text_field( (string) $row->name ),
				'locale' => $locale,
			);
		}
	}
	if ( empty( $languages ) ) {
		return new WP_Error( 'epc_polylang_missing', __( 'No language found on the project site: add the project languages in its Polylang settings, then reload this page.', 'erasmus-project-core' ) );
	}
	if ( '' === $default || ! isset( $languages[ $default ] ) ) {
		$keys    = array_keys( $languages );
		$default = (string) $keys[0];
	}
	return array(
		'languages' => $languages,
		'default'   => sanitize_key( $default ),
	);
}

/**
 * Assigns a language to a post of the currently switched site, without relying on
 * Polylang being loaded in the current request.
 *
 * @param int    $post_id Post ID on the switched site.
 * @param string $slug    Polylang language slug.
 * @return bool
 */
function epc_wizard_set_post_language( $post_id, $slug ) {
	global $wpdb;
	$post_id = absint( $post_id );
	$slug    = sanitize_key( (string) $slug );
	if ( ! $post_id || '' === $slug ) {
		return false;
	}
	if ( function_exists( 'pll_set_post_language' ) ) {
		pll_set_post_language( $post_id, $slug );
		return true;
	}
	$term_taxonomy_id = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT tt.term_taxonomy_id FROM {$wpdb->terms} AS t INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.slug = %s LIMIT 1",
			'language',
			$slug
		)
	);
	if ( ! $term_taxonomy_id ) {
		return false;
	}
	$current = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT tt.term_taxonomy_id FROM {$wpdb->term_taxonomy} AS tt INNER JOIN {$wpdb->term_relationships} AS tr ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy = %s AND tr.object_id = %d",
			'language',
			$post_id
		)
	);
	foreach ( $current as $old ) {
		if ( (int) $old === $term_taxonomy_id ) {
			clean_post_cache( $post_id );
			return true;
		}
		$wpdb->delete( $wpdb->term_relationships, array( 'object_id' => $post_id, 'term_taxonomy_id' => (int) $old ) );
	}
	$wpdb->insert(
		$wpdb->term_relationships,
		array(
			'object_id'        => $post_id,
			'term_taxonomy_id' => $term_taxonomy_id,
			'term_order'       => 0,
		)
	);
	clean_post_cache( $post_id );
	return true;
}

function epc_wizard_is_english_language( $language ) {
	return isset( $language['locale'] ) && is_string( $language['locale'] ) && 1 === preg_match( '/^en(?:[_-]|$)/i', $language['locale'] );
}

function epc_wizard_save_languages() {
	$state = epc_wizard_get_state();
	if ( empty( $state['site_id'] ) ) {
		wp_die( esc_html__( 'The project site is missing from this wizard.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	$data = epc_wizard_languages_for_site( $state['site_id'] );
	if ( is_wp_error( $data ) ) {
		wp_die( esc_html( $data->get_error_message() ), '', array( 'response' => 400 ) );
	}

	$input          = isset( $_POST['languages'] ) ? epc_wizard_clean_key_list( wp_unslash( $_POST['languages'] ) ) : array();
	$source_language = isset( $_POST['source_language'] ) && is_string( $_POST['source_language'] ) ? sanitize_key( wp_unslash( $_POST['source_language'] ) ) : '';
	$default_language = $data['default'];
	if (
		! $default_language
		|| ! isset( $data['languages'][ $default_language ] )
		|| ! epc_wizard_is_english_language( $data['languages'][ $default_language ] )
		|| ! in_array( $default_language, $input, true )
		|| $default_language !== $source_language
	) {
		wp_die( esc_html__( 'Set the Polylang default language to English on this project site, then select it as the source language.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	$selected = array_values( array_unique( array_intersect( $input, array_keys( $data['languages'] ) ) ) );
	if ( empty( $selected ) ) {
		wp_die( esc_html__( 'Select at least one project language.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	if ( 1 === count( $selected ) ) {
		wp_die( esc_html__( 'Select at least one translation language in addition to English.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}

	switch_to_blog( absint( $state['site_id'] ) );
	update_option( 'epc_project_languages', $selected );
	update_option( 'epc_project_source_language', $default_language );
	epc_wizard_set_post_language( absint( $state['project_id'] ), $default_language );
	foreach ( $state['partner_ids'] as $partner_id ) {
		epc_wizard_set_post_language( absint( $partner_id ), $default_language );
	}
	restore_current_blog();

	$state['languages'] = $selected;
	$state['source_language'] = $default_language;
	$state['language_names'] = array();
	foreach ( $selected as $language_slug ) {
		$state['language_names'][ $language_slug ] = $data['languages'][ $language_slug ]['name'];
	}
	$state['step'] = 4;
	update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );
}

function epc_wizard_partner_email( $partner_id ) {
	if ( function_exists( 'get_field' ) ) {
		$email = get_field( 'contact_mail', $partner_id );
		if ( is_string( $email ) && is_email( $email ) ) {
			return $email;
		}
	}
	$email = get_post_meta( $partner_id, '_epc_contact_mail', true );
	return is_string( $email ) && is_email( $email ) ? $email : '';
}

function epc_wizard_assign_partner_accounts() {
	$state = epc_wizard_get_state();
	$site_id = isset( $state['site_id'] ) ? absint( $state['site_id'] ) : 0;
	$assignments = isset( $_POST['partner_languages'] ) ? epc_wizard_clean_language_map( wp_unslash( $_POST['partner_languages'] ) ) : array();
	$posted_users = isset( $_POST['partner_users'] ) && is_array( $_POST['partner_users'] ) ? wp_unslash( $_POST['partner_users'] ) : array();
	$allowed = isset( $state['languages'] ) && is_array( $state['languages'] ) ? $state['languages'] : array();
	$targets = array_values( array_diff( $allowed, array( $state['source_language'] ) ) );
	if ( ! $site_id ) {
		wp_die( esc_html__( 'Partner records are missing from this wizard.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}

	$valid = array();
	$seen_users = array();
	switch_to_blog( $site_id );
	foreach ( $state['partner_ids'] as $partner_id ) {
		$partner_id = absint( $partner_id );
		$languages  = isset( $assignments[ $partner_id ] ) ? $assignments[ $partner_id ] : array();
		$languages  = array_values( array_intersect( $languages, $targets ) );
		$user_id    = isset( $posted_users[ $partner_id ] ) ? absint( $posted_users[ $partner_id ] ) : 0;
		$partner_title = get_the_title( $partner_id );
		if ( ! $user_id ) {
			if ( ! empty( $languages ) ) {
				update_post_meta( $partner_id, epc_partner_languages_meta_key(), $languages );
				$valid[ $partner_id ] = array(
					'user_id'   => 0,
					'languages' => $languages,
				);
			}
			continue;
		}
		if ( empty( $languages ) ) {
			restore_current_blog();
			wp_die( esc_html( sprintf( __( 'Select at least one translation language for %s.', 'erasmus-project-core' ), $partner_title ) ), '', array( 'response' => 400 ) );
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			restore_current_blog();
			wp_die( esc_html( sprintf( __( 'The selected account for %s does not exist. Reload the step and search again.', 'erasmus-project-core' ), $partner_title ) ), '', array( 'response' => 400 ) );
		}
		if ( isset( $seen_users[ $user_id ] ) ) {
			restore_current_blog();
			wp_die( esc_html__( 'An existing account can only be associated with one partner in this project.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
		}
		$seen_users[ $user_id ] = $partner_id;
		$valid[ $partner_id ] = array(
			'user_id'   => $user_id,
			'languages' => $languages,
		);
	}
	epc_ensure_translator_role();
	foreach ( $valid as $partner_id => $assignment ) {
		$user_id = absint( $assignment['user_id'] );
		$languages = $assignment['languages'];
		if ( ! $user_id ) {
			continue;
		}
		$linked_partner = absint( get_user_meta( $user_id, epc_user_partner_meta_key( $site_id ), true ) );
		if ( $linked_partner && $linked_partner !== absint( $partner_id ) ) {
			restore_current_blog();
			wp_die( esc_html__( 'An existing account is already associated with another partner. Detach it from that partner first.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
		}
		if ( ! is_super_admin( $user_id ) && ! is_user_member_of_blog( $user_id, $site_id ) ) {
			$added = add_user_to_blog( $site_id, $user_id, 'epc_translator' );
			if ( is_wp_error( $added ) ) {
				restore_current_blog();
				wp_die( esc_html( $added->get_error_message() ), '', array( 'response' => 400 ) );
			}
		}
		if ( ! is_super_admin( $user_id ) ) {
			$site_user = new WP_User( $user_id );
			$roles = array_values( (array) $site_user->roles );
			if ( array( 'subscriber' ) === $roles ) {
				$site_user->set_role( 'epc_translator' );
			}
			$site_user->add_cap( 'epc_translate_content', true );
		}
		update_user_meta( $user_id, epc_translator_languages_meta_key( $site_id ), $languages );
		update_user_meta( $user_id, epc_translator_language_meta_key( $site_id ), $languages[0] );
		update_user_meta( $user_id, epc_user_partner_meta_key( $site_id ), absint( $partner_id ) );
		update_post_meta( absint( $partner_id ), epc_partner_languages_meta_key(), $languages );
		epc_set_partner_account_user( absint( $partner_id ), $user_id );
		update_post_meta( absint( $partner_id ), '_epc_last_account_user', $user_id );
		epc_wizard_update_field( $partner_id, 'account', $user_id );
	}
	restore_current_blog();

	$state['partner_languages'] = array_map(
		function ( $assignment ) {
			return $assignment['languages'];
		},
		$valid
	);
	$state['step'] = 5;
	update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );
}

function epc_wizard_finalize_site() {
	$state = epc_wizard_get_state();
	$site_id = isset( $state['site_id'] ) ? absint( $state['site_id'] ) : 0;
	if ( ! $site_id || empty( $state['languages'] ) ) {
		wp_die( esc_html__( 'The project site or its languages are missing.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}

	$input = isset( $_POST['epc_palette'] ) && is_array( $_POST['epc_palette'] ) ? wp_unslash( $_POST['epc_palette'] ) : array();
	$colors = array();
	foreach ( array( 'primary', 'secondary', 'accent', 'background', 'background_alt', 'text' ) as $key ) {
		$colors[ $key ] = isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? sanitize_hex_color( $input[ $key ] ) : null;
		if ( ! $colors[ $key ] ) {
			wp_die( esc_html__( 'Choose a valid hexadecimal value for each project colour.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
		}
	}
	if ( ! epc_is_valid_palette( $colors ) ) {
		wp_die( esc_html__( 'The selected palette does not meet the WCAG contrast requirements. Adjust the colours before publishing this site.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}

	switch_to_blog( $site_id );
	$settings = array_merge( epc_get_settings(), $state['project'], $colors );
	unset( $settings['site_slug'], $settings['summary'], $settings['coordinator'], $settings['funding'] );
	$settings['project_name'] = $state['project']['project_name'];
	$settings['coordinator']  = $state['project']['coordinator'];
	$settings['funding']      = $state['project']['funding'];
	if ( ! empty( $_FILES['epc_project_logo']['name'] ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$logo_id = media_handle_upload( 'epc_project_logo', absint( $state['project_id'] ) );
		if ( is_wp_error( $logo_id ) ) {
			restore_current_blog();
			wp_die( esc_html( $logo_id->get_error_message() ), '', array( 'response' => 400 ) );
		}
		$logo_id = absint( $logo_id );
		$settings['project_logo_id'] = $logo_id;
		set_post_thumbnail( absint( $state['project_id'] ), $logo_id );
		epc_wizard_update_field( absint( $state['project_id'] ), 'logo', $logo_id );
	}
	$settings = epc_sanitize_settings( $settings );
	update_option( 'epc_settings', $settings );

	$publish_result = epc_wizard_publish_post( absint( $state['project_id'] ) );
	if ( is_wp_error( $publish_result ) ) {
		restore_current_blog();
		wp_die( esc_html( $publish_result->get_error_message() ), '', array( 'response' => 500 ) );
	}
	foreach ( $state['partner_ids'] as $partner_id ) {
		$publish_result = epc_wizard_publish_post( absint( $partner_id ) );
		if ( is_wp_error( $publish_result ) ) {
			restore_current_blog();
			wp_die( esc_html( $publish_result->get_error_message() ), '', array( 'response' => 500 ) );
		}
	}
		if ( 'site' !== epc_wizard_mode() ) {
		update_option( 'blog_public', 1 );
		update_blog_status( $site_id, 'public', 1 );
		if ( 1 !== (int) get_blog_status( $site_id, 'public' ) ) {
			restore_current_blog();
			wp_die( esc_html__( 'The project site could not be made public. It remains blocked until this setting is corrected.', 'erasmus-project-core' ), '', array( 'response' => 500 ) );
		}
	}
	update_option( 'epc_setup_pending', 0 );
	restore_current_blog();

	$state['step'] = 6;
	update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );
	return $site_id;
}

function epc_wizard_import_and_finish() {
	$state   = epc_wizard_get_state();
	$site_id = isset( $state['site_id'] ) ? absint( $state['site_id'] ) : 0;
	if ( ! $site_id ) {
		wp_die( esc_html__( 'The project site is missing.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	$stats = array();
	if ( empty( $_POST['epc_skip_import'] ) ) {
		$raw = epc_handbook_submitted_raw();
		if ( is_wp_error( $raw ) ) {
			wp_die( esc_html( $raw->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			wp_die( esc_html__( 'The handbook JSON could not be read. Check that the uploaded file or pasted text is valid JSON.', 'erasmus-project-core' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$switched = get_current_blog_id() !== $site_id;
		if ( $switched ) {
			switch_to_blog( $site_id );
		}
		$result = epc_handbook_import_payload( $data );
		if ( $switched ) {
			restore_current_blog();
		}
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$stats = $result;
	}
	delete_user_meta( get_current_user_id(), epc_wizard_state_key() );
	return array( 'site_id' => $site_id, 'stats' => $stats );
}

function epc_wizard_back_to_languages_form() {
	$action = 'network' === epc_wizard_mode() ? network_admin_url( 'admin-post.php' ) : admin_url( 'admin-post.php' );
	echo '<form method="post" action="' . esc_url( $action ) . '" style="margin:0 0 1em">';
	echo '<input type="hidden" name="action" value="epc_wizard_back_languages">';
	wp_nonce_field( 'epc_wizard_back_languages' );
	submit_button( __( '← Back to languages', 'erasmus-project-core' ), 'secondary', 'submit', false );
	echo '</form>';
}

function epc_wizard_back_languages_handle() {
	if ( ! epc_wizard_user_can_run() ) {
		wp_die( esc_html__( 'You are not allowed to configure this project site.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'epc_wizard_back_languages' );
	$state = epc_wizard_get_state();
	if ( ! empty( $state['step'] ) && (int) $state['step'] >= 4 ) {
		$state['step'] = 3;
		update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );
	}
	$url = 'network' === epc_wizard_mode() ? network_admin_url( 'sites.php?page=epc-project-wizard' ) : epc_site_wizard_url();
	wp_safe_redirect( $url );
	exit;
}
add_action( 'admin_post_epc_wizard_back_languages', 'epc_wizard_back_languages_handle' );

function epc_wizard_form_start( $step ) {
	$action = 'network' === epc_wizard_mode() ? network_admin_url( 'admin-post.php' ) : admin_url( 'admin-post.php' );
	echo '<form method="post" action="' . esc_url( $action ) . '" enctype="multipart/form-data">';
	echo '<input type="hidden" name="action" value="epc_network_wizard"><input type="hidden" name="epc_step" value="' . esc_attr( $step ) . '">';
	wp_nonce_field( 'epc_wizard_step_' . $step );
}

function epc_render_network_wizard() {
	if ( ! current_user_can( 'manage_network_options' ) ) {
		return;
	}
	epc_render_wizard_screen( 'network' );
}

function epc_render_site_wizard() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	epc_render_wizard_screen( 'site' );
}

function epc_render_wizard_screen( $mode ) {
	$state = epc_wizard_get_state();
	$title = 'network' === $mode
		? __( 'Create an Erasmus+ project site', 'erasmus-project-core' )
		: __( 'Erasmus Project setup assistant', 'erasmus-project-core' );
	echo '<div class="wrap"><h1>' . esc_html( $title ) . '</h1>';
	if ( isset( $_GET['completed'], $_GET['site_id'] ) ) {
		$completed_site_id = absint( $_GET['site_id'] );
		$completed_url     = get_site_url( $completed_site_id );
		$message           = 'network' === $mode
			? __( 'Project site setup is complete and the site is public.', 'erasmus-project-core' )
			: __( 'Site setup is complete.', 'erasmus-project-core' );
		if ( ! empty( $_GET['epc_handbook_imported'] ) ) {
			$message .= ' ' . sprintf(
				__( 'Handbook imported: project %1$d created / %2$d updated, partners %3$d created / %4$d updated, deliverables %5$d created / %6$d updated, cards %7$d created / %8$d updated.', 'erasmus-project-core' ),
				isset( $_GET['epc_project_created'] ) ? absint( $_GET['epc_project_created'] ) : 0,
				isset( $_GET['epc_project_updated'] ) ? absint( $_GET['epc_project_updated'] ) : 0,
				isset( $_GET['epc_partners_created'] ) ? absint( $_GET['epc_partners_created'] ) : 0,
				isset( $_GET['epc_partners_updated'] ) ? absint( $_GET['epc_partners_updated'] ) : 0,
				isset( $_GET['epc_deliv_created'] ) ? absint( $_GET['epc_deliv_created'] ) : 0,
				isset( $_GET['epc_deliv_updated'] ) ? absint( $_GET['epc_deliv_updated'] ) : 0,
				isset( $_GET['epc_cards_created'] ) ? absint( $_GET['epc_cards_created'] ) : 0,
				isset( $_GET['epc_cards_updated'] ) ? absint( $_GET['epc_cards_updated'] ) : 0
			);
		}
		echo '<div class="notice notice-success"><p>' . esc_html( $message ) . ' <a href="' . esc_url( $completed_url ) . '">' . esc_html( $completed_url ) . '</a></p></div>';
	} elseif ( isset( $_GET['updated'] ) ) {
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Wizard step saved.', 'erasmus-project-core' ) . '</p></div>';
	}

	if ( empty( $state ) ) {
		if ( 'network' === $mode ) {
			epc_wizard_render_project_step();
		} else {
			epc_wizard_render_site_project_step();
		}
	} elseif ( 2 === (int) $state['step'] ) {
		epc_wizard_render_partners_step( $state );
	} elseif ( 3 === (int) $state['step'] ) {
		epc_wizard_render_languages_step( $state );
	} elseif ( 4 === (int) $state['step'] ) {
		epc_wizard_render_accounts_step( $state );
	} elseif ( 5 === (int) $state['step'] ) {
		epc_wizard_render_palette_step( $state );
	} elseif ( 6 === (int) $state['step'] ) {
		epc_wizard_render_contents_step( $state );
	} elseif ( 'network' === $mode ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'A site was created, but wizard setup is incomplete. Retry setup after resolving the reported issue. Keep the site private until the wizard is complete.', 'erasmus-project-core' ) . '</p></div>';
		if ( ! empty( $state['site_id'] ) && ! empty( $state['project'] ) ) {
			echo '<form method="post" action="' . esc_url( network_admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="epc_resume_project_setup">';
			wp_nonce_field( 'epc_resume_project_setup' );
			submit_button( __( 'Retry project-site setup', 'erasmus-project-core' ) );
			echo '</form>';
		}
	} else {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'The assistant session expired. Start again from step 1; nothing already saved on the site is lost.', 'erasmus-project-core' ) . '</p><p><a class="button" href="' . esc_url( epc_site_wizard_url() ) . '">' . esc_html__( 'Restart the assistant', 'erasmus-project-core' ) . '</a></p></div>';
	}
	echo '</div>';
}

function epc_wizard_render_site_project_step() {
	$project_id = epc_wizard_current_project_id();
	$settings   = epc_get_settings();
	$values     = array();
	if ( $project_id ) {
		$post                   = get_post( $project_id );
		$values['project_name'] = $post ? $post->post_title : '';
		$values['summary']      = $post ? $post->post_excerpt : '';
		$values['funding']      = $post ? $post->post_content : '';
	} else {
		$values['project_name'] = isset( $settings['project_name'] ) ? $settings['project_name'] : '';
		$values['summary']      = '';
		$values['funding']      = '';
	}
	foreach ( array( 'acronym', 'agreement_number', 'programme', 'start_date', 'end_date', 'coordinator' ) as $key ) {
		$value = epc_wizard_current_field( $project_id, $key );
		if ( '' === $value && isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) ) {
			$value = $settings[ $key ];
		}
		$values[ $key ] = $value;
	}
	echo '<h2>' . esc_html__( 'Step 1 — Project information (English source)', 'erasmus-project-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'This assistant completes the project site that already exists: project identity, partners, Polylang languages, translator accounts and colours. Each step reuses what is already on the site.', 'erasmus-project-core' ) . '</p>';
	epc_wizard_form_start( 1 );
	echo '<table class="form-table"><tbody>';
	$fields = array(
		'project_name'     => array( __( 'Project name in English', 'erasmus-project-core' ), 'text' ),
		'acronym'          => array( __( 'Acronym', 'erasmus-project-core' ), 'text' ),
		'agreement_number' => array( __( 'Erasmus+ agreement number', 'erasmus-project-core' ), 'text' ),
		'programme'        => array( __( 'Programme', 'erasmus-project-core' ), 'text' ),
		'start_date'       => array( __( 'Start date', 'erasmus-project-core' ), 'date' ),
		'end_date'         => array( __( 'End date', 'erasmus-project-core' ), 'date' ),
		'coordinator'      => array( __( 'Coordinator', 'erasmus-project-core' ), 'text' ),
		'funding'          => array( __( 'Funding information (English)', 'erasmus-project-core' ), 'textarea' ),
		'summary'          => array( __( 'Project summary (English)', 'erasmus-project-core' ), 'textarea' ),
	);
	foreach ( $fields as $key => $field ) {
		$value = isset( $values[ $key ] ) ? $values[ $key ] : '';
		echo '<tr><th scope="row"><label for="epc-site-project-' . esc_attr( $key ) . '">' . esc_html( $field[0] ) . '</label></th><td>';
		if ( 'textarea' === $field[1] ) {
			echo '<textarea class="large-text" rows="4" id="epc-site-project-' . esc_attr( $key ) . '" name="epc_project[' . esc_attr( $key ) . ']">' . esc_textarea( $value ) . '</textarea>';
		} else {
			echo '<input class="regular-text" id="epc-site-project-' . esc_attr( $key ) . '" type="' . esc_attr( $field[1] ) . '" name="epc_project[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"' . ( 'project_name' === $key ? ' required' : '' ) . '>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	submit_button( __( 'Save project information and continue', 'erasmus-project-core' ) );
	echo '</form>';
}

function epc_wizard_cri_auth_site_id() {
	$auth = get_option( 'epc_cri_sync_auth', array() );
	if ( is_array( $auth ) && ! empty( $auth['username'] ) && ! empty( $auth['password'] ) ) {
		return absint( get_current_blog_id() );
	}
	$sites = function_exists( 'get_sites' ) ? get_sites( array( 'number' => 200, 'fields' => 'ids' ) ) : array();
	foreach ( $sites as $site_id ) {
		$site_auth = get_blog_option( (int) $site_id, 'epc_cri_sync_auth', array() );
		if ( is_array( $site_auth ) && ! empty( $site_auth['username'] ) && ! empty( $site_auth['password'] ) ) {
			return absint( $site_id );
		}
	}
	return 0;
}

function epc_wizard_cri_projects() {
	if ( ! function_exists( 'epc_cri_hub_fetch_projects' ) ) {
		return new WP_Error( 'epc_wizard_cri_missing', __( 'The CRI sync module is not available.', 'erasmus-project-core' ) );
	}
	$auth_site = epc_wizard_cri_auth_site_id();
	$cache_key = 'epc_wizard_cri_projects_' . absint( $auth_site );
	$cached    = get_site_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	if ( $auth_site && $auth_site !== absint( get_current_blog_id() ) ) {
		switch_to_blog( $auth_site );
		$items = epc_cri_hub_fetch_projects();
		restore_current_blog();
	} else {
		$items = epc_cri_hub_fetch_projects();
	}
	if ( is_wp_error( $items ) ) {
		return $items;
	}
	set_site_transient( $cache_key, $items, 10 * MINUTE_IN_SECONDS );
	return $items;
}

function epc_wizard_cri_slug( $website, $title ) {
	$host    = strtolower( (string) wp_parse_url( (string) $website, PHP_URL_HOST ) );
	$network = get_network();
	$domain  = $network ? strtolower( $network->domain ) : '';
	if ( '' !== $host && '' !== $domain && substr( $host, - strlen( $domain ) ) === $domain ) {
		$slug = trim( substr( $host, 0, - strlen( $domain ) ), '.' );
		$slug = sanitize_title( $slug );
		if ( '' !== $slug && strlen( $slug ) <= 63 && preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) ) {
			return $slug;
		}
	}
	return sanitize_title( $title );
}

function epc_wizard_cri_prefill( $item ) {
	$title = isset( $item['title'] ) ? sanitize_text_field( wp_specialchars_decode( wp_strip_all_tags( (string) $item['title'] ), ENT_QUOTES ) ) : '';
	$title = trim( (string) preg_replace( '/^(?:Priv[ée]|Private)\s*:\s*/iu', '', $title ) );
	$website = '';
	if ( ! empty( $item['siteweb'] ) ) {
		$website = (string) $item['siteweb'];
	} elseif ( ! empty( $item['site_web'] ) ) {
		$website = (string) $item['site_web'];
	}
	$acronym = '';
	if ( ! empty( $item['acronym'] ) ) {
		$acronym = sanitize_text_field( (string) $item['acronym'] );
	} elseif ( function_exists( 'epc_cri_hub_guess_acronym' ) ) {
		$acronym = epc_cri_hub_guess_acronym( $title );
	}
	$start_date = ! empty( $item['start_date'] ) && function_exists( 'epc_cri_hub_normalize_date' ) ? epc_cri_hub_normalize_date( (string) $item['start_date'] ) : '';
	$end_date   = ! empty( $item['end_date'] ) && function_exists( 'epc_cri_hub_normalize_date' ) ? epc_cri_hub_normalize_date( (string) $item['end_date'] ) : '';
	$periode    = ! empty( $item['periode'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $item['periode'] ) ) : '';
	if ( '' !== $periode && ( '' === $start_date || '' === $end_date ) && function_exists( 'epc_cri_hub_parse_periode' ) ) {
		$parsed = epc_cri_hub_parse_periode( $periode );
		if ( '' === $start_date && ! empty( $parsed[0] ) ) {
			$start_date = $parsed[0];
		}
		if ( '' === $end_date && ! empty( $parsed[1] ) ) {
			$end_date = $parsed[1];
		}
	}
	$coordinator = ! empty( $item['coordinator'] ) ? sanitize_text_field( (string) $item['coordinator'] ) : '';
	if ( '' === $coordinator && ! empty( $item['partenaires'] ) && is_array( $item['partenaires'] ) ) {
		foreach ( $item['partenaires'] as $partner ) {
			if ( ! is_array( $partner ) || empty( $partner['nature'] ) || empty( $partner['title'] ) ) {
				continue;
			}
			$nature = is_array( $partner['nature'] ) ? implode( ' ', array_map( 'strval', $partner['nature'] ) ) : (string) $partner['nature'];
			if ( false !== stripos( $nature, 'coordinat' ) || false !== stripos( $nature, 'porteur' ) ) {
				$coordinator = sanitize_text_field( wp_strip_all_tags( (string) $partner['title'] ) );
				break;
			}
		}
	}
	$summary = ! empty( $item['excerpt'] ) ? sanitize_textarea_field( wp_strip_all_tags( (string) $item['excerpt'] ) ) : '';
	if ( '' === $summary && ! empty( $item['description'] ) ) {
		$summary = sanitize_textarea_field( wp_strip_all_tags( (string) $item['description'] ) );
	}
	return array(
		'cri_project_id'   => isset( $item['id'] ) ? absint( $item['id'] ) : 0,
		'project_name'     => $title,
		'site_slug'        => epc_wizard_cri_slug( $website, $title ),
		'acronym'          => $acronym,
		'agreement_number' => ! empty( $item['agreement_number'] ) ? sanitize_text_field( (string) $item['agreement_number'] ) : '',
		'programme'        => ! empty( $item['programme'] ) ? sanitize_text_field( (string) $item['programme'] ) : '',
		'start_date'       => $start_date,
		'end_date'         => $end_date,
		'coordinator'      => $coordinator,
		'funding'          => ! empty( $item['funding'] ) ? sanitize_text_field( (string) $item['funding'] ) : '',
		'summary'          => $summary,
	);
}

function epc_wizard_render_project_step() {
	echo '<h2>' . esc_html__( 'Step 1 — Project information (English source)', 'erasmus-project-core' ) . '</h2>';
	$prefill  = array();
	$projects = epc_wizard_cri_projects();
	$selected = isset( $_GET['cri_project'] ) ? absint( $_GET['cri_project'] ) : 0;
	if ( is_wp_error( $projects ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( 'CRI data could not be loaded (%s). You can fill the form manually, or record the CRI API access on a project site and reload this page.', 'erasmus-project-core' ), $projects->get_error_message() ) ) . '</p></div>';
	} elseif ( empty( $projects ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'No project hosted by the CRI was found in the CRI API.', 'erasmus-project-core' ) . '</p></div>';
	} else {
		echo '<p>' . esc_html__( 'Choose a project hosted by the CRI: its name, subdomain, acronym, programme, dates, coordinator and summary are prefilled from the CRI sync data. Every field stays editable before the site is created.', 'erasmus-project-core' ) . '</p>';
		echo '<form method="get" action="' . esc_url( network_admin_url( 'sites.php' ) ) . '" style="margin:0 0 1.5rem">';
		echo '<input type="hidden" name="page" value="epc-project-wizard">';
		echo '<label for="epc-cri-project" style="margin-right:.5rem">' . esc_html__( 'Project hosted by the CRI', 'erasmus-project-core' ) . '</label>';
		echo '<select name="cri_project" id="epc-cri-project">';
		foreach ( $projects as $project_item ) {
			if ( ! is_array( $project_item ) || empty( $project_item['id'] ) ) {
				continue;
			}
			$label   = isset( $project_item['title'] ) ? sanitize_text_field( wp_specialchars_decode( wp_strip_all_tags( (string) $project_item['title'] ), ENT_QUOTES ) ) : '';
			$website = ! empty( $project_item['siteweb'] ) ? (string) $project_item['siteweb'] : ( ! empty( $project_item['site_web'] ) ? (string) $project_item['site_web'] : '' );
			if ( '' !== $website ) {
				$label .= ' — ' . $website;
			}
			echo '<option value="' . esc_attr( absint( $project_item['id'] ) ) . '"' . selected( $selected, absint( $project_item['id'] ), false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
		echo submit_button( __( 'Prefill from the CRI', 'erasmus-project-core' ), 'secondary', 'epc-cri-prefill', false );
		echo '</form>';
		if ( $selected ) {
			foreach ( $projects as $project_item ) {
				if ( is_array( $project_item ) && isset( $project_item['id'] ) && absint( $project_item['id'] ) === $selected ) {
					$prefill = epc_wizard_cri_prefill( $project_item );
					break;
				}
			}
			if ( empty( $prefill ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'This CRI project was not found in the API response.', 'erasmus-project-core' ) . '</p></div>';
			}
		}
	}
	epc_wizard_form_start( 1 );
	echo '<input type="hidden" name="epc_project[cri_project_id]" value="' . esc_attr( isset( $prefill['cri_project_id'] ) ? absint( $prefill['cri_project_id'] ) : 0 ) . '">';
	echo '<table class="form-table"><tbody>';
	$fields = array(
		'project_name'     => array( __( 'Project name in English', 'erasmus-project-core' ), 'text' ),
		'site_slug'        => array( __( 'Subdomain slug', 'erasmus-project-core' ), 'text' ),
		'acronym'          => array( __( 'Acronym', 'erasmus-project-core' ), 'text' ),
		'agreement_number' => array( __( 'Erasmus+ agreement number', 'erasmus-project-core' ), 'text' ),
		'programme'        => array( __( 'Programme', 'erasmus-project-core' ), 'text' ),
		'start_date'       => array( __( 'Start date', 'erasmus-project-core' ), 'date' ),
		'end_date'         => array( __( 'End date', 'erasmus-project-core' ), 'date' ),
		'coordinator'      => array( __( 'Coordinator', 'erasmus-project-core' ), 'text' ),
		'funding'          => array( __( 'Funding information (English)', 'erasmus-project-core' ), 'textarea' ),
		'summary'          => array( __( 'Project summary (English)', 'erasmus-project-core' ), 'textarea' ),
	);
	foreach ( $fields as $key => $field ) {
		$value = isset( $prefill[ $key ] ) ? $prefill[ $key ] : '';
		echo '<tr><th scope="row"><label for="epc-project-' . esc_attr( $key ) . '">' . esc_html( $field[0] ) . '</label></th><td>';
		if ( 'textarea' === $field[1] ) {
			echo '<textarea class="large-text" rows="4" id="epc-project-' . esc_attr( $key ) . '" name="epc_project[' . esc_attr( $key ) . ']"' . ( 'project_name' === $key ? ' required' : '' ) . '>' . esc_textarea( $value ) . '</textarea>';
		} else {
			echo '<input class="regular-text" id="epc-project-' . esc_attr( $key ) . '" type="' . esc_attr( $field[1] ) . '" name="epc_project[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"' . ( in_array( $key, array( 'project_name', 'site_slug' ), true ) ? ' required' : '' ) . '>';
			if ( 'site_slug' === $key ) {
				$network = get_network();
				echo ' .' . esc_html( $network ? $network->domain : '' );
			}
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	submit_button( __( 'Create the project site', 'erasmus-project-core' ) );
	echo '</form><p>' . esc_html__( 'The new site stays private (visible to administrators only) until the final step publishes it.', 'erasmus-project-core' ) . '</p>';
}

function epc_wizard_site_partners_continue() {
	$state = epc_wizard_get_state();
	if ( empty( $state['site_id'] ) ) {
		wp_die( esc_html__( 'The project site is missing from this wizard.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	$state['partner_ids'] = epc_wizard_site_partner_ids();
	$state['step']        = 3;
	update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );
}

function epc_wizard_render_site_partners_step( $state ) {
	echo '<h2>' . esc_html__( 'Step 2 — Partners', 'erasmus-project-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'The partners below are the partner records already on this site, imported by the CRI sync. This list is read-only at this stage.', 'erasmus-project-core' ) . '</p>';
	echo '<div class="notice notice-info"><p>' . esc_html__( 'To add or change a partner: edit the project on new.conseil-recherche-innovation.net (new.cri), then run Projets > Synchroniser avec le CRI on this site and relaunch this assistant. The new partner will appear here, with its email, for the translator accounts.', 'erasmus-project-core' ) . '</p></div>';
	$ids  = isset( $state['partner_ids'] ) && is_array( $state['partner_ids'] ) ? array_map( 'absint', $state['partner_ids'] ) : array();
	$rows = array();
	switch_to_blog( absint( $state['site_id'] ) );
	foreach ( $ids as $partner_id ) {
		if ( ! $partner_id || 'partner' !== get_post_type( $partner_id ) ) {
			continue;
		}
		$rows[] = array(
			'name'    => get_the_title( $partner_id ),
			'country' => epc_wizard_current_field( $partner_id, 'country' ),
			'email'   => epc_wizard_partner_email( $partner_id ),
		);
	}
	restore_current_blog();

	if ( empty( $rows ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'No partner record was found on this site yet. Add the partners on new.cri, run Projets > Synchroniser avec le CRI, then relaunch this assistant. You can also continue now: the accounts will be created during a later run.', 'erasmus-project-core' ) . '</p></div>';
	} else {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Partner', 'erasmus-project-core' ) . '</th><th>' . esc_html__( 'Country', 'erasmus-project-core' ) . '</th><th>' . esc_html__( 'Contact email', 'erasmus-project-core' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $row['name'] ) . '</td><td>' . esc_html( '' !== $row['country'] ? $row['country'] : '—' ) . '</td><td>' . esc_html( '' !== $row['email'] ? $row['email'] : '—' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	epc_wizard_form_start( 2 );
	echo '<p>' . esc_html( sprintf( _n( '%d partner record on this site.', '%d partner records on this site.', count( $rows ), 'erasmus-project-core' ), count( $rows ) ) ) . '</p>';
	submit_button( __( 'Continue to languages', 'erasmus-project-core' ) );
	echo '</form>';
}

function epc_wizard_ensure_coordinator_partner( $state ) {
	if ( empty( $state['site_id'] ) ) {
		return $state;
	}
	$site_id     = absint( $state['site_id'] );
	$coordinator = isset( $state['project']['coordinator'] ) ? (string) $state['project']['coordinator'] : '';
	switch_to_blog( $site_id );
	if ( '' === trim( $coordinator ) && ! empty( $state['project_id'] ) ) {
		$project_post = absint( $state['project_id'] );
		$coordinator  = (string) get_post_meta( $project_post, '_epc_coordinator', true );
		if ( '' === $coordinator && function_exists( 'get_field' ) ) {
			$coordinator = (string) get_field( 'coordinator', $project_post, false );
		}
	}
	$context = isset( $state['project'] ) && is_array( $state['project'] ) ? trim( ( isset( $state['project']['project_name'] ) ? (string) $state['project']['project_name'] : '' ) . ' ' . ( isset( $state['project']['acronym'] ) ? (string) $state['project']['acronym'] : '' ) ) : '';
	if ( '' === $context ) {
		$context = (string) get_option( 'blogname' );
	}
	$profile = function_exists( 'epc_default_greta_partner_profile' ) ? epc_default_greta_partner_profile( $coordinator, '', $context ) : array();
	if ( empty( $profile ) ) {
		restore_current_blog();
		return $state;
	}
	$partner_ids = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);
	$partner_id = 0;
	foreach ( $partner_ids as $candidate_id ) {
		if ( function_exists( 'epc_partner_matches_greta_profile' ) && epc_partner_matches_greta_profile( $candidate_id, $profile ) ) {
			$partner_id = absint( $candidate_id );
			break;
		}
	}
	if ( ! $partner_id ) {
		$partner_id = wp_insert_post(
			array(
				'post_type'    => 'partner',
				'post_status'  => 'draft',
				'post_title'   => $profile['name'],
				'post_content' => '',
				'post_author'  => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $partner_id ) ) {
			restore_current_blog();
			return $state;
		}
		$partner_id = absint( $partner_id );
		epc_wizard_update_field( $partner_id, 'contact-name', $profile['contact_name'] );
		epc_wizard_update_field( $partner_id, 'contact_mail', $profile['email'] );
		epc_wizard_update_field( $partner_id, 'website', $profile['website'] );
		epc_wizard_update_field( $partner_id, 'country', $profile['country'] );
		epc_wizard_update_field( $partner_id, 'flag_code', $profile['flag_code'] );
		if ( function_exists( 'epc_partner_flag_svg_sync' ) ) {
			epc_partner_flag_svg_sync( $partner_id, $profile['flag_code'] );
		}
		update_post_meta( $partner_id, '_epc_wizard_email', strtolower( $profile['email'] ) );
		update_post_meta( $partner_id, '_epc_default_coordinator', '1' );
	}
	restore_current_blog();

	$known_ids = isset( $state['partner_ids'] ) && is_array( $state['partner_ids'] ) ? array_map( 'absint', $state['partner_ids'] ) : array();
	if ( $partner_id ) {
		$known_ids = array_values( array_diff( $known_ids, array( $partner_id ) ) );
		array_unshift( $known_ids, $partner_id );
		if ( ! isset( $state['partner_ids'] ) || array_map( 'absint', (array) $state['partner_ids'] ) !== $known_ids ) {
			$state['partner_ids'] = $known_ids;
			update_user_meta( get_current_user_id(), epc_wizard_state_key(), $state );
		}
	}
	return $state;
}

function epc_wizard_render_partners_step( $state ) {
	$state = epc_wizard_ensure_coordinator_partner( $state );
	if ( 'site' === epc_wizard_mode() ) {
		epc_wizard_render_site_partners_step( $state );
		return;
	}
	echo '<h2>' . esc_html__( 'Step 2 — Select partners', 'erasmus-project-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'Edit the partners already on the site or add new ones. Each partner needs a unique contact email for account creation.', 'erasmus-project-core' ) . '</p>';
	$site_url = get_site_url( absint( $state['site_id'] ) );
	echo '<p><a href="' . esc_url( $site_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open the project site', 'erasmus-project-core' ) . '</a></p>';
	$rows = array();
	if ( ! empty( $state['partner_ids'] ) && is_array( $state['partner_ids'] ) ) {
		switch_to_blog( absint( $state['site_id'] ) );
		foreach ( $state['partner_ids'] as $partner_id ) {
			$partner_id = absint( $partner_id );
			if ( ! $partner_id || 'partner' !== get_post_type( $partner_id ) ) {
				continue;
			}
			$rows[] = array(
				'partner_id'    => $partner_id,
				'name'          => get_the_title( $partner_id ),
				'email'         => epc_wizard_partner_email( $partner_id ),
				'contact_name'  => epc_wizard_current_field( $partner_id, 'contact-name' ),
				'function'      => epc_wizard_current_field( $partner_id, 'function' ),
				'country'       => epc_wizard_current_field( $partner_id, 'country' ),
				'flag_code'     => epc_wizard_current_field( $partner_id, 'flag_code' ),
				'website'       => epc_wizard_current_field( $partner_id, 'website' ),
				'facebook_page' => epc_wizard_current_field( $partner_id, 'facebook_page' ),
			);
		}
		restore_current_blog();
	}
	if ( empty( $rows ) ) {
		$rows[] = array();
	}
	epc_wizard_form_start( 2 );
	echo '<div id="epc-wizard-partners">';
	foreach ( $rows as $index => $row ) {
		echo epc_wizard_partner_row( $index, $row );
	}
	echo '</div><p><button type="button" class="button" id="epc-add-partner">' . esc_html__( 'Add another partner', 'erasmus-project-core' ) . '</button></p>';
	echo '<template id="epc-partner-row-template">' . epc_wizard_partner_row( '__INDEX__', array() ) . '</template>';
	submit_button( __( 'Save partners and continue', 'erasmus-project-core' ) );
	echo '</form>';
}

function epc_wizard_partner_row( $index, $partner = array() ) {
	$partner = wp_parse_args(
		is_array( $partner ) ? $partner : array(),
		array(
			'partner_id'    => 0,
			'name'          => '',
			'email'         => '',
			'contact_name'  => '',
			'function'      => '',
			'country'       => '',
			'flag_code'     => '',
			'website'       => '',
			'facebook_page' => '',
		)
	);
	ob_start();
	?>
	<fieldset class="epc-wizard-partner-row" style="border:1px solid #c3c4c7;padding:1rem;margin:1rem 0">
		<legend><?php echo esc_html__( 'Partner', 'erasmus-project-core' ); ?></legend>
		<input type="hidden" name="partners[<?php echo esc_attr( $index ); ?>][partner_id]" value="<?php echo esc_attr( absint( $partner['partner_id'] ) ); ?>">
		<p><label><?php echo esc_html__( 'Organisation name', 'erasmus-project-core' ); ?><br><input class="regular-text" required name="partners[<?php echo esc_attr( $index ); ?>][name]" value="<?php echo esc_attr( $partner['name'] ); ?>"></label></p>
		<p><label><?php echo esc_html__( 'Account email (required)', 'erasmus-project-core' ); ?><br><input class="regular-text" required type="email" name="partners[<?php echo esc_attr( $index ); ?>][email]" value="<?php echo esc_attr( $partner['email'] ); ?>"></label></p>
		<p><label><?php echo esc_html__( 'Contact name', 'erasmus-project-core' ); ?><br><input class="regular-text" name="partners[<?php echo esc_attr( $index ); ?>][contact_name]" value="<?php echo esc_attr( $partner['contact_name'] ); ?>"></label></p>
		<p><label><?php echo esc_html__( 'Function', 'erasmus-project-core' ); ?><br><input class="regular-text" name="partners[<?php echo esc_attr( $index ); ?>][function]" value="<?php echo esc_attr( $partner['function'] ); ?>"></label></p>
		<p><label><?php echo esc_html__( 'Country', 'erasmus-project-core' ); ?><br><input class="regular-text" name="partners[<?php echo esc_attr( $index ); ?>][country]" value="<?php echo esc_attr( $partner['country'] ); ?>"></label></p>
		<p><label><?php echo esc_html__( 'Country flag (optional)', 'erasmus-project-core' ); ?><br><select name="partners[<?php echo esc_attr( $index ); ?>][flag_code]"><option value=""><?php echo esc_html__( 'No flag', 'erasmus-project-core' ); ?></option><?php foreach ( epc_partner_flag_choices() as $code => $country ) : ?><option value="<?php echo esc_attr( $code ); ?>"<?php selected( $partner['flag_code'], $code ); ?>><?php echo esc_html( $country ); ?></option><?php endforeach; ?></select></label></p>
		<p><label><?php echo esc_html__( 'Website', 'erasmus-project-core' ); ?><br><input class="regular-text" type="url" name="partners[<?php echo esc_attr( $index ); ?>][website]" value="<?php echo esc_attr( $partner['website'] ); ?>"></label></p>
		<p><label><?php echo esc_html__( 'Facebook page', 'erasmus-project-core' ); ?><br><input class="regular-text" type="url" name="partners[<?php echo esc_attr( $index ); ?>][facebook_page]" value="<?php echo esc_attr( $partner['facebook_page'] ); ?>"></label></p>
		<button type="button" class="button-link-delete epc-remove-partner"><?php echo esc_html__( 'Remove partner', 'erasmus-project-core' ); ?></button>
	</fieldset>
	<?php
	return ob_get_clean();
}

function epc_wizard_render_languages_step( $state ) {
	$data = epc_wizard_languages_for_site( absint( $state['site_id'] ) );
	echo '<h2>' . esc_html__( 'Step 3 — Project languages', 'erasmus-project-core' ) . '</h2>';
	if ( is_wp_error( $data ) || empty( $data['languages'] ) ) {
		$settings_url = get_admin_url( absint( $state['site_id'] ), 'options-general.php?page=mlang' );
		$message = is_wp_error( $data ) ? $data->get_error_message() : __( 'Configure Polylang languages on this project site, then return here. Languages are read from this subsite only.', 'erasmus-project-core' );
		echo '<div class="notice notice-warning"><p>' . esc_html( $message ) . '</p><p><a class="button" href="' . esc_url( $settings_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Configure Polylang on the project site', 'erasmus-project-core' ) . '</a></p></div>';
		return;
	}
	$source_language = $data['default'];
	if ( ! $source_language || ! isset( $data['languages'][ $source_language ] ) || ! epc_wizard_is_english_language( $data['languages'][ $source_language ] ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Set the Polylang default language to English on the project site before continuing.', 'erasmus-project-core' ) . '</p></div>';
		return;
	}
	echo '<p>' . esc_html__( 'The English default language is the source. Select the languages that this project will use.', 'erasmus-project-core' ) . '</p>';
	epc_wizard_form_start( 3 );
	echo '<input type="hidden" name="source_language" value="' . esc_attr( $source_language ) . '">';
	echo '<fieldset><legend>' . esc_html__( 'Available Polylang languages on this subsite', 'erasmus-project-core' ) . '</legend>';
		$saved_languages = array();
	switch_to_blog( absint( $state['site_id'] ) );
	$raw_saved = get_option( 'epc_project_languages', array() );
	restore_current_blog();
	if ( is_array( $raw_saved ) ) {
		$saved_languages = array_map( 'sanitize_key', $raw_saved );
	}
	foreach ( $data['languages'] as $slug => $language ) {
		$checked = ( $source_language === $slug || in_array( $slug, $saved_languages, true ) ) ? ' checked' : '';
		$disabled = $source_language === $slug ? ' disabled' : '';
		echo '<p><label><input type="checkbox" name="languages[]" value="' . esc_attr( $slug ) . '"' . $checked . $disabled . '> ' . esc_html( $language['name'] ) . ' <code>' . esc_html( $slug ) . '</code></label>';
		if ( $source_language === $slug ) {
			echo '<input type="hidden" name="languages[]" value="' . esc_attr( $source_language ) . '">';
		}
		echo '</p>';
	}
	echo '</fieldset>';
	submit_button( __( 'Save languages and continue', 'erasmus-project-core' ) );
	echo '</form>';
}

function epc_wizard_render_accounts_step( $state ) {
	$state = epc_wizard_ensure_coordinator_partner( $state );
	echo '<h2>' . esc_html__( 'Step 4 — Partner accounts and language assignments', 'erasmus-project-core' ) . '</h2>';
	epc_wizard_back_to_languages_form();
	$site_id = absint( $state['site_id'] );
	echo '<p>' . esc_html__( 'Associate each partner with any existing WordPress account by searching on its name, login or email, whatever its role, then choose its translation languages. No account is created here. The account is optional: you can continue without one and attach an existing account later from the partner record.', 'erasmus-project-core' ) . '</p>';
	switch_to_blog( $site_id );
	$partners = array();
	foreach ( $state['partner_ids'] as $partner_id ) {
		$partner_id = absint( $partner_id );
		$account_id = function_exists( 'epc_partner_account_user_id' ) ? absint( epc_partner_account_user_id( $partner_id ) ) : 0;
		$partners[] = array(
			'id'        => $partner_id,
			'name'      => get_the_title( $partner_id ),
			'account'   => $account_id,
			'languages' => function_exists( 'epc_get_partner_languages' ) ? epc_get_partner_languages( $partner_id ) : array(),
		);
	}
	$accounts = array();
	$all_users = get_users(
		array(
			'blog_id'  => 0,
			'number'   => 1000,
			'orderby'  => 'display_name',
			'order'    => 'ASC',
		)
	);
	foreach ( $all_users as $user ) {
		$accounts[ $user->ID ] = $user->display_name . ' (' . $user->user_login . ' — ' . $user->user_email . ')';
	}
	restore_current_blog();

	$languages = array();
	foreach ( $state['languages'] as $language_slug ) {
		if ( $language_slug === $state['source_language'] ) {
			continue;
		}
		$languages[ $language_slug ] = isset( $state['language_names'][ $language_slug ] ) ? $state['language_names'][ $language_slug ] : $language_slug;
	}
	epc_wizard_form_start( 4 );
	if ( empty( $accounts ) ) {
		echo '<p class="notice notice-warning">' . esc_html__( 'No existing account is available for this project site. You can still continue without accounts, or create the translator accounts in the network Users screen and reload this page.', 'erasmus-project-core' ) . '</p>';
	}
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Partner', 'erasmus-project-core' ) . '</th><th>' . esc_html__( 'Existing account (search)', 'erasmus-project-core' ) . '</th><th>' . esc_html__( 'Translation languages', 'erasmus-project-core' ) . '</th></tr></thead><tbody>';
	foreach ( $partners as $partner ) {
		$select_id = 'epc-partner-account-' . $partner['id'];
		echo '<tr><td>' . esc_html( $partner['name'] ) . '</td><td><input type="search" class="epc-wizard-user-search" data-target="' . esc_attr( $select_id ) . '" placeholder="' . esc_attr__( 'Search name, login or email', 'erasmus-project-core' ) . '" style="margin-bottom:.35rem;width:100%"><select id="' . esc_attr( $select_id ) . '" name="partner_users[' . esc_attr( $partner['id'] ) . ']" style="width:100%"><option value="0">' . esc_html__( '— No account (optional) —', 'erasmus-project-core' ) . '</option>';
		foreach ( $accounts as $user_id => $label ) {
			echo '<option value="' . esc_attr( $user_id ) . '"' . selected( $partner['account'], $user_id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td><td><fieldset>';
		$current = isset( $partner['languages'] ) && is_array( $partner['languages'] ) ? $partner['languages'] : array();
		foreach ( $languages as $slug => $label ) {
			$checked = in_array( $slug, $current, true ) ? ' checked' : '';
			echo '<label style="display:inline-block;margin:.15rem .75rem .15rem 0"><input type="checkbox" name="partner_languages[' . esc_attr( $partner['id'] ) . '][]" value="' . esc_attr( $slug ) . '"' . $checked . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</fieldset></td></tr>';
	}
	echo '</tbody></table>';
	echo '<script>(function(){document.querySelectorAll(".epc-wizard-user-search").forEach(function(input){var select=document.getElementById(input.getAttribute("data-target"));if(!select){return;}var all=Array.prototype.map.call(select.options,function(o){return {value:o.value,text:o.textContent};});input.addEventListener("input",function(){var q=input.value.trim().toLowerCase();var current=select.value;select.innerHTML="";all.forEach(function(o){if(q&&o.value!=="0"&&o.text.toLowerCase().indexOf(q)===-1){return;}var opt=document.createElement("option");opt.value=o.value;opt.textContent=o.text;select.appendChild(opt);});if(Array.prototype.some.call(select.options,function(o){return o.value===current;})){select.value=current;}else{select.selectedIndex=0;}});});})();</script>';
	if ( empty( $languages ) ) {
		echo '<p class="notice notice-error">' . esc_html__( 'Add at least one target language other than English before assigning translators.', 'erasmus-project-core' ) . '</p>';
		echo '<p><button class="button button-primary" type="submit" disabled>' . esc_html__( 'Assign accounts and continue', 'erasmus-project-core' ) . '</button></p>';
	} else {
		submit_button( __( 'Assign accounts and continue', 'erasmus-project-core' ) );
	}
	echo '</form>';
}

function epc_wizard_render_palette_step( $state ) {
	echo '<h2>' . esc_html__( 'Step 5 — Project logo and colours', 'erasmus-project-core' ) . '</h2>';
	epc_wizard_back_to_languages_form();
	echo '<p>' . esc_html__( 'Upload the project logo, then adjust the colour palette. Colours are checked for contrast before saving.', 'erasmus-project-core' ) . '</p>';
	epc_wizard_form_start( 5 );
	$current_settings = array();
	if ( ! empty( $state['site_id'] ) ) {
		switch_to_blog( absint( $state['site_id'] ) );
		$current_settings = epc_get_settings();
		restore_current_blog();
	}
	$logo_id = isset( $current_settings['project_logo_id'] ) ? absint( $current_settings['project_logo_id'] ) : 0;
	$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
	echo '<table class="form-table"><tbody>';
	echo '<tr><th scope="row"><label for="epc-project-logo">' . esc_html__( 'Project logo', 'erasmus-project-core' ) . '</label></th><td>';
	echo '<input type="file" id="epc-project-logo" name="epc_project_logo" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml">';
	echo '<p><img id="epc-project-logo-preview" src="' . esc_url( $logo_url ) . '" alt="" style="max-width:220px;max-height:110px;margin-top:.75rem;' . ( $logo_url ? '' : 'display:none;' ) . '"></p>';
	echo '<p><button type="button" class="button" id="epc-suggest-palette">' . esc_html__( 'Suggest colours from the logo', 'erasmus-project-core' ) . '</button> <span id="epc-palette-status" class="description"></span></p>';
	echo '</td></tr>';
	$labels = array(
		'primary'        => __( 'Primary', 'erasmus-project-core' ),
		'secondary'      => __( 'Secondary', 'erasmus-project-core' ),
		'accent'         => __( 'Accent', 'erasmus-project-core' ),
		'background'     => __( 'Main background', 'erasmus-project-core' ),
		'background_alt' => __( 'Alternative background', 'erasmus-project-core' ),
		'text'            => __( 'Main text', 'erasmus-project-core' ),
	);
	$defaults = epc_default_settings();
	foreach ( $labels as $key => $label ) {
		$value = isset( $current_settings[ $key ] ) ? $current_settings[ $key ] : $defaults[ $key ];
		echo '<tr><th scope="row"><label for="epc-palette-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="color" id="epc-palette-' . esc_attr( $key ) . '" name="epc_palette[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"></td></tr>';
	}
	echo '</tbody></table>';
	echo '<script>(function(){var input=document.getElementById("epc-project-logo"),preview=document.getElementById("epc-project-logo-preview"),button=document.getElementById("epc-suggest-palette"),status=document.getElementById("epc-palette-status");if(!input||!preview||!button){return;}var src=preview.getAttribute("src")||"";function setStatus(t){if(status){status.textContent=t||"";}}function hexToRgb(h){h=h.replace("#","");if(h.length===3){h=h[0]+h[0]+h[1]+h[1]+h[2]+h[2];}return [parseInt(h.slice(0,2),16),parseInt(h.slice(2,4),16),parseInt(h.slice(4,6),16)];}function rgbToHsl(r,g,b){r/=255;g/=255;b/=255;var max=Math.max(r,g,b),min=Math.min(r,g,b),l=(max+min)/2,h=0,s=0;if(max!==min){var d=max-min;s=l>0.5?d/(2-max-min):d/(max+min);if(max===r){h=(g-b)/d+(g<b?6:0);}else if(max===g){h=(b-r)/d+2;}else{h=(r-g)/d+4;}h*=60;}return [h,s,l];}function hslToRgb(h,s,l){h=((h%360)+360)%360;var c=(1-Math.abs(2*l-1))*s,x=c*(1-Math.abs((h/60)%2-1)),m=l-c/2,r=0,g=0,b=0;if(h<60){r=c;g=x;}else if(h<120){r=x;g=c;}else if(h<180){g=c;b=x;}else if(h<240){g=x;b=c;}else if(h<300){r=x;b=c;}else{r=c;b=x;}return [Math.round((r+m)*255),Math.round((g+m)*255),Math.round((b+m)*255)];}function rgbToHex(r,g,b){return "#"+[r,g,b].map(function(v){var s=Math.max(0,Math.min(255,Math.round(v))).toString(16);return s.length<2?"0"+s:s;}).join("");}function hslToHex(h,s,l){var c=hslToRgb(h,s,l);return rgbToHex(c[0],c[1],c[2]);}function lum(h){var c=hexToRgb(h).map(function(v){v/=255;return v<=0.03928?v/12.92:Math.pow((v+0.055)/1.055,2.4);});return 0.2126*c[0]+0.7152*c[1]+0.0722*c[2];}function contrast(a,b){var x=lum(a),y=lum(b);return (Math.max(x,y)+0.05)/(Math.min(x,y)+0.05);}function suggest(img){try{var c=document.createElement("canvas"),w=Math.min(160,img.naturalWidth||img.width),h=Math.max(1,Math.round((img.naturalHeight||img.height)*w/(img.naturalWidth||img.width)));c.width=w;c.height=h;var ctx=c.getContext("2d");ctx.drawImage(img,0,0,w,h);var d=ctx.getImageData(0,0,w,h).data,buckets={};for(var i=0;i<d.length;i+=4){var a=d[i+3];if(a<128){continue;}var r=d[i],g=d[i+1],b=d[i+2],mx=Math.max(r,g,b),mn=Math.min(r,g,b);if(mx>245&&mn>235){continue;}if(mx<25){continue;}var sat=(mx-mn)/(mx||1);if(sat<0.12){continue;}var key=((r>>5)<<10)|((g>>5)<<5)|(b>>5);if(!buckets[key]){buckets[key]={n:0,r:0,g:0,b:0};}var q=buckets[key];q.n++;q.r+=r;q.g+=g;q.b+=b;}var list=Object.keys(buckets).map(function(k){var q=buckets[k];return {n:q.n,color:rgbToHsl(q.r/q.n,q.g/q.n,q.b/q.n)};}).sort(function(a,b){return b.n-a.n;});if(!list.length){throw new Error("no colour");}var h1=list[0].color[0],h2=list.length>1&&Math.abs(list[1].color[0]-h1)>25?list[1].color[0]:(h1+28)%360,h3=list.length>2&&Math.abs(list[2].color[0]-h1)>25?list[2].color[0]:(h1+185)%360;var text=hslToHex(h1,0.25,0.11),bg=hslToHex(h1,0.18,0.98),bgAlt=hslToHex(h1,0.18,0.94);var primary=hslToHex(h1,0.62,0.34);for(var l=0.34;l>0.16&&(contrast(primary,"#ffffff")<4.6||contrast(primary,bg)<4.6||contrast(primary,bgAlt)<4.6);l-=0.01){primary=hslToHex(h1,0.62,l);}var secondary=hslToHex(h2,0.55,0.30);for(var l2=0.30;l2>0.12&&contrast(secondary,"#ffffff")<4.6;l2-=0.01){secondary=hslToHex(h2,0.55,l2);}var accent=hslToHex(h3,0.68,0.62);for(var l3=0.62;l3<0.88&&(contrast(accent,secondary)<3.1||contrast(accent,text)<4.6);l3+=0.01){accent=hslToHex(h3,0.68,l3);}var vals={primary:primary,secondary:secondary,accent:accent,background:bg,background_alt:bgAlt,text:text};Object.keys(vals).forEach(function(k){var el=document.getElementById("epc-palette-"+k);if(el){el.value=vals[k];el.dispatchEvent(new Event("input",{bubbles:true}));}});setStatus("Palette proposée à partir du logo — ajustable.");}catch(e){setStatus("Impossible d’analyser ce logo ; choisissez les couleurs manuellement.");}}input.addEventListener("change",function(){var f=input.files&&input.files[0];if(!f){return;}src=URL.createObjectURL(f);preview.src=src;preview.style.display="block";preview.onload=function(){suggest(preview);};});button.addEventListener("click",function(){if(preview&&preview.src&&preview.complete&&preview.naturalWidth){suggest(preview);}else{setStatus("Choisissez d’abord un logo.");}});})();</script>';
	submit_button( __( 'Publish and continue to import', 'erasmus-project-core' ) );
	echo '</form>';
}

function epc_wizard_render_contents_step( $state ) {
	echo '<h2>' . esc_html__( 'Step 6 — Import contents', 'erasmus-project-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'The project site is published. Import the handbook JSON to fill the project, partners, deliverables and Kanban cards, or skip this step and import later from Appearance > Project content.', 'erasmus-project-core' ) . '</p>';
	epc_wizard_form_start( 6 );
	if ( function_exists( 'epc_handbook_import_form_fields' ) ) {
		epc_handbook_import_form_fields();
	}
	echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Import contents and finish', 'erasmus-project-core' ) . '</button> ';
	echo '<button type="submit" class="button" name="epc_skip_import" value="1">' . esc_html__( 'Skip for now', 'erasmus-project-core' ) . '</button></p>';
	echo '</form>';
}

function epc_wizard_publish_post( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return new WP_Error( 'epc_missing_content', __( 'A project or partner record could not be found while publishing the site.', 'erasmus-project-core' ) );
	}
	if ( 'publish' === $post->post_status ) {
		return true;
	}
	$result = wp_update_post(
		array(
			'ID'          => absint( $post_id ),
			'post_status' => 'publish',
		),
		true
	);
	return is_wp_error( $result ) ? $result : ( $result ? true : new WP_Error( 'epc_publish_failed', __( 'A project or partner record could not be published.', 'erasmus-project-core' ) ) );
}

function epc_block_pending_project_site() {
	if ( ! get_option( 'epc_setup_pending' ) || current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_die(
		esc_html__( 'This project site is being configured and is not public yet.', 'erasmus-project-core' ),
		esc_html__( 'Project site setup', 'erasmus-project-core' ),
		array( 'response' => 503 )
	);
}
add_action( 'template_redirect', 'epc_block_pending_project_site', 0 );

function epc_block_pending_project_admin() {
	if ( get_option( 'epc_setup_pending' ) && ! current_user_can( 'manage_options' ) && ! wp_doing_ajax() ) {
		wp_die(
			esc_html__( 'This project site is being configured. Please wait for the site administrator to finish setup.', 'erasmus-project-core' ),
			esc_html__( 'Project site setup', 'erasmus-project-core' ),
			array( 'response' => 503 )
		);
	}
}
add_action( 'admin_init', 'epc_block_pending_project_admin', 0 );

function epc_block_pending_project_rest( $result ) {
	if ( get_option( 'epc_setup_pending' ) && ! current_user_can( 'manage_options' ) ) {
		return new WP_Error(
			'epc_site_setup_pending',
			__( 'This project site is being configured and is not public yet.', 'erasmus-project-core' ),
			array( 'status' => 503 )
		);
	}
	return $result;
}
add_filter( 'rest_pre_dispatch', 'epc_block_pending_project_rest', 10, 1 );
