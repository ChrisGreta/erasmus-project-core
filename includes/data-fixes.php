<?php
/**
 * One-shot data repairs for existing project sites.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tell whether a partner title refers to CIRE, whatever its language.
 *
 * @param string $title Partner title.
 * @return bool
 */
function epc_data_fix_is_cire_title( $title ) {
	$normalized = function_exists( 'remove_accents' ) ? remove_accents( (string) $title ) : (string) $title;
	$normalized = strtolower( $normalized );
	$normalized = preg_replace( '/[^a-z0-9]+/', ' ', $normalized );
	if ( false !== strpos( ' ' . $normalized . ' ', ' cire ' ) ) {
		return true;
	}
	$has_initiatives = ( false !== strpos( $normalized, 'iniciatives' ) || false !== strpos( $normalized, 'initiatives' ) );
	$has_reinsertion = ( false !== strpos( $normalized, 'reinsercio' ) || false !== strpos( $normalized, 'reinsertion' ) );
	return $has_initiatives && $has_reinsertion;
}

/**
 * Merge one duplicate partner into the canonical CIRE record.
 *
 * Copies missing fields, moves references used by the Kanban and the user
 * profiles, then permanently deletes the duplicate.
 *
 * @param int $canonical_id Canonical partner ID.
 * @param int $duplicate_id Duplicate partner ID.
 * @return void
 */
function epc_data_fix_merge_partner( $canonical_id, $duplicate_id ) {
	$canonical_id = absint( $canonical_id );
	$duplicate_id = absint( $duplicate_id );
	if ( ! $canonical_id || ! $duplicate_id || $canonical_id === $duplicate_id ) {
		return;
	}
	$canonical = get_post( $canonical_id );
	$duplicate = get_post( $duplicate_id );
	if ( ! $canonical || ! $duplicate || 'partner' !== $duplicate->post_type || 'partner' !== $canonical->post_type ) {
		return;
	}

	$postarr = array( 'ID' => $canonical_id );
	if ( '' === trim( (string) $canonical->post_excerpt ) && '' !== trim( (string) $duplicate->post_excerpt ) ) {
		$postarr['post_excerpt'] = $duplicate->post_excerpt;
	}
	if ( '' === trim( wp_strip_all_tags( (string) $canonical->post_content ) ) && '' !== trim( wp_strip_all_tags( (string) $duplicate->post_content ) ) ) {
		$postarr['post_content'] = $duplicate->post_content;
	}
	if ( count( $postarr ) > 1 ) {
		wp_update_post( $postarr, true );
	}

	if ( ! has_post_thumbnail( $canonical_id ) ) {
		$thumbnail_id = get_post_thumbnail_id( $duplicate_id );
		if ( $thumbnail_id ) {
			set_post_thumbnail( $canonical_id, $thumbnail_id );
		}
	}

	$all_meta = get_post_meta( $duplicate_id );
	if ( is_array( $all_meta ) ) {
		$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date' );
		foreach ( $all_meta as $meta_key => $values ) {
			if ( in_array( $meta_key, $skip, true ) ) {
				continue;
			}
			$existing = get_post_meta( $canonical_id, $meta_key, true );
			$is_empty = ( '' === $existing || null === $existing || array() === $existing );
			if ( ! $is_empty && ! is_array( $existing ) && '0' === (string) $existing ) {
				$is_empty = true;
			}
			if ( ! $is_empty ) {
				continue;
			}
			$value = is_array( $values ) && isset( $values[0] ) ? maybe_unserialize( $values[0] ) : null;
			if ( '' === $value || null === $value || array() === $value ) {
				continue;
			}
			if ( ! is_array( $value ) && '0' === (string) $value ) {
				continue;
			}
			update_post_meta( $canonical_id, $meta_key, $value );
		}
	}

	$account_user = function_exists( 'epc_partner_account_user_id' ) ? epc_partner_account_user_id( $duplicate_id ) : absint( get_post_meta( $duplicate_id, '_epc_account_user', true ) );
	if ( $account_user && function_exists( 'epc_partner_account_user_id' ) && ! epc_partner_account_user_id( $canonical_id ) ) {
		update_post_meta( $canonical_id, '_epc_account_user', $account_user );
		if ( function_exists( 'epc_set_partner_account_user' ) ) {
			epc_set_partner_account_user( $canonical_id, $account_user );
		}
		if ( function_exists( 'epc_user_partner_meta_key' ) ) {
			update_user_meta( $account_user, epc_user_partner_meta_key(), $canonical_id );
		}
	}

	global $wpdb;
	// Kanban cards assigned to the duplicate partner.
	$wpdb->update(
		$wpdb->postmeta,
		array( 'meta_value' => (string) $canonical_id ),
		array(
			'meta_key'   => '_epc_card_partner',
			'meta_value' => (string) $duplicate_id,
		)
	);
	// WordPress accounts attached to the duplicate partner.
	$user_meta_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT umeta_id FROM {$wpdb->usermeta} WHERE meta_key LIKE %s AND meta_value = %s",
			$wpdb->esc_like( 'epc_partner_id_' ) . '%',
			(string) $duplicate_id
		)
	);
	foreach ( $user_meta_ids as $user_meta_id ) {
		$wpdb->update(
			$wpdb->usermeta,
			array( 'meta_value' => (string) $canonical_id ),
			array( 'umeta_id' => absint( $user_meta_id ) )
		);
	}

	wp_delete_post( $duplicate_id, true );
}

/**
 * Merge the duplicated CIRE records and record Barcelona as its city.
 *
 * Runs once on the WE-NET site, then stores an option so it never runs again.
 *
 * @return void
 */
function epc_data_fix_cire_duplicate() {
	$done = (string) get_option( 'epc_data_fix_cire_duplicate', '' );
	if ( '1' === $done ) {
		return;
	}

	$canonical = 0;
	$imported  = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => 'any',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'meta_key'         => '_epc_import_key',
			'meta_value'       => 'p4-cire',
			'suppress_filters' => true,
		)
	);
	if ( $imported ) {
		$canonical = absint( $imported[0] );
	}

	$ids = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => 'any',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);
	if ( ! $canonical ) {
		foreach ( $ids as $partner_id ) {
			if ( epc_data_fix_is_cire_title( get_the_title( $partner_id ) ) ) {
				$canonical = absint( $partner_id );
				break;
			}
		}
	}
	if ( ! $canonical ) {
		update_option( 'epc_data_fix_cire_duplicate', '1' );
		return;
	}

	foreach ( $ids as $partner_id ) {
		$partner_id = absint( $partner_id );
		if ( $partner_id === $canonical ) {
			continue;
		}
		if ( epc_data_fix_is_cire_title( get_the_title( $partner_id ) ) ) {
			epc_data_fix_merge_partner( $canonical, $partner_id );
		}
	}

	$location = 'Barcelona, Spain';
	update_post_meta( $canonical, 'location', $location );
	update_post_meta( $canonical, '_epc_location', $location );
	if ( function_exists( 'update_field' ) ) {
		update_field( 'location', $location, $canonical );
	}
	$country = trim( (string) get_post_meta( $canonical, 'country', true ) );
	$normalized_country = strtolower( remove_accents( $country ) );
	if ( '' === $country || in_array( $normalized_country, array( 'espagne', 'espana', 'spain' ), true ) ) {
		update_post_meta( $canonical, 'country', 'Spain' );
		update_post_meta( $canonical, '_epc_country', 'Spain' );
		if ( function_exists( 'update_field' ) ) {
			update_field( 'country', 'Spain', $canonical );
		}
	}
	update_post_meta( $canonical, 'flag_code', 'es' );

	update_option( 'epc_data_fix_cire_duplicate', '1' );
}
add_action( 'init', 'epc_data_fix_cire_duplicate', 40 );
