<?php
if (!defined('ABSPATH')) exit;

function my_ai_chatbot_settings_page() {
    if (!current_user_can('manage_options')) wp_die('You do not have permission to access this page.');
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <?php settings_errors(); ?>

        <div class="notice notice-info">
            <p>
                <strong>Free-tier note:</strong> <code>gemini-3.5-flash-lite</code> = 15 RPM / 500 RPD free.
                <strong>Web Search grounding is not available on the free tier</strong> — leave unchecked.
            </p>
        </div>

        <form method="post" action="options.php">
            <?php settings_fields('my_ai_chatbot_settings'); do_settings_sections('my_ai_chatbot_settings'); ?>

            <h2>API & Model</h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="my_ai_gemini_api_key">Gemini API Key</label></th>
                    <td>
                        <input type="password" id="my_ai_gemini_api_key" name="my_ai_gemini_api_key"
                               value="<?php echo esc_attr(get_option('my_ai_gemini_api_key', '')); ?>"
                               class="regular-text" autocomplete="off" />
                        <p class="description">
                            Get a free key at <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener">Google AI Studio</a>.
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="my_ai_gemini_model">Gemini Model</label></th>
                    <td>
                        <select id="my_ai_gemini_model" name="my_ai_gemini_model">
                            <?php
                            $current_model = get_option('my_ai_gemini_model', 'gemini-3.5-flash-lite');
                            $models = [
                                'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash Lite (15 RPM / 500 RPD) — recommended',
                                'gemini-3.8-flash'      => 'Gemini 3.8 Flash (5 RPM / 20 RPD)',
                                'gemini-3.6-flash'      => 'Gemini 3.6 Flash (5 RPM / 20 RPD)',
                            ];
                            foreach ($models as $v => $label) {
                                printf('<option value="%s" %s>%s</option>', esc_attr($v), selected($current_model, $v, false), esc_html($label));
                            }
                            ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="my_ai_index_post_types">Post Types to Index</label></th>
                    <td>
                        <input type="text" id="my_ai_index_post_types" name="my_ai_index_post_types"
                               value="<?php echo esc_attr(get_option('my_ai_index_post_types', 'post,page')); ?>"
                               class="regular-text" />
                        <p class="description">Comma-separated. Default <code>post,page</code>. Add <code>product,services</code> etc. if applicable.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="my_ai_rag_threshold">RAG Similarity Threshold</label></th>
                    <td>
                        <input type="number" id="my_ai_rag_threshold" name="my_ai_rag_threshold"
                               value="<?php echo esc_attr(get_option('my_ai_rag_threshold', '0.3')); ?>"
                               min="0" max="1" step="0.05" />
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="my_ai_enable_web_search">Enable Web Search Fallback</label></th>
                    <td>
                        <input type="hidden" name="my_ai_enable_web_search" value="0" />
                        <input type="checkbox" id="my_ai_enable_web_search" name="my_ai_enable_web_search"
                               value="1" <?php checked(get_option('my_ai_enable_web_search', '0'), '1'); ?> />
                        <label for="my_ai_enable_web_search">Use Google Search grounding when KB has no answer</label>
                        <p class="description" style="color:#b32d2e;"><strong>Not available on free tier. Leave unchecked.</strong></p>
                    </td>
                </tr>
            </table>

            <h2>Widget Appearance</h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="my_ai_bot_name">Bot Name</label></th>
                    <td>
                        <input type="text" id="my_ai_bot_name" name="my_ai_bot_name"
                               value="<?php echo esc_attr(get_option('my_ai_bot_name', 'AI Assistant')); ?>"
                               class="regular-text" />
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="my_ai_welcome_message">Welcome Message</label></th>
                    <td>
                        <textarea id="my_ai_welcome_message" name="my_ai_welcome_message" rows="3" class="large-text"><?php
                            echo esc_textarea(get_option('my_ai_welcome_message', 'Hi! How can I help you today?'));
                        ?></textarea>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="my_ai_suggestions">Suggested Questions</label></th>
                    <td>
                        <textarea id="my_ai_suggestions" name="my_ai_suggestions" rows="4" class="large-text" placeholder="One question per line"><?php
                            echo esc_textarea(get_option('my_ai_suggestions', ''));
                        ?></textarea>
                        <p class="description">One per line. Shown as quick-reply buttons at the bottom of the chat window. Leave empty to hide.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="my_ai_widget_position">Widget Position</label></th>
                    <td>
                        <select id="my_ai_widget_position" name="my_ai_widget_position">
                            <option value="right" <?php selected(get_option('my_ai_widget_position', 'right'), 'right'); ?>>Bottom Right</option>
                            <option value="left" <?php selected(get_option('my_ai_widget_position', 'right'), 'left'); ?>>Bottom Left</option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="my_ai_widget_color">Widget Color</label></th>
                    <td>
                        <input type="color" id="my_ai_widget_color" name="my_ai_widget_color"
                               value="<?php echo esc_attr(get_option('my_ai_widget_color', '#4f46e5')); ?>" />
                    </td>
                </tr>
            </table>

            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}