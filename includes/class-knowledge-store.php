<?php
if (!defined('ABSPATH')) {
    exit;
}

class My_AI_Knowledge_Store {

    public static function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'my_ai_knowledge';
    }

    public static function create_table() {
        global $wpdb;
        $table = self::get_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table (
            id BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            content LONGTEXT NOT NULL,
            embedding LONGTEXT NULL,
            source_type VARCHAR(50) DEFAULT 'kb',
            source_id BIGINT(20) UNSIGNED DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_title (title),
            KEY idx_source (source_type, source_id)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    public static function insert($title, $content, $embedding = '') {
        global $wpdb;
        $table = self::get_table_name();
        return $wpdb->insert(
            $table,
            [
                'title'       => sanitize_text_field($title),
                'content'     => wp_kses_post($content),
                'embedding'   => $embedding,
                'source_type' => 'kb',
                'source_id'   => 0,
            ],
            ['%s', '%s', '%s', '%s', '%d']
        );
    }

    public static function update($id, $title, $content, $embedding = '') {
        global $wpdb;
        $table = self::get_table_name();
        return $wpdb->update(
            $table,
            [
                'title'     => sanitize_text_field($title),
                'content'   => wp_kses_post($content),
                'embedding' => $embedding,
            ],
            ['id' => intval($id)],
            ['%s', '%s', '%s'],
            ['%d']
        );
    }

    public static function delete($id) {
        global $wpdb;
        $table = self::get_table_name();
        return $wpdb->delete($table, ['id' => intval($id)], ['%d']);
    }

    public static function get($id) {
        global $wpdb;
        $table = self::get_table_name();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", intval($id)));
    }

    public static function get_all() {
        global $wpdb;
        $table = self::get_table_name();
        return $wpdb->get_results("SELECT * FROM $table ORDER BY id DESC");
    }

    public static function get_all_with_embedding() {
        global $wpdb;
        $table = self::get_table_name();
        return $wpdb->get_results(
            "SELECT id, title, content, embedding, source_type, source_id FROM $table
             WHERE embedding IS NOT NULL AND embedding != ''"
        );
    }

    public static function upsert_site_content($source_id, $source_type, $title, $content, $embedding = '') {
        global $wpdb;
        $table = self::get_table_name();
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM $table WHERE source_type = %s AND source_id = %d",
            sanitize_key($source_type),
            intval($source_id)
        ));

        if ($existing) {
            return self::update($existing->id, $title, $content, $embedding);
        }

        return $wpdb->insert(
            $table,
            [
                'title'       => sanitize_text_field($title),
                'content'     => wp_kses_post($content),
                'embedding'   => $embedding,
                'source_type' => sanitize_key($source_type),
                'source_id'   => intval($source_id),
            ],
            ['%s', '%s', '%s', '%s', '%d']
        );
    }

    public static function delete_by_source($source_type, $source_id) {
        global $wpdb;
        $table = self::get_table_name();
        return $wpdb->delete(
            $table,
            [
                'source_type' => sanitize_key($source_type),
                'source_id'   => intval($source_id),
            ],
            ['%s', '%d']
        );
    }

    public static function clear_site_index() {
        global $wpdb;
        $table = self::get_table_name();
        return $wpdb->query("DELETE FROM $table WHERE source_type != 'kb'");
    }

    public static function get_all_site_source_ids() {
        global $wpdb;
        $table = self::get_table_name();
        return $wpdb->get_results(
            "SELECT source_type, source_id FROM $table WHERE source_type != 'kb'"
        );
    }
}