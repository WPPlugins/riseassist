<?php

if (!defined('ABSPATH')) {
    exit;
}

class Rise_AI_API_Client {
    private $api_url;
    private $token;
    private $refresh_token;
    private $token_expires;

    public function __construct() {
        $api_prefix = defined('RISE_AI_API_PREFIX') ? RISE_AI_API_PREFIX : 'api';
        $api_url = defined('RISE_AI_API_URL')
            ? RISE_AI_API_URL
            : 'https://riseai.ai/' . $api_prefix;
        $this->api_url = rtrim($api_url, '/');
        $this->token = get_option('riseai_token');
        $this->refresh_token = get_option('riseai_refresh_token');
        $this->token_expires = get_option('riseai_token_expires');
    }

    /**
     * Decode a WordPress HTTP response and turn transport/HTTP failures into
     * the same shape the admin UI already handles (`['error' => '...']`).
     */
    private function parse_response($response) {
        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if (!is_array($data)) {
            $data = [];
        }

        if ($status >= 400 && empty($data['error']) && empty($data['message'])) {
            $data['error'] = sprintf('Rise AI request failed (%d)', $status);
        }

        $data['_http_status'] = $status;

        return $data;
    }

    /**
     * Exchange a one-time pairing code for a site token. The token is scoped to
     * this workspace/site and is the primary credential after pairing.
     */
    public function pair_site($code, $site_url, $plugin_version, $woocommerce_active, $woocommerce_version = null) {
        $response = wp_remote_post($this->api_url . '/widget/wordpress/pair', [
            'timeout' => 20,
            'headers' => ['Content-Type' => 'application/json'],
            'body' => wp_json_encode([
                'code' => $code,
                'site_url' => $site_url,
                'plugin_version' => $plugin_version,
                'woocommerce_active' => (bool) $woocommerce_active,
                'woocommerce_version' => $woocommerce_version,
            ]),
        ]);

        return $this->parse_response($response);
    }

    /**
     * Report plugin and WooCommerce capabilities. The dashboard polls the
     * setup session, so a heartbeat can move the wizard forward without the
     * merchant reloading anything.
     */
    public function heartbeat($site_id, $site_url, $plugin_version, $woocommerce_active, $woocommerce_version = null) {
        $site_token = get_option('riseai_site_token');

        if (!$site_token) {
            return ['error' => 'This site is not paired'];
        }

        $response = wp_remote_post($this->api_url . '/widget/wordpress/heartbeat', [
            'timeout' => 5,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-Rise-Site-Token' => $site_token,
            ],
            'body' => wp_json_encode([
                'site_id' => $site_id,
                'site_url' => $site_url,
                'plugin_version' => $plugin_version,
                'woocommerce_active' => (bool) $woocommerce_active,
                'woocommerce_version' => $woocommerce_version,
            ]),
        ]);

        return $this->parse_response($response);
    }

    /**
     * Disconnect this site using its site token. Used when the merchant clicks
     * Disconnect in the plugin and the legacy JWT flow is not available.
     */
    public function disconnect_site($site_id) {
        $site_token = get_option('riseai_site_token');

        if (!$site_token) {
            return ['error' => 'This site is not paired'];
        }

        $response = wp_remote_post($this->api_url . '/widget/wordpress/disconnect', [
            'timeout' => 15,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-Rise-Site-Token' => $site_token,
            ],
            'body' => wp_json_encode(['site_id' => $site_id]),
        ]);

        return $this->parse_response($response);
    }

    public function get_token() {
        return $this->token;
    }

    public function get_refresh_token() {
        return $this->refresh_token;
    }

    public function is_token_valid() {
        if (!$this->token || !$this->token_expires) {
            return false;
        }
        return $this->token_expires > time();
    }

    public function set_tokens($token, $refresh_token, $expires_in) {
        $this->token = $token;
        $this->refresh_token = $refresh_token;
        $this->token_expires = time() + $expires_in;

        update_option('riseai_token', $token);
        update_option('riseai_refresh_token', $refresh_token);
        update_option('riseai_token_expires', $this->token_expires);
    }

    public function clear_tokens() {
        $this->token = null;
        $this->refresh_token = null;
        $this->token_expires = null;

        delete_option('riseai_token');
        delete_option('riseai_refresh_token');
        delete_option('riseai_token_expires');
    }

    public function login($email, $password) {
        $response = wp_remote_post($this->api_url . '/auth/email/login', [
            'method' => 'POST',
            'headers' => ['Content-Type' => 'application/json'],
            'body' => wp_json_encode(['email' => $email, 'password' => $password]),
        ]);

        return $this->parse_response($response);
    }

    public function confirm_otp($token, $code) {
        $response = wp_remote_post($this->api_url . '/auth/email/confirm-otp', [
            'method' => 'POST',
            'headers' => ['Content-Type' => 'application/json'],
            'body' => wp_json_encode(['token' => $token, 'code' => $code]),
        ]);

        return $this->parse_response($response);
    }

    public function get_me() {
        $response = wp_remote_get($this->api_url . '/auth/me', [
            'headers' => ['Authorization' => 'Bearer ' . $this->token],
        ]);

        return $this->parse_response($response);
    }

    public function refresh_token() {
        $response = wp_remote_post($this->api_url . '/auth/refresh', [
            'method' => 'POST',
            'headers' => ['Authorization' => 'Bearer ' . $this->refresh_token],
        ]);

        return $this->parse_response($response);
    }

    public function integrate($workspace_id, $site_url) {
        $response = wp_remote_post($this->api_url . '/widget/wordpress/integrate', [
            'method' => 'POST',
            'headers' => [
                'Authorization' => 'Bearer ' . $this->token,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode([
                'workspace_id' => $workspace_id,
                'site_url' => $site_url,
            ]),
        ]);

        return $this->parse_response($response);
    }

    public function get_workspace($workspace_id) {
        $response = wp_remote_get(
            $this->api_url . '/widget/wordpress/workspace/' . $workspace_id,
            ['headers' => ['Authorization' => 'Bearer ' . $this->token]]
        );

        return $this->parse_response($response);
    }

    public function disconnect($workspace_id) {
        $response = wp_remote_post($this->api_url . '/widget/wordpress/integrate', [
            'method' => 'DELETE',
            'headers' => [
                'Authorization' => 'Bearer ' . $this->token,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode(['workspace_id' => $workspace_id]),
        ]);

        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }

        return $this->parse_response($response);
    }
}
