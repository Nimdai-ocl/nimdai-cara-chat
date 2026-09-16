<?php
/**
 * Nimdai API client. Calls the public widget endpoints.
 *
 * Auth note: POST /v1/widget/chat is currently on ADMIN_BYPASS_PATHS
 * (server-side bypass — no token check). The plugin still supports
 * an optional widget_token field for forward compatibility if/when
 * auth is enforced on the chat endpoint. Tokens are fetched via
 * GET /v1/widget/config?business_id=... which returns a short-lived
 * widget_jwt.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Nimdai_API {

    private $api_url;
    private $business_id;
    private $widget_token;
    private $timeout = 30;

    public function __construct( $api_url, $business_id, $widget_token = '' ) {
        $this->api_url      = rtrim( $api_url, '/' );
        $this->business_id  = $business_id;
        $this->widget_token = $widget_token;
    }

    /**
     * POST /v1/widget/chat — public, no auth required (bypass path).
     *
     * Returns: array on success, WP_Error on failure.
     */
    public function chat( $message, $conversation_id = null, $persona = 'cara', $contact = null ) {
        if ( empty( $this->business_id ) ) {
            return new WP_Error( 'nimdai_no_biz', 'Business ID not configured.' );
        }

        $body = array(
            'business_id'      => $this->business_id,
            'persona'          => $persona,
            'message'          => $message,
            'conversation_id'  => $conversation_id,
        );
        if ( ! empty( $contact['name'] ) ) {
            $body['contact_name'] = $contact['name'];
        }
        if ( ! empty( $contact['email'] ) ) {
            $body['contact_email'] = $contact['email'];
        }

        $args = array(
            'method'  => 'POST',
            'headers' => array(
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ),
            'body'    => wp_json_encode( $body ),
            'timeout' => $this->timeout,
        );

        $response = wp_remote_post( $this->api_url . '/v1/widget/chat', $args );
        return $this->parse_response( $response );
    }

    /**
     * GET /v1/widget/config?business_id=... — returns a short-lived widget_jwt.
     * Used by the plugin's "Verify credentials" admin action.
     */
    public function get_config() {
        $url = $this->api_url . '/v1/widget/config';
        $url = add_query_arg( 'business_id', $this->business_id, $url );

        $response = wp_remote_get( $url, array(
            'timeout' => $this->timeout,
            'headers' => array( 'Accept' => 'application/json' ),
        ) );
        return $this->parse_response( $response );
    }

    /**
     * Verify credentials: pings the API and returns true if it responds.
     */
    public function verify() {
        // Hit /healthz first — cheaper than widget/config
        $r = wp_remote_get( $this->api_url . '/healthz', array( 'timeout' => 5 ) );
        if ( is_wp_error( $r ) ) {
            return $r;
        }
        $code = wp_remote_retrieve_response_code( $r );
        if ( $code !== 200 ) {
            return new WP_Error( 'nimdai_health_failed', "API health check returned $code" );
        }

        // Then verify the business_id is reachable
        $config = $this->get_config();
        if ( is_wp_error( $config ) ) {
            return $config;
        }
        if ( empty( $config['business_id'] ) ) {
            return new WP_Error( 'nimdai_invalid_biz', 'Business ID rejected by API.' );
        }
        return true;
    }

    private function parse_response( $response ) {
        if ( is_wp_error( $response ) ) {
            return $response;
        }
        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );
        if ( $code >= 400 ) {
            $msg = is_array( $data ) && ! empty( $data['detail'] )
                ? $data['detail']
                : "HTTP $code";
            return new WP_Error( 'nimdai_http_' . $code, $msg );
        }
        return is_array( $data ) ? $data : array();
    }
}
