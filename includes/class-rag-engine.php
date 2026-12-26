<?php
if (!defined('ABSPATH')) {
    exit;
}

class My_AI_RAG_Engine {

    public function retrieve($question, $top_k = 3) {
        $keyword_results = $this->keyword_search($question, $top_k);

        $keyword_skip_threshold = (int) apply_filters('my_ai_keyword_skip_vector', 2);
        $vector_results = [];
        if (count($keyword_results) < $keyword_skip_threshold) {
            $vector_results = $this->vector_search($question, $top_k);
        }

        $combined = [];
        $seen = [];
        foreach (array_merge($keyword_results, $vector_results) as $item) {
            if (!isset($seen[$item->id])) {
                $combined[] = $item;
                $seen[$item->id] = true;
            }
        }
        $combined = array_slice($combined, 0, $top_k);

        if (empty($combined)) {
            return ['context' => '', 'sources' => []];
        }

        $context = '';
        $sources = [];
        $seen_urls = [];

        foreach ($combined as $item) {
            $url = '';
            if (isset($item->source_type) && $item->source_type !== 'kb' && !empty($item->source_id)) {
                $url = get_permalink($item->source_id);
            }

            $context .= 'Title: ' . $item->title . "\n";
            if ($url) {
                $context .= 'URL: ' . $url . "\n";
            }
            $context .= 'Content: ' . $item->content . "\n\n---\n\n";

            if ($url && !isset($seen_urls[$url])) {
                $seen_urls[$url] = true;
                $sources[] = [
                    'title' => $item->title,
                    'url'   => $url
                ];
            }
        }

        return [
            'context' => trim($context),
            'sources' => $sources
        ];
    }

    private function keyword_search($question, $limit) {
        global $wpdb;
        $table = My_AI_Knowledge_Store::get_table_name();
        $keywords = $this->extract_keywords($question);
        if (empty($keywords)) return [];

        $conditions = [];
        $values = [];
        foreach ($keywords as $kw) {
            $like = '%' . $wpdb->esc_like($kw) . '%';
            $conditions[] = '(title LIKE %s OR content LIKE %s)';
            $values[] = $like;
            $values[] = $like;
        }
        $where = implode(' OR ', $conditions);
        $values[] = intval($limit);
        $sql = "SELECT * FROM $table WHERE $where ORDER BY id DESC LIMIT %d";
        return $wpdb->get_results($wpdb->prepare($sql, $values));
    }

    private function vector_search($question, $limit) {
        $client = new My_AI_Gemini_Client();
        $question_embedding = $client->generate_embedding($question);
        if (is_wp_error($question_embedding)) return [];

        $rows = My_AI_Knowledge_Store::get_all_with_embedding();
        if (empty($rows)) return [];

        $threshold = floatval(get_option('my_ai_rag_threshold', '0.3'));
        $scored = [];

        foreach ($rows as $row) {
            $stored = json_decode($row->embedding, true);
            if (!is_array($stored) || count($stored) !== count($question_embedding)) continue;
            $similarity = $this->cosine_similarity($question_embedding, $stored);
            if ($similarity >= $threshold) {
                $scored[] = ['row' => $row, 'score' => $similarity];
            }
        }

        usort($scored, function ($a, $b) {
            return $b['score'] <=> $a['score'];
        });

        return array_map(function ($item) { return $item['row']; }, array_slice($scored, 0, $limit));
    }

    private function cosine_similarity($a, $b) {
        $dot = 0.0; $na = 0.0; $nb = 0.0;
        $count = count($a);
        for ($i = 0; $i < $count; $i++) {
            $dot += $a[$i] * $b[$i];
            $na  += $a[$i] * $a[$i];
            $nb  += $b[$i] * $b[$i];
        }
        if ($na == 0 || $nb == 0) return 0.0;
        return $dot / (sqrt($na) * sqrt($nb));
    }

    private function extract_keywords($text) {
        $text = strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text);
        $words = preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $stopwords = [
            'the','is','a','an','and','or','but','in','on','at','to','for','of','with','by',
            'from','as','are','was','were','be','been','being','have','has','had','do','does',
            'did','will','would','could','should','may','might','can','this','that','these',
            'those','i','you','he','she','it','we','they','what','which','who','whom','whose',
            'when','where','why','how','kya','hai','ka','ki','ke','ko','se','me','mein','par',
            'aur','ya','jo','wo','ye','yeh','woh','bhi','to','hi','na','koi','kuch','sab',
            'mera','meri','tera','teri','apna','apni'
        ];
        $words = array_diff($words, $stopwords);
        $words = array_filter($words, function ($w) { return mb_strlen($w) >= 2; });
        return array_slice(array_values(array_unique($words)), 0, 10);
    }
}