(function ($) {
    'use strict';

    var isIndexing = false;
    var BATCH_SIZE = 1;
    var DELAY_MS = 3000;

    function updateProgress(percent, detail) {
        percent = Math.max(0, Math.min(100, Math.round(percent)));
        $('#my-ai-progress-fill').css('width', percent + '%');
        $('#my-ai-progress-percent').text(percent + '%');
        if (detail) $('#my-ai-progress-detail').text(detail);
    }

    function setDone() {
        isIndexing = false;
        $('#my-ai-index-start-btn').prop('disabled', false).text('Index All Site Content');
    }

    function processBatch(postIds, batchIndex, total, failedCount) {
        if (batchIndex >= postIds.length) {
            var doneMsg = 'Completed. ' + total + ' posts processed';
            if (failedCount > 0) doneMsg += ' (' + failedCount + ' failed)';
            doneMsg += '.';
            updateProgress(100, doneMsg);
            setDone();
            return;
        }

        var batch = postIds.slice(batchIndex, batchIndex + BATCH_SIZE);

        $.ajax({
            url: MyAIAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'my_ai_index_batch',
                nonce: MyAIAdmin.nonce,
                post_ids: batch
            },
            timeout: 180000
        }).done(function (res) {
            if (!res || !res.success) {
                failedCount++;
            }
            var processed = batchIndex + batch.length;
            var percent = (processed / total) * 100;
            updateProgress(percent, 'Indexed ' + processed + ' of ' + total + ' posts...');
            setTimeout(function () {
                processBatch(postIds, batchIndex + BATCH_SIZE, total, failedCount);
            }, DELAY_MS);
        }).fail(function () {
            failedCount++;
            var processed = batchIndex + batch.length;
            var percent = (processed / total) * 100;
            updateProgress(percent, 'Warning: batch failed. Continuing...');
            setTimeout(function () {
                processBatch(postIds, batchIndex + BATCH_SIZE, total, failedCount);
            }, DELAY_MS);
        });
    }

    $(document).ready(function () {
        if (typeof MyAIAdmin === 'undefined') return;

        $('#my-ai-index-start-btn').on('click', function () {
            if (isIndexing) return;
            isIndexing = true;
            $(this).prop('disabled', true).text('Indexing...');

            $('#my-ai-index-progress').show();
            updateProgress(0, 'Fetching post list...');

            $.ajax({
                url: MyAIAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'my_ai_index_start',
                    nonce: MyAIAdmin.nonce
                },
                timeout: 60000
            }).done(function (res) {
                if (!res || !res.success) {
                    updateProgress(0, 'Failed to start: ' + ((res && res.data && res.data.message) || 'unknown error'));
                    setDone();
                    return;
                }
                var ids = res.data.post_ids || [];
                var total = res.data.total || 0;
                if (total === 0) {
                    updateProgress(100, 'No published posts/pages found to index.');
                    setDone();
                    return;
                }
                updateProgress(0, 'Found ' + total + ' posts. Starting...');
                processBatch(ids, 0, total, 0);
            }).fail(function () {
                updateProgress(0, 'Failed to contact server.');
                setDone();
            });
        });

        $('#my-ai-index-clear-btn').on('click', function () {
            if (!confirm('Clear all indexed site content? Manual knowledge base entries remain.')) return;
            var $btn = $(this);
            $btn.prop('disabled', true).text('Clearing...');
            $.post(MyAIAdmin.ajaxUrl, {
                action: 'my_ai_index_clear',
                nonce: MyAIAdmin.nonce
            }).done(function (res) {
                if (res && res.success) {
                    alert('Site index cleared.');
                } else {
                    alert((res && res.data && res.data.message) || 'Error clearing index.');
                }
            }).always(function () {
                $btn.prop('disabled', false).text('Clear Site Index');
            });
        });
    });
})(jQuery);