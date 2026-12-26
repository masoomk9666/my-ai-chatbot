(function ($) {
    'use strict';

    var STORAGE_KEY = 'my_ai_chat_conversations_v1';
    var ACTIVE_KEY  = 'my_ai_chat_active_id_v1';
    var MAX_CONVERSATIONS = 50;

    var state = {
        conversations: [],
        activeId: null,
        isOpen: false,
        isLoading: false
    };

    function loadStorage() {
        try {
            var raw = localStorage.getItem(STORAGE_KEY);
            state.conversations = raw ? JSON.parse(raw) : [];
            if (!Array.isArray(state.conversations)) state.conversations = [];
        } catch (e) {
            state.conversations = [];
        }
        state.activeId = localStorage.getItem(ACTIVE_KEY) || null;
    }

    function saveStorage() {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(state.conversations));
            if (state.activeId) {
                localStorage.setItem(ACTIVE_KEY, state.activeId);
            } else {
                localStorage.removeItem(ACTIVE_KEY);
            }
        } catch (e) {
            console.warn('MyAI: could not save chat history', e);
        }
    }

    function findConversation(id) {
        for (var i = 0; i < state.conversations.length; i++) {
            if (state.conversations[i].id === id) return state.conversations[i];
        }
        return null;
    }

    function getActiveConversation() {
        return state.activeId ? findConversation(state.activeId) : null;
    }

    function createConversation() {
        var id = 'conv_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
        var conv = {
            id: id,
            title: 'New Chat',
            messages: [],
            createdAt: Date.now(),
            updatedAt: Date.now()
        };
        state.conversations.unshift(conv);
        if (state.conversations.length > MAX_CONVERSATIONS) {
            state.conversations = state.conversations.slice(0, MAX_CONVERSATIONS);
        }
        state.activeId = id;
        saveStorage();
        return conv;
    }

    function deleteConversation(id) {
        state.conversations = state.conversations.filter(function (c) { return c.id !== id; });
        if (state.activeId === id) {
            state.activeId = state.conversations.length ? state.conversations[0].id : null;
        }
        saveStorage();
    }

    function escapeHtml(text) {
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function sanitizeUrl(url) {
        url = (url || '').trim();
        if (/^(https?:\/\/|mailto:|\/|#)/i.test(url)) return url;
        return '#';
    }

    function formatInline(text) {
        text = text.replace(/`([^`\n]+)`/g, '<code>$1</code>');
        text = text.replace(/\[([^\]]+)\]\(([^)]+)\)/g, function (m, label, url) {
            return '<a href="' + sanitizeUrl(url) + '" target="_blank" rel="noopener noreferrer">' + label + '</a>';
        });
        text = text.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        text = text.replace(/__([^_]+)__/g, '<strong>$1</strong>');
        text = text.replace(/\*([^*\n]+)\*/g, '<em>$1</em>');
        text = text.replace(/(^|[^_])_([^_\n]+)_/g, '$1<em>$2</em>');
        return text;
    }

    function markdownToHtml(md) {
        if (!md) return '';
        md = String(md).replace(/\r\n/g, '\n');

        var codeBlocks = [];
        md = md.replace(/```([\w-]*)\n?([\s\S]*?)```/g, function (m, lang, code) {
            codeBlocks.push({ lang: lang || 'text', code: code.replace(/\n$/, '') });
            return '%%CODEBLOCK' + (codeBlocks.length - 1) + '%%';
        });

        var text = escapeHtml(md);
        var lines = text.split('\n');
        var html = '';
        var inList = null;
        var paragraph = [];

        function flushPara() {
            if (paragraph.length) {
                html += '<p>' + formatInline(paragraph.join(' ')) + '</p>';
                paragraph = [];
            }
        }
        function closeList() {
            if (inList) {
                html += '</' + inList + '>';
                inList = null;
            }
        }

        for (var i = 0; i < lines.length; i++) {
            var line = lines[i];

            var cbMatch = line.match(/^%%CODEBLOCK(\d+)%%$/);
            if (cbMatch) {
                flushPara(); closeList();
                var cb = codeBlocks[parseInt(cbMatch[1], 10)];
                html += '<pre><code>' + escapeHtml(cb.code) + '</code></pre>';
                continue;
            }

            if (/^\s*$/.test(line)) {
                flushPara(); closeList(); continue;
            }

            var hMatch = line.match(/^(#{1,6})\s+(.+)$/);
            if (hMatch) {
                flushPara(); closeList();
                var lvl = hMatch[1].length;
                html += '<h' + lvl + '>' + formatInline(hMatch[2]) + '</h' + lvl + '>';
                continue;
            }

            var ulMatch = line.match(/^\s*[-*+]\s+(.+)$/);
            if (ulMatch) {
                flushPara();
                if (inList !== 'ul') { closeList(); html += '<ul>'; inList = 'ul'; }
                html += '<li>' + formatInline(ulMatch[1]) + '</li>';
                continue;
            }

            var olMatch = line.match(/^\s*\d+\.\s+(.+)$/);
            if (olMatch) {
                flushPara();
                if (inList !== 'ol') { closeList(); html += '<ol>'; inList = 'ol'; }
                html += '<li>' + formatInline(olMatch[1]) + '</li>';
                continue;
            }

            var bqMatch = line.match(/^>\s*(.+)$/);
            if (bqMatch) {
                flushPara(); closeList();
                html += '<blockquote>' + formatInline(bqMatch[1]) + '</blockquote>';
                continue;
            }

            closeList();
            paragraph.push(line);
        }

        flushPara();
        closeList();
        return html;
    }

    function formatTime(ts) {
        var d = new Date(ts);
        var h = d.getHours();
        var m = d.getMinutes();
        return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
    }

    function formatDateTime(ts) {
        var d = new Date(ts);
        var now = new Date();
        if (d.toDateString() === now.toDateString()) return formatTime(ts);
        var mm = d.getMonth() + 1;
        var dd = d.getDate();
        return (mm < 10 ? '0' : '') + mm + '/' + (dd < 10 ? '0' : '') + dd + ' ' + formatTime(ts);
    }

    function scrollToBottom() {
        var el = document.getElementById('my-ai-messages');
        if (el) el.scrollTop = el.scrollHeight;
    }

    function addMessageEl(text, type, opts) {
        opts = opts || {};
        var $msg = $('<div class="my-ai-message"></div>').addClass(type);

        if (type.indexOf('loading') !== -1) {
            $msg.html('<span class="my-ai-typing"><span></span><span></span><span></span></span>');
        } else if (type.indexOf('user') !== -1) {
            $msg.text(text);
        } else {
            $msg.html(markdownToHtml(text));
        }

        if (opts.sources && opts.sources.length) {
            var $src = $('<div class="my-ai-sources"></div>');
            $src.append('<div class="my-ai-sources-label">Sources</div>');
            var $list = $('<ul></ul>');
            opts.sources.forEach(function (s) {
                var $li = $('<li></li>');
                var $a = $('<a></a>')
                    .attr({
                        href: sanitizeUrl(s.url),
                        target: '_blank',
                        rel: 'noopener noreferrer'
                    })
                    .text(s.title || s.url);
                $li.append($a);
                $list.append($li);
            });
            $src.append($list);
            $msg.append($src);
        }

        if (opts.timestamp) {
            var $ts = $('<div class="my-ai-timestamp"></div>').text(formatTime(opts.timestamp));
            $msg.append($ts);
        }

        if (type.indexOf('bot') !== -1 && type.indexOf('loading') === -1) {
            var $actions = $('<div class="my-ai-message-actions"></div>');
            var $copy = $('<button class="my-ai-copy-btn" type="button" title="Copy">Copy</button>');
            $copy.on('click', function () {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(function () {
                        $copy.text('Copied!');
                        setTimeout(function () { $copy.text('Copy'); }, 1500);
                    });
                }
            });
            $actions.append($copy);
            $msg.append($actions);
        }

        $('#my-ai-messages').append($msg);
        scrollToBottom();
        return $msg;
    }

    function renderConversation(conv) {
        $('#my-ai-messages').empty();

        if (!conv || !conv.messages.length) {
            var welcome = MyAIChatbot.welcomeMessage || 'Hi! How can I help you today?';
            addMessageEl(welcome, 'bot');
            return;
        }

        conv.messages.forEach(function (msg) {
            if (msg.role === 'user') {
                addMessageEl(msg.text, 'user', { timestamp: msg.ts });
            } else {
                addMessageEl(msg.text, 'bot', { timestamp: msg.ts, sources: msg.sources || [] });
            }
        });
    }

    function renderHistoryList() {
        var $list = $('#my-ai-history-list').empty();
        if (!state.conversations.length) {
            $list.append('<div class="my-ai-history-empty">No conversations yet.</div>');
            return;
        }
        state.conversations.forEach(function (conv) {
            var $item = $('<div class="my-ai-history-item"></div>');
            if (conv.id === state.activeId) $item.addClass('active');

            var $title = $('<div class="my-ai-history-item-title"></div>').text(conv.title);
            var $meta = $('<div class="my-ai-history-item-meta"></div>').text(formatDateTime(conv.updatedAt));
            var $del = $('<button class="my-ai-history-delete" type="button" title="Delete">&times;</button>');

            $del.on('click', function (e) {
                e.stopPropagation();
                if (!confirm('Delete this conversation?')) return;
                deleteConversation(conv.id);
                if (!state.activeId) createConversation();
                renderConversation(getActiveConversation());
                renderHistoryList();
            });

            $item.append($title).append($meta).append($del);
            $item.on('click', function () {
                state.activeId = conv.id;
                saveStorage();
                renderConversation(findConversation(conv.id));
                renderHistoryList();
                $('#my-ai-history-panel').hide();
            });

            $list.append($item);
        });
    }

    function renderSuggestions() {
        var suggestions = MyAIChatbot.suggestions || [];
        var $box = $('#my-ai-suggestions');
        $box.empty();
        if (!suggestions.length) { $box.hide(); return; }
        suggestions.forEach(function (text) {
            if (!text) return;
            var $btn = $('<button type="button" class="my-ai-suggestion"></button>').text(text);
            $btn.on('click', function () {
                $('#my-ai-input').val(text).focus();
                sendMessage();
            });
            $box.append($btn);
        });
        $box.show();
    }

    function sendMessage() {
        if (state.isLoading) return;

        var question = $('#my-ai-input').val().trim();
        if (!question) return;

        var conv = getActiveConversation();
        if (!conv) conv = createConversation();

        if (conv.messages.length === 0) {
            conv.title = question.length > 45 ? question.slice(0, 45) + '...' : question;
        }

        conv.messages.push({ role: 'user', text: question, ts: Date.now() });
        conv.updatedAt = Date.now();
        saveStorage();

        $('#my-ai-input').val('');
        addMessageEl(question, 'user', { timestamp: Date.now() });

        var convId = conv.id;

        var historyForApi = conv.messages
            .slice(0, -1)
            .slice(-10)
            .map(function (m) { return { role: m.role, text: m.text }; });

        var $loading = addMessageEl('', 'bot loading');
        state.isLoading = true;
        $('#my-ai-send').prop('disabled', true);

        $.ajax({
            url: MyAIChatbot.ajaxUrl,
            type: 'POST',
            data: {
                action: 'my_ai_chat',
                nonce: MyAIChatbot.nonce,
                question: question,
                history: JSON.stringify(historyForApi)
            },
            timeout: 120000
        }).done(function (response) {
            $loading.remove();
            if (response && response.success && response.data && response.data.answer) {
                var answer = response.data.answer;
                var sources = response.data.sources || [];

                if (state.activeId === convId) {
                    addMessageEl(answer, 'bot', { timestamp: Date.now(), sources: sources });
                }

                var target = findConversation(convId);
                if (target) {
                    target.messages.push({
                        role: 'bot',
                        text: answer,
                        sources: sources,
                        ts: Date.now()
                    });
                    target.updatedAt = Date.now();
                    saveStorage();
                }
                renderHistoryList();
            } else {
                var errMsg = (response && response.data && response.data.message)
                    ? response.data.message
                    : 'Sorry, something went wrong.';
                if (state.activeId === convId) {
                    addMessageEl(errMsg, 'bot error', { timestamp: Date.now() });
                }
            }
        }).fail(function (xhr, status, error) {
            $loading.remove();
            var msg;
            if (xhr && xhr.status === 503) {
                msg = 'Server was too busy to respond. Please try again in a moment.';
            } else if (xhr && xhr.status === 0) {
                msg = 'Request timed out. Check your connection and try again.';
            } else {
                msg = 'Request failed: ' + (error || status || 'unknown error');
            }
            if (state.activeId === convId) {
                addMessageEl(msg, 'bot error', { timestamp: Date.now() });
            }
        }).always(function () {
            state.isLoading = false;
            $('#my-ai-send').prop('disabled', false);
            $('#my-ai-input').focus();
        });
    }

    $(document).ready(function () {
        if (typeof MyAIChatbot === 'undefined') return;

        if (MyAIChatbot.color) {
            var c = MyAIChatbot.color;
            $('.my-ai-toggle, .my-ai-header, .my-ai-send').css('background-color', c);
            $('.my-ai-message.user').css('background-color', c);
        }

        loadStorage();
        if (!getActiveConversation()) createConversation();

        renderConversation(getActiveConversation());
        renderHistoryList();
        renderSuggestions();

        $('#my-ai-chat-toggle').on('click', function () {
            state.isOpen = !state.isOpen;
            $('#my-ai-chat-window').toggle(state.isOpen);
            if (state.isOpen) $('#my-ai-input').focus();
        });

        $('#my-ai-chat-close').on('click', function () {
            state.isOpen = false;
            $('#my-ai-chat-window').hide();
        });

        $('#my-ai-send').on('click', sendMessage);
        $('#my-ai-input').on('keypress', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                sendMessage();
            }
        });

        $('#my-ai-new-chat').on('click', function () {
            createConversation();
            renderConversation(getActiveConversation());
            renderHistoryList();
            $('#my-ai-history-panel').hide();
            $('#my-ai-input').focus();
        });

        $('#my-ai-history-toggle').on('click', function () {
            $('#my-ai-history-panel').toggle();
            renderHistoryList();
        });

        $('#my-ai-clear-all-history').on('click', function () {
            if (!confirm('Delete all conversations? This cannot be undone.')) return;
            state.conversations = [];
            state.activeId = null;
            try {
                localStorage.removeItem(STORAGE_KEY);
                localStorage.removeItem(ACTIVE_KEY);
            } catch (e) {}
            createConversation();
            renderConversation(getActiveConversation());
            renderHistoryList();
        });
    });

})(jQuery);