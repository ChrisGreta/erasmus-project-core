<?php
/**
 * Project content types and their metadata.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_register_post_types() {
	$types = array(
		'epc_project' => array(
			'name'          => __( 'Projects', 'erasmus-project-core' ),
			'singular_name' => __( 'Project', 'erasmus-project-core' ),
			'menu_icon'     => 'dashicons-portfolio',
		),
		'partner' => array(
			'name'          => __( 'Partners', 'erasmus-project-core' ),
			'singular_name' => __( 'Partner', 'erasmus-project-core' ),
			'menu_icon'     => 'dashicons-groups',
		),
		'epc_deliverable' => array(
			'name'          => __( 'Deliverables', 'erasmus-project-core' ),
			'singular_name' => __( 'Deliverable', 'erasmus-project-core' ),
			'menu_icon'     => 'dashicons-media-document',
		),
	);

	$slugs = array(
		'epc_project'     => 'projects',
		'partner'         => 'partners',
		'epc_deliverable' => 'deliverables',
	);
	foreach ( $types as $post_type => $labels ) {
		$args = array(
			'labels'       => array(
				'name'          => $labels['name'],
				'singular_name' => $labels['singular_name'],
				'add_new_item'  => sprintf(
					/* translators: %s: content type singular label. */
					__( 'Add new %s', 'erasmus-project-core' ),
					$labels['singular_name']
				),
				'edit_item'     => sprintf(
					/* translators: %s: content type singular label. */
					__( 'Edit %s', 'erasmus-project-core' ),
					$labels['singular_name']
				),
			),
			'public'       => true,
			'show_in_rest' => true,
			'has_archive'  => true,
			'menu_icon'    => $labels['menu_icon'],
			'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
			'rewrite'      => array( 'slug' => $slugs[ $post_type ] ),
		);
		if ( 'partner' === $post_type ) {
			// Partner information is displayed on the single global partners page, without individual subpages.
			$args['publicly_queryable'] = false;
			$args['has_archive']        = false;
			$args['rewrite']            = false;
			$args['query_var']          = false;
		}
		register_post_type( $post_type, $args );
	}
}
add_action( 'init', 'epc_register_post_types' );

function epc_polylang_register_content_types( $post_types, $is_settings ) {
	$content_types = array( 'epc_project', 'partner', 'epc_deliverable' );
	foreach ( $content_types as $post_type ) {
		if ( $is_settings ) {
			unset( $post_types[ $post_type ] );
		} else {
			$post_types[ $post_type ] = $post_type;
		}
	}
	return $post_types;
}
add_filter( 'pll_get_post_types', 'epc_polylang_register_content_types', 10, 2 );

function epc_content_fields() {
	return array(
		'epc_project'     => array(
			'acronym'          => array( 'label' => __( 'Acronym', 'erasmus-project-core' ), 'type' => 'text' ),
			'agreement_number' => array( 'label' => __( 'Erasmus+ agreement number', 'erasmus-project-core' ), 'type' => 'text' ),
			'programme'        => array( 'label' => __( 'Programme', 'erasmus-project-core' ), 'type' => 'text' ),
			'start_date'       => array( 'label' => __( 'Start date', 'erasmus-project-core' ), 'type' => 'date' ),
			'end_date'         => array( 'label' => __( 'End date', 'erasmus-project-core' ), 'type' => 'date' ),
			'coordinator'      => array( 'label' => __( 'Coordinator', 'erasmus-project-core' ), 'type' => 'text' ),
			'funding'          => array( 'label' => __( 'Funding', 'erasmus-project-core' ), 'type' => 'textarea' ),
			'website'          => array( 'label' => __( 'Project website', 'erasmus-project-core' ), 'type' => 'url' ),
		),
		'partner'         => array(
			'country'       => array( 'label' => __( 'Country', 'erasmus-project-core' ), 'type' => 'text' ),
			'flag_code'     => array( 'label' => __( 'Country flag (ISO code)', 'erasmus-project-core' ), 'type' => 'text' ),
			'contact-name'  => array( 'label' => __( 'Contact name', 'erasmus-project-core' ), 'type' => 'text' ),
			'function'      => array( 'label' => __( 'Function', 'erasmus-project-core' ), 'type' => 'text' ),
			'contact_mail'  => array( 'label' => __( 'Contact email', 'erasmus-project-core' ), 'type' => 'email' ),
			'website'       => array( 'label' => __( 'Website', 'erasmus-project-core' ), 'type' => 'url' ),
			'facebook_page' => array( 'label' => __( 'Facebook page', 'erasmus-project-core' ), 'type' => 'url' ),
		),
		'epc_deliverable' => array(
			'deliverable_type' => array( 'label' => __( 'Deliverable type', 'erasmus-project-core' ), 'type' => 'text' ),
			'start_date'       => array( 'label' => __( 'Start date', 'erasmus-project-core' ), 'type' => 'date' ),
			'end_date'         => array( 'label' => __( 'End date', 'erasmus-project-core' ), 'type' => 'date' ),
			'file_id'          => array( 'label' => __( 'File attachment ID', 'erasmus-project-core' ), 'type' => 'number' ),
			'external_url'     => array( 'label' => __( 'External URL', 'erasmus-project-core' ), 'type' => 'url' ),
			'project_id'       => array( 'label' => __( 'Associated project ID', 'erasmus-project-core' ), 'type' => 'number' ),
			'page_id'          => array( 'label' => __( 'Existing detail page ID (optional)', 'erasmus-project-core' ), 'type' => 'number' ),
		),
	);
}

function epc_register_native_meta_boxes() {
	if ( function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	foreach ( array_keys( epc_content_fields() ) as $post_type ) {
		add_meta_box(
			'epc-content-details',
			__( 'Project details', 'erasmus-project-core' ),
			'epc_render_native_meta_box',
			$post_type,
			'normal',
			'default'
		);
	}
}
add_action( 'add_meta_boxes', 'epc_register_native_meta_boxes' );

function epc_render_native_meta_box( $post ) {
	$fields = epc_content_fields();
	if ( empty( $fields[ $post->post_type ] ) ) {
		return;
	}

	wp_nonce_field( 'epc_save_content_details', 'epc_content_details_nonce' );
	foreach ( $fields[ $post->post_type ] as $key => $field ) {
		if ( 'epc_deliverable' === $post->post_type && in_array( $key, array( 'start_date', 'end_date' ), true ) ) {
			continue; // Rendered by the dedicated schedule meta box, which also offers propagation to cards.
		}
		$value = get_post_meta( $post->ID, '_epc_' . $key, true );
		echo '<p><label for="epc-' . esc_attr( $key ) . '">' . esc_html( $field['label'] ) . '</label><br>';
		if ( 'textarea' === $field['type'] ) {
			echo '<textarea class="widefat" rows="3" id="epc-' . esc_attr( $key ) . '" name="epc_fields[' . esc_attr( $key ) . ']">' . esc_textarea( $value ) . '</textarea>';
		} elseif ( 'flag_code' === $key ) {
			echo '<select class="widefat" id="epc-' . esc_attr( $key ) . '" name="epc_fields[' . esc_attr( $key ) . ']"><option value="">' . esc_html__( 'No flag', 'erasmus-project-core' ) . '</option>';
			foreach ( epc_partner_flag_choices() as $code => $country ) {
				echo '<option value="' . esc_attr( $code ) . '"' . selected( $value, $code, false ) . '>' . esc_html( $country ) . '</option>';
			}
			echo '</select>';
		} else {
			echo '<input class="widefat" type="' . esc_attr( $field['type'] ) . '" id="epc-' . esc_attr( $key ) . '" name="epc_fields[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '">';
		}
		echo '</p>';
	}
}

function epc_save_content_details( $post_id ) {
	if ( ! isset( $_POST['epc_content_details_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['epc_content_details_nonce'] ) ), 'epc_save_content_details' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	$post_type = get_post_type( $post_id );
	$all_fields = epc_content_fields();
	if ( ! isset( $all_fields[ $post_type ] ) || ! current_user_can( 'edit_post', $post_id ) || ! isset( $_POST['epc_fields'] ) || ! is_array( $_POST['epc_fields'] ) ) {
		return;
	}

	$submitted = wp_unslash( $_POST['epc_fields'] );
	foreach ( $all_fields[ $post_type ] as $key => $field ) {
		if ( ! array_key_exists( $key, $submitted ) || ! is_scalar( $submitted[ $key ] ) ) {
			continue;
		}
		$value = (string) $submitted[ $key ];
		if ( 'textarea' === $field['type'] ) {
			$value = sanitize_textarea_field( $value );
		} elseif ( 'url' === $field['type'] ) {
			$value = esc_url_raw( $value, array( 'http', 'https' ) );
		} elseif ( 'email' === $field['type'] ) {
			$value = sanitize_email( $value );
		} elseif ( 'number' === $field['type'] ) {
			$value = absint( $value );
			if ( 'project_id' === $key && 'epc_project' !== get_post_type( $value ) ) {
				$value = 0;
			}
			if ( 'page_id' === $key && 'page' !== get_post_type( $value ) ) {
				$value = 0;
			}
		} elseif ( 'date' === $field['type'] ) {
			$value = epc_is_valid_date( $value ) ? $value : '';
		} elseif ( 'flag_code' === $key ) {
			$value = epc_valid_partner_flag_code( $value );
		} else {
			$value = sanitize_text_field( $value );
		}
		update_post_meta( $post_id, '_epc_' . $key, $value );
	}
}
add_action( 'save_post', 'epc_save_content_details' );
