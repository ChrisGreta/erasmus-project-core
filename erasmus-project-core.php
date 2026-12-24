<?php
/**
 * Plugin Name: Erasmus Project Core
 * Description: Site-local project settings and content types for the Erasmus Project Universal theme.
 * Version: 1.5.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Text Domain: erasmus-project-core
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EPC_VERSION', '1.5.0' );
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
require_once EPC_PATH . 'includes/handbook-import.php';
require_once EPC_PATH . 'includes/wizard.php';
require_once EPC_PATH . 'includes/setup-wizard-notice.php';
require_once EPC_PATH . 'includes/cri-sync.php';

function epc_load_textdomain() {
	load_plugin_textdomain( 'erasmus-project-core', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'epc_load_textdomain' );
