<?php
/**
 * Synchronisation du sous-site avec le projet hébergé par le CRI.
 *
 * Un seul projet est concerné : celui dont l'URL de site web est la plus
 * proche de l'adresse du sous-site parmi les projets hébergés par le CRI.
 * Le bouton unique récupère le projet et ses partenaires depuis le CRI,
 * puis envoie ses livrables (titre et fichier) vers le projet CRI.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Identifiants d'accès à l'API du site CRI (option partagée avec l'ancien
 * écran de synchronisation afin de conserver les accès déjà enregistrés).
 *
 * @return array{username:string,password:string}
 */
function epc_cri_hub_get_auth() {
	$auth = get_option( 'epc_cri_sync_auth', array() );
	$auth = is_array( $auth ) ? $auth : array();
	return array(
		'username' => isset( $auth['username'] ) ? (string) $auth['username'] : '',
		'password' => isset( $auth['password'] ) ? (string) $auth['password'] : '',
	);
}

/**
 * Indique si les identifiants d'accès à l'API CRI sont présents.
 *
 * @return bool
 */
function epc_cri_hub_has_auth() {
	$auth = epc_cri_hub_get_auth();
	return '' !== $auth['username'] && '' !== $auth['password'];
}

/**
 * Base de l'API REST du site CRI.
 *
 * @return string
 */
function epc_cri_hub_api_base() {
	return untrailingslashit( (string) apply_filters( 'epc_cri_hub_api_base', 'https://new.conseil-recherche-innovation.net/wp-json/cri/v1' ) );
}

/**
 * En-têtes HTTP pour l'API CRI.
 *
 * @param bool $json Ajoute le type de contenu JSON.
 * @return array
 */
function epc_cri_hub_headers( $json = false ) {
	$headers  = array(
		'Accept'     => 'application/json',
		'User-Agent' => 'Erasmus-Project-Core/1.5; ' . home_url( '/' ),
	);
	$auth = epc_cri_hub_get_auth();
	if ( '' !== $auth['username'] && '' !== $auth['password'] ) {
		$headers['Authorization'] = 'Basic ' . base64_encode( $auth['username'] . ':' . $auth['password'] );
	}
	if ( $json ) {
		$headers['Content-Type'] = 'application/json';
	}
	return $headers;
}

/**
 * Récupère les projets hébergés par le CRI (publics et privés avec accès API).
 *
 * @return array|WP_Error
 */
function epc_cri_hub_fetch_projects() {
	$endpoint = epc_cri_hub_api_base() . '/projets';
	$items    = array();
	$page     = 1;
	$pages    = 1;
	$private  = epc_cri_hub_has_auth();

	do {
		$query = array(
			'per_page'  => 100,
			'page'      => $page,
			'heberge_cri' => '1',
		);
		if ( $private ) {
			$query['include_private'] = '1';
		}
		$response = wp_remote_get(
			add_query_arg( $query, $endpoint ),
			array(
				'timeout'     => 45,
				'redirection' => 3,
				'headers'     => epc_cri_hub_headers(),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'epc_cri_hub_auth', sprintf( 'API CRI : accès refusé (%d). Vérifiez l’identifiant et le mot de passe d’application.', $code ) );
		}
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'epc_cri_hub_http', sprintf( 'API CRI : réponse HTTP %d.', $code ) );
		}
		$payload = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $payload ) || ! isset( $payload['items'] ) || ! is_array( $payload['items'] ) ) {
			return new WP_Error( 'epc_cri_hub_json', 'Réponse JSON inattendue de l’API CRI.' );
		}
		foreach ( $payload['items'] as $item ) {
			if ( is_array( $item ) ) {
				$items[] = $item;
			}
		}
		$pages = isset( $payload['pages'] ) ? max( 1, (int) $payload['pages'] ) : 1;
		$page++;
	} while ( $page <= $pages && $page <= 20 );

	return $items;
}

/**
 * Normalise une URL pour la comparaison : hôte sans www et chemin sans slash final.
 *
 * @param string $url URL.
 * @return string
 */
function epc_cri_hub_normalize_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	if ( ! preg_match( '#^https?://#i', $url ) ) {
		$url = 'https://' . $url;
	}
	$parts = wp_parse_url( $url );
	if ( empty( $parts['host'] ) ) {
		return '';
	}
	$host = strtolower( $parts['host'] );
	if ( 0 === strpos( $host, 'www.' ) ) {
		$host = substr( $host, 4 );
	}
	$path = isset( $parts['path'] ) ? strtolower( $parts['path'] ) : '';
	$path = trim( $path, '/' );
	return '' === $path ? $host : $host . '/' . $path;
}

/**
 * Score de proximité entre deux URL (0 à 100).
 *
 * @param string $first  Première URL.
 * @param string $second Seconde URL.
 * @return float
 */
function epc_cri_hub_url_score( $first, $second ) {
	$a = epc_cri_hub_normalize_url( $first );
	$b = epc_cri_hub_normalize_url( $second );
	if ( '' === $a || '' === $b ) {
		return 0.0;
	}
	if ( $a === $b ) {
		return 100.0;
	}
	similar_text( $a, $b, $percent );
	$score = (float) $percent;
	if ( false !== strpos( $a, $b ) || false !== strpos( $b, $a ) ) {
		$score = min( 99.0, $score + 15.0 );
	}
	return $score;
}

/**
 * Sélectionne le projet CRI dont l'URL du site est la plus proche de celle du sous-site.
 *
 * @param array $items Projets renvoyés par l'API CRI.
 * @return array|WP_Error
 */
function epc_cri_hub_match_project( $items ) {
	$targets = array_values( array_unique( array_filter( array( home_url( '/' ), site_url( '/' ) ) ) ) );
	$best    = null;
	$best_score = -1.0;
	$best_url   = '';
	foreach ( $items as $item ) {
		if ( empty( $item['heberge_cri'] ) ) {
			continue;
		}
		$candidate = '';
		if ( ! empty( $item['siteweb'] ) ) {
			$candidate = (string) $item['siteweb'];
		} elseif ( ! empty( $item['site_web'] ) ) {
			$candidate = (string) $item['site_web'];
		}
		if ( '' === $candidate ) {
			continue;
		}
		foreach ( $targets as $target ) {
			$score = epc_cri_hub_url_score( $candidate, $target );
			if ( $score > $best_score ) {
				$best_score = $score;
				$best       = $item;
				$best_url   = $candidate;
			}
		}
	}
	if ( ! is_array( $best ) || $best_score < 50.0 ) {
		$detail = is_array( $best ) ? ' Meilleur candidat : « ' . sanitize_text_field( (string) $best['title'] ) . ' » (' . $best_url . ', score ' . round( (float) $best_score ) . ' %).' : '';
		return new WP_Error( 'epc_cri_hub_no_match', 'Aucun projet hébergé par le CRI ne correspond à l’adresse ' . home_url( '/' ) . ' (URL la plus proche insuffisante).' . $detail );
	}
	$best['_epc_match_score'] = $best_score;
	$best['_epc_match_url']   = $best_url;
	return $best;
}

/**
 * Projet local unique du sous-site.
 *
 * @return int
 */
function epc_cri_hub_local_project_id() {
	$stored = absint( get_option( 'epc_cri_hub_target_project_id', 0 ) );
	if ( $stored && 'epc_project' === get_post_type( $stored ) ) {
		return $stored;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'epc_project',
			'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Télécharge une image distante, la met en avant et l'enregistre dans le champ ACF logo.
 *
 * @param string $url             URL de l'image.
 * @param int    $post_id         Publication locale.
 * @param string $title           Titre.
 * @param string $source_meta_key Meta de suivi de l'URL source.
 * @return string|WP_Error 'updated', 'skipped' ou erreur.
 */
function epc_cri_hub_sideload_logo( $url, $post_id, $title, $source_meta_key ) {
	$url = esc_url_raw( (string) $url );
	if ( '' === $url ) {
		return 'skipped';
	}
	$stored_url = (string) get_post_meta( $post_id, $source_meta_key, true );
	$thumb_id   = (int) get_post_thumbnail_id( $post_id );
	if ( $thumb_id && $stored_url === $url ) {
		if ( function_exists( 'update_field' ) ) {
			update_field( 'logo', $thumb_id, $post_id );
		}
		update_post_meta( $post_id, '_epc_logo', $thumb_id );
		return 'skipped';
	}
	if ( $thumb_id && '' === $stored_url ) {
		if ( function_exists( 'update_field' ) ) {
			update_field( 'logo', $thumb_id, $post_id );
		}
		update_post_meta( $post_id, '_epc_logo', $thumb_id );
		update_post_meta( $post_id, $source_meta_key, $url );
		return 'skipped';
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$tmp = download_url( $url, 45 );
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	$name = sanitize_file_name( wp_basename( $path ) );
	if ( '' === $name || ! preg_match( '/\.[a-z0-9]+$/i', $name ) ) {
		$name = 'cri-logo-' . (int) $post_id . '.png';
	}
	$attachment_id = media_handle_sideload(
		array(
			'name'     => $name,
			'tmp_name' => $tmp,
		),
		$post_id,
		$title
	);
	if ( is_wp_error( $attachment_id ) ) {
		if ( is_string( $tmp ) && file_exists( $tmp ) ) {
			@unlink( $tmp );
		}
		return $attachment_id;
	}
	set_post_thumbnail( $post_id, $attachment_id );
	update_post_meta( $attachment_id, '_wp_attachment_image_alt', $title );
	if ( function_exists( 'update_field' ) ) {
		update_field( 'logo', $attachment_id, $post_id );
	}
	update_post_meta( $post_id, '_epc_logo', $attachment_id );
	update_post_meta( $post_id, $source_meta_key, $url );
	return 'updated';
}

/**
 * Met à jour un champ texte ACF et son miroir _epc_*.
 *
 * @param int    $post_id Publication.
 * @param string $name    Nom du champ.
 * @param string $value   Valeur.
 */
function epc_cri_hub_set_field( $post_id, $name, $value ) {
	$value = (string) $value;
	update_post_meta( $post_id, '_epc_' . $name, $value );
	if ( function_exists( 'epc_wizard_update_field' ) ) {
		epc_wizard_update_field( $post_id, $name, $value );
	} elseif ( function_exists( 'update_field' ) ) {
		update_field( $name, $value, $post_id );
	}
}

/**
 * Retrouve un partenaire local dont le nom ressemble à celui fourni par le CRI.
 *
 * Used as a fallback when the same organisation exists under another language
 * (for instance the Catalan name imported from the handbook and the French
 * name returned by the CRI API).
 *
 * @param string $title Partner title from the CRI API.
 * @return int Local partner ID, or 0.
 */
function epc_cri_hub_find_similar_partner( $title ) {
	$normalize = static function ( $value ) {
		$value = function_exists( 'remove_accents' ) ? remove_accents( (string) $value ) : (string) $value;
		$value = strtolower( $value );
		$value = preg_replace( '/[^a-z0-9]+/', ' ', $value );
		return trim( (string) $value );
	};
	$generic = array( 'centre', 'center', 'centro', 'fondation', 'fundacion', 'foundation', 'verein', 'association', 'associazione', 'cooperativa', 'cooperative', 'social', 'sociale', 'pour', 'per', 'para', 'des', 'les', 'the', 'and', 'und', 'del', 'della', 'delle', 'dei', 'degli' );
	$tokens  = static function ( $text ) use ( $normalize, $generic ) {
		$out = array();
		foreach ( explode( ' ', $normalize( $text ) ) as $token ) {
			if ( strlen( $token ) < 4 || in_array( $token, $generic, true ) ) {
				continue;
			}
			$out[] = $token;
		}
		return array_values( array_unique( $out ) );
	};
	$source_tokens = $tokens( $title );
	if ( count( $source_tokens ) < 2 ) {
		return 0;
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
	$best_id    = 0;
	$best_score = 0.0;
	foreach ( $ids as $id ) {
		$id              = absint( $id );
		$existing_tokens = $tokens( get_the_title( $id ) );
		if ( empty( $existing_tokens ) ) {
			continue;
		}
		$matched_source = 0;
		foreach ( $source_tokens as $token ) {
			foreach ( $existing_tokens as $candidate ) {
				$limit = (int) floor( strlen( $token ) * 0.3 );
				if ( $candidate === $token || ( $limit >= 1 && levenshtein( $candidate, $token ) <= $limit ) ) {
					++$matched_source;
					break;
				}
			}
		}
		$matched_existing = 0;
		foreach ( $existing_tokens as $token ) {
			foreach ( $source_tokens as $candidate ) {
				$limit = (int) floor( strlen( $token ) * 0.3 );
				if ( $candidate === $token || ( $limit >= 1 && levenshtein( $candidate, $token ) <= $limit ) ) {
					++$matched_existing;
					break;
				}
			}
		}
		$score = ( $matched_source / count( $source_tokens ) + $matched_existing / count( $existing_tokens ) ) / 2;
		if ( $score > $best_score ) {
			$best_score = $score;
			$best_id    = $id;
		}
	}
	return ( $best_score >= 0.75 ) ? $best_id : 0;
}

/**
 * Crée ou met à jour un partenaire local à partir de sa fiche CRI.
 *
 * @param array $partner Fiche partenaire CRI.
 * @param int   $project_post Projet local (pour informations).
 * @return array
 */
function epc_cri_hub_upsert_partner( $partner, $project_post ) {
	$source_id = isset( $partner['id'] ) ? absint( $partner['id'] ) : 0;
	if ( ! $source_id ) {
		return array( 'status' => 'error', 'error' => 'Partenaire CRI sans identifiant.' );
	}
	$title = isset( $partner['title'] ) ? sanitize_text_field( wp_specialchars_decode( wp_strip_all_tags( (string) $partner['title'] ), ENT_QUOTES ) ) : '';
	if ( '' === $title ) {
		return array( 'status' => 'error', 'error' => 'Partenaire CRI sans nom.' );
	}
	$description = isset( $partner['description'] ) ? wp_kses_post( (string) $partner['description'] ) : '';
	$excerpt     = isset( $partner['excerpt'] ) ? sanitize_textarea_field( wp_strip_all_tags( (string) $partner['excerpt'] ) ) : '';

	$found = get_posts(
		array(
			'post_type'      => 'partner',
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_epc_cri_partner_id',
			'meta_value'     => (string) $source_id,
		)
	);
	$post_id = $found ? (int) $found[0] : 0;
	if ( ! $post_id && ! empty( $partner['slug'] ) ) {
		$by_path = get_page_by_path( sanitize_title( (string) $partner['slug'] ), OBJECT, 'partner' );
		if ( $by_path instanceof WP_Post ) {
			$post_id = (int) $by_path->ID;
		}
	}
	if ( ! $post_id ) {
		$by_title = get_posts(
			array(
				'post_type'      => 'partner',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'title'          => $title,
			)
		);
		if ( $by_title ) {
			$post_id = (int) $by_title[0];
		}
	}
	if ( ! $post_id ) {
		$post_id = epc_cri_hub_find_similar_partner( $title );
	}

	$created = false;
	$postarr = array(
		'post_type'    => 'partner',
		'post_title'   => $title,
		'post_content' => $description,
		'post_excerpt' => $excerpt,
	);
	if ( $post_id ) {
		$postarr['ID'] = $post_id;
		$result = wp_update_post( $postarr, true );
	} else {
		$postarr['post_status'] = 'publish';
		if ( ! empty( $partner['slug'] ) ) {
			$postarr['post_name'] = sanitize_title( (string) $partner['slug'] );
		}
		$result  = wp_insert_post( $postarr, true );
		$created = true;
	}
	if ( is_wp_error( $result ) ) {
		return array( 'status' => 'error', 'error' => $title . ' : ' . $result->get_error_message() );
	}
	$post_id = (int) $result;
	update_post_meta( $post_id, '_epc_cri_partner_id', $source_id );
	update_post_meta( $post_id, '_epc_cri_source_url', isset( $partner['url'] ) ? esc_url_raw( (string) $partner['url'] ) : '' );
	update_post_meta( $post_id, '_epc_cri_last_pull', time() );

	$website = '';
	if ( ! empty( $partner['website'] ) ) {
		$website = (string) $partner['website'];
	} elseif ( ! empty( $partner['site_web'] ) ) {
		$website = (string) $partner['site_web'];
	}
	epc_cri_hub_set_field( $post_id, 'website', esc_url_raw( $website ) );
	epc_cri_hub_set_field( $post_id, 'facebook_page', ! empty( $partner['facebook_page'] ) ? esc_url_raw( (string) $partner['facebook_page'] ) : '' );
	epc_cri_hub_set_field( $post_id, 'contact-name', ! empty( $partner['contact_name'] ) ? sanitize_text_field( (string) $partner['contact_name'] ) : '' );
	epc_cri_hub_set_field( $post_id, 'function', ! empty( $partner['function'] ) ? sanitize_text_field( (string) $partner['function'] ) : '' );
	epc_cri_hub_set_field( $post_id, 'contact_mail', ! empty( $partner['contact_mail'] ) ? sanitize_email( (string) $partner['contact_mail'] ) : '' );

	$country = '';
	if ( ! empty( $partner['pays'] ) && is_array( $partner['pays'] ) && isset( $partner['pays'][0]['name'] ) ) {
		$country = sanitize_text_field( (string) $partner['pays'][0]['name'] );
	}
	$flag_code = ! empty( $partner['flag_code'] ) ? sanitize_key( (string) $partner['flag_code'] ) : '';
	if ( '' === $flag_code && ! empty( $partner['pays'][0]['code'] ) ) {
		$flag_code = sanitize_key( (string) $partner['pays'][0]['code'] );
	}
	if ( '' !== $flag_code && function_exists( 'epc_partner_map_find_country' ) ) {
		$country_info = epc_partner_map_find_country( '', $flag_code );
		if ( is_array( $country_info ) && ! empty( $country_info[2] ) ) {
			$country = (string) $country_info[2];
		}
	}
	epc_cri_hub_set_field( $post_id, 'country', $country );
	epc_cri_hub_set_field( $post_id, 'flag_code', $flag_code );
	if ( function_exists( 'epc_partner_flag_svg_sync' ) ) {
		epc_partner_flag_svg_sync( $post_id, $flag_code );
	}

	$logo_status = 'none';
	if ( ! empty( $partner['logo'] ) ) {
		$logo_result = epc_cri_hub_sideload_logo( (string) $partner['logo'], $post_id, $title, '_epc_cri_partner_logo_url' );
		if ( is_wp_error( $logo_result ) ) {
			return array( 'status' => 'error', 'error' => $title . ' (logo) : ' . $logo_result->get_error_message(), 'id' => $post_id );
		}
		$logo_status = $logo_result;
	}
	return array(
		'status' => $created ? 'created' : 'updated',
		'id'     => $post_id,
		'logo'   => $logo_status,
	);
}

/**
 * Convertit une date (Y-m-d, Ymd ou j/m/Y) au format ACF Y-m-d.
 *
 * @param string $value Date brute.
 * @return string
 */
function epc_cri_hub_normalize_date( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return $m[1] . '-' . $m[2] . '-' . $m[3];
	}
	if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return $m[1] . '-' . $m[2] . '-' . $m[3];
	}
	if ( preg_match( '/^(\d{1,2})[\/\.-](\d{1,2})[\/\.-](\d{4})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
		return sprintf( '%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1] );
	}
	return '';
}

/**
 * Extrait les dates de début et de fin de la période CRI.
 *
 * @param string $periode Période libre.
 * @return array{0:string,1:string}
 */
function epc_cri_hub_parse_periode( $periode ) {
	$text  = trim( wp_strip_all_tags( (string) $periode ) );
	$dates = array();
	if ( '' === $text ) {
		return array( '', '' );
	}
	if ( preg_match_all( '/\b(\d{4})-(\d{2})-(\d{2})\b|\b(\d{1,2})[\/\.-](\d{1,2})[\/\.-](\d{4})\b/', $text, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $m ) {
			$iso = '';
			if ( ! empty( $m[1] ) ) {
				$iso = epc_cri_hub_normalize_date( $m[1] . '-' . $m[2] . '-' . $m[3] );
			} else {
				$iso = epc_cri_hub_normalize_date( $m[4] . '/' . $m[5] . '/' . $m[6] );
			}
			if ( '' !== $iso ) {
				$dates[] = $iso;
			}
		}
	}
	if ( count( $dates ) >= 2 ) {
		return array( $dates[0], $dates[1] );
	}
	if ( preg_match_all( '/\b((?:19|20)\d{2})\b/', $text, $years ) && count( $years[1] ) >= 2 ) {
		$first = (int) $years[1][0];
		$last  = (int) $years[1][ count( $years[1] ) - 1 ];
		if ( $last >= $first ) {
			return array( $first . '-01-01', $last . '-12-31' );
		}
	}
	return array( isset( $dates[0] ) ? $dates[0] : '', '' );
}

/**
 * Déduit un sigle court du titre CRI (ex. « WE-NET – … » → « WE-NET »).
 *
 * @param string $title Titre.
 * @return string
 */
function epc_cri_hub_guess_acronym( $title ) {
	$title = trim( (string) $title );
	if ( '' === $title ) {
		return '';
	}
	if ( preg_match( '/^([A-Za-z0-9][A-Za-z0-9+.\/-]{1,15})\s+[–—:-]\s+/u', $title, $m ) && preg_match( '/[A-Z]/', $m[1] ) ) {
		return $m[1];
	}
	if ( strlen( $title ) <= 16 && preg_match( '/^[A-Z0-9][A-Z0-9+.\/-]+$/', $title ) ) {
		return $title;
	}
	if ( strlen( $title ) <= 16 && preg_match( '/^[A-Za-z0-9][A-Za-z0-9+.\/-]*-[A-Za-z0-9+.\/-]*$/', $title ) ) {
		return strtoupper( $title );
	}
	return '';
}

/**
 * Crée le partenaire Greta Auvergne en privé s'il manque dans la fiche projet,
 * afin de pouvoir lui associer un compte traducteur français.
 *
 * @param int    $project_post Fiche projet.
 * @param string $coordinator  Nom du coordonnateur.
 * @return array
 */
function epc_cri_hub_ensure_coordinator_partner( $project_post, $coordinator ) {
	$context = trim( (string) get_the_title( $project_post ) . ' ' . (string) get_post_meta( $project_post, '_epc_acronym', true ) . ' ' . (string) get_option( 'blogname' ) );
	$profile = function_exists( 'epc_default_greta_partner_profile' ) ? epc_default_greta_partner_profile( $coordinator, '', $context ) : array();
	if ( empty( $profile ) ) {
		return array( 'status' => 'skipped' );
	}
	$ids = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);
	foreach ( $ids as $id ) {
		if ( function_exists( 'epc_partner_matches_greta_profile' ) && epc_partner_matches_greta_profile( $id, $profile ) ) {
			return array( 'status' => 'existing', 'id' => absint( $id ) );
		}
	}
	$id = wp_insert_post(
		array(
			'post_type'    => 'partner',
			'post_status'  => 'private',
			'post_title'   => $profile['name'],
			'post_content' => '',
			'post_author'  => get_current_user_id(),
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		return array( 'status' => 'error', 'error' => $profile['name'] . ' : ' . $id->get_error_message() );
	}
	$id = absint( $id );
	epc_cri_hub_set_field( $id, 'website', $profile['website'] );
	epc_cri_hub_set_field( $id, 'country', $profile['country'] );
	epc_cri_hub_set_field( $id, 'flag_code', $profile['flag_code'] );
	epc_cri_hub_set_field( $id, 'contact-name', $profile['contact_name'] );
	epc_cri_hub_set_field( $id, 'contact_mail', $profile['email'] );
	if ( function_exists( 'epc_partner_flag_svg_sync' ) ) {
		epc_partner_flag_svg_sync( $id, $profile['flag_code'] );
	}
	update_post_meta( $id, '_epc_default_coordinator', '1' );
	return array( 'status' => 'created', 'id' => $id );
}

/**
 * Rattrapage : crée Greta Auvergne dans les partenaires dès qu'un administrateur
 * ouvre le sous-site, sans attendre un nouveau passage dans l'assistant.
 */
function epc_cri_hub_backfill_coordinator_partner() {
	if ( wp_doing_ajax() || ! is_admin() || ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$project_post = epc_cri_hub_local_project_id();
	if ( ! $project_post ) {
		return;
	}
	$coordinator = (string) get_post_meta( $project_post, '_epc_coordinator', true );
	if ( '' === trim( $coordinator ) && function_exists( 'get_field' ) ) {
		$coordinator = (string) get_field( 'coordinator', $project_post, false );
	}
	if ( '' === trim( $coordinator ) && function_exists( 'epc_get_settings' ) ) {
		$settings    = epc_get_settings();
		$coordinator = isset( $settings['coordinator'] ) ? (string) $settings['coordinator'] : '';
	}
	if ( '' === trim( $coordinator ) ) {
		return;
	}
	epc_cri_hub_ensure_coordinator_partner( $project_post, $coordinator );
}
add_action( 'admin_init', 'epc_cri_hub_backfill_coordinator_partner', 25 );

/**
 * Récupère le projet CRI le plus proche et met à jour le projet local et ses partenaires.
 *
 * @return array|WP_Error
 */
function epc_cri_hub_pull_project() {
	@set_time_limit( 240 );
	if ( ! epc_cri_hub_has_auth() ) {
		return new WP_Error( 'epc_cri_hub_auth_missing', 'Renseignez d’abord l’identifiant WordPress et le mot de passe d’application du site CRI.' );
	}
	$items = epc_cri_hub_fetch_projects();
	if ( is_wp_error( $items ) ) {
		return $items;
	}
	$item = epc_cri_hub_match_project( $items );
	if ( is_wp_error( $item ) ) {
		return $item;
	}

	$source_id   = absint( $item['id'] );
	$title       = isset( $item['title'] ) ? sanitize_text_field( wp_specialchars_decode( wp_strip_all_tags( (string) $item['title'] ), ENT_QUOTES ) ) : '';
	$title       = trim( (string) preg_replace( '/^(?:Priv[ée]|Private)\s*:\s*/iu', '', $title ) );
	if ( ! $source_id || '' === $title ) {
		return new WP_Error( 'epc_cri_hub_invalid', 'Le projet CRI correspondant est incomplet.' );
	}
	$description = isset( $item['description'] ) ? wp_kses_post( (string) $item['description'] ) : '';
	$excerpt     = isset( $item['excerpt'] ) ? sanitize_textarea_field( wp_strip_all_tags( (string) $item['excerpt'] ) ) : '';
	$acronym     = ! empty( $item['acronym'] ) ? sanitize_text_field( (string) $item['acronym'] ) : epc_cri_hub_guess_acronym( $title );
	$coordinator = ! empty( $item['coordinator'] ) ? sanitize_text_field( (string) $item['coordinator'] ) : '';
	$programme   = ! empty( $item['programme'] ) ? sanitize_text_field( (string) $item['programme'] ) : '';
	$agreement   = ! empty( $item['agreement_number'] ) ? sanitize_text_field( (string) $item['agreement_number'] ) : '';
	$funding     = ! empty( $item['funding'] ) ? sanitize_text_field( (string) $item['funding'] ) : '';
	$periode     = ! empty( $item['periode'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $item['periode'] ) ) : '';
	$start_date  = ! empty( $item['start_date'] ) ? epc_cri_hub_normalize_date( (string) $item['start_date'] ) : '';
	$end_date    = ! empty( $item['end_date'] ) ? epc_cri_hub_normalize_date( (string) $item['end_date'] ) : '';
	if ( '' !== $periode && ( '' === $start_date || '' === $end_date ) ) {
		$parsed = epc_cri_hub_parse_periode( $periode );
		if ( '' === $start_date && '' !== $parsed[0] ) {
			$start_date = $parsed[0];
		}
		if ( '' === $end_date && '' !== $parsed[1] ) {
			$end_date = $parsed[1];
		}
	}
	$website     = '';
	if ( ! empty( $item['siteweb'] ) ) {
		$website = (string) $item['siteweb'];
	} elseif ( ! empty( $item['site_web'] ) ) {
		$website = (string) $item['site_web'];
	}
	$website = esc_url_raw( $website );

	$project_post = epc_cri_hub_local_project_id();
	$created      = false;
	$postarr      = array(
		'post_type'  => 'epc_project',
		'post_title' => $title,
	);
	if ( '' !== $description ) {
		$postarr['post_content'] = $description;
	}
	if ( '' !== $excerpt ) {
		$postarr['post_excerpt'] = $excerpt;
	}
	if ( $project_post ) {
		$postarr['ID'] = $project_post;
		$result        = wp_update_post( $postarr, true );
	} else {
		$postarr['post_status'] = 'publish';
		$result  = wp_insert_post( $postarr, true );
		$created = true;
	}
	if ( is_wp_error( $result ) ) {
		return new WP_Error( 'epc_cri_hub_save', 'Enregistrement du projet local impossible : ' . $result->get_error_message() );
	}
	$project_post = (int) $result;
	update_post_meta( $project_post, '_epc_cri_project_id', $source_id );
	update_post_meta( $project_post, '_epc_cri_source_url', isset( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : '' );
	update_post_meta( $project_post, '_epc_cri_heberge_cri', '1' );
	update_post_meta( $project_post, '_epc_cri_post_status', isset( $item['post_status'] ) ? sanitize_key( (string) $item['post_status'] ) : 'publish' );
	update_post_meta( $project_post, '_epc_cri_last_pull', time() );
	update_post_meta( $project_post, '_epc_cri_match_score', round( (float) $item['_epc_match_score'], 2 ) );
	if ( '' !== $website ) {
		epc_cri_hub_set_field( $project_post, 'website', $website );
	}
	foreach ( array( 'acronym' => $acronym, 'coordinator' => $coordinator, 'programme' => $programme, 'agreement_number' => $agreement, 'funding' => $funding, 'start_date' => $start_date, 'end_date' => $end_date ) as $field_name => $field_value ) {
		if ( '' !== $field_value ) {
			epc_cri_hub_set_field( $project_post, $field_name, $field_value );
		}
	}
	update_post_meta( $project_post, '_epc_cri_start_date', $start_date );
	update_post_meta( $project_post, '_epc_cri_end_date', $end_date );

	foreach ( array( 'facebook_page' => '_epc_cri_facebook_page', 'linkedin_page' => '_epc_cri_linkedin_page', 'youtube_url' => '_epc_cri_youtube_url', 'lien_livrable' => '_epc_cri_lien_livrable' ) as $source_key => $meta_key ) {
		update_post_meta( $project_post, $meta_key, isset( $item[ $source_key ] ) && is_scalar( $item[ $source_key ] ) ? esc_url_raw( (string) $item[ $source_key ] ) : '' );
	}
	foreach ( array( 'periode' => '_epc_cri_periode', 'statut' => '_epc_cri_statut', 'credit' => '_epc_cri_credit' ) as $source_key => $meta_key ) {
		update_post_meta( $project_post, $meta_key, isset( $item[ $source_key ] ) && is_scalar( $item[ $source_key ] ) ? sanitize_text_field( wp_strip_all_tags( (string) $item[ $source_key ] ) ) : '' );
	}

	$logo_status = 'none';
	if ( ! empty( $item['logo'] ) ) {
		$logo_result = epc_cri_hub_sideload_logo( (string) $item['logo'], $project_post, $title, '_epc_cri_logo_url' );
		if ( is_wp_error( $logo_result ) ) {
			$logo_status = 'error';
		} else {
			$logo_status = $logo_result;
		}
	}

	$partners = isset( $item['partenaires'] ) && is_array( $item['partenaires'] ) ? $item['partenaires'] : array();
	if ( '' === $coordinator && ! empty( $partners ) ) {
		foreach ( $partners as $maybe_coordinator ) {
			if ( ! is_array( $maybe_coordinator ) || empty( $maybe_coordinator['nature'] ) || empty( $maybe_coordinator['title'] ) ) {
				continue;
			}
			$nature = is_array( $maybe_coordinator['nature'] ) ? implode( ' ', array_map( 'strval', $maybe_coordinator['nature'] ) ) : (string) $maybe_coordinator['nature'];
			if ( false !== stripos( $nature, 'coordinat' ) || false !== stripos( $nature, 'porteur' ) ) {
				$coordinator = sanitize_text_field( wp_strip_all_tags( (string) $maybe_coordinator['title'] ) );
				epc_cri_hub_set_field( $project_post, 'coordinator', $coordinator );
				break;
			}
		}
	}

	$settings = epc_get_settings();
	$settings['project_name'] = $title;
	if ( '' !== $acronym ) {
		$settings['acronym'] = $acronym;
	}
	if ( '' !== $start_date ) {
		$settings['start_date'] = $start_date;
	}
	if ( '' !== $end_date ) {
		$settings['end_date'] = $end_date;
	}
	if ( '' !== $programme ) {
		$settings['programme'] = $programme;
	}
	if ( '' !== $agreement ) {
		$settings['agreement_number'] = $agreement;
	}
	$thumb_id = (int) get_post_thumbnail_id( $project_post );
	if ( $thumb_id ) {
		$settings['project_logo_id'] = $thumb_id;
	}
	update_option( 'epc_settings', $settings );
	$p_created = 0;
	$p_updated = 0;
	$errors    = array();
	if ( 'error' === $logo_status ) {
		$errors[] = 'Logo du projet non importé.';
	}
	foreach ( $partners as $partner ) {
		if ( ! is_array( $partner ) ) {
			continue;
		}
		$res = epc_cri_hub_upsert_partner( $partner, $project_post );
		if ( 'created' === $res['status'] ) {
			$p_created++;
		} elseif ( 'updated' === $res['status'] ) {
			$p_updated++;
		} elseif ( isset( $res['error'] ) ) {
			$errors[] = $res['error'];
		}
	}
	$coordinator_partner = epc_cri_hub_ensure_coordinator_partner( $project_post, $coordinator );
	if ( 'created' === $coordinator_partner['status'] ) {
		$p_created++;
	} elseif ( isset( $coordinator_partner['error'] ) ) {
		$errors[] = $coordinator_partner['error'];
	}
	$partners_total = count( $partners ) + ( 'created' === $coordinator_partner['status'] ? 1 : 0 );

	update_option( 'epc_cri_hub_project_id', $source_id, false );
	update_option( 'epc_cri_hub_target_project_id', $project_post, false );
	return array(
		'project_id'       => $source_id,
		'project_title'    => $title,
		'project_post'     => $project_post,
		'project_created'  => $created,
		'logo'             => $logo_status,
		'match_score'      => round( (float) $item['_epc_match_score'] ),
		'match_url'        => (string) $item['_epc_match_url'],
		'source_url'       => isset( $item['url'] ) ? (string) $item['url'] : '',
		'partners_total'   => isset( $partners_total ) ? $partners_total : count( $partners ),
		'partners_created' => $p_created,
		'partners_updated' => $p_updated,
		'errors'           => $errors,
	);
}

/**
 * Identifiant de la pièce jointe d'un livrable local.
 *
 * @param int $deliverable_id Livrable.
 * @return int
 */
function epc_cri_hub_deliverable_file_id( $deliverable_id ) {
	$file = get_post_meta( $deliverable_id, 'file', true );
	if ( is_array( $file ) ) {
		if ( isset( $file['ID'] ) ) {
			$file = $file['ID'];
		} elseif ( isset( $file['id'] ) ) {
			$file = $file['id'];
		} else {
			$file = 0;
		}
	}
	if ( ! $file && function_exists( 'get_field' ) ) {
		$file = get_field( 'file', $deliverable_id, false );
		if ( is_array( $file ) && isset( $file['ID'] ) ) {
			$file = $file['ID'];
		}
	}
	if ( ! $file ) {
		$file = get_post_meta( $deliverable_id, '_epc_file', true );
	}
	return absint( $file );
}

/**
 * Prépare la liste des livrables locaux à envoyer au CRI.
 *
 * @param array|null $only_ids Identifiants locaux à limiter (facultatif).
 * @return array{items:array,without_file:array,errors:array}
 */
function epc_cri_hub_build_push_items( $only_ids = null ) {
	$args = array(
		'post_type'      => 'epc_deliverable',
		'post_status'    => array( 'publish', 'private' ),
		'posts_per_page' => -1,
		'orderby'        => 'ID',
		'order'          => 'ASC',
	);
	if ( is_array( $only_ids ) && ! empty( $only_ids ) ) {
		$args['post__in'] = array_values( array_map( 'absint', $only_ids ) );
	}
	$posts = get_posts( $args );
	$items = array();
	$without_file = array();
	$errors = array();
	foreach ( $posts as $post ) {
		$file_id = epc_cri_hub_deliverable_file_id( $post->ID );
		$path    = $file_id ? get_attached_file( $file_id ) : '';
		if ( ! $file_id || ! $path || ! file_exists( $path ) ) {
			$without_file[] = get_the_title( $post );
			continue;
		}
		$url = wp_get_attachment_url( $file_id );
		if ( ! $url ) {
			$errors[] = get_the_title( $post ) . ' : URL du fichier indisponible.';
			continue;
		}
		$items[] = array(
			'key'      => md5( home_url( '/' ) . '|' . $post->ID ),
			'title'    => sanitize_text_field( get_the_title( $post ) ),
			'file_url' => esc_url_raw( $url ),
			'filename' => sanitize_file_name( wp_basename( $path ) ),
			'file_hash' => md5_file( $path ),
		);
	}
	return array( 'items' => $items, 'without_file' => $without_file, 'errors' => $errors );
}

/**
 * Envoie les livrables locaux vers le projet CRI associé.
 *
 * @param array|null $only_ids Identifiants locaux (facultatif).
 * @param bool       $auto     Appel automatique après enregistrement d'un livrable.
 * @return array|WP_Error
 */
function epc_cri_hub_push_deliverables( $only_ids = null, $auto = false ) {
	if ( ! epc_cri_hub_has_auth() ) {
		return new WP_Error( 'epc_cri_hub_auth_missing', 'Accès API CRI non configuré.' );
	}
	$project_post = epc_cri_hub_local_project_id();
	if ( ! $project_post ) {
		return new WP_Error( 'epc_cri_hub_no_project', 'Aucun projet local à envoyer.' );
	}
	$source_id = (int) get_post_meta( $project_post, '_epc_cri_project_id', true );
	if ( ! $source_id ) {
		return new WP_Error( 'epc_cri_hub_not_mapped', 'Le projet local n’est pas encore associé au CRI. Lancez d’abord la synchronisation.' );
	}
	$prepared = epc_cri_hub_build_push_items( $only_ids );
	$result   = array(
		'added'            => 0,
		'updated'          => 0,
		'unchanged'        => 0,
		'without_file'     => count( $prepared['without_file'] ),
		'without_file_titles' => array_slice( $prepared['without_file'], 0, 20 ),
		'errors'           => $prepared['errors'],
		'total_sent'       => count( $prepared['items'] ),
	);
	if ( empty( $prepared['items'] ) ) {
		update_option( 'epc_cri_hub_last_push', array( 'time' => time(), 'auto' => $auto, 'result' => $result ), false );
		return $result;
	}
	$url  = epc_cri_hub_api_base() . '/projets/' . $source_id . '/livrables';
	$body = wp_json_encode(
		array(
			'source'       => home_url( '/' ),
			'deliverables' => $prepared['items'],
		)
	);
	$response = wp_remote_post(
		$url,
		array(
			'timeout'     => 180,
			'redirection' => 2,
			'headers'     => epc_cri_hub_headers( true ),
			'body'        => $body,
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$raw  = (string) wp_remote_retrieve_body( $response );
	$data = json_decode( $raw, true );
	if ( 401 === $code || 403 === $code ) {
		return new WP_Error( 'epc_cri_hub_push_auth', sprintf( 'API CRI : envoi des livrables refusé (%d).', $code ) );
	}
	if ( 404 === $code ) {
		return new WP_Error( 'epc_cri_hub_push_route', 'Le site CRI n’accepte pas encore les livrables (mettre à jour le thème CRI).' );
	}
	if ( $code < 200 || $code >= 300 || ! is_array( $data ) || ! isset( $data['stats'] ) ) {
		$message = is_array( $data ) && isset( $data['message'] ) ? ' ' . sanitize_text_field( (string) $data['message'] ) : '';
		return new WP_Error( 'epc_cri_hub_push_http', sprintf( 'API CRI : réponse HTTP %d lors de l’envoi des livrables.%s', $code, $message ) );
	}
	$stats = $data['stats'];
	$result['added']     = isset( $stats['added'] ) ? (int) $stats['added'] : 0;
	$result['updated']   = isset( $stats['updated'] ) ? (int) $stats['updated'] : 0;
	$result['unchanged'] = isset( $stats['unchanged'] ) ? (int) $stats['unchanged'] : 0;
	if ( ! empty( $stats['errors'] ) && is_array( $stats['errors'] ) ) {
		$result['errors'] = array_merge( $result['errors'], array_map( 'sanitize_text_field', $stats['errors'] ) );
	}
	update_option( 'epc_cri_hub_last_push', array( 'time' => time(), 'auto' => $auto, 'result' => $result ), false );
	return $result;
}

/**
 * Bouton unique : récupère le projet et ses partenaires puis envoie les livrables.
 */
function epc_cri_hub_sync_handle() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'Vous n’avez pas les droits nécessaires.', 'erasmus-project-core' ) );
	}
	check_admin_referer( 'epc_cri_hub_sync', 'epc_cri_hub_nonce' );
	$pull = epc_cri_hub_pull_project();
	$sync = array(
		'time' => time(),
		'pull' => is_wp_error( $pull ) ? array( 'error' => $pull->get_error_message() ) : $pull,
		'push' => array( 'skipped' => true ),
	);
	set_transient( 'epc_cri_hub_sync_result_' . get_current_user_id(), $sync, 10 * MINUTE_IN_SECONDS );
	update_option( 'epc_cri_hub_last_sync', $sync, false );
	wp_safe_redirect( admin_url( 'edit.php?post_type=epc_project&page=epc-cri-sync' ) );
	exit;
}
add_action( 'admin_post_epc_cri_hub_sync', 'epc_cri_hub_sync_handle' );

/**
 * Enregistre les identifiants d'accès à l'API CRI.
 */
function epc_cri_hub_save_auth_handle() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Vous n’avez pas les droits nécessaires.', 'erasmus-project-core' ) );
	}
	check_admin_referer( 'epc_cri_hub_save_auth', 'epc_cri_hub_auth_nonce' );
	$existing  = epc_cri_hub_get_auth();
	$username  = isset( $_POST['epc_cri_username'] ) ? sanitize_user( wp_unslash( $_POST['epc_cri_username'] ), true ) : '';
	$raw_pass  = isset( $_POST['epc_cri_app_password'] ) ? (string) wp_unslash( $_POST['epc_cri_app_password'] ) : '';
	$password  = trim( preg_replace( '/\s+/', '', $raw_pass ) );
	if ( '' === $password && '' !== $existing['password'] ) {
		$password = $existing['password'];
	}
	if ( '' === $username || '' === $password ) {
		$notice = array( 'error', 'Identifiant WordPress et mot de passe d’application requis.' );
	} else {
		update_option( 'epc_cri_sync_auth', array( 'username' => $username, 'password' => $password ), false );
		$notice = array( 'success', 'Accès API enregistré pour ' . $username . '.' );
	}
	set_transient( 'epc_cri_hub_auth_notice_' . get_current_user_id(), $notice, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'edit.php?post_type=epc_project&page=epc-cri-sync' ) );
	exit;
}
add_action( 'admin_post_epc_cri_hub_save_auth', 'epc_cri_hub_save_auth_handle' );

/**
 * Envoi automatique d'un livrable publié ou mis à jour vers le CRI.
 *
 * @param int $post_id Publication enregistrée.
 */
function epc_cri_hub_auto_push_after_save( $post_id ) {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( 'epc_deliverable' !== get_post_type( $post_id ) ) {
		return;
	}
	if ( ! epc_cri_hub_has_auth() ) {
		return;
	}
	if ( ! in_array( get_post_status( $post_id ), array( 'publish', 'private' ), true ) ) {
		return;
	}
	$project_post = epc_cri_hub_local_project_id();
	if ( ! $project_post || ! get_post_meta( $project_post, '_epc_cri_project_id', true ) ) {
		return;
	}
	$result = epc_cri_hub_push_deliverables( array( $post_id ), true );
	if ( is_wp_error( $result ) ) {
		update_option( 'epc_cri_hub_last_auto_error', array( 'time' => time(), 'message' => $result->get_error_message() ), false );
	} elseif ( ! empty( $result['errors'] ) ) {
		update_option( 'epc_cri_hub_last_auto_error', array( 'time' => time(), 'message' => implode( ' | ', $result['errors'] ) ), false );
	}
}
// Remontée automatique des livrables désactivée jusqu’à définition du fonctionnement avec le CRI.
// add_action( 'acf/save_post', 'epc_cri_hub_auto_push_after_save', 30 );

/**
 * Ajoute l'écran de synchronisation sous le menu Projets.
 */
function epc_cri_hub_admin_menu() {
	add_submenu_page(
		'edit.php?post_type=epc_project',
		__( 'Synchronisation avec le CRI', 'erasmus-project-core' ),
		__( 'Synchroniser avec le CRI', 'erasmus-project-core' ),
		'edit_posts',
		'epc-cri-sync',
		'epc_cri_hub_sync_page'
	);
}
add_action( 'admin_menu', 'epc_cri_hub_admin_menu' );

/**
 * Affiche l'écran unique de synchronisation.
 */
function epc_cri_hub_sync_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$result      = get_transient( 'epc_cri_hub_sync_result_' . get_current_user_id() );
	$auth_notice = get_transient( 'epc_cri_hub_auth_notice_' . get_current_user_id() );
	$last        = get_option( 'epc_cri_hub_last_sync' );
	$auth        = epc_cri_hub_get_auth();
	$has_auth    = epc_cri_hub_has_auth();
	$project_id  = epc_cri_hub_local_project_id();
	$source_id   = $project_id ? (int) get_post_meta( $project_id, '_epc_cri_project_id', true ) : 0;
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Synchronisation avec le CRI', 'erasmus-project-core' ); ?></h1>
		<?php if ( is_array( $result ) ) : ?>
			<?php delete_transient( 'epc_cri_hub_sync_result_' . get_current_user_id() ); ?>
			<?php $pull = isset( $result['pull'] ) && is_array( $result['pull'] ) ? $result['pull'] : array(); ?>
			<?php $push = isset( $result['push'] ) && is_array( $result['push'] ) ? $result['push'] : array(); ?>
			<?php if ( ! empty( $pull['error'] ) ) : ?>
				<div class="notice notice-error"><p><strong><?php echo esc_html__( 'Synchronisation impossible.', 'erasmus-project-core' ); ?></strong> <?php echo esc_html( (string) $pull['error'] ); ?></p></div>
			<?php else : ?>
				<div class="notice <?php echo empty( $pull['errors'] ) ? 'notice-success' : 'notice-warning'; ?> is-dismissible">
					<p><strong><?php echo esc_html__( 'Projet synchronisé depuis le CRI.', 'erasmus-project-core' ); ?></strong>
					<?php echo esc_html( sprintf( '« %s » (fiche CRI n°%d), correspondance URL %d %%.', $pull['project_title'], $pull['project_id'], $pull['match_score'] ) ); ?>
					<?php echo esc_html( sprintf( '%d partenaire(s) (%d créé(s), %d mis à jour).', $pull['partners_total'], $pull['partners_created'], $pull['partners_updated'] ) ); ?>
					<?php if ( 'updated' === $pull['logo'] ) : ?><?php echo esc_html__( 'Logo importé.', 'erasmus-project-core' ); ?><?php endif; ?></p>
					<?php if ( ! empty( $pull['errors'] ) ) : ?><ul><?php foreach ( $pull['errors'] as $error ) : ?><li><?php echo esc_html( (string) $error ); ?></li><?php endforeach; ?></ul><?php endif; ?>
				</div>
				<?php if ( ! empty( $push['error'] ) ) : ?>
					<div class="notice notice-error"><p><strong><?php echo esc_html__( 'Envoi des livrables impossible.', 'erasmus-project-core' ); ?></strong> <?php echo esc_html( (string) $push['error'] ); ?></p></div>
				<?php elseif ( empty( $push['skipped'] ) ) : ?>
					<div class="notice <?php echo empty( $push['errors'] ) ? 'notice-success' : 'notice-warning'; ?> is-dismissible">
						<p><strong><?php echo esc_html__( 'Livrables envoyés vers le CRI.', 'erasmus-project-core' ); ?></strong>
						<?php echo esc_html( sprintf( '%d ajouté(s), %d mis à jour, %d inchangé(s).', (int) $push['added'], (int) $push['updated'], (int) $push['unchanged'] ) ); ?>
						<?php if ( ! empty( $push['without_file'] ) ) : ?><?php echo esc_html( sprintf( '%d livrable(s) sans fichier ignoré(s).', (int) $push['without_file'] ) ); ?><?php endif; ?></p>
						<?php if ( ! empty( $push['errors'] ) ) : ?><ul><?php foreach ( $push['errors'] as $error ) : ?><li><?php echo esc_html( (string) $error ); ?></li><?php endforeach; ?></ul><?php endif; ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( is_array( $auth_notice ) ) : ?>
			<?php delete_transient( 'epc_cri_hub_auth_notice_' . get_current_user_id() ); ?>
			<div class="notice <?php echo 'success' === $auth_notice[0] ? 'notice-success' : 'notice-error'; ?> is-dismissible"><p><?php echo esc_html( (string) $auth_notice[1] ); ?></p></div>
		<?php endif; ?>

		<p><?php echo esc_html__( 'Un seul projet est synchronisé : celui dont l’URL du site web est la plus proche de l’adresse de ce sous-site parmi les projets hébergés par le CRI. Dans un premier temps, ce bouton récupère le projet et ses partenaires depuis le CRI. La remontée des livrables vers le CRI sera activée lorsque son fonctionnement aura été défini.', 'erasmus-project-core' ); ?></p>
		<p><?php echo esc_html( sprintf( 'Adresse de ce sous-site : %s', home_url( '/' ) ) ); ?>
		<?php if ( $source_id ) : ?><br><?php echo esc_html( sprintf( 'Projet CRI associé : fiche n°%d.', $source_id ) ); ?><?php endif; ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="epc_cri_hub_sync">
			<?php wp_nonce_field( 'epc_cri_hub_sync', 'epc_cri_hub_nonce' ); ?>
			<p><button type="submit" class="button button-primary"><?php echo esc_html__( 'Synchroniser avec le CRI', 'erasmus-project-core' ); ?></button></p>
		</form>

		<?php if ( is_array( $last ) && ! empty( $last['time'] ) ) : ?>
			<p><?php echo esc_html( sprintf( 'Dernière synchronisation : %s', wp_date( 'd/m/Y H:i', (int) $last['time'] ) ) ); ?></p>
		<?php endif; ?>
		<?php $auto_error = get_option( 'epc_cri_hub_last_auto_error' ); ?>
		<?php if ( is_array( $auto_error ) && ! empty( $auto_error['time'] ) ) : ?>
			<p><?php echo esc_html( sprintf( 'Dernier envoi automatique en erreur le %s : %s', wp_date( 'd/m/Y H:i', (int) $auto_error['time'] ), (string) $auto_error['message'] ) ); ?></p>
		<?php endif; ?>

		<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<hr>
			<h2><?php echo esc_html__( 'Accès API privée du site CRI', 'erasmus-project-core' ); ?></h2>
			<p><?php echo esc_html__( 'Dans l’administration du site CRI, créez un mot de passe d’application dans Users → Profile → Application Passwords, puis renseignez-le ici. Il n’est jamais affiché après enregistrement.', 'erasmus-project-core' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="epc_cri_hub_save_auth">
				<?php wp_nonce_field( 'epc_cri_hub_save_auth', 'epc_cri_hub_auth_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="epc_cri_username"><?php echo esc_html__( 'Identifiant WordPress', 'erasmus-project-core' ); ?></label></th>
						<td><input type="text" class="regular-text" id="epc_cri_username" name="epc_cri_username" value="<?php echo esc_attr( $auth['username'] ); ?>" autocomplete="username"></td>
					</tr>
					<tr>
						<th scope="row"><label for="epc_cri_app_password"><?php echo esc_html__( 'Mot de passe d’application', 'erasmus-project-core' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="epc_cri_app_password" name="epc_cri_app_password" value="" autocomplete="new-password" placeholder="<?php echo $has_auth ? esc_attr__( 'Mot de passe enregistré (laisser vide pour le conserver)', 'erasmus-project-core' ) : ''; ?>">
							<?php if ( $has_auth ) : ?><p class="description"><?php echo esc_html( 'Accès configuré pour ' . $auth['username'] . '.' ); ?></p><?php endif; ?>
						</td>
					</tr>
				</table>
				<p><button type="submit" class="button"><?php echo esc_html__( 'Enregistrer l’accès API', 'erasmus-project-core' ); ?></button></p>
			</form>
		<?php endif; ?>
	</div>
	<?php
}
