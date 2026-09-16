<?php
/**
 * Shopify integration card (B3-sprint).
 *
 * Implements Nimdai_Integration_Card for the Shopify integration.
 * Renders the Shopify settings form (shop_domain + access_token) and
 * posts the credentials to Nimdai's
 * POST /v1/integrations/shopify/register endpoint.
 *
 * State: stored in wp_options under 'nimdai_cara_shopify_settings'
 *   {
 *     shop_domain:   string (the myshopify.com domain),
 *     access_token:  string (encrypted locally — same wp_salt('auth')
 *                    AES-256-CBC scheme as WC card + OAuth refresh_token),
 *     connected:     bool,
 *     shop_name:     string (cached from a successful test),
 *     connected_at:  int  (unix timestamp)
 *   }
 *
 * V1 entry flow: the admin pastes the access_token from their Shopify
 * Custom-app install page. (Future B3.5+: a server-side OAuth initiate +
 * callback helper that auto-populates the token; the WP plugin already
 * has a generic Nimdai_OAuth helper for that.)
 *
 * The encrypted token is kept locally so the admin can re-test /
 * disconnect without re-typing. Nimdai's copy is stored server-side in
 * tenant_integrations.credentials (Fernet-encrypted at rest by TokenCipher).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Nimdai_Shopify implements Nimdai_Integration_Card {

    const OPTION_KEY = 'nimdai_cara_shopify_settings';
    const PROVIDER   = 'shopify';

    /**
     * Encrypt a secret using the same AES-256-CBC scheme as
     * Nimdai_OAuth::encrypt_refresh_token — keyed with wp_salt('auth').
     * Returns base64( IV (16 bytes) || ciphertext ).
     *
     * Same shape as Nimdai_WooCommerce::encrypt_secret — duplicated for
     * self-containment; future sprints can factor into a shared trait.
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
            'shop_domain'   => '',
            'access_token'  => '',
            'connected'     => false,
            'shop_name'     => '',
            'connected_at'  => 0,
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
        return 'Shopify';
    }

    public function slug(): string {
        return 'shopify';
    }

    public function description(): string {
        return 'Connect your Shopify store so Cara can answer product, pricing, and inventory questions live.';
    }

    public function __construct() {
        // Register the AJAX handlers owned by this card. Done in the
        // constructor so the Nimdai_Plugin bootstrap wires them
        // automatically when the card is registered with the hub.
        add_action( 'wp_ajax_nimdai_cara_shopify_save',       array( __CLASS__, 'handle_save' ) );
        add_action( 'wp_ajax_nimdai_cara_shopify_test',       array( __CLASS__, 'handle_test' ) );
        add_action( 'wp_ajax_nimdai_cara_shopify_disconnect', array( __CLASS__, 'handle_disconnect' ) );
    }

    public function is_connected(): bool {
        $s = self::get_settings();
        return ! empty( $s['connected'] ) && ! empty( $s['shop_domain'] );
    }

    public function status_label(): string {
        $s = self::get_settings();
        if ( empty( $s['connected'] ) ) {
            return 'Not connected';
        }
        if ( ! empty( $s['shop_name'] ) ) {
            return sprintf( '✓ Connected as %s', esc_html( $s['shop_name'] ) );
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
        $nonce_save       = wp_create_nonce( 'nimdai_shopify_save' );
        $nonce_test       = wp_create_nonce( 'nimdai_shopify_test' );
        $nonce_disconnect = wp_create_nonce( 'nimdai_shopify_disconnect' );
        ?>
        <div class="nimdai-integration-card" data-provider="shopify">
            <h2><?php echo esc_html( $this->name() ); ?></h2>
            <p class="description">
                <?php echo esc_html( $this->description() ); ?>
            </p>

            <?php if ( empty( $s['connected'] ) ) : ?>
                <form id="nimdai-shopify-form" autocomplete="off">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="nimdai-shopify-domain">Shop Domain</label></th>
                            <td>
                                <input type="text" id="nimdai-shopify-domain" name="shop_domain"
                                       value="<?php echo esc_attr( $s['shop_domain'] ); ?>"
                                       placeholder="your-shop.myshopify.com" class="regular-text" required>
                                <p class="description">Your <code>myshopify.com</code> domain (no protocol, no trailing slash).</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="nimdai-shopify-token">Admin API Access Token</label></th>
                            <td>
                                <input type="password" id="nimdai-shopify-token" name="access_token"
                                       value="" class="regular-text" required>
                                <p class="description">
                                    From your Shopify admin → Settings → Apps → Develop apps → your app → API credentials.
                                    Required scopes: <code>read_products</code>, <code>read_orders</code>, <code>read_customers</code>, <code>read_inventory</code>.
                                </p>
                            </td>
                        </tr>
                    </table>
                    <p>
                        <button type="button" class="button button-primary" id="nimdai-shopify-save-test">
                            Save &amp; Test
                        </button>
                        <span class="spinner" id="nimdai-shopify-spinner"></span>
                    </p>
                    <div id="nimdai-shopify-result" class="nimdai-shopify-result"></div>
                </form>
            <?php else : ?>
                <div class="notice notice-success inline nimdai-shopify-connected">
                    <p>
                        <?php
                        $label = $this->status_label();
                        if ( ! empty( $s['shop_domain'] ) ) {
                            $label .= sprintf( ' &nbsp; <span class="nimdai-shopify-domain">%s</span>', esc_html( $s['shop_domain'] ) );
                        }
                        echo wp_kses_post( $label );
                        ?>
                    </p>
                </div>
                <p>
                    <button type="button" class="button" id="nimdai-shopify-test-conn"
                            data-action="nimdai_cara_shopify_test"
                            data-nonce="<?php echo esc_attr( $nonce_test ); ?>"
                            data-url="<?php echo esc_attr( $ajax_url ); ?>">
                        Test Connection
                    </button>
                    <button type="button" class="button" id="nimdai-shopify-disconnect"
                            data-action="nimdai_cara_shopify_disconnect"
                            data-nonce="<?php echo esc_attr( $nonce_disconnect ); ?>"
                            data-url="<?php echo esc_attr( $ajax_url ); ?>">
                        Disconnect
                    </button>
                    <span class="spinner" id="nimdai-shopify-spinner"></span>
                </p>
                <div id="nimdai-shopify-result" class="nimdai-shopify-result"></div>
            <?php endif; ?>

            <?php
            // Inline JS for the AJAX UX — same shape as the WC card.
            ?>
            <script>
            (function () {
                var saveBtn = document.getElementById('nimdai-shopify-save-test');
                if (saveBtn) {
                    saveBtn.addEventListener('click', function () {
                        var frm  = document.getElementById('nimdai-shopify-form');
                        var spin = document.getElementById('nimdai-shopify-spinner');
                        var out  = document.getElementById('nimdai-shopify-result');
                        var data = new FormData(frm);
                        data.append('action', 'nimdai_cara_shopify_save');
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
                            if (window.console) console.error('[NimdaiShopify]', e);
                        });
                    });
                }
                function bindAjax(buttonId) {
                    var btn = document.getElementById(buttonId);
                    if (!btn) return;
                    btn.addEventListener('click', function () {
                        var spin = document.getElementById('nimdai-shopify-spinner');
                        var out  = document.getElementById('nimdai-shopify-result');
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
                            if (window.console) console.error('[NimdaiShopify]', e);
                        });
                    });
                }
                bindAjax('nimdai-shopify-test-conn');
                bindAjax('nimdai-shopify-disconnect');
            })();
            </script>
        </div>
        <?php
    }

    // ── AJAX handlers ───────────────────────────────────────────────

    /**
     * Save & Test:
     *   1. Sanitize input (shop_domain + access_token).
     *   2. Test the access_token by GETing /admin/api/2024-04/shop.json.
     *   3. Encrypt the token locally.
     *   4. POST to Nimdai /v1/integrations/shopify/register.
     *   5. On success, mark connected + store last_synced_at.
     */
    public static function handle_save() {
        check_ajax_referer( 'nimdai_shopify_save', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
        }

        $shop_domain  = isset( $_POST['shop_domain'] )  ? trim( wp_unslash( $_POST['shop_domain'] ) )  : '';
        $access_token = isset( $_POST['access_token'] ) ? trim( wp_unslash( $_POST['access_token'] ) ) : '';

        if ( ! $shop_domain || ! $access_token ) {
            wp_send_json_error( array( 'message' => 'Both shop domain and access token are required.' ), 400 );
        }

        // Normalize: lowercase, strip protocol, strip trailing slash.
        $shop_domain = strtolower( $shop_domain );
        $shop_domain = preg_replace( '#^https?://#', '', $shop_domain );
        $shop_domain = rtrim( $shop_domain, '/' );

        if ( ! preg_match( '/^[a-z0-9][a-z0-9\-]*\.myshopify\.com$/', $shop_domain ) ) {
            wp_send_json_error(
                array( 'message' => 'Shop domain must look like "your-shop.myshopify.com".' ),
                400
            );
        }

        // Test the token against Shopify's Admin API: GET /admin/api/2024-04/shop.json
        $test = self::test_connection( $shop_domain, $access_token );
        if ( is_wp_error( $test ) ) {
            wp_send_json_error(
                array( 'message' => 'Shopify test failed: ' . $test->get_error_message() ),
                400
            );
        }

        // Encrypt locally so we don't have a plaintext token at rest in wp_options.
        $enc_token = self::encrypt_secret( $access_token );
        if ( ! $enc_token ) {
            wp_send_json_error(
                array( 'message' => 'Local encryption failed. PHP openssl is required.' ),
                500
            );
        }

        // Need business_id from the OAuth connection to register server-side.
        $opts = Nimdai_Plugin::get_settings();
        $business_id = $opts['business_id'] ?? '';
        if ( ! $business_id ) {
            wp_send_json_error( array(
                'message' => 'Please connect to Nimdai first (Settings → Nimdai Cara Chat → Connect).',
            ), 400 );
        }

        // POST the registration to Nimdai.
        $api_url = Nimdai_OAuth::get_api_url();
        $resp = wp_remote_post( $api_url . '/v1/integrations/shopify/register', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( array(
                'business_id' => $business_id,
                'integration' => self::PROVIDER,
                'credentials' => array(
                    'shop_domain'  => $shop_domain,
                    'access_token' => $access_token,
                ),
                'config'      => array(
                    'shop_domain'  => $shop_domain,
                ),
                'scopes'      => array(
                    'read_products', 'read_orders',
                    'read_customers', 'read_inventory',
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

        $shop_name = $test['shop_name'] ?? ( $test['myshopify_domain'] ?? $shop_domain );

        $cur = self::get_settings();
        $cur['shop_domain']  = $shop_domain;
        $cur['access_token'] = $enc_token;
        $cur['connected']    = true;
        $cur['shop_name']    = $shop_name;
        $cur['connected_at'] = time();
        self::save_settings( $cur );

        wp_send_json_success( array(
            'message' => sprintf( 'Connected to %s. Nimdai has the credentials and the integration is live.', $shop_name ?: $shop_domain ),
            'reload'  => true,
        ) );
    }

    public static function handle_test() {
        check_ajax_referer( 'nimdai_shopify_test', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
        }
        $s = self::get_settings();
        if ( empty( $s['connected'] ) || empty( $s['shop_domain'] ) ) {
            wp_send_json_error( array( 'message' => 'Not connected.' ), 400 );
        }
        $token = self::decrypt_secret( $s['access_token'] );
        if ( ! $token ) {
            wp_send_json_error( array( 'message' => 'Local decryption failed — the saved token cannot be read.' ), 500 );
        }
        $result = self::test_connection( $s['shop_domain'], $token );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => 'Shopify test failed: ' . $result->get_error_message() ), 400 );
        }
        wp_send_json_success( array(
            'message' => sprintf(
                'Connection OK — %s (plan: %s, domain: %s).',
                $result['shop_name'] ?? $s['shop_domain'],
                $result['plan'] ?? 'unknown',
                $result['myshopify_domain'] ?? $s['shop_domain'],
            ),
        ) );
    }

    public static function handle_disconnect() {
        check_ajax_referer( 'nimdai_shopify_disconnect', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
        }

        // Best-effort server-side disconnect.
        $opts = Nimdai_Plugin::get_settings();
        $business_id = $opts['business_id'] ?? '';
        if ( $business_id ) {
            $api_url = Nimdai_OAuth::get_api_url();
            wp_remote_get( $api_url . '/v1/integrations/shopify/disconnect?business_id=' . rawurlencode( $business_id ), array(
                'timeout' => 10,
            ) );
        }

        // Wipe local state.
        $cur = self::get_settings();
        $cur['connected']    = false;
        $cur['access_token'] = '';
        $cur['shop_name']    = '';
        $cur['connected_at'] = 0;
        self::save_settings( $cur );

        wp_send_json_success( array(
            'message' => 'Disconnected. Nimdai will no longer query your Shopify store.',
            'reload'  => true,
        ) );
    }

    // ── Shopify Admin API: GET /admin/api/2024-04/shop.json ────────

    /**
     * Test the access_token against Shopify's Admin API.
     *
     * Returns array on success, WP_Error on failure.
     */
    public static function test_connection( string $shop_domain, string $access_token ) {
        $url = 'https://' . $shop_domain . '/admin/api/2024-04/shop.json';
        $resp = wp_remote_get( $url, array(
            'headers' => array(
                'X-Shopify-Access-Token' => $access_token,
                'User-Agent'             => 'NimdaiWP/1.3 (+shopify-integration)',
                'Accept'                 => 'application/json',
            ),
            'timeout' => 15,
        ) );
        if ( is_wp_error( $resp ) ) {
            return $resp;
        }
        $code = wp_remote_retrieve_response_code( $resp );
        $body = json_decode( wp_remote_retrieve_body( $resp ), true );
        if ( $code === 401 ) {
            return new WP_Error(
                'nimdai_shopify_auth',
                'Shopify rejected the access token (HTTP 401). Check the token is valid and not revoked.'
            );
        }
        if ( $code === 404 ) {
            return new WP_Error(
                'nimdai_shopify_404',
                sprintf( 'Shop domain %s returned 404 — verify the domain spelling.', $shop_domain )
            );
        }
        if ( $code === 429 ) {
            return new WP_Error(
                'nimdai_shopify_throttled',
                'Shopify rate-limited the request (HTTP 429). Try again in a minute.'
            );
        }
        if ( $code < 200 || $code >= 300 ) {
            return new WP_Error( 'nimdai_shopify_http', 'Shopify returned HTTP ' . $code );
        }
        $shop = is_array( $body ) ? ( $body['shop'] ?? array() ) : array();
        return array(
            'shop_name'        => $shop['name'] ?? '',
            'domain'           => $shop['domain'] ?? '',
            'myshopify_domain' => $shop['myshopify_domain'] ?? $shop_domain,
            'plan'             => $shop['plan_display_name'] ?? '',
        );
    }
}