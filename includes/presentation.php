<?php
/**
 * Theme-facing footer and optional integrations.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function epc_add_palette_styles() {
	$settings = epc_get_settings();
	$css      = ':root{'
		. '--epu-primary:' . sanitize_hex_color( $settings['primary'] ) . ';'
		. '--epu-secondary:' . sanitize_hex_color( $settings['secondary'] ) . ';'
		. '--epu-accent:' . sanitize_hex_color( $settings['accent'] ) . ';'
		. '--epu-background:' . sanitize_hex_color( $settings['background'] ) . ';'
		. '--epu-background-alt:' . sanitize_hex_color( $settings['background_alt'] ) . ';'
		. '--epu-text:' . sanitize_hex_color( $settings['text'] ) . ';'
		. '}';
	wp_add_inline_style( 'erasmus-project-universal-style', $css );
}
add_action( 'wp_enqueue_scripts', 'epc_add_palette_styles', 20 );

function epc_central_settings() {
	$network = epc_get_network_settings();
	$central = array(
		'legal_mentions_url' => $network['legal_mentions_url'],
		'privacy_url'        => $network['privacy_url'],
		'cookies_url'        => $network['cookies_url'],
		'eu_logo_url'        => $network['eu_logo_url'],
	);

	if ( is_multisite() && ! empty( $network['portal_blog_id'] ) && get_current_blog_id() !== (int) $network['portal_blog_id'] ) {
		switch_to_blog( (int) $network['portal_blog_id'] );
		$portal_settings = get_option( 'epc_settings', array() );
		restore_current_blog();
		if ( is_array( $portal_settings ) ) {
			foreach ( array( 'legal_mentions_url', 'privacy_url', 'cookies_url' ) as $key ) {
				if ( empty( $central[ $key ] ) && ! empty( $portal_settings[ $key ] ) ) {
					$central[ $key ] = esc_url_raw( $portal_settings[ $key ], array( 'http', 'https' ) );
				}
			}
			if ( empty( $central['eu_logo_url'] ) && ! empty( $portal_settings['eu_logo_url'] ) ) {
				$central['eu_logo_url'] = esc_url_raw( $portal_settings['eu_logo_url'], array( 'http', 'https' ) );
			}
		}
	}

	return $central;
}

function epc_valid_social_url( $value ) {
	if ( ! is_string( $value ) || '' === trim( $value ) ) {
		return '';
	}
	$url = esc_url_raw( trim( $value ), array( 'http', 'https' ) );
	if ( '' === $url ) {
		return '';
	}
	$parts = wp_parse_url( $url );
	if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
		return '';
	}
	return $url;
}

function epc_get_social_profiles() {
	if ( ! function_exists( 'seopress_get_service' ) ) {
		return array();
	}
	$options = get_option( 'seopress_social_option_name', array() );
	if ( ! is_array( $options ) ) {
		return array();
	}

	$profiles = array(
		'facebook'  => array( 'label' => __( 'Facebook', 'erasmus-project-core' ), 'key' => 'seopress_social_accounts_facebook', 'icon' => '<path d="M13.5 8H11V6.2c0-.8.5-1 1-1h1.5V2.1L11.2 2C8.7 2 8 3.8 8 5.8V8H6v3h2v7h3v-7h2.3z"/>' ),
		'twitter'   => array( 'label' => __( 'X / Twitter', 'erasmus-project-core' ), 'key' => 'seopress_social_accounts_twitter', 'icon' => '<path d="M18.9 2H22l-6.8 7.8L23.2 22h-6.3L12 14.6 5.5 22H2.3l7.3-8.4L1.8 2h6.5l4.4 6.8zm-1.1 18h1.7L7.3 3.9H5.5z"/>' ),
		'instagram' => array( 'label' => __( 'Instagram', 'erasmus-project-core' ), 'key' => 'seopress_social_accounts_instagram', 'icon' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" class="epc-social-icon__dot"/>' ),
		'linkedin'  => array( 'label' => __( 'LinkedIn', 'erasmus-project-core' ), 'key' => 'seopress_social_accounts_linkedin', 'icon' => '<path d="M5 8.5A1.5 1.5 0 1 0 5 5.5a1.5 1.5 0 0 0 0 3zM3.7 10h2.6v8H3.7zm4.2 0h2.5v1.1h.1c.4-.7 1.3-1.4 2.7-1.4 2.8 0 3.3 1.8 3.3 4.1V18h-2.6v-3.7c0-.9 0-2.1-1.3-2.1s-1.5 1-1.5 2V18H7.9z"/>' ),
		'youtube'   => array( 'label' => __( 'YouTube', 'erasmus-project-core' ), 'key' => 'seopress_social_accounts_youtube', 'icon' => '<path d="M22 8a3 3 0 0 0-2.1-2.1C18 5.4 12 5.4 12 5.4s-6 0-7.9.5A3 3 0 0 0 2 8a31 31 0 0 0-.5 4 31 31 0 0 0 .5 4 3 3 0 0 0 2.1 2.1c1.9.5 7.9.5 7.9.5s6 0 7.9-.5A3 3 0 0 0 22 16a31 31 0 0 0 .5-4 31 31 0 0 0-.5-4zM10 15.5v-7l6 3.5z"/>' ),
		'pinterest' => array( 'label' => __( 'Pinterest', 'erasmus-project-core' ), 'key' => 'seopress_social_accounts_pinterest', 'icon' => '<path d="M12 2a10 10 0 0 0-3.6 19.3c0-.8 0-1.8.2-2.6l1.3-5.5s-.3-.6-.3-1.5c0-1.4.8-2.5 1.9-2.5.9 0 1.3.7 1.3 1.5 0 .9-.6 2.2-.9 3.5-.3 1 .5 1.8 1.5 1.8 1.8 0 3-2.3 3-5 0-2.1-1.4-3.7-4-3.7-2.9 0-4.7 2.2-4.7 4.6 0 .8.2 1.4.6 1.8.2.2.2.3.1.6l-.2.8c-.1.3-.3.4-.6.3-1.3-.5-1.9-1.9-1.9-3.5 0-2.6 2.2-5.8 6.8-5.8 3.6 0 6 2.6 6 5.5 0 3.8-2.1 6.7-5.2 6.7-1 0-2-.6-2.4-1.2l-.7 2.7c-.2.9-.7 1.8-1 2.5A10 10 0 1 0 12 2z"/>' ),
	);

	$valid = array();
	foreach ( $profiles as $network => $profile ) {
		if ( ! isset( $options[ $profile['key'] ] ) ) {
			continue;
		}
		$url = epc_valid_social_url( $options[ $profile['key'] ] );
		if ( $url ) {
			$valid[ $network ] = array(
				'label' => $profile['label'],
				'url'   => $url,
				'icon'  => $profile['icon'],
			);
		}
	}

	return $valid;
}

function epc_render_social_links() {
	$settings = epc_get_settings();
	$profiles = ! empty( $settings['socials_enabled'] ) ? epc_get_social_profiles() : array();
	if ( empty( $profiles ) ) {
		return '';
	}

	$html = '<nav class="epu-social-wrap" aria-label="' . esc_attr__( 'Social media', 'erasmus-project-core' ) . '"><ul class="epu-social">';
	foreach ( $profiles as $profile ) {
		$html .= '<li><a href="' . esc_url( $profile['url'] ) . '" rel="me noopener noreferrer" target="_blank" aria-label="' . esc_attr( $profile['label'] ) . '"><svg class="epc-social-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $profile['icon'] . '</svg></a></li>';
	}
	$html .= '</ul></nav>';

	return wp_kses(
		$html,
		array(
			'nav'  => array( 'class' => true, 'aria-label' => true ),
			'ul'   => array( 'class' => true ),
			'li'   => array(),
			'a'    => array( 'href' => true, 'rel' => true, 'target' => true, 'aria-label' => true ),
			'svg'  => array( 'class' => true, 'viewbox' => true, 'aria-hidden' => true, 'focusable' => true ),
			'path' => array( 'd' => true ),
			'rect' => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true ),
			'circle' => array( 'cx' => true, 'cy' => true, 'r' => true, 'class' => true ),
		)
	);
}

/**
 * Creative Commons licences that can be displayed on a deliverable.
 *
 * @return array<string, array{label: string, badge: string, url: string}>
 */
function epc_get_license_types() {
	$types = array(
		'cc-by-sa'    => array(
			'label' => 'CC BY-SA 4.0',
			'badge' => 'cc-by-sa.png',
			'url'   => 'https://creativecommons.org/licenses/by-sa/4.0/',
		),
		'cc-by-nc-sa' => array(
			'label' => 'CC BY-NC-SA 4.0',
			'badge' => 'cc-by-nc-sa.png',
			'url'   => 'https://creativecommons.org/licenses/by-nc-sa/4.0/',
		),
	);
	return apply_filters( 'epc_license_types', $types );
}

/**
 * Licence selected on a deliverable, or an empty array when none is set.
 */
function epc_get_deliverable_license( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return array();
	}
	$slug  = epc_get_content_value( $post_id, 'license', 'license' );
	$slug  = is_scalar( $slug ) ? sanitize_key( (string) $slug ) : '';
	$types = epc_get_license_types();
	if ( '' === $slug || ! isset( $types[ $slug ] ) ) {
		return array();
	}
	$license         = $types[ $slug ];
	$license['slug'] = $slug;
	return $license;
}

/**
 * Badge linked to the licence deed, used on deliverable pages and cards.
 */
function epc_deliverable_license_html( $post_id ) {
	$license = epc_get_deliverable_license( $post_id );
	if ( empty( $license ) ) {
		return '';
	}
	$src = plugins_url( 'assets/cc/' . $license['badge'], EPC_PLUGIN_FILE );
	$alt = sprintf(
		/* translators: %s: Creative Commons licence name, e.g. CC BY-SA 4.0. */
		__( 'Creative Commons licence: %s', 'erasmus-project-core' ),
		$license['label']
	);
	return '<p class="epc-license"><a class="epc-license__link" rel="license noopener noreferrer" href="' . esc_url( $license['url'] ) . '" target="_blank"><img class="epc-license__badge" src="' . esc_url( $src ) . '" alt="' . esc_attr( $alt ) . '" width="120" height="45" loading="lazy" decoding="async"></a></p>';
}

function epc_deliverable_license_shortcode( $atts = array() ) {
	$atts    = shortcode_atts( array( 'post_id' => 0 ), $atts, 'epc_deliverable_license' );
	$post_id = absint( $atts['post_id'] );
	if ( ! $post_id ) {
		$post_id = get_the_ID();
	}
	if ( ! $post_id || 'epc_deliverable' !== get_post_type( $post_id ) ) {
		return '';
	}
	return epc_deliverable_license_html( $post_id );
}
add_shortcode( 'epc_deliverable_license', 'epc_deliverable_license_shortcode' );

function epc_project_footer_shortcode() {
	$settings = epc_get_settings();
	$central  = epc_central_settings();
	$name     = $settings['project_name'] ? $settings['project_name'] : get_bloginfo( 'name' );
	$logo_id  = absint( $settings['project_logo_id'] );
	$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
	$eu_logo  = $settings['eu_logo_url'] ? $settings['eu_logo_url'] : $central['eu_logo_url'];
	$eu_logo  = epc_valid_social_url( $eu_logo );
	if ( ! $eu_logo ) {
		$eu_logo = plugins_url( 'assets/eu/co-funded-by-the-eu.png', EPC_PLUGIN_FILE );
	}

	ob_start();
	?>
	<footer class="epu-footer">
		<div class="epu-footer__inner">
			<div class="epu-footer__project">
				<?php if ( $logo_url ) : ?>
					<img class="epu-footer__logo" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $name ); ?>">
				<?php endif; ?>
				<p><strong><?php echo esc_html( $name ); ?></strong><?php if ( $settings['acronym'] ) : ?> (<?php echo esc_html( $settings['acronym'] ); ?>)<?php endif; ?></p>
				<?php if ( $settings['start_date'] || $settings['end_date'] ) : ?>
					<p><?php echo esc_html( trim( $settings['start_date'] . ( $settings['end_date'] ? ' – ' . $settings['end_date'] : '' ) ) ); ?></p>
				<?php endif; ?>
				<?php if ( $settings['manager_notice'] ) : ?>
					<p><?php echo esc_html( $settings['manager_notice'] ); ?></p>
				<?php endif; ?>
				<?php echo epc_render_social_links(); ?>
			</div>
			<div class="epu-footer__newsletter">
				<?php echo function_exists( 'epc_newsletter_form' ) ? epc_newsletter_form() : ''; ?>
			</div>
			<div class="epu-footer__legal">
				<div class="epu-footer__eu">
					<?php if ( $eu_logo ) : ?>
						<img class="epu-footer__eu-logo" src="<?php echo esc_url( $eu_logo ); ?>" alt="<?php echo esc_attr__( 'Co-funded by the European Union', 'erasmus-project-core' ); ?>">
					<?php endif; ?>
					<?php if ( $settings['agreement_number'] ) : ?>
						<p class="epu-footer__eu-code"><?php echo esc_html( sprintf( /* translators: %s: Erasmus+ project code. */ __( 'Project code: %s', 'erasmus-project-core' ), $settings['agreement_number'] ) ); ?></p>
					<?php endif; ?>
					<?php
					$disclaimer = $settings['eu_disclaimer'];
					if ( '' === trim( (string) $disclaimer ) ) {
						$disclaimer = epc_eu_default_disclaimer();
					}
					if ( $disclaimer && function_exists( 'pll__' ) ) {
						$disclaimer = pll__( $disclaimer );
					}
					if ( $disclaimer ) :
						?>
						<p class="epu-footer__disclaimer"><?php echo esc_html( $disclaimer ); ?></p>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</footer>
	<?php
	$html = ob_get_clean();
	return trim( preg_replace( '/>\s+</', '><', $html ) );
}
add_shortcode( 'epc_project_footer', 'epc_project_footer_shortcode' );

function epc_language_switcher_shortcode() {
	if ( ! function_exists( 'pll_the_languages' ) ) {
		return '';
	}
	return wp_kses_post(
		(string) pll_the_languages(
			array(
				'show_flags' => 0,
				'show_names' => 1,
				'dropdown'   => 0,
				'echo'       => 0,
			)
		)
	);
}
add_shortcode( 'epc_language_switcher', 'epc_language_switcher_shortcode' );

function epc_get_content_value( $post_id, $acf_name, $meta_name ) {
	if ( function_exists( 'get_field' ) ) {
		$value = get_field( $acf_name, $post_id );
		if ( null !== $value && false !== $value && '' !== $value ) {
			return $value;
		}
	}
	return get_post_meta( $post_id, '_epc_' . $meta_name, true );
}

function epc_content_logo_shortcode( $post_type ) {
	$post_id = get_the_ID();
	if ( ! $post_id || $post_type !== get_post_type( $post_id ) ) {
		return '';
	}

	$logo = epc_get_content_value( $post_id, 'logo', 'logo' );
	if ( is_array( $logo ) && isset( $logo['ID'] ) ) {
		$logo = $logo['ID'];
	}
	$logo_id = $logo ? absint( $logo ) : get_post_thumbnail_id( $post_id );
	if ( ! $logo_id ) {
		return '';
	}

	return wp_get_attachment_image(
		$logo_id,
		'large',
		false,
		array(
			'class' => 'epc-content-logo',
			'alt'   => get_the_title( $post_id ),
		)
	);
}

function epc_project_logo_shortcode() {
	return epc_content_logo_shortcode( 'epc_project' );
}
add_shortcode( 'epc_project_logo', 'epc_project_logo_shortcode' );

function epc_partner_logo_shortcode() {
	return epc_content_logo_shortcode( 'partner' );
}
add_shortcode( 'epc_partner_logo', 'epc_partner_logo_shortcode' );

function epc_project_details_shortcode() {
	$post_id = get_the_ID();
	if ( ! $post_id || 'epc_project' !== get_post_type( $post_id ) ) {
		return '';
	}
	$labels = array(
		'acronym'          => __( 'Acronym', 'erasmus-project-core' ),
		'agreement_number' => __( 'Erasmus+ agreement number', 'erasmus-project-core' ),
		'programme'        => __( 'Programme', 'erasmus-project-core' ),
		'start_date'       => __( 'Start date', 'erasmus-project-core' ),
		'end_date'         => __( 'End date', 'erasmus-project-core' ),
		'coordinator'      => __( 'Coordinator', 'erasmus-project-core' ),
		'funding'          => __( 'Funding', 'erasmus-project-core' ),
		'website'          => __( 'Project website', 'erasmus-project-core' ),
	);
	$output = '';
	foreach ( $labels as $key => $label ) {
		$value = epc_get_content_value( $post_id, $key, $key );
		if ( '' === $value || null === $value ) {
			continue;
		}
		if ( 'website' === $key ) {
			$url = epc_valid_social_url( $value );
			if ( ! $url ) {
				continue;
			}
			$value = '<a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a>';
		} else {
			$value = esc_html( $value );
		}
		$output .= '<dt>' . esc_html( $label ) . '</dt><dd>' . $value . '</dd>';
	}
	return $output ? '<dl class="epc-project-details">' . $output . '</dl>' : '';
}
add_shortcode( 'epc_project_details', 'epc_project_details_shortcode' );

function epc_partner_details_shortcode() {
	$post_id = get_the_ID();
	if ( ! $post_id || 'partner' !== get_post_type( $post_id ) ) {
		return '';
	}
	$country = epc_get_content_value( $post_id, 'country', 'country' );
	$website = epc_valid_social_url( epc_get_content_value( $post_id, 'website', 'website' ) );
	$facebook = epc_valid_social_url( epc_get_content_value( $post_id, 'facebook_page', 'facebook_page' ) );
	$contact = epc_get_content_value( $post_id, 'contact-name', 'contact-name' );
	$function = epc_get_content_value( $post_id, 'function', 'function' );
	$output  = '';
	$flag = epc_partner_flag_shortcode_for_post( $post_id );
	if ( $country ) {
		$output .= '<p class="epc-partner-country">' . $flag . '<strong>' . esc_html__( 'Country', 'erasmus-project-core' ) . ':</strong> ' . esc_html( $country ) . '</p>';
	} elseif ( $flag ) {
		$output .= '<p class="epc-partner-country">' . $flag . '</p>';
	}
	if ( $contact ) {
		$output .= '<p><strong>' . esc_html__( 'Contact', 'erasmus-project-core' ) . ':</strong> ' . esc_html( $contact );
		if ( $function ) {
			$output .= ' <span>(' . esc_html( $function ) . ')</span>';
		}
		$output .= '</p>';
	}
	if ( $website ) {
		$output .= '<p><a href="' . esc_url( $website ) . '" rel="noopener noreferrer">' . esc_html__( 'Visit partner website', 'erasmus-project-core' ) . '</a></p>';
	}
	if ( $facebook ) {
		$output .= '<p><a href="' . esc_url( $facebook ) . '" rel="noopener noreferrer">' . esc_html__( 'Partner Facebook page', 'erasmus-project-core' ) . '</a></p>';
	}
	return $output;
}
add_shortcode( 'epc_partner_details', 'epc_partner_details_shortcode' );

function epc_partner_flag_shortcode_for_post( $post_id ) {
	$current_post_id = get_the_ID();
	if ( (int) $current_post_id !== (int) $post_id ) {
		return '';
	}
	return epc_partner_flag_shortcode();
}

function epc_deliverable_resources_shortcode() {
	$post_id = get_the_ID();
	if ( ! $post_id || 'epc_deliverable' !== get_post_type( $post_id ) ) {
		return '';
	}
	$file_id = epc_get_content_value( $post_id, 'file', 'file_id' );
	if ( is_array( $file_id ) && isset( $file_id['ID'] ) ) {
		$file_id = $file_id['ID'];
	}
	$external_url = epc_valid_social_url( epc_get_content_value( $post_id, 'external_url', 'external_url' ) );
	$page_id      = epc_get_content_value( $post_id, 'detail_page', 'page_id' );
	$project_id   = epc_get_content_value( $post_id, 'project', 'project_id' );
	$html         = '';

	if ( $file_id ) {
		$file_url = wp_get_attachment_url( absint( $file_id ) );
		if ( $file_url ) {
			$html .= '<p><a href="' . esc_url( $file_url ) . '">' . esc_html__( 'Download this deliverable', 'erasmus-project-core' ) . '</a></p>';
		}
	}
	if ( $external_url ) {
		$html .= '<p><a href="' . esc_url( $external_url ) . '" rel="noopener noreferrer">' . esc_html__( 'Open the external resource', 'erasmus-project-core' ) . '</a></p>';
	}
	if ( $page_id && 'page' === get_post_type( absint( $page_id ) ) ) {
		$html .= '<p><a href="' . esc_url( get_permalink( $page_id ) ) . '">' . esc_html__( 'Read the detailed page', 'erasmus-project-core' ) . '</a></p>';
	}
	if ( $project_id && 'epc_project' === get_post_type( absint( $project_id ) ) ) {
		$html .= '<p><a href="' . esc_url( get_permalink( $project_id ) ) . '">' . esc_html__( 'View associated project', 'erasmus-project-core' ) . '</a></p>';
	}

	return $html;
}
add_shortcode( 'epc_deliverable_resources', 'epc_deliverable_resources_shortcode' );
