<?php
if (!defined('ABSPATH')) {
    exit;
}

function my_ai_chatbot_kb_page() {
    if (!current_user_can('manage_options')) {
        wp_die('You do not have permission to access this page.');
    }

    $message = '';
    $message_type = 'success';

    if (isset($_POST['my_ai_kb_action']) && check_admin_referer('my_ai_kb_nonce')) {
        $action = sanitize_text_field($_POST['my_ai_kb_action']);

        if ($action === 'add') {
            $title   = sanitize_text_field($_POST['title'] ?? '');
            $content = wp_kses_post($_POST['content'] ?? '');
            if ($title && $content) {
                $embedding = my_ai_chatbot_generate_embedding_for_content($title . ' ' . $content);
                My_AI_Knowledge_Store::insert($title, $content, $embedding);
                $message = 'Knowledge base entry added successfully.';
            } else {
                $message = 'Title and content are required.';
                $message_type = 'error';
            }
        } elseif ($action === 'update') {
            $id      = intval($_POST['id'] ?? 0);
            $title   = sanitize_text_field($_POST['title'] ?? '');
            $content = wp_kses_post($_POST['content'] ?? '');
            if ($id && $title && $content) {
                $embedding = my_ai_chatbot_generate_embedding_for_content($title . ' ' . $content);
                My_AI_Knowledge_Store::update($id, $title, $content, $embedding);
                $message = 'Knowledge base entry updated successfully.';
            } else {
                $message = 'Title and content are required.';
                $message_type = 'error';
            }
        } elseif ($action === 'delete') {
            $id = intval($_POST['id'] ?? 0);
            if ($id) {
                My_AI_Knowledge_Store::delete($id);
                $message = 'Knowledge base entry deleted.';
            }
        } elseif ($action === 'upload') {
            if (!empty($_FILES['kb_file']['tmp_name'])) {
                $uploaded = my_ai_chatbot_process_upload($_FILES['kb_file']);
                if (is_wp_error($uploaded)) {
                    $message = $uploaded->get_error_message();
                    $message_type = 'error';
                } else {
                    $message = 'File uploaded: ' . $uploaded . ' entries added.';
                }
            } else {
                $message = 'No file selected.';
                $message_type = 'error';
            }
        } elseif ($action === 'regenerate_embeddings') {
            $count = my_ai_chatbot_regenerate_all_embeddings();
            $message = 'Embeddings regenerated for ' . $count . ' entries.';
        }
    }

    $edit_item = null;
    if (isset($_GET['edit']) && intval($_GET['edit']) > 0) {
        $edit_item = My_AI_Knowledge_Store::get(intval($_GET['edit']));
    }

    $entries = My_AI_Knowledge_Store::get_all();
    ?>
    <div class="wrap">
        <h1>Knowledge Base & Site Index</h1>

        <?php if ($message): ?>
            <div class="notice notice-<?php echo esc_attr($message_type); ?> is-dismissible">
                <p><?php echo esc_html($message); ?></p>
            </div>
        <?php endif; ?>

        <h2>Site Content Indexing</h2>
        <p>
            Index your published posts, pages, and selected custom post types so the chatbot can answer
            from your website content. A live progress bar shows indexing status without reloading the page.
            New or updated content is automatically re-indexed when saved.
        </p>
        <button type="button" id="my-ai-index-start-btn" class="button button-primary">Index All Site Content</button>
        <button type="button" id="my-ai-index-clear-btn" class="button">Clear Site Index</button>

        <div id="my-ai-index-progress" style="display:none;">
            <div class="my-ai-progress-bar">
                <div class="my-ai-progress-fill" style="width:0%;"></div>
            </div>
            <div class="my-ai-progress-text">
                <span id="my-ai-progress-percent">0%</span>
                <span id="my-ai-progress-detail"></span>
            </div>
        </div>

        <hr />

        <h2><?php echo $edit_item ? 'Edit Entry' : 'Add New Entry'; ?></h2>
        <form method="post" action="">
            <?php wp_nonce_field('my_ai_kb_nonce'); ?>
            <input type="hidden" name="my_ai_kb_action" value="<?php echo $edit_item ? 'update' : 'add'; ?>" />
            <?php if ($edit_item): ?>
                <input type="hidden" name="id" value="<?php echo intval($edit_item->id); ?>" />
            <?php endif; ?>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="kb_title">Title</label></th>
                    <td>
                        <input type="text" id="kb_title" name="title"
                               value="<?php echo esc_attr($edit_item ? $edit_item->title : ''); ?>"
                               class="regular-text" required />
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="kb_content">Content</label></th>
                    <td>
                        <textarea id="kb_content" name="content" rows="8" class="large-text" required><?php
                            echo esc_textarea($edit_item ? $edit_item->content : '');
                        ?></textarea>
                    </td>
                </tr>
            </table>
            <?php submit_button($edit_item ? 'Update Entry' : 'Add Entry'); ?>
            <?php if ($edit_item): ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=my-ai-chatbot-kb')); ?>" class="button">Cancel</a>
            <?php endif; ?>
        </form>

        <hr />

        <h2>Upload File (TXT / MD / PDF)</h2>
        <form method="post" action="" enctype="multipart/form-data">
            <?php wp_nonce_field('my_ai_kb_nonce'); ?>
            <input type="hidden" name="my_ai_kb_action" value="upload" />
            <input type="file" name="kb_file" accept=".txt,.md,.pdf" />
            <?php submit_button('Upload', 'secondary', 'submit', false); ?>
            <p class="description">
                <strong>TXT/MD:</strong> paragraphs separated by a blank line become separate entries.<br>
                <strong>PDF:</strong> text is extracted using Gemini, then split into chunks and embedded.
                Max file size: 20 MB.
            </p>
        </form>

        <hr />

        <h2>Maintenance</h2>
        <form method="post" action=""
              onsubmit="return confirm('Regenerate embeddings for ALL entries using the current embedding model? This may take a while.');">
            <?php wp_nonce_field('my_ai_kb_nonce'); ?>
            <input type="hidden" name="my_ai_kb_action" value="regenerate_embeddings" />
            <?php submit_button('Regenerate All Embeddings', 'secondary', 'submit', false); ?>
            <p class="description">
                Run this after switching embedding models. Vector search results will be incorrect until old embeddings are regenerated.
            </p>
        </form>

        <hr />

        <h2>Existing Entries (<?php echo count($entries); ?>)</h2>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th style="width:60px;">ID</th>
                    <th>Title</th>
                    <th style="width:150px;">Source</th>
                    <th>Content Preview</th>
                    <th style="width:180px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($entries)): ?>
                    <tr><td colspan="5">No entries yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($entries as $entry): ?>
                        <tr>
                            <td><?php echo intval($entry->id); ?></td>
                            <td><?php echo esc_html($entry->title); ?></td>
                            <td>
                                <?php
                                if (isset($entry->source_type) && $entry->source_type === 'kb') {
                                    echo 'Manual KB';
                                } elseif (isset($entry->source_type)) {
                                    echo esc_html($entry->source_type) . ' #' . intval($entry->source_id);
                                } else {
                                    echo 'Manual KB';
                                }
                                ?>
                            </td>
                            <td><?php echo esc_html(wp_trim_words($entry->content, 15)); ?></td>
                            <td>
                                <?php if (!isset($entry->source_type) || $entry->source_type === 'kb'): ?>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=my-ai-chatbot-kb&edit=' . intval($entry->id))); ?>"
                                       class="button button-small">Edit</a>
                                <?php endif; ?>
                                <form method="post" action="" style="display:inline;"
                                      onsubmit="return confirm('Delete this entry?');">
                                    <?php wp_nonce_field('my_ai_kb_nonce'); ?>
                                    <input type="hidden" name="my_ai_kb_action" value="delete" />
                                    <input type="hidden" name="id" value="<?php echo intval($entry->id); ?>" />
                                    <button type="submit" class="button button-small button-link-delete">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

function my_ai_chatbot_generate_embedding_for_content($text) {
    $client = new My_AI_Gemini_Client();
    $embedding = $client->generate_embedding($text);
    if (is_wp_error($embedding)) {
        return '';
    }
    return wp_json_encode($embedding);
}

function my_ai_chatbot_process_upload($file) {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return new WP_Error('upload_error', 'File upload error.');
    }

    if ($file['size'] > 20 * 1024 * 1024) {
        return new WP_Error('file_too_large', 'File is too large. Maximum 20MB.');
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if ($ext === 'pdf') {
        return my_ai_chatbot_process_pdf_upload($file);
    }

    if (!in_array($ext, ['txt', 'md'], true)) {
        return new WP_Error('invalid_type', 'Only TXT, MD, and PDF files are supported.');
    }

    $content = file_get_contents($file['tmp_name']);
    if ($content === false) {
        return new WP_Error('read_error', 'Could not read file.');
    }

    $paragraphs = preg_split('/\n\s*\n/', $content, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($paragraphs)) {
        return new WP_Error('parse_error', 'Could not parse file content.');
    }

    $count = 0;
    foreach ($paragraphs as $para) {
        $para = trim($para);
        if (empty($para)) {
            continue;
        }

        $lines = explode("\n", $para, 2);
        $title = mb_substr($lines[0], 0, 200);
        $body  = isset($lines[1]) ? $lines[1] : $lines[0];

        $embedding = my_ai_chatbot_generate_embedding_for_content($title . ' ' . $body);
        $result = My_AI_Knowledge_Store::insert($title, $body, $embedding);
        if ($result) {
            $count++;
        }
    }

    return $count;
}

function my_ai_chatbot_process_pdf_upload($file) {
    $client = new My_AI_Gemini_Client();
    $text = $client->extract_text_from_pdf($file['tmp_name']);
    if (is_wp_error($text)) {
        return $text;
    }

    $text = trim($text);
    if (empty($text)) {
        return new WP_Error('empty_pdf', 'No text could be extracted from the PDF.');
    }

    $chunks = my_ai_chatbot_chunk_text($text);
    $count = 0;
    $base_title = 'PDF: ' . $file['name'];

    foreach ($chunks as $chunk) {
        $chunk = trim($chunk);
        if (mb_strlen($chunk) < 20) {
            continue;
        }

        $title = mb_substr($base_title, 0, 200);
        $embedding = my_ai_chatbot_generate_embedding_for_content($chunk);
        $result = My_AI_Knowledge_Store::insert($title, $chunk, $embedding);
        if ($result) {
            $count++;
        }
    }

    return $count;
}

function my_ai_chatbot_chunk_text($text) {
    $paragraphs = preg_split('/\n\s*\n/', $text, -1, PREG_SPLIT_NO_EMPTY);
    $chunks = [];
    $current = '';

    foreach ($paragraphs as $para) {
        $para = trim($para);
        if (empty($para)) {
            continue;
        }

        if (mb_strlen($para) > 2000) {
            $sentences = preg_split('/(?<=[.!?])\s+/', $para, -1, PREG_SPLIT_NO_EMPTY);
            if (!is_array($sentences)) {
                $sentences = [$para];
            }
            foreach ($sentences as $sentence) {
                if (mb_strlen($current) + mb_strlen($sentence) > 2000 && !empty($current)) {
                    $chunks[] = $current;
                    $current = '';
                }
                $current .= $sentence . ' ';
            }
        } else {
            if (mb_strlen($current) + mb_strlen($para) > 2000 && !empty($current)) {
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

function my_ai_chatbot_regenerate_all_embeddings() {
    $entries = My_AI_Knowledge_Store::get_all();
    $count = 0;

    foreach ($entries as $entry) {
        $embedding = my_ai_chatbot_generate_embedding_for_content($entry->title . ' ' . $entry->content);
        if ($embedding !== '') {
            My_AI_Knowledge_Store::update($entry->id, $entry->title, $entry->content, $embedding);
            $count++;
        }
    }

    return $count;
}