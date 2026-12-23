<?php
/**
 * Kanban admin screen and endpoints.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_user_can_manage_kanban() {
	return current_user_can( 'edit_others_posts' ) && ! epc_is_translator();
}

function epc_user_can_view_kanban() {
	return current_user_can( 'edit_posts' ) || epc_is_translator();
}

function epc_user_can_edit_card( $card_id ) {
	$card_id = absint( $card_id );
	if ( ! $card_id || epc_card_post_type() !== get_post_type( $card_id ) ) {
		return false;
	}
	if ( epc_user_can_manage_kanban() ) {
		return true;
	}
	if ( ! epc_is_translator() || 'translation' !== (string) epc_card_meta( $card_id, 'type', 'task' ) ) {
		return false;
	}
	if ( absint( epc_card_meta( $card_id, 'assignee', 0 ) ) === get_current_user_id() ) {
		return true;
	}
	$language = (string) epc_card_meta( $card_id, 'translation_lang', '' );
	return '' !== $language && in_array( $language, epc_translator_languages(), true );
}

function epc_kanban_menu() {
	add_menu_page(
		__( 'Project Kanban', 'erasmus-project-core' ),
		__( 'Project Kanban', 'erasmus-project-core' ),
		'edit_posts',
		'epc-kanban',
		'epc_render_kanban_page',
		'dashicons-columns',
		21
	);
}
add_action( 'admin_menu', 'epc_kanban_menu' );

function epc_kanban_enqueue_assets( $hook_suffix ) {
	if ( 'toplevel_page_epc-kanban' !== $hook_suffix ) {
		return;
	}
	wp_enqueue_style( 'epc-kanban', plugins_url( 'assets/kanban.css', EPC_PLUGIN_FILE ), array(), EPC_VERSION );
	wp_enqueue_script( 'epc-kanban', plugins_url( 'assets/kanban.js', EPC_PLUGIN_FILE ), array(), EPC_VERSION, true );
	$periods = array();
	foreach ( epc_kanban_deliverables() as $deliverable ) {
		$periods[ (string) $deliverable->ID ] = array(
			'start' => epc_deliverable_start_date( $deliverable->ID ),
			'end'   => epc_deliverable_end_date( $deliverable->ID ),
		);
	}
	wp_localize_script(
		'epc-kanban',
		'epcKanbanData',
		array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'epc_kanban_ajax' ),
			'deliverables' => $periods,
			'i18n'        => array(
				'checklist' => __( 'Checklist', 'erasmus-project-core' ),
				'error'     => __( 'The update failed. Reload the page and try again.', 'erasmus-project-core' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'epc_kanban_enqueue_assets' );

function epc_kanban_redirect( $args ) {
	$url = add_query_arg( array_merge( array( 'page' => 'epc-kanban' ), $args ), admin_url( 'admin.php' ) );
	wp_safe_redirect( $url );
	exit;
}

function epc_kanban_handle_save_card() {
	if ( ! epc_user_can_manage_kanban() ) {
		wp_die( esc_html__( 'You are not allowed to edit the Kanban board.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'epc_kanban_save_card', 'epc_kanban_card_nonce' );
	$card_id = isset( $_POST['card_id'] ) ? absint( $_POST['card_id'] ) : 0;
	if ( $card_id && ! epc_user_can_edit_card( $card_id ) ) {
		wp_die( esc_html__( 'Kanban card not found.', 'erasmus-project-core' ), '', array( 'response' => 404 ) );
	}
	$type = isset( $_POST['epc_type'] ) && 'translation' === $_POST['epc_type'] ? 'translation' : 'task';
	$deliverable_id = isset( $_POST['epc_deliverable_id'] ) ? absint( $_POST['epc_deliverable_id'] ) : 0;
	if ( 'task' === $type && ! $deliverable_id ) {
		wp_die( esc_html__( 'Choose a deliverable column for this card.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}
	$items       = array();
	$texts       = isset( $_POST['epc_checklist_text'] ) && is_array( $_POST['epc_checklist_text'] ) ? wp_unslash( $_POST['epc_checklist_text'] ) : array();
	$ids         = isset( $_POST['epc_checklist_id'] ) && is_array( $_POST['epc_checklist_id'] ) ? wp_unslash( $_POST['epc_checklist_id'] ) : array();
	$dones       = isset( $_POST['epc_checklist_done'] ) && is_array( $_POST['epc_checklist_done'] ) ? wp_unslash( $_POST['epc_checklist_done'] ) : array();
	foreach ( $texts as $index => $text ) {
		if ( ! is_scalar( $text ) || '' === trim( (string) $text ) ) {
			continue;
		}
		$items[] = array(
			'id'   => isset( $ids[ $index ] ) && is_scalar( $ids[ $index ] ) ? (string) $ids[ $index ] : '',
			'text' => (string) $text,
			'done' => ! empty( $dones[ $index ] ),
		);
	}
	$data = array(
		'title'              => isset( $_POST['epc_title'] ) ? wp_unslash( $_POST['epc_title'] ) : '',
		'content'            => isset( $_POST['epc_content'] ) ? wp_unslash( $_POST['epc_content'] ) : '',
		'type'               => $type,
		'deliverable_id'     => $deliverable_id,
		'status'             => isset( $_POST['epc_status'] ) ? sanitize_key( wp_unslash( $_POST['epc_status'] ) ) : 'todo',
		'due_date'           => isset( $_POST['epc_due_date'] ) ? sanitize_text_field( wp_unslash( $_POST['epc_due_date'] ) ) : '',
		'assignee_id'        => isset( $_POST['epc_assignee_id'] ) ? absint( $_POST['epc_assignee_id'] ) : 0,
		'partner_id'         => isset( $_POST['epc_partner_id'] ) ? absint( $_POST['epc_partner_id'] ) : 0,
		'checklist'          => $items,
		'translation_source' => isset( $_POST['epc_translation_source'] ) ? absint( $_POST['epc_translation_source'] ) : 0,
		'translation_lang'   => isset( $_POST['epc_translation_lang'] ) ? sanitize_key( wp_unslash( $_POST['epc_translation_lang'] ) ) : '',
		'external_id'        => isset( $_POST['epc_external_id'] ) ? sanitize_text_field( wp_unslash( $_POST['epc_external_id'] ) ) : '',
	);
	if ( 'translation' === $type ) {
		if ( ! $data['translation_source'] || '' === $data['translation_lang'] ) {
			wp_die( esc_html__( 'Choose the source content and the target language of the translation card.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
		}
		if ( ! $card_id ) {
			$existing = epc_find_translation_card( $data['translation_source'], $data['translation_lang'] );
			if ( $existing ) {
				wp_die(
					sprintf(
						/* translators: %d: existing card ID. */
						esc_html__( 'A translation card already exists for this content and language (card #%d). Open it from the Trad column instead.', 'erasmus-project-core' ),
						$existing
					),
					'',
					array( 'response' => 409 )
				);
			}
		}
	}
	$result = epc_kanban_save_card( $data, $card_id );
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400 ) );
	}
	epc_kanban_redirect( array( 'epc_notice' => 'saved' ) );
}
add_action( 'admin_post_epc_kanban_save_card', 'epc_kanban_handle_save_card' );

function epc_kanban_handle_delete_card() {
	if ( ! epc_user_can_manage_kanban() ) {
		wp_die( esc_html__( 'You are not allowed to delete a Kanban card.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	$card_id = isset( $_GET['card'] ) ? absint( $_GET['card'] ) : 0;
	if ( ! $card_id || epc_card_post_type() !== get_post_type( $card_id ) ) {
		wp_die( esc_html__( 'Kanban card not found.', 'erasmus-project-core' ), '', array( 'response' => 404 ) );
	}
	check_admin_referer( 'epc_kanban_delete_card_' . $card_id );
	wp_delete_post( $card_id, true );
	epc_kanban_redirect( array( 'epc_notice' => 'deleted' ) );
}
add_action( 'admin_post_epc_kanban_delete_card', 'epc_kanban_handle_delete_card' );

function epc_kanban_ajax_toggle_check() {
	check_ajax_referer( 'epc_kanban_ajax', 'nonce' );
	$card_id = isset( $_POST['card'] ) ? absint( $_POST['card'] ) : 0;
	if ( ! epc_user_can_edit_card( $card_id ) ) {
		wp_send_json_error( array( 'message' => __( 'You cannot edit this card.', 'erasmus-project-core' ) ), 403 );
	}
	$item_id = isset( $_POST['item'] ) ? sanitize_key( wp_unslash( $_POST['item'] ) ) : '';
	$items   = epc_card_checklist( $card_id );
	$checked = isset( $_POST['checked'] ) && in_array( (string) $_POST['checked'], array( '1', 'true', 'yes', 'on' ), true );
	$found   = false;
	foreach ( $items as &$item ) {
		if ( $item['id'] === $item_id ) {
			$item['done'] = $checked;
			$found        = true;
			break;
		}
	}
	unset( $item );
	if ( ! $found ) {
		wp_send_json_error( array( 'message' => __( 'Checklist item not found.', 'erasmus-project-core' ) ), 404 );
	}
	update_post_meta( $card_id, '_epc_card_checklist', $items );
	wp_send_json_success( epc_kanban_checklist_stats( $items ) );
}
add_action( 'wp_ajax_epc_kanban_toggle_check', 'epc_kanban_ajax_toggle_check' );

function epc_kanban_ajax_move_status() {
	check_ajax_referer( 'epc_kanban_ajax', 'nonce' );
	$card_id = isset( $_POST['card'] ) ? absint( $_POST['card'] ) : 0;
	if ( ! epc_user_can_edit_card( $card_id ) ) {
		wp_send_json_error( array( 'message' => __( 'You cannot edit this card.', 'erasmus-project-core' ) ), 403 );
	}
	$status   = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
	$statuses = epc_kanban_statuses();
	if ( ! isset( $statuses[ $status ] ) ) {
		wp_send_json_error( array( 'message' => __( 'Unknown status.', 'erasmus-project-core' ) ), 400 );
	}
	update_post_meta( $card_id, '_epc_card_status', $status );
	wp_send_json_success( array( 'status' => $status ) );
}
add_action( 'wp_ajax_epc_kanban_move_status', 'epc_kanban_ajax_move_status' );

function epc_kanban_notice_html() {
	$notice = isset( $_GET['epc_notice'] ) ? sanitize_key( wp_unslash( $_GET['epc_notice'] ) ) : '';
	if ( '' === $notice ) {
		return;
	}
	$message = '';
	$class   = 'notice-success';
	if ( 'saved' === $notice ) {
		$message = __( 'Card saved.', 'erasmus-project-core' );
	} elseif ( 'deleted' === $notice ) {
		$message = __( 'Card deleted.', 'erasmus-project-core' );
	} elseif ( 'deck_map' === $notice ) {
		$message = __( 'Nextcloud user mapping saved.', 'erasmus-project-core' );
	} elseif ( 'imported' === $notice ) {
		$imported = isset( $_GET['epc_imported'] ) ? absint( $_GET['epc_imported'] ) : 0;
		$updated  = isset( $_GET['epc_updated'] ) ? absint( $_GET['epc_updated'] ) : 0;
		$skipped  = isset( $_GET['epc_skipped'] ) ? absint( $_GET['epc_skipped'] ) : 0;
		$message  = sprintf(
			/* translators: 1: created count, 2: updated count, 3: skipped count. */
			__( 'Deck import finished: %1$d created, %2$d updated, %3$d skipped.', 'erasmus-project-core' ),
			$imported,
			$updated,
			$skipped
		);
	} elseif ( 'import_error' === $notice ) {
		$message = __( 'The JSON file could not be read. Export a Deck JSON file and try again.', 'erasmus-project-core' );
		$class   = 'notice-error';
	} elseif ( 'handbook_imported' === $notice ) {
		$message = sprintf(
			/* translators: 1: project changes, 2: partners created, 3: partners updated, 4: deliverables created, 5: deliverables updated, 6: cards created, 7: cards updated, 8: cards skipped. */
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
		$message = __( 'The handbook JSON could not be imported. Check that the file is valid JSON with a project, partners or deliverables.', 'erasmus-project-core' );
		$class   = 'notice-error';
	}
	if ( '' !== $message ) {
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}
}

function epc_kanban_checklist_row_html( $index, $id = '', $text = '', $done = false ) {
	$index = (string) $index;
	return '<div class="epc-checklist-row">'
		. '<input type="hidden" name="epc_checklist_id[' . esc_attr( $index ) . ']" value="' . esc_attr( $id ) . '">'
		. '<input type="text" class="regular-text" name="epc_checklist_text[' . esc_attr( $index ) . ']" value="' . esc_attr( $text ) . '" placeholder="' . esc_attr__( 'Checklist item (English)', 'erasmus-project-core' ) . '">'
		. '<input type="hidden" name="epc_checklist_done[' . esc_attr( $index ) . ']" value="0">'
		. '<label><input type="checkbox" name="epc_checklist_done[' . esc_attr( $index ) . ']" value="1"' . checked( $done, true, false ) . '> ' . esc_html__( 'Done', 'erasmus-project-core' ) . '</label>'
		. '<button type="button" class="button-link epc-remove-checklist">' . esc_html__( 'Remove', 'erasmus-project-core' ) . '</button>'
		. '</div>';
}

function epc_render_kanban_card_form( $card_id ) {
	if ( ! epc_user_can_manage_kanban() ) {
		wp_die( esc_html__( 'You are not allowed to edit the Kanban board.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	$card_id = absint( $card_id );
	$is_edit = $card_id > 0;
	if ( $is_edit && ! epc_user_can_edit_card( $card_id ) ) {
		wp_die( esc_html__( 'Kanban card not found.', 'erasmus-project-core' ), '', array( 'response' => 404 ) );
	}
	$type = $is_edit ? (string) epc_card_meta( $card_id, 'type', 'task' ) : ( isset( $_GET['type'] ) && 'translation' === $_GET['type'] ? 'translation' : 'task' );
	$deliverable_id = $is_edit ? absint( epc_card_meta( $card_id, 'deliverable', 0 ) ) : ( isset( $_GET['deliverable'] ) ? absint( $_GET['deliverable'] ) : 0 );
	$statuses        = epc_kanban_statuses();
	$deliverables    = epc_kanban_deliverables();
	$users           = get_users( array( 'orderby' => 'display_name', 'order' => 'ASC' ) );
	$partners        = get_posts( array( 'post_type' => 'partner', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC', 'suppress_filters' => true ) );
	$languages       = epc_enabled_translation_languages();
	$sources         = get_posts( array( 'post_type' => array( 'post', 'page', 'epc_deliverable' ), 'post_status' => 'publish', 'posts_per_page' => 300, 'orderby' => 'title', 'order' => 'ASC', 'suppress_filters' => true ) );
	$checklist       = $is_edit ? epc_card_checklist( $card_id ) : array();
	$title           = $is_edit ? get_the_title( $card_id ) : '';
	$content         = $is_edit ? get_post_field( 'post_content', $card_id ) : '';
	$status          = $is_edit ? (string) epc_card_meta( $card_id, 'status', 'todo' ) : 'todo';
	$due             = $is_edit ? (string) epc_card_meta( $card_id, 'due', '' ) : '';
	$assignee        = $is_edit ? absint( epc_card_meta( $card_id, 'assignee', 0 ) ) : 0;
	$partner         = $is_edit ? absint( epc_card_meta( $card_id, 'partner', 0 ) ) : 0;
	$translation_source = $is_edit ? absint( epc_card_meta( $card_id, 'translation_source', 0 ) ) : 0;
	$translation_lang   = $is_edit ? (string) epc_card_meta( $card_id, 'translation_lang', '' ) : '';
	$external_id        = $is_edit ? (string) epc_card_meta( $card_id, 'external_id', '' ) : '';
	$start = epc_deliverable_start_date( $deliverable_id );
	$end   = epc_deliverable_end_date( $deliverable_id );

	echo '<div class="wrap epc-kanban-form-wrap"><h1>' . esc_html( $is_edit ? __( 'Edit Kanban card', 'erasmus-project-core' ) : __( 'New Kanban card', 'erasmus-project-core' ) ) . '</h1>';
	echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=epc-kanban' ) ) . '">&larr; ' . esc_html__( 'Back to board', 'erasmus-project-core' ) . '</a></p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="epc-card-form">';
	echo '<input type="hidden" name="action" value="epc_kanban_save_card">';
	echo '<input type="hidden" name="card_id" value="' . esc_attr( $card_id ) . '">';
	echo '<input type="hidden" name="epc_external_id" value="' . esc_attr( $external_id ) . '">';
	wp_nonce_field( 'epc_kanban_save_card', 'epc_kanban_card_nonce' );
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row"><label for="epc-card-title">' . esc_html__( 'Title (English)', 'erasmus-project-core' ) . '</label></th><td><input required class="large-text" id="epc-card-title" name="epc_title" value="' . esc_attr( $title ) . '"></td></tr>';
	echo '<tr><th scope="row"><label for="epc-card-type">' . esc_html__( 'Card type', 'erasmus-project-core' ) . '</label></th><td><select id="epc-card-type" name="epc_type">';
	echo '<option value="task"' . selected( $type, 'task', false ) . '>' . esc_html__( 'Deliverable task', 'erasmus-project-core' ) . '</option>';
	echo '<option value="translation"' . selected( $type, 'translation', false ) . '>' . esc_html__( 'Translation card (Trad column)', 'erasmus-project-core' ) . '</option>';
	echo '</select></td></tr>';

	echo '<tr class="epc-task-fields"><th scope="row"><label for="epc-deliverable-id">' . esc_html__( 'Deliverable column', 'erasmus-project-core' ) . '</label></th><td><select id="epc-deliverable-id" name="epc_deliverable_id">';
	echo '<option value="0">' . esc_html__( 'Select a deliverable', 'erasmus-project-core' ) . '</option>';
	foreach ( $deliverables as $deliverable ) {
		echo '<option value="' . esc_attr( $deliverable->ID ) . '"' . selected( $deliverable_id, $deliverable->ID, false ) . '>' . esc_html( $deliverable->post_title ) . '</option>';
	}
	echo '</select><p class="description">' . esc_html__( 'WP1 is excluded from the board. Deliverable columns are ordered by start date.', 'erasmus-project-core' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="epc-due-date">' . esc_html__( 'Due date', 'erasmus-project-core' ) . '</label></th><td><input type="date" id="epc-due-date" name="epc_due_date" value="' . esc_attr( $due ) . '" data-start="' . esc_attr( $start ) . '" data-end="' . esc_attr( $end ) . '">';
	echo '<p class="description">' . esc_html__( 'For deliverable tasks, defaults to the deliverable end date and is clamped inside its start–end period. Translation cards can also carry a due date.', 'erasmus-project-core' ) . '</p></td></tr>';

	echo '<tr class="epc-translation-fields"><th scope="row"><label for="epc-translation-source">' . esc_html__( 'Source content', 'erasmus-project-core' ) . '</label></th><td><select id="epc-translation-source" name="epc_translation_source"><option value="0">' . esc_html__( 'Select source content', 'erasmus-project-core' ) . '</option>';
	foreach ( $sources as $source ) {
		echo '<option value="' . esc_attr( $source->ID ) . '"' . selected( $translation_source, $source->ID, false ) . '>' . esc_html( get_the_title( $source ) . ' — ' . get_post_type_object( $source->post_type )->labels->singular_name ) . '</option>';
	}
	echo '</select></td></tr>';
	echo '<tr class="epc-translation-fields"><th scope="row"><label for="epc-translation-lang">' . esc_html__( 'Target language', 'erasmus-project-core' ) . '</label></th><td><select id="epc-translation-lang" name="epc_translation_lang"><option value="">' . esc_html__( 'Select a language', 'erasmus-project-core' ) . '</option>';
	foreach ( $languages as $slug => $label ) {
		echo '<option value="' . esc_attr( $slug ) . '"' . selected( $translation_lang, $slug, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></td></tr>';

	echo '<tr><th scope="row"><label for="epc-card-status">' . esc_html__( 'Status', 'erasmus-project-core' ) . '</label></th><td><select id="epc-card-status" name="epc_status">';
	foreach ( $statuses as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></td></tr>';
	echo '<tr><th scope="row"><label for="epc-assignee-id">' . esc_html__( 'Assignee (WordPress account)', 'erasmus-project-core' ) . '</label></th><td><select id="epc-assignee-id" name="epc_assignee_id"><option value="0">' . esc_html__( 'Unassigned', 'erasmus-project-core' ) . '</option>';
	foreach ( $users as $user ) {
		echo '<option value="' . esc_attr( $user->ID ) . '"' . selected( $assignee, $user->ID, false ) . '>' . esc_html( $user->display_name . ' (' . $user->user_email . ')' ) . '</option>';
	}
	echo '</select></td></tr>';
	echo '<tr><th scope="row"><label for="epc-partner-id">' . esc_html__( 'Partner', 'erasmus-project-core' ) . '</label></th><td><select id="epc-partner-id" name="epc_partner_id"><option value="0">' . esc_html__( 'No partner', 'erasmus-project-core' ) . '</option>';
	foreach ( $partners as $partner_post ) {
		echo '<option value="' . esc_attr( $partner_post->ID ) . '"' . selected( $partner, $partner_post->ID, false ) . '>' . esc_html( $partner_post->post_title ) . '</option>';
	}
	echo '</select><p class="description">' . esc_html__( 'The assignee account and its partner are linked automatically when only one of the two is selected.', 'erasmus-project-core' ) . '</p></td></tr>';
	echo '<tr><th scope="row"><label for="epc-card-content">' . esc_html__( 'Description (English)', 'erasmus-project-core' ) . '</label></th><td><textarea class="large-text" rows="7" id="epc-card-content" name="epc_content">' . esc_textarea( $content ) . '</textarea></td></tr>';
	echo '<tr><th scope="row">' . esc_html__( 'Checklist', 'erasmus-project-core' ) . '</th><td><div id="epc-checklist-rows">';
	$row_index = 0;
	foreach ( $checklist as $item ) {
		echo epc_kanban_checklist_row_html( $row_index, $item['id'], $item['text'], $item['done'] );
		++$row_index;
	}
	echo '</div><p><button type="button" class="button" id="epc-add-checklist">' . esc_html__( 'Add checklist item', 'erasmus-project-core' ) . '</button></p>';
	echo '<template id="epc-checklist-template">' . epc_kanban_checklist_row_html( '__INDEX__', '', '', false ) . '</template>';
	echo '<p class="description">' . esc_html__( 'Checklist items are stored in English and exported to Nextcloud Deck.', 'erasmus-project-core' ) . '</p></td></tr>';
	echo '</tbody></table>';
	submit_button( $is_edit ? __( 'Save card', 'erasmus-project-core' ) : __( 'Create card', 'erasmus-project-core' ) );
	echo '</form></div>';
}

function epc_render_kanban_card( $card_id ) {
	$card_id = absint( $card_id );
	$status  = (string) epc_card_meta( $card_id, 'status', 'todo' );
	$statuses = epc_kanban_statuses();
	if ( ! isset( $statuses[ $status ] ) ) {
		$status = 'todo';
	}
	$due      = (string) epc_card_meta( $card_id, 'due', '' );
	$assignee = absint( epc_card_meta( $card_id, 'assignee', 0 ) );
	$partner  = absint( epc_card_meta( $card_id, 'partner', 0 ) );
	$type     = (string) epc_card_meta( $card_id, 'type', 'task' );
	$source   = absint( epc_card_meta( $card_id, 'translation_source', 0 ) );
	$language = (string) epc_card_meta( $card_id, 'translation_lang', '' );
	$can_edit = epc_user_can_edit_card( $card_id );
	$manage   = epc_user_can_manage_kanban();
	$items    = epc_card_checklist( $card_id );
	$stats    = epc_kanban_checklist_stats( $items );

	echo '<article class="epc-kanban-card" data-status="' . esc_attr( $status ) . '" data-card="' . esc_attr( $card_id ) . '">';
	echo '<div class="epc-kanban-card-head"><h3>' . esc_html( get_the_title( $card_id ) ) . '</h3>';
	if ( $can_edit ) {
		echo '<select class="epc-card-status" data-card="' . esc_attr( $card_id ) . '" aria-label="' . esc_attr__( 'Card status', 'erasmus-project-core' ) . '">';
		foreach ( $statuses as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}
	echo '</div>';
	echo '<div class="epc-kanban-card-meta">';
	if ( $due ) {
		echo '<span class="epc-chip epc-due">' . esc_html__( 'Due', 'erasmus-project-core' ) . ' ' . esc_html( $due ) . '</span>';
	}
	if ( $assignee ) {
		$user = get_userdata( $assignee );
		if ( $user ) {
			echo '<span class="epc-chip">' . esc_html( $user->display_name ) . '</span>';
		}
	}
	if ( $partner ) {
		echo '<span class="epc-chip">' . esc_html( get_the_title( $partner ) ) . '</span>';
	}
	if ( 'translation' === $type ) {
		if ( $source ) {
			$source_title = get_the_title( $source );
			$source_link  = get_edit_post_link( $source, 'url' );
			echo '<span class="epc-chip epc-translation-source">' . esc_html__( 'Source:', 'erasmus-project-core' ) . ' ';
			if ( $source_link ) {
				echo '<a href="' . esc_url( $source_link ) . '">' . esc_html( $source_title ) . '</a>';
			} else {
				echo esc_html( $source_title );
			}
			echo '</span>';
		}
		if ( $language ) {
			echo '<span class="epc-chip epc-target">' . esc_html__( 'Target:', 'erasmus-project-core' ) . ' ' . esc_html( epc_language_label( $language ) ) . '</span>';
		}
	}
	echo '</div>';
	$content = get_post_field( 'post_content', $card_id );
	if ( '' !== trim( (string) $content ) ) {
		echo '<p class="epc-card-description">' . nl2br( esc_html( $content ) ) . '</p>';
	}
	if ( $items ) {
		echo '<div class="epc-checklist" data-card="' . esc_attr( $card_id ) . '">';
		echo '<div class="epc-checklist-progress"><strong>' . esc_html( $stats['done'] . '/' . $stats['total'] ) . '</strong> ' . esc_html__( 'done', 'erasmus-project-core' ) . '<div class="epc-progress"><span style="width:' . esc_attr( $stats['percent'] ) . '%"></span></div></div>';
		foreach ( $items as $item ) {
			echo '<label class="epc-checklist-item"><input type="checkbox" class="epc-check-item" data-card="' . esc_attr( $card_id ) . '" data-item="' . esc_attr( $item['id'] ) . '"' . checked( ! empty( $item['done'] ), true, false ) . ( $can_edit ? '' : ' disabled' ) . '> <span>' . esc_html( $item['text'] ) . '</span></label>';
		}
		echo '</div>';
	}
	if ( $manage ) {
		$edit_url = add_query_arg( array( 'page' => 'epc-kanban', 'card' => $card_id ), admin_url( 'admin.php' ) );
		$delete_url = wp_nonce_url( admin_url( 'admin-post.php?action=epc_kanban_delete_card&card=' . $card_id ), 'epc_kanban_delete_card_' . $card_id );
		echo '<div class="epc-card-actions"><a class="button button-small" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'erasmus-project-core' ) . '</a> <a class="button button-small epc-delete-card" style="color:#b32d2e" href="' . esc_url( $delete_url ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this card and its checklist?', 'erasmus-project-core' ) ) . '\');">' . esc_html__( 'Delete', 'erasmus-project-core' ) . '</a></div>';
	}
	echo '</article>';
}

function epc_render_kanban_page() {
	if ( ! epc_user_can_view_kanban() ) {
		wp_die( esc_html__( 'You are not allowed to access the Kanban board.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	if ( isset( $_GET['card'] ) ) {
		epc_render_kanban_card_form( absint( $_GET['card'] ) );
		return;
	}
	$manage       = epc_user_can_manage_kanban();
	$deliverables = epc_kanban_deliverables();
	$all_cards    = epc_kanban_all_cards();
	if ( ! $manage ) {
		$all_cards = array_values(
			array_filter(
				$all_cards,
				function ( $card ) {
					return 'translation' === (string) epc_card_meta( $card->ID, 'type', 'task' ) && epc_user_can_edit_card( $card->ID );
				}
			)
		);
	}
	$by_deliverable = array();
	$translations   = array();
	foreach ( $all_cards as $card ) {
		$type = (string) epc_card_meta( $card->ID, 'type', 'task' );
		if ( 'translation' === $type ) {
			$translations[] = $card;
		} else {
			$deliverable_id = absint( epc_card_meta( $card->ID, 'deliverable', 0 ) );
			$by_deliverable[ $deliverable_id ][] = $card;
		}
	}

	echo '<div class="wrap epc-kanban-wrap">';
	echo '<h1>' . esc_html__( 'Project Kanban', 'erasmus-project-core' ) . '</h1>';
	echo '<p class="epc-kanban-intro">' . esc_html__( 'One column per deliverable, WP1 excluded, plus the Trad column for website translation cards. Board content is written in English only; the WordPress admin chrome follows your profile language.', 'erasmus-project-core' ) . '</p>';
	epc_kanban_notice_html();

	if ( $manage ) {
		$export_url = wp_nonce_url( admin_url( 'admin-post.php?action=epc_kanban_export_deck' ), 'epc_kanban_export_deck' );
		echo '<div class="epc-kanban-toolbar">';
		echo '<a class="button" href="' . esc_url( $export_url ) . '">' . esc_html__( 'Export Nextcloud Deck JSON', 'erasmus-project-core' ) . '</a>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="epc-deck-import-form">';
		echo '<input type="hidden" name="action" value="epc_kanban_import_deck">';
		wp_nonce_field( 'epc_kanban_import_deck', 'epc_kanban_import_nonce' );
		echo '<input type="file" name="deck_file" accept="application/json,.json" required> ';
		submit_button( __( 'Import Nextcloud Deck JSON', 'erasmus-project-core' ), 'secondary', 'submit', false );
		echo '</form>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="epc-handbook-import-form">';
		echo '<input type="hidden" name="action" value="epc_import_handbook">';
		wp_nonce_field( 'epc_handbook_import', 'epc_handbook_import_nonce' );
		echo '<input type="file" name="handbook_file" accept="application/json,.json" required> ';
		submit_button( __( 'Import handbook JSON', 'erasmus-project-core' ), 'secondary', 'submit', false );
		echo '</form></div>';
		epc_deck_render_user_mapping();
	}

	echo '<div class="epc-kanban-board">';
	if ( $manage ) {
		if ( empty( $deliverables ) ) {
			echo '<p class="epc-empty-board">' . esc_html__( 'No deliverable column yet. Create deliverables in the Deliverables screen; WP1 is excluded automatically.', 'erasmus-project-core' ) . '</p>';
		}
		foreach ( $deliverables as $deliverable ) {
			$cards = isset( $by_deliverable[ $deliverable->ID ] ) ? $by_deliverable[ $deliverable->ID ] : array();
			echo '<section class="epc-kanban-column" data-deliverable="' . esc_attr( $deliverable->ID ) . '">';
			echo '<header class="epc-kanban-column-head">';
			if ( has_post_thumbnail( $deliverable->ID ) ) {
				echo '<div class="epc-deliverable-image">' . get_the_post_thumbnail( $deliverable->ID, 'medium' ) . '</div>';
			}
			$edit_deliverable = get_edit_post_link( $deliverable->ID, 'url' );
			echo '<h2>' . esc_html( $deliverable->post_title ) . '</h2>';
			$start = epc_deliverable_start_date( $deliverable->ID );
			$end   = epc_deliverable_end_date( $deliverable->ID );
			echo '<p class="epc-kanban-dates">' . esc_html__( 'Start', 'erasmus-project-core' ) . ' <strong>' . esc_html( $start ? $start : '—' ) . '</strong> · ' . esc_html__( 'End', 'erasmus-project-core' ) . ' <strong>' . esc_html( $end ? $end : '—' ) . '</strong></p>';
			echo '<p class="epc-kanban-count">' . esc_html( sprintf( _n( '%d card', '%d cards', count( $cards ), 'erasmus-project-core' ), count( $cards ) ) );
			if ( $edit_deliverable ) {
				echo ' · <a href="' . esc_url( $edit_deliverable ) . '">' . esc_html__( 'Edit deliverable', 'erasmus-project-core' ) . '</a>';
			}
			echo '</p></header><div class="epc-kanban-column-body">';
			if ( empty( $cards ) ) {
				echo '<p class="epc-empty-column">' . esc_html__( 'No cards yet.', 'erasmus-project-core' ) . '</p>';
			}
			foreach ( $cards as $card ) {
				epc_render_kanban_card( $card->ID );
			}
			echo '</div><footer class="epc-kanban-column-foot"><a class="button" href="' . esc_url( add_query_arg( array( 'page' => 'epc-kanban', 'card' => 'new', 'deliverable' => $deliverable->ID ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Add card', 'erasmus-project-core' ) . '</a></footer></section>';
		}
	}

	echo '<section class="epc-kanban-column epc-kanban-column-trad" data-deliverable="trad">';
	echo '<header class="epc-kanban-column-head"><h2>' . esc_html__( 'Trad', 'erasmus-project-core' ) . '</h2><p class="epc-kanban-dates">' . esc_html__( 'Website translations from English sources', 'erasmus-project-core' ) . '</p><p class="epc-kanban-count">' . esc_html( sprintf( _n( '%d card', '%d cards', count( $translations ), 'erasmus-project-core' ), count( $translations ) ) ) . '</p></header>';
	echo '<div class="epc-kanban-column-body">';
	if ( empty( $translations ) ) {
		echo '<p class="epc-empty-column">' . esc_html__( 'No translation cards yet. Publishing English content creates them automatically for each project language.', 'erasmus-project-core' ) . '</p>';
	}
	foreach ( $translations as $card ) {
		epc_render_kanban_card( $card->ID );
	}
	echo '</div>';
	if ( $manage ) {
		echo '<footer class="epc-kanban-column-foot"><a class="button" href="' . esc_url( add_query_arg( array( 'page' => 'epc-kanban', 'card' => 'new', 'type' => 'translation' ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Add translation card', 'erasmus-project-core' ) . '</a></footer>';
	}
	echo '</section></div></div>';
}
