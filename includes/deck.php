<?php
/**
 * Nextcloud Deck JSON import/export for the project Kanban.
 *
 * Mapping: project -> board, deliverables (WP1 excluded) -> stacks, cards -> cards,
 * card status -> label, checklist items -> Deck checklist items.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_deck_status_labels() {
	return array(
		'todo'        => 'To do',
		'in_progress' => 'In progress',
		'review'      => 'Review',
		'done'        => 'Done',
	);
}

function epc_deck_status_from_label( $label ) {
	$key = strtolower( trim( preg_replace( '/[ _-]+/', ' ', (string) $label ) ) );
	if ( in_array( $key, array( 'done', 'complete', 'completed', 'finished' ), true ) ) {
		return 'done';
	}
	if ( in_array( $key, array( 'in progress', 'doing', 'progress', 'started' ), true ) ) {
		return 'in_progress';
	}
	if ( in_array( $key, array( 'review', 'to review', 'proofreading', 'translation review' ), true ) ) {
		return 'review';
	}
	return 'todo';
}

function epc_deck_user_map() {
	$map = get_option( 'epc_deck_user_map', array() );
	return is_array( $map ) ? $map : array();
}

function epc_deck_render_user_mapping() {
	if ( ! epc_user_can_manage_kanban() ) {
		return;
	}
	$map   = epc_deck_user_map();
	$users = get_users( array( 'orderby' => 'display_name', 'order' => 'ASC' ) );
	echo '<details class="epc-deck-mapping" style="margin:1rem 0;padding:.75rem;background:#fff;border:1px solid #dcdcde">';
	echo '<summary style="cursor:pointer;font-weight:600">' . esc_html__( 'Nextcloud Deck user IDs', 'erasmus-project-core' ) . '</summary>';
	echo '<p class="description">' . esc_html__( 'Optional. Enter the Nextcloud user ID for each WordPress account to fill assignedUsers on export and match assignments on import. WordPress emails and logins are also included in the export metadata.', 'erasmus-project-core' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="epc_kanban_save_deck_map">';
	wp_nonce_field( 'epc_kanban_deck_map', 'epc_deck_map_nonce' );
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'WordPress account', 'erasmus-project-core' ) . '</th><th>' . esc_html__( 'Email', 'erasmus-project-core' ) . '</th><th>' . esc_html__( 'Nextcloud user ID', 'erasmus-project-core' ) . '</th></tr></thead><tbody>';
	foreach ( $users as $user ) {
		$value = isset( $map[ $user->ID ] ) ? $map[ $user->ID ] : '';
		echo '<tr><td>' . esc_html( $user->display_name ) . '</td><td>' . esc_html( $user->user_email ) . '</td><td><input type="text" name="epc_deck_users[' . esc_attr( $user->ID ) . ']" value="' . esc_attr( $value ) . '"></td></tr>';
	}
	echo '</tbody></table>';
	submit_button( __( 'Save Nextcloud user mapping', 'erasmus-project-core' ), 'secondary', 'submit', false );
	echo '</form></details>';
}

function epc_deck_save_user_map() {
	if ( ! epc_user_can_manage_kanban() ) {
		wp_die( esc_html__( 'You are not allowed to manage the Kanban board.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'epc_kanban_deck_map', 'epc_deck_map_nonce' );
	$raw = isset( $_POST['epc_deck_users'] ) && is_array( $_POST['epc_deck_users'] ) ? wp_unslash( $_POST['epc_deck_users'] ) : array();
	$map = array();
	foreach ( $raw as $user_id => $nextcloud_id ) {
		$user_id = absint( $user_id );
		if ( $user_id && is_scalar( $nextcloud_id ) ) {
			$nextcloud_id = sanitize_text_field( (string) $nextcloud_id );
			if ( '' !== $nextcloud_id ) {
				$map[ $user_id ] = $nextcloud_id;
			}
		}
	}
	update_option( 'epc_deck_user_map', $map );
	wp_safe_redirect( add_query_arg( array( 'page' => 'epc-kanban', 'epc_notice' => 'deck_map' ), admin_url( 'admin.php' ) ) );
	exit;
}
add_action( 'admin_post_epc_kanban_save_deck_map', 'epc_deck_save_user_map' );

/** Build a Deck-compatible JSON payload from the current board. */
function epc_deck_export_payload() {
	$settings = epc_get_settings();
	$project  = trim( (string) $settings['project_name'] );
	if ( '' === $project ) {
		$project = get_bloginfo( 'name' );
	}
	$statuses    = epc_kanban_statuses();
	$label_names = epc_deck_status_labels();
	$labels      = array();
	$label_ids   = array();
	$index       = 0;
	foreach ( $statuses as $status => $label ) {
		++$index;
		$label_ids[ $status ] = $index;
		$labels[]             = array(
			'id'    => $index,
			'title' => $label_names[ $status ],
			'color' => 'review' === $status ? 'F2B84B' : ( 'done' === $status ? '2E7D32' : ( 'in_progress' === $status ? '174A7E' : '4A5568' ) ),
		);
	}

	$user_map = epc_deck_user_map();
	$users    = array();
	foreach ( get_users( array( 'orderby' => 'ID', 'order' => 'ASC' ) ) as $user ) {
		$partner_id = epc_user_partner_id( $user->ID );
		$users[]    = array(
			'wordpress_user' => (int) $user->ID,
			'login'          => $user->user_login,
			'display_name'   => $user->display_name,
			'email'          => $user->user_email,
			'nextcloud_user' => isset( $user_map[ $user->ID ] ) ? $user_map[ $user->ID ] : '',
			'partner_id'     => $partner_id,
			'partner_name'   => $partner_id ? get_the_title( $partner_id ) : '',
		);
	}

	$all_cards    = epc_kanban_all_cards();
	$stacks       = array();
	$cards        = array();
	$deliverables = epc_kanban_deliverables();
	$stack_seq    = 0;
	$card_seq     = 0;
	$deliverable_meta = array();

	$add_stack = function ( $title, $order, $type, $deliverable_id ) use ( &$stacks, &$stack_seq ) {
		++$stack_seq;
		$stack = array(
			'id'    => $stack_seq,
			'title' => $title,
			'order' => $order,
			'epc'   => array(
				'type'           => $type,
				'deliverable_id' => absint( $deliverable_id ),
			),
		);
		$stacks[] = $stack;
		return $stack_seq;
	};
	$add_card = function ( $card, $stack_id, $order ) use ( &$cards, &$card_seq, $label_ids, $user_map ) {
		++$card_seq;
		$status    = (string) epc_card_meta( $card->ID, 'status', 'todo' );
		$due       = (string) epc_card_meta( $card->ID, 'due', '' );
		$assignee  = absint( epc_card_meta( $card->ID, 'assignee', 0 ) );
		$partner   = absint( epc_card_meta( $card->ID, 'partner', 0 ) );
		$type      = (string) epc_card_meta( $card->ID, 'type', 'task' );
		$deliverable_id = absint( epc_card_meta( $card->ID, 'deliverable', 0 ) );
		$items      = epc_card_checklist( $card->ID );
		$deck_items = array();
		foreach ( $items as $item_index => $item ) {
			$deck_items[] = array(
				'title'     => $item['text'],
				'done'      => ! empty( $item['done'] ),
				'completed' => ! empty( $item['done'] ),
				'order'     => $item_index,
			);
		}
		$entry = array(
			'id'             => $card_seq,
			'stackId'        => $stack_id,
			'title'          => $card->post_title,
			'description'    => $card->post_content,
			'order'          => $order,
			'duedate'        => $due ? $due . ' 00:00:00' : null,
			'labels'         => isset( $label_ids[ $status ] ) ? array( $label_ids[ $status ] ) : array(),
			'assignedUsers'  => ( $assignee && ! empty( $user_map[ $assignee ] ) ) ? array( $user_map[ $assignee ] ) : array(),
			'checklists'     => $items ? array(
				array(
					'title' => 'Checklist',
					'items' => $deck_items,
				),
			) : array(),
			'epc'            => array(
				'card_id'            => (int) $card->ID,
				'type'               => $type,
				'deliverable_id'     => $deliverable_id,
				'status'             => $status,
				'due'                => $due,
				'assignee_id'        => $assignee,
				'partner_id'         => $partner,
				'translation_source' => absint( epc_card_meta( $card->ID, 'translation_source', 0 ) ),
				'translation_lang'   => (string) epc_card_meta( $card->ID, 'translation_lang', '' ),
				'external_id'        => (string) epc_card_meta( $card->ID, 'external_id', '' ),
			),
		);
		$cards[] = $entry;
	};

	$order = 0;
	foreach ( $deliverables as $deliverable ) {
		++$order;
		$stack_id = $add_stack( $deliverable->post_title, $order, 'deliverable', $deliverable->ID );
		$deliverable_meta[] = array(
			'id'         => $stack_id,
			'wp_id'      => (int) $deliverable->ID,
			'title'      => $deliverable->post_title,
			'start_date' => epc_deliverable_start_date( $deliverable->ID ),
			'end_date'   => epc_deliverable_end_date( $deliverable->ID ),
			'image'      => get_the_post_thumbnail_url( $deliverable->ID, 'medium' ) ? get_the_post_thumbnail_url( $deliverable->ID, 'medium' ) : '',
		);
		$card_order = 0;
		foreach ( $all_cards as $card ) {
			if ( 'translation' !== (string) epc_card_meta( $card->ID, 'type', 'task' ) && absint( epc_card_meta( $card->ID, 'deliverable', 0 ) ) === (int) $deliverable->ID ) {
				++$card_order;
				$add_card( $card, $stack_id, $card_order );
			}
		}
	}

	$has_translation = false;
	foreach ( $all_cards as $card ) {
		if ( 'translation' === (string) epc_card_meta( $card->ID, 'type', 'task' ) ) {
			$has_translation = true;
			break;
		}
	}
	if ( $has_translation ) {
		++$order;
		$trad_id    = $add_stack( 'Trad', $order, 'translation', 0 );
		$card_order = 0;
		foreach ( $all_cards as $card ) {
			if ( 'translation' === (string) epc_card_meta( $card->ID, 'type', 'task' ) ) {
				++$card_order;
				$add_card( $card, $trad_id, $card_order );
			}
		}
	}

	$board = array(
		'id'     => 0,
		'title'  => $project . ' — Kanban',
		'color'  => '#174A7E',
		'labels' => $labels,
		'stacks' => $stacks,
		'cards'  => $cards,
		'active' => true,
	);
	return array(
		'format'       => 'nextcloud-deck',
		'version'      => '1.0',
		'generated_at' => gmdate( 'c' ),
		'board'        => $board,
		'meta'         => array(
			'generator'    => 'erasmus-project-core',
			'plugin_version' => EPC_VERSION,
			'site_url'     => home_url( '/' ),
			'users'        => $users,
			'deliverables' => $deliverable_meta,
		),
	);
}

function epc_deck_export() {
	if ( ! epc_user_can_manage_kanban() ) {
		wp_die( esc_html__( 'You are not allowed to export the Kanban board.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'epc_kanban_export_deck' );
	$payload  = epc_deck_export_payload();
	$settings = epc_get_settings();
	$slug     = sanitize_title( $settings['acronym'] ? $settings['acronym'] : ( $settings['project_name'] ? $settings['project_name'] : 'erasmus-project' ) );
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $slug . '-nextcloud-deck.json"' );
	echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	exit;
}
add_action( 'admin_post_epc_kanban_export_deck', 'epc_deck_export' );

function epc_deck_normalize_title( $title ) {
	return strtolower( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $title ) ) ) );
}

function epc_deck_import() {
	if ( ! epc_user_can_manage_kanban() ) {
		wp_die( esc_html__( 'You are not allowed to import a Kanban board.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'epc_kanban_import_deck' );
	$redirect = add_query_arg( array( 'page' => 'epc-kanban' ), admin_url( 'admin.php' ) );
	if ( empty( $_FILES['deck_file']['tmp_name'] ) || empty( $_FILES['deck_file']['size'] ) || (int) $_FILES['deck_file']['size'] > 5 * 1024 * 1024 || ! is_uploaded_file( $_FILES['deck_file']['tmp_name'] ) ) {
		wp_safe_redirect( add_query_arg( 'epc_notice', 'import_error', $redirect ) );
		exit;
	}
	$raw  = file_get_contents( $_FILES['deck_file']['tmp_name'] );
	$data = json_decode( (string) $raw, true );
	if ( ! is_array( $data ) ) {
		wp_safe_redirect( add_query_arg( 'epc_notice', 'import_error', $redirect ) );
		exit;
	}
	$board = isset( $data['board'] ) && is_array( $data['board'] ) ? $data['board'] : $data;
	$meta  = isset( $data['meta'] ) && is_array( $data['meta'] ) ? $data['meta'] : array();
	$stacks = isset( $board['stacks'] ) && is_array( $board['stacks'] ) ? $board['stacks'] : array();
	$cards  = isset( $board['cards'] ) && is_array( $board['cards'] ) ? $board['cards'] : array();
	// Accept boards whose cards are nested inside each stack as well as flat card lists.
	if ( empty( $cards ) ) {
		foreach ( $stacks as $nested_stack ) {
			if ( is_array( $nested_stack ) && ! empty( $nested_stack['cards'] ) && is_array( $nested_stack['cards'] ) ) {
				foreach ( $nested_stack['cards'] as $nested_card ) {
					if ( is_array( $nested_card ) ) {
						if ( ! isset( $nested_card['stackId'] ) && ! isset( $nested_card['stack_id'] ) && isset( $nested_stack['id'] ) ) {
							$nested_card['stackId'] = $nested_stack['id'];
						}
						$cards[] = $nested_card;
					}
				}
			}
		}
	}

	$deliverables_by_title = array();
	foreach ( epc_kanban_deliverables() as $deliverable ) {
		$deliverables_by_title[ epc_deck_normalize_title( $deliverable->post_title ) ] = (int) $deliverable->ID;
	}
	$deliverables_by_stack = array();
	if ( isset( $meta['deliverables'] ) && is_array( $meta['deliverables'] ) ) {
		foreach ( $meta['deliverables'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['id'] ) || empty( $item['wp_id'] ) ) {
				continue;
			}
			$wp_id = absint( $item['wp_id'] );
			if ( 'epc_deliverable' === get_post_type( $wp_id ) && ! epc_kanban_is_wp1( $wp_id ) ) {
				$deliverables_by_stack[ (string) $item['id'] ] = $wp_id;
			}
		}
	}

	$labels_by_id = array();
	if ( isset( $board['labels'] ) && is_array( $board['labels'] ) ) {
		foreach ( $board['labels'] as $label ) {
			if ( is_array( $label ) && isset( $label['id'] ) ) {
				$labels_by_id[ (string) $label['id'] ] = isset( $label['title'] ) ? (string) $label['title'] : '';
			}
		}
	}

	$user_map = epc_deck_user_map();
	$nc_to_wp = array();
	if ( isset( $meta['users'] ) && is_array( $meta['users'] ) ) {
		foreach ( $meta['users'] as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['wordpress_user'] ) ) {
				continue;
			}
			$wp_id = absint( $entry['wordpress_user'] );
			if ( ! get_userdata( $wp_id ) ) {
				continue;
			}
			if ( ! empty( $entry['nextcloud_user'] ) ) {
				$nc_to_wp[ (string) $entry['nextcloud_user'] ] = $wp_id;
			}
			if ( ! empty( $entry['email'] ) ) {
				$nc_to_wp[ strtolower( (string) $entry['email'] ) ] = $wp_id;
			}
			if ( ! empty( $entry['login'] ) ) {
				$nc_to_wp[ strtolower( (string) $entry['login'] ) ] = $wp_id;
			}
		}
	}
	foreach ( $user_map as $wp_id => $nc_id ) {
		if ( get_userdata( absint( $wp_id ) ) && '' !== (string) $nc_id ) {
			$nc_to_wp[ (string) $nc_id ] = absint( $wp_id );
		}
	}

	$stacks_by_id = array();
	foreach ( $stacks as $stack ) {
		if ( is_array( $stack ) && isset( $stack['id'] ) ) {
			$stacks_by_id[ (string) $stack['id'] ] = $stack;
		}
	}

	$statuses      = epc_kanban_statuses();
	$imported      = 0;
	$updated       = 0;
	$skipped       = 0;
	$board_key     = isset( $board['title'] ) ? sanitize_title( (string) $board['title'] ) : 'board';

	foreach ( $stacks as $stack_order => $stack ) {
		if ( ! is_array( $stack ) ) {
			continue;
		}
		$stack_id   = isset( $stack['id'] ) ? (string) $stack['id'] : '';
		$stack_epc  = isset( $stack['epc'] ) && is_array( $stack['epc'] ) ? $stack['epc'] : array();
		$stack_name = isset( $stack['title'] ) ? (string) $stack['title'] : '';
		$is_trad    = ( isset( $stack_epc['type'] ) && 'translation' === $stack_epc['type'] )
			|| in_array( epc_deck_normalize_title( $stack_name ), array( 'trad', 'translations', 'traduction', 'traductions' ), true );
		$deliverable_id = 0;
		if ( ! $is_trad ) {
			if ( isset( $stack_epc['deliverable_id'] ) ) {
				$candidate = absint( $stack_epc['deliverable_id'] );
				if ( 'epc_deliverable' === get_post_type( $candidate ) && ! epc_kanban_is_wp1( $candidate ) ) {
					$deliverable_id = $candidate;
				}
			}
			if ( ! $deliverable_id && '' !== $stack_id && isset( $deliverables_by_stack[ $stack_id ] ) ) {
				$deliverable_id = absint( $deliverables_by_stack[ $stack_id ] );
			}
			if ( ! $deliverable_id ) {
				$normalized = epc_deck_normalize_title( $stack_name );
				if ( isset( $deliverables_by_title[ $normalized ] ) ) {
					$deliverable_id = absint( $deliverables_by_title[ $normalized ] );
				}
			}
			if ( ! $deliverable_id ) {
				++$skipped;
				continue;
			}
		}

		$stack_cards = array();
		foreach ( $cards as $card_index => $card ) {
			if ( ! is_array( $card ) ) {
				continue;
			}
			$card_stack = isset( $card['stackId'] ) ? (string) $card['stackId'] : ( isset( $card['stack_id'] ) ? (string) $card['stack_id'] : '' );
			if ( '' !== $card_stack && '' !== $stack_id && $card_stack === $stack_id ) {
				$stack_cards[] = array( $card_index, $card );
			} elseif ( '' === $card_stack && isset( $card['epc']['card_id'] ) && count( $stacks ) > 0 && isset( $card['epc']['deliverable_id'] ) ) {
				$epc_deliverable = absint( $card['epc']['deliverable_id'] );
				if ( $is_trad && 'translation' === ( isset( $card['epc']['type'] ) ? $card['epc']['type'] : '' ) ) {
					$stack_cards[] = array( $card_index, $card );
				} elseif ( ! $is_trad && $epc_deliverable === $deliverable_id ) {
					$stack_cards[] = array( $card_index, $card );
				}
			} elseif ( isset( $card['epc']['card_id'] ) && ! isset( $card['stackId'] ) && ! isset( $card['stack_id'] ) ) {
				$wp_card_id = absint( $card['epc']['card_id'] );
				if ( $wp_card_id && epc_card_post_type() === get_post_type( $wp_card_id ) ) {
					$card_deliverable = absint( epc_card_meta( $wp_card_id, 'deliverable', 0 ) );
					$card_type        = (string) epc_card_meta( $wp_card_id, 'type', 'task' );
					if ( $is_trad && 'translation' === $card_type ) {
						$stack_cards[] = array( $card_index, $card );
					} elseif ( ! $is_trad && 'translation' !== $card_type && $card_deliverable === $deliverable_id ) {
						$stack_cards[] = array( $card_index, $card );
					}
				}
			}
		}
		// Fallback for a flat export sharing the same board without stackId fields: our export stores
		// the deliverable id on each card and the stack id on each stack; classify every card here.
		if ( empty( $stack_cards ) && '' !== $stack_id ) {
			foreach ( $cards as $card_index => $card ) {
				if ( ! is_array( $card ) || isset( $card['stackId'] ) || isset( $card['stack_id'] ) ) {
					continue;
				}
				$epc = isset( $card['epc'] ) && is_array( $card['epc'] ) ? $card['epc'] : array();
				$type = isset( $epc['type'] ) ? (string) $epc['type'] : '';
				if ( $is_trad && 'translation' === $type ) {
					$stack_cards[] = array( $card_index, $card );
				} elseif ( ! $is_trad && 'translation' !== $type && isset( $epc['deliverable_id'] ) && absint( $epc['deliverable_id'] ) === $deliverable_id ) {
					$stack_cards[] = array( $card_index, $card );
				}
			}
		}

		foreach ( $stack_cards as $position => $pair ) {
			list( $card_index, $card ) = $pair;
			$epc = isset( $card['epc'] ) && is_array( $card['epc'] ) ? $card['epc'] : array();
			$type = ( $is_trad || ( isset( $epc['type'] ) && 'translation' === $epc['type'] ) ) ? 'translation' : 'task';
			$status = isset( $epc['status'] ) && is_scalar( $epc['status'] ) ? sanitize_key( (string) $epc['status'] ) : '';
			if ( ! isset( $statuses[ $status ] ) ) {
				$status = 'todo';
				if ( ! empty( $card['labels'] ) && is_array( $card['labels'] ) ) {
					foreach ( $card['labels'] as $label_id ) {
						$key = (string) $label_id;
						if ( isset( $labels_by_id[ $key ] ) ) {
							$status = epc_deck_status_from_label( $labels_by_id[ $key ] );
							break;
						}
					}
				}
			}
			$due = isset( $epc['due'] ) && is_scalar( $epc['due'] ) ? sanitize_text_field( (string) $epc['due'] ) : '';
			if ( ! epc_is_valid_date( $due ) && ! empty( $card['duedate'] ) && is_string( $card['duedate'] ) ) {
				$due = substr( $card['duedate'], 0, 10 );
			}
			$due = epc_is_valid_date( $due ) ? $due : '';
			$assignee = isset( $epc['assignee_id'] ) ? absint( $epc['assignee_id'] ) : 0;
			if ( ! $assignee && ! empty( $card['assignedUsers'] ) && is_array( $card['assignedUsers'] ) ) {
				foreach ( $card['assignedUsers'] as $assigned ) {
					if ( is_scalar( $assigned ) && isset( $nc_to_wp[ (string) $assigned ] ) ) {
						$assignee = absint( $nc_to_wp[ (string) $assigned ] );
						break;
					}
				}
			}
			if ( $assignee && ! get_userdata( $assignee ) ) {
				$assignee = 0;
			}
			$partner = isset( $epc['partner_id'] ) ? absint( $epc['partner_id'] ) : 0;
			if ( $partner && 'partner' !== get_post_type( $partner ) ) {
				$partner = 0;
			}
			if ( ! $partner && $assignee ) {
				$partner = epc_user_partner_id( $assignee );
			}
			$checklist = array();
			if ( ! empty( $card['checklists'] ) && is_array( $card['checklists'] ) ) {
				foreach ( $card['checklists'] as $checklist_group ) {
					if ( ! is_array( $checklist_group ) || empty( $checklist_group['items'] ) || ! is_array( $checklist_group['items'] ) ) {
						continue;
					}
					foreach ( $checklist_group['items'] as $check_item ) {
						if ( ! is_array( $check_item ) ) {
							continue;
						}
						$text = isset( $check_item['title'] ) ? $check_item['title'] : ( isset( $check_item['text'] ) ? $check_item['text'] : '' );
						if ( ! is_scalar( $text ) || '' === trim( (string) $text ) ) {
							continue;
						}
						$checklist[] = array(
							'text' => (string) $text,
							'done' => ! empty( $check_item['done'] ) || ! empty( $check_item['completed'] ),
						);
					}
				}
			}
			$title = isset( $card['title'] ) && is_scalar( $card['title'] ) ? sanitize_text_field( (string) $card['title'] ) : '';
			if ( '' === $title ) {
				++$skipped;
				continue;
			}
			$external_id = isset( $epc['external_id'] ) && is_scalar( $epc['external_id'] ) ? sanitize_text_field( (string) $epc['external_id'] ) : '';
			if ( '' === $external_id && ! empty( $card['id'] ) ) {
				$board_id = isset( $board['id'] ) ? (string) $board['id'] : $board_key;
				$external_id = 'deck-' . md5( $board_id . '|' . $stack_id . '|' . (string) $card['id'] );
			}
			if ( '' === $external_id ) {
				$external_id = 'deck-' . md5( $board_key . '|' . $stack_name . '|' . $title . '|' . (string) $position );
			}
			$existing_id = epc_find_card_by_external_id( $external_id );
			if ( ! $existing_id && ! empty( $epc['card_id'] ) ) {
				$candidate = absint( $epc['card_id'] );
				if ( $candidate && epc_card_post_type() === get_post_type( $candidate ) ) {
					$existing_id = $candidate;
				}
			}
			$payload = array(
				'title'              => $title,
				'content'            => isset( $card['description'] ) && is_scalar( $card['description'] ) ? (string) $card['description'] : '',
				'type'               => $type,
				'deliverable_id'     => 'task' === $type ? $deliverable_id : 0,
				'status'             => $status,
				'due_date'           => $due,
				'assignee_id'        => $assignee,
				'partner_id'         => $partner,
				'order'              => $position + 1,
				'translation_source' => isset( $epc['translation_source'] ) ? absint( $epc['translation_source'] ) : 0,
				'translation_lang'   => isset( $epc['translation_lang'] ) && is_scalar( $epc['translation_lang'] ) ? sanitize_key( (string) $epc['translation_lang'] ) : '',
				'checklist'          => $checklist,
				'external_id'        => $external_id,
			);
			$result = epc_kanban_save_card( $payload, $existing_id );
			if ( is_wp_error( $result ) ) {
				++$skipped;
			} elseif ( $existing_id ) {
				++$updated;
			} else {
				++$imported;
			}
		}
	}

	wp_safe_redirect(
		add_query_arg(
			array(
				'epc_notice'   => 'imported',
				'epc_imported' => $imported,
				'epc_updated'  => $updated,
				'epc_skipped'  => $skipped,
			),
			$redirect
		)
	);
	exit;
}
add_action( 'admin_post_epc_kanban_import_deck', 'epc_deck_import' );
