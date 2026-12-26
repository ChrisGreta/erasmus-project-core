<?php
/**
 * Idempotent JSON importer for Erasmus project handbooks and Kanban seed data.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_handbook_post_status( $value, $default = 'publish' ) {
	$status = is_scalar( $value ) ? sanitize_key( (string) $value ) : $default;
	return in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $status : $default;
}

function epc_handbook_find_by_key( $post_type, $key ) {
	$key = sanitize_key( (string) $key );
	if ( '' === $key ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'        => $post_type,
			'post_status'      => 'any',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'meta_key'         => '_epc_import_key',
			'meta_value'       => $key,
			'suppress_filters' => false,
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

function epc_handbook_find_partner_by_email( $email, $title = '' ) {
	$email = sanitize_email( (string) $email );
	if ( '' !== $email ) {
		$ids = get_posts(
			array(
				'post_type'        => 'partner',
				'post_status'      => 'any',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
				'meta_query'       => array(
					'relation' => 'OR',
					array( 'key' => '_epc_wizard_email', 'value' => strtolower( $email ) ),
					array( 'key' => 'contact_mail', 'value' => $email ),
				),
			)
		);
		if ( $ids ) {
			return absint( $ids[0] );
		}
	}
	$title = sanitize_text_field( (string) $title );
	if ( '' === $title ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => 'any',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
			'title'            => $title,
		)
	);
	return $ids ? absint( $ids[0] ) : 0;
}

function epc_handbook_set_field( $post_id, $post_type, $name, $value ) {
	$name = sanitize_key( (string) $name );
	if ( '' === $name || ! is_scalar( $value ) ) {
		return;
	}
	$value = (string) $value;
	update_post_meta( $post_id, '_epc_' . $name, $value );
	if ( function_exists( 'update_field' ) ) {
		if ( in_array( $post_type, array( 'epc_project', 'partner' ), true ) && function_exists( 'epc_wizard_update_field' ) ) {
			epc_wizard_update_field( $post_id, $name, $value );
		} else {
			update_field( $name, $value, $post_id );
		}
	}
}

function epc_handbook_upsert_post( $post_type, $key, $data, $status = 'publish', $fallback_id = 0 ) {
	$key   = sanitize_key( (string) $key );
	$title = isset( $data['title'] ) && is_scalar( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
	$body  = '';
	if ( isset( $data['description'] ) && is_scalar( $data['description'] ) ) {
		$body = wp_kses_post( (string) $data['description'] );
	} elseif ( isset( $data['content'] ) && is_scalar( $data['content'] ) ) {
		$body = wp_kses_post( (string) $data['content'] );
	}
	$excerpt = '';
	if ( isset( $data['summary'] ) && is_scalar( $data['summary'] ) ) {
		$excerpt = sanitize_textarea_field( (string) $data['summary'] );
	} elseif ( isset( $data['excerpt'] ) && is_scalar( $data['excerpt'] ) ) {
		$excerpt = sanitize_textarea_field( (string) $data['excerpt'] );
	}

	$post_id = '' !== $key ? epc_handbook_find_by_key( $post_type, $key ) : 0;
	if ( ! $post_id && $fallback_id ) {
		$fallback_id = absint( $fallback_id );
		if ( $fallback_id && get_post_type( $fallback_id ) === $post_type ) {
			$post_id = $fallback_id;
		}
	}
	$created = false;
	if ( $post_id ) {
		$postarr = array( 'ID' => $post_id );
		if ( '' !== $title ) {
			$postarr['post_title'] = $title;
		}
		if ( '' !== $body ) {
			$postarr['post_content'] = $body;
		}
		if ( '' !== $excerpt ) {
			$postarr['post_excerpt'] = $excerpt;
		}
		$result = wp_update_post( $postarr, true );
	} else {
		if ( '' === $title ) {
			return new WP_Error( 'epc_handbook_title', __( 'A title is required to create imported content.', 'erasmus-project-core' ) );
		}
		$postarr = array(
			'post_type'    => $post_type,
			'post_status'  => epc_handbook_post_status( $status ),
			'post_title'   => $title,
			'post_content' => $body,
			'post_excerpt' => $excerpt,
		);
		if ( '' !== $key ) {
			$postarr['post_name'] = $key;
		}
		$result = wp_insert_post( $postarr, true );
		$created = true;
	}
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$post_id = absint( $result );
	if ( '' !== $key ) {
		update_post_meta( $post_id, '_epc_import_key', $key );
	}
	return array( 'id' => $post_id, 'created' => $created );
}

/**
 * Resolve a bundled example image (filename only) shipped with the plugin.
 *
 * @param mixed $reference File name, e.g. we-net.png.
 * @return string Absolute path, or an empty string.
 */
function epc_handbook_local_media_path( $reference ) {
	if ( ! is_string( $reference ) || '' === trim( $reference ) ) {
		return '';
	}
	$file = basename( trim( $reference ) );
	if ( ! preg_match( '/^[A-Za-z0-9._-]+\.(?:png|jpe?g|webp|gif|svg)$/i', $file ) ) {
		return '';
	}
	$path = EPC_PATH . 'examples/we-net/media/' . $file;
	return is_file( $path ) ? $path : '';
}

/**
 * Sideload a bundled logo into the media library and store it in an ACF image field.
 * Reimporting the same file reuses the existing attachment.
 *
 * @param int    $post_id   Parent post ID.
 * @param string $post_type Parent post type.
 * @param string $field     ACF field holding the image.
 * @param mixed  $reference Bundled file name.
 * @return int Attachment ID, or 0.
 */
function epc_handbook_attach_logo( $post_id, $post_type, $field, $reference ) {
	$post_id = absint( $post_id );
	$path    = epc_handbook_local_media_path( $reference );
	if ( ! $post_id || '' === $path ) {
		return 0;
	}
	$signature = md5( $path . '|' . filemtime( $path ) );
	$stored    = get_post_meta( $post_id, '_epc_logo_media', true );
	$stored    = is_array( $stored ) ? $stored : array();
	if ( isset( $stored[ $field ]['signature'], $stored[ $field ]['id'] ) && $stored[ $field ]['signature'] === $signature ) {
		$attachment_id = absint( $stored[ $field ]['id'] );
		if ( $attachment_id && get_post( $attachment_id ) ) {
			epc_handbook_set_field( $post_id, $post_type, $field, $attachment_id );
			return $attachment_id;
		}
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$tmp = wp_tempnam( basename( $path ) );
	if ( ! $tmp || ! copy( $path, $tmp ) ) {
		return 0;
	}
	$attachment_id = media_handle_sideload(
		array(
			'name'     => basename( $path ),
			'tmp_name' => $tmp,
		),
		$post_id,
		get_the_title( $post_id )
	);
	if ( is_wp_error( $attachment_id ) ) {
		if ( is_string( $tmp ) && file_exists( $tmp ) ) {
			unlink( $tmp );
		}
		return 0;
	}
	$stored[ $field ] = array(
		'id'        => (int) $attachment_id,
		'signature' => $signature,
	);
	update_post_meta( $post_id, '_epc_logo_media', $stored );
	epc_handbook_set_field( $post_id, $post_type, $field, (int) $attachment_id );
	return (int) $attachment_id;
}

/**
 * Import a handbook payload. Existing posts and cards are updated through stable keys/external ids.
 *
 * @param array $data Decoded JSON.
 * @return array|WP_Error Counts of created and updated objects.
 */
function epc_handbook_import_payload( $data ) {
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'epc_handbook_invalid', __( 'The handbook JSON is invalid.', 'erasmus-project-core' ) );
	}
	$project    = isset( $data['project'] ) && is_array( $data['project'] ) ? $data['project'] : array();
	$deliverables = isset( $data['deliverables'] ) && is_array( $data['deliverables'] ) ? $data['deliverables'] : array();
	$partners   = isset( $data['partners'] ) && is_array( $data['partners'] ) ? $data['partners'] : array();
	if ( empty( $project ) && empty( $deliverables ) && empty( $partners ) ) {
		return new WP_Error( 'epc_handbook_empty', __( 'The JSON file contains no project, partner or deliverable data.', 'erasmus-project-core' ) );
	}

	$stats = array(
		'project_created'      => 0,
		'project_updated'      => 0,
		'partners_created'     => 0,
		'partners_updated'     => 0,
		'deliverables_created' => 0,
		'deliverables_updated' => 0,
		'cards_created'        => 0,
		'cards_updated'        => 0,
		'cards_skipped'        => 0,
	);

	$project_title = isset( $project['title'] ) && is_scalar( $project['title'] ) ? sanitize_text_field( (string) $project['title'] ) : '';
	$project_key_source = '';
	if ( ! empty( $project['key'] ) && is_scalar( $project['key'] ) ) {
		$project_key_source = (string) $project['key'];
	} elseif ( ! empty( $project['acronym'] ) && is_scalar( $project['acronym'] ) ) {
		$project_key_source = (string) $project['acronym'];
	} else {
		$project_key_source = $project_title;
	}
	$project_key = sanitize_key( $project_key_source );
	$project_id  = 0;

	if ( ! empty( $project ) ) {
		$fallback_project_id = function_exists( 'epc_cri_hub_local_project_id' ) ? absint( epc_cri_hub_local_project_id() ) : 0;
		$result = epc_handbook_upsert_post( 'epc_project', $project_key, $project, isset( $project['status'] ) ? $project['status'] : 'publish', $fallback_project_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$project_id = (int) $result['id'];
		if ( $result['created'] ) {
			++$stats['project_created'];
		} else {
			++$stats['project_updated'];
		}
		$project_fields = array( 'acronym', 'agreement_number', 'programme', 'start_date', 'end_date', 'coordinator', 'funding', 'website' );
		foreach ( $project_fields as $field ) {
			if ( ! array_key_exists( $field, $project ) || ! is_scalar( $project[ $field ] ) ) {
				continue;
			}
			$value = (string) $project[ $field ];
			if ( in_array( $field, array( 'start_date', 'end_date' ), true ) ) {
				$value = epc_is_valid_date( $value ) ? $value : '';
			} elseif ( 'website' === $field ) {
				$value = esc_url_raw( $value, array( 'http', 'https' ) );
			} else {
				$value = sanitize_text_field( $value );
			}
			epc_handbook_set_field( $project_id, 'epc_project', $field, $value );
		}

		if ( ! empty( $project['logo'] ) ) {
			epc_handbook_attach_logo( $project_id, 'epc_project', 'logo', $project['logo'] );
		}

		$settings = epc_get_settings();
		if ( '' !== $project_title ) {
			$settings['project_name'] = $project_title;
		}
		foreach ( array( 'acronym', 'agreement_number', 'programme', 'start_date', 'end_date' ) as $setting_key ) {
			if ( isset( $project[ $setting_key ] ) && is_scalar( $project[ $setting_key ] ) ) {
				$value = (string) $project[ $setting_key ];
				$settings[ $setting_key ] = in_array( $setting_key, array( 'start_date', 'end_date' ), true ) ? ( epc_is_valid_date( $value ) ? $value : '' ) : sanitize_text_field( $value );
			}
		}
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$settings = array_merge( $settings, $data['settings'] );
		}
		update_option( 'epc_settings', epc_sanitize_settings( $settings ) );

		$languages = array();
		if ( isset( $data['languages'] ) && is_array( $data['languages'] ) ) {
			$languages = $data['languages'];
		} elseif ( isset( $project['languages'] ) && is_array( $project['languages'] ) ) {
			$languages = $project['languages'];
		}
		$languages = epc_sanitize_language_list( $languages );
		if ( ! empty( $languages ) ) {
			update_option( 'epc_project_languages', $languages );
		}
		$source_language = isset( $data['source_language'] ) && is_scalar( $data['source_language'] ) ? sanitize_key( (string) $data['source_language'] ) : ( isset( $project['source_language'] ) && is_scalar( $project['source_language'] ) ? sanitize_key( (string) $project['source_language'] ) : '' );
		if ( '' !== $source_language ) {
			update_option( 'epc_project_source_language', $source_language );
		}
	}

	$partner_ids = array();
	foreach ( $partners as $partner ) {
		if ( ! is_array( $partner ) ) {
			continue;
		}
		$key = ! empty( $partner['key'] ) && is_scalar( $partner['key'] ) ? sanitize_key( (string) $partner['key'] ) : sanitize_key( isset( $partner['title'] ) ? (string) $partner['title'] : '' );
		if ( '' === $key ) {
			continue;
		}
		$partner_email = '';
		if ( ! empty( $partner['contact_email'] ) && is_scalar( $partner['contact_email'] ) ) {
			$partner_email = (string) $partner['contact_email'];
		} elseif ( ! empty( $partner['contact_mail'] ) && is_scalar( $partner['contact_mail'] ) ) {
			$partner_email = (string) $partner['contact_mail'];
		}
		$partner_title = isset( $partner['title'] ) && is_scalar( $partner['title'] ) ? sanitize_text_field( (string) $partner['title'] ) : '';
		$fallback_partner_id = epc_handbook_find_partner_by_email( $partner_email, $partner_title );
		$result = epc_handbook_upsert_post( 'partner', $key, $partner, isset( $partner['status'] ) ? $partner['status'] : 'publish', $fallback_partner_id );
		if ( is_wp_error( $result ) ) {
			continue;
		}
		$partner_id = (int) $result['id'];
		$partner_ids[ $key ] = $partner_id;
		if ( $result['created'] ) {
			++$stats['partners_created'];
		} else {
			++$stats['partners_updated'];
		}
		$map = array(
			'country'       => 'country',
			'location'      => 'location',
			'city'          => 'location',
			'place'         => 'location',
			'town'          => 'location',
			'flag_code'     => 'flag_code',
			'contact-name'  => 'contact-name',
			'contact_name'  => 'contact-name',
			'function'      => 'function',
			'contact_mail'  => 'contact_mail',
			'contact_email' => 'contact_mail',
			'website'       => 'website',
			'facebook_page' => 'facebook_page',
			'facebook'      => 'facebook_page',
		);
		foreach ( $map as $source_key => $field ) {
			if ( isset( $partner[ $source_key ] ) && is_scalar( $partner[ $source_key ] ) ) {
				$value = (string) $partner[ $source_key ];
				if ( in_array( $field, array( 'website', 'facebook_page' ), true ) ) {
					$value = esc_url_raw( $value, array( 'http', 'https' ) );
				} elseif ( 'contact_mail' === $field ) {
					$value = sanitize_email( $value );
				} elseif ( 'flag_code' === $field && function_exists( 'epc_valid_partner_flag_code' ) ) {
					$value = epc_valid_partner_flag_code( $value );
				} else {
					$value = sanitize_text_field( $value );
				}
				epc_handbook_set_field( $partner_id, 'partner', $field, $value );
			}
		}
		if ( ! empty( $partner['logo'] ) ) {
			epc_handbook_attach_logo( $partner_id, 'partner', 'logo', $partner['logo'] );
		}
		if ( isset( $partner['languages'] ) && is_array( $partner['languages'] ) ) {
			update_post_meta( $partner_id, '_epc_partner_languages', epc_sanitize_language_list( $partner['languages'] ) );
		}
	}

	$deliverable_ids = array();
	foreach ( $deliverables as $index => $deliverable ) {
		if ( ! is_array( $deliverable ) ) {
			continue;
		}
		$title = isset( $deliverable['title'] ) && is_scalar( $deliverable['title'] ) ? sanitize_text_field( (string) $deliverable['title'] ) : '';
		if ( '' === $title ) {
			continue;
		}
		$key_source = ! empty( $deliverable['key'] ) && is_scalar( $deliverable['key'] ) ? (string) $deliverable['key'] : $title;
		$key = sanitize_key( $key_source );
		if ( '' === $key ) {
			$key = 'deliverable-' . absint( $index );
		}
		$result = epc_handbook_upsert_post( 'epc_deliverable', $key, $deliverable, isset( $deliverable['status'] ) ? $deliverable['status'] : 'publish' );
		if ( is_wp_error( $result ) ) {
			continue;
		}
		$deliverable_id = (int) $result['id'];
		$deliverable_ids[ $key ] = $deliverable_id;
		if ( $result['created'] ) {
			++$stats['deliverables_created'];
		} else {
			++$stats['deliverables_updated'];
		}
		if ( $project_id ) {
			epc_handbook_set_field( $deliverable_id, 'epc_deliverable', 'project_id', $project_id );
		}
		if ( isset( $deliverable['deliverable_type'] ) && is_scalar( $deliverable['deliverable_type'] ) ) {
			epc_handbook_set_field( $deliverable_id, 'epc_deliverable', 'deliverable_type', sanitize_text_field( (string) $deliverable['deliverable_type'] ) );
		} elseif ( isset( $deliverable['type'] ) && is_scalar( $deliverable['type'] ) ) {
			epc_handbook_set_field( $deliverable_id, 'epc_deliverable', 'deliverable_type', sanitize_text_field( (string) $deliverable['type'] ) );
		}
		$license = '';
		if ( isset( $deliverable['license'] ) && is_scalar( $deliverable['license'] ) ) {
			$license = sanitize_key( (string) $deliverable['license'] );
		} elseif ( isset( $deliverable['licence'] ) && is_scalar( $deliverable['licence'] ) ) {
			$license = sanitize_key( (string) $deliverable['licence'] );
		}
		if ( '' !== $license && function_exists( 'epc_get_license_types' ) ) {
			$license_types = epc_get_license_types();
			if ( isset( $license_types[ $license ] ) ) {
				epc_handbook_set_field( $deliverable_id, 'epc_deliverable', 'license', $license );
			}
		}
		$start = isset( $deliverable['start_date'] ) && is_scalar( $deliverable['start_date'] ) && epc_is_valid_date( (string) $deliverable['start_date'] ) ? (string) $deliverable['start_date'] : '';
		$end   = isset( $deliverable['end_date'] ) && is_scalar( $deliverable['end_date'] ) && epc_is_valid_date( (string) $deliverable['end_date'] ) ? (string) $deliverable['end_date'] : '';
		if ( '' !== $start ) {
			update_post_meta( $deliverable_id, '_epc_start_date', $start );
		}
		if ( '' !== $end ) {
			update_post_meta( $deliverable_id, '_epc_end_date', $end );
		}
		if ( isset( $deliverable['work_package'] ) && is_scalar( $deliverable['work_package'] ) ) {
			update_post_meta( $deliverable_id, '_epc_work_package', absint( $deliverable['work_package'] ) );
		}
		if ( isset( $deliverable['external_url'] ) && is_scalar( $deliverable['external_url'] ) ) {
			epc_handbook_set_field( $deliverable_id, 'epc_deliverable', 'external_url', esc_url_raw( (string) $deliverable['external_url'], array( 'http', 'https' ) ) );
		}

		$tasks = array();
		if ( isset( $deliverable['tasks'] ) && is_array( $deliverable['tasks'] ) ) {
			$tasks = $deliverable['tasks'];
		} elseif ( isset( $deliverable['cards'] ) && is_array( $deliverable['cards'] ) ) {
			$tasks = $deliverable['cards'];
		}
		foreach ( $tasks as $task_index => $task ) {
			if ( is_scalar( $task ) ) {
				$task = array( 'title' => (string) $task );
			}
			if ( ! is_array( $task ) || empty( $task['title'] ) || ! is_scalar( $task['title'] ) ) {
				++$stats['cards_skipped'];
				continue;
			}
			if ( function_exists( 'epc_kanban_is_wp1' ) && epc_kanban_is_wp1( $deliverable_id ) ) {
				++$stats['cards_skipped'];
				continue;
			}
			$task_key = ! empty( $task['key'] ) && is_scalar( $task['key'] ) ? sanitize_key( (string) $task['key'] ) : (string) absint( $task_index );
			$external_id = 'handbook:' . ( $project_key ? $project_key : 'project' ) . ':' . $key . ':' . $task_key;
			$existing = function_exists( 'epc_find_card_by_external_id' ) ? epc_find_card_by_external_id( $external_id ) : 0;
			$partner_id = 0;
			if ( ! empty( $task['partner_key'] ) && is_scalar( $task['partner_key'] ) ) {
				$partner_key = sanitize_key( (string) $task['partner_key'] );
				$partner_id  = isset( $partner_ids[ $partner_key ] ) ? absint( $partner_ids[ $partner_key ] ) : 0;
			}
			$card_data = array(
				'title'          => sanitize_text_field( (string) $task['title'] ),
				'content'        => isset( $task['description'] ) && is_scalar( $task['description'] ) ? (string) $task['description'] : ( isset( $task['content'] ) && is_scalar( $task['content'] ) ? (string) $task['content'] : '' ),
				'type'           => 'task',
				'deliverable_id' => $deliverable_id,
				'status'         => isset( $task['status'] ) && is_scalar( $task['status'] ) ? sanitize_key( (string) $task['status'] ) : 'todo',
				'due_date'       => isset( $task['due'] ) && is_scalar( $task['due'] ) ? (string) $task['due'] : ( isset( $task['due_date'] ) && is_scalar( $task['due_date'] ) ? (string) $task['due_date'] : '' ),
				'checklist'      => isset( $task['checklist'] ) && is_array( $task['checklist'] ) ? $task['checklist'] : array(),
				'order'          => absint( $task_index ) + 1,
				'partner_id'     => $partner_id,
				'external_id'    => $external_id,
			);
			$saved = epc_kanban_save_card( $card_data, $existing );
			if ( is_wp_error( $saved ) ) {
				++$stats['cards_skipped'];
				continue;
			}
			if ( $existing ) {
				++$stats['cards_updated'];
			} else {
				++$stats['cards_created'];
			}
		}
	}

	if ( function_exists( 'epc_site_content_ensure' ) ) {
		epc_site_content_ensure( $project_id );
	}
	return $stats;
}

function epc_handbook_submitted_raw() {
	$raw = '';
	if ( ! empty( $_FILES['handbook_file']['tmp_name'] ) && ! empty( $_FILES['handbook_file']['size'] ) && (int) $_FILES['handbook_file']['size'] <= 2 * 1024 * 1024 && is_uploaded_file( $_FILES['handbook_file']['tmp_name'] ) ) {
		$raw = (string) file_get_contents( $_FILES['handbook_file']['tmp_name'] );
	} elseif ( isset( $_POST['handbook_text'] ) && is_string( $_POST['handbook_text'] ) ) {
		$raw = wp_unslash( $_POST['handbook_text'] );
	}
	if ( '' === trim( $raw ) ) {
		return new WP_Error( 'epc_handbook_empty', __( 'Choose a JSON file or paste the handbook JSON.', 'erasmus-project-core' ) );
	}
	if ( strlen( $raw ) > 2 * 1024 * 1024 ) {
		return new WP_Error( 'epc_handbook_too_large', __( 'The handbook JSON is too large.', 'erasmus-project-core' ) );
	}
	if ( 0 === strpos( $raw, "\xEF\xBB\xBF" ) ) {
		$raw = substr( $raw, 3 );
	}
	return $raw;
}

function epc_handbook_import_form_fields() {
	echo '<p><label for="epc-handbook-file">' . esc_html__( 'JSON file', 'erasmus-project-core' ) . '</label><br>';
	echo '<input type="file" id="epc-handbook-file" name="handbook_file" accept="application/json,.json"></p>';
	echo '<p><label for="epc-handbook-text">' . esc_html__( 'Or paste the handbook JSON', 'erasmus-project-core' ) . '</label><br>';
	echo '<textarea id="epc-handbook-text" name="handbook_text" rows="8" style="width:100%;max-width:900px;font-family:monospace" placeholder="' . esc_attr__( 'Paste the full JSON here', 'erasmus-project-core' ) . '"></textarea></p>';
	echo '<p class="description">' . esc_html__( 'Choose a JSON file or paste its contents. Reimporting updates existing items without creating duplicates.', 'erasmus-project-core' ) . '</p>';
}

function epc_handbook_import_notice_html() {
	$notice = isset( $_GET['epc_notice'] ) ? sanitize_key( wp_unslash( $_GET['epc_notice'] ) ) : '';
	$message = '';
	$class = 'notice-success';
	if ( 'handbook_imported' === $notice ) {
		$message = sprintf(
			__( 'Handbook JSON imported: project %1$d created / %2$d updated; partners %3$d created / %4$d updated; deliverables %5$d created / %6$d updated; cards %7$d created / %8$d updated.', 'erasmus-project-core' ),
			isset( $_GET['epc_project_created'] ) ? absint( $_GET['epc_project_created'] ) : 0,
			isset( $_GET['epc_project_updated'] ) ? absint( $_GET['epc_project_updated'] ) : 0,
			isset( $_GET['epc_partners_created'] ) ? absint( $_GET['epc_partners_created'] ) : 0,
			isset( $_GET['epc_partners_updated'] ) ? absint( $_GET['epc_partners_updated'] ) : 0,
			isset( $_GET['epc_deliv_created'] ) ? absint( $_GET['epc_deliv_created'] ) : 0,
			isset( $_GET['epc_deliv_updated'] ) ? absint( $_GET['epc_deliv_updated'] ) : 0,
			isset( $_GET['epc_cards_created'] ) ? absint( $_GET['epc_cards_created'] ) : 0,
			isset( $_GET['epc_cards_updated'] ) ? absint( $_GET['epc_cards_updated'] ) : 0
		);
		$skipped = isset( $_GET['epc_cards_skipped'] ) ? absint( $_GET['epc_cards_skipped'] ) : 0;
		if ( $skipped ) {
			$message .= ' ' . sprintf( __( '%d cards skipped.', 'erasmus-project-core' ), $skipped );
		}
	} elseif ( 'handbook_error' === $notice ) {
		$message = __( 'The handbook JSON could not be imported. Check that the file or pasted text is valid JSON with a project, partners or deliverables.', 'erasmus-project-core' );
		$class   = 'notice-error';
	}
	if ( '' !== $message ) {
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}
}

function epc_render_theme_content_import_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'Project content', 'erasmus-project-core' ) . '</h1>';
	epc_handbook_import_notice_html();
	echo '<p>' . esc_html__( 'Import the project handbook to populate the project, partners, deliverables and Kanban cards. Existing content is updated through its import key.', 'erasmus-project-core' ) . '</p>';
	echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="epc_import_handbook">';
	echo '<input type="hidden" name="epc_handbook_return" value="theme">';
	wp_nonce_field( 'epc_handbook_import', 'epc_handbook_import_nonce' );
	epc_handbook_import_form_fields();
	submit_button( __( 'Import handbook JSON', 'erasmus-project-core' ) );
	echo '</form></div>';
}

function epc_handbook_add_theme_content_page() {
	add_theme_page(
		__( 'Project content', 'erasmus-project-core' ),
		__( 'Project content', 'erasmus-project-core' ),
		'manage_options',
		'epc-project-content',
		'epc_render_theme_content_import_page'
	);
}
add_action( 'admin_menu', 'epc_handbook_add_theme_content_page' );

function epc_handbook_import() {
	if ( ! epc_user_can_manage_kanban() ) {
		wp_die( esc_html__( 'You are not allowed to import a project handbook.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'epc_handbook_import', 'epc_handbook_import_nonce' );
	$return = isset( $_POST['epc_handbook_return'] ) ? sanitize_key( wp_unslash( $_POST['epc_handbook_return'] ) ) : 'theme';
	$redirect = 'kanban' === $return
		? add_query_arg( array( 'page' => 'epc-kanban' ), admin_url( 'admin.php' ) )
		: admin_url( 'themes.php?page=epc-project-content' );
	$raw = epc_handbook_submitted_raw();
	if ( is_wp_error( $raw ) ) {
		wp_safe_redirect( add_query_arg( 'epc_notice', 'handbook_error', $redirect ) );
		exit;
	}
	$data = json_decode( $raw, true );
	if ( ! is_array( $data ) ) {
		wp_safe_redirect( add_query_arg( 'epc_notice', 'handbook_error', $redirect ) );
		exit;
	}
	$result = epc_handbook_import_payload( $data );
	if ( is_wp_error( $result ) ) {
		wp_safe_redirect( add_query_arg( 'epc_notice', 'handbook_error', $redirect ) );
		exit;
	}
	$redirect = add_query_arg(
		array(
			'epc_notice'            => 'handbook_imported',
			'epc_project_created'   => (int) $result['project_created'],
			'epc_project_updated'   => (int) $result['project_updated'],
			'epc_partners_created'  => (int) $result['partners_created'],
			'epc_partners_updated'  => (int) $result['partners_updated'],
			'epc_deliv_created'     => (int) $result['deliverables_created'],
			'epc_deliv_updated'     => (int) $result['deliverables_updated'],
			'epc_cards_created'     => (int) $result['cards_created'],
			'epc_cards_updated'     => (int) $result['cards_updated'],
			'epc_cards_skipped'     => (int) $result['cards_skipped'],
		),
		$redirect
	);
	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_epc_import_handbook', 'epc_handbook_import' );
