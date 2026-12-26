<?php
if (!defined('ABSPATH')) {
    exit;
}

class My_AI_Gemini_Client {

    private $api_key;
    private $model;

    public function __construct() {
        $this->api_key = get_option('my_ai_gemini_api_key', '');
        $this->model   = get_option('my_ai_gemini_model', 'gemini-3.5-flash-lite');
    }

    private function is_gemini3_or_newer() {
        return (strpos($this->model, 'gemini-3') === 0 || strpos($this->model, 'gemini-4') === 0);
    }

    public function generate_answer($question, $rag_context = '', $has_context = false) {
        if (empty($this->api_key)) {
            return new WP_Error('no_api_key', 'Gemini API key is not configured. Go to AI Chatbot > Settings.');
        }

        $enable_web_search = get_option('my_ai_enable_web_search', '0') === '1';

        $system_prompt = 'You are a helpful AI assistant. Answer clearly and concisely.';

        if ($has_context && !empty($rag_context)) {
            $system_prompt .= "\n\nUse the following knowledge base content as your primary source.";
            $system_prompt .= " If the answer is not in the knowledge base, use your own knowledge.";
            $system_prompt .= "\n\n=== KNOWLEDGE BASE ===\n";
            $system_prompt .= $rag_context;
            $system_prompt .= "\n=== END KNOWLEDGE BASE ===";
        }

        $payload = [
            'contents' => [
                [
                    'role'  => 'user',
                    'parts' => [['text' => $question]]
                ]
            ],
            'systemInstruction' => [
                'parts' => [['text' => $system_prompt]]
            ],
            'generationConfig' => [
                'maxOutputTokens' => 1024,
            ]
        ];

        if (!$this->is_gemini3_or_newer()) {
            $payload['generationConfig']['temperature'] = 0.7;
        }

        if ($enable_web_search) {
            $payload['tools'] = [
                ['google_search' => new stdClass()]
            ];
        }

        $result = $this->call_api($payload);

        // If web search caused a tool-not-supported error, retry without it.
        if (is_wp_error($result) && $enable_web_search) {
            $error_msg = $result->get_error_message();
            if (stripos($error_msg, 'tool') !== false || stripos($error_msg, 'google_search') !== false) {
                unset($payload['tools']);
                $result = $this->call_api($payload);
            }
        }

        return $result;
    }

    private function call_api($payload) {
        $url = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            rawurlencode($this->model),
            rawurlencode($this->api_key)
        );

        $response = wp_remote_post($url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode($payload),
            'timeout' => 45,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('api_error', 'API request failed: ' . $response->get_error_message());
        }

        $status = wp_remote_retrieve_response_code($response);
        $body   = wp_remote_retrieve_body($response);
        $data   = json_decode($body, true);

        if ($status !== 200) {
            $msg = isset($data['error']['message']) ? $data['error']['message'] : 'Unknown API error (HTTP ' . $status . ')';
            return new WP_Error('api_error', $msg);
        }

        if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            return $data['candidates'][0]['content']['parts'][0]['text'];
        }

        return new WP_Error('no_answer', 'No answer could be generated from the API response.');
    }

    public function extract_text_from_pdf($file_path) {
        if (empty($this->api_key)) {
            return new WP_Error('no_api_key', 'Gemini API key is not configured.');
        }
        if (!file_exists($file_path)) {
            return new WP_Error('file_missing', 'PDF file not found.');
        }

        $data   = file_get_contents($file_path);
        $base64 = base64_encode($data);

        $prompt = "Extract all text from this PDF. Return only the extracted plain text, preserving paragraph breaks and headings. Do not summarize or add commentary.";

        $payload = [
            'contents' => [
                [
                    'role'  => 'user',
                    'parts' => [
                        ['text' => $prompt],
                        [
                            'inlineData' => [
                                'mimeType' => 'application/pdf',
                                'data'     => $base64,
                            ]
                        ]
                    ]
                ]
            ],
            'generationConfig' => [
                'maxOutputTokens' => 8192,
            ]
        ];

        $url = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            rawurlencode($this->model),
            rawurlencode($this->api_key)
        );

        $response = wp_remote_post($url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode($payload),
            'timeout' => 90,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('api_error', 'PDF extraction request failed: ' . $response->get_error_message());
        }

        $status = wp_remote_retrieve_response_code($response);
        $body   = wp_remote_retrieve_body($response);
        $data   = json_decode($body, true);

        if ($status !== 200) {
            $msg = isset($data['error']['message']) ? $data['error']['message'] : 'Unknown API error (HTTP ' . $status . ')';
            return new WP_Error('api_error', $msg);
        }

        if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            return $data['candidates'][0]['content']['parts'][0]['text'];
        }

        return new WP_Error('no_text', 'No text could be extracted from the PDF.');
    }

    public function generate_embedding($text) {
        if (empty($this->api_key)) {
            return new WP_Error('no_api_key', 'Gemini API key is not configured.');
        }

        $url = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-embedding-2:embedContent?key=%s',
            rawurlencode($this->api_key)
        );

        $payload = [
            'content' => [
                'parts' => [['text' => $text]]
            ],
            'output_dimensionality' => 768,
        ];

        $response = wp_remote_post($url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode($payload),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('api_error', 'Embedding request failed: ' . $response->get_error_message());
        }

        $status = wp_remote_retrieve_response_code($response);
        $body   = wp_remote_retrieve_body($response);
        $data   = json_decode($body, true);

        if ($status !== 200) {
            $msg = isset($data['error']['message']) ? $data['error']['message'] : 'Unknown embedding API error';
            return new WP_Error('api_error', $msg);
        }

        if (isset($data['embedding']['values'])) {
            return $data['embedding']['values'];
        }
        if (isset($data['embeddings'][0]['values'])) {
            return $data['embeddings'][0]['values'];
        }

        return new WP_Error('no_embedding', 'No embedding returned from API.');
    }
}