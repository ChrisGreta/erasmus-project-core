<?php
/**
 * Setup Wizard notice on the Plugins screen, dismiss handling and plugin row
 * shortcut.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * User meta key storing the dismissal for the current network.
 */
function epc_setup_wizard_notice_dismissed_key() {
	return 'epc_wizard_notice_dismissed_' . absint( get_current_network_id() );
}

/**
 * Whether the current user dismissed the notice on this network.
 */
function epc_setup_wizard_notice_is_dismissed() {
	return (bool) get_user_meta( get_current_user_id(), epc_setup_wizard_notice_dismissed_key(), true );
}

/**
 * Setup Wizard URL.
 */
function epc_setup_wizard_url() {
	return network_admin_url( 'sites.php?page=epc-project-wizard' );
}

/**
 * Whether the current request may display the notice.
 */
function epc_setup_wizard_notice_is_visible() {
	if ( ! is_multisite() || ! is_network_admin() || ! current_user_can( 'manage_network_options' ) || epc_setup_wizard_notice_is_dismissed() ) {
		return false;
	}
	global $pagenow;
	return in_array( $pagenow, array( 'plugins.php', 'index.php' ), true );
}

/**
 * Auto-dismiss the notice as soon as the wizard reports a completed site.
 */
function epc_setup_wizard_notice_maybe_mark_completed() {
	if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) ) {
		return;
	}
	$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'epc-project-wizard' === $page && isset( $_GET['completed'], $_GET['site_id'] ) ) {
		update_user_meta( get_current_user_id(), epc_setup_wizard_notice_dismissed_key(), 1 );
	}
}

/**
 * Render the welcome notice, similar to the Polylang setup wizard notice.
 */
function epc_render_setup_wizard_notice() {
	if ( ! epc_setup_wizard_notice_is_visible() ) {
		return;
	}
	$state       = function_exists( 'epc_wizard_get_state' ) ? epc_wizard_get_state() : array();
	$in_progress = ! empty( $state );
	$wizard_url  = epc_setup_wizard_url();
	$dismiss_url = wp_nonce_url(
		network_admin_url( 'admin-post.php?action=epc_dismiss_wizard_notice' ),
		'epc_dismiss_wizard_notice'
	);
	?>
	<div class="notice epc-wizard-notice">
		<style>
			.epc-wizard-notice{position:relative;background:#fff;border:0;border-left:4px solid #16497E;box-shadow:0 1px 1px rgba(0,0,0,.04);padding:18px 48px 18px 20px;margin:16px 0 18px;box-sizing:border-box;}
			.epc-wizard-notice__title{margin:0 0 12px;font-size:14px;line-height:1.55;color:#1d2327;max-width:900px;}
			.epc-wizard-notice__actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0;}
			.epc-wizard-notice__actions .button{display:inline-flex;align-items:center;justify-content:center;min-height:34px;padding:4px 14px;font-size:13px;line-height:1.5;border-radius:4px;}
			.epc-wizard-notice__actions .button-primary{background:#16497E;border-color:#16497E;color:#fff;}
			.epc-wizard-notice__actions .button-primary:hover,.epc-wizard-notice__actions .button-primary:focus{background:#0f355d;border-color:#0f355d;color:#fff;}
			.epc-wizard-notice__actions .epc-wizard-notice__skip{background:#fff;border:1px solid #16497E;color:#16497E;}
			.epc-wizard-notice__actions .epc-wizard-notice__skip:hover,.epc-wizard-notice__actions .epc-wizard-notice__skip:focus{background:#f0f5fb;border-color:#0f355d;color:#0f355d;}
			.epc-wizard-notice__close{position:absolute;top:12px;right:12px;display:inline-flex;width:28px;height:28px;align-items:center;justify-content:center;color:#646970;text-decoration:none;border-radius:4px;}
			.epc-wizard-notice__close:hover,.epc-wizard-notice__close:focus{color:#1d2327;background:#f0f0f1;}
			.epc-wizard-notice__close .dashicons{font-size:20px;width:20px;height:20px;line-height:20px;}
			@media screen and (max-width:782px){.epc-wizard-notice{padding:14px 44px 14px 16px;}.epc-wizard-notice__actions{gap:8px;}}
		</style>
		<a class="epc-wizard-notice__close" href="<?php echo esc_url( $dismiss_url ); ?>" aria-label="<?php esc_attr_e( 'Dismiss this notice', 'erasmus-project-core' ); ?>">
			<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
		</a>
		<p class="epc-wizard-notice__title">
			<?php if ( $in_progress ) : ?>
				<strong><?php esc_html_e( 'Welcome back to Erasmus Project Core', 'erasmus-project-core' ); ?></strong> - <?php esc_html_e( 'Your project-site setup is waiting to be finished. Resume the Setup Wizard to create the site, its partners, its languages, the translator accounts and its colour palette.', 'erasmus-project-core' ); ?>
			<?php else : ?>
				<strong><?php esc_html_e( 'Welcome to Erasmus Project Core', 'erasmus-project-core' ); ?></strong> - <?php esc_html_e( 'You are almost ready to start building Erasmus+ project sites! The Setup Wizard creates a project site with its partners, Polylang languages, translator accounts and colour palette.', 'erasmus-project-core' ); ?>
			<?php endif; ?>
		</p>
		<p class="epc-wizard-notice__actions">
			<a class="button button-primary" href="<?php echo esc_url( $wizard_url ); ?>">
				<?php echo esc_html( $in_progress ? __( 'Resume the Setup Wizard', 'erasmus-project-core' ) : __( 'Run the Setup Wizard', 'erasmus-project-core' ) ); ?>
			</a>
			<a class="button epc-wizard-notice__skip" href="<?php echo esc_url( $dismiss_url ); ?>">
				<?php esc_html_e( 'Skip setup', 'erasmus-project-core' ); ?>
			</a>
		</p>
	</div>
	<?php
}
add_action( 'network_admin_notices', 'epc_setup_wizard_notice_maybe_mark_completed', 1 );
add_action( 'admin_notices', 'epc_setup_wizard_notice_maybe_mark_completed', 1 );
add_action( 'network_admin_notices', 'epc_render_setup_wizard_notice', 10 );
add_action( 'admin_notices', 'epc_render_setup_wizard_notice', 10 );

/**
 * Persist the dismissal for the current user on this network.
 */
function epc_dismiss_setup_wizard_notice() {
	if ( ! current_user_can( 'manage_network_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to dismiss this notice.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'epc_dismiss_wizard_notice' );
	update_user_meta( get_current_user_id(), epc_setup_wizard_notice_dismissed_key(), 1 );
	$redirect = wp_get_referer();
	if ( ! $redirect ) {
		$redirect = network_admin_url( 'plugins.php' );
	}
	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_epc_dismiss_wizard_notice', 'epc_dismiss_setup_wizard_notice' );

/**
 * Add a Setup Wizard shortcut to the plugin row on the Plugins screens.
 *
 * @param array $actions Plugin action links.
 * @return array
 */
function epc_add_setup_wizard_action_link( $actions ) {
	if ( is_network_admin() && current_user_can( 'manage_network_options' ) ) {
		$link    = '<a href="' . esc_url( epc_setup_wizard_url() ) . '">' . esc_html__( 'Setup Wizard', 'erasmus-project-core' ) . '</a>';
		$actions = array_merge( array( 'epc-setup-wizard' => $link ), $actions );
	}
	return $actions;
}
add_filter( 'plugin_action_links_' . EPC_PLUGIN_FILE, 'epc_add_setup_wizard_action_link' );
add_filter( 'network_admin_plugin_action_links_' . EPC_PLUGIN_FILE, 'epc_add_setup_wizard_action_link' );

/**
 * Dismissal key for the subsite assistant notice, stored per user and per site.
 */
function epc_site_wizard_notice_dismissed_key() {
	return 'epc_site_wizard_notice_dismissed_' . absint( get_current_blog_id() );
}

/**
 * Whether the current user dismissed the subsite assistant notice.
 */
function epc_site_wizard_notice_is_dismissed() {
	return (bool) get_user_meta( get_current_user_id(), epc_site_wizard_notice_dismissed_key(), true );
}

/**
 * Whether the subsite assistant notice may be displayed.
 */
function epc_site_wizard_notice_is_visible() {
	if ( is_network_admin() || ! current_user_can( 'manage_options' ) || epc_site_wizard_notice_is_dismissed() ) {
		return false;
	}
	$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'epc-site-wizard' === $page ) {
		return false;
	}
	global $pagenow;
	return 'plugins.php' === $pagenow;
}

/**
 * Auto-dismiss the subsite notice once the assistant reports a completed site.
 */
function epc_site_wizard_notice_maybe_mark_completed() {
	if ( is_network_admin() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'epc-site-wizard' === $page && isset( $_GET['completed'] ) ) {
		update_user_meta( get_current_user_id(), epc_site_wizard_notice_dismissed_key(), 1 );
	}
}

/**
 * Render the subsite welcome notice: the same assistant, running on a site that already exists.
 */
function epc_render_site_wizard_notice() {
	if ( ! epc_site_wizard_notice_is_visible() || ! function_exists( 'epc_site_wizard_url' ) ) {
		return;
	}
	$state       = function_exists( 'epc_wizard_get_state' ) ? epc_wizard_get_state() : array();
	$in_progress = ! empty( $state );
	$wizard_url  = epc_site_wizard_url();
	$dismiss_url = wp_nonce_url(
		admin_url( 'admin-post.php?action=epc_dismiss_site_wizard_notice' ),
		'epc_dismiss_site_wizard_notice'
	);
	?>
	<div class="notice epc-wizard-notice">
		<style>
			.epc-wizard-notice{position:relative;background:#fff;border:0;border-left:4px solid #16497E;box-shadow:0 1px 1px rgba(0,0,0,.04);padding:18px 48px 18px 20px;margin:16px 0 18px;box-sizing:border-box;}
			.epc-wizard-notice__title{margin:0 0 12px;font-size:14px;line-height:1.55;color:#1d2327;max-width:900px;}
			.epc-wizard-notice__actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0;}
			.epc-wizard-notice__actions .button{display:inline-flex;align-items:center;justify-content:center;min-height:34px;padding:4px 14px;font-size:13px;line-height:1.5;border-radius:4px;}
			.epc-wizard-notice__actions .button-primary{background:#16497E;border-color:#16497E;color:#fff;}
			.epc-wizard-notice__actions .button-primary:hover,.epc-wizard-notice__actions .button-primary:focus{background:#0f355d;border-color:#0f355d;color:#fff;}
			.epc-wizard-notice__actions .epc-wizard-notice__skip{background:#fff;border:1px solid #16497E;color:#16497E;}
			.epc-wizard-notice__actions .epc-wizard-notice__skip:hover,.epc-wizard-notice__actions .epc-wizard-notice__skip:focus{background:#f0f5fb;border-color:#0f355d;color:#0f355d;}
			.epc-wizard-notice__close{position:absolute;top:12px;right:12px;display:inline-flex;width:28px;height:28px;align-items:center;justify-content:center;color:#646970;text-decoration:none;border-radius:4px;}
			.epc-wizard-notice__close:hover,.epc-wizard-notice__close:focus{color:#1d2327;background:#f0f0f1;}
			.epc-wizard-notice__close .dashicons{font-size:20px;width:20px;height:20px;line-height:20px;}
			@media screen and (max-width:782px){.epc-wizard-notice{padding:14px 44px 14px 16px;}.epc-wizard-notice__actions{gap:8px;}}
		</style>
		<a class="epc-wizard-notice__close" href="<?php echo esc_url( $dismiss_url ); ?>" aria-label="<?php esc_attr_e( 'Dismiss this notice', 'erasmus-project-core' ); ?>">
			<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
		</a>
		<p class="epc-wizard-notice__title">
			<?php if ( $in_progress ) : ?>
				<strong><?php esc_html_e( 'Welcome back to the Erasmus Project setup assistant', 'erasmus-project-core' ); ?></strong> - <?php esc_html_e( 'Your site setup is waiting to be finished. Resume the Setup Wizard to complete the project, its partners, its languages, the translator accounts and its colour palette.', 'erasmus-project-core' ); ?>
			<?php else : ?>
				<strong><?php esc_html_e( 'Welcome to the Erasmus Project setup assistant', 'erasmus-project-core' ); ?></strong> - <?php esc_html_e( 'This site already exists: the Setup Wizard takes it as it is (project, partners, languages) and completes whatever is missing, without creating another site. It runs here on the site, or from Network Admin > Sites > Create project site for a new site.', 'erasmus-project-core' ); ?>
			<?php endif; ?>
		</p>
		<p class="epc-wizard-notice__actions">
			<a class="button button-primary" href="<?php echo esc_url( $wizard_url ); ?>">
				<?php echo esc_html( $in_progress ? __( 'Resume the Setup Wizard', 'erasmus-project-core' ) : __( 'Run the Setup Wizard', 'erasmus-project-core' ) ); ?>
			</a>
			<a class="button epc-wizard-notice__skip" href="<?php echo esc_url( $dismiss_url ); ?>">
				<?php esc_html_e( 'Skip setup', 'erasmus-project-core' ); ?>
			</a>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'epc_site_wizard_notice_maybe_mark_completed', 1 );
add_action( 'admin_notices', 'epc_render_site_wizard_notice', 11 );

/**
 * Persist the dismissal of the subsite notice for the current user on this site.
 */
function epc_dismiss_site_wizard_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to dismiss this notice.', 'erasmus-project-core' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'epc_dismiss_site_wizard_notice' );
	update_user_meta( get_current_user_id(), epc_site_wizard_notice_dismissed_key(), 1 );
	$redirect = wp_get_referer();
	if ( ! $redirect ) {
		$redirect = admin_url( 'plugins.php' );
	}
	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'admin_post_epc_dismiss_site_wizard_notice', 'epc_dismiss_site_wizard_notice' );

/**
 * Add a Setup Wizard shortcut to the plugin row on a project site.
 *
 * @param array $actions Plugin action links.
 * @return array
 */
function epc_add_site_setup_wizard_action_link( $actions ) {
	if ( ! is_network_admin() && current_user_can( 'manage_options' ) && function_exists( 'epc_site_wizard_url' ) ) {
		$link    = '<a href="' . esc_url( epc_site_wizard_url() ) . '">' . esc_html__( 'Setup Wizard', 'erasmus-project-core' ) . '</a>';
		$actions = array_merge( array( 'epc-setup-wizard' => $link ), $actions );
	}
	return $actions;
}
add_filter( 'plugin_action_links_' . EPC_PLUGIN_FILE, 'epc_add_site_setup_wizard_action_link' );
