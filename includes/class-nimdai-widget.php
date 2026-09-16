<?php
/**
 * Front-end widget rendering: enqueues assets and prints the bubble/panel.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Nimdai_Widget {

    public function __construct() {
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
        add_action( 'wp_footer', array( $this, 'render' ) );
    }

    public function enqueue() {
        // Skip when admin, login, or when disabled
        if ( is_admin() ) {
            return;
        }
        $s = Nimdai_Plugin::get_settings();

        // B19 self-heal: if the settings option's business_id is empty but the
        // connected-business meta has it, copy it over. This recovers from a
        // state where Connect stored the refresh_token but somehow business_id
        // was lost (e.g. user clicked Save Changes before OAuth completed, or
        // a plugin downgrade/upgrade sequence overwrote the option).
        if ( empty( $s['business_id'] ) ) {
            $meta = get_option( Nimdai_OAuth::CONNECTED_META );
            if ( is_array( $meta ) && ! empty( $meta['business_id'] ) ) {
                $s['business_id'] = $meta['business_id'];
                $s['connected']   = true;
                update_option( NIMDAI_CARA_OPTION_KEY, $s );
            }
        }

        if ( empty( $s['enabled'] ) ) {
            return;
        }

        wp_enqueue_style(
            'nimdai-cara-widget',
            NIMDAI_CARA_URL . 'assets/css/cara-widget.css',
            array(),
            NIMDAI_CARA_VERSION
        );

        wp_enqueue_script(
            'nimdai-cara-widget',
            NIMDAI_CARA_URL . 'assets/js/cara-widget.js',
            array(),
            // Bump the cache-bust suffix on every change so Cloudflare-cached
            // copies (cache-control: max-age=14400) are invalidated. v1.3.0-
            // md = markdown renderer shipped in v1.3.0 (the b20 suffix was
            // for the panel-open fix; md supersedes it because the JS was
            // rewritten to also include the renderer).
            NIMDAI_CARA_VERSION . '-md',
            true
        );

        // Expose the reversibly-encrypted refresh token to the front-end
        // JS so it can POST to /v1/oauth/session-bootstrap on each page load
        // to mint a fresh HttpOnly session cookie. The token is stored
        // encrypted at rest (AES-256-CBC keyed with wp_salt('auth')) and
        // decrypted server-side here before being handed to JS via
        // wp_localize_script (which generates a <script> tag — readable
        // by any visitor, but they need the WP salt to do anything with
        // it, and the salt is per-server, not per-visitor).
        //
        // If decryption fails (e.g. WP salts were rotated after the
        // connection), refresh_token is omitted and the widget will
        // simply skip session-bootstrap; chat will still work via the
        // widget's back-compat open /v1/widget/chat path.
        $refresh_token = Nimdai_OAuth::get_refresh_token();

        wp_localize_script( 'nimdai-cara-widget', 'NimdaiCara', array(
            'apiUrl'        => $s['api_url'],
            'businessId'    => $s['business_id'],
            'widgetToken'   => $s['widget_token'],
            'persona'       => $s['persona'],
            'greeting'      => $s['greeting'],
            'themeColor'    => $s['theme_color'],
            'position'      => $s['position'],
            'restNonce'     => wp_create_nonce( 'wp_rest' ),
            'refreshToken'  => $refresh_token,  // raw refresh token (or null)
        ) );
    }

    public function render() {
        if ( is_admin() ) {
            return;
        }
        $s = Nimdai_Plugin::get_settings();
        if ( empty( $s['enabled'] ) ) {
            return;
        }
        include NIMDAI_CARA_DIR . 'templates/widget-html.php';
    }
}
