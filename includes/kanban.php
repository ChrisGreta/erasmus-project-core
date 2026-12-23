<?php
/**
 * Project Kanban: deliverables as columns, cards, checklists and translation cards.
 *
 * Board content is stored in English only. Only the WordPress admin chrome follows
 * the current user locale through gettext.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_card_post_type() {
	return 'epc_card';
}

function epc_register_card_post_type() {
	register_post_type(
		epc_card_post_type(),
		array(
			'labels'              => array(
				'name'          => __( 'Kanban cards', 'erasmus-project-core' ),
				'singular_name' => __( 'Kanban card', 'erasmus-project-core' ),
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_rest'        => false,
			'show_in_admin_bar'   => false,
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,
			'exclude_from_search' => true,
			'supports'            => array( 'title', 'editor', 'author' ),
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		)
	);
}
add_action( 'init', 'epc_register_card_post_type', 5 );

function epc_kanban_statuses() {
	return array(
		'todo'        => __( 'To do', 'erasmus-project-core' ),
		'in_progress' => __( 'In progress', 'erasmus-project-core' ),
		'review'      => __( 'Review', 'erasmus-project-core' ),
		'done'        => __( 'Done', 'erasmus-project-core' ),
	);
}

function epc_deliverable_start_date( $deliverable_id ) {
	$value = get_post_meta( absint( $deliverable_id ), '_epc_start_date', true );
	if ( '' === $value && function_exists( 'get_field' ) ) {
		$value = get_field( 'start_date', absint( $deliverable_id ) );
	}
	return epc_is_valid_date( $value ) ? $value : '';
}

function epc_deliverable_end_date( $deliverable_id ) {
	$value = get_post_meta( absint( $deliverable_id ), '_epc_end_date', true );
	if ( '' === $value && function_exists( 'get_field' ) ) {
		$value = get_field( 'end_date', absint( $deliverable_id ) );
	}
	return epc_is_valid_date( $value ) ? $value : '';
}

/** Work Package 1 is excluded from the Kanban board. */
function epc_kanban_is_wp1( $deliverable_id ) {
	$deliverable_id = absint( $deliverable_id );
	if ( ! $deliverable_id ) {
		return false;
	}
	$wp1 = (bool) get_post_meta( $deliverable_id, '_epc_wp1', true );
	if ( ! $wp1 ) {
		$number = absint( get_post_meta( $deliverable_id, '_epc_work_package', true ) );
		$wp1    = ( 1 === $number );
	}
	if ( ! $wp1 ) {
		$title = (string) get_the_title( $deliverable_id );
		$slug  = (string) get_post_field( 'post_name', $deliverable_id );
		$wp1   = 1 === preg_match( '/(?:^|[^a-z0-9])wp[\s._-]*0*1(?:[^0-9]|$)/i', $title . ' ' . $slug )
			|| 1 === preg_match( '/work\s*package\s*0*1(?:[^0-9]|$)/i', $title );
	}
	return (bool) apply_filters( 'epc_kanban_is_wp1_deliverable', $wp1, $deliverable_id );
}

/** Deliverables displayed as Kanban columns, WP1 excluded. */
function epc_kanban_deliverables() {
	$deliverables = get_posts(
		array(
			'post_type'        => 'epc_deliverable',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'   => -1,
			'suppress_filters' => true,
		)
	);
	$deliverables = array_values(
		array_filter(
			$deliverables,
			function ( $deliverable ) {
				return ! epc_kanban_is_wp1( $deliverable->ID );
			}
		)
	);
	usort(
		$deliverables,
		function ( $first, $second ) {
			$first_start  = epc_deliverable_start_date( $first->ID );
			$second_start = epc_deliverable_start_date( $second->ID );
			if ( $first_start !== $second_start ) {
				if ( '' === $first_start ) {
					return 1;
				}
				if ( '' === $second_start ) {
					return -1;
				}
				return strcmp( $first_start, $second_start );
			}
			if ( $first->menu_order !== $second->menu_order ) {
				return $first->menu_order <=> $second->menu_order;
			}
			return strcasecmp( $first->post_title, $second->post_title );
		}
	);
	return $deliverables;
}

/** All cards on this site. */
function epc_kanban_all_cards() {
	$cards = get_posts(
		array(
			'post_type'        => epc_card_post_type(),
			'post_status'      => 'publish',
			'posts_per_page'   => -1,
			'suppress_filters' => true,
		)
	);
	usort(
		$cards,
		function ( $first, $second ) {
			$order_a = (int) get_post_meta( $first->ID, '_epc_card_order', true );
			$order_b = (int) get_post_meta( $second->ID, '_epc_card_order', true );
			if ( $order_a !== $order_b ) {
				return $order_a <=> $order_b;
			}
			return $first->ID <=> $second->ID;
		}
	);
	return $cards;
}

/** @return array<int,array{id:string,text:string,done:bool}> */
function epc_card_checklist( $card_id ) {
	$items = get_post_meta( absint( $card_id ), '_epc_card_checklist', true );
	if ( ! is_array( $items ) ) {
		return array();
	}
	$out = array();
	foreach ( array_values( $items ) as $index => $item ) {
		if ( ! is_array( $item ) || ! isset( $item['text'] ) ) {
			continue;
		}
		$text = sanitize_text_field( (string) $item['text'] );
		if ( '' === $text ) {
			continue;
		}
		$id = isset( $item['id'] ) && is_scalar( $item['id'] ) ? sanitize_key( (string) $item['id'] ) : '';
		if ( '' === $id ) {
			$id = 'item-' . substr( md5( $text . '|' . $index ), 0, 8 );
		}
		$out[] = array(
			'id'   => $id,
			'text' => $text,
			'done' => ! empty( $item['done'] ),
		);
	}
	return $out;
}

/** @return array<int,array{id:string,text:string,done:bool}> */
function epc_kanban_normalize_checklist( $items ) {
	if ( ! is_array( $items ) ) {
		return array();
	}
	$out   = array();
	$index = 0;
	foreach ( $items as $item ) {
		if ( is_scalar( $item ) ) {
			$item = array( 'text' => (string) $item, 'done' => false );
		}
		if ( ! is_array( $item ) || ! isset( $item['text'] ) || ! is_scalar( $item['text'] ) ) {
			continue;
		}
		$text = sanitize_text_field( (string) $item['text'] );
		if ( '' === $text ) {
			continue;
		}
		$id = isset( $item['id'] ) && is_scalar( $item['id'] ) ? sanitize_key( (string) $item['id'] ) : '';
		if ( '' === $id ) {
			$id = 'item-' . substr( md5( $text . '|' . $index ), 0, 8 );
		}
		$out[] = array(
			'id'   => $id,
			'text' => $text,
			'done' => ! empty( $item['done'] ),
		);
		++$index;
	}
	return $out;
}

/** @return array{done:int,total:int,percent:int} */
function epc_kanban_checklist_stats( $items ) {
	$total = count( $items );
	$done  = 0;
	foreach ( $items as $item ) {
		if ( ! empty( $item['done'] ) ) {
			++$done;
		}
	}
	return array(
		'done'    => $done,
		'total'   => $total,
		'percent' => $total ? (int) round( $done * 100 / $total ) : 0,
	);
}

function epc_find_translation_card( $source_id, $language ) {
	$cards = get_posts(
		array(
			'post_type'        => epc_card_post_type(),
			'post_status'      => 'publish',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'suppress_filters' => true,
			'meta_query'       => array(
				array( 'key' => '_epc_card_type', 'value' => 'translation' ),
				array( 'key' => '_epc_card_translation_source', 'value' => absint( $source_id ) ),
				array( 'key' => '_epc_card_translation_lang', 'value' => sanitize_key( (string) $language ) ),
			),
		)
	);
	return $cards ? absint( $cards[0] ) : 0;
}

function epc_find_card_by_external_id( $external_id ) {
	$external_id = sanitize_text_field( (string) $external_id );
	if ( '' === $external_id ) {
		return 0;
	}
	$cards = get_posts(
		array(
			'post_type'        => epc_card_post_type(),
			'post_status'      => 'publish',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'suppress_filters' => true,
			'meta_key'         => '_epc_card_external_id',
			'meta_value'       => $external_id,
		)
	);
	return $cards ? absint( $cards[0] ) : 0;
}

function epc_card_meta( $card_id, $key, $default = '' ) {
	$value = get_post_meta( absint( $card_id ), '_epc_card_' . $key, true );
	return '' === $value || null === $value ? $default : $value;
}

/**
 * Create or update a Kanban card. All text content is expected in English.
 *
 * @param array<string,mixed> $data Card data.
 * @param int                 $card_id Existing card ID, or 0.
 * @return int|WP_Error
 */
function epc_kanban_save_card( $data, $card_id = 0 ) {
	$card_id = absint( $card_id );
	if ( $card_id && epc_card_post_type() !== get_post_type( $card_id ) ) {
		return new WP_Error( 'epc_card_missing', __( 'Kanban card not found.', 'erasmus-project-core' ) );
	}
	$title = isset( $data['title'] ) && is_scalar( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
	if ( '' === $title ) {
		return new WP_Error( 'epc_card_title', __( 'A card title is required.', 'erasmus-project-core' ) );
	}
	$type    = isset( $data['type'] ) && 'translation' === $data['type'] ? 'translation' : 'task';
	$content = isset( $data['content'] ) && is_scalar( $data['content'] ) ? sanitize_textarea_field( (string) $data['content'] ) : '';
	$status  = isset( $data['status'] ) && is_scalar( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : 'todo';
	$statuses = epc_kanban_statuses();
	if ( ! isset( $statuses[ $status ] ) ) {
		$status = 'todo';
	}

	$deliverable_id = 'task' === $type && isset( $data['deliverable_id'] ) ? absint( $data['deliverable_id'] ) : 0;
	if ( 'task' === $type && $deliverable_id ) {
		if ( 'epc_deliverable' !== get_post_type( $deliverable_id ) || epc_kanban_is_wp1( $deliverable_id ) ) {
			return new WP_Error( 'epc_card_deliverable', __( 'Choose a valid deliverable column (WP1 is excluded).', 'erasmus-project-core' ) );
		}
	}

	$due = isset( $data['due_date'] ) && is_scalar( $data['due_date'] ) ? sanitize_text_field( (string) $data['due_date'] ) : '';
	if ( ! epc_is_valid_date( $due ) ) {
		$due = '';
	}
	$start_date = epc_deliverable_start_date( $deliverable_id );
	$end_date   = epc_deliverable_end_date( $deliverable_id );
	if ( $deliverable_id ) {
		if ( '' === $due ) {
			$due = $end_date;
		}
		if ( '' !== $due && '' !== $start_date && $due < $start_date ) {
			$due = $start_date;
		}
		if ( '' !== $due && '' !== $end_date && $due > $end_date ) {
			$due = $end_date;
		}
	}

	$assignee = isset( $data['assignee_id'] ) ? absint( $data['assignee_id'] ) : 0;
	if ( $assignee && ! get_userdata( $assignee ) ) {
		$assignee = 0;
	}
	$partner = isset( $data['partner_id'] ) ? absint( $data['partner_id'] ) : 0;
	if ( $partner && 'partner' !== get_post_type( $partner ) ) {
		$partner = 0;
	}
	if ( ! $partner && $assignee ) {
		$partner = epc_user_partner_id( $assignee );
	}
	if ( $partner && ! $assignee ) {
		$assignee = epc_partner_account_user_id( $partner );
	}

	$source_id = isset( $data['translation_source'] ) ? absint( $data['translation_source'] ) : 0;
	$language  = isset( $data['translation_lang'] ) && is_scalar( $data['translation_lang'] ) ? sanitize_key( (string) $data['translation_lang'] ) : '';
	if ( 'translation' !== $type ) {
		$source_id = 0;
		$language  = '';
	} elseif ( $source_id ) {
		$source = get_post( $source_id );
		$langs  = epc_enabled_translation_languages();
		if ( ! $source || epc_card_post_type() === $source->post_type || ! isset( $langs[ $language ] ) ) {
			return new WP_Error( 'epc_card_translation', __( 'Choose a valid source content and target language for a translation card.', 'erasmus-project-core' ) );
		}
	} elseif ( '' !== $language ) {
		$language = '';
	}

	$checklist = epc_kanban_normalize_checklist( isset( $data['checklist'] ) ? $data['checklist'] : array() );
	$order     = isset( $data['order'] ) ? absint( $data['order'] ) : 0;
	if ( ! $card_id && ! $order ) {
		$max = 0;
		foreach ( epc_kanban_all_cards() as $existing ) {
			if ( (int) epc_card_meta( $existing->ID, 'deliverable', 0 ) === $deliverable_id && (string) epc_card_meta( $existing->ID, 'type', 'task' ) === $type ) {
				$max = max( $max, (int) get_post_meta( $existing->ID, '_epc_card_order', true ) );
			}
		}
		$order = $max + 1;
	}

	$postarr = array(
		'post_type'    => epc_card_post_type(),
		'post_status'  => 'publish',
		'post_title'   => $title,
		'post_content' => $content,
	);
	if ( $card_id ) {
		$postarr['ID'] = $card_id;
		$result        = wp_update_post( $postarr, true );
	} else {
		$postarr['post_author'] = get_current_user_id();
		$result                 = wp_insert_post( $postarr, true );
	}
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$card_id = absint( $result );

	update_post_meta( $card_id, '_epc_card_type', $type );
	update_post_meta( $card_id, '_epc_card_deliverable', $deliverable_id );
	update_post_meta( $card_id, '_epc_card_status', $status );
	update_post_meta( $card_id, '_epc_card_due', $due );
	update_post_meta( $card_id, '_epc_card_order', $order );
	update_post_meta( $card_id, '_epc_card_assignee', $assignee );
	update_post_meta( $card_id, '_epc_card_partner', $partner );
	update_post_meta( $card_id, '_epc_card_translation_source', $source_id );
	update_post_meta( $card_id, '_epc_card_translation_lang', $language );
	if ( $checklist ) {
		update_post_meta( $card_id, '_epc_card_checklist', $checklist );
	} else {
		delete_post_meta( $card_id, '_epc_card_checklist' );
	}
	if ( isset( $data['external_id'] ) && '' !== (string) $data['external_id'] ) {
		update_post_meta( $card_id, '_epc_card_external_id', sanitize_text_field( (string) $data['external_id'] ) );
	}
	return $card_id;
}

/** Deliverable edit screen: start/end dates and optional propagation to cards. */
function epc_add_deliverable_schedule_meta_box() {
	add_meta_box(
		'epc-deliverable-schedule',
		__( 'Kanban schedule', 'erasmus-project-core' ),
		'epc_render_deliverable_schedule_meta_box',
		'epc_deliverable',
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes', 'epc_add_deliverable_schedule_meta_box' );

function epc_render_deliverable_schedule_meta_box( $post ) {
	$start = epc_deliverable_start_date( $post->ID );
	$end   = epc_deliverable_end_date( $post->ID );
	wp_nonce_field( 'epc_deliverable_schedule', 'epc_deliverable_schedule_nonce' );
	echo '<p><label for="epc-start-date"><strong>' . esc_html__( 'Start date', 'erasmus-project-core' ) . '</strong></label><br>';
	echo '<input type="date" class="widefat" id="epc-start-date" name="epc_start_date" value="' . esc_attr( $start ) . '"></p>';
	echo '<p><label for="epc-end-date"><strong>' . esc_html__( 'End date', 'erasmus-project-core' ) . '</strong></label><br>';
	echo '<input type="date" class="widefat" id="epc-end-date" name="epc_end_date" value="' . esc_attr( $end ) . '"></p>';
	echo '<p><label><input type="checkbox" name="epc_propagate_end" value="1"> ' . esc_html__( 'Update the due date of every card in this deliverable to the new end date', 'erasmus-project-core' ) . '</label></p>';
	echo '<p class="description">' . esc_html__( 'New cards use the end date by default. A card due date stays inside this start–end period. The featured image is set in the standard Featured Image panel and becomes the column visual on the Kanban board.', 'erasmus-project-core' ) . '</p>';
}

function epc_save_deliverable_schedule( $post_id ) {
	if ( ! isset( $_POST['epc_deliverable_schedule_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['epc_deliverable_schedule_nonce'] ) ), 'epc_deliverable_schedule' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || 'epc_deliverable' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$start = isset( $_POST['epc_start_date'] ) && is_scalar( $_POST['epc_start_date'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['epc_start_date'] ) ) : '';
	$end   = isset( $_POST['epc_end_date'] ) && is_scalar( $_POST['epc_end_date'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['epc_end_date'] ) ) : '';
	$start = epc_is_valid_date( $start ) ? $start : '';
	$end   = epc_is_valid_date( $end ) ? $end : '';
	if ( '' !== $start && '' !== $end && $end < $start ) {
		$end = $start;
	}
	update_post_meta( $post_id, '_epc_start_date', $start );
	update_post_meta( $post_id, '_epc_end_date', $end );
	if ( '' !== $end && ! empty( $_POST['epc_propagate_end'] ) ) {
		$cards = get_posts(
			array(
				'post_type'        => epc_card_post_type(),
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
				'meta_key'         => '_epc_card_deliverable',
				'meta_value'       => absint( $post_id ),
			)
		);
		foreach ( $cards as $card_id ) {
			update_post_meta( $card_id, '_epc_card_due', $end );
		}
	}
}
add_action( 'save_post_epc_deliverable', 'epc_save_deliverable_schedule', 20 );

function epc_deliverable_admin_columns( $columns ) {
	$out = array();
	foreach ( $columns as $key => $label ) {
		$out[ $key ] = $label;
		if ( 'title' === $key ) {
			$out['epc_featured'] = __( 'Featured image', 'erasmus-project-core' );
			$out['epc_schedule'] = __( 'Start / end', 'erasmus-project-core' );
		}
	}
	return $out;
}
add_filter( 'manage_epc_deliverable_posts_columns', 'epc_deliverable_admin_columns' );

function epc_deliverable_admin_column_content( $column, $post_id ) {
	if ( 'epc_featured' === $column ) {
		if ( has_post_thumbnail( $post_id ) ) {
			echo get_the_post_thumbnail( $post_id, 'thumbnail', array( 'style' => 'width:64px;height:auto;border-radius:4px' ) );
		} else {
			echo '—';
		}
	} elseif ( 'epc_schedule' === $column ) {
		$start = epc_deliverable_start_date( $post_id );
		$end   = epc_deliverable_end_date( $post_id );
		echo esc_html( ( $start ? $start : '—' ) . ' → ' . ( $end ? $end : '—' ) );
	}
}
add_action( 'manage_epc_deliverable_posts_custom_column', 'epc_deliverable_admin_column_content', 10, 2 );

/** Generate one translation card per target language when English source content is published. */
function epc_kanban_create_translation_cards( $new_status, $old_status, $post ) {
	if ( 'publish' !== $new_status || 'publish' === $old_status || ! $post instanceof WP_Post ) {
		return;
	}
	if ( ! in_array( $post->post_type, array( 'post', 'page', 'epc_deliverable' ), true ) ) {
		return;
	}
	$source = epc_source_language();
	if ( function_exists( 'pll_get_post_language' ) ) {
		$post_language = pll_get_post_language( $post->ID, 'slug' );
		if ( $post_language && $post_language !== $source ) {
			return;
		}
	}
	$targets = epc_enabled_translation_languages();
	if ( empty( $targets ) ) {
		return;
	}
	$translations = function_exists( 'pll_get_post_translations' ) ? pll_get_post_translations( $post->ID ) : array();
	$due_days     = max( 1, (int) apply_filters( 'epc_translation_card_due_days', 14 ) );
	foreach ( $targets as $language => $label ) {
		if ( ! empty( $translations[ $language ] ) && 'publish' === get_post_status( $translations[ $language ] ) ) {
			continue;
		}
		if ( epc_find_translation_card( $post->ID, $language ) ) {
			continue;
		}
		$partner  = epc_partner_for_language( $language );
		$assignee = $partner ? epc_partner_account_user_id( $partner ) : 0;
		$due      = '';
		if ( 'epc_deliverable' === $post->post_type ) {
			$due = epc_deliverable_end_date( $post->ID );
		}
		if ( '' === $due ) {
			$due = gmdate( 'Y-m-d', strtotime( '+' . $due_days . ' days', current_time( 'timestamp' ) ) );
		}
		$status = ! empty( $translations[ $language ] ) ? 'review' : 'todo';
		$result = epc_kanban_save_card(
			array(
				'title'              => sprintf( 'Translate "%s" into %s', wp_strip_all_tags( $post->post_title ), strtoupper( $language ) ),
				'content'            => "Translation card generated automatically when the English source was published.\nSource content: " . get_permalink( $post ),
				'type'               => 'translation',
				'status'             => $status,
				'due_date'           => $due,
				'assignee_id'        => $assignee,
				'partner_id'         => $partner,
				'translation_source' => $post->ID,
				'translation_lang'   => $language,
				'checklist'          => array(
					array( 'id' => 'translate', 'text' => 'Translate the source content into ' . strtoupper( $language ), 'done' => false ),
					array( 'id' => 'review', 'text' => 'Review the translation with the partner', 'done' => false ),
					array( 'id' => 'publish', 'text' => 'Publish the translated version', 'done' => false ),
				),
			)
		);
		if ( is_wp_error( $result ) ) {
			error_log( 'epc translation card: ' . $result->get_error_message() );
		}
	}
}
add_action( 'transition_post_status', 'epc_kanban_create_translation_cards', 20, 3 );
