<?php
/**
 * Singleton plugin bootstrap.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Nimdai_Plugin {

    private static $instance = null;

    public static function instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        new Nimdai_Admin();
        new Nimdai_Widget();
        // B-sprint: top-level Nimdai Integrations admin page. The page
        // instantiates the registered card classes in its constructor;
        // each card registers its own wp_ajax_* handlers.
        new Nimdai_Integrations_Page();
    }

    public static function activate() {
        // Default options. business_id/widget_token are NO LONGER entered by hand —
        // they're set by the OAuth Connect flow (Nimdai_OAuth::store_connection()).
        $defaults = array(
            'api_url'         => 'https://api.nimdai.com',
            'business_id'     => '',
            'connected'       => false,
            'persona'         => 'cara',
            'greeting'        => "Hi! I'm Cara. Ask me about this site or anything I can help with.",
            'theme_color'     => '#4F46E5',
            'position'        => 'bottom-right',
            'enabled'         => 1,
        );
        if ( ! get_option( NIMDAI_CARA_OPTION_KEY ) ) {
            update_option( NIMDAI_CARA_OPTION_KEY, $defaults );
        }
    }

    public static function deactivate() {
        // Keep settings on deactivation so re-activation retains config.
    }

    public static function get_settings() {
        $defaults = array(
            'api_url'         => 'https://api.nimdai.com',
            'business_id'     => '',
            'connected'       => false,
            'persona'         => 'cara',
            'greeting'        => "Hi! I'm Cara. Ask me about this site or anything I can help with.",
            'theme_color'     => '#4F46E5',
            'position'        => 'bottom-right',
            'enabled'         => 1,
        );
        return wp_parse_args( get_option( NIMDAI_CARA_OPTION_KEY, array() ), $defaults );
    }
}
