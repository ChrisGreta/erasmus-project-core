<?php
/**
 * Newsletter subscription form, storage and admin list.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Private post type used to keep newsletter subscribers.
 */
function epc_register_subscriber_post_type() {
	register_post_type(
		'epc_subscriber',
		array(
			'labels'              => array(
				'name'               => __( 'Newsletter subscribers', 'erasmus-project-core' ),
				'singular_name'      => __( 'Newsletter subscriber', 'erasmus-project-core' ),
				'menu_name'          => __( 'Newsletter', 'erasmus-project-core' ),
				'all_items'          => __( 'All subscribers', 'erasmus-project-core' ),
				'add_new'            => __( 'Add subscriber', 'erasmus-project-core' ),
				'add_new_item'       => __( 'Add subscriber', 'erasmus-project-core' ),
				'edit_item'          => __( 'Subscriber', 'erasmus-project-core' ),
				'new_item'           => __( 'New subscriber', 'erasmus-project-core' ),
				'view_item'          => __( 'View subscriber', 'erasmus-project-core' ),
				'search_items'       => __( 'Search subscribers', 'erasmus-project-core' ),
				'not_found'          => __( 'No subscribers yet.', 'erasmus-project-core' ),
				'not_found_in_trash' => __( 'No subscribers in the trash.', 'erasmus-project-core' ),
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_rest'        => false,
			'query_var'           => false,
			'rewrite'             => false,
			'has_archive'         => false,
			'menu_icon'           => 'dashicons-email-alt',
			'menu_position'       => 26,
			'supports'            => array( 'title' ),
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		)
	);
}
add_action( 'init', 'epc_register_subscriber_post_type' );

/**
 * Mini newsletter subscription form used in the footer.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function epc_newsletter_form( $atts = array() ) {
	$atts = shortcode_atts(
		array(
			'title' => __( 'Newsletter', 'erasmus-project-core' ),
			'intro' => __( 'Project news, events and resources, directly in your inbox.', 'erasmus-project-core' ),
		),
		$atts,
		'epc_newsletter_form'
	);

	$status = isset( $_GET['epc_newsletter'] ) ? sanitize_key( wp_unslash( (string) $_GET['epc_newsletter'] ) ) : '';
	$messages = array(
		'ok'      => __( 'Thank you! You are subscribed to the newsletter.', 'erasmus-project-core' ),
		'exists'  => __( 'This email address is already subscribed.', 'erasmus-project-core' ),
		'invalid' => __( 'Please enter a valid email address.', 'erasmus-project-core' ),
		'error'   => __( 'The subscription could not be saved. Please try again later.', 'erasmus-project-core' ),
	);
	$message = isset( $messages[ $status ] ) ? $messages[ $status ] : '';
	$is_error = in_array( $status, array( 'invalid', 'error' ), true );
	$email_value = isset( $_GET['epc_newsletter_email'] ) ? sanitize_email( wp_unslash( (string) $_GET['epc_newsletter_email'] ) ) : '';

	ob_start();
	?>
	<div class="epc-newsletter" id="epc-newsletter">
		<h2 class="epc-newsletter__title"><?php echo esc_html( $atts['title'] ); ?></h2>
		<?php if ( $atts['intro'] ) : ?>
			<p class="epc-newsletter__intro"><?php echo esc_html( $atts['intro'] ); ?></p>
		<?php endif; ?>
		<?php if ( $message ) : ?>
			<p class="epc-newsletter__status<?php echo $is_error ? ' epc-newsletter__status--error' : ''; ?>" role="status" aria-live="polite"><?php echo esc_html( $message ); ?></p>
		<?php endif; ?>
		<form class="epc-newsletter__form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="epc_newsletter_subscribe">
			<?php wp_nonce_field( 'epc_newsletter_subscribe', 'epc_newsletter_nonce' ); ?>
			<p class="epc-newsletter__hp" aria-hidden="true">
				<label><?php esc_html_e( 'Leave this field empty', 'erasmus-project-core' ); ?><input type="text" name="epc_newsletter_website" value="" tabindex="-1" autocomplete="off"></label>
			</p>
			<label class="epc-newsletter__field" for="epc-newsletter-email">
				<span class="screen-reader-text"><?php esc_html_e( 'Email address', 'erasmus-project-core' ); ?></span>
				<input class="epc-newsletter__input" id="epc-newsletter-email" name="epc_newsletter_email" type="email" required autocomplete="email" placeholder="<?php echo esc_attr__( 'Your email address', 'erasmus-project-core' ); ?>" value="<?php echo esc_attr( $email_value ); ?>">
			</label>
			<button class="epc-btn epc-btn--accent epc-newsletter__button" type="submit"><?php esc_html_e( 'Subscribe', 'erasmus-project-core' ); ?></button>
			<p class="epc-newsletter__consent"><?php esc_html_e( 'Your email is only used for project news. You can ask to be removed at any time.', 'erasmus-project-core' ); ?></p>
		</form>
	</div>
	<?php
	$html = ob_get_clean();
	return trim( preg_replace( '/>\s+</', '><', $html ) );
}
add_shortcode( 'epc_newsletter_form', 'epc_newsletter_form' );

/**
 * Redirect back to the page holding the form with a status message.
 *
 * @param string $status Status key.
 * @return string
 */
function epc_newsletter_redirect_url( $status ) {
	$redirect = wp_get_referer();
	if ( ! $redirect ) {
		$redirect = home_url( '/' );
	}
	$redirect = remove_query_arg( array( 'epc_newsletter', 'epc_newsletter_email' ), $redirect );
	$redirect = add_query_arg( 'epc_newsletter', $status, $redirect );
	return $redirect . '#epc-newsletter';
}

/**
 * Handle a newsletter subscription submitted from the footer form.
 */
function epc_newsletter_handle_subscription() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : '';
	if ( 'POST' !== $method ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	$nonce = isset( $_POST['epc_newsletter_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['epc_newsletter_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'epc_newsletter_subscribe' ) ) {
		wp_safe_redirect( epc_newsletter_redirect_url( 'invalid' ) );
		exit;
	}

	if ( ! empty( $_POST['epc_newsletter_website'] ) ) {
		wp_safe_redirect( epc_newsletter_redirect_url( 'ok' ) );
		exit;
	}

	$email = isset( $_POST['epc_newsletter_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['epc_newsletter_email'] ) ) : '';
	if ( '' === $email || ! is_email( $email ) ) {
		wp_safe_redirect( epc_newsletter_redirect_url( 'invalid' ) );
		exit;
	}

	$existing = get_posts(
		array(
			'post_type'        => 'epc_subscriber',
			'post_status'      => 'any',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'meta_key'         => '_epc_subscriber_email',
			'meta_value'       => $email,
			'suppress_filters' => true,
			'no_found_rows'    => true,
		)
	);
	if ( ! empty( $existing ) ) {
		wp_safe_redirect( epc_newsletter_redirect_url( 'exists' ) );
		exit;
	}

	$source = wp_get_referer();
	$source = $source ? esc_url_raw( $source ) : home_url( '/' );
	$subscriber_id = wp_insert_post(
		array(
			'post_type'   => 'epc_subscriber',
			'post_status' => 'publish',
			'post_title'  => $email,
			'post_content' => '',
		),
		true
	);
	if ( is_wp_error( $subscriber_id ) || ! $subscriber_id ) {
		wp_safe_redirect( epc_newsletter_redirect_url( 'error' ) );
		exit;
	}

	update_post_meta( $subscriber_id, '_epc_subscriber_email', $email );
	update_post_meta( $subscriber_id, '_epc_subscriber_source', $source );
	update_post_meta( $subscriber_id, '_epc_subscriber_date', current_time( 'mysql' ) );
	do_action( 'epc_newsletter_subscribed', $subscriber_id, $email );

	wp_safe_redirect( epc_newsletter_redirect_url( 'ok' ) );
	exit;
}
add_action( 'admin_post_nopriv_epc_newsletter_subscribe', 'epc_newsletter_handle_subscription' );
add_action( 'admin_post_epc_newsletter_subscribe', 'epc_newsletter_handle_subscription' );
