<?php
/**
 * Partner records linked to WordPress accounts and their languages.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Canonical partner languages meta key. */
function epc_partner_languages_meta_key() {
	return '_epc_partner_languages';
}

/** Partner ID linked to a user on a given site. */
function epc_user_partner_meta_key( $blog_id = 0 ) {
	$blog_id = $blog_id ? absint( $blog_id ) : get_current_blog_id();
	return 'epc_partner_id_' . $blog_id;
}

/** @return array<int,string> */
function epc_get_partner_languages( $partner_id ) {
	$languages = get_post_meta( absint( $partner_id ), epc_partner_languages_meta_key(), true );
	return epc_sanitize_language_list( is_array( $languages ) ? $languages : array() );
}

/** @return array<int,string> */
function epc_get_user_translation_languages( $user_id = 0 ) {
	return epc_translator_languages( $user_id );
}

/** @return array<int,string> */
function epc_get_user_partner_languages( $user_id = 0 ) {
	return epc_get_partner_languages( epc_user_partner_id( $user_id ) );
}

/** Partner linked to a WordPress user on the current site. */
function epc_user_partner_id( $user_id = 0, $blog_id = 0 ) {
	$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
	$blog_id = $blog_id ? absint( $blog_id ) : get_current_blog_id();
	if ( ! $user_id ) {
		return 0;
	}
	$partner_id = absint( get_user_meta( $user_id, epc_user_partner_meta_key( $blog_id ), true ) );
	if ( $partner_id && 'partner' === get_post_type( $partner_id ) ) {
		return $partner_id;
	}
	return 0;
}

/** WordPress account attached to a partner record. */
function epc_partner_account_user_id( $partner_id ) {
	$partner_id = absint( $partner_id );
	if ( ! $partner_id ) {
		return 0;
	}
	$user_id = absint( get_post_meta( $partner_id, '_epc_account_user', true ) );
	if ( $user_id && get_userdata( $user_id ) ) {
		return $user_id;
	}
	$value = '';
	if ( function_exists( 'get_field' ) ) {
		$value = get_field( 'account', $partner_id, false );
	}
	if ( empty( $value ) ) {
		$value = get_post_meta( $partner_id, 'account', true );
	}
	if ( is_object( $value ) && isset( $value->ID ) ) {
		$value = $value->ID;
	}
	if ( is_array( $value ) ) {
		if ( isset( $value['ID'] ) ) {
			$value = $value['ID'];
		} elseif ( isset( $value[0] ) && is_scalar( $value[0] ) ) {
			$value = $value[0];
		} else {
			$value = 0;
		}
	}
	$user_id = absint( $value );
	return $user_id && get_userdata( $user_id ) ? $user_id : 0;
}

/** Attach a WordPress account to a partner record, or detach with 0. */
function epc_set_partner_account_user( $partner_id, $user_id ) {
	$partner_id = absint( $partner_id );
	$user_id    = absint( $user_id );
	if ( ! $partner_id || 'partner' !== get_post_type( $partner_id ) ) {
		return;
	}
	update_post_meta( $partner_id, '_epc_account_user', $user_id );
	if ( function_exists( 'update_field' ) ) {
		update_field( 'field_65e718f4f42e6', $user_id, $partner_id );
	} else {
		update_post_meta( $partner_id, 'account', $user_id );
	}
}

/** First partner carrying a language (used to pre-assign translation cards). */
function epc_partner_for_language( $language ) {
	$language = sanitize_key( (string) $language );
	if ( '' === $language ) {
		return 0;
	}
	$partners = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);
	foreach ( $partners as $partner_id ) {
		if ( in_array( $language, epc_get_partner_languages( $partner_id ), true ) ) {
			return absint( $partner_id );
		}
	}
	return 0;
}

/** Partner languages meta box. */
function epc_add_partner_languages_meta_box() {
	add_meta_box(
		'epc-partner-languages',
		__( 'Partner languages', 'erasmus-project-core' ),
		'epc_render_partner_languages_meta_box',
		'partner',
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes', 'epc_add_partner_languages_meta_box' );

function epc_render_partner_languages_meta_box( $post ) {
	$choices = epc_language_choices();
	$current = epc_get_partner_languages( $post->ID );
	wp_nonce_field( 'epc_partner_languages', 'epc_partner_languages_nonce' );
	echo '<p>' . esc_html__( 'Languages the partner organisation works in. These describe the partner and are shown on the partner profile and cards. Translation rights stay attached to the WordPress account.', 'erasmus-project-core' ) . '</p>';
	if ( empty( $choices ) ) {
		echo '<p>' . esc_html__( 'Configure the Polylang languages of this project site first.', 'erasmus-project-core' ) . '</p>';
		return;
	}
	echo '<input type="hidden" name="epc_partner_languages[]" value="">';
	foreach ( $choices as $slug => $label ) {
		echo '<label style="display:block;margin:.25rem 0"><input type="checkbox" name="epc_partner_languages[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, $current, true ), true, false ) . '> ' . esc_html( $label ) . ' <code>' . esc_html( $slug ) . '</code></label>';
	}
}

function epc_save_partner_languages_meta_box( $post_id ) {
	if ( ! isset( $_POST['epc_partner_languages_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['epc_partner_languages_nonce'] ) ), 'epc_partner_languages' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || 'partner' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$raw     = isset( $_POST['epc_partner_languages'] ) && is_array( $_POST['epc_partner_languages'] ) ? wp_unslash( $_POST['epc_partner_languages'] ) : array();
	$choices = epc_language_choices();
	$clean   = epc_sanitize_language_list( $raw, $choices );
	update_post_meta( $post_id, epc_partner_languages_meta_key(), $clean );
}
add_action( 'save_post_partner', 'epc_save_partner_languages_meta_box', 20 );

/** Keep the reverse link between partner account and user meta in sync. */
function epc_sync_partner_account_reverse( $partner_id ) {
	$partner_id = absint( $partner_id );
	if ( ! $partner_id || 'partner' !== get_post_type( $partner_id ) ) {
		return;
	}
	$user_id = epc_partner_account_user_id( $partner_id );
	$old     = absint( get_post_meta( $partner_id, '_epc_last_account_user', true ) );
	$key     = epc_user_partner_meta_key();
	if ( $old && $old !== $user_id && absint( get_user_meta( $old, $key, true ) ) === $partner_id ) {
		delete_user_meta( $old, $key );
	}
	update_post_meta( $partner_id, '_epc_last_account_user', $user_id );
	if ( $user_id ) {
		update_user_meta( $user_id, $key, $partner_id );
	}
}
add_action( 'save_post_partner', 'epc_sync_partner_account_reverse', 30 );
add_action( 'acf/save_post', 'epc_sync_partner_account_reverse', 20 );

/** User profile: partner and languages. */
function epc_render_user_partner_section( $user ) {
	$partner_id = epc_user_partner_id( $user->ID );
	$partners   = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'   => -1,
			'orderby'          => 'title',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	$partner_languages = epc_get_partner_languages( $partner_id );
	$assigned          = epc_get_user_translation_languages( $user->ID );
	$targets           = epc_enabled_translation_languages();
	$can_edit          = current_user_can( 'edit_users' );
	echo '<h2>' . esc_html__( 'Erasmus Project', 'erasmus-project-core' ) . '</h2>';
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row"><label for="epc-partner-id">' . esc_html__( 'Partner', 'erasmus-project-core' ) . '</label></th><td>';
	if ( $can_edit ) {
		wp_nonce_field( 'epc_user_partner_fields', 'epc_user_partner_nonce' );
		echo '<select id="epc-partner-id" name="epc_partner_id"><option value="0">' . esc_html__( 'No partner attached', 'erasmus-project-core' ) . '</option>';
		foreach ( $partners as $partner ) {
			echo '<option value="' . esc_attr( $partner->ID ) . '"' . selected( $partner_id, $partner->ID, false ) . '>' . esc_html( $partner->post_title ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Partner record of the current project site linked to this WordPress account.', 'erasmus-project-core' ) . '</p>';
	} else {
		echo '<strong>' . esc_html( $partner_id ? get_the_title( $partner_id ) : __( 'No partner attached', 'erasmus-project-core' ) ) . '</strong>';
	}
	echo '</td></tr>';

	echo '<tr><th scope="row">' . esc_html__( 'Partner languages', 'erasmus-project-core' ) . '</th><td>';
	if ( $partner_languages ) {
		foreach ( $partner_languages as $language ) {
			echo '<span class="epc-badge" style="display:inline-block;padding:.15rem .5rem;margin:.1rem;border-radius:999px;background:#e8f0f8">' . esc_html( epc_language_label( $language ) ) . '</span>';
		}
	} else {
		echo '<em>' . esc_html__( 'No language recorded on the partner record.', 'erasmus-project-core' ) . '</em>';
	}
	echo '</td></tr>';

	echo '<tr><th scope="row">' . esc_html__( 'Translation languages allowed on this site', 'erasmus-project-core' ) . '</th><td>';
	if ( $can_edit ) {
		if ( empty( $targets ) ) {
			echo '<em>' . esc_html__( 'No target language is configured on this project site.', 'erasmus-project-core' ) . '</em>';
		} else {
			echo '<input type="hidden" name="epc_translation_languages[]" value="">';
			foreach ( $targets as $slug => $label ) {
				echo '<label style="display:block;margin:.25rem 0"><input type="checkbox" name="epc_translation_languages[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, $assigned, true ), true, false ) . '> ' . esc_html( $label ) . ' <code>' . esc_html( $slug ) . '</code></label>';
			}
			echo '<p class="description">' . esc_html__( 'These permissions are tied to the WordPress account. Partner languages describe the organisation and may be broader.', 'erasmus-project-core' ) . '</p>';
		}
	} elseif ( $assigned ) {
		foreach ( $assigned as $language ) {
			echo '<span class="epc-badge" style="display:inline-block;padding:.15rem .5rem;margin:.1rem;border-radius:999px;background:#e8f0f8">' . esc_html( epc_language_label( $language ) ) . '</span>';
		}
	} else {
		echo '<em>' . esc_html__( 'No translation language assigned.', 'erasmus-project-core' ) . '</em>';
	}
	echo '</td></tr></tbody></table>';
}
add_action( 'show_user_profile', 'epc_render_user_partner_section' );
add_action( 'edit_user_profile', 'epc_render_user_partner_section' );

function epc_save_user_partner_fields( $user_id ) {
	if ( ! isset( $_POST['epc_user_partner_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['epc_user_partner_nonce'] ) ), 'epc_user_partner_fields' ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_users' ) ) {
		return;
	}
	$user_id = absint( $user_id );
	$old     = epc_user_partner_id( $user_id );
	$new     = isset( $_POST['epc_partner_id'] ) ? absint( $_POST['epc_partner_id'] ) : 0;
	if ( $new && 'partner' !== get_post_type( $new ) ) {
		$new = 0;
	}
	if ( $old && $old !== $new && epc_partner_account_user_id( $old ) === $user_id ) {
		epc_set_partner_account_user( $old, 0 );
	}
	update_user_meta( $user_id, epc_user_partner_meta_key(), $new );
	if ( $new ) {
		epc_set_partner_account_user( $new, $user_id );
		update_post_meta( $new, '_epc_last_account_user', $user_id );
	}

	$targets  = epc_enabled_translation_languages();
	$raw      = isset( $_POST['epc_translation_languages'] ) && is_array( $_POST['epc_translation_languages'] ) ? wp_unslash( $_POST['epc_translation_languages'] ) : array();
	$languages = epc_sanitize_language_list( $raw, $targets );
	if ( empty( $languages ) && $new ) {
		$source = epc_source_language();
		foreach ( epc_get_partner_languages( $new ) as $language ) {
			if ( $language !== $source && isset( $targets[ $language ] ) ) {
				$languages[] = $language;
			}
		}
		$languages = array_values( array_unique( $languages ) );
	}
	update_user_meta( $user_id, epc_translator_languages_meta_key(), $languages );
	if ( $languages ) {
		update_user_meta( $user_id, epc_translator_language_meta_key(), reset( $languages ) );
	} else {
		delete_user_meta( $user_id, epc_translator_language_meta_key() );
	}
}
add_action( 'personal_options_update', 'epc_save_user_partner_fields' );
add_action( 'edit_user_profile_update', 'epc_save_user_partner_fields' );
