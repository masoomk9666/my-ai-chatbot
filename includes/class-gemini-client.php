<?php
if (!defined('ABSPATH')) {
    exit;
}

class My_AI_Gemini_Client {

    private $api_key;
    private $model;
    private $cooldown_key = 'my_ai_gemini_cooldown';

    public function __construct() {
        $this->api_key = get_option('my_ai_gemini_api_key', '');
        $this->model   = get_option('my_ai_gemini_model', 'gemini-3.5-flash-lite');
    }

    private function is_gemini3_or_newer() {
        return (strpos($this->model, 'gemini-3') === 0 || strpos($this->model, 'gemini-4') === 0);
    }

    private function in_cooldown() {
        return (bool) get_transient($this->cooldown_key);
    }

    private function start_cooldown() {
        set_transient($this->cooldown_key, 1, 60);
    }

    private function clear_cooldown() {
        delete_transient($this->cooldown_key);
    }

    private function is_transient_status($status) {
        return in_array($status, [429, 500, 502, 503], true);
    }

    public function generate_answer($question, $rag_context = '', $has_context = false, $history = []) {
        if (empty($this->api_key)) {
            return new WP_Error('no_api_key', 'Gemini API key is not configured. Go to AI Chatbot > Settings.');
        }
        if ($this->in_cooldown()) {
            return new WP_Error('api_cooldown', 'Gemini API is temporarily unavailable. Please try again in a minute.');
        }

        $enable_web_search = get_option('my_ai_enable_web_search', '0') === '1';

        $system_prompt = 'You are a helpful AI assistant. Answer clearly and concisely. ';
        $system_prompt .= 'Use markdown formatting for lists, bold text, code, and links. ';

        if ($has_context && !empty($rag_context)) {
            $system_prompt .= "Use the following knowledge base content as your primary source. ";
            $system_prompt .= "When you answer from the knowledge base, include the source URL(s) in markdown link format like [Title](URL). ";
            $system_prompt .= "If the answer is not in the knowledge base, use your own knowledge.\n\n";
            $system_prompt .= "=== KNOWLEDGE BASE ===\n" . $rag_context . "\n=== END KNOWLEDGE BASE ===";
        }

        $contents = [];
        if (is_array($history) && !empty($history)) {
            while (!empty($history) && $history[0]['role'] !== 'user') {
                array_shift($history);
            }
            foreach ($history as $msg) {
                $role = ($msg['role'] === 'user') ? 'user' : 'model';
                $contents[] = [
                    'role'  => $role,
                    'parts' => [['text' => $msg['text']]]
                ];
            }
        }
        $contents[] = [
            'role'  => 'user',
            'parts' => [['text' => $question]]
        ];

        $payload = [
            'contents'          => $contents,
            'systemInstruction' => ['parts' => [['text' => $system_prompt]]],
            'generationConfig'  => ['maxOutputTokens' => 1024]
        ];

        if (!$this->is_gemini3_or_newer()) {
            $payload['generationConfig']['temperature'] = 0.7;
        }

        if ($enable_web_search) {
            $payload['tools'] = [['google_search' => new stdClass()]];
        }

        $result = $this->call_api($payload);

        if (is_wp_error($result) && $enable_web_search) {
            $err = $result->get_error_message();
            if (stripos($err, 'tool') !== false || stripos($err, 'google_search') !== false) {
                unset($payload['tools']);
                $result = $this->call_api($payload);
            }
        }

        return $result;
    }

    private function call_api($payload, $attempt = 1) {
        $max_attempts = 3;

        if ($this->in_cooldown()) {
            return new WP_Error('api_cooldown', 'Gemini API is temporarily unavailable. Please try again in a minute.');
        }

        $url = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            rawurlencode($this->model),
            rawurlencode($this->api_key)
        );

        $response = wp_remote_post($url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode($payload),
            'timeout' => 60
        ]);

        if (is_wp_error($response)) {
            if ($attempt < $max_attempts) {
                sleep($attempt * 2);
                return $this->call_api($payload, $attempt + 1);
            }
            return new WP_Error('api_error', 'API request failed: ' . $response->get_error_message());
        }

        $status = wp_remote_retrieve_response_code($response);
        $body   = wp_remote_retrieve_body($response);
        $data   = json_decode($body, true);

        if ($this->is_transient_status($status)) {
            if ($attempt < $max_attempts) {
                sleep($attempt * 2);
                return $this->call_api($payload, $attempt + 1);
            }
            if ($status === 503) {
                $this->start_cooldown();
            }
            $msg = isset($data['error']['message']) ? $data['error']['message'] : 'Gemini API returned HTTP ' . $status;
            return new WP_Error('api_error', $msg);
        }

        if ($status !== 200) {
            $msg = isset($data['error']['message']) ? $data['error']['message'] : 'Unknown API error (HTTP ' . $status . ')';
            return new WP_Error('api_error', $msg);
        }

        $this->clear_cooldown();

        if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            return $data['candidates'][0]['content']['parts'][0]['text'];
        }

        return new WP_Error('no_answer', 'No answer could be generated from the API response.');
    }

    public function extract_text_from_pdf($file_path) {
        if (empty($this->api_key)) return new WP_Error('no_api_key', 'Gemini API key is not configured.');
        if (!file_exists($file_path)) return new WP_Error('file_missing', 'PDF file not found.');
        if ($this->in_cooldown()) {
            return new WP_Error('api_cooldown', 'Gemini API is temporarily unavailable. Please try again shortly.');
        }

        $base64 = base64_encode(file_get_contents($file_path));
        $prompt = "Extract all text from this PDF. Return only the extracted plain text, preserving paragraph breaks and headings. Do not summarize or add commentary.";

        $payload = [
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['text' => $prompt],
                    ['inlineData' => ['mimeType' => 'application/pdf', 'data' => $base64]]
                ]
            ]],
            'generationConfig' => ['maxOutputTokens' => 8192]
        ];

        $url = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            rawurlencode($this->model),
            rawurlencode($this->api_key)
        );

        $response = wp_remote_post($url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode($payload),
            'timeout' => 120
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('api_error', 'PDF extraction request failed: ' . $response->get_error_message());
        }

        $status = wp_remote_retrieve_response_code($response);
        $body   = wp_remote_retrieve_body($response);
        $data   = json_decode($body, true);

        if ($status === 503) {
            $this->start_cooldown();
        }

        if ($status !== 200) {
            $msg = isset($data['error']['message']) ? $data['error']['message'] : 'Unknown API error (HTTP ' . $status . ')';
            return new WP_Error('api_error', $msg);
        }

        $this->clear_cooldown();

        if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            return $data['candidates'][0]['content']['parts'][0]['text'];
        }
        return new WP_Error('no_text', 'No text could be extracted from the PDF.');
    }

    public function generate_embedding($text) {
        return $this->generate_embedding_attempt($text, 1);
    }

    private function generate_embedding_attempt($text, $attempt) {
        $max_attempts = 3;

        if (empty($this->api_key)) return new WP_Error('no_api_key', 'Gemini API key is not configured.');
        if ($this->in_cooldown()) {
            return new WP_Error('api_cooldown', 'Gemini API is temporarily unavailable.');
        }

        $url = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-embedding-2:embedContent?key=%s',
            rawurlencode($this->api_key)
        );
        $payload = [
            'content' => ['parts' => [['text' => $text]]],
            'output_dimensionality' => 768
        ];

        $response = wp_remote_post($url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode($payload),
            'timeout' => 30
        ]);

        if (is_wp_error($response)) {
            if ($attempt < $max_attempts) {
                sleep($attempt);
                return $this->generate_embedding_attempt($text, $attempt + 1);
            }
            return new WP_Error('api_error', 'Embedding request failed: ' . $response->get_error_message());
        }

        $status = wp_remote_retrieve_response_code($response);
        $body   = wp_remote_retrieve_body($response);
        $data   = json_decode($body, true);

        if ($this->is_transient_status($status)) {
            if ($attempt < $max_attempts) {
                sleep($attempt);
                return $this->generate_embedding_attempt($text, $attempt + 1);
            }
            if ($status === 503) {
                $this->start_cooldown();
            }
            $msg = isset($data['error']['message']) ? $data['error']['message'] : 'Embedding API HTTP ' . $status;
            return new WP_Error('api_error', $msg);
        }

        if ($status !== 200) {
            $msg = isset($data['error']['message']) ? $data['error']['message'] : 'Unknown embedding API error';
            return new WP_Error('api_error', $msg);
        }

        $this->clear_cooldown();

        if (isset($data['embedding']['values'])) return $data['embedding']['values'];
        if (isset($data['embeddings'][0]['values'])) return $data['embeddings'][0]['values'];
        return new WP_Error('no_embedding', 'No embedding returned from API.');
    }
}