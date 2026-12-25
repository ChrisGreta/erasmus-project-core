<?php
/**
 * Language-scoped partner translation accounts.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_translatable_content_types() {
	return array( 'post', 'page', 'epc_project', 'partner', 'epc_deliverable' );
}

function epc_translator_language_meta_key( $blog_id = 0 ) {
	$blog_id = $blog_id ? absint( $blog_id ) : get_current_blog_id();
	return 'epc_translator_language_' . $blog_id;
}

function epc_translator_languages_meta_key( $blog_id = 0 ) {
	$blog_id = $blog_id ? absint( $blog_id ) : get_current_blog_id();
	return 'epc_translator_languages_' . $blog_id;
}

function epc_is_translator( $user_id = 0 ) {
	$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
	$user    = get_userdata( $user_id );
	if ( ! $user ) {
		return false;
	}
	if ( in_array( 'epc_translator', (array) $user->roles, true ) ) {
		return true;
	}
	return ! empty( epc_translator_languages( $user_id ) );
}

function epc_translator_languages( $user_id = 0 ) {
	$user_id   = $user_id ? absint( $user_id ) : get_current_user_id();
	$languages = get_user_meta( $user_id, epc_translator_languages_meta_key(), true );
	$clean     = epc_sanitize_language_list( is_array( $languages ) ? $languages : array() );
	if ( empty( $clean ) ) {
		$legacy = get_user_meta( $user_id, epc_translator_language_meta_key(), true );
		if ( is_string( $legacy ) && '' !== $legacy ) {
			$clean = epc_sanitize_language_list( array( $legacy ) );
		}
	}
	return $clean;
}

/** Legacy single-language accessor: returns the first allowed language. */
function epc_translator_language( $user_id = 0 ) {
	$languages = epc_translator_languages( $user_id );
	return $languages ? $languages[0] : '';
}

function epc_ensure_translator_role() {
	$capabilities = array(
		'read'                => true,
		'upload_files'        => true,
		'edit_posts'          => true,
		'edit_others_posts'   => true,
		'edit_published_posts'=> true,
		'publish_posts'       => true,
		'edit_pages'           => true,
		'edit_others_pages'    => true,
		'edit_published_pages' => true,
		'publish_pages'        => true,
		'epc_translate_content'=> true,
	);

	if ( ! get_role( 'epc_translator' ) ) {
		add_role( 'epc_translator', __( 'Project translator', 'erasmus-project-core' ), $capabilities );
	}

	$role = get_role( 'epc_translator' );
	if ( $role ) {
		foreach ( $capabilities as $capability => $grant ) {
			$role->add_cap( $capability, $grant );
		}
	}
}

function epc_translator_map_meta_cap( $caps, $cap, $user_id, $args ) {
	if ( ! epc_is_translator( $user_id ) || ! in_array( $cap, array( 'edit_post', 'edit_page', 'publish_post', 'publish_page' ), true ) || empty( $args[0] ) ) {
		return $caps;
	}

	$post_id   = absint( $args[0] );
	$post_type = get_post_type( $post_id );
	if ( ! in_array( $post_type, epc_translatable_content_types(), true ) ) {
		return array( 'do_not_allow' );
	}

	$languages = epc_translator_languages( $user_id );
	$enabled   = get_option( 'epc_project_languages', array() );
	if (
		empty( $languages )
		|| ! is_array( $enabled )
		|| empty( array_intersect( $languages, $enabled ) )
		|| ! function_exists( 'pll_get_post_language' )
		|| ! in_array( pll_get_post_language( $post_id, 'slug' ), $languages, true )
	) {
		return array( 'do_not_allow' );
	}

	return $caps;
}
add_filter( 'map_meta_cap', 'epc_translator_map_meta_cap', 10, 4 );

function epc_filter_translator_admin_posts( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || ! epc_is_translator() || ! function_exists( 'pll_get_post_language' ) ) {
		return;
	}

	$post_type = $query->get( 'post_type' );
	if ( empty( $post_type ) ) {
		$post_type = 'post';
	}
	$post_types = is_array( $post_type ) ? $post_type : array( $post_type );
	if ( array_intersect( $post_types, epc_translatable_content_types() ) ) {
		$languages = epc_translator_languages();
		if ( 1 === count( $languages ) ) {
			$query->set( 'lang', $languages[0] );
		}
	}
}
add_action( 'pre_get_posts', 'epc_filter_translator_admin_posts', 20 );

function epc_filter_translator_rest_posts( $args, $request ) {
	if ( epc_is_translator() ) {
		$languages = epc_translator_languages();
		if ( 1 === count( $languages ) ) {
			$args['lang'] = $languages[0];
		}
	}
	return $args;
}
add_filter( 'rest_post_query', 'epc_filter_translator_rest_posts', 10, 2 );
add_filter( 'rest_page_query', 'epc_filter_translator_rest_posts', 10, 2 );

function epc_set_translator_post_language( $post_id, $post, $update, $post_before ) {
	if (
		! epc_is_translator()
		|| ! $post instanceof WP_Post
		|| ! in_array( $post->post_type, epc_translatable_content_types(), true )
		|| ! function_exists( 'pll_set_post_language' )
	) {
		return;
	}

	$languages = epc_translator_languages();
	$enabled   = get_option( 'epc_project_languages', array() );
	if ( ! is_array( $enabled ) ) {
		$enabled = array();
	}
	$languages = array_values( array_intersect( $languages, $enabled ) );
	if ( ! empty( $languages ) ) {
		$current = pll_get_post_language( $post_id, 'slug' );
		if ( ! $current || ! in_array( $current, $languages, true ) ) {
			pll_set_post_language( $post_id, $languages[0] );
		}
	}
}
add_action( 'wp_after_insert_post', 'epc_set_translator_post_language', 100, 4 );

function epc_add_translator_workspace() {
	add_menu_page(
		__( 'My translations', 'erasmus-project-core' ),
		__( 'My translations', 'erasmus-project-core' ),
		'epc_translate_content',
		'epc-translator-workspace',
		'epc_render_translator_workspace',
		'dashicons-translation',
		22
	);
}
add_action( 'admin_menu', 'epc_add_translator_workspace' );

function epc_create_translation_from_source() {
	if ( ! current_user_can( 'epc_translate_content' ) || ! epc_is_translator() ) {
		wp_die( esc_html__( 'You are not allowed to create translations.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}

	check_admin_referer( 'epc_create_translation' );
	$source_id = isset( $_POST['source_id'] ) ? absint( $_POST['source_id'] ) : 0;
	$source    = get_post( $source_id );
	$enabled   = get_option( 'epc_project_languages', array() );
	$allowed   = is_array( $enabled ) ? array_values( array_intersect( epc_translator_languages(), $enabled ) ) : array();
	$language  = isset( $_POST['target_language'] ) && is_scalar( $_POST['target_language'] ) ? sanitize_key( (string) wp_unslash( $_POST['target_language'] ) ) : ( $allowed ? $allowed[0] : '' );

	if (
		! $source
		|| ! in_array( $source->post_type, epc_translatable_content_types(), true )
		|| ! $language
		|| ! in_array( $language, $allowed, true )
		|| ! function_exists( 'pll_get_post_language' )
		|| ! function_exists( 'pll_get_post_translations' )
		|| ! function_exists( 'pll_save_post_translations' )
		|| ! function_exists( 'pll_set_post_language' )
		|| ! function_exists( 'pll_get_post' )
	) {
		wp_die( esc_html__( 'The source content or target language is not available for translation.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}

	$source_language = pll_get_post_language( $source_id, 'slug' );
	if ( ! $source_language || $source_language === $language || 'publish' !== $source->post_status ) {
		wp_die( esc_html__( 'Only published source content in another language can be translated.', 'erasmus-project-core' ), '', array( 'response' => 400 ) );
	}

	$translations = pll_get_post_translations( $source_id );
	if ( ! empty( $translations[ $language ] ) ) {
		$existing_id = absint( $translations[ $language ] );
		$edit_url = get_edit_post_link( $existing_id, 'url' );
		if ( ! $edit_url ) {
			wp_die( esc_html__( 'The existing translation could not be opened.', 'erasmus-project-core' ), '', array( 'response' => 404 ) );
		}
		wp_safe_redirect( $edit_url );
		exit;
	}

	$post_type_object = get_post_type_object( $source->post_type );
	if ( ! $post_type_object || ! current_user_can( $post_type_object->cap->edit_posts ) ) {
		wp_die( esc_html__( 'You cannot create this type of translation.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}

	$parent_id = $source->post_parent ? absint( pll_get_post( $source->post_parent, $language ) ) : 0;
	$new_id    = wp_insert_post(
		array(
			'post_type'    => $source->post_type,
			'post_status'  => 'draft',
			'post_author'  => get_current_user_id(),
			'post_title'   => $source->post_title,
			'post_content' => $source->post_content,
			'post_excerpt' => $source->post_excerpt,
			'post_parent'  => $parent_id,
			'menu_order'   => $source->menu_order,
		),
		true
	);

	if ( is_wp_error( $new_id ) ) {
		wp_die( esc_html( $new_id->get_error_message() ), '', array( 'response' => 500 ) );
	}

	pll_set_post_language( $new_id, $language );
	$translations[ $language ] = $new_id;
	pll_save_post_translations( $translations );
	epc_copy_translation_fields( $source_id, $new_id );

	$thumbnail_id = get_post_thumbnail_id( $source_id );
	if ( $thumbnail_id ) {
		set_post_thumbnail( $new_id, $thumbnail_id );
	}

	$edit_url = get_edit_post_link( $new_id, 'url' );
	if ( ! $edit_url ) {
		wp_die( esc_html__( 'The new translation was created but could not be opened.', 'erasmus-project-core' ), '', array( 'response' => 500 ) );
	}
	wp_safe_redirect( $edit_url );
	exit;
}
add_action( 'admin_post_epc_create_translation', 'epc_create_translation_from_source' );

function epc_copy_translation_fields( $source_id, $target_id ) {
	if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) && function_exists( 'get_field' ) && function_exists( 'update_field' ) ) {
		$groups = acf_get_field_groups( array( 'post_id' => $source_id ) );
		foreach ( $groups as $group ) {
			$fields = acf_get_fields( $group );
			if ( ! is_array( $fields ) ) {
				continue;
			}
			foreach ( $fields as $field ) {
				$value = get_field( $field['key'], $source_id, false );
				if ( null !== $value && false !== $value && '' !== $value ) {
					update_field( $field['key'], $value, $target_id );
				}
			}
		}
	}

	$source_type = get_post_type( $source_id );
	$fields      = epc_content_fields();
	if ( isset( $fields[ $source_type ] ) ) {
		foreach ( $fields[ $source_type ] as $key => $field ) {
			$value = get_post_meta( $source_id, '_epc_' . $key, true );
			if ( '' !== $value ) {
				update_post_meta( $target_id, '_epc_' . $key, $value );
			}
		}
	}
}

function epc_render_translator_workspace() {
	if ( ! current_user_can( 'epc_translate_content' ) || ! epc_is_translator() ) {
		wp_die( esc_html__( 'You are not allowed to access this page.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	if ( ! function_exists( 'pll_get_post_language' ) || ! function_exists( 'pll_get_post_translations' ) ) {
		echo '<div class="wrap"><h1>' . esc_html__( 'My translations', 'erasmus-project-core' ) . '</h1><p>' . esc_html__( 'Polylang must be active to manage translations.', 'erasmus-project-core' ) . '</p></div>';
		return;
	}

	$enabled   = get_option( 'epc_project_languages', array() );
	$languages = is_array( $enabled ) ? array_values( array_intersect( epc_translator_languages(), $enabled ) ) : array();
	if ( empty( $languages ) ) {
		echo '<div class="wrap"><h1>' . esc_html__( 'My translations', 'erasmus-project-core' ) . '</h1><p>' . esc_html__( 'No translation language is assigned to your account.', 'erasmus-project-core' ) . '</p></div>';
		return;
	}

	$source_posts = get_posts(
		array(
			'post_type'        => epc_translatable_content_types(),
			'post_status'      => 'publish',
			'posts_per_page'   => 200,
			'orderby'          => 'date',
			'order'            => 'DESC',
			'suppress_filters' => true,
		)
	);
	$labels = array_map( 'epc_language_label', $languages );
	echo '<div class="wrap"><h1>' . esc_html__( 'My translations', 'erasmus-project-core' ) . '</h1>';
	echo '<p>' . esc_html(
		sprintf(
			/* translators: %s: comma-separated target language list. */
			__( 'Assigned translation languages: %s. Source content is read-only; translated content can be edited and published.', 'erasmus-project-core' ),
			implode( ', ', $labels )
		)
	) . '</p>';
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Source content', 'erasmus-project-core' ) . '</th><th>' . esc_html__( 'Type', 'erasmus-project-core' ) . '</th><th>' . esc_html__( 'Source language', 'erasmus-project-core' ) . '</th><th>' . esc_html__( 'Target language', 'erasmus-project-core' ) . '</th><th>' . esc_html__( 'Your translation', 'erasmus-project-core' ) . '</th><th>' . esc_html__( 'Action', 'erasmus-project-core' ) . '</th></tr></thead><tbody>';

	foreach ( $source_posts as $source ) {
		$source_language = pll_get_post_language( $source->ID, 'slug' );
		if ( ! $source_language ) {
			continue;
		}
		foreach ( $languages as $language ) {
			if ( $source_language === $language ) {
				continue;
			}
			$translations   = pll_get_post_translations( $source->ID );
			$translation_id = isset( $translations[ $language ] ) ? absint( $translations[ $language ] ) : 0;
			echo '<tr><td>' . esc_html( get_the_title( $source ) ) . '</td><td>' . esc_html( get_post_type_object( $source->post_type )->labels->singular_name ) . '</td><td>' . esc_html( epc_language_label( $source_language ) ) . '</td><td>' . esc_html( epc_language_label( $language ) ) . '</td><td>';
			echo $translation_id ? esc_html( get_post_status( $translation_id ) ) : esc_html__( 'Not started', 'erasmus-project-core' );
			echo '</td><td>';
			if ( $translation_id ) {
				$edit_url = get_edit_post_link( $translation_id, 'url' );
				if ( $edit_url ) {
					echo '<a class="button" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit translation', 'erasmus-project-core' ) . '</a>';
				}
			} else {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="epc_create_translation"><input type="hidden" name="source_id" value="' . esc_attr( $source->ID ) . '"><input type="hidden" name="target_language" value="' . esc_attr( $language ) . '">';
				wp_nonce_field( 'epc_create_translation' );
				submit_button( __( 'Start translation', 'erasmus-project-core' ), 'secondary', 'submit', false );
				echo '</form>';
			}
			echo '</td></tr>';
		}
	}

	echo '</tbody></table></div>';
}
