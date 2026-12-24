<?php

if (!defined('ABSPATH')) {
    exit;
}

class Rise_AI_Admin_Page {
    private $api_client;

    public function __construct() {
        $this->api_client = new Rise_AI_API_Client();
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_styles']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        add_action('admin_post_rise_ai_chat_login', [$this, 'handle_login']);
        add_action('admin_post_rise_ai_chat_pair', [$this, 'handle_pair']);
        add_action('admin_post_rise_ai_chat_confirm_otp', [$this, 'handle_confirm_otp']);
        add_action('admin_post_rise_ai_chat_select_workspace', [$this, 'handle_select_workspace']);
        add_action('admin_post_rise_ai_chat_disconnect', [$this, 'handle_disconnect']);
        add_filter('admin_body_class', [$this, 'add_body_class']);
        add_action('in_admin_header', [$this, 'hide_other_notices'], PHP_INT_MAX);
    }

    /**
     * Keep notices from other plugins and themes off the RISEAssist screen.
     * Only this screen is affected; they still show everywhere else in admin.
     */
    public function hide_other_notices() {
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'toplevel_page_rise-ai-chat') {
            return;
        }
        foreach (['admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices'] as $hook) {
            remove_all_actions($hook);
        }
        // Our own warning about the old plugin must stay.
        add_action('admin_notices', 'rise_ai_legacy_plugin_notice');
    }

    public function add_body_class($classes) {
        $screen = get_current_screen();
        if ($screen && $screen->id === 'toplevel_page_rise-ai-chat') {
            $classes .= ' rise-ai-fullview';
        }
        return $classes;
    }

    public function add_admin_menu() {
        add_menu_page(
            'RISEAssist',
            'RISEAssist',
            'manage_options',
            'rise-ai-chat',
            [$this, 'render_admin_page'],
            'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjQiIGhlaWdodD0iMjQiIHZpZXdCb3g9IjAgMCAyNCAyNCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cGF0aCBkPSJNMjQgMTMuNDcyTDkuNzI4IDMuNzA4Yy0xLjM5MS0xLjM5MS0zLjYzOS0xLjM5MS01LjAzIDBjLTEuMzkxIDEuMzkxLTEuMzkxIDMuNjM5IDAgNS4wMzJsMTQuMjcyIDE0LjI3MmMxLjM5MSAxLjM5MSAzLjYzOSAxLjM5MSA1LjAzIDBjMS4zOTEtMS4zOTEgMS4zOTEtMy42MzkgMC01LjAzMXpNMTIgMkM2LjYyNyAyIDIgNi42MjcgMiAxMnMwLjYyNyAxMCAxMCAxMCMzLjM3MyAwIDYtMi42MjcgNi02UzE1LjM3MyAyIDEyIDJ6IiBmaWxsPSIjN0UyMkNFIi8+PC9zdmc+',
            100
        );
    }

    public function enqueue_admin_styles($hook) {
        if ($hook !== 'toplevel_page_rise-ai-chat') {
            return;
        }
        wp_add_inline_style('wp-admin', '
            /* ════════════════════════════════════════════
               FULL-VIEW RESET — strip WP chrome padding
               on our admin page only
            ════════════════════════════════════════════ */
            body.rise-ai-fullview #wpcontent {
                padding-left: 0 !important;
            }
            body.rise-ai-fullview #wpbody-content {
                padding: 0 !important;
            }
            body.rise-ai-fullview #wpbody-content > .wrap {
                margin: 0 !important;
                padding: 0 !important;
            }
            body.rise-ai-fullview #wpfooter {
                display: none !important;
            }

            /* ════════════════════════════════════════════
               TWO-COLUMN PAGE WRAPPER
            ════════════════════════════════════════════ */
            .rise-ai-page {
                display: flex;
                flex-direction: row;
                min-height: calc(100vh - 32px);
                overflow: hidden;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            }

            /* ════════════════════════════════════════════
               LEFT PANEL  (55%)
            ════════════════════════════════════════════ */
            .rise-ai-left-panel {
                position: relative;
                width: 55%;
                overflow: hidden;
                background-color: #F3F0FF;
                display: flex;
                flex-direction: column;
            }

            /* ── Background mesh SVG ── */
            .rise-ai-mesh-wrap {
                position: absolute;
                inset: 0;
                display: flex;
                align-items: center;
                justify-content: center;
                pointer-events: none;
                z-index: 0;
            }
            .rise-ai-mesh-inner {
                width: 120%;
                height: 120%;
            }
            .rise-ai-mesh-svg {
                width: 100%;
                height: 100%;
            }
            .rise-ai-mesh-path {
                transform-origin: 50% 50%;
                animation: rise-ai-mesh-spin 20s linear infinite;
            }
            @keyframes rise-ai-mesh-spin {
                to { transform: rotate(360deg); }
            }

            /* ── Frosted-glass overlay ── */
            .rise-ai-mesh-overlay {
                position: absolute;
                inset: 0;
                background: rgba(255,255,255,0.1);
                backdrop-filter: blur(1px);
                -webkit-backdrop-filter: blur(1px);
                z-index: 10;
            }

            /* ── Left panel content (above mesh) ── */
            .rise-ai-left-content {
                position: relative;
                z-index: 20;
                display: flex;
                flex-direction: column;
                height: 100%;
            }

            /* ── Logo ── */
            .rise-ai-left-logo {
                padding: 48px 0 0 48px;
                height: 80px;
                flex-shrink: 0;
            }
            .rise-ai-left-logo img {
                height: 36px;
                width: auto;
                object-fit: contain;
                object-position: left center;
            }

            /* ════════════════════════════════════════════
               FEATURE SHOWCASE
            ════════════════════════════════════════════ */
            .rise-ai-showcase-wrap {
                flex: 1;
                display: flex;
                align-items: center;
                justify-content: center;
                padding-bottom: 48px;
            }
            .rise-ai-showcase {
                position: relative;
                width: 460px;
                height: 600px;
            }
            .rise-ai-slide {
                position: absolute;
                inset: 0;
                display: none;
                flex-direction: column;
                justify-content: center;
                align-items: center;
            }
            .rise-ai-slide.active {
                display: flex;
            }

            /* ── Glassmorphic card base ── */
            .rise-ai-glass {
                background: rgba(255,255,255,0.16);
                backdrop-filter: blur(4px);
                -webkit-backdrop-filter: blur(4px);
                border: 2px solid rgba(255,255,255,0.24);
                border-radius: 24px;
            }

            /* ── Generic slide-in animation helpers ── */
            .rise-ai-anim {
                opacity: 0;
                transition: opacity 0.7s ease-out, transform 0.7s ease-out;
            }
            .rise-ai-anim.from-left  { transform: translateX(-128px); }
            .rise-ai-anim.from-right { transform: translateX(128px); }
            .rise-ai-anim.delay-100  { transition-delay: 0.1s; }
            .rise-ai-anim.delay-200  { transition-delay: 0.2s; }
            .rise-ai-anim.delay-300  { transition-delay: 0.3s; }
            .rise-ai-anim.delay-400  { transition-delay: 0.4s; }
            .rise-ai-anim.delay-500  { transition-delay: 0.5s; }
            .rise-ai-slide.active .rise-ai-anim.in {
                opacity: 1;
                transform: translateX(0);
            }

            /* ─── FeaturesCard ─── */
            .fsc-row {
                width: 100%;
                overflow: hidden;
                border-radius: 24px;
                display: flex;
            }
            .fsc-row.justify-end   { justify-content: flex-end; }
            .fsc-row.justify-start { justify-content: flex-start; }
            .fsc-row + .fsc-row    { margin-top: 28px; }
            .fsc-row.ml-32  { margin-left: 128px; }
            .fsc-row.ml-neg60 { margin-left: -240px; }
            .fsc-row.ml-72  { margin-left: 288px; }
            .fsc-row.ml-neg56 { margin-left: -224px; }
            .fsc-chip {
                flex-shrink: 0;
                padding: 24px;
                display: flex;
                flex-direction: row;
                align-items: center;
                gap: 12px;
            }
            .fsc-chip-col {
                flex-shrink: 0;
                padding: 24px;
                display: flex;
                flex-direction: column;
                gap: 20px;
            }
            .fsc-icon-wrap {
                width: 28px;
                height: 28px;
                border-radius: 6px;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            .fsc-icon-wrap svg { width: 14px; height: 14px; }
            .fsc-icon-blue   { background: #BDDDFD; color: #3673D5; }
            .fsc-icon-green  { background: #D1FADF; }
            .fsc-icon-yellow { background: #FFEBB3; }
            .fsc-icon-red    { background: #FFE1E1; }
            .fsc-chip-text {
                font-size: 14px;
                font-weight: 500;
                color: #6b7280;
                white-space: nowrap;
            }
            .fsc-chip-title {
                font-size: 16px;
                font-weight: 700;
                color: #111827;
            }
            .fsc-chip-desc {
                font-size: 14px;
                font-weight: 500;
                color: #6b7280;
            }

            /* ════════════════════════════════════════════
               RIGHT PANEL  (45%)
            ════════════════════════════════════════════ */
            .rise-ai-right-panel {
                width: 45%;
                background: #fff;
                overflow-y: auto;
                display: flex;
                flex-direction: column;
            }
            .rise-ai-right-inner {
                width: 100%;
                min-height: 100%;
                display: flex;
                flex-direction: column;
                padding: 48px;
                box-sizing: border-box;
            }

            /* ── Alert banners ── */
            .rise-ai-alert {
                padding: 12px 16px;
                border-radius: 8px;
                font-size: 13px;
                border: 1px solid;
                margin-bottom: 16px;
                line-height: 1.5;
            }
            .rise-ai-alert-error   { background: #fef2f2; border-color: #fecaca; color: #dc2626; }
            .rise-ai-alert-success { background: #f0fdf4; border-color: #86efac; color: #166534; }

            /* ── View heading ── */
            .rise-ai-heading {
                margin: 0 0 8px;
                font-size: 32px;
                font-weight: 600;
                color: #111827;
                line-height: 1.25;
            }
            .rise-ai-subheading {
                margin: 0 0 24px;
                font-size: 18px;
                color: #6b7280;
                line-height: 1.5;
            }

            /* ── Section divider ── */
            .rise-ai-section-divider {
                border: none;
                border-top: 1px solid #f3f4f6;
                margin: 20px 0;
            }

            /* ── Form groups ── */
            .rise-ai-form-group { margin-bottom: 24px; }
            .rise-ai-form-group label {
                display: block;
                font-size: 14px;
                font-weight: 600;
                color: #111827;
                margin-bottom: 8px;
            }
            .rise-ai-right-panel .rise-ai-input,
            .rise-ai-right-panel .rise-ai-input[type="text"],
            .rise-ai-right-panel .rise-ai-input[type="email"],
            .rise-ai-right-panel .rise-ai-input[type="password"] {
                width: 100% !important;
                padding: 10px 18px !important;
                border: 1px solid #d1d5db !important;
                border-radius: 9999px !important;
                font-size: 14px !important;
                color: #111827 !important;
                background: #fff !important;
                outline: none !important;
                transition: border-color 0.15s, box-shadow 0.15s !important;
                box-sizing: border-box !important;
                height: auto !important;
                box-shadow: none !important;
                line-height: 1.5 !important;
                min-height: 40px !important;
            }
            .rise-ai-right-panel .rise-ai-input:focus,
            .rise-ai-right-panel .rise-ai-input[type="text"]:focus,
            .rise-ai-right-panel .rise-ai-input[type="email"]:focus,
            .rise-ai-right-panel .rise-ai-input[type="password"]:focus {
                border-color: #4c28ff !important;
                box-shadow: 0 0 0 3px rgba(76,40,255,0.12) !important;
            }
            .rise-ai-right-panel .rise-ai-input::placeholder { color: #9ca3af; }

            /* ── Password field wrapper ── */
            .rise-ai-pw-wrap {
                position: relative;
            }
            .rise-ai-pw-wrap .rise-ai-input {
                padding-right: 48px !important;
            }
            .rise-ai-pw-toggle {
                position: absolute;
                top: 50%;
                right: 16px;
                transform: translateY(-50%);
                background: none;
                border: none;
                cursor: pointer;
                color: #9ca3af;
                padding: 0;
                display: flex;
                align-items: center;
            }

            /* ── Select ── */
            .rise-ai-right-panel .rise-ai-select {
                width: 100% !important;
                padding: 10px 18px !important;
                border: 1px solid #d1d5db !important;
                border-radius: 9999px !important;
                font-size: 14px !important;
                color: #111827 !important;
                background: #fff !important;
                outline: none !important;
                box-sizing: border-box !important;
                transition: border-color 0.15s, box-shadow 0.15s !important;
                height: auto !important;
                box-shadow: none !important;
                line-height: 1.5 !important;
                max-width: 100% !important;
                display: block !important;
                min-height: 40px !important;
            }
            .rise-ai-right-panel .rise-ai-select:focus {
                border-color: #4c28ff !important;
                box-shadow: 0 0 0 3px rgba(76,40,255,0.12) !important;
            }

            /* ── Forgot password link ── */
            .rise-ai-forgot {
                display: flex;
                justify-content: flex-end;
                margin-bottom: 24px;
            }
            .rise-ai-forgot a {
                font-size: 14px;
                font-weight: 700;
                color: #4c28ff;
                text-decoration: none;
            }
            .rise-ai-forgot a:hover { text-decoration: underline; }

            /* ── Buttons ── */
            .rise-ai-btn {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                width: 100%;
                padding: 12px 16px;
                border-radius: 9999px;
                font-size: 14px;
                font-weight: 500;
                cursor: pointer;
                border: 1px solid transparent;
                transition: background-color 0.15s, opacity 0.15s;
                text-decoration: none;
                line-height: 1.5;
                box-sizing: border-box;
            }
            .rise-ai-btn + .rise-ai-btn { margin-top: 16px; }
            .rise-ai-btn-primary { background: #4c28ff; color: #fff !important; border-color: #4c28ff; }
            .rise-ai-btn-primary:hover { background: #3b1fee; border-color: #3b1fee; color: #fff !important; }
            .rise-ai-btn-outline { background: #fff; color: #374151 !important; border-color: #d1d5db; }
            .rise-ai-btn-outline:hover { background: #f9fafb; color: #374151 !important; }

            /* ── Workspace selection ── */
            .rise-ai-workspace-confirm {
                margin-top: 16px;
                width: 100%;
            }
            .rise-ai-workspace-card {
                display: flex;
                align-items: center;
                justify-content: space-between;
                width: 100%;
                padding: 14px 16px;
                border: none;
                border-bottom: 1px solid #f3f4f6;
                background: #fff;
                cursor: pointer;
                text-align: left;
                transition: background-color 0.15s;
                font-family: inherit;
            }
            .rise-ai-workspace-card:last-child {
                border-bottom: none;
            }
            .rise-ai-workspace-card:hover {
                background-color: #f9fafb;
            }
            .rise-ai-workspace-card.selected {
                background-color: #f0edff;
            }
            .rise-ai-workspace-card .rise-ai-workspace-name {
                font-size: 14px;
                font-weight: 500;
                color: #111827;
            }
            .rise-ai-workspace-card .rise-ai-workspace-radio {
                width: 20px;
                height: 20px;
                border-radius: 9999px;
                border: 2px solid #d1d5db;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
                transition: all 0.15s;
            }
            .rise-ai-workspace-card.selected .rise-ai-workspace-radio {
                border-color: #4c28ff;
                background-color: #4c28ff;
            }
            .rise-ai-workspace-card .rise-ai-radio-check {
                display: none;
            }
            .rise-ai-workspace-card.selected .rise-ai-radio-check {
                display: block;
            }
            
            .rise-ai-workspace-list {
                max-height: 300px;
                overflow-y: auto;
                border: 1px solid #e5e7eb;
                border-radius: 12px;
            }

            /* ── Warning banner ── */
            .rise-ai-warn-banner {
                border-radius: 12px;
                padding: 12px;
                font-size: 14px;
                border: 1px solid;
                margin-top: 16px;
                line-height: 1.5;
            }
            .rise-ai-warn-banner-yellow {
                background: #fefce8;
                border-color: #fde047;
                color: #a16207;
            }
            .rise-ai-warn-banner-yellow.bg-yellow-50 {
                background: #fefce8;
                border-color: #fde047;
                color: #a16207;
            }
            .rise-ai-warn-banner-yellow.dark\:bg-yellow-900\/20 {
                background: rgba(134, 118, 20, 0.2);
            }

            /* ── Connected workspace badge ── */
            .rise-ai-workspace-badge {
                display: flex;
                align-items: center;
                gap: 10px;
                padding: 12px 14px;
                background: #f5f3ff;
                border: 1px solid #ddd6fe;
                border-radius: 10px;
                margin-bottom: 16px;
            }
            .rise-ai-workspace-badge-dot {
                width: 8px;
                height: 8px;
                border-radius: 50%;
                background: #4c28ff;
                flex-shrink: 0;
            }
            .rise-ai-workspace-badge-name {
                font-size: 13px;
                font-weight: 600;
                color: #3730a3;
            }

            /* ── Sign-up hint ── */
            .rise-ai-signup-hint {
                margin-top: 24px;
                text-align: center;
                font-size: 14px;
                font-weight: 700;
                color: #374151;
            }
            .rise-ai-signup-hint a {
                font-weight: 700;
                color: #4c28ff;
                text-decoration: none;
            }
            .rise-ai-signup-hint a:hover { text-decoration: underline; }

            /* ── OR divider ── */
            .rise-ai-or-divider {
                display: flex;
                align-items: center;
                gap: 16px;
                margin: 24px 0;
            }
            .rise-ai-or-divider hr {
                flex: 1;
                border: none;
                border-top: 1px solid #e5e7eb;
                margin: 0;
            }
            .rise-ai-or-divider span {
                font-size: 14px;
                font-weight: 700;
                color: #9ca3af;
                white-space: nowrap;
            }
        ');
    }

    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'toplevel_page_rise-ai-chat') {
            return;
        }
        wp_enqueue_script('jquery');
        wp_add_inline_script('jquery', $this->get_admin_js() . $this->get_workspace_selection_js());
    }

    private function get_workspace_selection_js() {
        return '
(function () {
    /* ══════════════════════════════════════════════
       WORKSPACE SELECTION CARDS
    ══════════════════════════════════════════════ */
    function initWorkspaceSelection() {
        var selectedCard = null;
        var selectedId = null;
        var selectedName = null;
        var confirmBtn = document.getElementById("rise-ai-confirm-btn");
        var hiddenInput = document.getElementById("rise-ai-selected-workspace");
        var warningDiv = document.getElementById("rise-ai-selected-warning");
        var warningName = document.getElementById("rise-ai-selected-name");

        function selectCard(card) {
            if (selectedCard) {
                selectedCard.classList.remove("selected");
                var prevRadio = selectedCard.querySelector(".rise-ai-workspace-radio");
                var prevCheck = selectedCard.querySelector(".rise-ai-radio-check");
                if (prevRadio) {
                    prevRadio.style.borderColor = "#d1d5db";
                    prevRadio.style.backgroundColor = "transparent";
                }
                if (prevCheck) {
                    prevCheck.style.display = "none";
                }
            }

            selectedCard = card;
            selectedId = card.dataset.workspaceId;
            selectedName = card.dataset.workspaceName;
            card.classList.add("selected");

            var radio = card.querySelector(".rise-ai-workspace-radio");
            var check = card.querySelector(".rise-ai-radio-check");
            if (radio) {
                radio.style.borderColor = "#4c28ff";
                radio.style.backgroundColor = "#4c28ff";
            }
            if (check) {
                check.style.display = "block";
            }

            if (hiddenInput) hiddenInput.value = selectedId;
            if (confirmBtn) confirmBtn.disabled = false;
            if (warningDiv) warningDiv.style.display = "block";
            if (warningName) warningName.textContent = selectedName;
        }

        document.addEventListener("click", function (e) {
            var card = e.target.closest(".rise-ai-workspace-card");
            if (!card) return;
            selectCard(card);
        });

        document.addEventListener("keydown", function (e) {
            if (e.key === "Enter" || e.key === " ") {
                var card = e.target.closest(".rise-ai-workspace-card");
                if (card) {
                    e.preventDefault();
                    selectCard(card);
                }
            }
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", initWorkspaceSelection);
    } else {
        initWorkspaceSelection();
    }
}());
';
    }

    private function get_admin_js() {
        return '
(function () {
    /* ═══════════════════════════════════════════════
       FEATURE CARDS ENTRANCE
    ═══════════════════════════════════════════════ */
    document.addEventListener("DOMContentLoaded", function () {
        setTimeout(function () {
            var anims = document.querySelectorAll("#rise-ai-features .rise-ai-anim");
            for (var i = 0; i < anims.length; i++) { anims[i].classList.add("in"); }
        }, 50);
    });

    /* ═══════════════════════════════════════════════
       PASSWORD VISIBILITY TOGGLE
    ═══════════════════════════════════════════════ */
    document.addEventListener("click", function (e) {
        if (!e.target.closest("#rise-ai-pw-toggle")) return;
        var input   = document.getElementById("rise-ai-password");
        var iconShow = document.getElementById("rise-ai-eye-show");
        var iconHide = document.getElementById("rise-ai-eye-hide");
        if (!input) return;
        if (input.type === "password") {
            input.type = "text";
            if (iconShow) iconShow.style.display = "none";
            if (iconHide) iconHide.style.display = "";
        } else {
            input.type = "password";
            if (iconShow) iconShow.style.display = "";
            if (iconHide) iconHide.style.display = "none";
        }
    });

}());
';
    }

    /**
     * The plugin page must not trust local options alone: the site may have
     * been disconnected from the Rise AI dashboard. Validate at most once a
     * minute so a disconnected site stops showing "Connected" immediately
     * without adding a request to every admin page view.
     */
    private function refresh_remote_connection_state() {
        $site_id = get_option('riseai_site_id');
        $site_token = get_option('riseai_site_token');
        if (!$site_id || !$site_token) {
            return;
        }

        $last_checked = (int) get_option('riseai_last_status_check', 0);
        if ($last_checked && (time() - $last_checked) < MINUTE_IN_SECONDS) {
            return;
        }
        update_option('riseai_last_status_check', time());

        $client = new Rise_AI_API_Client();
        $result = $client->heartbeat(
            $site_id,
            home_url(),
            defined('RISE_AI_VERSION') ? RISE_AI_VERSION : '1.0.0',
            class_exists('WooCommerce'),
            defined('WC_VERSION') ? WC_VERSION : null
        );

        if (in_array((int) ($result['_http_status'] ?? 0), [401, 403, 404], true)) {
            $this->clear_local_connection();
            $this->api_client->clear_tokens();
            return;
        }

        if (Rise_AI_Frontend_Loader::record_site_mismatch($result)) {
            return;
        }

        if (empty($result['error'])) {
            update_option('riseai_last_heartbeat', time());

            if (!empty($result['site_id'])) {
                update_option('riseai_site_id', sanitize_text_field($result['site_id']));
            }
            if (!empty($result['integration_type'])) {
                update_option('riseai_integration_type', sanitize_key($result['integration_type']));
            }
            if (!empty($result['workspace_name'])) {
                update_option('riseai_workspace_name', sanitize_text_field($result['workspace_name']));
            }
        }
    }

    private function clear_local_connection() {
        delete_option('riseai_workspace_id');
        delete_option('riseai_workspace_name');
        delete_option('riseai_site_token');
        delete_option('riseai_site_id');
        delete_option('riseai_site_url');
        delete_option('riseai_integration_type');
        delete_option('riseai_last_heartbeat');
        delete_option('riseai_last_status_check');
        delete_option('riseai_site_mismatch');
    }

    /**
     * A 401/403/404 means the server no longer accepts this credential or the
     * integration was removed. Transport errors and 5xx responses must not
     * destroy the local connection state: the site may still be connected and
     * the admin needs the Disconnect button to retry.
     */
    private function connection_was_removed($result) {
        if (!is_array($result)) {
            return false;
        }

        return in_array((int) ($result['_http_status'] ?? 0), [401, 403, 404], true);
    }

    private function local_workspace_view() {
        return [
            'business_name' => get_option('riseai_workspace_name') ?: __('Your workspace', 'riseassist'),
        ];
    }

    /**
     * Stores a message for the current user's next page load and returns the
     * URL to redirect to. Keeps free text out of admin URLs (WP-05).
     */
    private function with_notice($type, $message, $url) {
        set_transient(
            'riseai_notice_' . get_current_user_id(),
            ['type' => $type === 'error' ? 'error' : 'success', 'message' => (string) $message],
            5 * MINUTE_IN_SECONDS
        );
        return add_query_arg('notice', '1', $url);
    }

    /** @return array{0: string, 1: string} error and success text */
    private function take_notice() {
        $key = 'riseai_notice_' . get_current_user_id();
        $notice = get_transient($key);
        if (!is_array($notice)) {
            return ['', ''];
        }
        delete_transient($key);
        $message = sanitize_text_field($notice['message'] ?? '');
        return ($notice['type'] ?? '') === 'error' ? [$message, ''] : ['', $message];
    }

    /**
     * The sign-in verification token stays on the server, keyed by user,
     * instead of in the admin URL (browser history, logs) (WP-05).
     */
    private function remember_verification_token($token) {
        set_transient('riseai_otp_' . get_current_user_id(), (string) $token, 10 * MINUTE_IN_SECONDS);
    }

    private function recall_verification_token() {
        $token = get_transient('riseai_otp_' . get_current_user_id());
        return is_string($token) ? $token : '';
    }

    public function render_admin_page() {
        $this->refresh_remote_connection_state();

        $workspace_id = get_option('riseai_workspace_id');
        $site_token = get_option('riseai_site_token');
        // Read-only view state from redirects; each form handler below checks
        // its own nonce before changing anything.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $pair_code = isset($_GET['pair']) ? sanitize_text_field(wp_unslash($_GET['pair'])) : '';
        // Messages come from this user's last action, never from the URL, so
        // a link can't show made-up text in a RISE AI alert (WP-05).
        list($error, $success) = $this->take_notice();
        $step = isset($_GET['step']) ? sanitize_text_field(wp_unslash($_GET['step'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $integration_type = get_option('riseai_integration_type', 'wordpress');
        $is_woocommerce = $integration_type === 'woocommerce';

        // A paired site does not need a Rise login in WordPress. The site token
        // is scoped to the workspace and is the primary connection from now on.
        $connected_workspace = null;
        if ($workspace_id && $site_token) {
            $connected_workspace = $this->local_workspace_view();
        } elseif ($workspace_id && $this->api_client->is_token_valid()) {
            $workspace_info = $this->api_client->get_workspace($workspace_id);
            if (isset($workspace_info['data'])) {
                $connected_workspace = $workspace_info['data'];
            } elseif ($this->connection_was_removed($workspace_info)) {
                // The JWT is valid but the integration is no longer active.
                delete_option('riseai_workspace_id');
                delete_option('riseai_workspace_name');
                $workspace_id = null;
            } else {
                // Transient API failure: keep the connection state and let the
                // admin retry the action instead of forcing a new sign-in.
                $connected_workspace = $this->local_workspace_view();
            }
        } elseif ($workspace_id) {
            // Token expired, try to refresh
            $refresh_result = $this->api_client->refresh_token();
            if (isset($refresh_result['token'])) {
                $this->api_client->set_tokens(
                    $refresh_result['token'],
                    $refresh_result['refreshToken'] ?? '',
                    $refresh_result['tokenExpires'] ?? 3600
                );
                $workspace_info = $this->api_client->get_workspace($workspace_id);
                if (isset($workspace_info['data'])) {
                    $connected_workspace = $workspace_info['data'];
                } elseif ($this->connection_was_removed($workspace_info)) {
                    delete_option('riseai_workspace_id');
                    delete_option('riseai_workspace_name');
                    $workspace_id = null;
                } else {
                    $connected_workspace = $this->local_workspace_view();
                }
            } elseif ($this->connection_was_removed($refresh_result)) {
                // Refresh was explicitly rejected; the session is gone.
                $this->api_client->clear_tokens();
                delete_option('riseai_workspace_id');
                delete_option('riseai_workspace_name');
                $workspace_id = null;
            } else {
                // Transient refresh failure: keep the local connection so the
                // admin can still disconnect or retry later.
                $connected_workspace = $this->local_workspace_view();
            }
        }

        // The workspace step needs the signed-in user's workspace list. If the
        // token expired or the API failed, fall back to the login view with a
        // real error instead of showing "No workspaces found".
        $user_data = null;
        if ($step === 'workspace' && !$connected_workspace) {
            $user_data = $this->api_client->get_me();
            if (!isset($user_data['workspaces']) || !is_array($user_data['workspaces'])) {
                $error = $this->api_error_message(
                    $user_data,
                    'We could not load your Rise AI workspaces.'
                );
                if ($this->connection_was_removed($user_data)) {
                    $this->api_client->clear_tokens();
                    $workspace_id = null;
                    $step = '';
                }
                $user_data = null;
            }
        }

        $logo_url = plugins_url('assets/riseai-logo.svg', dirname(__FILE__));
        ?>
        <div class="wrap">
        <div class="rise-ai-page">

            <!-- ═══════════════════════════════════════════
                 LEFT PANEL
            ═══════════════════════════════════════════ -->
            <div class="rise-ai-left-panel">

                <!-- Animated background mesh -->
                <div class="rise-ai-mesh-wrap">
                    <div class="rise-ai-mesh-inner">
                        <svg class="rise-ai-mesh-svg" viewBox="0 0 1115 988" fill="none"
                             xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid slice">
                            <g filter="url(#riseai-mesh-filter)" class="rise-ai-mesh-path">
                                <path
                                    d="M-56.7852 1504.58C-70.5475 1388.91 -52.0584 1124.44 131.996 991.953C362.065 826.342 991.999 584 827.415 190.304C672.747 -179.67 -122.499 -218.5 414.589 -267.923"
                                    stroke="url(#riseai-mesh-gradient)"
                                    stroke-opacity="0.64"
                                    stroke-width="120"
                                />
                            </g>
                            <defs>
                                <filter id="riseai-mesh-filter" x="-320.367" y="-527.671"
                                        width="1434.87" height="2239.34"
                                        filterUnits="userSpaceOnUse"
                                        color-interpolation-filters="sRGB">
                                    <feFlood flood-opacity="0" result="BackgroundImageFix"/>
                                    <feBlend mode="normal" in="SourceGraphic"
                                             in2="BackgroundImageFix" result="shape"/>
                                    <feGaussianBlur stdDeviation="100"
                                                    result="effect1_foregroundBlur"/>
                                </filter>
                                <radialGradient id="riseai-mesh-gradient" cx="0" cy="0" r="1"
                                    gradientTransform="matrix(8759.31 -56.0429 31987.8 8458.5 -5124.19 552.392)"
                                    gradientUnits="userSpaceOnUse">
                                    <stop stop-color="#A855F7"/>
                                    <stop offset="0.406208" stop-color="#6B63F1"/>
                                    <stop offset="1" stop-color="#EC4899"/>
                                </radialGradient>
                            </defs>
                        </svg>
                    </div>
                </div>
                <div class="rise-ai-mesh-overlay"></div>

                <!-- Logo + features -->
                <div class="rise-ai-left-content">
                    <div class="rise-ai-left-logo">
                        <img src="<?php echo esc_url($logo_url); ?>" alt="RISE AI">
                    </div>

                    <div class="rise-ai-showcase-wrap">
                        <div class="rise-ai-showcase">

                            <!-- ── Features ── -->
                            <div class="rise-ai-slide active" id="rise-ai-features">

                                <div class="fsc-row justify-end ml-32">
                                    <div class="rise-ai-glass fsc-chip rise-ai-anim from-right delay-100">
                                        <div class="fsc-icon-wrap fsc-icon-blue">
                                            <svg viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M0 7.00325C0 3.13546 3.13546 0 7.00325 0C10.871 0 14.0065 3.13546 14.0065 7.00325C14.0065 10.871 10.871 14.0065 7.00325 14.0065C6.07299 14.0065 5.18345 13.8247 4.36947 13.4942C4.29595 13.4643 4.25351 13.4471 4.22216 13.4354C4.18331 13.4357 4.14808 13.4415 4.08083 13.4527L1.58915 13.868C1.45655 13.8902 1.33069 13.9112 1.22139 13.9194C1.10221 13.9284 0.912606 13.9316 0.712231 13.8456C0.464521 13.7394 0.267129 13.542 0.160885 13.2943C0.0749411 13.0939 0.0780733 12.9043 0.0870695 12.7851C0.09532 12.6758 0.116337 12.5499 0.135121 12.4375L0.553757 9.92567C0.574709 9.794C0.573708 9.79125 0.571132 9.78433C0.512327 9.63702C0.181749 8.82304 0 7.9335 0 7.00325ZM7.00325 1.40065C3.90902 1.40065 1.40065 3.90902 1.40065 7.00325C1.40065 7.74977 1.54628 8.46055 1.81004 9.10999C1.94255 9.48699C1.97646 9.79316C1.93535 10.1559L1.55231 12.4542L3.85056 12.0711C3.97446 12.0503 4.09455 12.03 4.21334 12.03C4.5195 12.0639C4.86503 12.1836C5.54595 12.4602 6.25672 12.6058 7.00325 12.6058C10.0975 12.6058 12.6058 10.0975 12.6058 7.00325C12.6058 3.90902 10.0975 1.40065 7.00325 1.40065Z" fill="currentColor"/></svg>
                                        </div>
                                        <span class="fsc-chip-text">24/7 AI replies across chat, social, and web</span>
                                    </div>
                                </div>

                                <div class="fsc-row justify-start ml-neg60">
                                    <div class="rise-ai-glass fsc-chip rise-ai-anim from-left delay-200">
                                        <div class="fsc-icon-wrap fsc-icon-green">
                                            <svg width="14" height="14" viewBox="0 0 19 19" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M6.55488 0.961921C8.05989 -0.32064 10.2734 -0.32064 11.7785 0.96192L11.2435 1.58972L11.7785 0.961921C12.1564 1.28404 12.6264 1.47871 13.1215 1.51822C15.0926 1.67552 16.6578 3.24074 16.8151 5.21185C16.8546 5.70691 17.0493 6.17688 17.3714 6.55488C18.654 8.05989 18.654 10.2734 17.3714 11.7785C17.0493 12.1564 16.8546 12.6264 16.8151 13.1215C16.6578 15.0926 15.0926 16.6578 13.1215 16.8151C12.6264 16.8546 12.1564 17.0493 11.7785 17.3714C10.2734 18.654 8.05989 18.654 6.55488 17.3714C6.17688 17.0493 5.70691 16.8546 5.21185 16.8151C3.24074 16.6578 1.67552 15.0926 1.51822 13.1215C1.47871 12.6264 1.28404 12.1564 0.961921 11.7785C-0.32064 10.2734 -0.32064 8.05989 0.961921 6.55488C1.28404 6.17688 1.47871 5.70691 1.51822 5.21185C1.67552 3.24074 3.24074 1.67552 5.21185 1.51822C5.70691 1.47871 6.17688 1.28404 6.55488 0.961921ZM12.6726 6.49408C12.998 6.81951 12.998 7.34715 12.6726 7.67259L8.92259 11.4226C8.59715 11.748 8.06951 11.748 7.74408 11.4226L6.07741 9.75592C5.75197 9.43049 5.75197 8.90285 6.07741 8.57741C6.40285 8.25197 6.93049 8.25197 7.25592 8.57741L8.33333 9.65482L11.4941 6.49408C11.8195 6.16864 12.34 6.16864 12.6726 6.49408Z" fill="#12B347"/></svg>
                                        </div>
                                        <span class="fsc-chip-text">Converts conversations into bookings and orders</span>
                                    </div>
                                </div>

                                <div class="fsc-row justify-start">
                                    <div class="rise-ai-glass fsc-chip-col rise-ai-anim from-left delay-300">
                                        <span class="fsc-chip-title">Turn conversations into bookings &amp; sales</span>
                                        <span class="fsc-chip-desc">RISE AI replies instantly, qualifies leads, and converts customer chats into real revenue, automatically.</span>
                                    </div>
                                </div>

                                <div class="fsc-row justify-end ml-72">
                                    <div class="rise-ai-glass fsc-chip rise-ai-anim from-right delay-400">
                                        <div class="fsc-icon-wrap fsc-icon-yellow">
                                            <svg width="14" height="16" viewBox="0 0 16 19" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M9 1L1.5 10.5H7.5L6.5 18L14.5 8H8.5L9 1Z" fill="#FB6E0A" stroke="#FB6E0A" stroke-width="1.5" stroke-linejoin="round"/></svg>
                                        </div>
                                        <span class="fsc-chip-text">Reduces staff workload with smart automation</span>
                                    </div>
                                </div>

                                <div class="fsc-row justify-end ml-neg56">
                                    <div class="rise-ai-glass fsc-chip rise-ai-anim from-right delay-500">
                                        <div class="fsc-icon-wrap fsc-icon-red">
                                            <svg width="14" height="12" viewBox="0 0 19 16" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M7.08337 1.66667C5.47254 1.66667 4.1667 2.9725 4.1667 4.58333C4.1667 6.19416 5.47254 7.5 7.08337 7.5C8.6942 7.5 10 6.19416 10 4.58333C10 2.9725 8.6942 1.66667 7.08337 1.66667ZM2.50004 4.58333C2.50004 2.05203 4.55206 0 7.08337 0C9.61467 0 11.6667 2.05203 11.6667 4.58333C11.6667 7.11464 9.61467 9.16667 7.08337 9.16667C4.55206 9.16667 2.50004 7.11464 2.50004 4.58333ZM11.7538 0.852273C11.9586 0.440124 12.4587 0.272051 12.8709 0.476871C14.378 1.22585 15.4167 2.78253 15.4167 4.58333C15.4167 6.38413 14.378 7.94081 12.8709 8.6898C12.4587 8.89462 11.9586 8.72654 11.7538 8.31439C11.549 7.90225 11.717 7.40209 12.1292 7.19727C13.0916 6.719 13.75 5.7273 13.75 4.58333C13.75 3.43937 13.0916 2.44766 12.1292 1.9694C11.717 1.76457 11.549 1.26442 11.7538 0.852273ZM7.08337 12.5C4.96773 12.5 2.98964 13.6044 1.48864 15.5148C1.2043 15.8767 0.680423 15.9396 0.318526 15.6553C-0.0433705 15.3709 -0.106243 14.8471 0.178097 14.4852C1.92125 12.2665 4.34764 10.8333 7.08337 10.8333C9.8191 10.8333 12.2455 12.2665 13.9886 14.4852C14.273 14.8471 14.2101 15.3709 13.8482 15.6553C13.4863 15.9396 12.9624 15.8767 12.6781 15.5148C11.1771 13.6044 9.19901 12.5 7.08337 12.5Z" fill="#DE2424"/></svg>
                                        </div>
                                        <span class="fsc-chip-text">Seamlessly hands off to human agents when needed</span>
                                    </div>
                                </div>

                            </div><!-- /features -->

                        </div><!-- /.rise-ai-showcase -->
                    </div><!-- /.rise-ai-showcase-wrap -->
                </div><!-- /.rise-ai-left-content -->
            </div><!-- /.rise-ai-left-panel -->

            <!-- ═══════════════════════════════════════════
                 RIGHT PANEL
            ═══════════════════════════════════════════ -->
            <div class="rise-ai-right-panel">
                <div class="rise-ai-right-inner">

                    <?php if ($error): ?>
                        <div class="rise-ai-alert rise-ai-alert-error"><?php echo esc_html($error); ?></div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="rise-ai-alert rise-ai-alert-success"><?php echo esc_html($success); ?></div>
                    <?php endif; ?>

                    <?php
                    // Pairing is the default way to connect, as in the Wix app;
                    // email sign-in is the fallback (?step=login).
                    if ($pair_code || $step === 'pair') {
                        $view = 'pair';
                    } elseif ($connected_workspace) {
                        $view = 'connected';
                    } elseif (in_array($step, ['login', 'otp', 'workspace'], true)) {
                        $view = $step;
                    } else {
                        $view = 'pair';
                    }
                    ?>

                    <?php if ($view === 'pair'): ?>
                        <!-- ── Pairing view (no Rise password needed) ── -->
                        <div class="mb-8">
                            <h1 class="rise-ai-heading">Connect this site</h1>
                            <p class="rise-ai-subheading">
                                Enter the pairing code shown in RISE AI. This connects
                                <strong><?php echo esc_html(home_url()); ?></strong>
                                to your workspace without a second RISE AI login.
                            </p>
                        </div>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="rise_ai_chat_pair">
                            <?php wp_nonce_field('rise_ai_chat_pair'); ?>
                            <div class="rise-ai-form-group">
                                <label for="pairing_code">Pairing code</label>
                                <input class="rise-ai-input" type="text" name="pairing_code" id="pairing_code"
                                       required value="<?php echo esc_attr($pair_code); ?>"
                                       placeholder="ABCDE-FGHJK" autocomplete="one-time-code"
                                       maxlength="32"
                                       style="text-transform:uppercase;letter-spacing:0.08em;">
                            </div>
                            <?php if ($pair_code): ?>
                                <?php // A code in the link could come from anyone (WP-05): ask before connecting. ?>
                                <p class="rise-ai-subheading" style="margin-bottom:12px;">
                                    This code was filled in from a link. Only connect if you
                                    created it yourself in your own RISE AI workspace: this
                                    site's chats and store data will go to that workspace.
                                </p>
                                <label style="display:flex;gap:8px;align-items:flex-start;margin-bottom:16px;">
                                    <input type="checkbox" name="confirm_link_code" value="1" required>
                                    <span>I created this pairing code in my RISE AI account.</span>
                                </label>
                            <?php endif; ?>
                            <button type="submit" class="rise-ai-btn rise-ai-btn-primary">Connect site</button>
                        </form>
                        <p class="rise-ai-signup-hint" style="margin-top:20px;">
                            Don&rsquo;t have a code? In RISE AI, open
                            <a href="<?php echo esc_url(RISE_AI_APP_URL . '/integrations'); ?>" target="_blank" rel="noopener noreferrer">Integrations</a>
                            and click Connect on the WordPress card.
                        </p>
                        <p class="rise-ai-signup-hint" style="margin-top:12px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=rise-ai-chat&step=login')); ?>">Sign in with email instead</a>
                        </p>

                    <?php elseif ($view === 'connected'): ?>
                        <!-- ── Connected view ── -->
                        <div class="mb-8">
                            <h1 class="rise-ai-heading">RISE AI Connected</h1>
                            <p class="rise-ai-subheading">
                                Your WordPress site is connected and the chat widget is active.
                                <?php if ($is_woocommerce): ?>
                                    This connection includes WooCommerce chat. Store data is managed from RISE AI.
                                <?php else: ?>
                                    This connection is chat only.
                                <?php endif; ?>
                            </p>
                        </div>
                        <?php if (get_option('riseai_site_mismatch')): ?>
                            <div class="rise-ai-alert rise-ai-alert-error">
                                <?php
                                printf(
                                    /* translators: %s: this site's current address */
                                    esc_html__('This site\'s address (%s) does not match the address it was connected to RISE AI with. If this is a copy of your site, such as a staging site, choose Disconnect: it removes the connection here only. If you moved your site, choose Disconnect, remove the old address in RISE AI Integrations, then connect again.', 'riseassist'),
                                    esc_html(home_url())
                                );
                                ?>
                            </div>
                        <?php endif; ?>
                        <div class="rise-ai-workspace-badge">
                            <div class="rise-ai-workspace-badge-dot"></div>
                            <span class="rise-ai-workspace-badge-name"><?php echo esc_html($connected_workspace['business_name']); ?></span>
                        </div>
                        <p class="rise-ai-subheading" style="margin-top:12px;font-size:13px;">
                            Site: <?php echo esc_html(home_url()); ?>
                        </p>
                        <hr class="rise-ai-section-divider">
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="rise_ai_chat_disconnect">
                            <?php wp_nonce_field('rise_ai_chat_disconnect'); ?>
                            <button type="submit" class="rise-ai-btn rise-ai-btn-outline">Disconnect</button>
                        </form>
                        <?php if ($site_token): ?>
                            <p class="rise-ai-signup-hint" style="margin-top:12px;">
                                Switching workspaces? Enter the pairing code from the
                                new workspace instead: <a href="<?php echo esc_url(admin_url('admin.php?page=rise-ai-chat&step=pair')); ?>">pair this site again</a>.
                            </p>
                        <?php endif; ?>

                    <?php elseif ($view === 'otp'): ?>
                        <!-- ── Two-Factor view ── -->
                        <?php $verification_token = $this->recall_verification_token(); ?>
                        <div class="mb-8">
                            <h1 class="rise-ai-heading">Two-Factor Authentication</h1>
                            <p class="rise-ai-subheading">Enter the verification code sent to your email.</p>
                        </div>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="rise_ai_chat_confirm_otp">
                            <input type="hidden" name="verification_token" value="<?php echo esc_attr($verification_token); ?>">
                            <?php wp_nonce_field('rise_ai_chat_confirm_otp'); ?>
                            <div class="rise-ai-form-group">
                                <label for="code">Verification Code</label>
                                <input class="rise-ai-input" type="text" name="code" id="code"
                                       required placeholder="Enter 6-digit code"
                                       maxlength="6" autocomplete="one-time-code">
                            </div>
                            <button type="submit" class="rise-ai-btn rise-ai-btn-primary">Verify</button>
                        </form>

                    <?php elseif ($view === 'workspace'): ?>
                        <!-- ── Workspace selection view ── -->
                        <div class="mb-8">
                            <h1 class="rise-ai-heading">Select Workspace</h1>
                            <p class="rise-ai-subheading">Choose which workspace to connect to your WordPress site.</p>
                        </div>
                        <?php if (isset($user_data['workspaces']) && count($user_data['workspaces']) > 0): ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="rise-ai-workspace-form">
                                <input type="hidden" name="action" value="rise_ai_chat_select_workspace">
                                <?php wp_nonce_field('rise_ai_chat_select_workspace'); ?>
                                <input type="hidden" name="workspace_id" id="rise-ai-selected-workspace" value="">
                                
                                <div class="rise-ai-workspace-list">
                                     <?php foreach ($user_data['workspaces'] as $ws): 
                                        $ws_id = (string) $ws['id'];
                                        $ws_name = (string) ($ws['business_name'] ?? 'Unnamed');
                                    ?>
                                        <button type="button" class="rise-ai-workspace-card" data-workspace-id="<?php echo esc_attr($ws_id); ?>" data-workspace-name="<?php echo esc_attr($ws_name); ?>">
                                            <span class="rise-ai-workspace-name"><?php echo esc_html($ws_name); ?></span>
                                            <div class="rise-ai-workspace-radio">
                                                <svg class="rise-ai-radio-check" width="11" height="11" viewBox="0 0 12 12" fill="none">
                                                    <polyline points="2,6 5,9 10,3" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                                </svg>
                                            </div>
                                        </button>
                                    <?php endforeach; ?>
                                </div>

                                <div id="rise-ai-selected-warning" class="rise-ai-warn-banner rise-ai-warn-banner-yellow" style="display: none; margin-top: 16px;">
                                    This site will connect to <strong id="rise-ai-selected-name"></strong>.
                                    A site can belong to only one Rise AI workspace. If it is already
                                    connected to a different workspace, disconnect it there first.
                                </div>

                                <button type="submit" id="rise-ai-confirm-btn" class="rise-ai-btn rise-ai-btn-primary rise-ai-workspace-confirm">
                                    Confirm and Connect
                                </button>
                            </form>
                        <?php elseif ($user_data === null): ?>
                            <p style="font-size:14px;color:#6b7280;margin:0;">
                                We could not load your workspaces.
                                <a href="<?php echo esc_url(admin_url('admin.php?page=rise-ai-chat&step=workspace')); ?>">Try again</a>.
                            </p>
                        <?php else: ?>
                            <p style="font-size:14px;color:#6b7280;margin:0;">No workspaces found. Please create a workspace in RISE AI first.</p>
                        <?php endif; ?>

                    <?php else: ?>
                        <!-- ── Login view ── -->
                        <div style="margin-bottom:32px;">
                            <h1 class="rise-ai-heading">Login to your account</h1>
                            <p class="rise-ai-subheading">Enter the following details</p>
                        </div>

                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="rise_ai_chat_login">
                            <?php wp_nonce_field('rise_ai_chat_login'); ?>

                            <div class="rise-ai-form-group">
                                <label for="email">Email Address</label>
                                <input class="rise-ai-input" type="email" name="email" id="email"
                                       required placeholder="Enter email address" autocomplete="email">
                            </div>

                            <div class="rise-ai-form-group">
                                <label for="password">Password</label>
                                <div class="rise-ai-pw-wrap">
                                    <input class="rise-ai-input" type="password" name="password" id="rise-ai-password"
                                           required placeholder="Enter password" autocomplete="current-password">
                                    <button type="button" class="rise-ai-pw-toggle" id="rise-ai-pw-toggle"
                                            aria-label="Toggle password visibility">
                                        <!-- eye icon (visible = show plain text) -->
                                        <svg id="rise-ai-eye-show" xmlns="http://www.w3.org/2000/svg" width="18" height="18"
                                             viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                             stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                            <circle cx="12" cy="12" r="3"/>
                                        </svg>
                                        <!-- eye-off icon -->
                                        <svg id="rise-ai-eye-hide" xmlns="http://www.w3.org/2000/svg" width="18" height="18"
                                             viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                             stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                             style="display:none;">
                                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>
                                            <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>
                                            <line x1="1" y1="1" x2="23" y2="23"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <div class="rise-ai-forgot">
                                <a href="<?php echo esc_url(RISE_AI_APP_URL . '/auth/forgot-password'); ?>"
                                   target="_blank" rel="noopener noreferrer">Forgot Password</a>
                            </div>

                            <button type="submit" class="rise-ai-btn rise-ai-btn-primary">Sign In</button>
                        </form>

                        <div class="rise-ai-signup-hint">
                            Don&rsquo;t have an account?
                            <a href="<?php echo esc_url(RISE_AI_APP_URL . '/auth/register'); ?>"
                               target="_blank" rel="noopener noreferrer">Sign Up</a>
                        </div>

                        <p class="rise-ai-signup-hint" style="margin-top:12px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=rise-ai-chat&step=pair')); ?>">Use a pairing code instead</a>
                        </p>

                    <?php endif; ?>

                </div><!-- /.rise-ai-right-inner -->
            </div><!-- /.rise-ai-right-panel -->

        </div><!-- /.rise-ai-page -->
        </div><!-- /.wrap -->
        <?php
    }

    /**
     * Exchange a one-time code from Rise AI for a site token. This is the
     * primary connection path; the legacy Rise email/password flow remains as
     * a fallback for sites that have not moved to pairing codes yet.
     */
    public function handle_pair() {
        check_admin_referer('rise_ai_chat_pair');

        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        $code = isset($_POST['pairing_code'])
            ? sanitize_text_field(wp_unslash($_POST['pairing_code']))
            : '';

        if (!$code) {
            wp_safe_redirect($this->with_notice('error',
                'Enter the pairing code shown in RISE AI',
                admin_url('admin.php?page=rise-ai-chat&step=pair')
            ));
            exit;
        }

        $woocommerce_active = class_exists('WooCommerce');
        $result = $this->api_client->pair_site(
            $code,
            home_url(),
            defined('RISE_AI_VERSION') ? RISE_AI_VERSION : '1.0.0',
            $woocommerce_active,
            defined('WC_VERSION') ? WC_VERSION : null
        );

        if (isset($result['error']) || empty($result['site_token'])) {
            $message = $this->api_error_message($result, 'That pairing code could not be used');
            wp_safe_redirect($this->with_notice('error',
                $message,
                admin_url('admin.php?page=rise-ai-chat&step=pair')
            ));
            exit;
        }

        update_option('riseai_workspace_id', sanitize_text_field($result['workspace_id'] ?? ''));
        update_option('riseai_workspace_name', sanitize_text_field($result['workspace_name'] ?? ''));
        update_option('riseai_site_token', sanitize_text_field($result['site_token']));
        update_option('riseai_site_id', sanitize_text_field($result['site_id'] ?? ''));
        update_option('riseai_site_url', esc_url_raw($result['site_url'] ?? home_url()));
        update_option(
            'riseai_integration_type',
            sanitize_key($result['integration_type'] ?? 'wordpress')
        );
        update_option('riseai_last_heartbeat', time());
        delete_option('riseai_site_mismatch');
        // A paired site works off its scoped site token. Drop any account-wide
        // session left over from the legacy email/password login (WP-04).
        $this->api_client->clear_tokens();

        $connected_name = sanitize_text_field($result['workspace_name'] ?? '');
        wp_safe_redirect($this->with_notice('success',
            $connected_name
                ? sprintf('Site connected to the "%s" workspace.', $connected_name)
                : 'Site connected successfully!',
            admin_url('admin.php?page=rise-ai-chat')
        ));
        exit;
    }

    private function api_error_message($result, $fallback) {
        if (!is_array($result)) {
            return $fallback;
        }

        if (!empty($result['message'])) {
            if (is_array($result['message'])) {
                return implode(' ', array_map('sanitize_text_field', $result['message']));
            }
            return sanitize_text_field($result['message']);
        }

        if (!empty($result['error'])) {
            return sanitize_text_field($result['error']);
        }

        return $fallback;
    }

    public function handle_login() {
        check_admin_referer('rise_ai_chat_login');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        // Passwords are sent to Rise AI as typed; sanitizing would alter them.
        $password = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        
        if (!$email || !$password) {
            wp_safe_redirect($this->with_notice('error', 'Email and password required', admin_url('admin.php?page=rise-ai-chat&step=login')));
            exit;
        }
        
        $result = $this->api_client->login($email, $password);
        
        if (isset($result['requiresTwoFactorVerification']) && $result['requiresTwoFactorVerification']) {
            $token = $result['verificationToken'];
            $this->remember_verification_token($token);
            wp_safe_redirect(add_query_arg('step', 'otp', admin_url('admin.php?page=rise-ai-chat&step=login')));
            exit;
        }
        
        if (isset($result['error'])) {
            wp_safe_redirect($this->with_notice('error',
                $this->api_error_message($result, 'Login failed'),
                admin_url('admin.php?page=rise-ai-chat&step=login')
            ));
            exit;
        }
        
        if (isset($result['token'])) {
            $this->api_client->set_tokens(
                $result['token'],
                $result['refreshToken'] ?? '',
                $result['tokenExpires'] ?? 3600
            );
            wp_safe_redirect(add_query_arg('step', 'workspace', admin_url('admin.php?page=rise-ai-chat&step=login')));
            exit;
        }
        
        wp_safe_redirect($this->with_notice('error', 'Login failed', admin_url('admin.php?page=rise-ai-chat&step=login')));
        exit;
    }

    public function handle_confirm_otp() {
        check_admin_referer('rise_ai_chat_confirm_otp');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        
        $verification_token = isset($_POST['verification_token']) ? sanitize_text_field(wp_unslash($_POST['verification_token'])) : '';
        $code = isset($_POST['code']) ? sanitize_text_field(wp_unslash($_POST['code'])) : '';
        
        if (!$verification_token || !$code) {
            wp_safe_redirect($this->with_notice('error', 'Verification token and code required', admin_url('admin.php?page=rise-ai-chat&step=login')));
            exit;
        }
        
        $result = $this->api_client->confirm_otp($verification_token, $code);
        if (!isset($result['error'])) {
            delete_transient('riseai_otp_' . get_current_user_id());
        }
        
        if (isset($result['error'])) {
            $this->remember_verification_token($verification_token);
            wp_safe_redirect($this->with_notice(
                'error',
                $this->api_error_message($result, 'Verification failed'),
                add_query_arg('step', 'otp', admin_url('admin.php?page=rise-ai-chat&step=login'))
            ));
            exit;
        }
        
        if (isset($result['token'])) {
            $this->api_client->set_tokens(
                $result['token'],
                $result['refreshToken'] ?? '',
                $result['tokenExpires'] ?? 3600
            );
            wp_safe_redirect(add_query_arg('step', 'workspace', admin_url('admin.php?page=rise-ai-chat&step=login')));
            exit;
        }
        
        wp_safe_redirect($this->with_notice('error', 'Verification failed', admin_url('admin.php?page=rise-ai-chat&step=login')));
        exit;
    }

    public function handle_select_workspace() {
        check_admin_referer('rise_ai_chat_select_workspace');

        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        $workspace_id = isset($_POST['workspace_id']) ? sanitize_text_field(wp_unslash($_POST['workspace_id'])) : '';

        if (!$workspace_id) {
            wp_safe_redirect($this->with_notice('error',
                'Please select a workspace',
                admin_url('admin.php?page=rise-ai-chat&step=workspace')
            ));
            exit;
        }

        $site_url = home_url();
        $result = $this->api_client->integrate($workspace_id, $site_url);

        $error_message = '';
        if (!empty($result['error'])) {
            $error_message = $this->api_error_message($result, '');
        } elseif (isset($result['message']) && empty($result['data'])) {
            $error_message = $this->api_error_message($result, '');
        }

        if ($error_message) {
            // Stay on the workspace step so the admin can pick another
            // workspace or fix the site connection.
            wp_safe_redirect($this->with_notice('error',
                $error_message,
                admin_url('admin.php?page=rise-ai-chat&step=workspace')
            ));
            exit;
        }

        // This is the legacy JWT connection, not a site-token pairing. Drop a
        // stale pairing token so the plugin does not heartbeat an old row.
        delete_option('riseai_site_token');
        delete_option('riseai_site_id');
        delete_option('riseai_site_url');
        delete_option('riseai_last_heartbeat');
        delete_option('riseai_last_status_check');
        delete_option('riseai_site_mismatch');

        update_option('riseai_workspace_id', $workspace_id);
        update_option(
            'riseai_workspace_name',
            sanitize_text_field($result['data']['workspace_name'] ?? '')
        );
        update_option('riseai_site_url', esc_url_raw($result['data']['site_url'] ?? $site_url));
        update_option('riseai_integration_type', 'wordpress');

        wp_safe_redirect($this->with_notice('success', 'Connected successfully!', admin_url('admin.php?page=rise-ai-chat')));
        exit;
    }

    public function handle_disconnect() {
        check_admin_referer('rise_ai_chat_disconnect');

        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        $workspace_id = get_option('riseai_workspace_id');
        $site_id = get_option('riseai_site_id');
        $site_token = get_option('riseai_site_token');
        $notice = '';

        if (get_option('riseai_site_mismatch')) {
            // This copy's address does not match the connected site, so it may
            // be a clone. Disconnecting on the server would cut off the
            // original site; forget the connection on this copy only.
            $notice = 'Removed the connection from this site. If you moved your site, disconnect the old address in Rise AI Integrations before connecting again.';
        } elseif ($site_id && $site_token) {
            $result = $this->api_client->disconnect_site($site_id);
            $status = (int) ($result['_http_status'] ?? 0);

            // A missing/inactive row means the server already has no active
            // pairing. A rejected token is different: the row may still be
            // connected with a newer token, so point the admin at Integrations.
            $already_gone = $status === 404;
            $token_rejected = in_array($status, [401, 403], true);
            if (!$already_gone && !$token_rejected && !empty($result['error'])) {
                wp_safe_redirect($this->with_notice('error',
                    $this->api_error_message(
                        $result,
                        'Rise AI could not confirm the disconnect. Check your connection and try again.'
                    ),
                    admin_url('admin.php?page=rise-ai-chat')
                ));
                exit;
            }

            if ($already_gone) {
                $notice = 'This site was already disconnected in Rise AI.';
            } elseif ($token_rejected) {
                $notice = 'Signed out on this site. If WordPress still appears connected in Rise AI, disconnect it from Integrations.';
            }
        } elseif ($workspace_id) {
            if (!$this->api_client->is_token_valid()) {
                $refresh_result = $this->api_client->refresh_token();
                if (isset($refresh_result['token'])) {
                    $this->api_client->set_tokens(
                        $refresh_result['token'],
                        $refresh_result['refreshToken'] ?? '',
                        $refresh_result['tokenExpires'] ?? 3600
                    );
                }
            }

            if ($this->api_client->is_token_valid()) {
                $result = $this->api_client->disconnect($workspace_id);
                $status = (int) ($result['_http_status'] ?? 0);
                $removed = in_array($status, [401, 403, 404], true);
                if (!$removed && !empty($result['error'])) {
                    wp_safe_redirect($this->with_notice('error',
                        $this->api_error_message(
                            $result,
                            'Rise AI could not confirm the disconnect. Check your connection and try again.'
                        ),
                        admin_url('admin.php?page=rise-ai-chat')
                    ));
                    exit;
                }

                if ($removed) {
                    $notice = 'Signed out on this site. If WordPress still appears connected in Rise AI, disconnect it from Integrations.';
                }
            } else {
                // Without a valid session the server row cannot be removed
                // from here. Clear the local state, but tell the admin where
                // to finish the job.
                $notice = 'Signed out on this site. Your Rise AI session expired, so if WordPress still appears connected in Rise AI, disconnect it from Integrations.';
            }
        }

        $this->clear_local_connection();
        $this->api_client->clear_tokens();
        // The store's WooCommerce keys for RISE AI go with the connection.
        if (function_exists('rise_ai_revoke_woocommerce_keys')) {
            rise_ai_revoke_woocommerce_keys();
        }

        wp_safe_redirect($this->with_notice('success',
            $notice ?: 'Disconnected successfully!',
            admin_url('admin.php?page=rise-ai-chat')
        ));
        exit;
    }
}
