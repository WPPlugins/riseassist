<?php
/**
 * Plugin Name: RISEAssist – AI Chat Assistant for RISE AI
 * Description: Connect your site to RISE AI to answer customer messages, book appointments, and recover abandoned carts.
 * Version: 1.0.5
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Author: RISE AI Technologies Pty Ltd
 * Author URI: https://riseai.ai
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: riseassist
 */

if (!defined('ABSPATH')) {
    exit;
}

define('RISE_AI_VERSION', '1.0.5');

// The only place RISE AI URLs live in the plugin. The WordPress.org build always
// talks to production; a staging or local test site overrides these constants
// in wp-config.php (RISE_AI_APP_URL alone moves boot.js and the dashboard links).
if (!defined('RISE_AI_APP_URL')) {
    define('RISE_AI_APP_URL', 'https://app.riseai.ai');
}
if (!defined('RISE_AI_API_URL')) {
    $rise_ai_api_prefix = defined('RISE_AI_API_PREFIX') ? RISE_AI_API_PREFIX : 'api';
    define('RISE_AI_API_URL', 'https://riseai.ai/' . $rise_ai_api_prefix);
}
if (!defined('RISE_AI_BOOT_URL')) {
    define('RISE_AI_BOOT_URL', RISE_AI_APP_URL . '/boot.js');
}

require_once plugin_dir_path(__FILE__) . 'includes/API_Client.php';
require_once plugin_dir_path(__FILE__) . 'includes/Admin_Page.php';
require_once plugin_dir_path(__FILE__) . 'includes/Frontend_Loader.php';
require_once plugin_dir_path(__FILE__) . 'includes/Privacy.php';

function rise_ai_init() {
    new Rise_AI_Admin_Page();
    new Rise_AI_Frontend_Loader();
    new Rise_AI_Privacy();
}
add_action('plugins_loaded', 'rise_ai_init');

/**
 * Order data is read and written through the WC_Order API only, so the
 * plugin works with WooCommerce High-Performance Order Storage.
 */
function rise_ai_declare_woocommerce_compatibility() {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
}
add_action('before_woocommerce_init', 'rise_ai_declare_woocommerce_compatibility');

/**
 * boot.js keeps visitor tracking and smart automations off until the WP
 * Consent API reports "statistics" consent; the chat itself always loads.
 * Registering tells the WP Consent API (and the banner plugins built on it)
 * that this plugin respects those signals.
 */
add_filter('wp_consent_api_registered_' . plugin_basename(__FILE__), '__return_true');

function rise_ai_register_cookie_info() {
    if (!function_exists('wp_add_cookie_info')) {
        return;
    }
    wp_add_cookie_info(
        'riseai_visitor_*',
        'RISE AI',
        'statistics',
        __('30 days', 'riseassist'),
        __('Recognises a returning visitor so chat history and store automations (such as abandoned-cart messages) can be linked to them.', 'riseassist')
    );
}
add_action('init', 'rise_ai_register_cookie_info');

/**
 * The plugin was renamed from "Rise AI Chat" to RISE AI. Both builds register
 * the same admin actions and menu slug, so leaving the old plugin active makes
 * pairing and disconnect behave unpredictably.
 */
function rise_ai_legacy_plugin_notice() {
    if (!current_user_can('activate_plugins')) {
        return;
    }

    $active_plugins = (array) get_option('active_plugins', []);
    $network_plugins = array_keys((array) get_site_option('active_sitewide_plugins', []));
    foreach (array_merge($active_plugins, $network_plugins) as $plugin) {
        if (basename((string) $plugin) === 'rise-ai-chat.php') {
            echo '<div class="notice notice-warning"><p>'
                . esc_html__('The old Rise AI Chat plugin is still active. Deactivate and delete it before using RISEAssist, or the two plugins will conflict.', 'riseassist')
                . '</p></div>';
            return;
        }
    }
}
add_action('admin_notices', 'rise_ai_legacy_plugin_notice');

register_activation_hook(__FILE__, 'rise_ai_activate');
function rise_ai_activate() {
    // Account-wide RISE session tokens: never autoload them into every
    // request's alloptions/object cache (WP-04).
    add_option('riseai_token', '', '', 'no');
    add_option('riseai_refresh_token', '', '', 'no');
    add_option('riseai_token_expires', '', '', 'no');
    add_option('riseai_workspace_id', '', '', 'yes');
    add_option('riseai_workspace_name', '', '', 'yes');
    add_option('riseai_site_token', '', '', 'yes');
    add_option('riseai_site_id', '', '', 'yes');
    add_option('riseai_site_url', '', '', 'yes');
    add_option('riseai_last_heartbeat', 0, '', 'no');
    add_option('riseai_last_status_check', 0, '', 'no');
}

register_uninstall_hook(__FILE__, 'rise_ai_uninstall');
function rise_ai_uninstall() {
    // On multisite the hook runs once for the whole network: clean every
    // site, not just the main one (WP-06).
    if (is_multisite() && function_exists('get_sites')) {
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $blog_id) {
            switch_to_blog((int) $blog_id);
            rise_ai_uninstall_site();
            restore_current_blog();
        }
        return;
    }
    rise_ai_uninstall_site();
}

function rise_ai_uninstall_site() {
    $api_url = rtrim(RISE_AI_API_URL, '/');
    $workspace_id = get_option('riseai_workspace_id');
    $token = get_option('riseai_token');
    $site_id = get_option('riseai_site_id');
    $site_token = get_option('riseai_site_token');

    // On a copy whose address does not match the connected site, the stored
    // token belongs to the original site: do not disconnect it from here.
    $site_mismatch = (bool) get_option('riseai_site_mismatch');

    if ($site_id && $site_token && !$site_mismatch) {
        wp_remote_post($api_url . '/widget/wordpress/disconnect', [
            'timeout' => 10,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-Rise-Site-Token' => $site_token,
            ],
            'body' => wp_json_encode(['site_id' => $site_id]),
        ]);
    } elseif ($workspace_id && $token && !$site_mismatch) {
        wp_remote_post($api_url . '/widget/wordpress/integrate', [
            'method' => 'DELETE',
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode(['workspace_id' => $workspace_id]),
        ]);
    }

    delete_option('riseai_token');
    delete_option('riseai_refresh_token');
    delete_option('riseai_token_expires');
    delete_option('riseai_workspace_id');
    delete_option('riseai_workspace_name');
    delete_option('riseai_site_token');
    delete_option('riseai_site_id');
    delete_option('riseai_site_url');
    delete_option('riseai_last_heartbeat');
    delete_option('riseai_last_status_check');
    delete_option('riseai_integration_type');
    delete_option('riseai_site_mismatch');

    rise_ai_revoke_woocommerce_keys();
    rise_ai_delete_order_meta();
}

/**
 * Delete the WooCommerce REST keys this site granted to RISE AI. WooCommerce
 * describes them as "RISE AI - API read_write (created on ...)", starting
 * with the app_name RISE AI asks for, and leaves them active after the
 * plugin is disconnected or removed (WP-06).
 */
function rise_ai_revoke_woocommerce_keys() {
    global $wpdb;

    $table = $wpdb->prefix . 'woocommerce_api_keys';
    // WooCommerce may be inactive or never installed on this site.
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
        return;
    }

    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$table} WHERE description LIKE %s",
        $wpdb->esc_like('RISE AI ') . '%'
    ));
}

/**
 * Remove the visitor ID and cart snapshot the plugin attached to orders.
 * WooCommerce may already be inactive during uninstall, so this deletes the
 * rows directly from both the legacy post meta table and the HPOS order meta
 * table.
 */
function rise_ai_delete_order_meta() {
    global $wpdb;

    $meta_keys = ['_rise_ai_visitor_id', '_rise_ai_cart_items'];

    foreach ($meta_keys as $meta_key) {
        delete_post_meta_by_key($meta_key);
    }

    // WooCommerce has no API to delete a meta key across all HPOS orders, and
    // this runs once on uninstall, so a direct query without caching is fine.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
    $hpos_meta_table = $wpdb->prefix . 'wc_orders_meta';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $hpos_meta_table)) === $hpos_meta_table) {
        foreach ($meta_keys as $meta_key) {
            $wpdb->delete($hpos_meta_table, ['meta_key' => $meta_key]);
        }
    }
    // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
}
