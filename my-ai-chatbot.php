<?php
/**
 * Plugin Name: My AI Chatbot
 * Description: Advanced AI chatbot with Gemini API, RAG knowledge base, and website content indexing.
 * Version: 1.1.0
 * Author: Your Name
 * License: GPL-2.0-or-later
 * Text Domain: my-ai-chatbot
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MY_AI_CHATBOT_VERSION', '1.1.0');
define('MY_AI_CHATBOT_FILE', __FILE__);
define('MY_AI_CHATBOT_PATH', plugin_dir_path(__FILE__));
define('MY_AI_CHATBOT_URL', plugin_dir_url(__FILE__));

// Load core includes
require_once MY_AI_CHATBOT_PATH . 'includes/class-knowledge-store.php';
require_once MY_AI_CHATBOT_PATH . 'includes/class-gemini-client.php';
require_once MY_AI_CHATBOT_PATH . 'includes/class-rag-engine.php';
require_once MY_AI_CHATBOT_PATH . 'includes/class-site-indexer.php';

// Load admin pages only in admin context
if (is_admin()) {
    require_once MY_AI_CHATBOT_PATH . 'admin/settings-page.php';
    require_once MY_AI_CHATBOT_PATH . 'admin/knowledge-base.php';
}

// Activation: create DB table
register_activation_hook(__FILE__, 'my_ai_chatbot_activate');
function my_ai_chatbot_activate() {
    My_AI_Knowledge_Store::create_table();
    update_option('my_ai_chatbot_version', MY_AI_CHATBOT_VERSION);
}

// Upgrade schema if needed
add_action('admin_init', 'my_ai_chatbot_maybe_upgrade');
function my_ai_chatbot_maybe_upgrade() {
    if (get_option('my_ai_chatbot_version') !== MY_AI_CHATBOT_VERSION) {
        My_AI_Knowledge_Store::create_table();
        update_option('my_ai_chatbot_version', MY_AI_CHATBOT_VERSION);
    }
}

// Register hooks for automatic site content indexing
$my_ai_site_indexer = new My_AI_Site_Indexer();
$my_ai_site_indexer->register_hooks();

// Admin menu
add_action('admin_menu', 'my_ai_chatbot_admin_menu');
function my_ai_chatbot_admin_menu() {
    add_menu_page(
        'AI Chatbot',
        'AI Chatbot',
        'manage_options',
        'my-ai-chatbot',
        'my_ai_chatbot_settings_page',
        'dashicons-format-chat',
        30
    );
    add_submenu_page(
        'my-ai-chatbot',
        'Settings',
        'Settings',
        'manage_options',
        'my-ai-chatbot',
        'my_ai_chatbot_settings_page'
    );
    add_submenu_page(
        'my-ai-chatbot',
        'Knowledge Base',
        'Knowledge Base',
        'manage_options',
        'my-ai-chatbot-kb',
        'my_ai_chatbot_kb_page'
    );
}

// Register settings
add_action('admin_init', 'my_ai_chatbot_register_settings');
function my_ai_chatbot_register_settings() {
    register_setting('my_ai_chatbot_settings', 'my_ai_gemini_api_key', [
        'sanitize_callback' => 'sanitize_text_field',
        'default' => ''
    ]);
    register_setting('my_ai_chatbot_settings', 'my_ai_gemini_model', [
        'sanitize_callback' => 'sanitize_text_field',
        'default' => 'gemini-3.5-flash-lite'
    ]);
    register_setting('my_ai_chatbot_settings', 'my_ai_widget_position', [
        'sanitize_callback' => 'my_ai_sanitize_position',
        'default' => 'right'
    ]);
    register_setting('my_ai_chatbot_settings', 'my_ai_widget_color', [
        'sanitize_callback' => 'my_ai_sanitize_color',
        'default' => '#4f46e5'
    ]);
    register_setting('my_ai_chatbot_settings', 'my_ai_enable_web_search', [
        'sanitize_callback' => 'my_ai_sanitize_checkbox',
        'default' => '0'
    ]);
    register_setting('my_ai_chatbot_settings', 'my_ai_rag_threshold', [
        'sanitize_callback' => 'my_ai_sanitize_threshold',
        'default' => '0.3'
    ]);
    register_setting('my_ai_chatbot_settings', 'my_ai_index_post_types', [
        'sanitize_callback' => 'my_ai_sanitize_post_types',
        'default' => 'post,page'
    ]);
}

function my_ai_sanitize_position($value) {
    return in_array($value, ['left', 'right'], true) ? $value : 'right';
}

function my_ai_sanitize_color($value) {
    $color = sanitize_hex_color($value);
    return $color ? $color : '#4f46e5';
}

function my_ai_sanitize_checkbox($value) {
    return $value ? '1' : '0';
}

function my_ai_sanitize_threshold($value) {
    $value = floatval($value);
    if ($value < 0) $value = 0;
    if ($value > 1) $value = 1;
    return (string) $value;
}

function my_ai_sanitize_post_types($value) {
    $types = array_map('trim', explode(',', $value));
    $types = array_filter($types, function ($t) {
        return post_type_exists($t);
    });
    if (empty($types)) {
        return 'post,page';
    }
    return implode(',', $types);
}

// Enqueue frontend assets
add_action('wp_enqueue_scripts', 'my_ai_chatbot_enqueue_assets');
function my_ai_chatbot_enqueue_assets() {
    wp_enqueue_style(
        'my-ai-chatbot-css',
        MY_AI_CHATBOT_URL . 'assets/css/chat-widget.css',
        [],
        MY_AI_CHATBOT_VERSION
    );
    wp_enqueue_script(
        'my-ai-chatbot-js',
        MY_AI_CHATBOT_URL . 'assets/js/chat-widget.js',
        ['jquery'],
        MY_AI_CHATBOT_VERSION,
        true
    );
    wp_localize_script('my-ai-chatbot-js', 'MyAIChatbot', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('my_ai_chat_nonce'),
        'color'   => get_option('my_ai_widget_color', '#4f46e5'),
    ]);
}

// Render widget in footer
add_action('wp_footer', 'my_ai_chatbot_render_widget');
function my_ai_chatbot_render_widget() {
    include MY_AI_CHATBOT_PATH . 'templates/chat-widget.php';
}

// AJAX handler
add_action('wp_ajax_my_ai_chat', 'my_ai_chat_handler');
add_action('wp_ajax_nopriv_my_ai_chat', 'my_ai_chat_handler');
function my_ai_chat_handler() {
    check_ajax_referer('my_ai_chat_nonce', 'nonce');

    $question = isset($_POST['question']) ? sanitize_text_field(wp_unslash($_POST['question'])) : '';
    if (empty($question)) {
        wp_send_json_error(['message' => 'Question is empty.']);
    }

    $rag = new My_AI_RAG_Engine();
    $context = $rag->retrieve($question);
    $has_context = !empty($context);

    $client = new My_AI_Gemini_Client();
    $answer = $client->generate_answer($question, $context, $has_context);

    if (is_wp_error($answer)) {
        wp_send_json_error(['message' => $answer->get_error_message()]);
    }

    wp_send_json_success([
        'answer' => $answer,
        'source' => $has_context ? 'knowledge_base_or_site' : 'model_knowledge',
    ]);
}