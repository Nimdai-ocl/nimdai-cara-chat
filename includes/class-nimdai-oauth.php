<?php
/**
 * Nimdai OAuth orchestration for the WP plugin (B10).
 *
 * Flow:
 * 1. Admin clicks "Connect to Nimdai" in WP admin.
 * 2. Popup opens, hits /v1/oauth/authorize with the admin's JWT
 *    (browser-first; if no session, popup shows login form fallback).
 * 3. /authorize redirects to the WP callback URL with ?code=...
 * 4. WP's admin-ajax handler receives the code, POSTs to /v1/oauth/token.
 * 5. WP stores the refresh_token reversibly-encrypted in wp_options
 *    (AES-256-CBC keyed with wp_salt('auth')). The raw token is required
 *    by the front-end JS so it can POST it to /v1/oauth/session-bootstrap
 *    on each page load to mint a fresh HttpOnly session cookie.
 * 6. Front-end JS calls /v1/oauth/session-bootstrap before any chat message
 *    is sent; cookie is HttpOnly + SameSite=lax on the Nimdai origin.
 *
 * Why reversible-encryption (not wp_hash_password): the session cookie
 * must be set by Nimdai itself (cross-origin cookies can't be HttpOnly),
 * so the browser must hold a token Nimdai recognises. wp_hash_password
 * is one-way; we need to recover the raw token. AES-256-CBC keyed with
 * the WP auth salt is reversible only by code running on this server
 * with the same salt — i.e. this plugin. A wp_options DB dump alone is
 * not enough to mint sessions unless the attacker also has access to
 * wp-config.php (where salts live).
 */

defined( 'ABSPATH' ) || exit;

class Nimdai_OAuth {
    const OPTION_KEY     = 'nimdai_cara_settings';
    const REFRESH_KEY    = 'nimdai_cara_refresh_token';
    const CONNECTED_META = 'nimdai_cara_connected_business';

    /**
     * API URL (with trailing slash stripped). Falls back to production default.
     */
    public static function get_api_url(): string {
        $opts = get_option( self::OPTION_KEY, [] );
        $url  = ! empty( $opts['api_url'] ) ? $opts['api_url'] : 'https://api.nimdai.com';
        return rtrim( $url, '/' );
    }

    public static function get_client_id(): string {
        return 'nimdai-cara-chat';
    }

    /**
     * Callback URL the plugin uses. Must be registered in the Nimdai
     * oauth_clients.redirect_uris row for client_id="nimdai-cara-chat".
     *
     * The seeded OAuthClient in dev has redirect_uris=["https://example.com/..."]
     * so this matches the dev host; real customer WP sites need their
     * callback URL added to the OAuthClient row out-of-band (follow-up).
     */
    public static function get_redirect_uri(): string {
        return admin_url( 'admin-ajax.php?action=nimdai_cara_callback' );
    }

    public static function build_authorize_url( string $state ): string {
        return self::get_api_url() . '/v1/oauth/authorize?' . http_build_query( [
            'client_id'    => self::get_client_id(),
            'redirect_uri' => self::get_redirect_uri(),
            'scope'        => 'widget:embed',
            'state'        => $state,
        ] );
    }

    /**
     * POST /v1/oauth/token — exchange the auth code for a refresh token.
     * Returns array on success, WP_Error on failure.
     */
    public static function exchange_code_for_refresh( string $code ): array|WP_Error {
        $resp = wp_remote_post( self::get_api_url() . '/v1/oauth/token', [
            'headers' => [ 'Content-Type' => 'application/json' ],
            'body'    => wp_json_encode( [
                'grant_type'   => 'authorization_code',
                'code'         => $code,
                'redirect_uri' => self::get_redirect_uri(),
                'client_id'    => self::get_client_id(),
            ] ),
            'timeout' => 15,
        ] );
        if ( is_wp_error( $resp ) ) {
            return $resp;
        }
        $code_status = wp_remote_retrieve_response_code( $resp );
        $body        = json_decode( wp_remote_retrieve_body( $resp ), true );
        if ( $code_status !== 200 ) {
            return new WP_Error(
                'nimdai_oauth_exchange_failed',
                is_array( $body ) && ! empty( $body['detail'] )
                    ? $body['detail']
                    : "Token exchange failed (HTTP $code_status)"
            );
        }
        return is_array( $body ) ? $body : [];
    }

    /**
     * Encrypt a refresh_token using AES-256-CBC keyed with the WP auth salt.
     * Returns base64( IV (16 bytes) || ciphertext ). The IV is freshly
     * generated each call so re-encrypting the same token yields a
     * different ciphertext.
     *
     * @return string|WP_Error  base64 blob, or WP_Error if openssl missing.
     */
    private static function encrypt_refresh_token( string $raw ): string|WP_Error {
        if ( ! function_exists( 'openssl_encrypt' ) ) {
            return new WP_Error(
                'nimdai_no_openssl',
                'PHP openssl extension is required to store the refresh token securely.'
            );
        }
        // wp_salt('auth') is site-specific; keying with it means an attacker
        // needs BOTH the wp_options DB dump AND wp-config.php to recover
        // the raw token. Neither alone is sufficient.
        $key = hash( 'sha256', wp_salt( 'auth' ), true );
        $iv  = random_bytes( 16 );
        $ciphertext = openssl_encrypt( $raw, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
        if ( $ciphertext === false ) {
            return new WP_Error( 'nimdai_encrypt_failed', 'openssl_encrypt failed for the refresh token.' );
        }
        return base64_encode( $iv . $ciphertext );
    }

    /**
     * Reverse of encrypt_refresh_token(). Returns the raw token or null if
     * the stored blob is missing, malformed, or the cipher key has changed
     * (e.g. WP salts rotated).
     */
    public static function get_refresh_token(): ?string {
        $stored = get_option( self::REFRESH_KEY );
        if ( empty( $stored ) || ! function_exists( 'openssl_decrypt' ) ) {
            return null;
        }
        $bin = base64_decode( $stored, true );
        if ( $bin === false || strlen( $bin ) < 17 ) {
            return null;
        }
        $iv         = substr( $bin, 0, 16 );
        $ciphertext = substr( $bin, 16 );
        $key        = hash( 'sha256', wp_salt( 'auth' ), true );
        $raw        = openssl_decrypt( $ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
        return $raw === false ? null : $raw;
    }

    /**
     * Persist connection state. Refresh token is stored reversibly-encrypted
     * (AES-256-CBC keyed with wp_salt('auth')) so the front-end JS can POST
     * it to /v1/oauth/session-bootstrap to mint fresh HttpOnly session cookies.
     */
    public static function store_connection( array $token_response ): void {
        $opts = get_option( self::OPTION_KEY, [] );
        $opts['business_id'] = $token_response['business_id'] ?? '';
        $opts['connected']   = true;
        update_option( self::OPTION_KEY, $opts );

        if ( ! empty( $token_response['refresh_token'] ) ) {
            $encrypted = self::encrypt_refresh_token( $token_response['refresh_token'] );
            if ( is_wp_error( $encrypted ) ) {
                // Surface the error to the admin but don't abort the whole connect flow —
                // business_id still gets saved so the admin can re-connect if needed.
                update_option( 'nimdai_cara_last_encrypt_error', $encrypted->get_error_message() );
            } else {
                delete_option( 'nimdai_cara_last_encrypt_error' );
                update_option( self::REFRESH_KEY, $encrypted );
            }
        }

        update_option( self::CONNECTED_META, [
            'business_id'  => $token_response['business_id'] ?? '',
            'scope'        => $token_response['scope'] ?? 'widget:embed',
            'connected_at' => time(),
            'expires_in'   => $token_response['expires_in'] ?? 0,
        ] );
    }

    public static function has_refresh_token(): bool {
        return ! empty( get_option( self::REFRESH_KEY ) );
    }

    public static function get_connection_meta(): ?array {
        $meta = get_option( self::CONNECTED_META );
        return is_array( $meta ) ? $meta : null;
    }

    /**
     * Clear connection state. Drops the encrypted refresh token blob.
     */
    public static function disconnect(): void {
        $opts = get_option( self::OPTION_KEY, [] );
        unset( $opts['business_id'], $opts['connected'] );
        update_option( self::OPTION_KEY, $opts );
        delete_option( self::REFRESH_KEY );
        delete_option( self::CONNECTED_META );
        delete_option( 'nimdai_cara_last_encrypt_error' );
    }
}
