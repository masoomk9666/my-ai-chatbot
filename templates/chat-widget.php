<?php
if (!defined('ABSPATH')) {
    exit;
}
$position = get_option('my_ai_widget_position', 'right');
$bot_name = get_option('my_ai_bot_name', 'AI Assistant');
?>
<div id="my-ai-chat-widget" class="my-ai-widget" data-position="<?php echo esc_attr($position); ?>">
    <button id="my-ai-chat-toggle" class="my-ai-toggle" aria-label="Open chat">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
        </svg>
    </button>

    <div id="my-ai-chat-window" class="my-ai-window" style="display:none;">
        <div class="my-ai-header">
            <div class="my-ai-header-left">
                <button id="my-ai-history-toggle" class="my-ai-icon-btn" aria-label="History" title="History">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 12a9 9 0 1 0 3-6.7L3 8"></path>
                        <polyline points="3 3 3 8 8 8"></polyline>
                        <polyline points="12 7 12 12 15 14"></polyline>
                    </svg>
                </button>
                <span class="my-ai-title"><?php echo esc_html($bot_name); ?></span>
            </div>
            <div class="my-ai-header-right">
                <button id="my-ai-new-chat" class="my-ai-icon-btn" aria-label="New chat" title="New chat">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                </button>
                <button id="my-ai-chat-close" class="my-ai-icon-btn" aria-label="Close" title="Close">&times;</button>
            </div>
        </div>

        <div class="my-ai-body">
            <div id="my-ai-history-panel" class="my-ai-history-panel" style="display:none;">
                <div class="my-ai-history-header">
                    <span>Chat History</span>
                    <button id="my-ai-clear-all-history" class="my-ai-link-btn">Clear all</button>
                </div>
                <div id="my-ai-history-list" class="my-ai-history-list"></div>
            </div>

            <div id="my-ai-messages" class="my-ai-messages"></div>
        </div>

        <div id="my-ai-suggestions" class="my-ai-suggestions" style="display:none;"></div>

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