<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Connects the order meta this plugin stores (_rise_ai_visitor_id and
 * _rise_ai_cart_items) to the WordPress privacy tools: suggested policy text,
 * the personal data exporter, and the personal data eraser.
 */
class Rise_AI_Privacy {
    const GROUP_ID = 'rise-ai';
    const ORDERS_PER_PAGE = 20;

    public function __construct() {
        add_action('admin_init', [$this, 'add_privacy_policy_content']);
        add_filter('wp_privacy_personal_data_exporters', [$this, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'register_eraser']);
    }

    public function add_privacy_policy_content() {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $content = '<p>' . __('This site uses RISE AI to answer visitor questions in a chat widget. The widget is loaded from RISE AI servers, and messages you type in it are sent to RISE AI to generate replies and so the site team can review the conversation.', 'riseassist') . '</p>'
            . '<p>' . __('RISE AI stores a visitor identifier in a cookie and in your browser storage so a returning visitor can continue a conversation. On stores using WooCommerce, the identifier and the items in your cart are saved with your order and sent to RISE AI, which may use them to ask for a review of the products you bought.', 'riseassist') . '</p>'
            . '<p>' . __('If the site uses a consent banner that supports the WP Consent API, this identifier is only stored, and store activity is only sent to RISE AI, after you allow statistics cookies. The chat itself works either way.', 'riseassist') . '</p>'
            . '<p>' . sprintf(
                /* translators: %s: link to the RISE AI privacy policy. */
                __('See the %s for how RISE AI handles this data.', 'riseassist'),
                '<a href="https://riseai.ai/privacy-policy">' . __('RISE AI privacy policy', 'riseassist') . '</a>'
            ) . '</p>';

        wp_add_privacy_policy_content('RISE AI', wp_kses_post($content));
    }

    public function register_exporter($exporters) {
        $exporters[self::GROUP_ID] = [
            'exporter_friendly_name' => __('RISE AI order data', 'riseassist'),
            'callback' => [$this, 'export_personal_data'],
        ];
        return $exporters;
    }

    public function register_eraser($erasers) {
        $erasers[self::GROUP_ID] = [
            'eraser_friendly_name' => __('RISE AI order data', 'riseassist'),
            'callback' => [$this, 'erase_personal_data'],
        ];
        return $erasers;
    }

    public function export_personal_data($email_address, $page = 1) {
        $orders = $this->get_orders($email_address, $page);
        $items = [];

        foreach ($orders as $order) {
            $visitor_id = $order->get_meta('_rise_ai_visitor_id');
            $cart_items = $order->get_meta('_rise_ai_cart_items');
            if (!$visitor_id && !$cart_items) {
                continue;
            }

            $items[] = [
                'group_id' => self::GROUP_ID,
                'group_label' => __('RISE AI', 'riseassist'),
                'item_id' => 'rise-ai-order-' . $order->get_id(),
                'data' => [
                    ['name' => __('Order', 'riseassist'), 'value' => $order->get_order_number()],
                    ['name' => __('RISE AI visitor ID', 'riseassist'), 'value' => (string) $visitor_id],
                    ['name' => __('Cart items sent to RISE AI', 'riseassist'), 'value' => (string) $cart_items],
                ],
            ];
        }

        return [
            'data' => $items,
            'done' => count($orders) < self::ORDERS_PER_PAGE,
        ];
    }

    public function erase_personal_data($email_address, $page = 1) {
        $orders = $this->get_orders($email_address, $page);
        $removed = false;

        foreach ($orders as $order) {
            if (!$order->get_meta('_rise_ai_visitor_id') && !$order->get_meta('_rise_ai_cart_items')) {
                continue;
            }
            $order->delete_meta_data('_rise_ai_visitor_id');
            $order->delete_meta_data('_rise_ai_cart_items');
            $order->save();
            $removed = true;
        }

        $done = count($orders) < self::ORDERS_PER_PAGE;
        // This only clears the RISE AI keys stored in WooCommerce orders.
        // Chats, visitor sessions and synced orders live in the connected
        // RISE AI workspace, so say so instead of reporting a complete
        // erasure (WP-PRIV-01).
        $retained = $done && (bool) get_option('riseai_workspace_id');

        return [
            'items_removed' => $removed,
            'items_retained' => $retained,
            'messages' => $retained
                ? [__('RISE AI may still hold this customer\'s chat conversations, visitor sessions and synced orders. Delete them from your RISE AI workspace to complete the request.', 'riseassist')]
                : [],
            'done' => $done,
        ];
    }

    /**
     * @return \WC_Order[]
     */
    private function get_orders($email_address, $page) {
        if (!function_exists('wc_get_orders') || !is_email($email_address)) {
            return [];
        }

        return wc_get_orders([
            'billing_email' => $email_address,
            'limit' => self::ORDERS_PER_PAGE,
            'page' => max(1, (int) $page),
            'type' => 'shop_order',
        ]);
    }
}
