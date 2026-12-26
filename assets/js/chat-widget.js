(function ($) {
    'use strict';

    var isOpen = false;
    var isLoading = false;

    function toggleWindow() {
        isOpen = !isOpen;
        $('#my-ai-chat-window').toggle(isOpen);
        if (isOpen) {
            $('#my-ai-input').focus();
        }
    }

    function addMessage(text, type) {
        var $msg = $('<div class="my-ai-message"></div>')
            .addClass(type)
            .text(text);
        $('#my-ai-messages').append($msg);
        scrollToBottom();
        return $msg;
    }

    function scrollToBottom() {
        var el = document.getElementById('my-ai-messages');
        if (el) {
            el.scrollTop = el.scrollHeight;
        }
    }

    function sendMessage() {
        if (isLoading) return;

        var question = $('#my-ai-input').val().trim();
        if (!question) return;

        $('#my-ai-input').val('');
        addMessage(question, 'user');

        var $loading = addMessage('Thinking...', 'bot loading');
        isLoading = true;
        $('#my-ai-send').prop('disabled', true);

        $.ajax({
            url: MyAIChatbot.ajaxUrl,
            type: 'POST',
            data: {
                action: 'my_ai_chat',
                nonce: MyAIChatbot.nonce,
                question: question
            },
            timeout: 60000
        }).done(function (response) {
            $loading.remove();
            if (response && response.success && response.data && response.data.answer) {
                addMessage(response.data.answer, 'bot');
            } else {
                var msg = (response && response.data && response.data.message)
                    ? response.data.message
                    : 'Sorry, something went wrong.';
                addMessage(msg, 'bot error');
            }
        }).fail(function (xhr, status, error) {
            $loading.remove();
            addMessage('Request failed: ' + (error || status || 'unknown error'), 'bot error');
        }).always(function () {
            isLoading = false;
            $('#my-ai-send').prop('disabled', false);
            $('#my-ai-input').focus();
        });
    }

    $(document).ready(function () {
        if (MyAIChatbot.color) {
            $('.my-ai-toggle, .my-ai-header, .my-ai-send').css('background-color', MyAIChatbot.color);
            $('.my-ai-message.user').css('background-color', MyAIChatbot.color);
        }

        $('#my-ai-chat-toggle').on('click', toggleWindow);
        $('#my-ai-chat-close').on('click', toggleWindow);
        $('#my-ai-send').on('click', sendMessage);
        $('#my-ai-input').on('keypress', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                sendMessage();
            }
        });

        addMessage('Hi! How can I help you today?', 'bot');
    });

})(jQuery);