<?php
if (!defined('ABSPATH')) {
    exit;
}

class My_AI_Site_Indexer {

    private $client;

    public function __construct() {
        $this->client = new My_AI_Gemini_Client();
    }

    public function register_hooks() {
        add_action('save_post', [$this, 'on_save_post'], 10, 3);
        add_action('before_delete_post', [$this, 'on_delete_post']);
    }

    /**
     * Automatically index a post/page/CPT when it is saved or updated.
     */
    public function on_save_post($post_id, $post, $update) {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }
        if ($post->post_status !== 'publish') {
            return;
        }
        if (!in_array($post->post_type, $this->get_indexed_post_types(), true)) {
            return;
        }

        // Debounce to avoid repeated indexing during autosave/quick edits.
        $transient = 'my_ai_index_' . $post_id;
        if (get_transient($transient)) {
            return;
        }
        set_transient($transient, 1, 120);

        $this->index_post($post_id);
    }

    /**
     * Remove indexed content when a post is permanently deleted.
     */
    public function on_delete_post($post_id) {
        $post = get_post($post_id);
        if (!$post) {
            return;
        }
        if (!in_array($post->post_type, $this->get_indexed_post_types(), true)) {
            return;
        }
        My_AI_Knowledge_Store::delete_by_source($post->post_type, $post_id);
    }

    /**
     * Returns post types that should be indexed (from settings + filter).
     */
    public function get_indexed_post_types() {
        $raw = get_option('my_ai_index_post_types', 'post,page');
        $types = array_map('trim', explode(',', $raw));
        $types = array_filter($types, function ($t) {
            return post_type_exists($t);
        });
        if (empty($types)) {
            $types = ['post', 'page'];
        }
        return apply_filters('my_ai_index_post_types', $types);
    }

    /**
     * Index a single post/page/CPT: extract text, chunk, embed, store.
     */
    public function index_post($post_id) {
        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish') {
            return;
        }

        $title = $post->post_title;
        $content = $this->extract_text($post->post_content, $post);
        if (empty($content)) {
            return;
        }

        $chunks = $this->chunk_text($content);
        if (empty($chunks)) {
            return;
        }

        // Remove old indexed chunks for this post before inserting new ones.
        My_AI_Knowledge_Store::delete_by_source($post->post_type, $post_id);

        foreach ($chunks as $chunk) {
            $embedding = $this->client->generate_embedding($title . ' ' . $chunk);
            if (is_wp_error($embedding)) {
                $embedding = '';
            } else {
                $embedding = wp_json_encode($embedding);
            }
            My_AI_Knowledge_Store::upsert_site_content(
                $post_id,
                $post->post_type,
                $title,
                $chunk,
                $embedding
            );
        }
    }

    /**
     * Index all published content of the selected post types.
     * Returns the number of posts processed.
     */
    public function index_all_content() {
        $post_types = $this->get_indexed_post_types();
        $args = [
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ];
        $query = new WP_Query($args);
        $count = 0;

        foreach ($query->posts as $post_id) {
            $this->index_post($post_id);
            $count++;
        }

        return $count;
    }

    /**
     * Clear all indexed site content (manual KB entries are preserved).
     */
    public function clear_site_index() {
        return My_AI_Knowledge_Store::clear_site_index();
    }

    /**
     * Convert post content to plain text.
     */
    private function extract_text($html, $post) {
        $html = strip_shortcodes($html);
        $html = do_blocks($html);
        $text = wp_strip_all_tags($html);
        $text = trim($text);
        $text = apply_filters('my_ai_post_content', $text, $post);
        return $text;
    }

    /**
     * Split text into RAG-friendly chunks (~2000 characters each).
     */
    private function chunk_text($text, $max_length = 2000) {
        $paragraphs = preg_split('/\n\s*\n/', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($paragraphs)) {
            return [];
        }

        $chunks = [];
        $current = '';

        foreach ($paragraphs as $para) {
            $para = trim($para);
            if (empty($para)) {
                continue;
            }

            if (mb_strlen($para) > $max_length) {
                $sentences = preg_split('/(?<=[.!?])\s+/', $para, -1, PREG_SPLIT_NO_EMPTY);
                foreach ($sentences as $sentence) {
                    if (mb_strlen($current) + mb_strlen($sentence) > $max_length && !empty($current)) {
                        $chunks[] = $current;
                        $current = '';
                    }
                    $current .= $sentence . ' ';
                }
            } else {
                if (mb_strlen($current) + mb_strlen($para) > $max_length && !empty($current)) {
                    $chunks[] = $current;
                    $current = '';
                }
                $current .= $para . "\n\n";
            }
        }

        if (!empty($current)) {
            $chunks[] = $current;
        }

        return $chunks;
    }

        /**
     * Return all published post IDs for indexed post types.
     */
    public function get_all_post_ids() {
        $post_types = $this->get_indexed_post_types();
        $args = [
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true
        ];
        $query = new WP_Query($args);
        return array_map('intval', $query->posts);
    }

    /**
     * Index a batch of post IDs. Returns count of posts attempted.
     */
    public function index_post_ids($ids) {
        $count = 0;
        foreach ($ids as $id) {
            $id = intval($id);
            if ($id <= 0) continue;
            $this->index_post($id);
            $count++;
        }
        return $count;
    }
}