<?php

if (!defined('ABSPATH')) {
    exit;
}

class Rise_AI_Frontend_Loader {
    private $boot_js_url;

    public function __construct() {
        $this->boot_js_url = RISE_AI_BOOT_URL;

        add_action('wp_enqueue_scripts', [$this, 'enqueue_widget']);
        add_action('rest_api_init', [$this, 'register_cart_route']);
        add_action('admin_init', [$this, 'maybe_send_heartbeat']);
        add_action('activated_plugin', [$this, 'reset_heartbeat_throttle']);
        add_action('deactivated_plugin', [$this, 'reset_heartbeat_throttle']);
        // Classic checkout. The block checkout (Store API) deliberately skips
        // this hook, so it is covered by the Store API hook below.
        add_action('woocommerce_checkout_order_created', [$this, 'attach_visitor_to_order']);
        // Block checkout, WooCommerce 7.2+. Fires on every place-order attempt,
        // before payment, so a retried checkout refreshes the meta.
        add_action('woocommerce_store_api_checkout_order_processed', [$this, 'attach_visitor_to_order']);
    }

    public function reset_heartbeat_throttle() {
        delete_option('riseai_last_heartbeat');
    }

    /**
     * Report capabilities to Rise AI at most once every fifteen minutes.
     * WooCommerce activation/deactivation resets the throttle so the
     * dashboard sees the change on the next admin request. A short interval
     * also means a disconnect made in the Rise AI dashboard clears the stale
     * local pairing promptly instead of leaving the plugin showing "Connected"
     * for hours.
     */
    public function maybe_send_heartbeat() {
        if (!is_admin() || wp_doing_ajax() || !current_user_can('manage_options')) {
            return;
        }

        $site_id = get_option('riseai_site_id');
        $site_token = get_option('riseai_site_token');
        if (!$site_id || !$site_token) {
            return;
        }

        $last_sent = (int) get_option('riseai_last_heartbeat', 0);
        if ($last_sent && (time() - $last_sent) < 15 * MINUTE_IN_SECONDS) {
            return;
        }

        // Set the throttle before the request so a timeout cannot cause a
        // heartbeat on every admin page load.
        update_option('riseai_last_heartbeat', time());

        $client = new Rise_AI_API_Client();
        $result = $client->heartbeat(
            $site_id,
            home_url(),
            defined('RISE_AI_VERSION') ? RISE_AI_VERSION : '1.0.0',
            class_exists('WooCommerce'),
            defined('WC_VERSION') ? WC_VERSION : null
        );

        if (in_array((int) ($result['_http_status'] ?? 0), [401, 403, 404], true)) {
            // The server rejected this token or the integration no longer
            // exists (for example it was disconnected in the Rise AI
            // dashboard). Local pairing is stale; clear it and reconnect.
            delete_option('riseai_site_token');
            delete_option('riseai_site_id');
            delete_option('riseai_workspace_id');
            delete_option('riseai_workspace_name');
            delete_option('riseai_site_url');
            delete_option('riseai_integration_type');
            delete_option('riseai_last_heartbeat');
            delete_option('riseai_last_status_check');
            delete_option('riseai_site_mismatch');
            return;
        }

        if (self::record_site_mismatch($result)) {
            return;
        }

        if (!empty($result['integration_type'])) {
            update_option(
                'riseai_integration_type',
                sanitize_key($result['integration_type'])
            );
        }

        // The server may keep a different surviving row id when a WordPress
        // connection is upgraded to WooCommerce. Heal the stored id so later
        // disconnect calls use the right integration.
        if (!empty($result['site_id'])) {
            $returned_site_id = sanitize_text_field($result['site_id']);
            if ($returned_site_id !== $site_id) {
                update_option('riseai_site_id', $returned_site_id);
            }
        }
    }

    /**
     * Rise AI rejects a heartbeat with 400 `site_mismatch` when this site's
     * address no longer matches the address it was connected with: the site
     * moved to a new domain, or this is a copy (for example a staging clone)
     * that still holds the original site's token. Remember that so the admin
     * page can explain it, and so Disconnect and uninstall on a copy forget
     * the connection locally instead of disconnecting the original site.
     * A successful heartbeat clears the flag.
     *
     * @param array $result Heartbeat response from Rise_AI_API_Client.
     * @return bool True when the response was a site mismatch.
     */
    public static function record_site_mismatch($result) {
        $status = is_array($result) ? (int) ($result['_http_status'] ?? 0) : 0;
        $is_mismatch = $status === 400 && ($result['code'] ?? '') === 'site_mismatch';

        if ($is_mismatch) {
            update_option('riseai_site_mismatch', esc_url_raw(home_url()), false);
        } elseif ($status >= 200 && $status < 300) {
            delete_option('riseai_site_mismatch');
        }

        return $is_mismatch;
    }

    /**
     * The cart endpoint is intentionally public. It is read-only and returns
     * only the cart of the session that sent the request (resolved from the
     * visitor's own WooCommerce session cookie), with no-store headers.
     * Shoppers are mostly logged out, so a wp_rest nonce would not identify
     * them, and pages served from a cache would carry expired nonces and
     * break the widget's cart view.
     */
    public function register_cart_route() {
        register_rest_route('rise-ai/v1', '/cart', [
            'methods' => 'GET',
            'callback' => [$this, 'get_cart_snapshot'],
            'permission_callback' => [$this, 'allow_same_site_cart_request'],
        ]);
    }

    /**
     * Only this site's own pages may read the cart (WP-08). Browsers send an
     * Origin header on cross-site requests; one that is not this site is
     * refused, so the endpoint does not rely on SameSite cookie defaults.
     * Requests without an Origin (same-origin GETs) are allowed.
     *
     * @param \WP_REST_Request $request
     * @return true|\WP_Error
     */
    public function allow_same_site_cart_request($request) {
        $origin = $request->get_header('origin');
        if (empty($origin)) {
            return true;
        }

        $normalize = function ($url) {
            $host = wp_parse_url($url, PHP_URL_HOST);
            return is_string($host) ? preg_replace('/^www\./', '', strtolower($host)) : '';
        };
        $origin_host = $normalize($origin);
        foreach ([home_url(), site_url()] as $own) {
            if ($origin_host !== '' && $origin_host === $normalize($own)) {
                return true;
            }
        }

        return new \WP_Error(
            'riseai_cart_forbidden',
            __('The cart can only be read by this site.', 'riseassist'),
            ['status' => 403]
        );
    }

    /**
     * Fires during WooCommerce checkout, before payment and before webhooks
     * are dispatched.  Attaches the Rise AI visitor ID (written to a cookie by
     * boot.js) and the ordered items (with product page URLs) to the order as
     * private meta so the server-side review prompt can link the
     * order.created / order.updated webhook back to the visitor session.
     *
     * @param \WC_Order $order
     */
    public function attach_visitor_to_order( $order ) {
        $workspace_id = get_option('riseai_workspace_id');
        if ( ! $workspace_id ) {
            return;
        }

        $cookie_name = 'riseai_visitor_' . $workspace_id;
        $visitor_id  = isset( $_COOKIE[ $cookie_name ] )
            ? sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) )
            : null;

        if ( ! $visitor_id ) {
            return;
        }

        $order->update_meta_data( '_rise_ai_visitor_id', $visitor_id );

        // Read the items from the order rather than the cart: both checkout
        // paths have created the line items by now, and the order is what the
        // webhook describes.  Stored as JSON in order meta and forwarded via
        // the order webhook to the API.
        $items = [];
        foreach ( $order->get_items() as $order_item ) {
            $product = $order_item->get_product();
            if ( ! $product ) {
                continue;
            }
            $items[] = [
                'title'    => $product->get_name(),
                'quantity' => (int) $order_item->get_quantity(),
                'url'      => get_permalink( $product->get_id() ) ?: null,
            ];
        }

        $order->update_meta_data( '_rise_ai_cart_items', wp_json_encode( $items ) );
        $order->save();
    }

    public function enqueue_widget() {
        $workspace_id = get_option('riseai_workspace_id');

        if (!$workspace_id) {
            return;
        }

        $integration_type = get_option('riseai_integration_type', 'wordpress');
        $is_woocommerce = $integration_type === 'woocommerce' && class_exists('WooCommerce');

        $config = [
            'workspaceId' => (string) $workspace_id,
            'platform' => $is_woocommerce ? 'woocommerce' : 'generic',
        ];
        if ($is_woocommerce) {
            $config['cartEndpoint'] = esc_url_raw(rest_url('rise-ai/v1/cart'));
            $config['wpRestNonce'] = wp_create_nonce('wp_rest');
        }
        $config['page'] = $this->get_page_context();

        // boot.js is a hosted service script; a null version keeps WordPress
        // from appending ?ver=, which would not track widget releases anyway.
        // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
        wp_enqueue_script('rise-ai-boot', $this->boot_js_url, [], null, [
            'in_footer' => true,
            'strategy' => 'defer',
        ]);
        // boot.js reads window.RiseAI when it runs, so the config must come
        // first. wp_json_encode escapes "/" so the values cannot close the
        // script tag.
        wp_add_inline_script(
            'rise-ai-boot',
            'window.RiseAI = Object.assign(window.RiseAI || {}, ' . wp_json_encode($config) . ');',
            'before'
        );
    }

    private function get_page_context() {
        if (function_exists('is_cart') && is_cart()) {
            $type = 'cart';
        } elseif (function_exists('is_checkout') && is_checkout()) {
            $type = 'checkout';
        } elseif (function_exists('is_product') && is_product()) {
            $type = 'product';
        } elseif (function_exists('is_product_category') && is_product_category()) {
            $type = 'collection';
        } elseif (is_front_page()) {
            $type = 'home';
        } else {
            $type = 'other';
        }

        return [
            'type' => $type,
        ];
    }

    public function get_cart_snapshot() {
        // In REST API context WooCommerce does not automatically initialise the
        // cart session.  wc_load_cart() (available since WooCommerce 3.6.4)
        // explicitly boots the session handler and the cart object so that
        // WC()->cart reflects the visitor's actual session cookies.
        if (function_exists('wc_load_cart')) {
            wc_load_cart();
            // wc_load_cart() registers WC()->session->save_data() on the PHP
            // 'shutdown' action at priority 20 so the session is persisted when
            // the request ends.  In a REST context this causes an InnoDB row
            // lock on the woocommerce_sessions table: if the visitor's browser
            // fires an add-to-cart AJAX at the same time, that request's UPDATE
            // on the same session row blocks until our shutdown hook releases
            // the lock — manifesting as an add-to-cart spinner that never
            // resolves.  We're only reading the cart here, so remove the hook
            // so our request never writes back to the session table.
            if ( WC()->session ) {
                remove_action( 'shutdown', [ WC()->session, 'save_data' ], 20 );
            }
        }

        // Build an empty-cart response helper so we can attach no-cache headers
        // to every response path, preventing caching plugins (WP Rocket,
        // W3 Total Cache) and CDNs from serving a stale cart to the next visitor.
        $empty_response = function () {
            $res = rest_ensure_response([
                'itemCount'   => 0,
                'totalAmount' => 0,
                'currency'    => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : null,
                'cartHash'    => '',
                'items'       => [],
            ]);
            $res->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $res->header('Pragma', 'no-cache');
            return $res;
        };

        if (!function_exists('WC') || !WC()->cart) {
            return $empty_response();
        }

        $cart = WC()->cart;

        if ($cart->is_empty()) {
            return $empty_response();
        }

        $items = [];

        foreach ($cart->get_cart() as $cart_item) {
            $product = $cart_item['data'] ?? null;
            if (!$product) {
                continue;
            }

            $items[] = [
                'productId' => (string) $product->get_id(),
                'variantId' => isset($cart_item['variation_id']) && $cart_item['variation_id'] ? (string) $cart_item['variation_id'] : null,
                'title'     => $product->get_name(),
                'quantity'  => (int) $cart_item['quantity'],
                'price'     => (float) wc_get_price_to_display($product),
                'imageUrl'  => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') ?: null,
                'url'       => get_permalink($product->get_id()) ?: null,
            ];
        }

        $res = rest_ensure_response([
            'itemCount'   => (int) $cart->get_cart_contents_count(),
            'totalAmount' => (float) $cart->get_total('edit'),
            'currency'    => get_woocommerce_currency(),
            'cartHash'    => $cart->get_cart_hash(),
            'items'       => $items,
        ]);
        $res->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $res->header('Pragma', 'no-cache');
        return $res;
    }
}
