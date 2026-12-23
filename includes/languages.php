<?php
/**
 * Shared language helpers for project sites.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All languages available on the current project site, keyed by Polylang slug.
 *
 * @return array<string,string>
 */
function epc_language_choices() {
	$choices = array();
	if ( function_exists( 'pll_languages_list' ) ) {
		$slugs = pll_languages_list( array( 'fields' => 'slug' ) );
		$names = pll_languages_list( array( 'fields' => 'name' ) );
		if ( is_array( $slugs ) ) {
			foreach ( $slugs as $index => $slug ) {
				$slug = sanitize_key( (string) $slug );
				if ( '' !== $slug ) {
					$choices[ $slug ] = isset( $names[ $index ] ) ? sanitize_text_field( (string) $names[ $index ] ) : strtoupper( $slug );
				}
			}
		}
	}

	if ( empty( $choices ) ) {
		$enabled = get_option( 'epc_project_languages', array() );
		if ( is_array( $enabled ) ) {
			foreach ( $enabled as $slug ) {
				$slug = sanitize_key( (string) $slug );
				if ( '' !== $slug ) {
					$choices[ $slug ] = strtoupper( $slug );
				}
			}
		}
	}

	$source = epc_source_language();
	if ( '' !== $source && ! isset( $choices[ $source ] ) ) {
		$choices = array_merge( array( $source => strtoupper( $source ) ), $choices );
	}

	return $choices;
}

/**
 * English source language slug.
 *
 * @return string
 */
function epc_source_language() {
	$source = '';
	if ( function_exists( 'pll_default_language' ) ) {
		$source = (string) pll_default_language( 'slug' );
	}
	if ( '' === $source ) {
		$source = (string) get_option( 'epc_project_source_language', '' );
	}
	$source = sanitize_key( $source );
	return '' !== $source ? $source : 'en';
}

/**
 * Human-readable language label.
 *
 * @param string $slug Language slug.
 * @return string
 */
function epc_language_label( $slug ) {
	$choices = epc_language_choices();
	$slug    = sanitize_key( (string) $slug );
	return isset( $choices[ $slug ] ) ? $choices[ $slug ] : strtoupper( $slug );
}

/**
 * Translation target languages enabled on this site.
 *
 * @return array<string,string>
 */
function epc_enabled_translation_languages() {
	$choices = epc_language_choices();
	unset( $choices[ epc_source_language() ] );
	return $choices;
}

/**
 * Clean a list of language slugs, optionally restricted to an allowed map.
 *
 * @param mixed                  $values  Raw values.
 * @param array<string,mixed>|null $allowed Allowed language keys, or null for no restriction.
 * @return array<int,string>
 */
function epc_sanitize_language_list( $values, $allowed = null ) {
	if ( ! is_array( $values ) ) {
		$values = array( $values );
	}
	$out = array();
	foreach ( $values as $value ) {
		if ( ! is_scalar( $value ) ) {
			continue;
		}
		$slug = sanitize_key( (string) $value );
		if ( '' === $slug ) {
			continue;
		}
		if ( is_array( $allowed ) && ! array_key_exists( $slug, $allowed ) ) {
			continue;
		}
		$out[] = $slug;
	}
	return array_values( array_unique( $out ) );
}
