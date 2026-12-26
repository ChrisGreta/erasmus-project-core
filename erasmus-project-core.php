<?php
/**
 * Plugin Name: Erasmus Project Core
 * Description: Site-local project settings and content types for the Erasmus Project Universal theme.
 * Version: 1.14.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Text Domain: erasmus-project-core
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EPC_VERSION', '1.14.0' );
define( 'EPC_PATH', plugin_dir_path( __FILE__ ) );
define( 'EPC_PLUGIN_FILE', plugin_basename( __FILE__ ) );

require_once EPC_PATH . 'includes/post-types.php';
require_once EPC_PATH . 'includes/settings.php';
require_once EPC_PATH . 'includes/languages.php';
require_once EPC_PATH . 'includes/acf-fields.php';
require_once EPC_PATH . 'includes/flags.php';
require_once EPC_PATH . 'includes/presentation.php';
require_once EPC_PATH . 'includes/translators.php';
require_once EPC_PATH . 'includes/partner-users.php';
require_once EPC_PATH . 'includes/kanban.php';
require_once EPC_PATH . 'includes/kanban-admin.php';
require_once EPC_PATH . 'includes/deck.php';
require_once EPC_PATH . 'includes/site-content.php';
require_once EPC_PATH . 'includes/handbook-import.php';
require_once EPC_PATH . 'includes/partners-map.php';
require_once EPC_PATH . 'includes/newsletter.php';
require_once EPC_PATH . 'includes/wizard.php';
require_once EPC_PATH . 'includes/setup-wizard-notice.php';
require_once EPC_PATH . 'includes/cri-sync.php';
require_once EPC_PATH . 'includes/data-fixes.php';


/**
 * Profil par défaut du coordonnateur Greta Auvergne, reconnu par son nom
 * ou par l'une de ses URLs (y compris le sous-domaine new. du CRI).
 *
 * @param string $coordinator Nom du coordonnateur.
 * @param string $website     URL connue du coordonnateur.
 * @return array
 */
function epc_default_greta_partner_profile( $coordinator = '', $website = '', $context = '' ) {
	$name = strtolower( remove_accents( trim( wp_strip_all_tags( (string) $coordinator ) ) ) );
	$context_name = strtolower( remove_accents( trim( wp_strip_all_tags( (string) $context ) ) ) );
	$haystack = trim( $name . ' ' . $context_name );
	$url  = trim( (string) $website );
	$host = strtolower( (string) wp_parse_url( preg_match( '#^https?://#i', $url ) ? $url : 'https://' . $url, PHP_URL_HOST ) );
	$known = ( false !== strpos( $name, 'greta' ) || false !== strpos( $name, 'auvergne' ) || preg_match( '/\bwe[-\s]?net\b/i', $haystack ) );
	if ( preg_match( '/(^|\.)(greta-auvergne\.fr|conseil-recherche-innovation\.net)$/', $host ) ) {
		$known = true;
	}
	if ( ! $known ) {
		return array();
	}
	return array(
		'name'         => 'Greta Auvergne',
		'website'      => 'https://www.greta-auvergne.fr',
		'country'      => 'France',
		'flag_code'    => 'fr',
		'contact_name' => 'Pierre Carrolaggi',
		'email'        => 'pierre.carrolaggi@ac-clermont.fr',
	);
}

/**
 * Indique si une fiche partenaire correspond au coordonnateur Greta Auvergne.
 *
 * @param int   $post_id Fiche partenaire.
 * @param array $profile Profil de référence.
 * @return bool
 */
function epc_partner_matches_greta_profile( $post_id, $profile = array() ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || ( empty( $profile ) && ! is_array( $profile ) ) ) {
		return false;
	}
	$profile = $profile ? $profile : epc_default_greta_partner_profile( 'Greta Auvergne' );
	if ( empty( $profile ) ) {
		return false;
	}
	$title = strtolower( remove_accents( trim( wp_strip_all_tags( (string) get_the_title( $post_id ) ) ) ) );
	$target_title = strtolower( remove_accents( $profile['name'] ) );
	if ( $title === $target_title || ( false !== strpos( $title, 'greta' ) && false !== strpos( $title, 'auvergne' ) ) ) {
		return true;
	}
	$website = '';
	if ( function_exists( 'get_field' ) ) {
		$website = (string) get_field( 'website', $post_id, false );
	}
	if ( '' === $website ) {
		$website = (string) get_post_meta( $post_id, '_epc_website', true );
	}
	if ( '' === $website ) {
		$website = (string) get_post_meta( $post_id, 'website', true );
	}
	$host = strtolower( (string) wp_parse_url( preg_match( '#^https?://#i', $website ) ? $website : 'https://' . $website, PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', $host );
	$host = preg_replace( '/^new\./', '', $host );
	if ( in_array( $host, array( 'greta-auvergne.fr', 'conseil-recherche-innovation.net' ), true ) ) {
		return true;
	}
	return false;
}

function epc_load_textdomain() {
	load_plugin_textdomain( 'erasmus-project-core', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'epc_load_textdomain' );
