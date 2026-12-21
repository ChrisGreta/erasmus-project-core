<?php
/**
 * Version-controlled ACF field groups.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_register_acf_fields() {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	$groups = array(
		array(
			'key'    => 'group_epc_project_details',
			'title'  => __( 'Project details', 'erasmus-project-core' ),
			'type'   => 'epc_project',
			'fields' => array(
				array( 'key' => 'field_epc_project_acronym', 'label' => __( 'Acronym', 'erasmus-project-core' ), 'name' => 'acronym', 'type' => 'text' ),
				array( 'key' => 'field_epc_project_agreement', 'label' => __( 'Erasmus+ agreement number', 'erasmus-project-core' ), 'name' => 'agreement_number', 'type' => 'text' ),
				array( 'key' => 'field_epc_project_programme', 'label' => __( 'Programme', 'erasmus-project-core' ), 'name' => 'programme', 'type' => 'text' ),
				array( 'key' => 'field_epc_project_start', 'label' => __( 'Start date', 'erasmus-project-core' ), 'name' => 'start_date', 'type' => 'date_picker', 'display_format' => 'Y-m-d', 'return_format' => 'Y-m-d' ),
				array( 'key' => 'field_epc_project_end', 'label' => __( 'End date', 'erasmus-project-core' ), 'name' => 'end_date', 'type' => 'date_picker', 'display_format' => 'Y-m-d', 'return_format' => 'Y-m-d' ),
				array( 'key' => 'field_epc_project_coordinator', 'label' => __( 'Coordinator', 'erasmus-project-core' ), 'name' => 'coordinator', 'type' => 'text' ),
				array( 'key' => 'field_epc_project_funding', 'label' => __( 'Funding', 'erasmus-project-core' ), 'name' => 'funding', 'type' => 'textarea' ),
				array( 'key' => 'field_epc_project_website', 'label' => __( 'Project website', 'erasmus-project-core' ), 'name' => 'website', 'type' => 'url' ),
			),
		),
		array(
			'key'    => 'group_epc_partner_details',
			'title'  => __( 'Partner details', 'erasmus-project-core' ),
			'type'   => 'epc_partner',
			'fields' => array(
				array( 'key' => 'field_epc_partner_country', 'label' => __( 'Country', 'erasmus-project-core' ), 'name' => 'country', 'type' => 'text' ),
				array( 'key' => 'field_epc_partner_website', 'label' => __( 'Website', 'erasmus-project-core' ), 'name' => 'website', 'type' => 'url' ),
			),
		),
		array(
			'key'    => 'group_epc_deliverable_details',
			'title'  => __( 'Deliverable details', 'erasmus-project-core' ),
			'type'   => 'epc_deliverable',
			'fields' => array(
				array( 'key' => 'field_epc_deliverable_type', 'label' => __( 'Deliverable type', 'erasmus-project-core' ), 'name' => 'deliverable_type', 'type' => 'select', 'choices' => array( 'pdf' => 'PDF', 'tool' => __( 'Tool', 'erasmus-project-core' ), 'guide' => __( 'Guide', 'erasmus-project-core' ), 'platform' => __( 'Platform', 'erasmus-project-core' ), 'training' => __( 'Training pathway', 'erasmus-project-core' ), 'other' => __( 'Other', 'erasmus-project-core' ) ), 'allow_null' => 1 ),
				array( 'key' => 'field_epc_deliverable_file', 'label' => __( 'File', 'erasmus-project-core' ), 'name' => 'file', 'type' => 'file', 'return_format' => 'id', 'library' => 'all' ),
				array( 'key' => 'field_epc_deliverable_external_url', 'label' => __( 'External URL', 'erasmus-project-core' ), 'name' => 'external_url', 'type' => 'url' ),
				array( 'key' => 'field_epc_deliverable_project', 'label' => __( 'Associated project', 'erasmus-project-core' ), 'name' => 'project', 'type' => 'post_object', 'post_type' => array( 'epc_project' ), 'return_format' => 'id', 'ui' => 1 ),
				array( 'key' => 'field_epc_deliverable_page', 'label' => __( 'Existing detail page (optional)', 'erasmus-project-core' ), 'name' => 'detail_page', 'type' => 'post_object', 'post_type' => array( 'page' ), 'return_format' => 'id', 'ui' => 1, 'allow_null' => 1 ),
			),
		),
	);

	foreach ( $groups as $group ) {
		acf_add_local_field_group(
			array(
				'key'      => $group['key'],
				'title'    => $group['title'],
				'fields'   => $group['fields'],
				'location' => array(
					array(
						array(
							'param'    => 'post_type',
							'operator' => '==',
							'value'    => $group['type'],
						),
					),
				),
				'position' => 'normal',
				'style'    => 'default',
			)
		);
	}
}
add_action( 'acf/init', 'epc_register_acf_fields' );
