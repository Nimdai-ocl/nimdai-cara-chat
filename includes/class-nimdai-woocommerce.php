<?php
/**
 * WooCommerce integration card (B-sprint).
 *
 * Implements Nimdai_Integration_Card for the WooCommerce integration.
 * Renders the WC settings form (base_url / consumer_key / consumer_secret),
 * encrypts them locally with the same wp_salt('auth') AES-256-CBC scheme
 * the OAuth refresh_token uses, and posts them to Nimdai's
 * POST /v1/integrations/woocommerce/register endpoint.
 *
 * State: stored in wp_options under 'nimdai_cara_woocommerce_settings'
 *   {
 *     base_url:         string,
 *     consumer_key:     string (encrypted),
 *     consumer_secret:  string (encrypted),
 *     connected:        bool,
 *     store_name:       string (cached from a successful test),
 *     connected_at:     int  (unix timestamp)
 *   }
 *
 * The encrypted keys are kept locally so the admin can re-test /
 * disconnect without re-typing. Nimdai's copy is stored server-side in
 * tenant_integrations.credentials (Fernet-encrypted at rest by TokenCipher).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Nimdai_WooCommerce implements Nimdai_Integration_Card {

    const OPTION_KEY = 'nimdai_cara_woocommerce_settings';
    const PROVIDER   = 'woocommerce';

    /**
     * Encrypt a secret using the same AES-256-CBC scheme as
     * Nimdai_OAuth::encrypt_refresh_token — keyed with wp_salt('auth').
     * Returns base64( IV (16 bytes) || ciphertext ).
     */
    private static function encrypt_secret( string $raw ): string {
        if ( ! function_exists( 'openssl_encrypt' ) ) {
            return '';
        }
        $key = hash( 'sha256', wp_salt( 'auth' ), true );
        $iv  = random_bytes( 16 );
        $ct  = openssl_encrypt( $raw, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
        if ( $ct === false ) {
            return '';
        }
        return base64_encode( $iv . $ct );
    }

    /**
     * Reverse of encrypt_secret(). Returns the raw secret or null.
     */
    public static function decrypt_secret( string $stored ): ?string {
        if ( empty( $stored ) || ! function_exists( 'openssl_decrypt' ) ) {
            return null;
        }
        $bin = base64_decode( $stored, true );
        if ( $bin === false || strlen( $bin ) < 17 ) {
            return null;
        }
        $iv = substr( $bin, 0, 16 );
        $ct = substr( $bin, 16 );
        $key = hash( 'sha256', wp_salt( 'auth' ), true );
        $raw = openssl_decrypt( $ct, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
        return $raw === false ? null : $raw;
    }

    public static function get_settings(): array {
        $defaults = array(
            'base_url'         => '',
            'consumer_key'     => '',
            'consumer_secret'  => '',
            'connected'        => false,
            'store_name'       => '',
            'connected_at'     => 0,
        );
        $stored = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $stored ) ) {
            $stored = array();
        }
        return array_merge( $defaults, $stored );
    }

    private static function save_settings( array $opts ): void {
        update_option( self::OPTION_KEY, $opts );
    }

    public function name(): string {
        return 'WooCommerce';
    }

    public function slug(): string {
        return 'woocommerce';
    }

    public function description(): string {
        return 'Connect your WooCommerce store so Cara can answer product, pricing, and stock questions live.';
    }

    public function __construct() {
        // Register the AJAX handlers owned by this card. Done in the
        // constructor so the Nimdai_Plugin bootstrap wires them
        // automatically when the card is registered with the hub.
        add_action( 'wp_ajax_nimdai_cara_wc_save',       array( __CLASS__, 'handle_save' ) );
        add_action( 'wp_ajax_nimdai_cara_wc_test',       array( __CLASS__, 'handle_test' ) );
        add_action( 'wp_ajax_nimdai_cara_wc_disconnect', array( __CLASS__, 'handle_disconnect' ) );
    }

    public function is_connected(): bool {
        $s = self::get_settings();
        return ! empty( $s['connected'] ) && ! empty( $s['base_url'] );
    }

    public function status_label(): string {
        $s = self::get_settings();
        if ( empty( $s['connected'] ) ) {
            return 'Not connected';
        }
        if ( ! empty( $s['store_name'] ) ) {
            return sprintf( '✓ Connected as %s', esc_html( $s['store_name'] ) );
        }
        return '✓ Connected';
    }

    /**
     * Render the settings panel — form (if not connected) or
     * connected card (if connected). Echoes HTML.
     */
    public function render_settings_panel(): void {
        $s = self::get_settings();
        $ajax_url = admin_url( 'admin-ajax.php' );
        $nonce_save       = wp_create_nonce( 'nimdai_wc_save' );
        $nonce_test       = wp_create_nonce( 'nimdai_wc_test' );
        $nonce_disconnect = wp_create_nonce( 'nimdai_wc_disconnect' );
        ?>
        <div class="nimdai-integration-card" data-provider="woocommerce">
            <h2><?php echo esc_html( $this->name() ); ?></h2>
            <p class="description">
                <?php echo esc_html( $this->description() ); ?>
            </p>

            <?php if ( empty( $s['connected'] ) ) : ?>
                <form id="nimdai-wc-form" autocomplete="off">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="nimdai-wc-base-url">Store URL</label></th>
                            <td>
                                <input type="url" id="nimdai-wc-base-url" name="base_url"
                                       value="<?php echo esc_attr( $s['base_url'] ); ?>"
                                       placeholder="https://yourstore.com" class="regular-text" required>
                                <p class="description">The base URL of your WooCommerce store (no trailing slash).</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="nimdai-wc-ck">Consumer Key</label></th>
                            <td>
                                <input type="text" id="nimdai-wc-ck" name="consumer_key"
                                       value="" class="regular-text" required>
                                <p class="description">Generate in WP-Admin → WooCommerce → Settings → Advanced → REST API. Use <strong>Read</strong> scope.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="nimdai-wc-cs">Consumer Secret</label></th>
                            <td>
                                <input type="password" id="nimdai-wc-cs" name="consumer_secret"
                                       value="" class="regular-text" required>
                                <p class="description">Shown once when you generate the key — paste it here.</p>
                            </td>
                        </tr>
                    </table>
                    <p>
                        <button type="button" class="button button-primary" id="nimdai-wc-save-test">
                            Save &amp; Test
                        </button>
                        <span class="spinner" id="nimdai-wc-spinner"></span>
                    </p>
                    <div id="nimdai-wc-result" class="nimdai-wc-result"></div>
                </form>
            <?php else : ?>
                <div class="notice notice-success inline nimdai-wc-connected">
                    <p>
                        <?php
                        $label = $this->status_label();
                        if ( ! empty( $s['base_url'] ) ) {
                            $label .= sprintf( ' &nbsp; <span class="nimdai-wc-url">%s</span>', esc_html( $s['base_url'] ) );
                        }
                        echo wp_kses_post( $label );
                        ?>
                    </p>
                </div>
                <p>
                    <button type="button" class="button" id="nimdai-wc-test-conn"
                            data-action="nimdai_cara_wc_test"
                            data-nonce="<?php echo esc_attr( $nonce_test ); ?>"
                            data-url="<?php echo esc_attr( $ajax_url ); ?>">
                        Test Connection
                    </button>
                    <button type="button" class="button" id="nimdai-wc-disconnect"
                            data-action="nimdai_cara_wc_disconnect"
                            data-nonce="<?php echo esc_attr( $nonce_disconnect ); ?>"
                            data-url="<?php echo esc_attr( $ajax_url ); ?>">
                        Disconnect
                    </button>
                    <span class="spinner" id="nimdai-wc-spinner"></span>
                </p>
                <div id="nimdai-wc-result" class="nimdai-wc-result"></div>
            <?php endif; ?>

            <?php
            // Inline JS for the AJAX UX — kept tiny, no external file.
            // Sends the form to admin-ajax via fetch (with our nonce).
            ?>
            <script>
            (function () {
                var saveBtn = document.getElementById('nimdai-wc-save-test');
                if (saveBtn) {
                    saveBtn.addEventListener('click', function () {
                        var form  = document.getElementById('nimdai-wc-form');
                        var spin  = document.getElementById('nimdai-wc-spinner');
                        var out   = document.getElementById('nimdai-wc-result');
                        var data  = new FormData(form);
                        data.append('action', 'nimdai_cara_wc_save');
                        data.append('nonce', '<?php echo esc_js( $nonce_save ); ?>');
                        out.innerHTML = '';
                        spin.classList.add('is-active');
                        fetch('<?php echo esc_js( $ajax_url ); ?>', {
                            method: 'POST',
                            credentials: 'same-origin',
                            body: data,
                        })
                        .then(function (r) { return r.json(); })
                        .then(function (resp) {
                            spin.classList.remove('is-active');
                            if (resp && resp.success) {
                                out.innerHTML = '<div class="notice notice-success inline"><p>'
                                    + (resp.data && resp.data.message ? resp.data.message : 'Connected.')
                                    + '</p></div>';
                                // Reload to flip the panel from form to connected.
                                setTimeout(function () { window.location.reload(); }, 600);
                            } else {
                                out.innerHTML = '<div class="notice notice-error inline"><p>'
                                    + (resp && resp.data && resp.data.message ? resp.data.message : 'Save failed.')
                                    + '</p></div>';
                            }
                        })
                        .catch(function (e) {
                            spin.classList.remove('is-active');
                            out.innerHTML = '<div class="notice notice-error inline"><p>Network error.</p></div>';
                            if (window.console) console.error('[NimdaiWC]', e);
                        });
                    });
                }
                function bindAjax(buttonId) {
                    var btn = document.getElementById(buttonId);
                    if (!btn) return;
                    btn.addEventListener('click', function () {
                        var spin = document.getElementById('nimdai-wc-spinner');
                        var out  = document.getElementById('nimdai-wc-result');
                        out.innerHTML = '';
                        spin.classList.add('is-active');
                        var fd = new FormData();
                        fd.append('action', btn.getAttribute('data-action'));
                        fd.append('nonce', btn.getAttribute('data-nonce'));
                        fetch(btn.getAttribute('data-url'), {
                            method: 'POST',
                            credentials: 'same-origin',
                            body: fd,
                        })
                        .then(function (r) { return r.json(); })
                        .then(function (resp) {
                            spin.classList.remove('is-active');
                            if (resp && resp.success) {
                                out.innerHTML = '<div class="notice notice-success inline"><p>'
                                    + (resp.data && resp.data.message ? resp.data.message : 'OK')
                                    + '</p></div>';
                                if (resp.data && resp.data.reload) {
                                    setTimeout(function () { window.location.reload(); }, 600);
                                }
                            } else {
                                out.innerHTML = '<div class="notice notice-error inline"><p>'
                                    + (resp && resp.data && resp.data.message ? resp.data.message : 'Failed.')
                                    + '</p></div>';
                            }
                        })
                        .catch(function (e) {
                            spin.classList.remove('is-active');
                            out.innerHTML = '<div class="notice notice-error inline"><p>Network error.</p></div>';
                            if (window.console) console.error('[NimdaiWC]', e);
                        });
                    });
                }
                bindAjax('nimdai-wc-test-conn');
                bindAjax('nimdai-wc-disconnect');
            })();
            </script>
        </div>
        <?php
    }

    // ── AJAX handlers ───────────────────────────────────────────────

    /**
     * Save & Test:
     *   1. Sanitize input.
     *   2. Encrypt ck/cs locally.
     *   3. POST to Nimdai /v1/integrations/woocommerce/register.
     *   4. On success, mark connected + store last_synced_at.
     */
    public static function handle_save() {
        check_ajax_referer( 'nimdai_wc_save', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
        }

        $base_url        = isset( $_POST['base_url'] )        ? trim( wp_unslash( $_POST['base_url'] ) )        : '';
        $consumer_key    = isset( $_POST['consumer_key'] )    ? trim( wp_unslash( $_POST['consumer_key'] ) )    : '';
        $consumer_secret = isset( $_POST['consumer_secret'] ) ? trim( wp_unslash( $_POST['consumer_secret'] ) ) : '';

        if ( ! $base_url || ! $consumer_key || ! $consumer_secret ) {
            wp_send_json_error( array( 'message' => 'All three fields are required.' ), 400 );
        }
        if ( ! filter_var( $base_url, FILTER_VALIDATE_URL ) ) {
            wp_send_json_error( array( 'message' => 'Store URL is not a valid URL.' ), 400 );
        }
        $base_url = rtrim( $base_url, '/' );

        // Encrypt locally.
        $enc_ck = self::encrypt_secret( $consumer_key );
        $enc_cs = self::encrypt_secret( $consumer_secret );
        if ( ! $enc_ck || ! $enc_cs ) {
            wp_send_json_error( array( 'message' => 'Local encryption failed. PHP openssl is required.' ), 500 );
        }

        // We need the business_id from the OAuth connection to register
        // the integration server-side. If the plugin isn't connected yet,
        // tell the admin to Connect first.
        $opts = Nimdai_Plugin::get_settings();
        $business_id = $opts['business_id'] ?? '';
        if ( ! $business_id ) {
            wp_send_json_error( array(
                'message' => 'Please connect to Nimdai first (Settings → Nimdai Cara Chat → Connect).',
            ), 400 );
        }

        // Test the WC REST API with a signed OAuth1 GET against /system_status.
        // We do this BEFORE posting to Nimdai so we fail fast on bad creds.
        $test = self::test_connection( $base_url, $consumer_key, $consumer_secret );
        if ( is_wp_error( $test ) ) {
            wp_send_json_error( array( 'message' => 'WC test failed: ' . $test->get_error_message() ), 400 );
        }

        // Per-tenant webhook secret (16 random bytes hex). This is what
        // WP will sign outbound webhooks with — Nimdai uses it on inbound.
        $webhook_secret = bin2hex( random_bytes( 16 ) );

        // Post the registration to Nimdai.
        $api_url = Nimdai_OAuth::get_api_url();
        $resp = wp_remote_post( $api_url . '/v1/integrations/woocommerce/register', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'business_id'  => $business_id,
                'integration'  => self::PROVIDER,
                'credentials'  => array(
                    'consumer_key'    => $consumer_key,
                    'consumer_secret' => $consumer_secret,
                    'base_url'        => $base_url,
                ),
                'config'        => array(
                    'base_url'         => $base_url,
                    'default_per_page' => 10,
                    'webhook_secret'   => $webhook_secret,
                ),
            ) ),
            'timeout' => 20,
        ) );
        if ( is_wp_error( $resp ) ) {
            wp_send_json_error( array(
                'message' => 'Nimdai register endpoint unreachable: ' . $resp->get_error_message(),
            ), 502 );
        }
        $code = wp_remote_retrieve_response_code( $resp );
        $body = json_decode( wp_remote_retrieve_body( $resp ), true );
        if ( $code < 200 || $code >= 300 ) {
            $msg = ( is_array( $body ) && ! empty( $body['detail'] ) ) ? $body['detail'] : 'HTTP ' . $code;
            wp_send_json_error( array( 'message' => 'Nimdai rejected the registration: ' . $msg ), 502 );
        }

        // Persist locally (encrypted) and mark connected.
        $store_name = $test['store_name'] ?? ( $test['site_url'] ?? '' );
        $cur = self::get_settings();
        $cur['base_url']        = $base_url;
        $cur['consumer_key']    = $enc_ck;
        $cur['consumer_secret'] = $enc_cs;
        $cur['connected']       = true;
        $cur['store_name']      = $store_name;
        $cur['connected_at']    = time();
        self::save_settings( $cur );

        wp_send_json_success( array(
            'message'   => sprintf( 'Connected to %s. Nimdai has the credentials and the integration is live.', $store_name ?: $base_url ),
            'reload'    => true,
        ) );
    }

    public static function handle_test() {
        check_ajax_referer( 'nimdai_wc_test', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
        }
        $s = self::get_settings();
        if ( empty( $s['connected'] ) || empty( $s['base_url'] ) ) {
            wp_send_json_error( array( 'message' => 'Not connected.' ), 400 );
        }
        $ck = self::decrypt_secret( $s['consumer_key'] );
        $cs = self::decrypt_secret( $s['consumer_secret'] );
        if ( ! $ck || ! $cs ) {
            wp_send_json_error( array( 'message' => 'Local decryption failed — the saved keys cannot be read.' ), 500 );
        }
        $result = self::test_connection( $s['base_url'], $ck, $cs );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => 'WC test failed: ' . $result->get_error_message() ), 400 );
        }
        wp_send_json_success( array(
            'message' => sprintf( 'Connection OK — %s (WC %s, WP %s).',
                $result['store_name'] ?? $s['base_url'],
                $result['wc_version'] ?? '?',
                $result['wp_version'] ?? '?' ),
        ) );
    }

    public static function handle_disconnect() {
        check_ajax_referer( 'nimdai_wc_disconnect', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
        }

        // Best-effort server-side disconnect.
        $opts = Nimdai_Plugin::get_settings();
        $business_id = $opts['business_id'] ?? '';
        if ( $business_id ) {
            $api_url = Nimdai_OAuth::get_api_url();
            wp_remote_get( $api_url . '/v1/integrations/woocommerce/disconnect?business_id=' . rawurlencode( $business_id ), array(
                'timeout' => 10,
            ) );
        }

        // Wipe local state.
        $cur = self::get_settings();
        $cur['connected']       = false;
        $cur['consumer_key']    = '';
        $cur['consumer_secret'] = '';
        $cur['store_name']      = '';
        $cur['connected_at']    = 0;
        self::save_settings( $cur );

        wp_send_json_success( array(
            'message' => 'Disconnected. Nimdai will no longer query your store.',
            'reload'  => true,
        ) );
    }

    // ── WC REST API: signed OAuth1 GET /system_status ───────────────

    /**
     * Build an OAuth1 Authorization header for a single GET to the
     * WC REST API. Mirrors the Nimdai-side _sign() so we can verify
     * the consumer_key/secret are correct before saving.
     */
    private static function sign_oauth1( string $method, string $url, array $params, string $consumer_key, string $consumer_secret ): string {
        $oauth = array(
            'oauth_consumer_key'     => $consumer_key,
            'oauth_nonce'            => md5( uniqid( wp_rand(), true ) ),
            'oauth_signature_method' => 'HMAC-SHA1',
            'oauth_timestamp'        => (string) time(),
            'oauth_version'          => '1.0',
        );
        $all = array_merge( $params, $oauth );
        ksort( $all );
        $param_str = http_build_query( $all );
        $base = strtoupper( $method ) . '&' . rawurlencode( $url ) . '&' . rawurlencode( $param_str );
        $signing_key = rawurlencode( $consumer_secret ) . '&';
        $sig = base64_encode( hash_hmac( 'sha1', $base, $signing_key, true ) );
        $oauth['oauth_signature'] = $sig;
        $parts = array();
        foreach ( $oauth as $k => $v ) {
            $parts[] = rawurlencode( $k ) . '="' . rawurlencode( $v ) . '"';
        }
        return 'OAuth ' . implode( ', ', $parts );
    }

    public static function test_connection( string $base_url, string $consumer_key, string $consumer_secret ) {
        $url = rtrim( $base_url, '/' ) . '/wp-json/wc/v3/system_status';
        $auth = self::sign_oauth1( 'GET', $url, array(), $consumer_key, $consumer_secret );
        $resp = wp_remote_get( $url, array(
            'headers' => array(
                'Authorization' => $auth,
                'User-Agent'    => 'NimdaiWP/1.2 (+woocommerce-integration)',
                'Accept'        => 'application/json',
            ),
            'timeout' => 15,
        ) );
        if ( is_wp_error( $resp ) ) {
            return $resp;
        }
        $code = wp_remote_retrieve_response_code( $resp );
        $body = json_decode( wp_remote_retrieve_body( $resp ), true );
        if ( $code === 401 ) {
            return new WP_Error( 'nimdai_wc_auth', 'WC rejected the keys (HTTP 401). Check scope is "Read" and the keys are not revoked.' );
        }
        if ( $code === 404 ) {
            return new WP_Error( 'nimdai_wc_404', 'WC REST API not found at this URL. Is the WP site reachable and the REST API enabled?' );
        }
        if ( $code < 200 || $code >= 300 ) {
            return new WP_Error( 'nimdai_wc_http', 'WC returned HTTP ' . $code );
        }
        $env = is_array( $body ) ? ( $body['environment'] ?? array() ) : array();
        return array(
            'store_name' => $env['store_name'] ?? ( $env['site_url'] ?? '' ),
            'wc_version' => $env['version'] ?? '',
            'wp_version' => $env['wp_version'] ?? '',
        );
    }
}
