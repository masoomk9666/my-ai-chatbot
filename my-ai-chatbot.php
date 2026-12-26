<?php
/**
 * Plugin Name: My AI Chatbot
 * Description: Advanced AI chatbot with Gemini API, RAG knowledge base, website content indexing, persistent chat history, source links, and Markdown rendering.
 * Version: 1.2.1
 * Author: Your Name
 * License: GPL-2.0-or-later
 * Text Domain: my-ai-chatbot
 */

if (!defined('ABSPATH')) exit;

// Best-effort: raise limits for slow API calls (ignored if host blocks ini_set).
@ini_set('max_execution_time', '300');
@ini_set('memory_limit', '256M');

define('MY_AI_CHATBOT_VERSION', '1.2.1');
define('MY_AI_CHATBOT_FILE', __FILE__);
define('MY_AI_CHATBOT_PATH', plugin_dir_path(__FILE__));
define('MY_AI_CHATBOT_URL', plugin_dir_url(__FILE__));

require_once MY_AI_CHATBOT_PATH . 'includes/class-knowledge-store.php';
require_once MY_AI_CHATBOT_PATH . 'includes/class-gemini-client.php';
require_once MY_AI_CHATBOT_PATH . 'includes/class-rag-engine.php';
require_once MY_AI_CHATBOT_PATH . 'includes/class-site-indexer.php';

if (is_admin()) {
    require_once MY_AI_CHATBOT_PATH . 'admin/settings-page.php';
    require_once MY_AI_CHATBOT_PATH . 'admin/knowledge-base.php';
}

register_activation_hook(__FILE__, 'my_ai_chatbot_activate');
function my_ai_chatbot_activate() {
    My_AI_Knowledge_Store::create_table();
    update_option('my_ai_chatbot_version', MY_AI_CHATBOT_VERSION);
}

add_action('admin_init', 'my_ai_chatbot_maybe_upgrade');
function my_ai_chatbot_maybe_upgrade() {
    if (get_option('my_ai_chatbot_version') !== MY_AI_CHATBOT_VERSION) {
        My_AI_Knowledge_Store::create_table();
        update_option('my_ai_chatbot_version', MY_AI_CHATBOT_VERSION);
    }
}

// Throttle WordPress Heartbeat to reduce admin-ajax.php load.
add_filter('heartbeat_settings', function ($settings) {
    $settings['interval'] = 60;
    return $settings;
});

// Site indexer hooks (auto index on save/delete)
$my_ai_site_indexer = new My_AI_Site_Indexer();
$my_ai_site_indexer->register_hooks();

// Admin menu
add_action('admin_menu', 'my_ai_chatbot_admin_menu');
function my_ai_chatbot_admin_menu() {
    add_menu_page('AI Chatbot', 'AI Chatbot', 'manage_options', 'my-ai-chatbot', 'my_ai_chatbot_settings_page', 'dashicons-format-chat', 30);
    add_submenu_page('my-ai-chatbot', 'Settings', 'Settings', 'manage_options', 'my-ai-chatbot', 'my_ai_chatbot_settings_page');
    add_submenu_page('my-ai-chatbot', 'Knowledge Base', 'Knowledge Base', 'manage_options', 'my-ai-chatbot-kb', 'my_ai_chatbot_kb_page');
}

// Register settings
add_action('admin_init', 'my_ai_chatbot_register_settings');
function my_ai_chatbot_register_settings() {
    register_setting('my_ai_chatbot_settings', 'my_ai_gemini_api_key', ['sanitize_callback' => 'sanitize_text_field', 'default' => '']);
    register_setting('my_ai_chatbot_settings', 'my_ai_gemini_model', ['sanitize_callback' => 'sanitize_text_field', 'default' => 'gemini-3.5-flash-lite']);
    register_setting('my_ai_chatbot_settings', 'my_ai_widget_position', ['sanitize_callback' => 'my_ai_sanitize_position', 'default' => 'right']);
    register_setting('my_ai_chatbot_settings', 'my_ai_widget_color', ['sanitize_callback' => 'my_ai_sanitize_color', 'default' => '#4f46e5']);
    register_setting('my_ai_chatbot_settings', 'my_ai_enable_web_search', ['sanitize_callback' => 'my_ai_sanitize_checkbox', 'default' => '0']);
    register_setting('my_ai_chatbot_settings', 'my_ai_rag_threshold', ['sanitize_callback' => 'my_ai_sanitize_threshold', 'default' => '0.3']);
    register_setting('my_ai_chatbot_settings', 'my_ai_index_post_types', ['sanitize_callback' => 'my_ai_sanitize_post_types', 'default' => 'post,page']);
    register_setting('my_ai_chatbot_settings', 'my_ai_bot_name', ['sanitize_callback' => 'sanitize_text_field', 'default' => 'AI Assistant']);
    register_setting('my_ai_chatbot_settings', 'my_ai_welcome_message', ['sanitize_callback' => 'sanitize_textarea_field', 'default' => 'Hi! How can I help you today?']);
    register_setting('my_ai_chatbot_settings', 'my_ai_suggestions', ['sanitize_callback' => 'sanitize_textarea_field', 'default' => '']);
}

function my_ai_sanitize_position($v) { return in_array($v, ['left', 'right'], true) ? $v : 'right'; }
function my_ai_sanitize_color($v) { $c = sanitize_hex_color($v); return $c ? $c : '#4f46e5'; }
function my_ai_sanitize_checkbox($v) { return $v ? '1' : '0'; }
function my_ai_sanitize_threshold($v) { $v = floatval($v); if ($v < 0) $v = 0; if ($v > 1) $v = 1; return (string) $v; }
function my_ai_sanitize_post_types($v) {
    $types = array_filter(array_map('trim', explode(',', $v)), function ($t) { return post_type_exists($t); });
    return empty($types) ? 'post,page' : implode(',', $types);
}

// Frontend assets
add_action('wp_enqueue_scripts', 'my_ai_chatbot_enqueue_assets');
function my_ai_chatbot_enqueue_assets() {
    wp_enqueue_style('my-ai-chatbot-css', MY_AI_CHATBOT_URL . 'assets/css/chat-widget.css', [], MY_AI_CHATBOT_VERSION);
    wp_enqueue_script('my-ai-chatbot-js', MY_AI_CHATBOT_URL . 'assets/js/chat-widget.js', ['jquery'], MY_AI_CHATBOT_VERSION, true);

    $suggestions = array_filter(array_map('trim', explode("\n", get_option('my_ai_suggestions', ''))));
    wp_localize_script('my-ai-chatbot-js', 'MyAIChatbot', [
        'ajaxUrl'        => admin_url('admin-ajax.php'),
        'nonce'          => wp_create_nonce('my_ai_chat_nonce'),
        'color'          => get_option('my_ai_widget_color', '#4f46e5'),
        'welcomeMessage' => get_option('my_ai_welcome_message', 'Hi! How can I help you today?'),
        'suggestions'    => array_values($suggestions)
    ]);
}

// Admin assets
add_action('admin_enqueue_scripts', 'my_ai_chatbot_admin_assets');
function my_ai_chatbot_admin_assets($hook) {
    if (strpos($hook, 'my-ai-chatbot') === false) return;
    wp_enqueue_style('my-ai-admin-css', MY_AI_CHATBOT_URL . 'assets/css/admin-indexer.css', [], MY_AI_CHATBOT_VERSION);
    wp_enqueue_script('my-ai-admin-js', MY_AI_CHATBOT_URL . 'assets/js/admin-indexer.js', ['jquery'], MY_AI_CHATBOT_VERSION, true);
    wp_localize_script('my-ai-admin-js', 'MyAIAdmin', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('my_ai_admin_nonce')
    ]);
}

// Render widget
add_action('wp_footer', 'my_ai_chatbot_render_widget');
function my_ai_chatbot_render_widget() {
    include MY_AI_CHATBOT_PATH . 'templates/chat-widget.php';
}

// =========================================================
// AJAX: chat
// =========================================================
add_action('wp_ajax_my_ai_chat', 'my_ai_chat_handler');
add_action('wp_ajax_nopriv_my_ai_chat', 'my_ai_chat_handler');
function my_ai_chat_handler() {
    check_ajax_referer('my_ai_chat_nonce', 'nonce');
    $question = isset($_POST['question']) ? sanitize_text_field(wp_unslash($_POST['question'])) : '';
    if (empty($question)) wp_send_json_error(['message' => 'Question is empty.']);

    $history = [];
    if (isset($_POST['history'])) {
        $decoded = json_decode(wp_unslash($_POST['history']), true);
        if (is_array($decoded)) {
            foreach ($decoded as $msg) {
                if (!isset($msg['role'], $msg['text'])) continue;
                $history[] = [
                    'role' => $msg['role'] === 'user' ? 'user' : 'bot',
                    'text' => sanitize_text_field($msg['text'])
                ];
            }
            $history = array_slice($history, -6);
        }
    }

    $rag = new My_AI_RAG_Engine();
    $retrieval = $rag->retrieve($question);
    $context = $retrieval['context'];
    $sources = $retrieval['sources'];
    $has_context = !empty($context);

    $client = new My_AI_Gemini_Client();
    $answer = $client->generate_answer($question, $context, $has_context, $history);

    if (is_wp_error($answer)) {
        wp_send_json_error(['message' => $answer->get_error_message()]);
    }

    wp_send_json_success([
        'answer'  => $answer,
        'sources' => $sources
    ]);
}

// =========================================================
// AJAX: site indexing (progress based)
// =========================================================
add_action('wp_ajax_my_ai_index_start', 'my_ai_index_start_handler');
function my_ai_index_start_handler() {
    if (!check_ajax_referer('my_ai_admin_nonce', 'nonce', false)) wp_send_json_error(['message' => 'Invalid nonce.']);
    if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Permission denied.']);

    $indexer = new My_AI_Site_Indexer();
    $ids = $indexer->get_all_post_ids();
    wp_send_json_success(['total' => count($ids), 'post_ids' => $ids]);
}

add_action('wp_ajax_my_ai_index_batch', 'my_ai_index_batch_handler');
function my_ai_index_batch_handler() {
    if (!check_ajax_referer('my_ai_admin_nonce', 'nonce', false)) wp_send_json_error(['message' => 'Invalid nonce.']);
    if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Permission denied.']);

    $post_ids = isset($_POST['post_ids']) ? array_map('intval', (array) $_POST['post_ids']) : [];
    if (empty($post_ids)) wp_send_json_error(['message' => 'No post IDs provided.']);

    $indexer = new My_AI_Site_Indexer();
    $count = $indexer->index_post_ids($post_ids);
    wp_send_json_success(['processed' => $count]);
}

add_action('wp_ajax_my_ai_index_clear', 'my_ai_index_clear_handler');
function my_ai_index_clear_handler() {
    if (!check_ajax_referer('my_ai_admin_nonce', 'nonce', false)) wp_send_json_error(['message' => 'Invalid nonce.']);
    if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Permission denied.']);

    $indexer = new My_AI_Site_Indexer();
    $indexer->clear_site_index();
    wp_send_json_success(['message' => 'Site index cleared.']);
}