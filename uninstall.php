<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

$table = $wpdb->prefix . 'my_ai_knowledge';
$wpdb->query("DROP TABLE IF EXISTS $table");

$options = [
    'my_ai_gemini_api_key',
    'my_ai_gemini_model',
    'my_ai_widget_position',
    'my_ai_widget_color',
    'my_ai_enable_web_search',
    'my_ai_rag_threshold',
];
foreach ($options as $opt) {
    delete_option($opt);
}