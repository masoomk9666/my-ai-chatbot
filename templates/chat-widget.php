<?php
if (!defined('ABSPATH')) {
    exit;
}
$position = get_option('my_ai_widget_position', 'right');
?>
<div id="my-ai-chat-widget" class="my-ai-widget" data-position="<?php echo esc_attr($position); ?>">
    <button id="my-ai-chat-toggle" class="my-ai-toggle" aria-label="Open chat">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
        </svg>
    </button>

    <div id="my-ai-chat-window" class="my-ai-window" style="display:none;">
        <div class="my-ai-header">
            <span class="my-ai-title">AI Assistant</span>
            <button id="my-ai-chat-close" class="my-ai-close" aria-label="Close chat">&times;</button>
        </div>
        <div id="my-ai-messages" class="my-ai-messages"></div>
        <div class="my-ai-input-area">
            <input type="text" id="my-ai-input" class="my-ai-input"
                   placeholder="Ask a question..." autocomplete="off" />
            <button id="my-ai-send" class="my-ai-send" aria-label="Send">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="22" y1="2" x2="11" y2="13"></line>
                    <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                </svg>
            </button>
        </div>
    </div>
</div>