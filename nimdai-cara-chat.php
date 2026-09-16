<?php
/**
 * Plugin Name: Nimdai Cara Chat
 * Plugin URI:  https://nimdai.com
 * Description: Embed the Nimdai Cara AI chat widget on any WordPress site. Cara greets visitors, answers FAQs, and routes complex questions to your team.
 * Version:     1.3.0
 * Author:      Nimdai
 * License:     MIT
 * Text Domain: nimdai-cara-chat
 * Requires PHP: 7.4
 * Requires at least: 5.8
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // No direct access
}

define( 'NIMDAI_CARA_VERSION', '1.3.0' );
define( 'NIMDAI_CARA_FILE', __FILE__ );
define( 'NIMDAI_CARA_DIR', plugin_dir_path( __FILE__ ) );
define( 'NIMDAI_CARA_URL', plugin_dir_url( __FILE__ ) );
define( 'NIMDAI_CARA_OPTION_KEY', 'nimdai_cara_settings' );

// Bootstrap
require_once NIMDAI_CARA_DIR . 'includes/class-nimdai-oauth.php';
require_once NIMDAI_CARA_DIR . 'includes/class-nimdai-api.php';
require_once NIMDAI_CARA_DIR . 'includes/class-nimdai-admin.php';
require_once NIMDAI_CARA_DIR . 'includes/class-nimdai-widget.php';
require_once NIMDAI_CARA_DIR . 'includes/class-nimdai-plugin.php';
// B-sprint: integrations hub + WC card
require_once NIMDAI_CARA_DIR . 'includes/interface-nimdai-integration-card.php';
require_once NIMDAI_CARA_DIR . 'includes/class-nimdai-woocommerce.php';
// B3-sprint: Shopify integration card
require_once NIMDAI_CARA_DIR . 'includes/class-nimdai-shopify.php';
require_once NIMDAI_CARA_DIR . 'includes/class-nimdai-integrations-page.php';

// Activation/deactivation hooks
register_activation_hook( __FILE__, array( 'Nimdai_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Nimdai_Plugin', 'deactivate' ) );

// Boot
add_action( 'plugins_loaded', array( 'Nimdai_Plugin', 'instance' ) );
