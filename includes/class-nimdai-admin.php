<?php
/**
 * Admin settings page: Settings → Nimdai Cara Chat.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Nimdai_Admin {

    const CAPABILITY = 'manage_options';
    const MENU_SLUG  = 'nimdai-cara-chat';

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'wp_ajax_nimdai_cara_callback', array( $this, 'handle_oauth_callback' ) );
        add_action( 'admin_post_nimdai_cara_verify', array( $this, 'handle_verify' ) );
        add_action( 'admin_post_nimdai_cara_disconnect', array( $this, 'handle_disconnect' ) );
        add_action( 'admin_post_nimdai_cara_recover', array( $this, 'handle_recover' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_oauth_script' ) );
        add_action( 'admin_notices', array( $this, 'maybe_show_notice' ) );
    }

    public function add_menu() {
        add_options_page(
            'Nimdai Cara Chat',
            'Nimdai Cara Chat',
            self::CAPABILITY,
            self::MENU_SLUG,
            array( $this, 'render_page' )
        );
    }

    public function register_settings() {
        register_setting(
            'nimdai_cara_settings_group',
            NIMDAI_CARA_OPTION_KEY,
            array(
                'type'              => 'array',
                'sanitize_callback' => array( $this, 'sanitize' ),
                'default'           => array(),
            )
        );
    }

    public function sanitize( $input ) {
        $out = array();
        $out['api_url']      = isset( $input['api_url'] )      ? esc_url_raw( trim( $input['api_url'] ) ) : '';
        // business_id is no longer user-editable; it's set by the OAuth Connect flow.
        // Preserve an existing value if present (sanitize but don't blank).
        $existing_biz = get_option( NIMDAI_CARA_OPTION_KEY, [] );
        $out['business_id']  = is_array( $existing_biz ) && ! empty( $existing_biz['business_id'] )
            ? sanitize_text_field( $existing_biz['business_id'] )
            : '';
        $out['persona']      = isset( $input['persona'] )      ? sanitize_key( $input['persona'] ) : 'cara';
        $out['greeting']     = isset( $input['greeting'] )     ? sanitize_textarea_field( $input['greeting'] ) : '';
        $out['theme_color']  = isset( $input['theme_color'] )  ? sanitize_hex_color( $input['theme_color'] ) : '#4F46E5';
        $allowed_positions   = array( 'bottom-right', 'bottom-left', 'top-right', 'top-left' );
        $pos                 = isset( $input['position'] ) ? $input['position'] : 'bottom-right';
        $out['position']     = in_array( $pos, $allowed_positions, true ) ? $pos : 'bottom-right';
        $out['enabled']      = ! empty( $input['enabled'] ) ? 1 : 0;
        return $out;
    }

    public function handle_verify() {
        if ( ! current_user_can( self::CAPABILITY ) ) {
            wp_die( 'Forbidden' );
        }
        check_admin_referer( 'nimdai_cara_verify' );

        $s = Nimdai_Plugin::get_settings();
        if ( empty( $s['business_id'] ) ) {
            $msg = 'verify_failed=' . rawurlencode( 'Not connected to Nimdai yet — click "Connect to Nimdai" first.' );
            wp_safe_redirect( admin_url( 'options-general.php?page=' . self::MENU_SLUG . '&' . $msg ) );
            exit;
        }
        $api = new Nimdai_API( $s['api_url'], $s['business_id'] );
        $result = $api->verify();

        if ( is_wp_error( $result ) ) {
            $msg = 'verify_failed=' . rawurlencode( $result->get_error_message() );
        } else {
            $msg = 'verify_ok=1';
        }
        wp_safe_redirect( add_query_arg( $msg, admin_url( 'options-general.php?page=' . self::MENU_SLUG ) ) );
        exit;
    }

    /**
     * AJAX: receive the auth code from the OAuth popup and exchange it
     * for a refresh token via Nimdai /v1/oauth/token.
     */
    public function handle_oauth_callback() {
        check_ajax_referer( 'nimdai_cara_oauth', 'nonce' );

        $code  = isset( $_POST['code'] )  ? sanitize_text_field( wp_unslash( $_POST['code'] ) )  : '';
        $state = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';

        if ( empty( $code ) ) {
            wp_send_json_error( 'Missing authorization code', 400 );
        }

        $token = Nimdai_OAuth::exchange_code_for_refresh( $code );
        if ( is_wp_error( $token ) ) {
            wp_send_json_error( $token->get_error_message(), 400 );
        }

        Nimdai_OAuth::store_connection( $token );
        wp_send_json_success( [
            'business_id' => $token['business_id'] ?? '',
            'scope'       => $token['scope'] ?? 'widget:embed',
        ] );
    }

    /**
     * admin-post handler: disconnect from Nimdai.
     */
    public function handle_disconnect() {
        if ( ! current_user_can( self::CAPABILITY ) ) {
            wp_die( 'Forbidden' );
        }
        check_admin_referer( 'nimdai_cara_disconnect' );
        Nimdai_OAuth::disconnect();
        wp_safe_redirect( add_query_arg( 'nimdai_disconnected', '1', admin_url( 'options-general.php?page=' . self::MENU_SLUG ) ) );
        exit;
    }

    /**
     * admin-post handler (B19): recover the settings option's business_id
     * from the CONNECTED_META option. This is a safety net for the case
     * where the refresh_token was stored but business_id was lost (e.g. a
     * prior version of the plugin overwrote the option on save). The
     * front-end self-heal handles this automatically on every page load,
     * but this button lets an admin trigger the recovery manually and
     * confirm the connection state on the settings page.
     */
    public function handle_recover() {
        if ( ! current_user_can( self::CAPABILITY ) ) {
            wp_die( 'Forbidden' );
        }
        check_admin_referer( 'nimdai_cara_recover' );

        $meta = get_option( Nimdai_OAuth::CONNECTED_META );
        $s    = get_option( NIMDAI_CARA_OPTION_KEY, [] );
        if ( ! is_array( $s ) ) {
            $s = array();
        }
        if ( is_array( $meta ) && ! empty( $meta['business_id'] ) ) {
            $s['business_id'] = $meta['business_id'];
            $s['connected']   = true;
            update_option( NIMDAI_CARA_OPTION_KEY, $s );
        }
        wp_safe_redirect( add_query_arg( 'nimdai_recovered', '1', admin_url( 'options-general.php?page=' . self::MENU_SLUG ) ) );
        exit;
    }

    public function enqueue_oauth_script( $hook ) {
        // Settings submenu slug for our page: settings_page_<menu_slug>
        if ( $hook !== 'settings_page_' . self::MENU_SLUG ) {
            return;
        }
        wp_enqueue_script(
            'nimdai-cara-oauth',
            NIMDAI_CARA_URL . 'assets/js/cara-oauth-popup.js',
            array(),
            NIMDAI_CARA_VERSION,
            true
        );
    }

    public function maybe_show_notice() {
        if ( ! isset( $_GET['page'] ) || $_GET['page'] !== self::MENU_SLUG ) {
            return;
        }
        if ( isset( $_GET['verify_ok'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>Connection to Nimdai API verified.</p></div>';
        }
        if ( isset( $_GET['verify_failed'] ) ) {
            $msg = sanitize_text_field( $_GET['verify_failed'] );
            echo '<div class="notice notice-error is-dismissible"><p>Verification failed: ' . esc_html( $msg ) . '</p></div>';
        }
        if ( isset( $_GET['nimdai_connected'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>Connected to Nimdai. Visitors can now chat with Cara.</p></div>';
        }
        if ( isset( $_GET['nimdai_disconnected'] ) ) {
            echo '<div class="notice notice-info is-dismissible"><p>Disconnected from Nimdai.</p></div>';
        }
        if ( isset( $_GET['nimdai_recovered'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>Connection state recovered.</p></div>';
        }
        if ( isset( $_GET['nimdai_oauth_failed'] ) ) {
            $msg = sanitize_text_field( wp_unslash( $_GET['nimdai_oauth_failed'] ) );
            echo '<div class="notice notice-error is-dismissible"><p>OAuth failed: ' . esc_html( $msg ) . '</p></div>';
        }
    }

    public function render_page() {
        if ( ! current_user_can( self::CAPABILITY ) ) {
            wp_die( 'Forbidden' );
        }
        $s = Nimdai_Plugin::get_settings();

        // B19 self-heal: same as the front-end — if business_id is empty but
        // CONNECTED_META has it, copy it over so the settings page shows the
        // connected state.
        if ( empty( $s['business_id'] ) ) {
            $meta = get_option( Nimdai_OAuth::CONNECTED_META );
            if ( is_array( $meta ) && ! empty( $meta['business_id'] ) ) {
                $s['business_id'] = $meta['business_id'];
                $s['connected']   = true;
                update_option( NIMDAI_CARA_OPTION_KEY, $s );
            }
        }

        include NIMDAI_CARA_DIR . 'templates/admin-page.php';
    }
}
